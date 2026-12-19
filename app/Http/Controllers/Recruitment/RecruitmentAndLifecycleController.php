<?php

declare(strict_types=1);

namespace App\Http\Controllers\Recruitment;

use App\Domains\Administration\Services\ScopeAuthorizationService;
use App\Domains\Administration\Services\SystemSettingsService;
use App\Domains\Identity\Models\User;
use App\Domains\OnboardingOffboarding\Models\EmployeeOffboarding;
use App\Domains\OnboardingOffboarding\Models\ExitClearance;
use App\Domains\OnboardingOffboarding\Models\OnboardingTaskAssignment;
use App\Domains\OnboardingOffboarding\Services\OnboardingOffboardingService;
use App\Domains\Organization\Models\LegalEntity;
use App\Domains\Recruitment\Models\Application;
use App\Domains\Recruitment\Models\JobOffer;
use App\Domains\Recruitment\Models\JobOpening;
use App\Domains\Recruitment\Models\JobRequisition;
use App\Domains\Recruitment\Services\RecruitmentService;
use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;

class RecruitmentAndLifecycleController extends Controller
{
    public function __construct(
        private readonly ScopeAuthorizationService $scopeService,
        private readonly SystemSettingsService $settingsService,
        private readonly RecruitmentService $recruitmentService,
        private readonly OnboardingOffboardingService $lifecycleBoardService,
    ) {}

    public function index(Request $request): Response
    {
        /** @var User $user */
        $user = $request->user();
        $this->scopeService->authorizePermission($user, 'recruitment.manage');

        $allowedEntityIds = $this->scopeService->allowedLegalEntityIds($user);

        return Inertia::render('Recruitment/Index', [
            'legalEntities' => DB::table('legal_entities')
                ->when($allowedEntityIds !== null, fn($q) => $q->whereIn('id', $allowedEntityIds))
                ->select(['id', 'code', 'legal_name', 'base_currency_id'])
                ->get(),
            'branches' => DB::table('branches')
                ->when($allowedEntityIds !== null, fn($q) => $q->whereIn('legal_entity_id', $allowedEntityIds))
                ->select(['id', 'legal_entity_id', 'name'])
                ->get(),
            'departments' => DB::table('departments')
                ->when($allowedEntityIds !== null, fn($q) => $q->whereIn('legal_entity_id', $allowedEntityIds))
                ->select(['id', 'legal_entity_id', 'name'])
                ->get(),
            'jobPositions' => DB::table('job_positions')
                ->when($allowedEntityIds !== null, fn($q) => $q->whereIn('legal_entity_id', $allowedEntityIds))
                ->select(['id', 'legal_entity_id', 'title'])
                ->get(),
            'openings' => DB::table('job_openings')
                ->join('job_requisitions', 'job_requisitions.id', '=', 'job_openings.job_requisition_id')
                ->join('legal_entities', 'legal_entities.id', '=', 'job_requisitions.legal_entity_id')
                ->when($allowedEntityIds !== null, fn($q) => $q->whereIn('job_requisitions.legal_entity_id', $allowedEntityIds))
                ->select(['job_openings.*', 'job_requisitions.requisition_code', 'legal_entities.code as legal_entity_code'])
                ->orderByDesc('job_openings.id')
                ->paginate($this->settingsService->perPage(), ['*'], 'openings_page')
                ->withQueryString(),
            'applications' => DB::table('applications')
                ->join('candidates', 'candidates.id', '=', 'applications.candidate_id')
                ->join('job_openings', 'job_openings.id', '=', 'applications.job_opening_id')
                ->join('job_requisitions', 'job_requisitions.id', '=', 'job_openings.job_requisition_id')
                ->join('application_stages', 'application_stages.id', '=', 'applications.current_stage_id')
                ->when($allowedEntityIds !== null, fn($q) => $q->whereIn('job_requisitions.legal_entity_id', $allowedEntityIds))
                ->select([
                    'applications.*',
                    'candidates.first_name',
                    'candidates.last_name',
                    'candidates.primary_email',
                    'job_openings.title as opening_title',
                    'application_stages.code as stage_code',
                    'application_stages.name as stage_name',
                ])
                ->orderByDesc('applications.id')
                ->paginate($this->settingsService->perPage(), ['*'], 'apps_page')
                ->withQueryString(),
            'interviews' => DB::table('interviews')
                ->join('applications', 'applications.id', '=', 'interviews.application_id')
                ->join('candidates', 'candidates.id', '=', 'applications.candidate_id')
                ->join('job_openings', 'job_openings.id', '=', 'applications.job_opening_id')
                ->join('job_requisitions', 'job_requisitions.id', '=', 'job_openings.job_requisition_id')
                ->when($allowedEntityIds !== null, fn($q) => $q->whereIn('job_requisitions.legal_entity_id', $allowedEntityIds))
                ->select([
                    'interviews.*',
                    'candidates.first_name',
                    'candidates.last_name',
                    'job_openings.title as opening_title',
                ])
                ->orderByDesc('interviews.id')
                ->get(),
            'offers' => DB::table('job_offers')
                ->join('applications', 'applications.id', '=', 'job_offers.application_id')
                ->join('candidates', 'candidates.id', '=', 'applications.candidate_id')
                ->join('job_openings', 'job_openings.id', '=', 'applications.job_opening_id')
                ->join('job_requisitions', 'job_requisitions.id', '=', 'job_openings.job_requisition_id')
                ->join('currencies', 'currencies.id', '=', 'job_offers.currency_id')
                ->when($allowedEntityIds !== null, fn($q) => $q->whereIn('job_requisitions.legal_entity_id', $allowedEntityIds))
                ->select([
                    'job_offers.*',
                    'candidates.first_name',
                    'candidates.last_name',
                    'job_openings.title as opening_title',
                    'currencies.code as currency_code',
                ])
                ->orderByDesc('job_offers.id')
                ->get(),
            'onboardingIntakes' => app(\App\Domains\Recruitment\Services\OfferOnboardingIntakeService::class)->paginateForAdmin(
                trim((string) $request->query('intake_search', '')),
                trim((string) $request->query('intake_status', '')),
                trim((string) $request->query('intake', ''))
            ),
            'offerLetters' => DB::table('audit_logs')
                ->where('action', 'offer_letter.generated')
                ->orderByDesc('id')
                ->paginate($this->settingsService->perPage(), ['*'], 'offers_doc_page')
                ->withQueryString(),
            'onboardingTasks' => DB::table('onboarding_task_assignments')
                ->join('employee_onboarding', 'employee_onboarding.id', '=', 'onboarding_task_assignments.employee_onboarding_id')
                ->join('onboarding_tasks', 'onboarding_tasks.id', '=', 'onboarding_task_assignments.onboarding_task_id')
                ->join('employments', 'employments.id', '=', 'employee_onboarding.employment_id')
                ->join('persons', 'persons.id', '=', 'employments.person_id')
                ->when($allowedEntityIds !== null, fn($q) => $q->whereIn('employments.legal_entity_id', $allowedEntityIds))
                ->select([
                    'onboarding_task_assignments.id',
                    'onboarding_task_assignments.status',
                    'onboarding_task_assignments.due_date',
                    'onboarding_tasks.title as task_title',
                    'employments.employee_number',
                    'persons.first_name',
                    'persons.last_name',
                ])
                ->orderByDesc('onboarding_task_assignments.id')
                ->limit(30)
                ->get(),
            'exitClearances' => DB::table('exit_clearances')
                ->join('employee_offboarding', 'employee_offboarding.id', '=', 'exit_clearances.employee_offboarding_id')
                ->join('employments', 'employments.id', '=', 'employee_offboarding.employment_id')
                ->join('persons', 'persons.id', '=', 'employments.person_id')
                ->when($allowedEntityIds !== null, fn($q) => $q->whereIn('employments.legal_entity_id', $allowedEntityIds))
                ->select([
                    'exit_clearances.*',
                    'employee_offboarding.uuid as offboarding_uuid',
                    'employments.employee_number',
                    'persons.first_name',
                    'persons.last_name',
                ])
                ->orderByDesc('exit_clearances.id')
                ->limit(30)
                ->get(),
            'preselectedEmploymentId' => (int) $request->query('employment_id', 0),
            'employments' => DB::table('employments')
                ->join('persons', 'persons.id', '=', 'employments.person_id')
                ->leftJoin('employee_assignments as ea', static function ($join): void {
                    $join->on('ea.employment_id', '=', 'employments.id')
                        ->where('ea.is_primary', '=', true)
                        ->whereNull('ea.effective_to');
                })
                ->leftJoin('job_positions', 'job_positions.id', '=', 'ea.job_position_id')
                ->leftJoin('employee_compensations as ec', static function ($join): void {
                    $join->on('ec.employment_id', '=', 'employments.id')
                        ->where('ec.status', '=', 'active');
                })
                ->leftJoin('currencies', 'currencies.id', '=', 'ec.currency_id')
                ->when($allowedEntityIds !== null, fn($q) => $q->whereIn('employments.legal_entity_id', $allowedEntityIds))
                ->whereNull('employments.deleted_at')
                ->select([
                    'employments.id',
                    'employments.employee_number',
                    'employments.hire_date',
                    'persons.first_name',
                    'persons.last_name',
                    'job_positions.title as position_title',
                    'ec.gross_salary_amount',
                    'currencies.code as currency_code',
                    DB::raw("(SELECT pcd.value FROM person_contact_details pcd JOIN contact_types ct ON ct.id = pcd.contact_type_id WHERE pcd.person_id = persons.id AND ct.code = 'personal_email' ORDER BY pcd.id DESC LIMIT 1) as personal_email"),
                    DB::raw("(SELECT pcd.value FROM person_contact_details pcd JOIN contact_types ct ON ct.id = pcd.contact_type_id WHERE pcd.person_id = persons.id AND ct.code = 'work_email' ORDER BY pcd.id DESC LIMIT 1) as work_email"),
                    DB::raw("(SELECT pcd.value FROM person_contact_details pcd JOIN contact_types ct ON ct.id = pcd.contact_type_id WHERE pcd.person_id = persons.id AND ct.code IN ('mobile','mobile_phone','personal_mobile','phone') ORDER BY pcd.id DESC LIMIT 1) as mobile_phone"),
                    DB::raw('(SELECT CONCAT_WS(", ", NULLIF(pa.address_line_1, ""), NULLIF(pa.postal_code, "")) FROM person_addresses pa WHERE pa.person_id = persons.id ORDER BY pa.id DESC LIMIT 1) as residential_address'),
                    DB::raw("(SELECT GROUP_CONCAT(DISTINCT TRIM(CONCAT(mp.first_name, ' ', COALESCE(mp.last_name, ''))) SEPARATOR ', ') FROM assignment_managers am JOIN employments me ON me.id = am.manager_employment_id JOIN persons mp ON mp.id = me.person_id WHERE am.employee_assignment_id = ea.id AND am.effective_to IS NULL AND me.deleted_at IS NULL) as reporting_managers"),
                ])
                ->orderByDesc('employments.id')
                ->get(),
            'candidates' => DB::table('candidates')
                ->leftJoin('candidate_documents', 'candidate_documents.candidate_id', '=', 'candidates.id')
                ->select(['candidates.id', 'candidates.first_name', 'candidates.last_name', 'candidates.primary_email', 'candidate_documents.original_filename as cv_filename'])
                ->orderByDesc('candidates.id')
                ->get(),
            'equipmentAssignments' => DB::table('onboarding_equipment_assignments')
                ->join('employments', 'employments.id', '=', 'onboarding_equipment_assignments.employment_id')
                ->join('persons', 'persons.id', '=', 'employments.person_id')
                ->when($allowedEntityIds !== null, fn($q) => $q->whereIn('employments.legal_entity_id', $allowedEntityIds))
                ->select(['onboarding_equipment_assignments.*', 'employments.employee_number', 'persons.first_name'])
                ->orderByDesc('onboarding_equipment_assignments.id')
                ->get(),
            'resignations' => DB::table('resignation_requests')
                ->join('employments', 'employments.id', '=', 'resignation_requests.employment_id')
                ->join('persons', 'persons.id', '=', 'employments.person_id')
                ->when($allowedEntityIds !== null, fn($q) => $q->whereIn('employments.legal_entity_id', $allowedEntityIds))
                ->select(['resignation_requests.*', 'employments.employee_number', 'persons.first_name'])
                ->orderByDesc('resignation_requests.id')
                ->get(),
            'offboardings' => DB::table('employee_offboarding')
                ->join('employments', 'employments.id', '=', 'employee_offboarding.employment_id')
                ->join('persons', 'persons.id', '=', 'employments.person_id')
                ->when($allowedEntityIds !== null, fn($q) => $q->whereIn('employments.legal_entity_id', $allowedEntityIds))
                ->select(['employee_offboarding.id', 'employee_offboarding.uuid', 'employee_offboarding.status', 'employments.employee_number', 'persons.first_name'])
                ->orderByDesc('employee_offboarding.id')
                ->get(),
            'finalSettlements' => DB::table('final_settlements')
                ->join('employee_offboarding', 'employee_offboarding.id', '=', 'final_settlements.employee_offboarding_id')
                ->join('employments', 'employments.id', '=', 'employee_offboarding.employment_id')
                ->join('persons', 'persons.id', '=', 'employments.person_id')
                ->join('currencies', 'currencies.id', '=', 'final_settlements.currency_id')
                ->when($allowedEntityIds !== null, fn($q) => $q->whereIn('employments.legal_entity_id', $allowedEntityIds))
                ->select([
                    'final_settlements.*',
                    'employments.employee_number',
                    'persons.first_name',
                    'persons.last_name',
                    'currencies.code as currency_code',
                ])
                ->orderByDesc('final_settlements.id')
                ->get(),
        ]);
    }

    public function storeOpening(Request $request): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();

        $validated = $request->validate([
            'legal_entity_id' => ['required', 'integer', 'exists:legal_entities,id'],
            'branch_id' => ['nullable', 'integer', 'exists:branches,id'],
            'department_id' => ['required', 'integer', 'exists:departments,id'],
            'job_position_id' => ['required', 'integer', 'exists:job_positions,id'],
            'requisition_code' => ['required', 'string', 'max:50'],
            'title' => ['required', 'string', 'max:200'],
            'headcount_requested' => ['integer', 'min:1'],
            'description' => ['required', 'string'],
        ]);

        $this->scopeService->authorizePermission($user, 'recruitment.manage', (int) $validated['legal_entity_id']);

        $this->recruitmentService->createRequisitionAndOpening($validated, $user->id);

        return redirect()->back()->with('success', 'Job requisition approved and opening published.');
    }

    public function storeApplication(Request $request): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $this->scopeService->authorizePermission($user, 'recruitment.manage');

        $validated = $request->validate([
            'job_opening_id' => ['required', 'integer', 'exists:job_openings,id'],
            'first_name' => ['required', 'string', 'max:100'],
            'last_name' => ['nullable', 'string', 'max:100'],
            'primary_email' => ['required', 'email', 'max:191'],
            'source' => ['nullable', 'string', 'max:80'],
        ]);

        $opening = JobOpening::findOrFail((int) $validated['job_opening_id']);
        $this->recruitmentService->submitApplication($opening, $validated);

        return redirect()->back()->with('success', 'Candidate application added to pipeline.');
    }

    public function advanceStage(Request $request, string $uuid): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $this->scopeService->authorizePermission($user, 'recruitment.manage');

        $validated = $request->validate([
            'stage_code' => ['required', 'string', 'exists:application_stages,code'],
            'notes' => ['nullable', 'string'],
        ]);

        $application = Application::where('uuid', $uuid)->firstOrFail();
        $this->recruitmentService->advanceStage($application, $validated['stage_code'], $user->id, $validated['notes'] ?? null);

        return redirect()->back()->with('success', 'Candidate moved to next pipeline stage.');
    }

    public function scheduleInterview(Request $request): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $this->scopeService->authorizePermission($user, 'recruitment.manage');

        $validated = $request->validate([
            'application_id' => ['required', 'integer', 'exists:applications,id'],
            'round_name' => ['required', 'string', 'max:100'],
            'interview_mode' => ['required', 'in:video,in_person,phone,technical_test'],
            'scheduled_start_utc' => ['required', 'date'],
            'scheduled_end_utc' => ['required', 'date', 'after:scheduled_start_utc'],
            'timezone' => ['required', 'string', 'max:64'],
            'meeting_link_or_location' => ['nullable', 'string', 'max:255'],
        ]);

        DB::table('interviews')->insert([
            'uuid' => (string) Str::uuid(),
            'application_id' => (int) $validated['application_id'],
            'round_name' => $validated['round_name'],
            'interview_mode' => $validated['interview_mode'],
            'scheduled_start_utc' => $validated['scheduled_start_utc'],
            'scheduled_end_utc' => $validated['scheduled_end_utc'],
            'timezone' => $validated['timezone'],
            'meeting_link_or_location' => $validated['meeting_link_or_location'] ?? null,
            'status' => 'scheduled',
            'created_at' => now('UTC'),
            'updated_at' => now('UTC'),
        ]);

        return redirect()->back()->with('success', 'Interview round scheduled.');
    }

    public function extendOffer(Request $request): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $this->scopeService->authorizePermission($user, 'recruitment.manage');

        $validated = $request->validate([
            'application_id' => ['required', 'integer', 'exists:applications,id'],
            'offered_gross_salary' => ['required', 'numeric', 'min:0'],
            'proposed_joining_date' => ['required', 'date'],
            'offer_expiry_date' => ['required', 'date'],
        ]);

        /** @var Application $application */
        $application = Application::with('opening.requisition')->findOrFail((int) $validated['application_id']);
        /** @var JobOpening $opening */
        $opening = $application->opening;
        /** @var JobRequisition $requisition */
        $requisition = $opening->requisition;
        /** @var LegalEntity $entity */
        $entity = LegalEntity::findOrFail($requisition->legal_entity_id);

        $this->recruitmentService->extendOffer(
            $application,
            $entity->base_currency_id,
            (string) $validated['offered_gross_salary'],
            (string) $validated['proposed_joining_date'],
            (string) $validated['offer_expiry_date'],
        );

        return redirect()->back()->with('success', 'Formal job offer extended to candidate.');
    }

    public function hireFromOffer(Request $request, string $offerUuid): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $this->scopeService->authorizePermission($user, 'employee.create');

        $validated = $request->validate([
            'employee_number' => ['required', 'string', 'max:50'],
            'branch_id' => ['required', 'integer', 'exists:branches,id'],
        ]);

        $offer = JobOffer::where('uuid', $offerUuid)->firstOrFail();
        $employment = $this->recruitmentService->acceptOfferAndHire($offer, $validated['employee_number'], (int) $validated['branch_id'], $user->id);

        return redirect()->route('employees.show', $employment->uuid)->with('success', 'Candidate hired and onboarded!');
    }

    public function completeOnboardingTask(Request $request, int $taskAssignmentId): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $this->scopeService->authorizePermission($user, 'employee.update');

        $task = OnboardingTaskAssignment::findOrFail($taskAssignmentId);
        $this->lifecycleBoardService->completeOnboardingTask($task, "Completed by user #{$user->id}");

        return redirect()->back()->with('success', 'Onboarding checklist task completed.');
    }

    public function clearExitItem(Request $request, int $clearanceId): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $this->scopeService->authorizePermission($user, 'employee.terminate');

        $clearance = ExitClearance::findOrFail($clearanceId);
        $this->lifecycleBoardService->clearExitItem($clearance, $user->id);

        return redirect()->back()->with('success', 'Department exit clearance signed off.');
    }

    public function calculateSettlement(Request $request, string $offboardingUuid): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $this->scopeService->authorizePermission($user, 'payroll.process');

        $validated = $request->validate([
            'unpaid_salary_amount' => ['required', 'numeric', 'min:0'],
            'leave_encashment_amount' => ['required', 'numeric', 'min:0'],
            'severance_or_gratuity_amount' => ['required', 'numeric', 'min:0'],
            'deductions_amount' => ['required', 'numeric', 'min:0'],
        ]);

        $offboarding = EmployeeOffboarding::with('employment')->where('uuid', $offboardingUuid)->firstOrFail();
        /** @var LegalEntity $entity */
        $entity = LegalEntity::findOrFail($offboarding->employment->legal_entity_id);

        $this->lifecycleBoardService->computeFinalSettlement(
            $offboarding,
            $entity->base_currency_id,
            (string) $validated['unpaid_salary_amount'],
            (string) $validated['leave_encashment_amount'],
            (string) $validated['severance_or_gratuity_amount'],
            (string) $validated['deductions_amount'],
        );

        return redirect()->back()->with('success', 'Full & final settlement calculated.');
    }

    public function uploadCandidateCv(Request $request, int $candidateId): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $this->scopeService->authorizePermission($user, 'recruitment.manage');

        $request->validate([
            'cv' => ['required', 'file', 'max:10240'],
        ]);

        /** @var \Illuminate\Http\UploadedFile $file */
        $file = $request->file('cv');
        $key = 'candidate-cvs/' . \Illuminate\Support\Str::uuid() . '.' . $file->getClientOriginalExtension();
        $file->storeAs('candidate-cvs', basename($key), 'local');

        DB::table('candidate_documents')->insert([
            'candidate_id' => $candidateId,
            'document_type' => 'cv',
            'disk' => 'local',
            'storage_key' => $key,
            'original_filename' => $file->getClientOriginalName(),
            'created_at' => now('UTC'),
            'updated_at' => now('UTC'),
        ]);

        return redirect()->back()->with('success', 'Candidate CV uploaded.');
    }

    public function assignEquipment(Request $request): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $this->scopeService->authorizePermission($user, 'employee.update');

        $validated = $request->validate([
            'employment_id' => ['required', 'integer', 'exists:employments,id'],
            'item_type' => ['required', 'string', 'max:60'],
            'asset_tag_or_identifier' => ['required', 'string', 'max:120'],
            'assigned_date' => ['required', 'date'],
        ]);

        DB::table('onboarding_equipment_assignments')->insert([
            'uuid' => (string) Str::uuid(),
            'employment_id' => (int) $validated['employment_id'],
            'item_type' => $validated['item_type'],
            'asset_tag_or_identifier' => $validated['asset_tag_or_identifier'],
            'assigned_date' => $validated['assigned_date'],
            'status' => 'assigned',
            'created_at' => now('UTC'),
            'updated_at' => now('UTC'),
        ]);

        return redirect()->back()->with('success', 'IT equipment / account assigned to employee.');
    }

    public function storeResignation(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'employment_id' => ['required', 'integer', 'exists:employments,id'],
            'resignation_date' => ['required', 'date'],
            'proposed_last_working_date' => ['required', 'date', 'after_or_equal:resignation_date'],
            'reason' => ['required', 'string'],
        ]);

        DB::table('resignation_requests')->insert([
            'uuid' => (string) Str::uuid(),
            'employment_id' => (int) $validated['employment_id'],
            'resignation_date' => $validated['resignation_date'],
            'proposed_last_working_date' => $validated['proposed_last_working_date'],
            'reason' => $validated['reason'],
            'status' => 'submitted',
            'created_at' => now('UTC'),
            'updated_at' => now('UTC'),
        ]);

        return redirect()->back()->with('success', 'Resignation request submitted.');
    }

    public function acceptResignation(Request $request, string $uuid): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $this->scopeService->authorizePermission($user, 'employee.terminate');

        DB::table('resignation_requests')->where('uuid', $uuid)->update([
            'status' => 'accepted',
            'decided_by_user_id' => $user->id,
            'updated_at' => now('UTC'),
        ]);

        return redirect()->back()->with('success', 'Resignation accepted and offboarding initiated.');
    }

    public function storeExitInterview(Request $request, string $offboardingUuid): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $this->scopeService->authorizePermission($user, 'employee.terminate');

        $offboarding = EmployeeOffboarding::where('uuid', $offboardingUuid)->firstOrFail();
        $validated = $request->validate([
            'interview_date' => ['required', 'date'],
            'summary_notes' => ['required', 'string'],
        ]);

        DB::table('exit_interviews')->insert([
            'employee_offboarding_id' => $offboarding->id,
            'conducted_by_user_id' => $user->id,
            'interview_date' => $validated['interview_date'],
            'responses' => (string) json_encode(['overall_feedback' => $validated['summary_notes']]),
            'summary_notes' => $validated['summary_notes'],
            'created_at' => now('UTC'),
            'updated_at' => now('UTC'),
        ]);

        return redirect()->back()->with('success', 'Exit interview recorded.');
    }

    public function downloadCandidateCv(Request $request, int $candidateId): \Symfony\Component\HttpFoundation\BinaryFileResponse
    {
        /** @var User $user */
        $user = $request->user();
        $this->scopeService->authorizePermission($user, 'recruitment.manage');

        $doc = DB::table('candidate_documents')
            ->where('candidate_id', $candidateId)
            ->where('document_type', 'cv')
            ->orderByDesc('id')
            ->first();

        abort_if($doc === null, 404);
        $path = \Illuminate\Support\Facades\Storage::disk((string) $doc->disk)->path((string) $doc->storage_key);
        abort_unless(file_exists($path), 404);

        return response()->download($path, (string) $doc->original_filename);
    }

    public function initiateTermination(Request $request): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $validated = $request->validate([
            'employment_id' => ['required', 'integer', 'exists:employments,id'],
            'last_working_date' => ['required', 'date'],
            'remarks' => ['nullable', 'string'],
        ]);

        $employment = \App\Domains\EmployeeCore\Models\Employment::findOrFail((int) $validated['employment_id']);
        $this->scopeService->authorizePermission($user, 'employee.terminate', $employment->legal_entity_id);

        $reasonId = (int) (DB::table('termination_reasons')->value('id') ?? 1);
        /** @var \App\Domains\EmployeeCore\Services\EmployeeLifecycleService $empSvc */
        $empSvc = app(\App\Domains\EmployeeCore\Services\EmployeeLifecycleService::class);
        $term = $empSvc->terminateEmployment($employment, [
            'termination_reason_id' => $reasonId,
            'last_working_date' => $validated['last_working_date'],
            'termination_effective_date' => $validated['last_working_date'],
            'is_eligible_for_rehire' => true,
            'remarks' => $validated['remarks'] ?? null,
        ], $user->id);

        $this->lifecycleBoardService->startOffboardingWithClearances($employment, $term);

        return redirect()->back()->with('success', 'Employee termination processed and offboarding clearance checklist generated.');
    }

    public function destroyOpening(Request $request, int $id): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $this->scopeService->authorizePermission($user, 'recruitment.manage');
        DB::table('job_openings')->where('id', $id)->delete();
        return redirect()->back()->with('success', 'Job opening removed.');
    }
}
