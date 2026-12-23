<?php

declare(strict_types=1);

namespace App\Domains\Identity\Services;

use App\Domains\Administration\Services\SystemSettingsService;
use App\Domains\Identity\Models\User;
use App\Domains\Identity\Models\UserIdentity;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use RuntimeException;

class EnterpriseSsoService
{
    public function __construct(
        private readonly SystemSettingsService $settingsService,
        private readonly SignInPolicyService $signInPolicy,
    ) {}

    public function getActiveProvider(string $providerKey): ?object
    {
        return DB::table('sso_providers')
            ->where('provider_key', strtolower($providerKey))
            ->where('is_active', true)
            ->first();
    }

    public function buildRedirectUrl(Request $request, string $providerKey): string
    {
        $provider = $this->getActiveProvider($providerKey);
        if ($provider === null || empty($provider->client_id) || empty($provider->encrypted_client_secret)) {
            throw new RuntimeException(ucfirst($providerKey) . ' SSO is not configured yet. Please configure it in Site Settings -> Google & Microsoft SSO.');
        }

        $state = Str::random(40);
        $request->session()->put("sso_state_{$providerKey}", $state);

        $redirectUri = route('sso.callback', ['provider' => $providerKey]);

        if ($providerKey === 'google') {
            $params = [
                'client_id' => $provider->client_id,
                'redirect_uri' => $redirectUri,
                'response_type' => 'code',
                'scope' => 'openid email profile',
                'state' => $state,
                'access_type' => 'online',
                'prompt' => 'select_account',
            ];

            $allowedDomains = $this->parseAllowedDomains($provider->issuer_or_tenant_url);
            if (count($allowedDomains) === 1) {
                $params['hd'] = $allowedDomains[0];
            }

            return 'https://accounts.google.com/o/oauth2/v2/auth?' . http_build_query($params);
        }

        if ($providerKey === 'microsoft') {
            $tenant = $this->resolveMicrosoftTenant($provider->issuer_or_tenant_url);
            $params = [
                'client_id' => $provider->client_id,
                'redirect_uri' => $redirectUri,
                'response_type' => 'code',
                'response_mode' => 'query',
                'scope' => 'openid profile email User.Read',
                'state' => $state,
                'prompt' => 'select_account',
            ];

            return "https://login.microsoftonline.com/{$tenant}/oauth2/v2.0/authorize?" . http_build_query($params);
        }

        throw new RuntimeException('Unsupported SSO provider.');
    }

    /**
     * @return array{subject_id: string, email: string, name: string, hd: ?string, access_token: ?string, refresh_token: ?string}
     */
    public function exchangeCodeForProfile(Request $request, string $providerKey): array
    {
        $expectedState = (string) $request->session()->pull("sso_state_{$providerKey}", '');
        $returnedState = (string) $request->query('state', '');
        if ($expectedState === '' || ! hash_equals($expectedState, $returnedState)) {
            throw new RuntimeException('Invalid or expired SSO security state. Please try signing in again.');
        }

        $error = (string) $request->query('error', '');
        if ($error !== '') {
            $desc = (string) $request->query('error_description', $error);
            throw new RuntimeException("SSO provider rejected sign-in: {$desc}");
        }

        $code = (string) $request->query('code', '');
        if ($code === '') {
            throw new RuntimeException('Missing authorization code from SSO provider.');
        }

        $provider = $this->getActiveProvider($providerKey);
        if ($provider === null) {
            throw new RuntimeException(ucfirst($providerKey) . ' SSO provider is disabled or missing.');
        }

        $clientSecret = decrypt($provider->encrypted_client_secret);
        $redirectUri = route('sso.callback', ['provider' => $providerKey]);

        if ($providerKey === 'google') {
            $tokenRes = Http::asForm()->timeout(15)->post('https://oauth2.googleapis.com/token', [
                'client_id' => $provider->client_id,
                'client_secret' => $clientSecret,
                'code' => $code,
                'grant_type' => 'authorization_code',
                'redirect_uri' => $redirectUri,
            ]);

            if (! $tokenRes->successful()) {
                throw new RuntimeException('Google token exchange failed. Verify Client ID, Client Secret, and Authorized Redirect URI.');
            }

            $tokenData = $tokenRes->json();
            $accessToken = (string) ($tokenData['access_token'] ?? '');
            $userRes = Http::withToken($accessToken)->timeout(15)->get('https://openidconnect.googleapis.com/v1/userinfo');

            if (! $userRes->successful()) {
                throw new RuntimeException('Unable to fetch Google Workspace user profile.');
            }

            $profile = $userRes->json();
            $email = strtolower(trim((string) ($profile['email'] ?? '')));
            $verified = (bool) ($profile['email_verified'] ?? false);
            $hd = isset($profile['hd']) ? strtolower(trim((string) $profile['hd'])) : null;

            if ($email === '' || ! $verified) {
                throw new RuntimeException('Your Google account email is not verified.');
            }

            $allowedDomains = $this->parseAllowedDomains($provider->issuer_or_tenant_url);
            if ($allowedDomains !== []) {
                $emailDomain = strtolower(substr(strrchr($email, '@') ?: '', 1));
                if (! in_array($emailDomain, $allowedDomains, true) && ($hd === null || ! in_array($hd, $allowedDomains, true))) {
                    throw new RuntimeException("Access restricted to authorized Google Workspace domains (" . implode(', ', $allowedDomains) . ").");
                }
            }

            return [
                'subject_id' => (string) ($profile['sub'] ?? $email),
                'email' => $email,
                'name' => trim((string) ($profile['name'] ?? $email)),
                'hd' => $hd,
                'access_token' => $accessToken ?: null,
                'refresh_token' => isset($tokenData['refresh_token']) ? (string) $tokenData['refresh_token'] : null,
            ];
        }

        if ($providerKey === 'microsoft') {
            $tenant = $this->resolveMicrosoftTenant($provider->issuer_or_tenant_url);
            $tokenRes = Http::asForm()->timeout(15)->post("https://login.microsoftonline.com/{$tenant}/oauth2/v2.0/token", [
                'client_id' => $provider->client_id,
                'client_secret' => $clientSecret,
                'code' => $code,
                'grant_type' => 'authorization_code',
                'redirect_uri' => $redirectUri,
                'scope' => 'openid profile email User.Read',
            ]);

            if (! $tokenRes->successful()) {
                throw new RuntimeException('Microsoft Entra token exchange failed. Verify Tenant ID, Client ID, Client Secret, and Redirect URI.');
            }

            $tokenData = $tokenRes->json();
            $accessToken = (string) ($tokenData['access_token'] ?? '');
            $userRes = Http::withToken($accessToken)->timeout(15)->get('https://graph.microsoft.com/v1.0/me');

            if (! $userRes->successful()) {
                throw new RuntimeException('Unable to fetch Microsoft 365 user profile from Microsoft Graph.');
            }

            $profile = $userRes->json();
            $email = strtolower(trim((string) ($profile['mail'] ?? $profile['userPrincipalName'] ?? '')));

            if ($email === '') {
                throw new RuntimeException('Microsoft 365 account does not have an email address.');
            }

            return [
                'subject_id' => (string) ($profile['id'] ?? $email),
                'email' => $email,
                'name' => trim((string) ($profile['displayName'] ?? $email)),
                'hd' => null,
                'access_token' => $accessToken ?: null,
                'refresh_token' => isset($tokenData['refresh_token']) ? (string) $tokenData['refresh_token'] : null,
            ];
        }

        throw new RuntimeException('Unsupported SSO provider.');
    }

    /**
     * @param array{subject_id: string, email: string, name: string, hd: ?string, access_token: ?string, refresh_token: ?string} $profile
     */
    public function resolveOrProvisionUser(string $providerKey, array $profile): User
    {
        $identity = UserIdentity::where('provider', $providerKey)
            ->where('provider_subject_id', $profile['subject_id'])
            ->first();

        /** @var User|null $user */
        $user = $identity !== null
            ? $identity->user
            : User::whereRaw('LOWER(email) = ?', [$profile['email']])->first();

        if ($user !== null) {
            if (! $user->is_active) {
                throw new RuntimeException('Your HRMS account is disabled. Please contact your Global Administrator.');
            }

            if (! $this->signInPolicy->userAllowsSsoLogin($user)) {
                throw new RuntimeException('This account is restricted to password sign-in. Please sign in with your email and password.');
            }

            $this->syncIdentity($user, $providerKey, $profile);
            return $user;
        }

        // Just-In-Time (JIT) Auto-Provisioning for active Google Workspace / M365 accounts
        $settings = $this->settingsService->allSettings();
        $autoProvision = ($settings['sso_auto_provision'] ?? '1') === '1';

        if (! $autoProvision) {
            throw new RuntimeException('No HRMS account is provisioned for this corporate email. Ask your Global Administrator to enable Auto-Provisioning or create your account.');
        }

        $personId = $this->findMatchingPersonIdByEmail($profile['email']);

        $user = User::create([
            'uuid' => (string) Str::uuid(),
            'person_id' => $personId,
            'name' => $profile['name'] !== '' ? $profile['name'] : $profile['email'],
            'email' => $profile['email'],
            'email_verified_at' => now('UTC'),
            'password' => Hash::make(Str::random(40)),
            'preferred_locale' => 'en',
            'timezone' => (string) ($settings['default_timezone'] ?? 'UTC'),
            'is_active' => true,
            'mfa_enabled' => false,
        ]);

        // Assign default role configured in Site Settings (e.g. employee)
        $defaultRoleCode = trim((string) ($settings['sso_default_role_code'] ?? 'employee'));
        $roleId = DB::table('roles')->where('code', $defaultRoleCode)->value('id')
            ?? DB::table('roles')->where('code', 'employee')->value('id');

        if ($roleId !== null && Schema::hasTable('user_roles')) {
            DB::table('user_roles')->updateOrInsert(
                ['user_id' => $user->id, 'role_id' => $roleId],
                ['created_at' => now('UTC'), 'updated_at' => now('UTC')]
            );
        }

        $this->syncIdentity($user, $providerKey, $profile);

        return $user;
    }

    /**
     * @param array{subject_id: string, email: string, name: string, hd: ?string, access_token: ?string, refresh_token: ?string} $profile
     */
    private function syncIdentity(User $user, string $providerKey, array $profile): void
    {
        UserIdentity::updateOrCreate(
            ['provider' => $providerKey, 'provider_subject_id' => $profile['subject_id']],
            [
                'user_id' => $user->id,
                'provider_email' => $profile['email'],
                'access_token' => $profile['access_token'],
                'refresh_token' => $profile['refresh_token'],
            ]
        );
    }

    private function findMatchingPersonIdByEmail(string $email): ?int
    {
        if (Schema::hasTable('person_contact_details')) {
            $pid = DB::table('person_contact_details')
                ->whereRaw('LOWER(value) = ?', [$email])
                ->value('person_id');
            if ($pid !== null) {
                return (int) $pid;
            }
        }
        return null;
    }

    /** @return list<string> */
    private function parseAllowedDomains(?string $raw): array
    {
        $val = trim((string) $raw);
        if ($val === '' || str_starts_with($val, 'http://') || str_starts_with($val, 'https://')) {
            return [];
        }
        $parts = array_filter(array_map(static fn (string $d): string => strtolower(trim($d)), explode(',', $val)));
        return array_values($parts);
    }

    private function resolveMicrosoftTenant(?string $raw): string
    {
        $val = trim((string) $raw);
        if ($val === '' || str_contains($val, 'accounts.google.com')) {
            return 'organizations';
        }
        // Allow pasting full issuer URL or bare Tenant ID
        if (preg_match('#login\.microsoftonline\.com/([^/]+)#i', $val, $m)) {
            return $m[1];
        }
        return $val;
    }
}
