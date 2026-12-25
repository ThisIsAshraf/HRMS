<?php

declare(strict_types=1);

namespace App\Http\Controllers\TalentExpenses;

use App\Domains\Administration\Services\ScopeAuthorizationService;
use App\Domains\Administration\Services\SystemSettingsService;
use App\Domains\EmployeeCore\Models\Employment;
use App\Domains\Expenses\Models\ExpenseClaim;
use App\Domains\Expenses\Services\ExpenseManagementService;
use App\Domains\Identity\Models\User;
use App\Domains\Organization\Models\LegalEntity;
use App\Domains\Performance\Models\PerformanceReview;
use App\Domains\Performance\Services\PerformanceManagementService;
use App\Domains\Training\Models\TrainingSession;
use App\Domains\Training\Services\TrainingManagementService;
use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use InvalidArgumentException;

class TalentAndExpensesController extends Controller
{
    public function __construct(
        private readonly ScopeAuthorizationService $scopeService,
        private readonly SystemSettingsService $settingsService,
        private readonly PerformanceManagementService $performanceService,
        private readonly TrainingManagementService $trainingService,
        private readonly ExpenseManagementService $expenseService,
    ) {}

    public function index(Request $request): Response|\Illuminate\Http\RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $cfg = $this->settingsService->allSettings();
        if (($cfg['module_talent_expenses'] ?? '1') !== '1' && ! $this->scopeService->hasGlobalScope($user)) {
            return redirect()->route('ess.index')->with('error', 'Performance, Training & Expenses module is currently disabled.');
        }

        $roleCodes = $user->roles()->pluck('code')->all();
        $portalRoles = [
            'global_super_admin',
            'global_hr_admin',
            'regional_hr_manager',
            'country_hr_manager',
            'branch_hr_manager',
            'payroll_admin',
            'finance_officer',
            'it_admin',
            'auditor',
            'department_manager',
            'reporting_manager',
        ];
        if (array_intersect($roleCodes, $portalRoles) === []) {
            return redirect()->route('ess.index');
        }

        $isManagerOnly = $this->scopeService->isManagerOnly($user);
        $managedIds = $isManagerOnly ? $this->scopeService->managedEmploymentIds($user) : [];
        $allowedEntityIds = $isManagerOnly ? null : $this->scopeService->allowedLegalEntityIds($user);

        return Inertia::render('TalentExpenses/Index', [
            'employments' => DB::table('employments')
                ->join('persons', 'persons.id', '=', 'employments.person_id')
                ->join('legal_entities', 'legal_entities.id', '=', 'employments.legal_entity_id')
                ->when($isManagerOnly, fn ($q) => $q->whereIn('employments.id', $managedIds !== [] ? $managedIds : [0]))
                ->when(! $isManagerOnly && $allowedEntityIds !== null, fn ($q) => $q->whereIn('employments.legal_entity_id', $allowedEntityIds))
                ->whereNull('employments.deleted_at')
                ->select(['employments.id', 'employments.employee_number', 'employments.legal_entity_id', 'persons.first_name', 'persons.last_name', 'legal_entities.base_currency_id'])
                ->get(),
            'expenseCategories' => DB::table('expense_categories')->where('is_active', true)->select(['id', 'code', 'name'])->get(),
            'reviewCycles' => DB::table('review_cycles')->orderByDesc('id')->get(),
            'reviews' => DB::table('performance_reviews')
                ->join('review_cycles', 'review_cycles.id', '=', 'performance_reviews.review_cycle_id')
                ->join('employments', 'employments.id', '=', 'performance_reviews.employment_id')
                ->join('persons', 'persons.id', '=', 'employments.person_id')
                ->when($isManagerOnly, fn ($q) => $q->whereIn('employments.id', $managedIds !== [] ? $managedIds : [0]))
                ->when(! $isManagerOnly && $allowedEntityIds !== null, fn ($q) => $q->whereIn('employments.legal_entity_id', $allowedEntityIds))
                ->select([
                    'performance_reviews.*',
                    'review_cycles.name as cycle_name',
                    'employments.employee_number',
                    'persons.first_name',
                    'persons.last_name',
                ])
                ->orderByDesc('performance_reviews.id')
                ->get(),
            'goals' => DB::table('performance_goals')
                ->join('employments', 'employments.id', '=', 'performance_goals.employment_id')
                ->join('persons', 'persons.id', '=', 'employments.person_id')
                ->when($isManagerOnly, fn ($q) => $q->whereIn('employments.id', $managedIds !== [] ? $managedIds : [0]))
                ->when(! $isManagerOnly && $allowedEntityIds !== null, fn ($q) => $q->whereIn('employments.legal_entity_id', $allowedEntityIds))
                ->select(['performance_goals.*', 'employments.employee_number', 'persons.first_name', 'persons.last_name'])
                ->orderByDesc('performance_goals.id')
                ->get(),
            'courses' => DB::table('training_courses')->where('is_active', true)->orderByDesc('id')->paginate($this->settingsService->perPage(), ['*'], 'courses_page')->withQueryString(),
            'sessions' => DB::table('training_sessions')
                ->join('training_courses', 'training_courses.id', '=', 'training_sessions.training_course_id')
                ->select(['training_sessions.*', 'training_courses.title as course_title'])
                ->orderByDesc('training_sessions.id')
                ->get(),
            'certifications' => DB::table('employee_certifications')
                ->join('employments', 'employments.id', '=', 'employee_certifications.employment_id')
                ->join('persons', 'persons.id', '=', 'employments.person_id')
                ->when($isManagerOnly, fn ($q) => $q->whereIn('employments.id', $managedIds !== [] ? $managedIds : [0]))
                ->when(! $isManagerOnly && $allowedEntityIds !== null, fn ($q) => $q->whereIn('employments.legal_entity_id', $allowedEntityIds))
                ->select(['employee_certifications.*', 'employments.employee_number', 'persons.first_name', 'persons.last_name'])
                ->orderByDesc('employee_certifications.id')
                ->get(),
            'pips' => DB::table('performance_improvement_plans')
                ->join('employments', 'employments.id', '=', 'performance_improvement_plans.employment_id')
                ->join('persons', 'persons.id', '=', 'employments.person_id')
                ->when($isManagerOnly, fn ($q) => $q->whereIn('employments.id', $managedIds !== [] ? $managedIds : [0]))
                ->when(! $isManagerOnly && $allowedEntityIds !== null, fn ($q) => $q->whereIn('employments.legal_entity_id', $allowedEntityIds))
                ->select(['performance_improvement_plans.*', 'employments.employee_number', 'persons.first_name'])
                ->orderByDesc('performance_improvement_plans.id')
                ->get(),
            'devPlans' => DB::table('employee_development_plans')
                ->join('employments', 'employments.id', '=', 'employee_development_plans.employment_id')
                ->join('persons', 'persons.id', '=', 'employments.person_id')
                ->when($isManagerOnly, fn ($q) => $q->whereIn('employments.id', $managedIds !== [] ? $managedIds : [0]))
                ->when(! $isManagerOnly && $allowedEntityIds !== null, fn ($q) => $q->whereIn('employments.legal_entity_id', $allowedEntityIds))
                ->select(['employee_development_plans.*', 'employments.employee_number', 'persons.first_name'])
                ->orderByDesc('employee_development_plans.id')
                ->get(),
            'employeeSkills' => DB::table('employee_skills')
                ->join('skills', 'skills.id', '=', 'employee_skills.skill_id')
                ->join('employments', 'employments.id', '=', 'employee_skills.employment_id')
                ->join('persons', 'persons.id', '=', 'employments.person_id')
                ->when($isManagerOnly, fn ($q) => $q->whereIn('employments.id', $managedIds !== [] ? $managedIds : [0]))
                ->when(! $isManagerOnly && $allowedEntityIds !== null, fn ($q) => $q->whereIn('employments.legal_entity_id', $allowedEntityIds))
                ->select(['employee_skills.*', 'skills.code as skill_code', 'skills.name as skill_name', 'skills.category', 'employments.employee_number', 'persons.first_name'])
                ->orderByDesc('employee_skills.id')
                ->get(),
            'claims' => DB::table('expense_claims')
                ->join('employments', 'employments.id', '=', 'expense_claims.employment_id')
                ->join('persons', 'persons.id', '=', 'employments.person_id')
                ->join('currencies', 'currencies.id', '=', 'expense_claims.currency_id')
                ->when($isManagerOnly, fn ($q) => $q->whereIn('employments.id', $managedIds !== [] ? $managedIds : [0]))
                ->when(! $isManagerOnly && $allowedEntityIds !== null, fn ($q) => $q->whereIn('employments.legal_entity_id', $allowedEntityIds))
                ->select(['expense_claims.*', 'employments.employee_number', 'persons.first_name', 'persons.last_name', 'currencies.code as currency_code'])
                ->orderByDesc('expense_claims.id')
                ->paginate($this->settingsService->perPage(), ['*'], 'claims_page')
                ->withQueryString(),
        ]);
    }

    public function storeReviewCycle(Request $request): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $this->scopeService->authorizePermission($user, 'performance.manage');

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:150'],
            'period_start_date' => ['required', 'date'],
            'period_end_date' => ['required', 'date', 'after_or_equal:period_start_date'],
        ]);

        $orgGroupId = (int) DB::table('organization_groups')->value('id');
        $cycle = $this->performanceService->createCycle(
            $orgGroupId,
            $validated['name'],
            $validated['period_start_date'],
            $validated['period_end_date'],
        );

        $templateId = (int) (DB::table('review_templates')->value('id') ?? 0);
        if ($templateId === 0) {
            $templateId = DB::table('review_templates')->insertGetId([
                'name' => 'Standard Annual Review',
                'is_active' => true,
                'created_at' => now('UTC'),
                'updated_at' => now('UTC'),
            ]);
        }

        $employments = Employment::whereNull('deleted_at')->get();
        foreach ($employments as $emp) {
            PerformanceReview::firstOrCreate(
                ['review_cycle_id' => $cycle->id, 'employment_id' => $emp->id],
                ['review_template_id' => $templateId, 'status' => 'not_started']
            );
        }

        return redirect()->back()->with('success', "Appraisal cycle '{$cycle->name}' launched.");
    }

    public function submitReviewRating(Request $request, string $uuid): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $review = PerformanceReview::where('uuid', $uuid)->firstOrFail();
        $employment = Employment::findOrFail($review->employment_id);
        $this->scopeService->authorizePermission($user, 'performance.manage', $employment->legal_entity_id);

        $validated = $request->validate([
            'self_rating' => ['nullable', 'numeric', 'min:1', 'max:5'],
            'manager_rating' => ['required', 'numeric', 'min:1', 'max:5'],
        ]);

        $self = (string) ($validated['self_rating'] ?? $validated['manager_rating']);
        $mgr = (string) $validated['manager_rating'];

        $this->performanceService->submitReviewRatings(
            $review->review_cycle_id,
            $review->employment_id,
            $review->review_template_id,
            $review->reviewer_employment_id,
            $self,
            $mgr,
            $mgr,
        );

        return redirect()->back()->with('success', 'Appraisal review finalized.');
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

    public function storeCourseAndSession(Request $request): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $this->scopeService->authorizePermission($user, 'training.manage');

        $validated = $request->validate([
            'code' => ['required', 'string', 'max:50'],
            'title' => ['required', 'string', 'max:200'],
            'duration_hours' => ['required', 'numeric', 'min:0.5'],
            'is_mandatory' => ['boolean'],
            'start_utc' => ['required', 'date'],
            'end_utc' => ['required', 'date', 'after_or_equal:start_utc'],
        ]);

        $this->trainingService->createCourseAndSession(
            'COMPLIANCE',
            'Compliance & Technical',
            $validated['code'],
            $validated['title'],
            (string) $validated['duration_hours'],
            substr((string) $validated['start_utc'], 0, 10),
            substr((string) $validated['end_utc'], 0, 10),
            (bool) ($validated['is_mandatory'] ?? false),
        );

        return redirect()->back()->with('success', 'Training course and live session published.');
    }

    public function enrollTraining(Request $request): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $this->scopeService->authorizePermission($user, 'training.manage');

        $validated = $request->validate([
            'training_session_id' => ['required', 'integer', 'exists:training_sessions,id'],
            'employment_id' => ['required', 'integer', 'exists:employments,id'],
        ]);

        $session = TrainingSession::findOrFail((int) $validated['training_session_id']);
        $this->trainingService->enrollAndComplete($session, (int) $validated['employment_id']);

        return redirect()->back()->with('success', 'Employee enrolled and assessed in training session.');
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
            'second_description' => ['nullable', 'string'],
            'second_amount' => ['nullable', 'numeric', 'min:0.01'],
            'receipt' => ['nullable', 'file', 'max:10240'],
        ]);

        $employment = Employment::findOrFail((int) $validated['employment_id']);
        $this->scopeService->authorizeLegalEntity($user, $employment->legal_entity_id, 'submit_expense');

        /** @var LegalEntity $entity */
        $entity = LegalEntity::findOrFail($employment->legal_entity_id);

        $items = [[
            'expense_category_id' => $validated['expense_category_id'],
            'expense_date' => $validated['expense_date'],
            'description' => $validated['description'],
            'claimed_amount' => $validated['claimed_amount'],
        ]];

        if (! empty($validated['second_description']) && ! empty($validated['second_amount'])) {
            $items[] = [
                'expense_category_id' => $validated['expense_category_id'],
                'expense_date' => $validated['expense_date'],
                'description' => $validated['second_description'],
                'claimed_amount' => $validated['second_amount'],
            ];
        }

        try {
            $claim = $this->expenseService->submitClaim(
                $employment,
                $entity->base_currency_id,
                $validated['title'],
                $items,
                $user->id
            );

            $file = $request->file('receipt');
            if ($file instanceof UploadedFile) {
                $firstItemId = (int) DB::table('expense_items')->where('expense_claim_id', $claim->id)->value('id');
                if ($firstItemId > 0) {
                    $key = 'expense-receipts/'.Str::uuid().'.'.$file->getClientOriginalExtension();
                    $file->storeAs('expense-receipts', basename($key), 'local');
                    DB::table('expense_receipts')->insert([
                        'expense_item_id' => $firstItemId,
                        'disk' => 'local',
                        'storage_key' => $key,
                        'original_filename' => $file->getClientOriginalName(),
                        'mime_type' => $file->getClientMimeType(),
                        'created_at' => now('UTC'),
                        'updated_at' => now('UTC'),
                    ]);
                }
            }
        } catch (InvalidArgumentException $e) {
            throw ValidationException::withMessages(['claimed_amount' => $e->getMessage()]);
        }

        return redirect()->back()->with('success', 'Expense claim submitted.');
    }

    public function managerApproveClaim(Request $request, string $uuid): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $claim = ExpenseClaim::with('employment')->where('uuid', $uuid)->firstOrFail();

        /** @var Employment $employment */
        $employment = $claim->employment;
        $this->scopeService->authorizeLegalEntity($user, $employment->legal_entity_id, 'manager_approve_expense');

        DB::table('expense_approvals')->insert([
            'expense_claim_id' => $claim->id,
            'step_number' => 1,
            'approver_user_id' => $user->id,
            'decision' => 'approved',
            'comments' => 'Line manager approved',
            'decided_at' => now('UTC'),
        ]);

        $claim->update(['status' => 'manager_approved']);

        return redirect()->back()->with('success', 'Expense claim approved by line manager; routed to finance.');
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

    public function storePip(Request $request): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $validated = $request->validate([
            'employment_id' => ['required', 'integer', 'exists:employments,id'],
            'title' => ['required', 'string', 'max:200'],
            'improvement_areas' => ['required', 'string'],
            'success_criteria' => ['required', 'string'],
            'start_date' => ['required', 'date'],
            'end_date' => ['required', 'date', 'after_or_equal:start_date'],
        ]);

        $employment = Employment::findOrFail((int) $validated['employment_id']);
        $this->scopeService->authorizePermission($user, 'performance.manage', $employment->legal_entity_id);

        DB::table('performance_improvement_plans')->insert([
            'uuid' => (string) Str::uuid(),
            'employment_id' => $employment->id,
            'title' => $validated['title'],
            'improvement_areas' => $validated['improvement_areas'],
            'success_criteria' => $validated['success_criteria'],
            'start_date' => $validated['start_date'],
            'end_date' => $validated['end_date'],
            'status' => 'active',
            'created_by_user_id' => $user->id,
            'created_at' => now('UTC'),
            'updated_at' => now('UTC'),
        ]);

        return redirect()->back()->with('success', 'Performance Improvement Plan (PIP) created.');
    }

    public function storeDevelopmentPlan(Request $request): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $validated = $request->validate([
            'employment_id' => ['required', 'integer', 'exists:employments,id'],
            'target_role_or_skill' => ['required', 'string', 'max:200'],
            'action_plan' => ['required', 'string'],
            'target_date' => ['nullable', 'date'],
        ]);

        $employment = Employment::findOrFail((int) $validated['employment_id']);
        $this->scopeService->authorizePermission($user, 'performance.manage', $employment->legal_entity_id);

        DB::table('employee_development_plans')->insert([
            'uuid' => (string) Str::uuid(),
            'employment_id' => $employment->id,
            'target_role_or_skill' => $validated['target_role_or_skill'],
            'action_plan' => $validated['action_plan'],
            'target_date' => $validated['target_date'] ?? null,
            'status' => 'in_progress',
            'created_at' => now('UTC'),
            'updated_at' => now('UTC'),
        ]);

        return redirect()->back()->with('success', 'Employee Development Plan saved.');
    }

    public function storeSkill(Request $request): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $validated = $request->validate([
            'employment_id' => ['required', 'integer', 'exists:employments,id'],
            'skill_code' => ['required', 'string', 'max:60'],
            'skill_name' => ['required', 'string', 'max:150'],
            'category' => ['nullable', 'string', 'max:100'],
            'proficiency_level' => ['required', 'integer', 'min:1', 'max:5'],
        ]);

        $employment = Employment::findOrFail((int) $validated['employment_id']);
        $this->scopeService->authorizePermission($user, 'training.manage', $employment->legal_entity_id);

        DB::table('skills')->updateOrInsert(
            ['code' => strtoupper($validated['skill_code'])],
            [
                'name' => $validated['skill_name'],
                'category' => $validated['category'] ?? 'Technical',
                'created_at' => now('UTC'),
                'updated_at' => now('UTC'),
            ]
        );
        $skillId = (int) DB::table('skills')->where('code', strtoupper($validated['skill_code']))->value('id');

        DB::table('employee_skills')->updateOrInsert(
            ['employment_id' => $employment->id, 'skill_id' => $skillId],
            [
                'proficiency_level' => (int) $validated['proficiency_level'],
                'is_verified' => true,
                'created_at' => now('UTC'),
                'updated_at' => now('UTC'),
            ]
        );

        return redirect()->back()->with('success', 'Skills matrix updated.');
    }

    public function updateCourse(Request $request, int $id): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $this->scopeService->authorizePermission($user, 'training.manage');
        $validated = $request->validate([
            'code' => ['required', 'string', 'max:50'],
            'title' => ['required', 'string', 'max:200'],
            'duration_hours' => ['required', 'numeric', 'min:0.5'],
        ]);
        DB::table('training_courses')->where('id', $id)->update([
            'code' => $validated['code'],
            'title' => $validated['title'],
            'duration_hours' => $validated['duration_hours'],
            'updated_at' => now('UTC'),
        ]);
        return redirect()->back()->with('success', 'Training course updated.');
    }

    public function destroyCourse(Request $request, int $id): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $this->scopeService->authorizePermission($user, 'training.manage');
        DB::table('training_courses')->where('id', $id)->update(['is_active' => false, 'updated_at' => now('UTC')]);
        return redirect()->back()->with('success', 'Training course archived.');
    }

    public function destroyGoal(Request $request, int $id): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $this->scopeService->authorizePermission($user, 'performance.manage');
        DB::table('performance_goals')->where('id', $id)->delete();
        return redirect()->back()->with('success', 'KPI goal deleted.');
    }

    public function destroyPip(Request $request, string $uuid): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $this->scopeService->authorizePermission($user, 'performance.manage');
        DB::table('performance_improvement_plans')->where('uuid', $uuid)->delete();
        return redirect()->back()->with('success', 'PIP deleted.');
    }

    public function destroyDevelopmentPlan(Request $request, string $uuid): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $this->scopeService->authorizePermission($user, 'performance.manage');
        DB::table('employee_development_plans')->where('uuid', $uuid)->delete();
        return redirect()->back()->with('success', 'Development plan deleted.');
    }

    public function destroySkill(Request $request, int $id): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $this->scopeService->authorizePermission($user, 'training.manage');
        DB::table('employee_skills')->where('id', $id)->delete();
        return redirect()->back()->with('success', 'Skill entry removed.');
    }

    public function destroyCertification(Request $request, int $id): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $this->scopeService->authorizePermission($user, 'training.manage');
        DB::table('employee_certifications')->where('id', $id)->delete();
        return redirect()->back()->with('success', 'Certification deleted.');
    }
}