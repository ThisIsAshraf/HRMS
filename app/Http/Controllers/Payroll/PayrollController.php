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
use App\Http\Controllers\Controller;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class PayrollController extends Controller
{
    public function __construct(
        private readonly ScopeAuthorizationService $scopeService,
        private readonly SystemSettingsService $settingsService,
        private readonly PayrollProcessingService $payrollService,
    ) {}

    public function index(Request $request): Response
    {
        /** @var User $user */
        $user = $request->user();
        $this->scopeService->authorizePermission($user, 'compensation.view');

        $allowedEntityIds = $this->scopeService->allowedLegalEntityIds($user);

        return Inertia::render('Payroll/Index', [
            'compensationComponents' => DB::table('employee_compensation_components')
                ->join('employee_compensations', 'employee_compensations.id', '=', 'employee_compensation_components.employee_compensation_id')
                ->join('employments', 'employments.id', '=', 'employee_compensations.employment_id')
                ->join('persons', 'persons.id', '=', 'employments.person_id')
                ->join('salary_components', 'salary_components.id', '=', 'employee_compensation_components.salary_component_id')
                ->join('component_types', 'component_types.id', '=', 'salary_components.component_type_id')
                ->when($allowedEntityIds !== null, fn ($q) => $q->whereIn('employee_compensations.legal_entity_id', $allowedEntityIds))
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
                ->when($allowedEntityIds !== null, fn ($q) => $q->whereIn('legal_entities.id', $allowedEntityIds))
                ->select(['legal_entities.id', 'legal_entities.code', 'legal_entities.legal_name', 'currencies.code as currency_code', 'currencies.symbol as currency_symbol'])
                ->get(),
            'employments' => DB::table('employments')
                ->join('persons', 'persons.id', '=', 'employments.person_id')
                ->join('legal_entities', 'legal_entities.id', '=', 'employments.legal_entity_id')
                ->when($allowedEntityIds !== null, fn ($q) => $q->whereIn('employments.legal_entity_id', $allowedEntityIds))
                ->whereNull('employments.deleted_at')
                ->select(['employments.id', 'employments.employee_number', 'employments.legal_entity_id', 'persons.first_name', 'persons.last_name', 'legal_entities.code as legal_entity_code'])
                ->get(),
            'compensations' => DB::table('employee_compensations')
                ->join('employments', 'employments.id', '=', 'employee_compensations.employment_id')
                ->join('persons', 'persons.id', '=', 'employments.person_id')
                ->join('currencies', 'currencies.id', '=', 'employee_compensations.currency_id')
                ->when($allowedEntityIds !== null, fn ($q) => $q->whereIn('employee_compensations.legal_entity_id', $allowedEntityIds))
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
                ->when($allowedEntityIds !== null, fn ($q) => $q->whereIn('payroll_periods.legal_entity_id', $allowedEntityIds))
                ->select(['payroll_periods.*', 'legal_entities.code as legal_entity_code'])
                ->orderByDesc('payroll_periods.id')
                ->get(),
            'runs' => DB::table('payroll_runs')
                ->join('legal_entities', 'legal_entities.id', '=', 'payroll_runs.legal_entity_id')
                ->join('payroll_periods', 'payroll_periods.id', '=', 'payroll_runs.payroll_period_id')
                ->join('currencies', 'currencies.id', '=', 'payroll_runs.currency_id')
                ->when($allowedEntityIds !== null, fn ($q) => $q->whereIn('payroll_runs.legal_entity_id', $allowedEntityIds))
                ->select(['payroll_runs.*', 'legal_entities.code as legal_entity_code', 'payroll_periods.name as period_name', 'currencies.code as currency_code'])
                ->orderByDesc('payroll_runs.id')
                ->get(),
            'adjustments' => DB::table('payroll_adjustments')
                ->join('employments', 'employments.id', '=', 'payroll_adjustments.employment_id')
                ->join('persons', 'persons.id', '=', 'employments.person_id')
                ->join('currencies', 'currencies.id', '=', 'payroll_adjustments.currency_id')
                ->when($allowedEntityIds !== null, fn ($q) => $q->whereIn('employments.legal_entity_id', $allowedEntityIds))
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
                ->when($allowedEntityIds !== null, fn ($q) => $q->whereIn('employments.legal_entity_id', $allowedEntityIds))
                ->select([
                    'payslips.uuid',
                    'payslips.payslip_number',
                    'payslips.is_published',
                    'employments.employee_number',
                    'persons.first_name',
                    'persons.last_name',
                    'payroll_items.basic_amount',
                    'payroll_items.total_earnings_amount',
                    'payroll_items.tax_amount',
                    'payroll_items.statutory_employee_amount',
                    'payroll_items.net_pay_amount',
                    'currencies.code as currency_code',
                ])
                ->orderByDesc('payslips.id')
                ->paginate($this->settingsService->perPage(), ['*'], 'payslips_page')
                ->withQueryString(),
            'paymentBatches' => DB::table('payroll_payment_batches')
                ->join('payroll_runs', 'payroll_runs.id', '=', 'payroll_payment_batches.payroll_run_id')
                ->join('currencies', 'currencies.id', '=', 'payroll_payment_batches.currency_id')
                ->when($allowedEntityIds !== null, fn ($q) => $q->whereIn('payroll_runs.legal_entity_id', $allowedEntityIds))
                ->select([
                    'payroll_payment_batches.*',
                    'payroll_runs.run_number',
                    'currencies.code as currency_code',
                ])
                ->orderByDesc('payroll_payment_batches.id')
                ->get(),
        ]);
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
        ]);

        $employment = Employment::findOrFail((int) $validated['employment_id']);
        $this->scopeService->authorizePermission($user, 'compensation.manage', $employment->legal_entity_id);

        /** @var LegalEntity $entity */
        $entity = LegalEntity::findOrFail($employment->legal_entity_id);
        $monthlyFreqId = (int) DB::table('pay_frequencies')->where('code', 'monthly')->value('id');

        DB::transaction(function () use ($employment, $entity, $monthlyFreqId, $validated): void {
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

            EmployeeCompensation::create([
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
                'batch_reference' => 'BATCH-'.$run->run_number,
                'total_amount' => $run->total_net_amount,
                'status' => 'initiated',
                'initiated_at' => now('UTC'),
                'created_at' => now('UTC'),
                'updated_at' => now('UTC'),
            ]
        );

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

        $payslip = DB::table('payslips')
            ->join('employments', 'employments.id', '=', 'payslips.employment_id')
            ->join('persons', 'persons.id', '=', 'employments.person_id')
            ->join('legal_entities', 'legal_entities.id', '=', 'employments.legal_entity_id')
            ->join('payroll_items', 'payroll_items.id', '=', 'payslips.payroll_item_id')
            ->join('currencies', 'currencies.id', '=', 'payroll_items.currency_id')
            ->where('payslips.uuid', $uuid)
            ->select([
                'payslips.uuid',
                'payslips.payslip_number',
                'payslips.published_at',
                'employments.legal_entity_id',
                'employments.employee_number',
                'persons.first_name',
                'persons.last_name',
                'legal_entities.legal_name',
                'legal_entities.code as legal_entity_code',
                'payroll_items.basic_amount',
                'payroll_items.total_earnings_amount',
                'payroll_items.total_deductions_amount',
                'payroll_items.tax_amount',
                'payroll_items.statutory_employee_amount',
                'payroll_items.statutory_employer_amount',
                'payroll_items.net_pay_amount',
                'payroll_items.calculation_trace',
                'currencies.code as currency_code',
                'currencies.symbol as currency_symbol',
            ])
            ->first();

        abort_if($payslip === null, 404);
        $this->scopeService->authorizeLegalEntity($user, (int) $payslip->legal_entity_id, 'view_payslip');

        return Inertia::render('Payroll/PayslipShow', [
            'payslip' => $payslip,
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