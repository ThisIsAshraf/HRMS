<?php

declare(strict_types=1);

namespace App\Domains\EmployeeCore\Services;

use App\Domains\Compensation\Models\EmployeeCompensation;
use App\Domains\Compensation\Models\SalaryStructure;
use App\Domains\EmployeeCore\Models\AssignmentManager;
use App\Domains\EmployeeCore\Models\EmployeeAssignment;
use App\Domains\EmployeeCore\Models\EmployeeTermination;
use App\Domains\EmployeeCore\Models\Employment;
use App\Domains\EmployeeCore\Models\ProbationPeriod;
use App\Domains\Identity\Models\Person;
use App\Domains\Identity\Models\PersonIdentifier;
use App\Domains\Organization\Models\LegalEntity;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use InvalidArgumentException;

class EmployeeLifecycleService
{
    public function __construct(
        private readonly EmployeeAccountProvisioningService $accountProvisioning,
    ) {}

    /**
     * Hire a new person or create a new employment record for an existing global Person.
     *
     * @param  array<string, mixed>  $payload
     */
    public function hireEmployee(array $payload, ?int $actorUserId = null): Employment
    {
        return DB::transaction(function () use ($payload, $actorUserId): Employment {
            /** @var LegalEntity $legalEntity */
            $legalEntity = LegalEntity::findOrFail((int) $payload['legal_entity_id']);

            // 1. Resolve or create global Person
            if (! empty($payload['person_id'])) {
                /** @var Person $person */
                $person = Person::findOrFail((int) $payload['person_id']);
            } else {
                $person = Person::create([
                    'first_name' => (string) $payload['first_name'],
                    'middle_name' => $payload['middle_name'] ?? null,
                    'last_name' => $payload['last_name'] ?? null,
                    'preferred_name' => $payload['preferred_name'] ?? null,
                    'date_of_birth' => $payload['date_of_birth'] ?? null,
                    'gender_code' => $payload['gender_code'] ?? null,
                    'marital_status' => $payload['marital_status'] ?? null,
                    'nationality_country_id' => $payload['nationality_country_id'] ?? $legalEntity->country_id,
                    'blood_group' => $payload['blood_group'] ?? null,
                ]);
            }

            // Optional primary government identifier (NID / SSN / Passport)
            if (! empty($payload['identifier_type_id']) && ! empty($payload['identifier_value'])) {
                $rawId = (string) $payload['identifier_value'];
                PersonIdentifier::updateOrCreate(
                    [
                        'person_id' => $person->id,
                        'identifier_type_id' => (int) $payload['identifier_type_id'],
                    ],
                    [
                        'country_id' => $legalEntity->country_id,
                        'encrypted_value' => $rawId,
                        'value_hash' => PersonIdentifier::makeBlindIndex($rawId),
                        'masked_value' => PersonIdentifier::makeMaskedValue($rawId),
                    ]
                );
            }

            // Optional work email contact
            if (! empty($payload['work_email'])) {
                $workEmailTypeId = (int) DB::table('contact_types')->where('code', 'work_email')->value('id');
                if ($workEmailTypeId > 0) {
                    if (! DB::table('person_contact_details')->where('person_id', $person->id)->where('contact_type_id', $workEmailTypeId)->whereRaw('LOWER(TRIM(value)) = ?', [strtolower(trim((string) $payload['work_email']))])->exists()) {
                        DB::table('person_contact_details')->insert([
                            'person_id' => $person->id,
                            'contact_type_id' => $workEmailTypeId,
                            'value' => strtolower(trim((string) $payload['work_email'])),
                            'is_primary' => true,
                            'is_verified' => true,
                            'created_at' => now('UTC'),
                            'updated_at' => now('UTC'),
                        ]);
                    }
                }
            }

            // 2. Resolve Employment Status (probation if probation_days > 0, else active)
            $probationDays = (int) ($payload['probation_days'] ?? 0);
            $statusCode = $probationDays > 0 ? 'probation' : 'active';
            $statusId = (int) DB::table('employment_statuses')->where('code', $statusCode)->value('id');

            $hireDate = (string) $payload['hire_date'];
            $startDate = (string) ($payload['employment_start_date'] ?? $hireDate);

            // 3. Create Legal-Entity Scoped Employment
            $employment = Employment::create([
                'person_id' => $person->id,
                'legal_entity_id' => $legalEntity->id,
                'employee_number' => (string) $payload['employee_number'],
                'employment_type_id' => (int) $payload['employment_type_id'],
                'employment_status_id' => $statusId,
                'hire_date' => $hireDate,
                'employment_start_date' => $startDate,
                'work_timezone' => (string) ($payload['work_timezone'] ?? $legalEntity->timezone),
            ]);

            DB::table('employment_numbers')->insert([
                'employment_id' => $employment->id,
                'legal_entity_id' => $legalEntity->id,
                'employee_number' => $employment->employee_number,
                'is_primary' => true,
                'assigned_date' => $startDate,
                'created_at' => now('UTC'),
                'updated_at' => now('UTC'),
            ]);

            DB::table('employee_status_history')->insert([
                'employment_id' => $employment->id,
                'from_status_id' => null,
                'to_status_id' => $statusId,
                'effective_date' => $startDate,
                'reason' => 'Initial hire / appointment',
                'changed_by_user_id' => $actorUserId,
                'created_at' => now('UTC'),
                'updated_at' => now('UTC'),
            ]);

            // 4. Create Initial Effective-Dated Organizational Assignment
            $assignment = EmployeeAssignment::create([
                'employment_id' => $employment->id,
                'legal_entity_id' => $legalEntity->id,
                'branch_id' => (int) $payload['branch_id'],
                'location_id' => $payload['location_id'] ?? null,
                'department_id' => (int) $payload['department_id'],
                'team_id' => $payload['team_id'] ?? null,
                'job_position_id' => (int) $payload['job_position_id'],
                'job_grade_id' => $payload['job_grade_id'] ?? null,
                'cost_centre_id' => $payload['cost_centre_id'] ?? null,
                'is_primary' => true,
                'allocation_percentage' => 100.00,
                'effective_from' => $startDate,
                'change_reason' => 'new_hire',
            ]);

            if (! empty($payload['manager_employment_id'])) {
                AssignmentManager::create([
                    'employee_assignment_id' => $assignment->id,
                    'manager_employment_id' => (int) $payload['manager_employment_id'],
                    'reporting_type' => 'primary',
                    'effective_from' => $startDate,
                ]);
            }

            // 5. Optional Probation Period
            if ($probationDays > 0) {
                $initialEndDate = CarbonImmutable::parse($startDate)->addDays($probationDays)->toDateString();
                ProbationPeriod::create([
                    'employment_id' => $employment->id,
                    'start_date' => $startDate,
                    'initial_end_date' => $initialEndDate,
                    'outcome' => 'pending',
                ]);
            }

            // 6. Optional Dashboard Login Provisioning (enforced by Admin Panel Hire Form Policy)
            $lookupService = app(ExistingPersonLookupService::class);
            $allowAutoLogin = $lookupService->allowAutoCreateLogin();
            $requestedCreateAccount = array_key_exists('create_user_account', $payload)
                ? filter_var($payload['create_user_account'], FILTER_VALIDATE_BOOLEAN)
                : $lookupService->defaultAutoCreateLogin();
            $createAccount = $allowAutoLogin && $requestedCreateAccount;
            $isManager = ! empty($payload['is_manager']);
            $loginEmail = trim((string) ($payload['work_email'] ?? ''));
            if ($loginEmail === '') {
                $loginEmail = trim((string) ($payload['personal_email'] ?? ''));
            }

            if ($createAccount && $loginEmail !== '') {
                $this->accountProvisioning->provisionAccount(
                    person: $person,
                    legalEntity: $legalEntity,
                    loginEmail: $loginEmail,
                    isManager: $isManager,
                    timezone: (string) $employment->work_timezone,
                    customPassword: isset($payload['initial_password']) ? (string) $payload['initial_password'] : null,
                );
            }

            return $employment->fresh(['person', 'legalEntity', 'currentPrimaryAssignment']) ?? $employment;
        });
    }

    /**
     * Effective-dated transfer or promotion within the same legal entity (with optional linked salary raise).
     *
     * @param  array<string, mixed>  $changes
     */
    public function changeAssignment(Employment $employment, array $changes, ?int $actorUserId = null): EmployeeAssignment
    {
        return DB::transaction(function () use ($employment, $changes, $actorUserId): EmployeeAssignment {
            $effectiveFrom = CarbonImmutable::parse((string) $changes['effective_from']);

            /** @var EmployeeAssignment|null $current */
            $current = $employment->currentPrimaryAssignment()->first();

            if ($current !== null) {
                if ($effectiveFrom->lt($current->effective_from)) {
                    throw new InvalidArgumentException('New assignment effective date cannot precede current assignment start date.');
                }

                $current->update([
                    'effective_to' => $effectiveFrom->subDay()->toDateString(),
                ]);

                $current->managers()
                    ->whereNull('effective_to')
                    ->update(['effective_to' => $effectiveFrom->subDay()->toDateString()]);
            }

            $eventType = strtolower(trim((string) ($changes['event_type'] ?? '')));
            $rawReason = trim((string) ($changes['change_reason'] ?? ''));
            $isPromotion = $eventType === 'promotion' || str_contains(strtolower($rawReason), 'promot');

            $newAssignment = EmployeeAssignment::create([
                'employment_id' => $employment->id,
                'legal_entity_id' => $employment->legal_entity_id,
                'branch_id' => (int) ($changes['branch_id'] ?? $current?->branch_id),
                'location_id' => $changes['location_id'] ?? $current?->location_id,
                'department_id' => (int) ($changes['department_id'] ?? $current?->department_id),
                'team_id' => $changes['team_id'] ?? $current?->team_id,
                'job_position_id' => (int) ($changes['job_position_id'] ?? $current?->job_position_id),
                'job_grade_id' => $changes['job_grade_id'] ?? $current?->job_grade_id,
                'cost_centre_id' => $changes['cost_centre_id'] ?? $current?->cost_centre_id,
                'is_primary' => true,
                'allocation_percentage' => 100.00,
                'effective_from' => $effectiveFrom->toDateString(),
                'change_reason' => $rawReason !== '' ? $rawReason : ($isPromotion ? 'promotion' : 'transfer_or_promotion'),
            ]);

            $managerId = $changes['manager_employment_id']
                ?? $current?->managers()->where('reporting_type', 'primary')->value('manager_employment_id');

            if (! empty($managerId)) {
                AssignmentManager::create([
                    'employee_assignment_id' => $newAssignment->id,
                    'manager_employment_id' => (int) $managerId,
                    'reporting_type' => 'primary',
                    'effective_from' => $effectiveFrom->toDateString(),
                ]);
            }

            if ($isPromotion && $current !== null) {
                DB::table('employee_promotions')->insert([
                    'uuid' => (string) Str::uuid(),
                    'employment_id' => $employment->id,
                    'from_job_position_id' => $current->job_position_id,
                    'to_job_position_id' => $newAssignment->job_position_id,
                    'from_job_grade_id' => $current->job_grade_id,
                    'to_job_grade_id' => $newAssignment->job_grade_id,
                    'effective_date' => $effectiveFrom->toDateString(),
                    'status' => 'applied',
                    'justification' => $changes['justification'] ?? ($rawReason !== '' ? $rawReason : 'Promotion'),
                    'created_at' => now('UTC'),
                    'updated_at' => now('UTC'),
                ]);
            }

            // Optional linked salary raise during promotion / assignment update
            $includeRaise = ! empty($changes['include_salary_raise'])
                && isset($changes['new_gross_salary'])
                && is_numeric($changes['new_gross_salary']);

            if ($includeRaise) {
                $newGross = (float) $changes['new_gross_salary'];
                $newBasic = (isset($changes['new_basic_salary']) && is_numeric($changes['new_basic_salary']))
                    ? (float) $changes['new_basic_salary']
                    : $newGross;

                if ($newGross < $newBasic) {
                    $newBasic = $newGross;
                }

                /** @var LegalEntity $entity */
                $entity = LegalEntity::findOrFail($employment->legal_entity_id);
                $monthlyFreqId = (int) (DB::table('pay_frequencies')->where('code', 'monthly')->value('id')
                    ?? DB::table('pay_frequencies')->value('id'));

                $previousComp = EmployeeCompensation::where('employment_id', $employment->id)
                    ->where('status', 'active')
                    ->orderByDesc('id')
                    ->first();

                if ($previousComp !== null) {
                    EmployeeCompensation::where('employment_id', $employment->id)
                        ->where('status', 'active')
                        ->update([
                            'effective_to' => $effectiveFrom->subDay()->toDateString(),
                            'status' => 'superseded',
                        ]);
                }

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
                    'basic_salary_amount' => $newBasic,
                    'gross_salary_amount' => $newGross,
                    'effective_from' => $effectiveFrom->toDateString(),
                    'status' => 'active',
                ]);

                if (Schema::hasTable('salary_revision_history')) {
                    $prevGross = $previousComp !== null ? (float) $previousComp->gross_salary_amount : null;
                    $incPct = null;
                    if ($prevGross !== null && $prevGross > 0) {
                        $rawPct = (($newGross - $prevGross) / $prevGross) * 100;
                        $incPct = round(max(-9999.9999, min(9999.9999, $rawPct)), 4);
                    }

                    $revReason = $isPromotion
                        ? ($rawReason !== '' ? "Promotion: {$rawReason}" : 'Promotion With Raise')
                        : ($rawReason !== '' ? $rawReason : 'Assignment Salary Revision');

                    DB::table('salary_revision_history')->insert([
                        'employment_id' => $employment->id,
                        'previous_compensation_id' => $previousComp?->id,
                        'new_compensation_id' => $newComp->id,
                        'revision_reason' => substr($revReason, 0, 100),
                        'previous_gross_amount' => $prevGross,
                        'new_gross_amount' => $newGross,
                        'increment_percentage' => $incPct,
                        'effective_date' => $effectiveFrom->toDateString(),
                        'approved_by_user_id' => $actorUserId,
                        'created_at' => now('UTC'),
                        'updated_at' => now('UTC'),
                    ]);
                }
            }

            return $newAssignment;
        });
    }

    public function confirmProbation(Employment $employment, string $confirmedDate, ?int $reviewerUserId = null, ?string $notes = null): void
    {
        DB::transaction(function () use ($employment, $confirmedDate, $reviewerUserId, $notes): void {
            /** @var ProbationPeriod|null $probation */
            $probation = $employment->probations()->where('outcome', 'pending')->latest('id')->first();
            if ($probation !== null) {
                $probation->update([
                    'confirmed_date' => $confirmedDate,
                    'outcome' => 'confirmed',
                    'reviewed_by_user_id' => $reviewerUserId,
                    'notes' => $notes,
                ]);
            }

            $activeStatusId = (int) DB::table('employment_statuses')->where('code', 'active')->value('id');
            $oldStatusId = $employment->employment_status_id;

            $employment->update(['employment_status_id' => $activeStatusId]);

            DB::table('employee_status_history')->insert([
                'employment_id' => $employment->id,
                'from_status_id' => $oldStatusId,
                'to_status_id' => $activeStatusId,
                'effective_date' => $confirmedDate,
                'reason' => 'Probation confirmed',
                'changed_by_user_id' => $reviewerUserId,
                'created_at' => now('UTC'),
                'updated_at' => now('UTC'),
            ]);
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function terminateEmployment(Employment $employment, array $data, ?int $actorUserId = null): EmployeeTermination
    {
        return DB::transaction(function () use ($employment, $data, $actorUserId): EmployeeTermination {
            $effectiveDate = (string) $data['termination_effective_date'];
            $lastWorkingDate = (string) ($data['last_working_date'] ?? $effectiveDate);
            $reasonId = (int) $data['termination_reason_id'];

            $reason = DB::table('termination_reasons')->where('id', $reasonId)->first();
            $statusCode = ($reason !== null && $reason->code === 'voluntary_resignation') ? 'resigned' : 'terminated';
            $newStatusId = (int) DB::table('employment_statuses')->where('code', $statusCode)->value('id');
            $oldStatusId = $employment->employment_status_id;

            $termination = EmployeeTermination::create([
                'employment_id' => $employment->id,
                'termination_reason_id' => $reasonId,
                'resignation_submitted_date' => $data['resignation_submitted_date'] ?? null,
                'last_working_date' => $lastWorkingDate,
                'termination_effective_date' => $effectiveDate,
                'is_eligible_for_rehire' => (bool) ($data['is_eligible_for_rehire'] ?? ($reason->is_eligible_for_rehire ?? true)),
                'status' => 'completed',
                'remarks' => $data['remarks'] ?? null,
                'processed_by_user_id' => $actorUserId,
            ]);

            $employment->update([
                'employment_status_id' => $newStatusId,
                'employment_end_date' => $effectiveDate,
            ]);

            $employment->assignments()
                ->whereNull('effective_to')
                ->update(['effective_to' => $effectiveDate]);

            DB::table('employee_status_history')->insert([
                'employment_id' => $employment->id,
                'from_status_id' => $oldStatusId,
                'to_status_id' => $newStatusId,
                'effective_date' => $effectiveDate,
                'reason' => $data['remarks'] ?? 'Employment terminated',
                'changed_by_user_id' => $actorUserId,
                'created_at' => now('UTC'),
                'updated_at' => now('UTC'),
            ]);

            return $termination;
        });
    }
}
