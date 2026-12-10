<?php

declare(strict_types=1);

namespace App\Http\Controllers\TalentExpenses;

use App\Domains\Administration\Services\ScopeAuthorizationService;
use App\Domains\EmployeeCore\Models\Employment;
use App\Domains\Expenses\Models\ExpenseClaim;
use App\Domains\Expenses\Services\ExpenseManagementService;
use App\Domains\Identity\Models\User;
use App\Domains\Performance\Services\PerformanceManagementService;
use App\Domains\Training\Services\TrainingManagementService;
use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use InvalidArgumentException;

class TalentAndExpensesController extends Controller
{
    public function __construct(
        private readonly ScopeAuthorizationService $scopeService,
        private readonly PerformanceManagementService $performanceService,
        private readonly TrainingManagementService $trainingService,
        private readonly ExpenseManagementService $expenseService,
    ) {}

    public function index(Request $request): Response
    {
        /** @var User $user */
        $user = $request->user();
        $allowedEntityIds = $this->scopeService->allowedLegalEntityIds($user);

        return Inertia::render('TalentExpenses/Index', [
            'employments' => DB::table('employments')
                ->join('persons', 'persons.id', '=', 'employments.person_id')
                ->join('legal_entities', 'legal_entities.id', '=', 'employments.legal_entity_id')
                ->when($allowedEntityIds !== null, fn ($q) => $q->whereIn('employments.legal_entity_id', $allowedEntityIds))
                ->whereNull('employments.deleted_at')
                ->select(['employments.id', 'employments.employee_number', 'employments.legal_entity_id', 'persons.first_name', 'persons.last_name', 'legal_entities.base_currency_id'])
                ->get(),
            'expenseCategories' => DB::table('expense_categories')->where('is_active', true)->select(['id', 'code', 'name'])->get(),
            'goals' => DB::table('performance_goals')
                ->join('employments', 'employments.id', '=', 'performance_goals.employment_id')
                ->join('persons', 'persons.id', '=', 'employments.person_id')
                ->when($allowedEntityIds !== null, fn ($q) => $q->whereIn('employments.legal_entity_id', $allowedEntityIds))
                ->select(['performance_goals.*', 'employments.employee_number', 'persons.first_name', 'persons.last_name'])
                ->orderByDesc('performance_goals.id')
                ->get(),
            'certifications' => DB::table('employee_certifications')
                ->join('employments', 'employments.id', '=', 'employee_certifications.employment_id')
                ->join('persons', 'persons.id', '=', 'employments.person_id')
                ->when($allowedEntityIds !== null, fn ($q) => $q->whereIn('employments.legal_entity_id', $allowedEntityIds))
                ->select(['employee_certifications.*', 'employments.employee_number', 'persons.first_name', 'persons.last_name'])
                ->orderByDesc('employee_certifications.id')
                ->get(),
            'claims' => DB::table('expense_claims')
                ->join('employments', 'employments.id', '=', 'expense_claims.employment_id')
                ->join('persons', 'persons.id', '=', 'employments.person_id')
                ->join('currencies', 'currencies.id', '=', 'expense_claims.currency_id')
                ->when($allowedEntityIds !== null, fn ($q) => $q->whereIn('employments.legal_entity_id', $allowedEntityIds))
                ->select(['expense_claims.*', 'employments.employee_number', 'persons.first_name', 'persons.last_name', 'currencies.code as currency_code'])
                ->orderByDesc('expense_claims.id')
                ->get(),
        ]);
    }

    public function storeGoal(Request $request): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $validated = $request->validate([
            'employment_id' => ['required', 'integer', 'exists:employments,id'],
            'title' => ['required', 'string', 'max:200'],
            'weight_percentage' => ['required', 'numeric', 'min:1', 'max:100'],
            'due_date' => ['nullable', 'date'],
        ]);

        $employment = Employment::findOrFail((int) $validated['employment_id']);
        $this->scopeService->authorizePermission($user, 'performance.manage', $employment->legal_entity_id);

        $this->performanceService->assignGoal($employment->id, null, $validated['title'], (string) $validated['weight_percentage'], $validated['due_date'] ?? null);

        return redirect()->back()->with('success', 'KPI / performance goal assigned.');
    }

    public function storeCertification(Request $request): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $validated = $request->validate([
            'employment_id' => ['required', 'integer', 'exists:employments,id'],
            'certification_name' => ['required', 'string', 'max:200'],
            'issuing_authority' => ['required', 'string', 'max:200'],
            'credential_number' => ['nullable', 'string', 'max:100'],
            'issued_date' => ['required', 'date'],
            'expiry_date' => ['nullable', 'date'],
        ]);

        $employment = Employment::findOrFail((int) $validated['employment_id']);
        $this->scopeService->authorizePermission($user, 'training.manage', $employment->legal_entity_id);

        $this->trainingService->recordCertification(
            $employment->id,
            $validated['certification_name'],
            $validated['issuing_authority'],
            $validated['credential_number'] ?? null,
            $validated['issued_date'],
            $validated['expiry_date'] ?? null
        );

        return redirect()->back()->with('success', 'Employee certification recorded.');
    }

    public function storeExpenseClaim(Request $request): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $validated = $request->validate([
            'employment_id' => ['required', 'integer', 'exists:employments,id'],
            'title' => ['required', 'string', 'max:200'],
            'expense_category_id' => ['required', 'integer', 'exists:expense_categories,id'],
            'expense_date' => ['required', 'date'],
            'description' => ['required', 'string'],
            'claimed_amount' => ['required', 'numeric', 'min:0.01'],
        ]);

        $employment = Employment::with('legalEntity')->findOrFail((int) $validated['employment_id']);
        $this->scopeService->authorizeLegalEntity($user, $employment->legal_entity_id, 'submit_expense');

        try {
            $this->expenseService->submitClaim(
                $employment,
                (int) $employment->legalEntity?->base_currency_id,
                $validated['title'],
                [[
                    'expense_category_id' => $validated['expense_category_id'],
                    'expense_date' => $validated['expense_date'],
                    'description' => $validated['description'],
                    'claimed_amount' => $validated['claimed_amount'],
                ]],
                $user->id
            );
        } catch (InvalidArgumentException $e) {
            throw ValidationException::withMessages(['claimed_amount' => $e->getMessage()]);
        }

        return redirect()->back()->with('success', 'Expense claim submitted.');
    }

    public function approveExpenseClaim(Request $request, string $uuid): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $claim = ExpenseClaim::with('employment')->where('uuid', $uuid)->firstOrFail();

        /** @var Employment $employment */
        $employment = $claim->employment;
        $this->scopeService->authorizePermission($user, 'expenses.approve.finance', $employment->legal_entity_id);

        $this->expenseService->approveAndQueueReimbursement($claim, $user->id, 'with_payroll');

        return redirect()->back()->with('success', 'Expense claim approved and queued for payroll reimbursement.');
    }
}
