<?php

declare(strict_types=1);

namespace App\Http\Controllers\Payroll;

use App\Domains\Administration\Services\ScopeAuthorizationService;
use App\Domains\Administration\Services\SystemSettingsService;
use App\Domains\Compensation\Models\EmployeeCompensation;
use App\Domains\Compensation\Models\SalaryStructure;
use App\Domains\EmployeeCore\Models\Employment;
use App\Domains\Identity\Models\User;
use App\Domains\Organization\Models\LegalEntity;
use App\Domains\Payroll\Models\PayrollPeriod;
use App\Domains\Payroll\Models\PayrollRun;
use App\Domains\Payroll\Services\PayrollProcessingService;
use App\Domains\Payroll\Services\PayslipDocumentService;
use App\Http\Controllers\Controller;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

class PayrollController extends Controller
{
    public function __construct(
        private readonly ScopeAuthorizationService $scopeService,
        private readonly SystemSettingsService $settingsService,
        private readonly PayrollProcessingService $payrollService,
        private readonly PayslipDocumentService $payslipDocumentService,
    ) {}

    public function index(Request $request): Response
    {
        /** @var User $user */
        $user = $request->user();
        $this->scopeService->authorizePermission($user, 'compensation.view');

        $allowedEntityIds = $this->scopeService->allowedLegalEntityIds($user);
        $workEmailTypeId = (int) (DB::table('contact_types')->where('code', 'work_email')->value('id') ?? 0);
        $payslipSearch = trim((string) $request->query('payslip_q', ''));
        $compSearch = trim((string) $request->query('comp_q', ''));

        return Inertia::render('Payroll/Index', [
            'filters' => [
                'payslip_q' => $payslipSearch,
                'comp_q' => $compSearch,
            ],
            'recentPayslipUuids' => session('last_generated_payslip_uuids', []),
            'compensationComponents' => DB::table('employee_compensation_components')
                ->join('employee_compensations', 'employee_compensations.id', '=', 'employee_compensation_components.employee_compensation_id')
                ->join('employments', 'employments.id', '=', 'employee_compensations.employment_id')
                ->join('persons', 'persons.id', '=', 'employments.person_id')
                ->join('salary_components', 'salary_components.id', '=', 'employee_compensation_components.salary_component_id')
                ->join('component_types', 'component_types.id', '=', 'salary_components.component_type_id')
                ->when($allowedEntityIds !== null, fn($q) => $q->whereIn('employee_compensations.legal_entity_id', $allowedEntityIds))
                ->select([
                    'employee_compensation_components.id',
                    'employee_compensation_components.amount',
                    'employments.employee_number',
                    'persons.first_name',
                    'salary_components.code as component_code',
                    'salary_components.name as component_name',
                    'component_types.code as category_code',
                ])
                ->orderByDesc('employee_compensation_components.id')
                ->limit(30)
                ->get(),
            'legalEntities' => DB::table('legal_entities')
                ->join('currencies', 'currencies.id', '=', 'legal_entities.base_currency_id')
                ->when($allowedEntityIds !== null, fn($q) => $q->whereIn('legal_entities.id', $allowedEntityIds))
                ->select(['legal_entities.id', 'legal_entities.code', 'legal_entities.legal_name', 'currencies.code as currency_code', 'currencies.symbol as currency_symbol'])
                ->get(),
            'employments' => DB::table('employments')
                ->join('persons', 'persons.id', '=', 'employments.person_id')
                ->join('legal_entities', 'legal_entities.id', '=', 'employments.legal_entity_id')
                ->when($allowedEntityIds !== null, fn($q) => $q->whereIn('employments.legal_entity_id', $allowedEntityIds))
                ->whereNull('employments.deleted_at')
                ->select([
                    'employments.id',
                    'employments.employee_number',
                    'employments.legal_entity_id',
                    'persons.first_name',
                    'persons.last_name',
                    'legal_entities.code as legal_entity_code',
                    DB::raw("COALESCE(
                        (SELECT pcd.value FROM person_contact_details pcd WHERE pcd.person_id = persons.id AND pcd.contact_type_id = {$workEmailTypeId} ORDER BY pcd.id DESC LIMIT 1),
                        (SELECT u.email FROM users u WHERE u.person_id = persons.id ORDER BY u.id DESC LIMIT 1),
                        ''
                    ) as work_email"),
                ])
                ->orderBy('employments.employee_number')
                ->get(),
            'compensations' => DB::table('employee_compensations')
                ->join('employments', 'employments.id', '=', 'employee_compensations.employment_id')
                ->join('persons', 'persons.id', '=', 'employments.person_id')
                ->join('currencies', 'currencies.id', '=', 'employee_compensations.currency_id')
                ->when($allowedEntityIds !== null, fn($q) => $q->whereIn('employee_compensations.legal_entity_id', $allowedEntityIds))
                ->when($compSearch !== '', function ($q) use ($compSearch): void {
                    $like = '%' . $compSearch . '%';
                    $q->where(function ($sub) use ($like): void {
                        $sub->where('employments.employee_number', 'like', $like)
                            ->orWhere('persons.first_name', 'like', $like)
                            ->orWhere('persons.last_name', 'like', $like);
                    });
                })
                ->select([
                    'employee_compensations.*',
                    'employments.employee_number',
                    'persons.first_name',
                    'persons.last_name',
                    'currencies.code as currency_code',
                ])
                ->orderByDesc('employee_compensations.id')
                ->paginate($this->settingsService->perPage(), ['*'], 'comp_page')
                ->withQueryString(),
            'periods' => DB::table('payroll_periods')
                ->join('legal_entities', 'legal_entities.id', '=', 'payroll_periods.legal_entity_id')
                ->when($allowedEntityIds !== null, fn($q) => $q->whereIn('payroll_periods.legal_entity_id', $allowedEntityIds))
                ->select(['payroll_periods.*', 'legal_entities.code as legal_entity_code'])
                ->orderByDesc('payroll_periods.id')
                ->get(),
            'runs' => DB::table('payroll_runs')
                ->join('legal_entities', 'legal_entities.id', '=', 'payroll_runs.legal_entity_id')
                ->join('payroll_periods', 'payroll_periods.id', '=', 'payroll_runs.payroll_period_id')
                ->join('currencies', 'currencies.id', '=', 'payroll_runs.currency_id')
                ->when($allowedEntityIds !== null, fn($q) => $q->whereIn('payroll_runs.legal_entity_id', $allowedEntityIds))
                ->select(['payroll_runs.*', 'legal_entities.code as legal_entity_code', 'payroll_periods.name as period_name', 'currencies.code as currency_code'])
                ->orderByDesc('payroll_runs.id')
                ->get(),
            'adjustments' => DB::table('payroll_adjustments')
                ->join('employments', 'employments.id', '=', 'payroll_adjustments.employment_id')
                ->join('persons', 'persons.id', '=', 'employments.person_id')
                ->join('currencies', 'currencies.id', '=', 'payroll_adjustments.currency_id')
                ->when($allowedEntityIds !== null, fn($q) => $q->whereIn('employments.legal_entity_id', $allowedEntityIds))
                ->select([
                    'payroll_adjustments.*',
                    'employments.employee_number',
                    'persons.first_name',
                    'persons.last_name',
                    'currencies.code as currency_code',
                ])
                ->orderByDesc('payroll_adjustments.id')
                ->limit(25)
                ->get(),
            'payslips' => DB::table('payslips')
                ->join('employments', 'employments.id', '=', 'payslips.employment_id')
                ->join('persons', 'persons.id', '=', 'employments.person_id')
                ->join('payroll_items', 'payroll_items.id', '=', 'payslips.payroll_item_id')
                ->join('currencies', 'currencies.id', '=', 'payroll_items.currency_id')
                ->when($allowedEntityIds !== null, fn($q) => $q->whereIn('employments.legal_entity_id', $allowedEntityIds))
                ->when($payslipSearch !== '', function ($q) use ($payslipSearch): void {
                    $like = '%' . $payslipSearch . '%';
                    $q->where(function ($sub) use ($like): void {
                        $sub->where('payslips.payslip_number', 'like', $like)
                            ->orWhere('employments.employee_number', 'like', $like)
                            ->orWhere('persons.first_name', 'like', $like)
                            ->orWhere('persons.last_name', 'like', $like)
                            ->orWhere('payroll_items.calculation_trace', 'like', $like);
                    });
                })
                ->select([
                    'payslips.uuid',
                    'payslips.payslip_number',
                    'payslips.is_published',
                    'payslips.published_at',
                    'employments.employee_number',
                    'persons.first_name',
                    'persons.last_name',
                    'payroll_items.basic_amount',
                    'payroll_items.total_earnings_amount',
                    'payroll_items.total_deductions_amount',
                    'payroll_items.tax_amount',
                    'payroll_items.statutory_employee_amount',
                    'payroll_items.net_pay_amount',
                    'payroll_items.calculation_trace',
                    'currencies.code as currency_code',
                    'currencies.symbol as currency_symbol',
                    DB::raw("COALESCE(
                        (SELECT pcd.value FROM person_contact_details pcd WHERE pcd.person_id = persons.id AND pcd.contact_type_id = {$workEmailTypeId} ORDER BY pcd.id DESC LIMIT 1),
                        (SELECT u.email FROM users u WHERE u.person_id = persons.id ORDER BY u.id DESC LIMIT 1),
                        ''
                    ) as work_email"),
                ])
                ->orderByDesc('payslips.updated_at')
                ->orderByDesc('payslips.id')
                ->paginate($this->settingsService->perPage(), ['*'], 'payslips_page')
                ->withQueryString(),
            'paymentBatches' => DB::table('payroll_payment_batches')
                ->join('payroll_runs', 'payroll_runs.id', '=', 'payroll_payment_batches.payroll_run_id')
                ->join('currencies', 'currencies.id', '=', 'payroll_payment_batches.currency_id')
                ->when($allowedEntityIds !== null, fn($q) => $q->whereIn('payroll_runs.legal_entity_id', $allowedEntityIds))
                ->select([
                    'payroll_payment_batches.*',
                    'payroll_runs.run_number',
                    'currencies.code as currency_code',
                ])
                ->orderByDesc('payroll_payment_batches.id')
                ->get(),
        ]);
    }

    public function generateIndividualPayslips(Request $request): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $this->scopeService->authorizePermission($user, 'payroll.process');

        $validated = $request->validate([
            'target_mode' => ['required', 'in:single,selected,all'],
            'employment_id' => ['nullable', 'integer', 'exists:employments,id'],
            'employment_ids' => ['nullable', 'array'],
            'employment_ids.*' => ['integer', 'exists:employments,id'],
            'month_label' => ['required', 'string', 'max:30'],
            'check_date' => ['required', 'date'],
            'check_number' => ['nullable', 'string', 'max:50'],
            'hours_worked' => ['nullable', 'string', 'max:30'],
            'rate_label' => ['nullable', 'string', 'max:80'],
            'gross_amount' => ['nullable', 'numeric', 'min:0'],
            'deductions_amount' => ['nullable', 'numeric', 'min:0'],
            'send_email_immediately' => ['nullable', 'boolean'],
        ]);

        if ($validated['target_mode'] === 'single' && empty($validated['employment_id'])) {
            return redirect()->back()->with('error', 'Please select an employee before generating an individual payslip.');
        }

        $selectedIds = array_values(array_unique(array_filter(array_map('intval', $validated['employment_ids'] ?? []))));
        if ($validated['target_mode'] === 'selected' && $selectedIds === []) {
            return redirect()->back()->with('error', 'Please select at least one employee from the multi-select list.');
        }

        $allowedEntityIds = $this->scopeService->allowedLegalEntityIds($user);

        $employments = Employment::query()
            ->whereNull('deleted_at')
            ->when($validated['target_mode'] === 'single', fn($q) => $q->where('id', (int) $validated['employment_id']))
            ->when($validated['target_mode'] === 'selected', fn($q) => $q->whereIn('id', $selectedIds))
            ->when($allowedEntityIds !== null, fn($q) => $q->whereIn('legal_entity_id', $allowedEntityIds))
            ->get();

        if ($employments->isEmpty()) {
            return redirect()->back()->with('error', 'No eligible registered employees found for payslip generation.');
        }

        $generatedUuids = [];
        $emailedCount = 0;
        $firstEmailError = null;

        foreach ($employments as $emp) {
            $uuid = $this->payslipDocumentService->generateForEmployment($emp, $user->id, [
                'month_label' => $validated['month_label'],
                'check_date' => $validated['check_date'],
                'check_number' => $validated['target_mode'] === 'single' ? ($validated['check_number'] ?? null) : null,
                'hours_worked' => $validated['hours_worked'] ?? null,
                'rate_label' => $validated['rate_label'] ?? null,
                'gross_amount' => $validated['target_mode'] !== 'all' ? ($validated['gross_amount'] ?? null) : null,
                'deductions_amount' => $validated['target_mode'] !== 'all' ? ($validated['deductions_amount'] ?? null) : null,
            ]);
            $generatedUuids[] = $uuid;

            // Touch updated_at so newly generated/updated payslips float immediately to the top of Page 1
            DB::table('payslips')->where('uuid', $uuid)->update(['updated_at' => now('UTC')]);

            if (! empty($validated['send_email_immediately'])) {
                try {
                    $this->payslipDocumentService->emailPayslip($uuid);
                    $emailedCount++;
                } catch (Throwable $e) {
                    $firstEmailError ??= $e->getMessage();
                }
            }
        }

        $generatedCount = count($generatedUuids);
        $emailSuffix = ! empty($validated['send_email_immediately'])
            ? " and emailed to {$emailedCount} employee(s)." . ($firstEmailError !== null ? " (Note: {$firstEmailError})" : '')
            : '.';

        return redirect()->back()
            ->with('success', "Generated {$generatedCount} monthly payslip(s) for {$validated['month_label']}{$emailSuffix}")
            ->with('last_generated_payslip_uuids', $generatedUuids);
    }

    public function downloadPayslipPdf(Request $request, string $uuid): HttpResponse
    {
        /** @var User $user */
        $user = $request->user();
        $bundle = $this->payslipDocumentService->buildPdfBundle($uuid);
        $this->scopeService->authorizeLegalEntity($user, (int) $bundle['payslip']->legal_entity_id, 'view_payslip');

        return $bundle['pdf']->download($bundle['filename']);
    }

    public function emailSinglePayslip(Request $request, string $uuid): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $bundle = $this->payslipDocumentService->buildPdfBundle($uuid);
        $this->scopeService->authorizeLegalEntity($user, (int) $bundle['payslip']->legal_entity_id, 'view_payslip');

        $validated = $request->validate([
            'override_email' => ['nullable', 'email', 'max:180'],
        ]);

        try {
            $sentTo = $this->payslipDocumentService->emailPayslip($uuid, $validated['override_email'] ?? null);

            return redirect()->back()->with('success', "Payslip PDF ({$bundle['filename']}) emailed to {$sentTo}.");
        } catch (Throwable $e) {
            return redirect()->back()->with('error', $e->getMessage());
        }
    }

    public function bulkEmailPayslips(Request $request): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $this->scopeService->authorizePermission($user, 'payroll.process');

        $validated = $request->validate([
            'scope' => ['nullable', 'in:month,selected,all'],
            'month_label' => ['nullable', 'string', 'max:30'],
            'payslip_uuids' => ['nullable', 'array'],
            'payslip_uuids.*' => ['string', 'max:64'],
        ]);

        $scope = (string) ($validated['scope'] ?? 'month');
        $allowedEntityIds = $this->scopeService->allowedLegalEntityIds($user);

        $query = DB::table('payslips')
            ->join('employments', 'employments.id', '=', 'payslips.employment_id')
            ->join('payroll_items', 'payroll_items.id', '=', 'payslips.payroll_item_id')
            ->when($allowedEntityIds !== null, fn($q) => $q->whereIn('employments.legal_entity_id', $allowedEntityIds))
            ->select(['payslips.uuid']);

        if ($scope === 'selected') {
            $uuids = array_values(array_unique(array_filter($validated['payslip_uuids'] ?? [])));
            if ($uuids === []) {
                return redirect()->back()->with('error', 'Please select at least one payslip checkbox before sending selected emails.');
            }
            $query->whereIn('payslips.uuid', $uuids);
            $label = count($uuids) . ' selected payslip(s)';
        } elseif ($scope === 'all') {
            $label = 'all registered employees';
        } else {
            $month = trim((string) ($validated['month_label'] ?? ''));
            if ($month === '') {
                return redirect()->back()->with('error', 'Please enter a Payment Month Label (e.g. Dec-26).');
            }
            $query->where('payroll_items.calculation_trace', 'like', '%"month_label":"' . $month . '"%');
            $label = "month '{$month}'";
        }

        $payslips = $query->get();

        if ($payslips->isEmpty()) {
            return redirect()->back()->with('error', "No generated payslips found for {$label}.");
        }

        $sent = 0;
        $skipped = 0;
        $firstError = null;

        foreach ($payslips as $ps) {
            try {
                $this->payslipDocumentService->emailPayslip((string) $ps->uuid);
                $sent++;
            } catch (Throwable $e) {
                $skipped++;
                $firstError ??= $e->getMessage();
            }
        }

        if ($sent === 0 && $firstError !== null) {
            return redirect()->back()->with('error', "Email dispatch failed ({$skipped} skipped): {$firstError}");
        }

        $errNote = $firstError !== null ? " First error: {$firstError}" : '';

        return redirect()->back()->with('success', "Payslip email dispatch complete for {$label}: {$sent} sent, {$skipped} skipped.{$errNote}");
    }

    public function destroyPayslip(Request $request, string $uuid): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $this->scopeService->authorizePermission($user, 'payroll.process');

        $deleted = $this->purgePayslipsByUuids($user, [$uuid]);
        if ($deleted === 0) {
            return redirect()->back()->with('error', 'Payslip record not found or already deleted.');
        }

        return redirect()->back()->with('success', 'Payslip deleted cleanly and storage freed.');
    }

    public function bulkDestroyPayslips(Request $request): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $this->scopeService->authorizePermission($user, 'payroll.process');

        $validated = $request->validate([
            'scope' => ['required', 'in:selected,month,all'],
            'month_label' => ['nullable', 'string', 'max:30'],
            'payslip_uuids' => ['nullable', 'array'],
            'payslip_uuids.*' => ['string', 'max:64'],
        ]);

        $scope = (string) $validated['scope'];
        $allowedEntityIds = $this->scopeService->allowedLegalEntityIds($user);

        if ($scope === 'selected') {
            $uuids = array_values(array_unique(array_filter($validated['payslip_uuids'] ?? [])));
            if ($uuids === []) {
                return redirect()->back()->with('error', 'Please select at least one payslip checkbox to delete.');
            }
            $deleted = $this->purgePayslipsByUuids($user, $uuids);

            return redirect()->back()->with('success', "Deleted {$deleted} selected payslip(s) cleanly and freed database space.");
        }

        $query = DB::table('payslips')
            ->join('employments', 'employments.id', '=', 'payslips.employment_id')
            ->join('payroll_items', 'payroll_items.id', '=', 'payslips.payroll_item_id')
            ->when($allowedEntityIds !== null, fn($q) => $q->whereIn('employments.legal_entity_id', $allowedEntityIds))
            ->select(['payslips.uuid']);

        if ($scope === 'month') {
            $month = trim((string) ($validated['month_label'] ?? ''));
            if ($month === '') {
                return redirect()->back()->with('error', 'Please enter a Payment Month Label (e.g. Dec-26) to delete.');
            }
            $query->where('payroll_items.calculation_trace', 'like', '%"month_label":"' . $month . '"%');
            $uuids = $query->pluck('payslips.uuid')->all();
            $deleted = $this->purgePayslipsByUuids($user, $uuids);

            return redirect()->back()->with('success', "Destroyed {$deleted} payslip(s) for month '{$month}'. You can regenerate anytime.");
        }

        // scope === 'all'
        $uuids = $query->pluck('payslips.uuid')->all();
        $deleted = $this->purgePayslipsByUuids($user, $uuids);

        return redirect()->back()->with('success', "Destroyed all {$deleted} generated payslip(s) and freed storage. Click Generate anytime to recreate.");
    }

    /**
     * Permanently purge payslips, version snapshots, and orphaned payroll items/runs to save database & disk space.
     *
     * @param  array<int, string>  $uuids
     */
    private function purgePayslipsByUuids(User $user, array $uuids): int
    {
        if ($uuids === []) {
            return 0;
        }

        $allowedEntityIds = $this->scopeService->allowedLegalEntityIds($user);

        $rows = DB::table('payslips')
            ->join('employments', 'employments.id', '=', 'payslips.employment_id')
            ->whereIn('payslips.uuid', $uuids)
            ->when($allowedEntityIds !== null, fn($q) => $q->whereIn('employments.legal_entity_id', $allowedEntityIds))
            ->select(['payslips.id', 'payslips.payroll_item_id', 'payslips.payslip_number'])
            ->get();

        if ($rows->isEmpty()) {
            return 0;
        }

        $payslipIds = $rows->pluck('id')->all();
        $itemIds = $rows->pluck('payroll_item_id')->unique()->all();

        $versionKeys = DB::table('payslip_versions')
            ->whereIn('payslip_id', $payslipIds)
            ->pluck('storage_key')
            ->all();

        foreach ($versionKeys as $key) {
            if (is_string($key) && $key !== '') {
                Storage::disk('local')->delete($key);
            }
        }

        DB::transaction(function () use ($payslipIds, $itemIds): void {
            $runEmpIds = DB::table('payroll_items')
                ->whereIn('id', $itemIds)
                ->pluck('payroll_run_employee_id')
                ->unique()
                ->all();

            $runIds = DB::table('payroll_run_employees')
                ->whereIn('id', $runEmpIds)
                ->pluck('payroll_run_id')
                ->unique()
                ->all();

            DB::table('payslip_versions')->whereIn('payslip_id', $payslipIds)->delete();
            DB::table('payslips')->whereIn('id', $payslipIds)->delete();
            DB::table('payroll_items')->whereIn('id', $itemIds)->delete();

            // Clean up any payroll_run_employees rows that no longer have payroll_items
            foreach ($runEmpIds as $reId) {
                if (! DB::table('payroll_items')->where('payroll_run_employee_id', $reId)->exists()) {
                    DB::table('payroll_run_employees')->where('id', $reId)->delete();
                }
            }

            // Clean up any payroll_runs that have no remaining employees and no payment batches
            foreach ($runIds as $rId) {
                $hasEmployees = DB::table('payroll_run_employees')->where('payroll_run_id', $rId)->exists();
                $hasBatches = DB::table('payroll_payment_batches')->where('payroll_run_id', $rId)->exists();
                if (! $hasEmployees && ! $hasBatches) {
                    DB::table('payroll_runs')->where('id', $rId)->delete();
                }
            }
        });

        return count($payslipIds);
    }

    public function storeCompensation(Request $request): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();

        $validated = $request->validate([
            'employment_id' => ['required', 'integer', 'exists:employments,id'],
            'basic_salary_amount' => ['required', 'numeric', 'min:0'],
            'gross_salary_amount' => ['required', 'numeric', 'gte:basic_salary_amount'],
            'effective_from' => ['required', 'date'],
            'revision_reason' => ['nullable', 'string', 'max:100'],
        ]);

        $employment = Employment::findOrFail((int) $validated['employment_id']);
        $this->scopeService->authorizePermission($user, 'compensation.manage', $employment->legal_entity_id);

        /** @var LegalEntity $entity */
        $entity = LegalEntity::findOrFail($employment->legal_entity_id);
        $monthlyFreqId = (int) DB::table('pay_frequencies')->where('code', 'monthly')->value('id');

        DB::transaction(function () use ($employment, $entity, $monthlyFreqId, $validated, $user): void {
            $previousComp = EmployeeCompensation::where('employment_id', $employment->id)
                ->where('status', 'active')
                ->orderByDesc('id')
                ->first();

            $prevDay = CarbonImmutable::parse((string) $validated['effective_from'])->subDay()->toDateString();
            EmployeeCompensation::where('employment_id', $employment->id)
                ->where('status', 'active')
                ->update([
                    'effective_to' => $prevDay,
                    'status' => 'superseded',
                ]);

            $structure = SalaryStructure::firstOrCreate(
                ['legal_entity_id' => $entity->id, 'code' => "STD-{$entity->code}"],
                [
                    'pay_frequency_id' => $monthlyFreqId,
                    'currency_id' => $entity->base_currency_id,
                    'name' => "{$entity->legal_name} Standard Monthly Structure",
                    'is_active' => true,
                ]
            );

            $newComp = EmployeeCompensation::create([
                'employment_id' => $employment->id,
                'legal_entity_id' => $entity->id,
                'salary_structure_id' => $structure->id,
                'pay_frequency_id' => $monthlyFreqId,
                'currency_id' => $entity->base_currency_id,
                'basic_salary_amount' => $validated['basic_salary_amount'],
                'gross_salary_amount' => $validated['gross_salary_amount'],
                'effective_from' => $validated['effective_from'],
                'status' => 'active',
            ]);

            if (\Illuminate\Support\Facades\Schema::hasTable('salary_revision_history')) {
                $prevGross = $previousComp !== null ? (float) $previousComp->gross_salary_amount : null;
                $newGross = (float) $validated['gross_salary_amount'];
                $incPct = null;
                if ($prevGross !== null && $prevGross > 0) {
                    $rawPct = (($newGross - $prevGross) / $prevGross) * 100;
                    $incPct = round(max(-9999.9999, min(9999.9999, $rawPct)), 4);
                }
                $reason = trim((string) ($validated['revision_reason'] ?? ''));
                if ($reason === '') {
                    $reason = $prevGross === null
                        ? 'Initial Salary Package'
                        : ($newGross > $prevGross ? 'Salary Raise / Revision' : ($newGross < $prevGross ? 'Salary Adjustment' : 'Structure Update'));
                }

                DB::table('salary_revision_history')->insert([
                    'employment_id' => $employment->id,
                    'previous_compensation_id' => $previousComp?->id,
                    'new_compensation_id' => $newComp->id,
                    'revision_reason' => substr($reason, 0, 100),
                    'previous_gross_amount' => $prevGross,
                    'new_gross_amount' => $newGross,
                    'increment_percentage' => $incPct,
                    'effective_date' => $validated['effective_from'],
                    'approved_by_user_id' => $user->id,
                    'created_at' => now('UTC'),
                    'updated_at' => now('UTC'),
                ]);
            }
        });

        return redirect()->back()->with('success', 'Employee salary revision saved and previous package archived.');
    }

    public function storeAdjustment(Request $request): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();

        $validated = $request->validate([
            'employment_id' => ['required', 'integer', 'exists:employments,id'],
            'payroll_period_id' => ['required', 'integer', 'exists:payroll_periods,id'],
            'amount' => ['required', 'numeric'],
            'description' => ['required', 'string', 'max:255'],
        ]);

        $employment = Employment::findOrFail((int) $validated['employment_id']);
        $this->scopeService->authorizePermission($user, 'payroll.process', $employment->legal_entity_id);

        /** @var LegalEntity $entity */
        $entity = LegalEntity::findOrFail($employment->legal_entity_id);

        $adjTypeId = (int) (DB::table('payroll_adjustment_types')->value('id') ?? 0);
        if ($adjTypeId === 0) {
            $adjTypeId = DB::table('payroll_adjustment_types')->insertGetId([
                'code' => 'BONUS',
                'name' => 'Ad-hoc Bonus / Allowance',
                'category' => 'earning',
                'is_taxable' => true,
                'created_at' => now('UTC'),
                'updated_at' => now('UTC'),
            ]);
        }

        DB::table('payroll_adjustments')->insert([
            'uuid' => (string) Str::uuid(),
            'employment_id' => $employment->id,
            'payroll_period_id' => (int) $validated['payroll_period_id'],
            'payroll_adjustment_type_id' => $adjTypeId,
            'currency_id' => $entity->base_currency_id,
            'amount' => $validated['amount'],
            'description' => $validated['description'],
            'status' => 'approved',
            'created_by_user_id' => $user->id,
            'approved_by_user_id' => $user->id,
            'created_at' => now('UTC'),
            'updated_at' => now('UTC'),
        ]);

        return redirect()->back()->with('success', 'Payroll adjustment recorded.');
    }

    public function storePeriodAndRun(Request $request): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();

        $validated = $request->validate([
            'legal_entity_id' => ['required', 'integer', 'exists:legal_entities,id'],
            'code' => ['required', 'string', 'max:50'],
            'name' => ['required', 'string', 'max:120'],
            'period_start_date' => ['required', 'date'],
            'period_end_date' => ['required', 'date'],
            'pay_date' => ['required', 'date'],
        ]);

        /** @var LegalEntity $entity */
        $entity = LegalEntity::findOrFail((int) $validated['legal_entity_id']);
        $this->scopeService->authorizePermission($user, 'payroll.process', $entity->id);

        $monthlyFreqId = (int) DB::table('pay_frequencies')->where('code', 'monthly')->value('id');

        $period = PayrollPeriod::firstOrCreate(
            ['legal_entity_id' => $entity->id, 'code' => $validated['code']],
            [
                'pay_frequency_id' => $monthlyFreqId,
                'name' => $validated['name'],
                'period_start_date' => $validated['period_start_date'],
                'period_end_date' => $validated['period_end_date'],
                'pay_date' => $validated['pay_date'],
                'status' => 'open',
            ]
        );

        $run = $this->payrollService->createAndCalculateRun($entity, $period, $user->id);

        return redirect()->back()->with('success', "Payroll run {$run->run_number} calculated.");
    }

    public function approveRun(Request $request, string $uuid): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $run = PayrollRun::where('uuid', $uuid)->firstOrFail();
        $this->scopeService->authorizePermission($user, 'payroll.approve', $run->legal_entity_id);

        $this->payrollService->approveAndFinalizeRun($run, $user->id);

        $methodId = (int) (DB::table('payroll_payment_methods')->value('id') ?? 0);
        if ($methodId === 0) {
            $methodId = DB::table('payroll_payment_methods')->insertGetId([
                'code' => 'BANK_WIRE',
                'name' => 'Corporate Bank Transfer / EFT',
                'created_at' => now('UTC'),
                'updated_at' => now('UTC'),
            ]);
        }

        DB::table('payroll_payment_batches')->updateOrInsert(
            ['payroll_run_id' => $run->id],
            [
                'uuid' => (string) Str::uuid(),
                'payroll_payment_method_id' => $methodId,
                'currency_id' => $run->currency_id,
                'batch_reference' => 'BATCH-' . $run->run_number,
                'total_amount' => $run->total_net_amount,
                'status' => 'initiated',
                'initiated_at' => now('UTC'),
                'created_at' => now('UTC'),
                'updated_at' => now('UTC'),
            ]
        );

        $autoEmail = ($this->settingsService->allSettings()['payslip_auto_email_on_publish'] ?? '0') === '1';
        if ($autoEmail) {
            $runPayslips = DB::table('payslips')
                ->join('payroll_items', 'payroll_items.id', '=', 'payslips.payroll_item_id')
                ->join('payroll_run_employees', 'payroll_run_employees.id', '=', 'payroll_items.payroll_run_employee_id')
                ->where('payroll_run_employees.payroll_run_id', $run->id)
                ->select(['payslips.uuid'])
                ->get();

            foreach ($runPayslips as $ps) {
                try {
                    $this->payslipDocumentService->emailPayslip((string) $ps->uuid);
                } catch (Throwable) {
                    // Continue even if an employee lacks an email
                }
            }
        }

        return redirect()->back()->with('success', "Payroll run {$run->run_number} finalized, payslips published, and payment batch initiated.");
    }

    public function exportRunCsv(Request $request, string $uuid): StreamedResponse
    {
        /** @var User $user */
        $user = $request->user();
        $run = PayrollRun::where('uuid', $uuid)->firstOrFail();
        $this->scopeService->authorizePermission($user, 'compensation.view', $run->legal_entity_id);

        $rows = DB::table('payroll_run_employees')
            ->join('employments', 'employments.id', '=', 'payroll_run_employees.employment_id')
            ->join('persons', 'persons.id', '=', 'employments.person_id')
            ->join('payroll_items', 'payroll_items.payroll_run_employee_id', '=', 'payroll_run_employees.id')
            ->where('payroll_run_employees.payroll_run_id', $run->id)
            ->select([
                'employments.employee_number',
                'persons.first_name',
                'persons.last_name',
                'payroll_items.basic_amount',
                'payroll_items.total_earnings_amount',
                'payroll_items.tax_amount',
                'payroll_items.statutory_employee_amount',
                'payroll_items.net_pay_amount',
            ])
            ->get();

        return response()->streamDownload(function () use ($rows): void {
            $out = fopen('php://output', 'w');
            if ($out === false) {
                return;
            }
            fputcsv($out, ['Employee ID', 'First Name', 'Last Name', 'Basic', 'Gross Earnings', 'Income Tax', 'Statutory Deductions', 'Net Pay']);
            foreach ($rows as $r) {
                fputcsv($out, [
                    $r->employee_number,
                    $r->first_name,
                    $r->last_name,
                    $r->basic_amount,
                    $r->total_earnings_amount,
                    $r->tax_amount,
                    $r->statutory_employee_amount,
                    $r->net_pay_amount,
                ]);
            }
            fclose($out);
        }, "{$run->run_number}_register.csv", ['Content-Type' => 'text/csv']);
    }

    public function showPayslip(Request $request, string $uuid): Response
    {
        /** @var User $user */
        $user = $request->user();
        $bundle = $this->payslipDocumentService->buildPdfBundle($uuid);
        $this->scopeService->authorizeLegalEntity($user, (int) $bundle['payslip']->legal_entity_id, 'view_payslip');

        return Inertia::render('Payroll/PayslipShow', [
            'payslip' => $bundle['payslip'],
            'template' => $bundle['template'],
        ]);
    }

    public function storeSalaryComponent(Request $request): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();

        $validated = $request->validate([
            'employment_id' => ['required', 'integer', 'exists:employments,id'],
            'category' => ['required', 'in:allowance,deduction'],
            'code' => ['required', 'string', 'max:60'],
            'name' => ['required', 'string', 'max:150'],
            'amount' => ['required', 'numeric', 'min:0.01'],
        ]);

        $employment = Employment::findOrFail((int) $validated['employment_id']);
        $this->scopeService->authorizePermission($user, 'compensation.manage', $employment->legal_entity_id);

        /** @var LegalEntity $entity */
        $entity = LegalEntity::findOrFail($employment->legal_entity_id);
        $activeComp = EmployeeCompensation::where('employment_id', $employment->id)
            ->where('status', 'active')
            ->orderByDesc('id')
            ->first();

        if ($activeComp === null) {
            return redirect()->back()->with('error', 'Activate a base salary package first before adding recurring components.');
        }

        $compTypeId = (int) (DB::table('component_types')->where('code', $validated['category'])->value('id')
            ?? DB::table('component_types')->value('id'));
        $calcMethodId = (int) (DB::table('calculation_methods')->where('code', 'fixed')->value('id')
            ?? DB::table('calculation_methods')->value('id'));

        $salCompId = (int) (DB::table('salary_components')
            ->where('legal_entity_id', $entity->id)
            ->where('code', strtoupper($validated['code']))
            ->value('id') ?? 0);

        if ($salCompId === 0) {
            $salCompId = DB::table('salary_components')->insertGetId([
                'legal_entity_id' => $entity->id,
                'country_id' => $entity->country_id,
                'component_type_id' => $compTypeId,
                'calculation_method_id' => $calcMethodId,
                'code' => strtoupper($validated['code']),
                'name' => $validated['name'],
                'is_taxable' => $validated['category'] === 'allowance',
                'is_statutory' => false,
                'is_pro_rated' => true,
                'is_active' => true,
                'created_at' => now('UTC'),
                'updated_at' => now('UTC'),
            ]);
        }

        DB::table('employee_compensation_components')->updateOrInsert(
            [
                'employee_compensation_id' => $activeComp->id,
                'salary_component_id' => $salCompId,
            ],
            [
                'amount' => $validated['amount'],
                'updated_at' => now('UTC'),
                'created_at' => now('UTC'),
            ]
        );

        return redirect()->back()->with('success', 'Recurring salary component attached to active compensation package.');
    }
}
