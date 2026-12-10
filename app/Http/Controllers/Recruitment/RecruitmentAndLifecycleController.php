<?php

declare(strict_types=1);

namespace App\Http\Controllers\Recruitment;

use App\Domains\Administration\Services\ScopeAuthorizationService;
use App\Domains\Identity\Models\User;
use App\Domains\Recruitment\Models\Application;
use App\Domains\Recruitment\Models\JobOffer;
use App\Domains\Recruitment\Models\JobOpening;
use App\Domains\Recruitment\Services\RecruitmentService;
use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

class RecruitmentAndLifecycleController extends Controller
{
    public function __construct(
        private readonly ScopeAuthorizationService $scopeService,
        private readonly RecruitmentService $recruitmentService,
    ) {}

    public function index(Request $request): Response
    {
        /** @var User $user */
        $user = $request->user();
        $this->scopeService->authorizePermission($user, 'recruitment.manage');

        $allowedEntityIds = $this->scopeService->allowedLegalEntityIds($user);

        return Inertia::render('Recruitment/Index', [
            'legalEntities' => DB::table('legal_entities')
                ->when($allowedEntityIds !== null, fn ($q) => $q->whereIn('id', $allowedEntityIds))
                ->select(['id', 'code', 'legal_name', 'base_currency_id'])
                ->get(),
            'branches' => DB::table('branches')
                ->when($allowedEntityIds !== null, fn ($q) => $q->whereIn('legal_entity_id', $allowedEntityIds))
                ->select(['id', 'legal_entity_id', 'name'])
                ->get(),
            'departments' => DB::table('departments')
                ->when($allowedEntityIds !== null, fn ($q) => $q->whereIn('legal_entity_id', $allowedEntityIds))
                ->select(['id', 'legal_entity_id', 'name'])
                ->get(),
            'jobPositions' => DB::table('job_positions')
                ->when($allowedEntityIds !== null, fn ($q) => $q->whereIn('legal_entity_id', $allowedEntityIds))
                ->select(['id', 'legal_entity_id', 'title'])
                ->get(),
            'openings' => DB::table('job_openings')
                ->join('job_requisitions', 'job_requisitions.id', '=', 'job_openings.job_requisition_id')
                ->join('legal_entities', 'legal_entities.id', '=', 'job_requisitions.legal_entity_id')
                ->when($allowedEntityIds !== null, fn ($q) => $q->whereIn('job_requisitions.legal_entity_id', $allowedEntityIds))
                ->select(['job_openings.*', 'job_requisitions.requisition_code', 'legal_entities.code as legal_entity_code'])
                ->orderByDesc('job_openings.id')
                ->get(),
            'applications' => DB::table('applications')
                ->join('candidates', 'candidates.id', '=', 'applications.candidate_id')
                ->join('job_openings', 'job_openings.id', '=', 'applications.job_opening_id')
                ->join('job_requisitions', 'job_requisitions.id', '=', 'job_openings.job_requisition_id')
                ->join('application_stages', 'application_stages.id', '=', 'applications.current_stage_id')
                ->when($allowedEntityIds !== null, fn ($q) => $q->whereIn('job_requisitions.legal_entity_id', $allowedEntityIds))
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
}
