<?php

declare(strict_types=1);

namespace App\Domains\Leave\Services;

use App\Domains\EmployeeCore\Models\Employment;
use App\Domains\Leave\Models\LeaveEntitlement;
use App\Domains\Leave\Models\LeavePolicyVersion;
use App\Domains\Leave\Models\LeaveRequest;
use App\Domains\Workflow\Services\WorkflowEngineService;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use InvalidArgumentException;

class LeaveManagementService
{
    public function __construct(
        private readonly WorkflowEngineService $workflowEngine,
    ) {}

    public function allocateAnnualEntitlement(
        Employment $employment,
        LeavePolicyVersion $policyVersion,
        int $leaveYear,
        float $carriedForwardDays = 0.0,
        ?int $actorUserId = null,
    ): LeaveEntitlement {
        return DB::transaction(function () use ($employment, $policyVersion, $leaveYear, $carriedForwardDays, $actorUserId): LeaveEntitlement {
            $entitled = (float) $policyVersion->annual_entitlement_days;
            $available = round($entitled + $carriedForwardDays, 2);

            $entitlement = LeaveEntitlement::updateOrCreate(
                [
                    'employment_id' => $employment->id,
                    'leave_type_id' => $policyVersion->policy?->leave_type_id,
                    'leave_year' => $leaveYear,
                ],
                [
                    'leave_policy_version_id' => $policyVersion->id,
                    'entitled_days' => $entitled,
                    'carried_forward_days' => $carriedForwardDays,
                    'accrued_days' => $entitled,
                    'used_days' => 0,
                    'pending_days' => 0,
                    'encashed_days' => 0,
                    'available_balance_days' => $available,
                ]
            );

            DB::table('leave_transactions')->insert([
                'uuid' => (string) Str::uuid(),
                'leave_entitlement_id' => $entitlement->id,
                'leave_request_id' => null,
                'transaction_type' => 'opening',
                'days_delta' => $available,
                'balance_after' => $available,
                'remarks' => "Annual entitlement allocated for {$leaveYear}",
                'created_by_user_id' => $actorUserId,
                'occurred_at' => now('UTC'),
            ]);

            return $entitlement;
        });
    }

    /**
     * Calculate billable leave days between start and end dates, excluding entity weekends and public holidays.
     *
     * @return array<int, string>
     */
    public function calculateWorkingDates(Employment $employment, string $startDate, string $endDate): array
    {
        $start = CarbonImmutable::parse($startDate)->startOfDay();
        $end = CarbonImmutable::parse($endDate)->startOfDay();

        if ($end->lt($start)) {
            throw new InvalidArgumentException('Leave end date cannot precede start date.');
        }

        $calendar = DB::table('holiday_calendars')
            ->where('legal_entity_id', $employment->legal_entity_id)
            ->where('calendar_year', $start->year)
            ->where('is_active', true)
            ->first();

        /** @var array<int, string> $weekendDays */
        $weekendDays = ['saturday', 'sunday'];
        $holidays = [];

        if ($calendar !== null) {
            $decoded = json_decode((string) $calendar->weekend_days, true);
            if (is_array($decoded) && $decoded !== []) {
                $weekendDays = array_map('strtolower', $decoded);
            }

            $holidays = DB::table('public_holidays')
                ->where('holiday_calendar_id', $calendar->id)
                ->whereBetween('holiday_date', [$start->toDateString(), $end->toDateString()])
                ->pluck('holiday_date')
                ->map(static fn ($d): string => substr((string) $d, 0, 10))
                ->all();
        }

        $workingDates = [];
        for ($cursor = $start; $cursor->lte($end); $cursor = $cursor->addDay()) {
            $dayName = strtolower($cursor->format('l'));
            $isoDate = $cursor->toDateString();

            if (in_array($dayName, $weekendDays, true) || in_array($isoDate, $holidays, true)) {
                continue;
            }

            $workingDates[] = $isoDate;
        }

        return $workingDates;
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function submitLeaveRequest(Employment $employment, array $data, int $initiatorUserId): LeaveRequest
    {
        return DB::transaction(function () use ($employment, $data, $initiatorUserId): LeaveRequest {
            $leaveTypeId = (int) $data['leave_type_id'];
            $startDate = (string) $data['start_date'];
            $endDate = (string) $data['end_date'];
            $dayPortion = (string) ($data['day_portion'] ?? 'full_day');

            $workingDates = $this->calculateWorkingDates($employment, $startDate, $endDate);
            if ($workingDates === []) {
                throw new InvalidArgumentException('Selected date range contains zero working days (only weekends or public holidays).');
            }

            $unitPerDay = $dayPortion === 'full_day' ? 1.0 : 0.5;
            if ($unitPerDay === 0.5 && count($workingDates) > 1) {
                throw new InvalidArgumentException('Half-day leave requests must span a single working day.');
            }

            $totalDays = round(count($workingDates) * $unitPerDay, 2);
            $leaveYear = CarbonImmutable::parse($startDate)->year;

            /** @var LeaveEntitlement|null $entitlement */
            $entitlement = LeaveEntitlement::where('employment_id', $employment->id)
                ->where('leave_type_id', $leaveTypeId)
                ->where('leave_year', $leaveYear)
                ->lockForUpdate()
                ->first();

            $isPaid = (bool) DB::table('leave_types')->where('id', $leaveTypeId)->value('is_paid');

            if ($isPaid) {
                if ($entitlement === null) {
                    throw new InvalidArgumentException('No leave entitlement allocated for this leave type and year.');
                }

                $policyVersion = LeavePolicyVersion::find($entitlement->leave_policy_version_id);
                $allowNegative = $policyVersion !== null && $policyVersion->allow_negative_balance;

                if (! $allowNegative && (float) $entitlement->available_balance_days < $totalDays) {
                    throw new InvalidArgumentException("Insufficient leave balance ({$entitlement->available_balance_days} days available, {$totalDays} requested).");
                }

                $entitlement->update([
                    'pending_days' => round((float) $entitlement->pending_days + $totalDays, 2),
                    'available_balance_days' => round((float) $entitlement->available_balance_days - $totalDays, 2),
                ]);
            }

            $request = LeaveRequest::create([
                'employment_id' => $employment->id,
                'leave_type_id' => $leaveTypeId,
                'start_date' => $startDate,
                'end_date' => $endDate,
                'total_days' => $totalDays,
                'reason' => $data['reason'] ?? null,
                'status' => 'pending',
                'submitted_at' => now('UTC'),
            ]);

            foreach ($workingDates as $wd) {
                DB::table('leave_request_days')->insert([
                    'leave_request_id' => $request->id,
                    'leave_date' => $wd,
                    'day_portion' => $dayPortion,
                    'day_value' => $unitPerDay,
                    'created_at' => now('UTC'),
                    'updated_at' => now('UTC'),
                ]);
            }

            $this->workflowEngine->startWorkflow(
                'leave',
                $employment->legal_entity_id,
                'leave_request',
                $request->id,
                $initiatorUserId,
                ['total_days' => $totalDays]
            );

            return $request;
        });
    }

    public function decideLeaveRequest(LeaveRequest $leaveRequest, string $decision, int $approverUserId, ?string $comments = null): LeaveRequest
    {
        if (! in_array($decision, ['approved', 'rejected'], true)) {
            throw new InvalidArgumentException('Decision must be approved or rejected.');
        }

        if ($leaveRequest->status !== 'pending') {
            throw new InvalidArgumentException('Only pending leave requests can be decided.');
        }

        return DB::transaction(function () use ($leaveRequest, $decision, $approverUserId, $comments): LeaveRequest {
            DB::table('leave_request_approvals')->insert([
                'leave_request_id' => $leaveRequest->id,
                'step_number' => 1,
                'approver_user_id' => $approverUserId,
                'decision' => $decision,
                'comments' => $comments,
                'decided_at' => now('UTC'),
            ]);

            $leaveYear = CarbonImmutable::parse((string) $leaveRequest->start_date)->year;
            /** @var LeaveEntitlement|null $entitlement */
            $entitlement = LeaveEntitlement::where('employment_id', $leaveRequest->employment_id)
                ->where('leave_type_id', $leaveRequest->leave_type_id)
                ->where('leave_year', $leaveYear)
                ->lockForUpdate()
                ->first();

            $days = (float) $leaveRequest->total_days;

            if ($entitlement !== null) {
                if ($decision === 'approved') {
                    $newUsed = round((float) $entitlement->used_days + $days, 2);
                    $newPending = max(0.0, round((float) $entitlement->pending_days - $days, 2));

                    $entitlement->update([
                        'used_days' => $newUsed,
                        'pending_days' => $newPending,
                    ]);

                    DB::table('leave_transactions')->insert([
                        'uuid' => (string) Str::uuid(),
                        'leave_entitlement_id' => $entitlement->id,
                        'leave_request_id' => $leaveRequest->id,
                        'transaction_type' => 'debit_leave_taken',
                        'days_delta' => -$days,
                        'balance_after' => (float) $entitlement->available_balance_days,
                        'remarks' => "Approved leave #{$leaveRequest->id}",
                        'created_by_user_id' => $approverUserId,
                        'occurred_at' => now('UTC'),
                    ]);
                } else {
                    $newPending = max(0.0, round((float) $entitlement->pending_days - $days, 2));
                    $newAvailable = round((float) $entitlement->available_balance_days + $days, 2);

                    $entitlement->update([
                        'pending_days' => $newPending,
                        'available_balance_days' => $newAvailable,
                    ]);
                }
            }

            $leaveRequest->update(['status' => $decision]);

            return $leaveRequest->fresh() ?? $leaveRequest;
        });
    }
}
