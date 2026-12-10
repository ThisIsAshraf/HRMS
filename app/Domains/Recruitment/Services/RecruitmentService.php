<?php

declare(strict_types=1);

namespace App\Domains\Recruitment\Services;

use App\Domains\EmployeeCore\Models\Employment;
use App\Domains\EmployeeCore\Services\EmployeeLifecycleService;
use App\Domains\Recruitment\Models\Application;
use App\Domains\Recruitment\Models\Candidate;
use App\Domains\Recruitment\Models\JobOffer;
use App\Domains\Recruitment\Models\JobOpening;
use App\Domains\Recruitment\Models\JobRequisition;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class RecruitmentService
{
    public function __construct(
        private readonly EmployeeLifecycleService $lifecycleService,
    ) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public function createRequisitionAndOpening(array $data, int $actorUserId): JobOpening
    {
        return DB::transaction(function () use ($data, $actorUserId): JobOpening {
            $requisition = JobRequisition::create([
                'legal_entity_id' => (int) $data['legal_entity_id'],
                'branch_id' => $data['branch_id'] ?? null,
                'department_id' => (int) $data['department_id'],
                'job_position_id' => (int) $data['job_position_id'],
                'requisition_code' => (string) $data['requisition_code'],
                'headcount_requested' => (int) ($data['headcount_requested'] ?? 1),
                'target_hire_date' => $data['target_hire_date'] ?? null,
                'justification' => $data['justification'] ?? null,
                'status' => 'approved',
                'requested_by_user_id' => $actorUserId,
            ]);

            return JobOpening::create([
                'job_requisition_id' => $requisition->id,
                'title' => (string) $data['title'],
                'slug' => Str::slug((string) $data['title']).'-'.strtolower(Str::random(5)),
                'description' => (string) ($data['description'] ?? 'Open requisition'),
                'visibility' => (string) ($data['visibility'] ?? 'both'),
                'status' => 'published',
                'published_at' => now('UTC')->toDateString(),
            ]);
        });
    }

    /**
     * @param  array<string, mixed>  $candidateData
     */
    public function submitApplication(JobOpening $opening, array $candidateData): Application
    {
        return DB::transaction(function () use ($opening, $candidateData): Application {
            $candidate = Candidate::firstOrCreate(
                ['primary_email' => (string) $candidateData['primary_email']],
                [
                    'first_name' => (string) $candidateData['first_name'],
                    'last_name' => $candidateData['last_name'] ?? null,
                    'primary_phone' => $candidateData['primary_phone'] ?? null,
                    'source' => $candidateData['source'] ?? 'career_portal',
                ]
            );

            $appliedStageId = (int) DB::table('application_stages')->where('code', 'applied')->value('id');

            return Application::create([
                'job_opening_id' => $opening->id,
                'candidate_id' => $candidate->id,
                'current_stage_id' => $appliedStageId,
                'status' => 'active',
                'applied_at' => now('UTC'),
            ]);
        });
    }

    public function advanceStage(Application $application, string $stageCode, int $actorUserId, ?string $notes = null): Application
    {
        return DB::transaction(function () use ($application, $stageCode, $actorUserId, $notes): Application {
            $toStageId = (int) DB::table('application_stages')->where('code', $stageCode)->value('id');
            $fromStageId = $application->current_stage_id;

            DB::table('application_stage_history')->insert([
                'application_id' => $application->id,
                'from_stage_id' => $fromStageId,
                'to_stage_id' => $toStageId,
                'changed_by_user_id' => $actorUserId,
                'notes' => $notes,
                'changed_at' => now('UTC'),
            ]);

            $status = match ($stageCode) {
                'offer' => 'offered',
                'hired' => 'hired',
                'rejected' => 'rejected',
                default => 'active',
            };

            $application->update([
                'current_stage_id' => $toStageId,
                'status' => $status,
            ]);

            return $application->fresh() ?? $application;
        });
    }

    public function extendOffer(Application $application, int $currencyId, string $offeredGross, string $joiningDate, string $expiryDate): JobOffer
    {
        return JobOffer::create([
            'application_id' => $application->id,
            'currency_id' => $currencyId,
            'offered_gross_salary' => $offeredGross,
            'proposed_joining_date' => $joiningDate,
            'offer_expiry_date' => $expiryDate,
            'status' => 'sent',
        ]);
    }

    /**
     * Accept a job offer and automatically onboard the candidate into EmployeeCore.
     */
    public function acceptOfferAndHire(JobOffer $offer, string $employeeNumber, int $branchId, int $actorUserId): Employment
    {
        return DB::transaction(function () use ($offer, $employeeNumber, $branchId, $actorUserId): Employment {
            /** @var Application $application */
            $application = $offer->application()->with(['candidate', 'opening.requisition'])->firstOrFail();
            /** @var Candidate $candidate */
            $candidate = $application->candidate;
            /** @var JobOpening $opening */
            $opening = $application->opening;
            /** @var JobRequisition $requisition */
            $requisition = $opening->requisition;

            $offer->update(['status' => 'accepted']);
            $this->advanceStage($application, 'hired', $actorUserId, 'Offer accepted and converted to employee');

            $fullTimeTypeId = (int) DB::table('employment_types')->where('code', 'full_time')->value('id');
            $joiningDate = $offer->proposed_joining_date instanceof \Carbon\CarbonInterface
                ? $offer->proposed_joining_date->toDateString()
                : (string) $offer->proposed_joining_date;

            $employment = $this->lifecycleService->hireEmployee([
                'person_id' => $candidate->linked_person_id,
                'first_name' => $candidate->first_name,
                'last_name' => $candidate->last_name,
                'work_email' => $candidate->primary_email,
                'legal_entity_id' => $requisition->legal_entity_id,
                'employee_number' => $employeeNumber,
                'employment_type_id' => $fullTimeTypeId,
                'hire_date' => $joiningDate,
                'probation_days' => 90,
                'branch_id' => $branchId,
                'department_id' => $requisition->department_id,
                'job_position_id' => $requisition->job_position_id,
                'create_user_account' => true,
            ], $actorUserId);

            $candidate->update(['linked_person_id' => $employment->person_id]);

            return $employment;
        });
    }
}
