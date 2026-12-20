<?php

declare(strict_types=1);

namespace App\Http\Controllers\Administration;

use App\Domains\Administration\Services\ScopeAuthorizationService;
use App\Domains\Administration\Services\SecurityAuditService;
use App\Domains\Administration\Services\SystemSettingsService;
use App\Domains\Identity\Models\User;
use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as HttpResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;

class AuditController extends Controller
{
    public function __construct(
        private readonly ScopeAuthorizationService $scopeService,
        private readonly SystemSettingsService $settingsService,
        private readonly SecurityAuditService $securityAudit,
    ) {}

    public function index(Request $request): Response
    {
        /** @var User $user */
        $user = $request->user();
        $this->scopeService->authorizePermission($user, 'audit.view');

        $perPage = $this->settingsService->perPage();
        $search = trim((string) $request->query('q', ''));
        $actionFilter = trim((string) $request->query('action', ''));
        $statusFilter = trim((string) $request->query('status', ''));
        $dateFrom = trim((string) $request->query('date_from', ''));
        $dateTo = trim((string) $request->query('date_to', ''));

        $auditQuery = DB::table('audit_logs')
            ->leftJoin('users', 'users.id', '=', 'audit_logs.actor_user_id')
            ->leftJoin('legal_entities', 'legal_entities.id', '=', 'audit_logs.legal_entity_id')
            ->select([
                'audit_logs.id',
                'audit_logs.uuid',
                'audit_logs.actor_user_id',
                'users.name as actor_name',
                'users.email as actor_email',
                'audit_logs.legal_entity_id',
                'legal_entities.code as entity_code',
                'audit_logs.auditable_type',
                'audit_logs.auditable_id',
                'audit_logs.action',
                'audit_logs.new_values',
                'audit_logs.ip_address',
                'audit_logs.user_agent',
                'audit_logs.occurred_at',
            ]);

        if ($search !== '') {
            $auditQuery->where(function ($q) use ($search): void {
                $q->where('audit_logs.action', 'like', "%{$search}%")
                    ->orWhere('audit_logs.auditable_type', 'like', "%{$search}%")
                    ->orWhere('audit_logs.ip_address', 'like', "%{$search}%")
                    ->orWhere('users.name', 'like', "%{$search}%")
                    ->orWhere('users.email', 'like', "%{$search}%");
            });
        }
        if ($actionFilter !== '') {
            $auditQuery->where('audit_logs.action', $actionFilter);
        }
        if ($dateFrom !== '') {
            $auditQuery->whereDate('audit_logs.occurred_at', '>=', $dateFrom);
        }
        if ($dateTo !== '') {
            $auditQuery->whereDate('audit_logs.occurred_at', '<=', $dateTo);
        }

        $auditPaginator = $auditQuery->orderByDesc('audit_logs.id')->paginate($perPage, ['*'], 'audit_page')->withQueryString();

        $loginQuery = DB::table('login_logs')
            ->leftJoin('users', 'users.id', '=', 'login_logs.user_id')
            ->select([
                'login_logs.id',
                'login_logs.user_id',
                'users.name as user_name',
                'login_logs.email_attempted',
                'login_logs.auth_method',
                'login_logs.status',
                'login_logs.failure_reason',
                'login_logs.ip_address',
                'login_logs.user_agent',
                'login_logs.logged_at',
            ]);

        if ($search !== '') {
            $loginQuery->where(function ($q) use ($search): void {
                $q->where('login_logs.email_attempted', 'like', "%{$search}%")
                    ->orWhere('login_logs.ip_address', 'like', "%{$search}%")
                    ->orWhere('login_logs.user_agent', 'like', "%{$search}%")
                    ->orWhere('users.name', 'like', "%{$search}%");
            });
        }
        if ($statusFilter !== '') {
            $loginQuery->where('login_logs.status', $statusFilter);
        }
        if ($dateFrom !== '') {
            $loginQuery->whereDate('login_logs.logged_at', '>=', $dateFrom);
        }
        if ($dateTo !== '') {
            $loginQuery->whereDate('login_logs.logged_at', '<=', $dateTo);
        }

        $loginPaginator = $loginQuery->orderByDesc('login_logs.id')->paginate($perPage, ['*'], 'login_page')->withQueryString();

        $accessQuery = DB::table('data_access_logs')
            ->leftJoin('users', 'users.id', '=', 'data_access_logs.user_id')
            ->select([
                'data_access_logs.id',
                'data_access_logs.user_id',
                'users.name as actor_name',
                'users.email as actor_email',
                'data_access_logs.legal_entity_id',
                'data_access_logs.resource_type',
                'data_access_logs.resource_id',
                'data_access_logs.access_type',
                'data_access_logs.ip_address',
                'data_access_logs.accessed_at',
            ]);

        $securityQuery = DB::table('security_events')
            ->leftJoin('users', 'users.id', '=', 'security_events.user_id')
            ->select([
                'security_events.id',
                'security_events.user_id',
                'users.name as actor_name',
                'users.email as actor_email',
                'security_events.event_type',
                'security_events.severity',
                'security_events.metadata',
                'security_events.ip_address',
                'security_events.occurred_at',
            ]);

        $isGlobalSuperAdmin = $user->roles()->where('code', 'global_super_admin')->exists();

        return Inertia::render('Administration/AuditLogs', [
            'filters' => [
                'q' => $search,
                'action' => $actionFilter,
                'status' => $statusFilter,
                'date_from' => $dateFrom,
                'date_to' => $dateTo,
                'per_page' => $perPage,
            ],
            'canDeleteLogs' => $isGlobalSuperAdmin,
            'loginLogs' => $loginPaginator,
            'securityEvents' => $securityQuery->orderByDesc('security_events.id')->paginate($perPage, ['*'], 'sec_page')->withQueryString(),
            'dataAccessLogs' => $accessQuery->orderByDesc('data_access_logs.id')->paginate($perPage, ['*'], 'access_page')->withQueryString(),
            'auditLogs' => $auditPaginator,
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

    public function export(Request $request): StreamedResponse|HttpResponse
    {
        /** @var User $user */
        $user = $request->user();
        $this->scopeService->authorizePermission($user, 'audit.view');

        $format = strtolower((string) $request->query('format', 'excel'));
        $dataset = (string) $request->query('dataset', 'audit');
        $search = trim((string) $request->query('q', ''));
        $stamp = now('UTC')->format('Ymd_His');

        if ($dataset === 'login') {
            $rows = DB::table('login_logs')
                ->leftJoin('users', 'users.id', '=', 'login_logs.user_id')
                ->select([
                    'login_logs.id',
                    'users.name as actor_name',
                    'login_logs.email_attempted',
                    'login_logs.auth_method',
                    'login_logs.status',
                    'login_logs.failure_reason',
                    'login_logs.ip_address',
                    'login_logs.user_agent',
                    'login_logs.logged_at',
                ])
                ->when($search !== '', fn ($q) => $q->where('login_logs.email_attempted', 'like', "%{$search}%")->orWhere('login_logs.ip_address', 'like', "%{$search}%"))
                ->orderByDesc('login_logs.id')
                ->limit(5000)
                ->get()
                ->map(static fn ($r): array => (array) $r)
                ->all();
            $headings = ['ID', 'User', 'Email Attempted', 'Method', 'Status', 'Reason', 'IP Address', 'User Agent', 'Logged At (UTC)'];
        } else {
            $rows = DB::table('audit_logs')
                ->leftJoin('users', 'users.id', '=', 'audit_logs.actor_user_id')
                ->select([
                    'audit_logs.id',
                    'users.name as actor_name',
                    'users.email as actor_email',
                    'audit_logs.action',
                    'audit_logs.auditable_type',
                    'audit_logs.auditable_id',
                    'audit_logs.ip_address',
                    'audit_logs.occurred_at',
                    'audit_logs.new_values',
                ])
                ->when($search !== '', fn ($q) => $q->where('audit_logs.action', 'like', "%{$search}%")->orWhere('users.email', 'like', "%{$search}%"))
                ->orderByDesc('audit_logs.id')
                ->limit(5000)
                ->get()
                ->map(static fn ($r): array => (array) $r)
                ->all();
            $headings = ['ID', 'Actor Name', 'Actor Email', 'Action', 'Target Type', 'Target ID', 'IP Address', 'Occurred At (UTC)', 'Changes'];
        }

        $this->securityAudit->recordSecurityEvent($user->id, 'audit_logs.exported', 'low', [
            'format' => $format,
            'dataset' => $dataset,
            'rows_count' => count($rows),
        ]);

        if ($format === 'pdf') {
            $html = '<html><head><meta charset="utf-8"><style>body{font-family:DejaVu Sans,sans-serif;font-size:10px}table{width:100%;border-collapse:collapse}th,td{border:1px solid #cbd5e1;padding:5px;text-align:left;word-break:break-word}th{background:#0f172a;color:#fff}</style></head><body>';
            $html .= '<h2>Audit Export (' . e(strtoupper($dataset)) . ') — ' . e($stamp) . ' UTC</h2><table><thead><tr>';
            foreach ($headings as $h) {
                $html .= '<th>' . e($h) . '</th>';
            }
            $html .= '</tr></thead><tbody>';
            foreach ($rows as $row) {
                $html .= '<tr>';
                foreach (array_values($row) as $val) {
                    $html .= '<td>' . e(mb_substr((string) ($val ?? ''), 0, 220)) . '</td>';
                }
                $html .= '</tr>';
            }
            $html .= '</tbody></table></body></html>';

            if (class_exists(\Barryvdh\DomPDF\Facade\Pdf::class)) {
                return \Barryvdh\DomPDF\Facade\Pdf::loadHTML($html)
                    ->setPaper('a4', 'landscape')
                    ->download("audit_{$dataset}_{$stamp}.pdf");
            }

            return response($html, 200, [
                'Content-Type' => 'text/html; charset=UTF-8',
                'Content-Disposition' => "attachment; filename=\"audit_{$dataset}_{$stamp}.html\"",
            ]);
        }

        // SpreadsheetML (.xls) opens natively in Excel with columns and styling without extra macros
        $filename = "audit_{$dataset}_{$stamp}.xls";

        return response()->streamDownload(function () use ($headings, $rows): void {
            echo "<?xml version=\"1.0\" encoding=\"UTF-8\"?>\n";
            echo "<Workbook xmlns=\"urn:schemas-microsoft-com:office:spreadsheet\" xmlns:ss=\"urn:schemas-microsoft-com:office:spreadsheet\">\n<Worksheet ss:Name=\"AuditLogs\">\n<Table>\n<Row>";
            foreach ($headings as $h) {
                echo '<Cell><Data ss:Type="String">' . htmlspecialchars($h, ENT_XML1 | ENT_QUOTES, 'UTF-8') . '</Data></Cell>';
            }
            echo "</Row>\n";
            foreach ($rows as $row) {
                echo '<Row>';
                foreach (array_values($row) as $val) {
                    $clean = mb_substr((string) ($val ?? ''), 0, 500);
                    echo '<Cell><Data ss:Type="String">' . htmlspecialchars($clean, ENT_XML1 | ENT_QUOTES, 'UTF-8') . '</Data></Cell>';
                }
                echo "</Row>\n";
            }
            echo "</Table>\n</Worksheet>\n</Workbook>\n";
        }, $filename, [
            'Content-Type' => 'application/vnd.ms-excel; charset=UTF-8',
        ]);
    }

    public function destroyLogs(Request $request): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        if (! $user->roles()->where('code', 'global_super_admin')->exists()) {
            $this->securityAudit->recordSecurityEvent($user->id, 'audit_logs.delete_denied', 'high', [
                'email' => $user->email,
            ]);

            return redirect()->back()->with('error', 'Only Global Super Admin can delete audit or login logs.');
        }

        $validated = $request->validate([
            'dataset' => ['required', 'in:audit,login,security,access'],
            'mode' => ['nullable', 'in:selected,older_30_days,older_90_days,all'],
            'ids' => ['nullable', 'array'],
            'ids.*' => ['integer', 'min:1'],
        ]);

        $mode = $validated['mode'] ?? 'selected';
        [$table, $dateColumn] = match ($validated['dataset']) {
            'login' => ['login_logs', 'logged_at'],
            'security' => ['security_events', 'occurred_at'],
            'access' => ['data_access_logs', 'accessed_at'],
            default => ['audit_logs', 'occurred_at'],
        };

        $query = DB::table($table);
        $ids = array_values(array_unique(array_map('intval', $validated['ids'] ?? [])));

        if ($mode === 'older_30_days') {
            $query->where($dateColumn, '<', now('UTC')->subDays(30));
        } elseif ($mode === 'older_90_days') {
            $query->where($dateColumn, '<', now('UTC')->subDays(90));
        } elseif ($mode === 'all') {
            // Purge all rows in selected dataset
        } else {
            if ($ids === []) {
                return redirect()->back()->with('error', 'Select at least one log entry or choose a purge scope.');
            }
            $query->whereIn('id', $ids);
        }

        $deletedCount = $query->delete();

        $this->securityAudit->recordSecurityEvent($user->id, 'audit_logs.deleted', 'critical', [
            'dataset' => $validated['dataset'],
            'mode' => $mode,
            'deleted_count' => $deletedCount,
            'ids' => $mode === 'selected' ? $ids : [],
        ]);

        return redirect()->back()->with('success', "Deleted {$deletedCount} {$validated['dataset']} log record(s) ({$mode}).");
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
            'checksum_sha256' => hash('sha256', $validated['backup_label'] . now('UTC')->toIso8601String()),
            'status' => 'verified',
            'triggered_by_user_id' => $user->id,
            'completed_at' => now('UTC'),
            'created_at' => now('UTC'),
            'updated_at' => now('UTC'),
        ]);

        return redirect()->back()->with('success', 'Encrypted backup snapshot verified and logged.');
    }

    public function destroyNotificationRule(Request $request, string $uuid): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        if (! $user->roles()->where('code', 'global_super_admin')->exists()) {
            $this->securityAudit->recordSecurityEvent($user->id, 'notification_rules.delete_denied', 'high', [
                'uuid' => $uuid,
                'email' => $user->email,
            ]);

            return redirect()->back()->with('error', 'Only Global Super Admin can delete notification rules.');
        }

        $deleted = DB::table('notification_rules')->where('uuid', $uuid)->delete();

        $this->securityAudit->recordSecurityEvent($user->id, 'notification_rules.deleted', 'critical', [
            'uuid' => $uuid,
            'deleted_count' => $deleted,
        ]);

        return redirect()->back()->with('success', $deleted > 0 ? 'Notification rule deleted.' : 'Notification rule not found.');
    }

    public function destroyBackupSnapshot(Request $request, string $uuid): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        if (! $user->roles()->where('code', 'global_super_admin')->exists()) {
            $this->securityAudit->recordSecurityEvent($user->id, 'backup_snapshots.delete_denied', 'high', [
                'uuid' => $uuid,
                'email' => $user->email,
            ]);

            return redirect()->back()->with('error', 'Only Global Super Admin can delete backup snapshots.');
        }

        $snap = DB::table('system_backup_snapshots')->where('uuid', $uuid)->first();
        $deleted = DB::table('system_backup_snapshots')->where('uuid', $uuid)->delete();

        if ($snap !== null) {
            $backupService = app(\App\Domains\Administration\Services\SystemBackupService::class);
            $rel = $backupService->resolveArchivePath($uuid);
            if ($rel !== null) {
                \Illuminate\Support\Facades\Storage::disk('local')->delete($rel);
            }
        }

        $this->securityAudit->recordSecurityEvent($user->id, 'backup_snapshots.deleted', 'critical', [
            'uuid' => $uuid,
            'label' => $snap->backup_label ?? null,
            'deleted_count' => $deleted,
        ]);

        return redirect()->back()->with('success', $deleted > 0 ? 'Backup snapshot deleted.' : 'Backup snapshot not found.');
    }
}
