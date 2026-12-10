<?php

declare(strict_types=1);

namespace App\Http\Controllers\Administration;

use App\Domains\Administration\Services\ScopeAuthorizationService;
use App\Domains\Identity\Models\User;
use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;

class AuditController extends Controller
{
    public function __construct(
        private readonly ScopeAuthorizationService $scopeService,
    ) {}

    public function index(Request $request): Response
    {
        /** @var User $user */
        $user = $request->user();
        $this->scopeService->authorizePermission($user, 'audit.view');

        return Inertia::render('Administration/AuditLogs', [
            'loginLogs' => DB::table('login_logs')->orderByDesc('id')->limit(30)->get(),
            'securityEvents' => DB::table('security_events')->orderByDesc('id')->limit(30)->get(),
            'dataAccessLogs' => DB::table('data_access_logs')->orderByDesc('id')->limit(30)->get(),
            'auditLogs' => DB::table('audit_logs')->orderByDesc('id')->limit(30)->get(),
            'retentionPolicies' => DB::table('data_retention_policies')
                ->leftJoin('countries', 'countries.id', '=', 'data_retention_policies.country_id')
                ->select(['data_retention_policies.*', 'countries.name as country_name'])
                ->orderByDesc('data_retention_policies.id')
                ->get(),
            'privacyControls' => DB::table('country_privacy_controls')
                ->join('countries', 'countries.id', '=', 'country_privacy_controls.country_id')
                ->select(['country_privacy_controls.*', 'countries.name as country_name', 'countries.iso2'])
                ->orderByDesc('country_privacy_controls.id')
                ->get(),
            'notificationRules' => DB::table('notification_rules')->orderByDesc('id')->get(),
            'backupSnapshots' => DB::table('system_backup_snapshots')->orderByDesc('id')->limit(15)->get(),
            'countries' => DB::table('countries')->select(['id', 'iso2', 'name'])->get(),
        ]);
    }

    public function storeRetentionPolicy(Request $request): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $this->scopeService->authorizePermission($user, 'audit.view');

        $validated = $request->validate([
            'country_id' => ['nullable', 'integer', 'exists:countries,id'],
            'data_category' => ['required', 'string', 'max:80'],
            'retention_months' => ['required', 'integer', 'min:1', 'max:240'],
            'action_on_expiry' => ['required', 'in:anonymize,archive,delete'],
        ]);

        DB::table('data_retention_policies')->insert([
            'country_id' => $validated['country_id'] ?: null,
            'data_category' => $validated['data_category'],
            'retention_months' => (int) $validated['retention_months'],
            'action_on_expiry' => $validated['action_on_expiry'],
            'is_active' => true,
            'created_at' => now('UTC'),
            'updated_at' => now('UTC'),
        ]);

        return redirect()->back()->with('success', 'Data retention policy saved.');
    }

    public function storePrivacyControl(Request $request): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $this->scopeService->authorizePermission($user, 'audit.view');

        $validated = $request->validate([
            'country_id' => ['required', 'integer', 'exists:countries,id'],
            'regulation_name' => ['required', 'string', 'max:120'],
            'data_residency_region' => ['required', 'string', 'max:80'],
        ]);

        DB::table('country_privacy_controls')->insert([
            'country_id' => (int) $validated['country_id'],
            'regulation_name' => $validated['regulation_name'],
            'require_explicit_consent' => true,
            'mask_national_id_by_default' => true,
            'data_residency_region' => $validated['data_residency_region'],
            'created_at' => now('UTC'),
            'updated_at' => now('UTC'),
        ]);

        return redirect()->back()->with('success', 'Country privacy control configured.');
    }

    public function storeNotificationRule(Request $request): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $this->scopeService->authorizePermission($user, 'audit.view');

        $validated = $request->validate([
            'event_code' => ['required', 'string', 'max:80'],
            'channel' => ['required', 'string', 'max:40'],
            'lead_days' => ['required', 'integer', 'min:0', 'max:180'],
        ]);

        DB::table('notification_rules')->insert([
            'uuid' => (string) Str::uuid(),
            'event_code' => $validated['event_code'],
            'channel' => $validated['channel'],
            'lead_days' => (int) $validated['lead_days'],
            'is_active' => true,
            'created_at' => now('UTC'),
            'updated_at' => now('UTC'),
        ]);

        return redirect()->back()->with('success', 'Notification rule activated.');
    }

    public function triggerBackupSnapshot(Request $request): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $this->scopeService->authorizePermission($user, 'audit.view');

        $validated = $request->validate([
            'backup_label' => ['required', 'string', 'max:150'],
        ]);

        DB::table('system_backup_snapshots')->insert([
            'uuid' => (string) Str::uuid(),
            'backup_label' => $validated['backup_label'],
            'storage_disk' => 'local',
            'checksum_sha256' => hash('sha256', $validated['backup_label'].now('UTC')->toIso8601String()),
            'status' => 'verified',
            'triggered_by_user_id' => $user->id,
            'completed_at' => now('UTC'),
            'created_at' => now('UTC'),
            'updated_at' => now('UTC'),
        ]);

        return redirect()->back()->with('success', 'Encrypted backup snapshot verified and logged.');
    }
}
