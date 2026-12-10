<?php

declare(strict_types=1);

namespace App\Domains\Reporting\Services;

use App\Domains\Administration\Services\ScopeAuthorizationService;
use App\Domains\Administration\Services\SecurityAuditService;
use App\Domains\Identity\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use InvalidArgumentException;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ReportingService
{
    public function __construct(
        private readonly ScopeAuthorizationService $scopeService,
        private readonly SecurityAuditService $securityAudit,
    ) {}

    /**
     * Execute a scoped analytical dataset query.
     *
     * @return array<int, array<string, mixed>>
     */
    public function runDataset(User $user, string $dataset): array
    {
        $allowedEntityIds = $this->scopeService->allowedLegalEntityIds($user);

        return match ($dataset) {
            'employees' => DB::table('employments')
                ->join('persons', 'persons.id', '=', 'employments.person_id')
                ->join('legal_entities', 'legal_entities.id', '=', 'employments.legal_entity_id')
                ->join('countries', 'countries.id', '=', 'legal_entities.country_id')
                ->join('employment_statuses', 'employment_statuses.id', '=', 'employments.employment_status_id')
                ->when($allowedEntityIds !== null, fn ($q) => $q->whereIn('employments.legal_entity_id', $allowedEntityIds))
                ->whereNull('employments.deleted_at')
                ->select([
                    'employments.employee_number',
                    'persons.first_name',
                    'persons.last_name',
                    'legal_entities.code as legal_entity',
                    'countries.name as country',
                    'employment_statuses.name as status',
                    'employments.hire_date',
                    'employments.work_timezone',
                ])
                ->orderBy('employments.id')
                ->get()
                ->map(static fn ($row): array => (array) $row)
                ->all(),

            'payroll_summary' => DB::table('payroll_runs')
                ->join('legal_entities', 'legal_entities.id', '=', 'payroll_runs.legal_entity_id')
                ->join('payroll_periods', 'payroll_periods.id', '=', 'payroll_runs.payroll_period_id')
                ->join('currencies', 'currencies.id', '=', 'payroll_runs.currency_id')
                ->when($allowedEntityIds !== null, fn ($q) => $q->whereIn('payroll_runs.legal_entity_id', $allowedEntityIds))
                ->select([
                    'payroll_runs.run_number',
                    'legal_entities.code as legal_entity',
                    'payroll_periods.name as period',
                    'currencies.code as currency',
                    'payroll_runs.total_gross_amount',
                    'payroll_runs.total_deductions_amount',
                    'payroll_runs.total_net_amount',
                    'payroll_runs.total_employer_cost_amount',
                    'payroll_runs.status',
                ])
                ->orderByDesc('payroll_runs.id')
                ->get()
                ->map(static fn ($row): array => (array) $row)
                ->all(),

            'leave_balances' => DB::table('leave_entitlements')
                ->join('employments', 'employments.id', '=', 'leave_entitlements.employment_id')
                ->join('persons', 'persons.id', '=', 'employments.person_id')
                ->join('legal_entities', 'legal_entities.id', '=', 'employments.legal_entity_id')
                ->join('leave_types', 'leave_types.id', '=', 'leave_entitlements.leave_type_id')
                ->when($allowedEntityIds !== null, fn ($q) => $q->whereIn('employments.legal_entity_id', $allowedEntityIds))
                ->select([
                    'employments.employee_number',
                    'persons.first_name',
                    'persons.last_name',
                    'legal_entities.code as legal_entity',
                    'leave_types.name as leave_type',
                    'leave_entitlements.leave_year',
                    'leave_entitlements.entitled_days',
                    'leave_entitlements.used_days',
                    'leave_entitlements.pending_days',
                    'leave_entitlements.available_balance_days',
                ])
                ->orderBy('employments.employee_number')
                ->get()
                ->map(static fn ($row): array => (array) $row)
                ->all(),

            'documents_expiry' => DB::table('employee_documents')
                ->join('employments', 'employments.id', '=', 'employee_documents.employment_id')
                ->join('persons', 'persons.id', '=', 'employments.person_id')
                ->join('legal_entities', 'legal_entities.id', '=', 'employments.legal_entity_id')
                ->join('document_types', 'document_types.id', '=', 'employee_documents.document_type_id')
                ->when($allowedEntityIds !== null, fn ($q) => $q->whereIn('employments.legal_entity_id', $allowedEntityIds))
                ->whereNotNull('employee_documents.expiry_date')
                ->whereNull('employee_documents.deleted_at')
                ->select([
                    'employments.employee_number',
                    'persons.first_name',
                    'persons.last_name',
                    'legal_entities.code as legal_entity',
                    'document_types.name as document_type',
                    'employee_documents.title',
                    'employee_documents.expiry_date',
                ])
                ->orderBy('employee_documents.expiry_date')
                ->get()
                ->map(static fn ($row): array => (array) $row)
                ->all(),

            default => throw new InvalidArgumentException("Unsupported report dataset: {$dataset}"),
        };
    }

    public function exportCsv(User $user, string $dataset): StreamedResponse
    {
        $rows = $this->runDataset($user, $dataset);

        $this->securityAudit->recordSensitiveDataAccess(
            $user->id,
            null,
            "report_{$dataset}",
            null,
            'export_csv'
        );

        $filename = sprintf('hrms-%s-%s.csv', $dataset, now('UTC')->format('Ymd-His'));

        return response()->streamDownload(static function () use ($rows): void {
            $out = fopen('php://output', 'w');
            if ($out === false) {
                return;
            }

            if ($rows !== []) {
                fputcsv($out, array_keys($rows[0]));
                foreach ($rows as $row) {
                    fputcsv($out, array_map(static fn ($v): string => $v === null ? '' : (string) $v, $row));
                }
            } else {
                fputcsv($out, ['message']);
                fputcsv($out, ['No records found in authorized scope']);
            }

            fclose($out);
        }, $filename, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /**
     * @param  array<int, string>  $columns
     */
    public function saveReportTemplate(User $user, string $name, string $dataset, array $columns): string
    {
        $uuid = (string) Str::uuid();
        DB::table('saved_reports')->insert([
            'uuid' => $uuid,
            'created_by_user_id' => $user->id,
            'name' => $name,
            'base_dataset' => $dataset,
            'selected_columns' => json_encode($columns),
            'is_shared' => true,
            'created_at' => now('UTC'),
            'updated_at' => now('UTC'),
        ]);

        return $uuid;
    }
}
