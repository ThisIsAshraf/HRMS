<?php

declare(strict_types=1);

namespace App\Http\Controllers\Payroll;

use App\Domains\Administration\Services\ScopeAuthorizationService;
use App\Domains\Compensation\Models\EmployeeCompensation;
use App\Domains\Compensation\Models\SalaryStructure;
use App\Domains\EmployeeCore\Models\Employment;
use App\Domains\Identity\Models\User;
use App\Domains\Organization\Models\LegalEntity;
use App\Domains\Payroll\Models\PayrollPeriod;
use App\Domains\Payroll\Models\PayrollRun;
use App\Domains\Payroll\Services\PayrollProcessingService;
use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

class PayrollController extends Controller
{
    public function __construct(
        private readonly ScopeAuthorizationService $scopeService,
        private readonly PayrollProcessingService $payrollService,
    ) {}

    public function index(Request $request): Response
    {
        /** @var User $user */
        $user = $request->user();
        $this->scopeService->authorizePermission($user, 'compensation.view');

        $allowedEntityIds = $this->scopeService->allowedLegalEntityIds($user);

        return Inertia::render('Payroll/Index', [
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

        return redirect()->back()->with('success', 'Employee compensation package activated.');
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

        return redirect()->back()->with('success', "Payroll run {$run->run_number} finalized and payslips published.");
    }
}
