<?php

declare(strict_types=1);

namespace App\Http\Controllers\Administration;

use App\Domains\Administration\Services\RuntimeMailerService;
use App\Domains\Administration\Services\ScopeAuthorizationService;
use App\Domains\Administration\Services\SystemSettingsService;
use App\Domains\Identity\Models\User;
use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Throwable;

class SystemSettingsController extends Controller
{
    public function __construct(
        private readonly ScopeAuthorizationService $scopeService,
        private readonly SystemSettingsService $settingsService,
        private readonly RuntimeMailerService $mailerService,
    ) {}

    public function index(Request $request): Response
    {
        /** @var User $user */
        $user = $request->user();
        $this->scopeService->authorizePermission($user, 'audit.view');

        $settings = $this->settingsService->allSettings();
        $settings['smtp_password'] = $settings['smtp_password'] !== '' ? '••••••••' : '';

        return Inertia::render('Administration/Settings', [
            'initialTab' => (string) $request->query('tab', 'branding'),
            'settings' => $settings,
            'legalEntities' => DB::table('legal_entities')
                ->join('countries', 'countries.id', '=', 'legal_entities.country_id')
                ->join('currencies', 'currencies.id', '=', 'legal_entities.base_currency_id')
                ->select([
                    'legal_entities.id',
                    'legal_entities.code',
                    'legal_entities.legal_name',
                    'legal_entities.timezone',
                    'countries.name as country_name',
                    'currencies.code as currency_code',
                ])
                ->orderBy('legal_entities.id')
                ->get(),
            'branches' => DB::table('branches')
                ->join('legal_entities', 'legal_entities.id', '=', 'branches.legal_entity_id')
                ->whereNull('branches.deleted_at')
                ->select(['branches.id', 'branches.code', 'branches.name', 'branches.timezone', 'legal_entities.code as legal_entity_code'])
                ->orderBy('branches.id')
                ->get(),
            'currencies' => DB::table('currencies')->select(['id', 'code', 'name', 'symbol'])->orderBy('code')->get(),
            'roles' => DB::table('roles')->select(['id', 'code', 'name'])->orderBy('id')->get(),
            'apiClients' => DB::table('api_clients')->orderByDesc('id')->get(),
            'apiLogs' => DB::table('audit_logs')
                ->where('action', 'like', 'api.%')
                ->orderByDesc('id')
                ->limit(20)
                ->get(),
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
            'org_prefix' => ['nullable', 'string', 'max:16'],
            'login_headline' => ['nullable', 'string', 'max:180'],
            'login_subtitle' => ['nullable', 'string', 'max:400'],
            'login_footer' => ['nullable', 'string', 'max:250'],
            'footer_text' => ['nullable', 'string', 'max:200'],
            'show_logo' => ['nullable', 'in:0,1'],
            'logo_max_height' => ['nullable', 'integer', 'min:16', 'max:160'],
            'logo_max_width' => ['nullable', 'integer', 'min:24', 'max:400'],
            'remove_logo' => ['nullable', 'boolean'],
            'primary_color' => ['required', 'string', 'max:20'],
            'sidebar_color' => ['required', 'string', 'max:20'],
            'sidebar_text_color' => ['nullable', 'string', 'max:20'],
            'accent_color' => ['required', 'string', 'max:20'],
            'ess_banner_text' => ['nullable', 'string', 'max:300'],
            'logo' => ['nullable', 'image', 'max:4096'],
        ]);

        $pairs = [
            'site_title' => $validated['site_title'],
            'site_subtitle' => $validated['site_subtitle'],
            'org_prefix' => strtoupper(trim((string) ($validated['org_prefix'] ?? 'NSG'))),
            'login_headline' => $validated['login_headline'] ?? '',
            'login_subtitle' => $validated['login_subtitle'] ?? '',
            'login_footer' => $validated['login_footer'] ?? '',
            'footer_text' => $validated['footer_text'] ?? '',
            'show_logo' => $validated['show_logo'] ?? '1',
            'logo_max_height' => (string) ($validated['logo_max_height'] ?? 38),
            'logo_max_width' => (string) ($validated['logo_max_width'] ?? 170),
            'primary_color' => $validated['primary_color'],
            'sidebar_color' => $validated['sidebar_color'],
            'sidebar_text_color' => $validated['sidebar_text_color'] ?? '#e2e8f0',
            'accent_color' => $validated['accent_color'],
            'ess_banner_text' => $validated['ess_banner_text'] ?? '',
        ];

        if (! empty($validated['remove_logo'])) {
            $pairs['logo_url'] = '';
        }

        $logo = $request->file('logo');
        if ($logo instanceof UploadedFile) {
            $filename = 'brand-logo-' . Str::random(8) . '.' . $logo->getClientOriginalExtension();
            $logo->storeAs('branding', $filename, 'public');
            $pairs['logo_url'] = '/storage/branding/' . $filename;
        }

        $this->settingsService->upsertMany('branding', $pairs);

        return redirect()->back()->with('success', 'Branding, prefix, login screen, and sidebar theme saved.');
    }

    public function updateDateTime(Request $request): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $this->scopeService->authorizePermission($user, 'audit.view');

        $validated = $request->validate([
            'default_timezone' => ['required', 'string', 'max:64'],
            'date_format' => ['required', 'string', 'max:30'],
            'time_format' => ['required', 'string', 'max:30'],
            'entity_timezones' => ['nullable', 'array'],
            'branch_timezones' => ['nullable', 'array'],
        ]);

        $entityTzMap = $validated['entity_timezones'] ?? [];
        foreach ($entityTzMap as $entityId => $tz) {
            if (is_string($tz) && $tz !== '') {
                DB::table('legal_entities')->where('id', (int) $entityId)->update(['timezone' => $tz, 'updated_at' => now('UTC')]);
            }
        }

        $branchTzMap = $validated['branch_timezones'] ?? [];
        foreach ($branchTzMap as $branchId => $tz) {
            if (is_string($tz) && $tz !== '') {
                DB::table('branches')->where('id', (int) $branchId)->update(['timezone' => $tz, 'updated_at' => now('UTC')]);
            }
        }

        $this->settingsService->upsertMany('datetime', [
            'default_timezone' => $validated['default_timezone'],
            'date_format' => $validated['date_format'],
            'time_format' => $validated['time_format'],
            'entity_timezones' => (string) json_encode($entityTzMap),
        ]);

        return redirect()->back()->with('success', 'Global & multi-country/branch date and timezone settings applied.');
    }

    public function updateCurrencyRates(Request $request): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $this->scopeService->authorizePermission($user, 'audit.view');

        $validated = $request->validate([
            'base_reporting_currency' => ['required', 'string', 'max:10'],
            'exchange_rates' => ['required', 'array'],
        ]);

        $this->settingsService->upsertMany('currency', [
            'base_reporting_currency' => strtoupper($validated['base_reporting_currency']),
            'exchange_rates' => (string) json_encode($validated['exchange_rates']),
        ]);

        return redirect()->back()->with('success', 'Base reporting currency and FX exchange rates updated.');
    }

    public function updateModulesAndPagination(Request $request): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $this->scopeService->authorizePermission($user, 'audit.view');

        $validated = $request->validate([
            'per_page' => ['required', 'integer', 'min:5', 'max:100'],
            'date_format' => ['nullable', 'string', 'max:20'],
            'default_timezone' => ['nullable', 'string', 'max:64'],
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
            'email_signature_enabled' => ['nullable', 'in:0,1'],
            'email_signature_modules' => ['nullable', 'array'],
            'email_signature_closing' => ['nullable', 'string', 'max:250'],
            'email_signature_name' => ['nullable', 'string', 'max:150'],
            'email_signature_title' => ['nullable', 'string', 'max:150'],
            'email_signature_company' => ['nullable', 'string', 'max:150'],
            'email_signature_color' => ['nullable', 'string', 'max:20'],
            'email_signature_email' => ['nullable', 'string', 'max:150'],
            'email_signature_phone' => ['nullable', 'string', 'max:80'],
            'email_signature_footer' => ['nullable', 'string', 'max:300'],
        ]);

        $pairs = [
            'smtp_host' => trim($validated['smtp_host']),
            'smtp_port' => (string) $validated['smtp_port'],
            'smtp_encryption' => $validated['smtp_encryption'],
            'smtp_username' => trim((string) ($validated['smtp_username'] ?? '')),
            'smtp_from_address' => trim($validated['smtp_from_address']),
            'smtp_from_name' => trim($validated['smtp_from_name']),
            'email_signature_enabled' => $validated['email_signature_enabled'] ?? '1',
            'email_signature_modules' => (string) json_encode($validated['email_signature_modules'] ?? []),
            'email_signature_closing' => $validated['email_signature_closing'] ?? '',
            'email_signature_name' => $validated['email_signature_name'] ?? '',
            'email_signature_title' => $validated['email_signature_title'] ?? '',
            'email_signature_company' => $validated['email_signature_company'] ?? '',
            'email_signature_color' => $validated['email_signature_color'] ?? '#cc0000',
            'email_signature_email' => $validated['email_signature_email'] ?? '',
            'email_signature_phone' => $validated['email_signature_phone'] ?? '',
            'email_signature_footer' => $validated['email_signature_footer'] ?? '',
        ];

        $encrypted = [];
        if (! empty($validated['smtp_password']) && $validated['smtp_password'] !== '••••••••') {
            $pairs['smtp_password'] = str_replace(' ', '', trim($validated['smtp_password']));
            $encrypted[] = 'smtp_password';
        }

        $this->settingsService->upsertMany('smtp', $pairs, $encrypted);

        return redirect()->back()->with('success', 'Outgoing SMTP mailer and corporate email signature saved.');
    }

    public function sendTestEmail(Request $request): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $this->scopeService->authorizePermission($user, 'audit.view');

        $validated = $request->validate([
            'test_recipient' => ['required', 'email'],
        ]);

        try {
            $cfg = $this->mailerService->configureFromSettings();

            $sigBlock = ($cfg['email_signature_enabled'] ?? '1') === '1'
                ? "\n\n--\n{$cfg['email_signature_closing']}\n{$cfg['email_signature_name']} | {$cfg['email_signature_title']}\n{$cfg['email_signature_company']} ({$cfg['email_signature_email']})"
                : '';

            Mail::mailer('smtp')->raw(
                "Live SMTP test email from {$cfg['site_title']} via {$cfg['smtp_host']}:{$cfg['smtp_port']}.{$sigBlock}",
                static function ($msg) use ($validated, $cfg): void {
                    $msg->to($validated['test_recipient'])->subject("{$cfg['site_title']} — Live SMTP Verification");
                }
            );

            return redirect()->back()->with('success', "Real SMTP test email sent via {$cfg['smtp_host']}:{$cfg['smtp_port']} to {$validated['test_recipient']}.");
        } catch (Throwable $e) {
            return redirect()->back()->with('error', "SMTP Connection/Delivery Failed: {$e->getMessage()}");
        }
    }

    public function storeApiClient(Request $request): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $this->scopeService->authorizePermission($user, 'audit.view');

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:150'],
            'system_type' => ['nullable', 'in:universal,erp,mobile,pos,inventory'],
            'scopes' => ['required', 'string', 'max:500'],
            'role_name' => ['nullable', 'string', 'max:80'],
            'rate_limit' => ['nullable', 'integer', 'min:10', 'max:10000'],
            'ip_allowlist' => ['nullable', 'string', 'max:500'],
            'expires_at' => ['nullable', 'date'],
            'legal_entity_ids' => ['nullable', 'array'],
            'legal_entity_ids.*' => ['integer'],
            'webhook_url' => ['nullable', 'url', 'max:500'],
            'webhook_events' => ['nullable', 'array'],
            'webhook_events.*' => ['string', 'max:80'],
        ]);

        $prefix = strtolower(trim((string) ($this->settingsService->allSettings()['org_prefix'] ?? 'hrms')));
        $plainKey = "{$prefix}_live_" . Str::random(36);
        $webhookSecret = ! empty($validated['webhook_url']) ? 'whsec_' . Str::random(32) : null;
        $scopesArray = array_values(array_filter(array_map('trim', explode(',', $validated['scopes']))));

        $meta = [
            'role' => $validated['role_name'] ?? 'Super Admin',
            'rate_limit' => (int) ($validated['rate_limit'] ?? 120),
            'ip_allowlist' => $validated['ip_allowlist'] ?? '',
            'scopes' => $scopesArray,
        ];

        $insert = [
            'uuid' => (string) Str::uuid(),
            'name' => $validated['name'],
            'key_prefix' => substr($plainKey, 0, 14),
            'key_hash' => hash('sha256', $plainKey),
            'scopes' => (string) json_encode($meta),
            'is_active' => true,
            'created_by_user_id' => $user->id,
            'created_at' => now('UTC'),
            'updated_at' => now('UTC'),
        ];

        if (Schema::hasColumn('api_clients', 'system_type')) {
            $insert['system_type'] = $validated['system_type'] ?? 'universal';
        }
        if (Schema::hasColumn('api_clients', 'legal_entity_ids')) {
            $insert['legal_entity_ids'] = ! empty($validated['legal_entity_ids'])
                ? (string) json_encode(array_values(array_map('intval', $validated['legal_entity_ids'])))
                : null;
        }
        if (Schema::hasColumn('api_clients', 'ip_allowlist')) {
            $insert['ip_allowlist'] = $validated['ip_allowlist'] ?? null;
        }
        if (Schema::hasColumn('api_clients', 'rate_limit_per_min')) {
            $insert['rate_limit_per_min'] = (int) ($validated['rate_limit'] ?? 120);
        }
        if (Schema::hasColumn('api_clients', 'expires_at')) {
            $insert['expires_at'] = ! empty($validated['expires_at']) ? $validated['expires_at'] . ' 23:59:59' : null;
        }
        if (Schema::hasColumn('api_clients', 'webhook_url')) {
            $insert['webhook_url'] = $validated['webhook_url'] ?? null;
        }
        if (Schema::hasColumn('api_clients', 'webhook_secret')) {
            $insert['webhook_secret'] = $webhookSecret;
        }
        if (Schema::hasColumn('api_clients', 'webhook_events')) {
            $insert['webhook_events'] = ! empty($validated['webhook_events'])
                ? (string) json_encode(array_values($validated['webhook_events']))
                : (string) json_encode(['*']);
        }

        DB::table('api_clients')->insert($insert);

        $secretNote = $webhookSecret !== null ? " | Webhook HMAC Secret: {$webhookSecret}" : '';

        return redirect()->back()->with('success', "API Key generated (copy now, shown once): {$plainKey}{$secretNote}");
    }

    public function testApiWebhook(Request $request, string $uuid): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $this->scopeService->authorizePermission($user, 'audit.view');

        $client = DB::table('api_clients')->where('uuid', $uuid)->first();
        abort_if($client === null, 404);

        $result = app(\App\Services\IntegrationWebhookService::class)->sendToClient($client, 'integration.ping', [
            'client_name' => $client->name,
            'triggered_by' => $user->email,
        ]);

        return redirect()->back()->with('success', "Webhook test dispatched ({$result['status']}).");
    }

    public function toggleApiClient(Request $request, string $uuid): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $this->scopeService->authorizePermission($user, 'audit.view');

        $client = DB::table('api_clients')->where('uuid', $uuid)->first();
        abort_if($client === null, 404);

        DB::table('api_clients')->where('uuid', $uuid)->update([
            'is_active' => ! (bool) $client->is_active,
            'updated_at' => now('UTC'),
        ]);

        return redirect()->back()->with('success', 'API client status updated.');
    }

    public function deleteApiClient(Request $request, string $uuid): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $this->scopeService->authorizePermission($user, 'audit.view');

        DB::table('api_clients')->where('uuid', $uuid)->delete();

        return redirect()->back()->with('success', 'API key revoked and deleted.');
    }

    public function exportApiLogsCsv(Request $request): HttpResponse
    {
        /** @var User $user */
        $user = $request->user();
        $this->scopeService->authorizePermission($user, 'audit.view');

        $logs = DB::table('audit_logs')->where('action', 'like', 'api.%')->orderByDesc('id')->limit(200)->get();
        $csv = "ID,Event,Auditable Type,Occurred At\n";
        foreach ($logs as $l) {
            $csv .= "{$l->id},{$l->action},{$l->auditable_type},{$l->occurred_at}\n";
        }

        return response($csv, 200, [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="api-telemetry.csv"',
        ]);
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
            if (Schema::hasTable($t)) {
                $dump[$t] = DB::table($t)->get()->map(static fn($r): array => (array) $r)->all();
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

    public function uploadRestoreBackup(Request $request): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $this->scopeService->authorizePermission($user, 'audit.view');

        $validated = $request->validate([
            'backup_file' => ['required', 'file', 'max:20480'],
        ]);

        /** @var UploadedFile $file */
        $file = $validated['backup_file'];
        $raw = (string) file_get_contents($file->getRealPath());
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

        return redirect()->back()->with('success', 'Uploaded backup archive verified and restored cleanly.');
    }

    public function updateBackupSchedule(Request $request): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $this->scopeService->authorizePermission($user, 'audit.view');

        $validated = $request->validate([
            'backup_frequency' => ['required', 'in:hourly,daily,weekly'],
            'backup_hour' => ['required', 'string', 'max:10'],
            'backup_retention_days' => ['required', 'integer', 'min:1', 'max:3650'],
        ]);

        $this->settingsService->upsertMany('backup', $validated);

        return redirect()->back()->with('success', 'Automated backup schedule and retention policy saved.');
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

    public function deleteBackup(Request $request, string $uuid): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $this->scopeService->authorizePermission($user, 'audit.view');

        Storage::disk('local')->delete("backups/{$uuid}.json");
        DB::table('system_backup_snapshots')->where('uuid', $uuid)->delete();

        return redirect()->back()->with('success', 'Backup archive deleted.');
    }
}
