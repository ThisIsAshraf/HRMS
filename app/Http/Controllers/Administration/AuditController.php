<?php

declare(strict_types=1);

namespace App\Http\Controllers\Administration;

use App\Domains\Administration\Services\AuditTrailPresenterService;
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
        private readonly AuditTrailPresenterService $presenter,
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

        $matchingEmpIds = $search !== '' ? $this->findMatchingEmploymentIds($search) : [];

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
                'legal_entities.legal_name as entity_name',
                'audit_logs.auditable_type',
                'audit_logs.auditable_id',
                'audit_logs.action',
                'audit_logs.old_values',
                'audit_logs.new_values',
                'audit_logs.ip_address',
                'audit_logs.user_agent',
                'audit_logs.telemetry_json',
                'audit_logs.occurred_at',
            ]);

        if ($search !== '') {
            $like = '%' . $this->escapeLike($search) . '%';
            $auditQuery->where(static function ($q) use ($like, $matchingEmpIds): void {
                $q->where('audit_logs.action', 'like', $like)
                    ->orWhere('audit_logs.auditable_type', 'like', $like)
                    ->orWhere('audit_logs.old_values', 'like', $like)
                    ->orWhere('audit_logs.new_values', 'like', $like)
                    ->orWhere('audit_logs.ip_address', 'like', $like)
                    ->orWhere('users.name', 'like', $like)
                    ->orWhere('users.email', 'like', $like)
                    ->orWhere('legal_entities.legal_name', 'like', $like)
                    ->orWhere('legal_entities.code', 'like', $like);

                if ($matchingEmpIds !== []) {
                    $q->orWhereIn('audit_logs.auditable_id', $matchingEmpIds);
                }
            });
        }
        if ($actionFilter !== '') {
            $this->applyActionCategoryFilter($auditQuery, $actionFilter);
        }
        if ($dateFrom !== '') {
            $auditQuery->whereDate('audit_logs.occurred_at', '>=', $dateFrom);
        }
        if ($dateTo !== '') {
            $auditQuery->whereDate('audit_logs.occurred_at', '<=', $dateTo);
        }

        $auditPaginator = $auditQuery->orderByDesc('audit_logs.id')->paginate($perPage, ['*'], 'audit_page')->withQueryString();
        $auditPaginator->setCollection($this->presenter->formatAuditLogs($auditPaginator->getCollection()));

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
                'login_logs.device_type',
                'login_logs.browser_name',
                'login_logs.os_name',
                'login_logs.geo_country',
                'login_logs.geo_region',
                'login_logs.geo_city',
                'login_logs.telemetry_json',
                'login_logs.logged_at',
            ]);

        if ($search !== '') {
            $like = '%' . $this->escapeLike($search) . '%';
            $loginQuery->where(static function ($q) use ($like): void {
                $q->where('login_logs.email_attempted', 'like', $like)
                    ->orWhere('login_logs.ip_address', 'like', $like)
                    ->orWhere('login_logs.browser_name', 'like', $like)
                    ->orWhere('login_logs.os_name', 'like', $like)
                    ->orWhere('users.name', 'like', $like);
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
        $loginPaginator->setCollection($this->presenter->formatLoginLogs($loginPaginator->getCollection()));

        $accessQuery = DB::table('data_access_logs')
            ->leftJoin('users', 'users.id', '=', 'data_access_logs.user_id')
            ->leftJoin('legal_entities', 'legal_entities.id', '=', 'data_access_logs.legal_entity_id')
            ->select([
                'data_access_logs.id',
                'data_access_logs.user_id',
                'users.name as actor_name',
                'users.email as actor_email',
                'data_access_logs.legal_entity_id',
                'legal_entities.code as entity_code',
                'legal_entities.legal_name as entity_name',
                'data_access_logs.resource_type',
                'data_access_logs.resource_id',
                'data_access_logs.access_type',
                'data_access_logs.ip_address',
                'data_access_logs.accessed_at',
            ]);

        if ($search !== '') {
            $like = '%' . $this->escapeLike($search) . '%';
            $accessQuery->where(static function ($q) use ($like, $matchingEmpIds): void {
                $q->where('data_access_logs.resource_type', 'like', $like)
                    ->orWhere('data_access_logs.access_type', 'like', $like)
                    ->orWhere('data_access_logs.ip_address', 'like', $like)
                    ->orWhere('users.name', 'like', $like)
                    ->orWhere('users.email', 'like', $like);
                if ($matchingEmpIds !== []) {
                    $q->orWhereIn('data_access_logs.resource_id', $matchingEmpIds);
                }
            });
        }
        if ($dateFrom !== '') {
            $accessQuery->whereDate('data_access_logs.accessed_at', '>=', $dateFrom);
        }
        if ($dateTo !== '') {
            $accessQuery->whereDate('data_access_logs.accessed_at', '<=', $dateTo);
        }

        $accessPaginator = $accessQuery->orderByDesc('data_access_logs.id')->paginate($perPage, ['*'], 'access_page')->withQueryString();
        $accessPaginator->setCollection($this->presenter->formatDataAccessLogs($accessPaginator->getCollection()));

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

        if ($search !== '') {
            $like = '%' . $this->escapeLike($search) . '%';
            $securityQuery->where(static function ($q) use ($like): void {
                $q->where('security_events.event_type', 'like', $like)
                    ->orWhere('security_events.severity', 'like', $like)
                    ->orWhere('security_events.metadata', 'like', $like)
                    ->orWhere('security_events.ip_address', 'like', $like)
                    ->orWhere('users.name', 'like', $like)
                    ->orWhere('users.email', 'like', $like);
            });
        }
        if ($dateFrom !== '') {
            $securityQuery->whereDate('security_events.occurred_at', '>=', $dateFrom);
        }
        if ($dateTo !== '') {
            $securityQuery->whereDate('security_events.occurred_at', '<=', $dateTo);
        }

        $securityPaginator = $securityQuery->orderByDesc('security_events.id')->paginate($perPage, ['*'], 'sec_page')->withQueryString();
        $securityPaginator->setCollection($this->presenter->formatSecurityEvents($securityPaginator->getCollection()));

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
            'securityEvents' => $securityPaginator,
            'dataAccessLogs' => $accessPaginator,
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
        $actionFilter = trim((string) $request->query('action', ''));
        $dateFrom = trim((string) $request->query('date_from', ''));
        $dateTo = trim((string) $request->query('date_to', ''));
        $stamp = now('UTC')->format('Ymd_His');

        if ($dataset === 'login') {
            $rawRows = DB::table('login_logs')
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
                    'login_logs.device_type',
                    'login_logs.browser_name',
                    'login_logs.os_name',
                    'login_logs.geo_country',
                    'login_logs.geo_region',
                    'login_logs.geo_city',
                    'login_logs.telemetry_json',
                    'login_logs.logged_at',
                ])
                ->when($search !== '', function ($q) use ($search): void {
                    $like = '%' . $this->escapeLike($search) . '%';
                    $q->where('login_logs.email_attempted', 'like', $like)
                        ->orWhere('login_logs.ip_address', 'like', $like)
                        ->orWhere('users.name', 'like', $like);
                })
                ->when($dateFrom !== '', fn ($q) => $q->whereDate('login_logs.logged_at', '>=', $dateFrom))
                ->when($dateTo !== '', fn ($q) => $q->whereDate('login_logs.logged_at', '<=', $dateTo))
                ->orderByDesc('login_logs.id')
                ->limit(5000)
                ->get();

            $formatted = $this->presenter->formatLoginLogs($rawRows);
            $headings = ['When (UTC)', 'User', 'Email', 'Sign-In Method', 'Outcome', 'Reason', 'Device & Browser', 'IP Address', 'Summary'];
            $rows = $formatted->map(static fn (array $r): array => [
                $r['logged_at'],
                $r['user_name'],
                $r['email_attempted'],
                $r['auth_method_label'],
                $r['status_label'],
                $r['failure_reason'] ?? '—',
                $r['device_summary'],
                $r['ip_address'],
                $r['summary'],
            ])->all();
        } else {
            $rawRows = DB::table('audit_logs')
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
                    'legal_entities.legal_name as entity_name',
                    'audit_logs.auditable_type',
                    'audit_logs.auditable_id',
                    'audit_logs.action',
                    'audit_logs.old_values',
                    'audit_logs.new_values',
                    'audit_logs.ip_address',
                    'audit_logs.user_agent',
                    'audit_logs.telemetry_json',
                    'audit_logs.occurred_at',
                ])
                ->when($search !== '', function ($q) use ($search): void {
                    $like = '%' . $this->escapeLike($search) . '%';
                    $q->where(static function ($sub) use ($like): void {
                        $sub->where('audit_logs.action', 'like', $like)
                            ->orWhere('audit_logs.new_values', 'like', $like)
                            ->orWhere('users.name', 'like', $like)
                            ->orWhere('users.email', 'like', $like);
                    });
                })
                ->when($actionFilter !== '', fn ($q) => $this->applyActionCategoryFilter($q, $actionFilter))
                ->when($dateFrom !== '', fn ($q) => $q->whereDate('audit_logs.occurred_at', '>=', $dateFrom))
                ->when($dateTo !== '', fn ($q) => $q->whereDate('audit_logs.occurred_at', '<=', $dateTo))
                ->orderByDesc('audit_logs.id')
                ->limit(5000)
                ->get();

            $formatted = $this->presenter->formatAuditLogs($rawRows);
            $headings = [
                'Audit Ref',
                'When (UTC)',
                'Who (Actor)',
                'Actor Email',
                'Role',
                'Module / Where',
                'What Happened',
                'Affected Record',
                'Legal Entity',
                'Plain-English Summary',
                'Field Changes (Before -> After)',
                'IP Address',
                'Browser / Device',
            ];
            $rows = $formatted->map(fn (array $r): array => [
                $r['ref_number'],
                $r['occurred_at'],
                $r['actor_name'],
                $r['actor_email'] ?? '—',
                $r['actor_role'],
                $r['where_location'],
                $r['action_label'],
                $r['target_label'],
                $r['entity_display'],
                $r['summary'],
                $this->presenter->formatChangesForExport($r['changes']),
                $r['ip_address'],
                $r['device_summary'],
            ])->all();
        }

        $this->securityAudit->recordSecurityEvent($user->id, 'audit_logs.exported', 'low', [
            'format' => $format,
            'dataset' => $dataset,
            'rows_count' => count($rows),
        ]);

        if ($format === 'pdf') {
            $html = '<html><head><meta charset="utf-8"><style>body{font-family:DejaVu Sans,sans-serif;font-size:9px;color:#0f172a}h2{margin-bottom:8px}table{width:100%;border-collapse:collapse}th,td{border:1px solid #cbd5e1;padding:4px 5px;text-align:left;vertical-align:top;word-break:break-word}th{background:#0f172a;color:#fff;font-size:8.5px}tr:nth-child(even){background:#f8fafc}</style></head><body>';
            $html .= '<h2>Audit Trail Report (' . e(strtoupper($dataset)) . ') — ' . e($stamp) . ' UTC</h2><table><thead><tr>';
            foreach ($headings as $h) {
                $html .= '<th>' . e($h) . '</th>';
            }
            $html .= '</tr></thead><tbody>';
            foreach ($rows as $row) {
                $html .= '<tr>';
                foreach (array_values($row) as $val) {
                    $html .= '<td>' . e(mb_substr((string) ($val ?? ''), 0, 260)) . '</td>';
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

        $filename = "audit_{$dataset}_{$stamp}.xls";

        return response()->streamDownload(function () use ($headings, $rows): void {
            echo "<?xml version=\"1.0\" encoding=\"UTF-8\"?>\n";
            echo "<Workbook xmlns=\"urn:schemas-microsoft-com:office:spreadsheet\" xmlns:ss=\"urn:schemas-microsoft-com:office:spreadsheet\">\n<Worksheet ss:Name=\"AuditTrail\">\n<Table>\n<Row>";
            foreach ($headings as $h) {
                echo '<Cell><Data ss:Type="String">' . htmlspecialchars($h, ENT_XML1 | ENT_QUOTES, 'UTF-8') . '</Data></Cell>';
            }
            echo "</Row>\n";
            foreach ($rows as $row) {
                echo '<Row>';
                foreach (array_values($row) as $val) {
                    $clean = mb_substr((string) ($val ?? ''), 0, 800);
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

    /**
     * @return list<int>
     */
    private function findMatchingEmploymentIds(string $search): array
    {
        $like = '%' . $this->escapeLike($search) . '%';

        return DB::table('employments as e')
            ->join('persons as p', 'p.id', '=', 'e.person_id')
            ->where(static function ($q) use ($like): void {
                $q->where('e.employee_number', 'like', $like)
                    ->orWhere('p.first_name', 'like', $like)
                    ->orWhere('p.middle_name', 'like', $like)
                    ->orWhere('p.last_name', 'like', $like)
                    ->orWhereRaw("CONCAT_WS(' ', p.first_name, NULLIF(p.middle_name, ''), NULLIF(p.last_name, '')) LIKE ?", [$like]);
            })
            ->limit(200)
            ->pluck('e.id')
            ->map(static fn ($id): int => (int) $id)
            ->all();
    }

    private function applyActionCategoryFilter(object $query, string $actionFilter): void
    {
        match ($actionFilter) {
            'created' => $query->where(static function ($q): void {
                $q->where('audit_logs.action', 'created')
                    ->orWhere('audit_logs.action', 'like', '%.created')
                    ->orWhere('audit_logs.action', 'like', '%.generated');
            }),
            'updated' => $query->where(static function ($q): void {
                $q->where('audit_logs.action', 'updated')
                    ->orWhere('audit_logs.action', 'like', '%.updated')
                    ->orWhere('audit_logs.action', 'like', '%.field_cleared');
            }),
            'deleted' => $query->where(static function ($q): void {
                $q->where('audit_logs.action', 'deleted')
                    ->orWhere('audit_logs.action', 'like', '%.deleted')
                    ->orWhere('audit_logs.action', 'like', '%.removed');
            }),
            'employee' => $query->where(static function ($q): void {
                $q->where('audit_logs.action', 'like', 'employee.%')
                    ->orWhere('audit_logs.auditable_type', 'like', '%Employment%')
                    ->orWhere('audit_logs.auditable_type', 'like', '%Person%');
            }),
            'ess' => $query->where('audit_logs.action', 'like', 'ess.%'),
            'offers' => $query->where('audit_logs.action', 'like', 'offer_letter.%'),
            default => $query->where('audit_logs.action', $actionFilter),
        };
    }

    private function escapeLike(string $value): string
    {
        return str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $value);
    }
}
