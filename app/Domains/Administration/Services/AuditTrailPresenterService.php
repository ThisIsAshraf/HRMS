<?php

declare(strict_types=1);

namespace App\Domains\Administration\Services;

use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

class AuditTrailPresenterService
{
    /** @var list<string> */
    private const IGNORED_DIFF_KEYS = [
        'updated_at',
        'created_at',
        'deleted_at',
        'remember_token',
        'password',
        'encrypted_secret',
        'encrypted_client_secret',
        'encrypted_credentials',
        'encrypted_account_number',
        'encrypted_iban',
        'encrypted_value',
        'encrypted_document_number',
        'account_number_hash',
        'value_hash',
        'body_html',
        'html',
        'signature_data_url',
        'telemetry',
    ];

    /** @var array<string, array{0:string,1:string}> Paired old/new custom payload keys => [newKey, HumanLabel] */
    private const PAIRED_KEYS = [
        'old_name' => ['new_name', 'Full Name'],
        'old_status' => ['new_status', 'Status'],
        'old_hire_date' => ['new_hire_date', 'Hire Date'],
        'old_gender' => ['new_gender', 'Gender'],
        'old_gender_code' => ['new_gender_code', 'Gender'],
        'old_email' => ['new_email', 'Email'],
        'old_salary' => ['new_salary', 'Salary'],
        'previous_gross_amount' => ['new_gross_amount', 'Gross Salary'],
        'previous_masked_account' => ['new_masked_account', 'Bank Account'],
    ];

    public function __construct(
        private readonly SystemSettingsService $settingsService,
    ) {}

    /**
     * Format a collection of raw audit_logs rows into human-readable governance entries.
     *
     * @param  Collection<int, object>  $rows
     * @return Collection<int, array<string, mixed>>
     */
    public function formatAuditLogs(Collection $rows): Collection
    {
        if ($rows->isEmpty()) {
            return collect();
        }

        $actorRoles = $this->loadActorRoles($rows->pluck('actor_user_id')->filter()->unique()->values()->all());
        $detailsByAuditId = $this->loadAuditDetails($rows->pluck('id')->map(static fn ($id): int => (int) $id)->all());
        $targets = $this->resolveAuditTargets($rows);

        return $rows->map(function (object $row) use ($actorRoles, $detailsByAuditId, $targets): array {
            $id = (int) $row->id;
            $rawType = (string) ($row->auditable_type ?? '');
            $typeSlug = $this->normalizeTypeSlug($rawType);
            $targetId = (int) ($row->auditable_id ?? 0);
            $action = (string) ($row->action ?? 'updated');

            $oldArr = $this->decodeJson($row->old_values ?? null);
            $newArr = $this->decodeJson($row->new_values ?? null);
            $telemetry = $this->decodeJson($row->telemetry_json ?? null);
            $detailRows = $detailsByAuditId[$id] ?? [];

            $targetInfo = $targets["{$typeSlug}:{$targetId}"] ?? $this->fallbackTarget($typeSlug, $targetId, $newArr, $oldArr);

            $entityCode = trim((string) ($row->entity_code ?? $targetInfo['entity_code'] ?? ''));
            $entityName = trim((string) ($row->entity_name ?? $targetInfo['entity_name'] ?? ''));
            $entityDisplay = $entityName !== ''
                ? ($entityCode !== '' ? "{$entityName} ({$entityCode})" : $entityName)
                : ($entityCode !== '' ? $entityCode : 'Global / System');

            [$actionLabel, $actionTone] = $this->describeAuditAction($action, $typeSlug);
            $module = $this->resolveModuleLabel($action, $typeSlug);
            $changes = $this->buildChanges($action, $oldArr, $newArr, $detailRows);

            $actorName = trim((string) ($row->actor_name ?? '')) ?: 'System';
            $actorEmail = trim((string) ($row->actor_email ?? ''));
            $actorRole = $row->actor_user_id ? ($actorRoles[(int) $row->actor_user_id] ?? 'User') : 'Automated Process';

            $wherePath = $this->humanizeRoutePath((string) ($telemetry['path'] ?? ''));
            $whereLocation = $wherePath !== '' ? "{$module} · {$wherePath}" : $module;

            $deviceSummary = $this->formatDeviceSummary(
                (string) ($telemetry['browser'] ?? ''),
                (string) ($telemetry['os'] ?? ''),
                (string) ($telemetry['device_type'] ?? ''),
                (string) ($row->user_agent ?? '')
            );

            $ipAddress = trim((string) ($row->ip_address ?? ($telemetry['ip'] ?? '')));
            $summary = $this->buildAuditSummary($actorName, $actionLabel, $targetInfo['label'], $changes);

            return [
                'id' => $id,
                'ref_number' => $this->settingsService->formatDocumentNumber('AUD', $id),
                'action' => $action,
                'action_label' => $actionLabel,
                'action_tone' => $actionTone,
                'module' => $module,
                'where_location' => $whereLocation,
                'actor_name' => $actorName,
                'actor_email' => $actorEmail !== '' ? $actorEmail : null,
                'actor_role' => $actorRole,
                'target_type_label' => $targetInfo['type_label'],
                'target_label' => $targetInfo['label'],
                'target_sublabel' => $targetInfo['sublabel'],
                'target_url' => $targetInfo['url'],
                'entity_display' => $entityDisplay,
                'summary' => $summary,
                'changes' => $changes,
                'ip_address' => $ipAddress !== '' ? $ipAddress : 'Server / Internal',
                'device_summary' => $deviceSummary,
                'occurred_at' => (string) $row->occurred_at,
            ];
        });
    }

    /**
     * Format data_access_logs (Sensitive PII / Banking views) into human-readable entries.
     *
     * @param  Collection<int, object>  $rows
     * @return Collection<int, array<string, mixed>>
     */
    public function formatDataAccessLogs(Collection $rows): Collection
    {
        if ($rows->isEmpty()) {
            return collect();
        }

        $actorRoles = $this->loadActorRoles($rows->pluck('user_id')->filter()->unique()->values()->all());

        // Resolve resource_ids across employments, persons, bank accounts, and documents
        $resourceIds = $rows->pluck('resource_id')->filter()->map(static fn ($id): int => (int) $id)->unique()->values()->all();
        $empById = $this->loadEmploymentsByIds($resourceIds);
        $personById = $this->loadPersonsByIds($resourceIds);
        $bankById = $this->loadBankAccountsByIds($resourceIds);
        $docById = $this->loadDocumentsByIds($resourceIds);

        return $rows->map(function (object $row) use ($actorRoles, $empById, $personById, $bankById, $docById): array {
            $id = (int) $row->id;
            $resType = strtolower(trim((string) ($row->resource_type ?? '')));
            $resId = $row->resource_id !== null ? (int) $row->resource_id : null;
            $accessType = strtolower(trim((string) ($row->access_type ?? 'view')));

            $actorName = trim((string) ($row->actor_name ?? '')) ?: 'System';
            $actorEmail = trim((string) ($row->actor_email ?? ''));
            $actorRole = $row->user_id ? ($actorRoles[(int) $row->user_id] ?? 'User') : 'Automated Process';

            [$actionLabel, $module] = $this->describeAccessType($accessType, $resType);
            $target = $this->resolveDataAccessTarget($resType, $resId, $row->legal_entity_id ? (int) $row->legal_entity_id : null, $empById, $personById, $bankById, $docById);

            $entityCode = trim((string) ($row->entity_code ?? $target['entity_code'] ?? ''));
            $entityName = trim((string) ($row->entity_name ?? $target['entity_name'] ?? ''));
            $entityDisplay = $entityName !== ''
                ? ($entityCode !== '' ? "{$entityName} ({$entityCode})" : $entityName)
                : ($entityCode !== '' ? $entityCode : 'Global');

            $summary = "{$actorName} {$this->lowercaseFirst($actionLabel)} for {$target['label']}.";

            return [
                'id' => $id,
                'ref_number' => $this->settingsService->formatDocumentNumber('PII', $id),
                'action_label' => $actionLabel,
                'module' => $module,
                'actor_name' => $actorName,
                'actor_email' => $actorEmail !== '' ? $actorEmail : null,
                'actor_role' => $actorRole,
                'target_label' => $target['label'],
                'target_sublabel' => $target['sublabel'],
                'target_url' => $target['url'],
                'entity_display' => $entityDisplay,
                'summary' => $summary,
                'ip_address' => trim((string) ($row->ip_address ?? '')) ?: 'Server / Internal',
                'accessed_at' => (string) $row->accessed_at,
            ];
        });
    }

    /**
     * Format login_logs into human-readable login telemetry.
     *
     * @param  Collection<int, object>  $rows
     * @return Collection<int, array<string, mixed>>
     */
    public function formatLoginLogs(Collection $rows): Collection
    {
        return $rows->map(function (object $row): array {
            $telemetry = $this->decodeJson($row->telemetry_json ?? null);
            $method = strtolower(trim((string) ($row->auth_method ?? 'password')));
            $methodLabel = match ($method) {
                'password' => 'Email & Password',
                'google', 'google_sso' => 'Google SSO',
                'microsoft', 'azure', 'microsoft_sso' => 'Microsoft SSO',
                'totp', 'mfa' => 'Authenticator MFA',
                default => Str::title(str_replace('_', ' ', $method)),
            };

            $status = strtolower(trim((string) ($row->status ?? '')));
            $statusLabel = match ($status) {
                'success' => 'Signed In',
                'failed' => 'Failed Login',
                'mfa_required' => 'MFA Prompted',
                'blocked' => 'Blocked',
                default => Str::title($status),
            };

            $deviceSummary = $this->formatDeviceSummary(
                (string) ($row->browser_name ?? ($telemetry['browser'] ?? '')),
                (string) ($row->os_name ?? ($telemetry['os'] ?? '')),
                (string) ($row->device_type ?? ($telemetry['device_type'] ?? '')),
                (string) ($row->user_agent ?? '')
            );

            $geoParts = array_values(array_filter([
                trim((string) ($row->geo_city ?? ($telemetry['geo_city'] ?? ''))),
                trim((string) ($row->geo_region ?? ($telemetry['geo_region'] ?? ''))),
                trim((string) ($row->geo_country ?? ($telemetry['geo_country'] ?? ''))),
            ]));

            $userName = trim((string) ($row->user_name ?? ''));
            $email = trim((string) ($row->email_attempted ?? ''));
            $summary = $status === 'success'
                ? ($userName !== '' ? "{$userName} signed in via {$methodLabel}." : "{$email} signed in via {$methodLabel}.")
                : ($userName !== '' ? "{$statusLabel} for {$userName} ({$email}) via {$methodLabel}." : "{$statusLabel} for {$email} via {$methodLabel}.");

            return [
                'id' => (int) $row->id,
                'user_name' => $userName !== '' ? $userName : 'Unrecognized Account',
                'email_attempted' => $email,
                'auth_method_label' => $methodLabel,
                'status' => $status,
                'status_label' => $statusLabel,
                'failure_reason' => $row->failure_reason ? $this->humanizeFieldValue('reason', $row->failure_reason) : null,
                'ip_address' => trim((string) ($row->ip_address ?? '')) ?: 'Unknown IP',
                'device_summary' => $deviceSummary,
                'location_summary' => $geoParts !== [] ? implode(', ', $geoParts) : null,
                'summary' => $summary,
                'logged_at' => (string) $row->logged_at,
            ];
        });
    }

    /**
     * Format security_events into plain-English alerts with extracted key details.
     *
     * @param  Collection<int, object>  $rows
     * @return Collection<int, array<string, mixed>>
     */
    public function formatSecurityEvents(Collection $rows): Collection
    {
        return $rows->map(function (object $row): array {
            $id = (int) $row->id;
            $eventType = (string) ($row->event_type ?? 'security_event');
            $meta = $this->decodeJson($row->metadata ?? null);
            $telemetry = is_array($meta['telemetry'] ?? null) ? $meta['telemetry'] : [];
            unset($meta['telemetry']);

            $actorName = trim((string) ($row->actor_name ?? '')) ?: 'System';
            $actorEmail = trim((string) ($row->actor_email ?? ''));
            $eventLabel = $this->describeSecurityEvent($eventType);
            $summary = $this->buildSecuritySummary($eventType, $actorName, $meta);

            $details = [];
            foreach ($meta as $k => $v) {
                if ($v === null || $v === '' || (is_array($v) && $v === [])) {
                    continue;
                }
                if (in_array(strtolower((string) $k), self::IGNORED_DIFF_KEYS, true)) {
                    continue;
                }
                $details[] = [
                    'label' => $this->humanizeFieldName((string) $k),
                    'value' => $this->humanizeFieldValue((string) $k, $v),
                ];
            }

            $deviceSummary = $this->formatDeviceSummary(
                (string) ($telemetry['browser'] ?? ''),
                (string) ($telemetry['os'] ?? ''),
                (string) ($telemetry['device_type'] ?? ''),
                (string) ($telemetry['user_agent'] ?? '')
            );

            $wherePath = $this->humanizeRoutePath((string) ($telemetry['path'] ?? ''));

            return [
                'id' => $id,
                'ref_number' => $this->settingsService->formatDocumentNumber('SEC', $id),
                'event_type' => $eventType,
                'event_label' => $eventLabel,
                'severity' => (string) ($row->severity ?? 'medium'),
                'actor_name' => $actorName,
                'actor_email' => $actorEmail !== '' ? $actorEmail : null,
                'summary' => $summary,
                'details' => array_slice($details, 0, 8),
                'where_path' => $wherePath !== '' ? $wherePath : null,
                'ip_address' => trim((string) ($row->ip_address ?? ($telemetry['ip'] ?? ''))) ?: 'Server / Internal',
                'device_summary' => $deviceSummary,
                'occurred_at' => (string) $row->occurred_at,
            ];
        });
    }

    /**
     * Format changes array into a concise single-cell string for Excel/PDF export.
     *
     * @param  list<array{field:string,before:string,after:string}>  $changes
     */
    public function formatChangesForExport(array $changes): string
    {
        if ($changes === []) {
            return '—';
        }

        $parts = [];
        foreach ($changes as $c) {
            if ($c['before'] !== '—' && $c['after'] !== '—') {
                $parts[] = "{$c['field']}: {$c['before']} -> {$c['after']}";
            } elseif ($c['after'] !== '—') {
                $parts[] = "{$c['field']}: {$c['after']}";
            } else {
                $parts[] = "{$c['field']}: removed ({$c['before']})";
            }
        }

        return implode(' | ', $parts);
    }

    /**
     * @param  list<int|string>  $userIds
     * @return array<int, string>
     */
    private function loadActorRoles(array $userIds): array
    {
        $ids = array_values(array_unique(array_map('intval', $userIds)));
        if ($ids === []) {
            return [];
        }

        $rows = DB::table('user_roles as ur')
            ->join('roles as r', 'r.id', '=', 'ur.role_id')
            ->whereIn('ur.user_id', $ids)
            ->whereNull('ur.effective_to')
            ->orderBy('r.id')
            ->get(['ur.user_id', 'r.name']);

        $map = [];
        foreach ($rows as $r) {
            $uid = (int) $r->user_id;
            if (! isset($map[$uid])) {
                $map[$uid] = (string) $r->name;
            }
        }

        return $map;
    }

    /**
     * @param  list<int>  $auditIds
     * @return array<int, list<object>>
     */
    private function loadAuditDetails(array $auditIds): array
    {
        if ($auditIds === [] || ! Schema::hasTable('audit_log_details')) {
            return [];
        }

        $rows = DB::table('audit_log_details')
            ->whereIn('audit_log_id', $auditIds)
            ->orderBy('id')
            ->get(['audit_log_id', 'field_name', 'old_value', 'new_value']);

        $grouped = [];
        foreach ($rows as $r) {
            $grouped[(int) $r->audit_log_id][] = $r;
        }

        return $grouped;
    }

    /**
     * Batch-resolve target labels & links across all common HRMS entity types.
     *
     * @param  Collection<int, object>  $rows
     * @return array<string, array{type_label:string,label:string,sublabel:?string,url:?string,entity_code:?string,entity_name:?string}>
     */
    private function resolveAuditTargets(Collection $rows): array
    {
        $buckets = [];
        foreach ($rows as $row) {
            $slug = $this->normalizeTypeSlug((string) ($row->auditable_type ?? ''));
            $id = (int) ($row->auditable_id ?? 0);
            if ($id > 0) {
                $buckets[$slug][$id] = $id;
            }
        }

        $resolved = [];

        if (! empty($buckets['employment'])) {
            foreach ($this->loadEmploymentsByIds(array_values($buckets['employment'])) as $id => $info) {
                $resolved["employment:{$id}"] = $info;
            }
        }

        if (! empty($buckets['person'])) {
            foreach ($this->loadPersonsByIds(array_values($buckets['person'])) as $id => $info) {
                $resolved["person:{$id}"] = $info;
            }
        }

        if (! empty($buckets['user'])) {
            $users = DB::table('users')
                ->whereIn('id', array_values($buckets['user']))
                ->get(['id', 'name', 'email', 'deleted_at']);
            foreach ($users as $u) {
                $suffix = $u->deleted_at !== null ? ' [Archived]' : '';
                $resolved["user:{$u->id}"] = [
                    'type_label' => 'User Account',
                    'label' => trim((string) $u->name) . $suffix,
                    'sublabel' => (string) $u->email,
                    'url' => '/administration/users?search=' . urlencode((string) $u->email),
                    'entity_code' => null,
                    'entity_name' => null,
                ];
            }
        }

        if (! empty($buckets['employee_bank_account'])) {
            foreach ($this->loadBankAccountsByIds(array_values($buckets['employee_bank_account'])) as $id => $info) {
                $resolved["employee_bank_account:{$id}"] = $info;
            }
        }

        if (! empty($buckets['employee_document'])) {
            foreach ($this->loadDocumentsByIds(array_values($buckets['employee_document'])) as $id => $info) {
                $resolved["employee_document:{$id}"] = $info;
            }
        }

        if (! empty($buckets['ess_change_request']) && Schema::hasTable('ess_change_requests')) {
            $reqs = DB::table('ess_change_requests as ecr')
                ->leftJoin('employments as e', 'e.id', '=', 'ecr.employment_id')
                ->leftJoin('persons as p', 'p.id', '=', 'e.person_id')
                ->leftJoin('legal_entities as le', 'le.id', '=', 'e.legal_entity_id')
                ->whereIn('ecr.id', array_values($buckets['ess_change_request']))
                ->get([
                    'ecr.id', 'ecr.summary', 'e.uuid as emp_uuid', 'e.employee_number', 'e.deleted_at',
                    'p.first_name', 'p.last_name', 'le.code as entity_code', 'le.legal_name as entity_name',
                ]);
            foreach ($reqs as $r) {
                $empName = trim("{$r->first_name} {$r->last_name}");
                $resolved["ess_change_request:{$r->id}"] = [
                    'type_label' => 'ESS Request',
                    'label' => $empName !== '' ? "{$empName} ({$r->employee_number})" : "ESS Request #{$r->id}",
                    'sublabel' => (string) ($r->summary ?? ''),
                    'url' => $r->emp_uuid && $r->deleted_at === null ? "/employees/{$r->emp_uuid}" : '/approvals',
                    'entity_code' => $r->entity_code,
                    'entity_name' => $r->entity_name,
                ];
            }
        }

        if (! empty($buckets['leave_request'])) {
            $leaves = DB::table('leave_requests as lr')
                ->leftJoin('employments as e', 'e.id', '=', 'lr.employment_id')
                ->leftJoin('persons as p', 'p.id', '=', 'e.person_id')
                ->leftJoin('leave_types as lt', 'lt.id', '=', 'lr.leave_type_id')
                ->leftJoin('legal_entities as le', 'le.id', '=', 'e.legal_entity_id')
                ->whereIn('lr.id', array_values($buckets['leave_request']))
                ->get([
                    'lr.id', 'lr.start_date', 'lr.end_date', 'lt.name as leave_type',
                    'e.uuid as emp_uuid', 'e.employee_number', 'e.deleted_at',
                    'p.first_name', 'p.last_name', 'le.code as entity_code', 'le.legal_name as entity_name',
                ]);
            foreach ($leaves as $lv) {
                $empName = trim("{$lv->first_name} {$lv->last_name}");
                $resolved["leave_request:{$lv->id}"] = [
                    'type_label' => 'Leave Request',
                    'label' => $empName !== '' ? "{$empName} ({$lv->employee_number})" : "Leave #{$lv->id}",
                    'sublabel' => trim("{$lv->leave_type}: {$lv->start_date} to {$lv->end_date}"),
                    'url' => $lv->emp_uuid && $lv->deleted_at === null ? "/employees/{$lv->emp_uuid}" : '/leave-attendance',
                    'entity_code' => $lv->entity_code,
                    'entity_name' => $lv->entity_name,
                ];
            }
        }

        if (! empty($buckets['expense_claim'])) {
            $claims = DB::table('expense_claims as ec')
                ->leftJoin('employments as e', 'e.id', '=', 'ec.employment_id')
                ->leftJoin('persons as p', 'p.id', '=', 'e.person_id')
                ->leftJoin('legal_entities as le', 'le.id', '=', 'e.legal_entity_id')
                ->whereIn('ec.id', array_values($buckets['expense_claim']))
                ->get([
                    'ec.id', 'ec.claim_number', 'ec.title', 'e.uuid as emp_uuid', 'e.employee_number', 'e.deleted_at',
                    'p.first_name', 'p.last_name', 'le.code as entity_code', 'le.legal_name as entity_name',
                ]);
            foreach ($claims as $c) {
                $empName = trim("{$c->first_name} {$c->last_name}");
                $resolved["expense_claim:{$c->id}"] = [
                    'type_label' => 'Expense Claim',
                    'label' => "{$c->claim_number}" . ($empName !== '' ? " · {$empName}" : ''),
                    'sublabel' => (string) ($c->title ?? ''),
                    'url' => '/talent-expenses',
                    'entity_code' => $c->entity_code,
                    'entity_name' => $c->entity_name,
                ];
            }
        }

        if (! empty($buckets['payroll_run'])) {
            $runs = DB::table('payroll_runs as pr')
                ->leftJoin('legal_entities as le', 'le.id', '=', 'pr.legal_entity_id')
                ->whereIn('pr.id', array_values($buckets['payroll_run']))
                ->get(['pr.id', 'pr.run_number', 'pr.run_type', 'le.code as entity_code', 'le.legal_name as entity_name']);
            foreach ($runs as $pr) {
                $resolved["payroll_run:{$pr->id}"] = [
                    'type_label' => 'Payroll Run',
                    'label' => (string) $pr->run_number,
                    'sublabel' => Str::title(str_replace('_', ' ', (string) $pr->run_type)) . ' Payroll',
                    'url' => '/compensation-payroll',
                    'entity_code' => $pr->entity_code,
                    'entity_name' => $pr->entity_name,
                ];
            }
        }

        if (! empty($buckets['legal_entity'])) {
            $les = DB::table('legal_entities')->whereIn('id', array_values($buckets['legal_entity']))->get(['id', 'code', 'legal_name']);
            foreach ($les as $le) {
                $resolved["legal_entity:{$le->id}"] = [
                    'type_label' => 'Legal Entity',
                    'label' => "{$le->legal_name} ({$le->code})",
                    'sublabel' => 'Organization Entity',
                    'url' => '/organization',
                    'entity_code' => $le->code,
                    'entity_name' => $le->legal_name,
                ];
            }
        }

        if (! empty($buckets['department'])) {
            $depts = DB::table('departments as d')
                ->leftJoin('legal_entities as le', 'le.id', '=', 'd.legal_entity_id')
                ->whereIn('d.id', array_values($buckets['department']))
                ->get(['d.id', 'd.code', 'd.name', 'le.code as entity_code', 'le.legal_name as entity_name']);
            foreach ($depts as $d) {
                $resolved["department:{$d->id}"] = [
                    'type_label' => 'Department',
                    'label' => "{$d->name} ({$d->code})",
                    'sublabel' => $d->entity_name,
                    'url' => '/organization',
                    'entity_code' => $d->entity_code,
                    'entity_name' => $d->entity_name,
                ];
            }
        }

        if (! empty($buckets['branch'])) {
            $branches = DB::table('branches as b')
                ->leftJoin('legal_entities as le', 'le.id', '=', 'b.legal_entity_id')
                ->whereIn('b.id', array_values($buckets['branch']))
                ->get(['b.id', 'b.code', 'b.name', 'le.code as entity_code', 'le.legal_name as entity_name']);
            foreach ($branches as $b) {
                $resolved["branch:{$b->id}"] = [
                    'type_label' => 'Branch / Office',
                    'label' => "{$b->name} ({$b->code})",
                    'sublabel' => $b->entity_name,
                    'url' => '/organization',
                    'entity_code' => $b->entity_code,
                    'entity_name' => $b->entity_name,
                ];
            }
        }

        if (! empty($buckets['employee_compensation'])) {
            $comps = DB::table('employee_compensations as ec')
                ->leftJoin('employments as e', 'e.id', '=', 'ec.employment_id')
                ->leftJoin('persons as p', 'p.id', '=', 'e.person_id')
                ->leftJoin('legal_entities as le', 'le.id', '=', 'e.legal_entity_id')
                ->whereIn('ec.id', array_values($buckets['employee_compensation']))
                ->get([
                    'ec.id', 'e.uuid as emp_uuid', 'e.employee_number', 'e.deleted_at',
                    'p.first_name', 'p.last_name', 'le.code as entity_code', 'le.legal_name as entity_name',
                ]);
            foreach ($comps as $c) {
                $empName = trim("{$c->first_name} {$c->last_name}");
                $resolved["employee_compensation:{$c->id}"] = [
                    'type_label' => 'Compensation',
                    'label' => $empName !== '' ? "{$empName} ({$c->employee_number})" : "Compensation #{$c->id}",
                    'sublabel' => $c->entity_name,
                    'url' => $c->emp_uuid && $c->deleted_at === null ? "/employees/{$c->emp_uuid}" : '/compensation-payroll',
                    'entity_code' => $c->entity_code,
                    'entity_name' => $c->entity_name,
                ];
            }
        }

        return $resolved;
    }

    /**
     * @param  list<int>  $ids
     * @return array<int, array{type_label:string,label:string,sublabel:?string,url:?string,entity_code:?string,entity_name:?string,legal_entity_id:int}>
     */
    private function loadEmploymentsByIds(array $ids): array
    {
        if ($ids === []) {
            return [];
        }

        $rows = DB::table('employments as e')
            ->join('persons as p', 'p.id', '=', 'e.person_id')
            ->leftJoin('legal_entities as le', 'le.id', '=', 'e.legal_entity_id')
            ->whereIn('e.id', $ids)
            ->get([
                'e.id', 'e.uuid', 'e.employee_number', 'e.legal_entity_id', 'e.deleted_at',
                'p.first_name', 'p.middle_name', 'p.last_name',
                'le.code as entity_code', 'le.legal_name as entity_name',
            ]);

        $map = [];
        foreach ($rows as $r) {
            $fullName = trim(implode(' ', array_filter([$r->first_name, $r->middle_name, $r->last_name])));
            $archived = $r->deleted_at !== null;
            $map[(int) $r->id] = [
                'type_label' => 'Employee',
                'label' => "{$fullName} ({$r->employee_number})" . ($archived ? ' [Archived]' : ''),
                'sublabel' => $r->entity_name ? "{$r->entity_name} ({$r->entity_code})" : null,
                'url' => ! $archived ? "/employees/{$r->uuid}" : null,
                'entity_code' => $r->entity_code,
                'entity_name' => $r->entity_name,
                'legal_entity_id' => (int) $r->legal_entity_id,
            ];
        }

        return $map;
    }

    /**
     * @param  list<int>  $ids
     * @return array<int, array{type_label:string,label:string,sublabel:?string,url:?string,entity_code:?string,entity_name:?string}>
     */
    private function loadPersonsByIds(array $ids): array
    {
        if ($ids === []) {
            return [];
        }

        $rows = DB::table('persons as p')
            ->leftJoin('employments as e', static function ($join): void {
                $join->on('e.person_id', '=', 'p.id');
            })
            ->leftJoin('legal_entities as le', 'le.id', '=', 'e.legal_entity_id')
            ->whereIn('p.id', $ids)
            ->orderByRaw('CASE WHEN e.deleted_at IS NULL THEN 0 ELSE 1 END')
            ->orderByDesc('e.id')
            ->get([
                'p.id', 'p.first_name', 'p.middle_name', 'p.last_name',
                'e.uuid as emp_uuid', 'e.employee_number', 'e.deleted_at as emp_deleted_at',
                'le.code as entity_code', 'le.legal_name as entity_name',
            ]);

        $map = [];
        foreach ($rows as $r) {
            $pid = (int) $r->id;
            if (isset($map[$pid])) {
                continue;
            }
            $fullName = trim(implode(' ', array_filter([$r->first_name, $r->middle_name, $r->last_name])));
            $empNo = $r->employee_number ? " ({$r->employee_number})" : '';
            $map[$pid] = [
                'type_label' => 'Employee Profile',
                'label' => $fullName . $empNo,
                'sublabel' => $r->entity_name ? "{$r->entity_name} ({$r->entity_code})" : null,
                'url' => ($r->emp_uuid && $r->emp_deleted_at === null) ? "/employees/{$r->emp_uuid}" : null,
                'entity_code' => $r->entity_code,
                'entity_name' => $r->entity_name,
            ];
        }

        return $map;
    }

    /**
     * @param  list<int>  $ids
     * @return array<int, array{type_label:string,label:string,sublabel:?string,url:?string,entity_code:?string,entity_name:?string}>
     */
    private function loadBankAccountsByIds(array $ids): array
    {
        if ($ids === []) {
            return [];
        }

        $rows = DB::table('employee_bank_accounts as b')
            ->leftJoin('banks', 'banks.id', '=', 'b.bank_id')
            ->leftJoin('employments as e', 'e.id', '=', 'b.employment_id')
            ->leftJoin('persons as p', 'p.id', '=', 'e.person_id')
            ->leftJoin('legal_entities as le', 'le.id', '=', 'e.legal_entity_id')
            ->whereIn('b.id', $ids)
            ->get([
                'b.id', 'b.masked_account_number', 'banks.name as bank_name',
                'e.uuid as emp_uuid', 'e.employee_number', 'e.deleted_at',
                'p.first_name', 'p.last_name', 'le.code as entity_code', 'le.legal_name as entity_name',
            ]);

        $map = [];
        foreach ($rows as $r) {
            $empName = trim("{$r->first_name} {$r->last_name}");
            $bankInfo = trim(($r->bank_name ?? 'Bank') . ' ' . ($r->masked_account_number ?? ''));
            $map[(int) $r->id] = [
                'type_label' => 'Bank Account',
                'label' => $empName !== '' ? "{$empName} ({$r->employee_number})" : "Bank Account #{$r->id}",
                'sublabel' => $bankInfo !== '' ? $bankInfo : null,
                'url' => ($r->emp_uuid && $r->deleted_at === null) ? "/employees/{$r->emp_uuid}?tab=banking" : null,
                'entity_code' => $r->entity_code,
                'entity_name' => $r->entity_name,
            ];
        }

        return $map;
    }

    /**
     * @param  list<int>  $ids
     * @return array<int, array{type_label:string,label:string,sublabel:?string,url:?string,entity_code:?string,entity_name:?string}>
     */
    private function loadDocumentsByIds(array $ids): array
    {
        if ($ids === []) {
            return [];
        }

        $rows = DB::table('employee_documents as d')
            ->leftJoin('employments as e', 'e.id', '=', 'd.employment_id')
            ->leftJoin('persons as p', 'p.id', '=', 'e.person_id')
            ->leftJoin('legal_entities as le', 'le.id', '=', 'e.legal_entity_id')
            ->whereIn('d.id', $ids)
            ->get([
                'd.id', 'd.title', 'e.uuid as emp_uuid', 'e.employee_number', 'e.deleted_at',
                'p.first_name', 'p.last_name', 'le.code as entity_code', 'le.legal_name as entity_name',
            ]);

        $map = [];
        foreach ($rows as $r) {
            $empName = trim("{$r->first_name} {$r->last_name}");
            $map[(int) $r->id] = [
                'type_label' => 'Employee Document',
                'label' => $empName !== '' ? "{$empName} ({$r->employee_number})" : "Document #{$r->id}",
                'sublabel' => (string) ($r->title ?? ''),
                'url' => ($r->emp_uuid && $r->deleted_at === null) ? "/employees/{$r->emp_uuid}?tab=documents" : null,
                'entity_code' => $r->entity_code,
                'entity_name' => $r->entity_name,
            ];
        }

        return $map;
    }

    /**
     * @param  array<int, array<string, mixed>>  $empById
     * @param  array<int, array<string, mixed>>  $personById
     * @param  array<int, array<string, mixed>>  $bankById
     * @param  array<int, array<string, mixed>>  $docById
     * @return array{label:string,sublabel:?string,url:?string,entity_code:?string,entity_name:?string}
     */
    private function resolveDataAccessTarget(
        string $resType,
        ?int $resId,
        ?int $legalEntityId,
        array $empById,
        array $personById,
        array $bankById,
        array $docById,
    ): array {
        if ($resId !== null) {
            // EmployeeController::show logs employment->id under both employee_bank_accounts and person_identifiers
            if (isset($empById[$resId]) && ($legalEntityId === null || $empById[$resId]['legal_entity_id'] === $legalEntityId)) {
                return [
                    'label' => $empById[$resId]['label'],
                    'sublabel' => $empById[$resId]['sublabel'],
                    'url' => $empById[$resId]['url'],
                    'entity_code' => $empById[$resId]['entity_code'],
                    'entity_name' => $empById[$resId]['entity_name'],
                ];
            }

            if (str_contains($resType, 'bank') && isset($bankById[$resId])) {
                return $bankById[$resId];
            }

            if (str_contains($resType, 'document') && isset($docById[$resId])) {
                return $docById[$resId];
            }

            if (isset($empById[$resId])) {
                return $empById[$resId];
            }

            if (isset($personById[$resId])) {
                return $personById[$resId];
            }
        }

        return [
            'label' => Str::title(str_replace('_', ' ', $resType)) . ($resId !== null ? " #{$resId}" : ''),
            'sublabel' => null,
            'url' => null,
            'entity_code' => null,
            'entity_name' => null,
        ];
    }

    /**
     * @param  array<string, mixed>  $newArr
     * @param  array<string, mixed>  $oldArr
     * @return array{type_label:string,label:string,sublabel:?string,url:?string,entity_code:?string,entity_name:?string}
     */
    private function fallbackTarget(string $typeSlug, int $targetId, array $newArr, array $oldArr): array
    {
        $typeLabel = Str::title(str_replace('_', ' ', $typeSlug ?: 'Record'));

        // Handle offer letter records stored in audit_logs
        if (! empty($newArr['candidate_name']) || ! empty($newArr['offer_number'])) {
            $cand = trim((string) ($newArr['candidate_name'] ?? 'Candidate'));
            $offerNo = trim((string) ($newArr['offer_number'] ?? ''));

            return [
                'type_label' => 'Offer Letter',
                'label' => $offerNo !== '' ? "{$cand} ({$offerNo})" : $cand,
                'sublabel' => (string) ($newArr['designation'] ?? $newArr['job_title'] ?? null),
                'url' => '/recruitment',
                'entity_code' => null,
                'entity_name' => null,
            ];
        }

        $hintName = trim((string) ($newArr['new_name'] ?? $newArr['name'] ?? $oldArr['name'] ?? $newArr['title'] ?? ''));
        $label = $hintName !== ''
            ? ($targetId > 0 ? "{$hintName} ({$typeLabel} #{$targetId})" : $hintName)
            : ($targetId > 0 ? "{$typeLabel} #{$targetId}" : $typeLabel);

        return [
            'type_label' => $typeLabel,
            'label' => $label,
            'sublabel' => null,
            'url' => null,
            'entity_code' => null,
            'entity_name' => null,
        ];
    }

    /**
     * @return array{0:string,1:string} [HumanLabel, Tone]
     */
    private function describeAuditAction(string $action, string $typeSlug): array
    {
        $clean = strtolower(trim($action));
        $entityHuman = match ($typeSlug) {
            'employment' => 'Employee Record',
            'person' => 'Employee Profile',
            'employee_bank_account' => 'Bank Account',
            'employee_document' => 'Employee Document',
            'employee_compensation' => 'Compensation Package',
            'leave_request' => 'Leave Request',
            'expense_claim' => 'Expense Claim',
            'payroll_run' => 'Payroll Run',
            'user' => 'User Account',
            'department' => 'Department',
            'branch' => 'Branch',
            'legal_entity' => 'Legal Entity',
            default => Str::title(str_replace('_', ' ', $typeSlug ?: 'Record')),
        };

        return match ($clean) {
            'created' => ["Created {$entityHuman}", 'create'],
            'updated' => ["Updated {$entityHuman}", 'update'],
            'deleted' => ["Archived / Deleted {$entityHuman}", 'delete'],
            'employee.name.updated' => ['Updated Employee Name', 'update'],
            'employee.name.field_cleared' => ['Cleared Employee Name Field', 'update'],
            'employee.photo.updated' => ['Updated Profile Photo', 'update'],
            'employee.photo.removed' => ['Removed Profile Photo', 'delete'],
            'employee.gender.updated' => ['Updated Employee Gender', 'update'],
            'employee.gender.deleted' => ['Cleared Employee Gender', 'delete'],
            'employee.hire_date.updated' => ['Updated Official Hire Date', 'update'],
            'settings.command_dashboard.updated' => ['Updated Command Dashboard Layout & Widgets', 'update'],
            'employee.emergency_contact.created' => ['Added Emergency Contact', 'create'],
            'employee.emergency_contact.updated' => ['Updated Emergency Contact', 'update'],
            'employee.emergency_contact.deleted' => ['Deleted Emergency Contact', 'delete'],
            'employee.dependent.created' => ['Added Dependent', 'create'],
            'employee.dependent.updated' => ['Updated Dependent', 'update'],
            'employee.dependent.deleted' => ['Deleted Dependent', 'delete'],
            'settings.family_rules.updated' => ['Updated Emergency & Dependent Settings', 'update'],
            'employee.reference.created' => ['Added Employee Reference', 'create'],
            'employee.reference.updated' => ['Updated Employee Reference', 'update'],
            'employee.reference.deleted' => ['Deleted Employee Reference', 'delete'],
            'settings.reference_rules.updated' => ['Updated Reference Types & Rules', 'update'],
            'settings.server_limits.updated' => ['Updated Server & Upload Runtime Limits', 'update'],
            'employee.manager.updated' => ['Updated Reporting Manager Type', 'update'],
            'employee.manager.removed' => ['Removed Reporting Manager', 'delete'],
            'employee.contract.updated' => ['Updated Employment Contract', 'update'],
            'employee.contract.deleted' => ['Deleted Employment Contract', 'delete'],
            'offer_letter.generated' => ['Generated Offer Letter', 'create'],
            'offer_letter.signed' => ['Candidate Signed Offer Letter', 'approval'],
            'offer_letter.emailed' => ['Emailed Offer Letter', 'info'],
            'ess.profile.updated' => ['ESS Self-Service Profile Updated', 'update'],
            'ess.bank.updated' => ['ESS Self-Service Banking Updated', 'update'],
            'ess.emergency.updated' => ['ESS Emergency Contact Updated', 'update'],
            'ess.dependent.updated' => ['ESS Dependent Updated', 'update'],
            default => $this->fallbackActionDescription($clean),
        };
    }

    /**
     * @return array{0:string,1:string}
     */
    private function fallbackActionDescription(string $clean): array
    {
        $tone = 'info';
        if (str_contains($clean, 'delete') || str_contains($clean, 'remove') || str_contains($clean, 'reject') || str_contains($clean, 'terminate')) {
            $tone = 'delete';
        } elseif (str_contains($clean, 'create') || str_contains($clean, 'store') || str_contains($clean, 'add') || str_contains($clean, 'hire')) {
            $tone = 'create';
        } elseif (str_contains($clean, 'approve') || str_contains($clean, 'verify') || str_contains($clean, 'sign')) {
            $tone = 'approval';
        } elseif (str_contains($clean, 'update') || str_contains($clean, 'edit') || str_contains($clean, 'change') || str_contains($clean, 'clear')) {
            $tone = 'update';
        }

        $label = Str::title(str_replace(['.', '_', '-'], ' ', $clean));

        return [$label, $tone];
    }

    private function resolveModuleLabel(string $action, string $typeSlug): string
    {
        $a = strtolower($action);
        if (str_starts_with($a, 'ess.')) {
            return 'Employee Self-Service (ESS)';
        }
        if (str_starts_with($a, 'offer_letter.') || str_contains($typeSlug, 'offer') || str_contains($typeSlug, 'candidate') || str_contains($typeSlug, 'onboarding')) {
            return 'Recruitment & Onboarding';
        }
        if (str_starts_with($a, 'api.')) {
            return 'External API & Integrations';
        }

        return match (true) {
            in_array($typeSlug, ['employment', 'person', 'employee_assignment', 'employee_promotion', 'employee_transfer', 'employee_termination'], true) => 'Employees & Profile',
            str_contains($typeSlug, 'bank') || str_contains($typeSlug, 'payment') => 'Banking & Payments',
            str_contains($typeSlug, 'payroll') || str_contains($typeSlug, 'compensation') || str_contains($typeSlug, 'salary') => 'Compensation & Payroll',
            str_contains($typeSlug, 'document') => 'Documents & Compliance',
            str_contains($typeSlug, 'leave') || str_contains($typeSlug, 'attendance') || str_contains($typeSlug, 'shift') => 'Leave & Attendance',
            str_contains($typeSlug, 'expense') => 'Expenses & Claims',
            in_array($typeSlug, ['user', 'role', 'permission', 'user_scope_assignment'], true) => 'Users, Roles & Access',
            in_array($typeSlug, ['legal_entity', 'company', 'branch', 'department', 'team', 'job_position'], true) => 'Organization & Entities',
            str_contains($typeSlug, 'workflow') => 'Approvals & Workflows',
            default => 'System Governance',
        };
    }

    /**
     * Build clean, human-readable Field | Before | After rows from old_values, new_values, and audit_log_details.
     *
     * @param  array<string, mixed>  $oldArr
     * @param  array<string, mixed>  $newArr
     * @param  list<object>  $detailRows
     * @return list<array{field:string,before:string,after:string}>
     */
    private function buildChanges(string $action, array $oldArr, array $newArr, array $detailRows): array
    {
        $changes = [];
        $consumedNewKeys = [];

        // 1. Special clean handling for photo removal / updates
        if ($action === 'employee.photo.removed') {
            $removed = (string) ($newArr['removed_path'] ?? $oldArr['profile_photo_path'] ?? '');
            $fileLabel = $removed !== '' ? basename($removed) : 'Existing profile photo';

            return [[
                'field' => 'Profile Photo',
                'before' => $fileLabel,
                'after' => 'Removed',
            ]];
        }

        if ($action === 'employee.photo.updated') {
            $newPhoto = (string) ($newArr['profile_photo_path'] ?? '');
            $oldPhoto = (string) ($oldArr['profile_photo_path'] ?? '');

            return [[
                'field' => 'Profile Photo',
                'before' => $oldPhoto !== '' ? basename($oldPhoto) : 'None',
                'after' => $newPhoto !== '' ? basename($newPhoto) : 'Updated',
            ]];
        }

        if ($action === 'employee.name.field_cleared' && ! empty($newArr['cleared_field'])) {
            $fieldName = $this->humanizeFieldName((string) $newArr['cleared_field']);

            return [[
                'field' => $fieldName,
                'before' => ! empty($oldArr[(string) $newArr['cleared_field']]) ? (string) $oldArr[(string) $newArr['cleared_field']] : 'Previous value',
                'after' => 'Cleared (Empty)',
            ]];
        }

        // 2. Prefer explicit audit_log_details rows if recorded
        if ($detailRows !== []) {
            foreach ($detailRows as $d) {
                $key = (string) $d->field_name;
                if ($this->shouldIgnoreKey($key)) {
                    continue;
                }
                $before = $this->humanizeFieldValue($key, $d->old_value);
                $after = $this->humanizeFieldValue($key, $d->new_value);
                if ($before === $after) {
                    continue;
                }
                $changes[] = [
                    'field' => $this->humanizeFieldName($key),
                    'before' => $before,
                    'after' => $after,
                ];
            }

            if ($changes !== []) {
                return array_slice($changes, 0, 20);
            }
        }

        // 3. Pair custom old_* / new_* keys inside new_values (e.g. old_name & new_name)
        foreach (self::PAIRED_KEYS as $oldKey => [$newKey, $label]) {
            if (array_key_exists($oldKey, $newArr) && array_key_exists($newKey, $newArr)) {
                $consumedNewKeys[$oldKey] = true;
                $consumedNewKeys[$newKey] = true;
                $before = $this->humanizeFieldValue($oldKey, $newArr[$oldKey]);
                $after = $this->humanizeFieldValue($newKey, $newArr[$newKey]);
                $changes[] = [
                    'field' => $label,
                    'before' => $before,
                    'after' => $after,
                ];
            }
        }

        // 4. Compare standard old_values vs new_values
        $allKeys = array_values(array_unique(array_merge(array_keys($oldArr), array_keys($newArr))));
        foreach ($allKeys as $key) {
            $keyStr = (string) $key;
            if (isset($consumedNewKeys[$keyStr]) || $this->shouldIgnoreKey($keyStr)) {
                continue;
            }

            $hasOld = array_key_exists($keyStr, $oldArr);
            $hasNew = array_key_exists($keyStr, $newArr);

            $oldVal = $hasOld ? $oldArr[$keyStr] : null;
            $newVal = $hasNew ? $newArr[$keyStr] : null;

            // Skip unchanged keys when both old & new exist
            if ($hasOld && $hasNew && $oldVal === $newVal) {
                continue;
            }
            // Skip null-only metadata keys when there is no old value
            if (! $hasOld && ($newVal === null || $newVal === '')) {
                continue;
            }

            $changes[] = [
                'field' => $this->humanizeFieldName($keyStr),
                'before' => $hasOld ? $this->humanizeFieldValue($keyStr, $oldVal) : '—',
                'after' => $hasNew ? $this->humanizeFieldValue($keyStr, $newVal) : '—',
            ];
        }

        return array_slice($changes, 0, 20);
    }

    /**
     * @param  list<array{field:string,before:string,after:string}>  $changes
     */
    private function buildAuditSummary(string $actorName, string $actionLabel, string $targetLabel, array $changes): string
    {
        $verb = $this->lowercaseFirst($actionLabel);

        if (count($changes) === 1) {
            $c = $changes[0];
            if ($c['before'] !== '—' && $c['after'] !== '—') {
                return "{$actorName} {$verb} for {$targetLabel} ({$c['field']}: \"{$c['before']}\" → \"{$c['after']}\").";
            }
            if ($c['after'] !== '—') {
                return "{$actorName} {$verb} for {$targetLabel} ({$c['field']}: {$c['after']}).";
            }
        }

        if (count($changes) > 1) {
            $fieldNames = array_slice(array_column($changes, 'field'), 0, 3);
            $more = count($changes) > 3 ? ' +' . (count($changes) - 3) . ' more' : '';

            return "{$actorName} {$verb} for {$targetLabel} — changed " . implode(', ', $fieldNames) . "{$more}.";
        }

        return "{$actorName} {$verb} for {$targetLabel}.";
    }

    /**
     * @return array{0:string,1:string}
     */
    private function describeAccessType(string $accessType, string $resType): array
    {
        return match ($accessType) {
            'view_unmasked_bank' => ['Viewed Unmasked Bank Account', 'Banking & Payroll'],
            'view_employee_profile_pii' => ['Viewed Sensitive Employee PII & IDs', 'Employees & Identity'],
            'view_unmasked_identifier' => ['Viewed Unmasked Government ID', 'Employees & Identity'],
            'download_document' => ['Downloaded Confidential Document', 'Documents & Compliance'],
            'export_payroll' => ['Exported Payroll Data', 'Compensation & Payroll'],
            default => [
                Str::title(str_replace('_', ' ', $accessType ?: 'Viewed Sensitive Record')),
                str_contains($resType, 'bank') ? 'Banking & Payroll' : 'Sensitive Data Access',
            ],
        };
    }

    private function describeSecurityEvent(string $eventType): string
    {
        return match (strtolower(trim($eventType))) {
            'audit_logs.deleted' => 'Audit / Governance Logs Deleted',
            'audit_logs.delete_denied' => 'Blocked Unauthorized Log Deletion',
            'audit_logs.exported' => 'Audit Report Exported',
            'unauthorized_scope_access' => 'Blocked Cross-Entity Access Attempt',
            'unauthorized_permission_attempt' => 'Blocked Unauthorized Action Attempt',
            'notification_rules.deleted' => 'Notification Rule Deleted',
            'backup_snapshots.deleted' => 'Backup Snapshot Deleted',
            'mfa.enabled' => 'Two-Factor Authentication Enabled',
            'mfa.disabled' => 'Two-Factor Authentication Disabled',
            'password.changed' => 'Account Password Changed',
            default => Str::title(str_replace(['.', '_'], ' ', $eventType)),
        };
    }

    /**
     * @param  array<string, mixed>  $meta
     */
    private function buildSecuritySummary(string $eventType, string $actorName, array $meta): string
    {
        return match (strtolower(trim($eventType))) {
            'audit_logs.deleted' => sprintf(
                '%s deleted %d %s log record(s) (Scope: %s).',
                $actorName,
                (int) ($meta['deleted_count'] ?? 0),
                str_replace('_', ' ', (string) ($meta['dataset'] ?? 'audit')),
                str_replace('_', ' ', (string) ($meta['mode'] ?? 'selected'))
            ),
            'audit_logs.exported' => sprintf(
                '%s exported %d %s log record(s) as %s.',
                $actorName,
                (int) ($meta['rows_count'] ?? 0),
                (string) ($meta['dataset'] ?? 'audit'),
                strtoupper((string) ($meta['format'] ?? 'excel'))
            ),
            'unauthorized_scope_access' => sprintf(
                '%s attempted to access a restricted legal entity (%s).',
                $actorName,
                (string) ($meta['context'] ?? 'restricted module')
            ),
            'unauthorized_permission_attempt' => sprintf(
                '%s attempted an action without required permission (%s).',
                $actorName,
                (string) ($meta['permission'] ?? 'unknown')
            ),
            default => "{$actorName} triggered {$this->describeSecurityEvent($eventType)}.",
        };
    }

    private function normalizeTypeSlug(string $rawType): string
    {
        $base = str_contains($rawType, '\\') ? class_basename($rawType) : $rawType;
        $snake = Str::snake($base);

        return match ($snake) {
            'employments' => 'employment',
            'persons' => 'person',
            'users' => 'user',
            'employee_bank_accounts' => 'employee_bank_account',
            'employee_documents' => 'employee_document',
            'leave_requests' => 'leave_request',
            'expense_claims' => 'expense_claim',
            'payroll_runs' => 'payroll_run',
            'legal_entities' => 'legal_entity',
            'departments' => 'department',
            'branches' => 'branch',
            default => $snake,
        };
    }

    private function shouldIgnoreKey(string $key): bool
    {
        $k = strtolower($key);
        if (in_array($k, self::IGNORED_DIFF_KEYS, true)) {
            return true;
        }

        return str_contains($k, 'password') || str_contains($k, 'secret') || str_contains($k, 'token');
    }

    private function humanizeFieldName(string $key): string
    {
        $map = [
            'first_name' => 'First Name',
            'middle_name' => 'Middle Name',
            'last_name' => 'Last Name',
            'preferred_name' => 'Preferred Name',
            'date_of_birth' => 'Date of Birth',
            'gender_code' => 'Gender',
            'marital_status' => 'Marital Status',
            'blood_group' => 'Blood Group',
            'profile_photo_path' => 'Profile Photo',
            'hire_date' => 'Hire Date',
            'employment_start_date' => 'Start Date',
            'employment_end_date' => 'End Date',
            'work_timezone' => 'Work Timezone',
            'employee_number' => 'Employee ID',
            'employment_status_id' => 'Employment Status',
            'legal_entity_id' => 'Legal Entity',
            'deleted_count' => 'Records Deleted',
            'rows_count' => 'Rows Exported',
            'ip' => 'IP Address',
        ];

        $lower = strtolower($key);
        if (isset($map[$lower])) {
            return $map[$lower];
        }

        return Str::title(str_replace(['_', '.'], ' ', preg_replace('/_id$/', '', $lower) ?? $lower));
    }

    private function humanizeFieldValue(string $key, mixed $value): string
    {
        if ($value === null || $value === '') {
            return '—';
        }
        if (is_bool($value)) {
            return $value ? 'Yes' : 'No';
        }
        if (is_array($value)) {
            $flat = [];
            foreach ($value as $k => $v) {
                if (is_scalar($v)) {
                    $flat[] = is_int($k) ? (string) $v : "{$k}: {$v}";
                }
            }
            $joined = implode(', ', array_slice($flat, 0, 8));

            return $joined !== '' ? Str::limit($joined, 140) : 'Updated';
        }

        $str = trim((string) $value);
        if ($str === '') {
            return '—';
        }

        if (str_contains(strtolower($key), 'path') && str_contains($str, '/')) {
            return basename($str);
        }

        return Str::limit($str, 140);
    }

    private function humanizeRoutePath(string $path): string
    {
        $clean = trim($path, '/');
        if ($clean === '') {
            return '';
        }

        return match (true) {
            str_starts_with($clean, 'employees') => 'Employee Directory / 360°',
            str_starts_with($clean, 'ess') => 'ESS Portal',
            str_starts_with($clean, 'approvals') => 'Unified Approvals Inbox',
            str_starts_with($clean, 'recruitment') => 'Recruitment & Onboarding',
            str_starts_with($clean, 'compensation') || str_starts_with($clean, 'payroll') => 'Compensation & Payroll',
            str_starts_with($clean, 'leave-attendance') => 'Leave & Attendance',
            str_starts_with($clean, 'administration/users') => 'Users & Access Management',
            str_starts_with($clean, 'administration/audit') => 'Security & Audit Logs',
            str_starts_with($clean, 'administration/settings') => 'Site Settings',
            default => '/' . $clean,
        };
    }

    private function formatDeviceSummary(string $browser, string $os, string $deviceType, string $userAgent): string
    {
        $b = trim($browser);
        $o = trim($os);
        $d = trim($deviceType);

        if ($b === '' && $userAgent !== '') {
            $b = match (true) {
                (bool) preg_match('/edg\//i', $userAgent) => 'Edge',
                (bool) preg_match('/opr\/|opera/i', $userAgent) => 'Opera',
                (bool) preg_match('/chrome\/|crios/i', $userAgent) => 'Chrome',
                (bool) preg_match('/firefox\/|fxios/i', $userAgent) => 'Firefox',
                (bool) preg_match('/safari\//i', $userAgent) && ! preg_match('/chrome|chromium/i', $userAgent) => 'Safari',
                (bool) preg_match('/curl|postman|python/i', $userAgent) => 'API / CLI',
                default => '',
            };
        }

        if ($o === '' && $userAgent !== '') {
            $o = match (true) {
                (bool) preg_match('/windows nt 10|windows nt 11/i', $userAgent) => 'Windows 10/11',
                (bool) preg_match('/windows/i', $userAgent) => 'Windows',
                (bool) preg_match('/mac os x|macintosh/i', $userAgent) => 'macOS',
                (bool) preg_match('/android/i', $userAgent) => 'Android',
                (bool) preg_match('/iphone|ipad|ios/i', $userAgent) => 'iOS',
                (bool) preg_match('/linux/i', $userAgent) => 'Linux',
                default => '',
            };
        }

        $parts = array_values(array_filter([$b, $o]));
        $label = implode(' · ', $parts);
        if ($d !== '' && $label !== '') {
            $label .= ' (' . Str::title($d) . ')';
        }

        return $label !== '' ? $label : 'Web / System';
    }

    /**
     * @return array<string, mixed>
     */
    private function decodeJson(mixed $raw): array
    {
        if (is_array($raw)) {
            return $raw;
        }
        if (! is_string($raw) || trim($raw) === '') {
            return [];
        }
        $decoded = json_decode($raw, true);

        return is_array($decoded) ? $decoded : [];
    }

    private function lowercaseFirst(string $text): string
    {
        if ($text === '') {
            return '';
        }
        if (str_starts_with($text, 'ESS ') || str_starts_with($text, 'API ') || str_starts_with($text, 'PII ')) {
            return $text;
        }

        return lcfirst($text);
    }
}
