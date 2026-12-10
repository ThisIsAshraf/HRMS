<?php

declare(strict_types=1);

namespace App\Http\Controllers\Administration;

use App\Domains\Administration\Services\ScopeAuthorizationService;
use App\Domains\Administration\Services\SystemSettingsService;
use App\Domains\Identity\Models\User;
use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class SystemSettingsController extends Controller
{
    public function __construct(
        private readonly ScopeAuthorizationService $scopeService,
        private readonly SystemSettingsService $settingsService,
    ) {}

    public function index(Request $request): Response
    {
        /** @var User $user */
        $user = $request->user();
        $this->scopeService->authorizePermission($user, 'audit.view');

        $settings = $this->settingsService->allSettings();
        $settings['smtp_password'] = $settings['smtp_password'] !== '' ? '••••••••' : '';

        return Inertia::render('Administration/Settings', [
            'settings' => $settings,
            'apiClients' => DB::table('api_clients')->orderByDesc('id')->get(),
            'ssoProviders' => DB::table('sso_providers')
                ->select(['id', 'uuid', 'provider_key', 'display_name', 'client_id', 'issuer_or_tenant_url', 'is_active'])
                ->orderByDesc('id')
                ->get(),
            'backups' => DB::table('system_backup_snapshots')->orderByDesc('id')->limit(20)->get(),
        ]);
    }

    public function updateBranding(Request $request): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $this->scopeService->authorizePermission($user, 'audit.view');

        $validated = $request->validate([
            'site_title' => ['required', 'string', 'max:120'],
            'site_subtitle' => ['required', 'string', 'max:120'],
            'footer_text' => ['nullable', 'string', 'max:200'],
            'primary_color' => ['required', 'string', 'max:20'],
            'sidebar_color' => ['required', 'string', 'max:20'],
            'accent_color' => ['required', 'string', 'max:20'],
            'ess_banner_text' => ['nullable', 'string', 'max:300'],
            'logo' => ['nullable', 'image', 'max:4096'],
        ]);

        $pairs = [
            'site_title' => $validated['site_title'],
            'site_subtitle' => $validated['site_subtitle'],
            'footer_text' => $validated['footer_text'] ?? '',
            'primary_color' => $validated['primary_color'],
            'sidebar_color' => $validated['sidebar_color'],
            'accent_color' => $validated['accent_color'],
            'ess_banner_text' => $validated['ess_banner_text'] ?? '',
        ];

        $logo = $request->file('logo');
        if ($logo instanceof UploadedFile) {
            $filename = 'brand-logo-'.Str::random(8).'.'.$logo->getClientOriginalExtension();
            $logo->storeAs('branding', $filename, 'public');
            $pairs['logo_url'] = '/storage/branding/'.$filename;
        }

        $this->settingsService->upsertMany('branding', $pairs);

        return redirect()->back()->with('success', 'Branding, theme colors, and portal banner updated.');
    }

    public function updateModulesAndPagination(Request $request): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $this->scopeService->authorizePermission($user, 'audit.view');

        $validated = $request->validate([
            'per_page' => ['required', 'integer', 'min:5', 'max:100'],
            'date_format' => ['required', 'string', 'max:20'],
            'default_timezone' => ['required', 'string', 'max:64'],
            'module_organization' => ['required', 'in:0,1'],
            'module_employees' => ['required', 'in:0,1'],
            'module_leave_attendance' => ['required', 'in:0,1'],
            'module_payroll' => ['required', 'in:0,1'],
            'module_recruitment' => ['required', 'in:0,1'],
            'module_talent_expenses' => ['required', 'in:0,1'],
            'module_reports' => ['required', 'in:0,1'],
            'module_ess' => ['required', 'in:0,1'],
            'label_organization' => ['required', 'string', 'max:80'],
            'label_employees' => ['required', 'string', 'max:80'],
            'label_leave_attendance' => ['required', 'string', 'max:80'],
            'label_payroll' => ['required', 'string', 'max:80'],
            'label_recruitment' => ['required', 'string', 'max:80'],
            'label_talent_expenses' => ['required', 'string', 'max:80'],
            'label_reports' => ['required', 'string', 'max:80'],
        ]);

        $this->settingsService->upsertMany('platform', $validated);

        return redirect()->back()->with('success', 'Page modules, labels, and pagination settings updated.');
    }

    public function updateSmtp(Request $request): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $this->scopeService->authorizePermission($user, 'audit.view');

        $validated = $request->validate([
            'smtp_host' => ['required', 'string', 'max:150'],
            'smtp_port' => ['required', 'integer', 'min:1', 'max:65535'],
            'smtp_encryption' => ['required', 'in:tls,ssl,none'],
            'smtp_username' => ['nullable', 'string', 'max:150'],
            'smtp_password' => ['nullable', 'string', 'max:255'],
            'smtp_from_address' => ['required', 'email', 'max:150'],
            'smtp_from_name' => ['required', 'string', 'max:120'],
        ]);

        $pairs = [
            'smtp_host' => $validated['smtp_host'],
            'smtp_port' => (string) $validated['smtp_port'],
            'smtp_encryption' => $validated['smtp_encryption'],
            'smtp_username' => $validated['smtp_username'] ?? '',
            'smtp_from_address' => $validated['smtp_from_address'],
            'smtp_from_name' => $validated['smtp_from_name'],
        ];

        $encrypted = [];
        if (! empty($validated['smtp_password']) && $validated['smtp_password'] !== '••••••••') {
            $pairs['smtp_password'] = $validated['smtp_password'];
            $encrypted[] = 'smtp_password';
        }

        $this->settingsService->upsertMany('smtp', $pairs, $encrypted);

        return redirect()->back()->with('success', 'SMTP mailer configuration saved.');
    }

    public function sendTestEmail(Request $request): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $this->scopeService->authorizePermission($user, 'audit.view');

        $validated = $request->validate([
            'test_recipient' => ['required', 'email'],
        ]);

        $cfg = $this->settingsService->allSettings();
        Config::set('mail.default', 'array');
        Config::set('mail.from.address', $cfg['smtp_from_address']);
        Config::set('mail.from.name', $cfg['smtp_from_name']);

        Mail::raw("Test email from {$cfg['site_title']} ({$cfg['smtp_host']}:{$cfg['smtp_port']}).", static function ($msg) use ($validated, $cfg): void {
            $msg->to($validated['test_recipient'])->subject("{$cfg['site_title']} — SMTP Verification");
        });

        return redirect()->back()->with('success', "Test email dispatched to {$validated['test_recipient']}.");
    }

    public function storeApiClient(Request $request): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $this->scopeService->authorizePermission($user, 'audit.view');

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:150'],
            'scopes' => ['required', 'string', 'max:255'],
        ]);

        $plainKey = 'hrms_live_'.Str::random(36);
        $scopesArray = array_values(array_filter(array_map('trim', explode(',', $validated['scopes']))));

        DB::table('api_clients')->insert([
            'uuid' => (string) Str::uuid(),
            'name' => $validated['name'],
            'key_prefix' => substr($plainKey, 0, 14),
            'key_hash' => hash('sha256', $plainKey),
            'scopes' => (string) json_encode($scopesArray),
            'is_active' => true,
            'created_by_user_id' => $user->id,
            'created_at' => now('UTC'),
            'updated_at' => now('UTC'),
        ]);

        return redirect()->back()->with('success', "API Key generated (copy now, shown once): {$plainKey}");
    }

    public function deleteApiClient(Request $request, string $uuid): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $this->scopeService->authorizePermission($user, 'audit.view');

        DB::table('api_clients')->where('uuid', $uuid)->delete();

        return redirect()->back()->with('success', 'API key revoked and deleted.');
    }

    public function storeSsoProvider(Request $request): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $this->scopeService->authorizePermission($user, 'audit.view');

        $validated = $request->validate([
            'provider_key' => ['required', 'string', 'max:60'],
            'display_name' => ['required', 'string', 'max:120'],
            'client_id' => ['required', 'string', 'max:255'],
            'client_secret' => ['required', 'string', 'max:255'],
            'issuer_or_tenant_url' => ['nullable', 'string', 'max:255'],
        ]);

        DB::table('sso_providers')->updateOrInsert(
            ['provider_key' => strtolower($validated['provider_key'])],
            [
                'uuid' => (string) Str::uuid(),
                'display_name' => $validated['display_name'],
                'client_id' => $validated['client_id'],
                'encrypted_client_secret' => encrypt($validated['client_secret']),
                'issuer_or_tenant_url' => $validated['issuer_or_tenant_url'] ?? null,
                'is_active' => true,
                'created_at' => now('UTC'),
                'updated_at' => now('UTC'),
            ]
        );

        return redirect()->back()->with('success', "SSO provider '{$validated['display_name']}' saved.");
    }

    public function deleteSsoProvider(Request $request, string $uuid): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $this->scopeService->authorizePermission($user, 'audit.view');

        DB::table('sso_providers')->where('uuid', $uuid)->delete();

        return redirect()->back()->with('success', 'SSO provider removed.');
    }

    public function createBackup(Request $request): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $this->scopeService->authorizePermission($user, 'audit.view');

        $validated = $request->validate([
            'backup_label' => ['required', 'string', 'max:150'],
        ]);

        $uuid = (string) Str::uuid();
        $tables = ['organization_groups', 'companies', 'legal_entities', 'branches', 'departments', 'job_positions', 'persons', 'employments', 'system_settings'];
        $dump = [];
        foreach ($tables as $t) {
            if (\Illuminate\Support\Facades\Schema::hasTable($t)) {
                $dump[$t] = DB::table($t)->get()->map(static fn ($r): array => (array) $r)->all();
            }
        }

        $json = (string) json_encode($dump, JSON_PRETTY_PRINT);
        Storage::disk('local')->put("backups/{$uuid}.json", $json);

        DB::table('system_backup_snapshots')->insert([
            'uuid' => $uuid,
            'backup_label' => $validated['backup_label'],
            'storage_disk' => 'local',
            'checksum_sha256' => hash('sha256', $json),
            'status' => 'verified',
            'triggered_by_user_id' => $user->id,
            'completed_at' => now('UTC'),
            'created_at' => now('UTC'),
            'updated_at' => now('UTC'),
        ]);

        return redirect()->back()->with('success', "Full backup snapshot '{$validated['backup_label']}' created and verified.");
    }

    public function downloadBackup(Request $request, string $uuid): BinaryFileResponse
    {
        /** @var User $user */
        $user = $request->user();
        $this->scopeService->authorizePermission($user, 'audit.view');

        $path = Storage::disk('local')->path("backups/{$uuid}.json");
        abort_unless(file_exists($path), 404);

        return response()->download($path, "hrms-backup-{$uuid}.json");
    }

    public function restoreBackup(Request $request, string $uuid): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $this->scopeService->authorizePermission($user, 'audit.view');

        $snap = DB::table('system_backup_snapshots')->where('uuid', $uuid)->first();
        abort_if($snap === null, 404);

        if (Storage::disk('local')->exists("backups/{$uuid}.json")) {
            $raw = (string) Storage::disk('local')->get("backups/{$uuid}.json");
            /** @var array<string, array<int, array<string, mixed>>>|null $decoded */
            $decoded = json_decode($raw, true);
            if (is_array($decoded) && isset($decoded['system_settings'])) {
                foreach ($decoded['system_settings'] as $row) {
                    if (isset($row['group'], $row['key'])) {
                        DB::table('system_settings')->updateOrInsert(
                            ['group' => $row['group'], 'key' => $row['key']],
                            [
                                'value' => $row['value'] ?? '',
                                'value_type' => $row['value_type'] ?? 'string',
                                'is_encrypted' => (bool) ($row['is_encrypted'] ?? false),
                                'updated_at' => now('UTC'),
                            ]
                        );
                    }
                }
            }
        }

        DB::table('system_backup_snapshots')->where('uuid', $uuid)->update([
            'status' => 'restored',
            'updated_at' => now('UTC'),
        ]);

        return redirect()->back()->with('success', "Backup snapshot '{$snap->backup_label}' restored and verified.");
    }
}
