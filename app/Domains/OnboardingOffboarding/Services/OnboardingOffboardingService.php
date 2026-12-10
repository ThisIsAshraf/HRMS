<?php

declare(strict_types=1);

namespace App\Domains\OnboardingOffboarding\Services;

use App\Domains\EmployeeCore\Models\EmployeeTermination;
use App\Domains\EmployeeCore\Models\Employment;
use App\Domains\OnboardingOffboarding\Models\EmployeeOffboarding;
use App\Domains\OnboardingOffboarding\Models\EmployeeOnboarding;
use App\Domains\OnboardingOffboarding\Models\ExitClearance;
use App\Domains\OnboardingOffboarding\Models\FinalSettlement;
use App\Domains\OnboardingOffboarding\Models\OnboardingTaskAssignment;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

class OnboardingOffboardingService
{
    public function startOnboarding(Employment $employment, int $templateId): EmployeeOnboarding
    {
        return DB::transaction(function () use ($employment, $templateId): EmployeeOnboarding {
            $onboarding = EmployeeOnboarding::create([
                'employment_id' => $employment->id,
                'onboarding_template_id' => $templateId,
                'status' => 'in_progress',
                'started_at' => now('UTC'),
            ]);

            $hireDate = CarbonImmutable::parse((string) $employment->hire_date);
            $tasks = DB::table('onboarding_tasks')
                ->where('onboarding_template_id', $templateId)
                ->orderBy('sort_order')
                ->get();

            foreach ($tasks as $task) {
                OnboardingTaskAssignment::create([
                    'employee_onboarding_id' => $onboarding->id,
                    'onboarding_task_id' => $task->id,
                    'due_date' => $hireDate->addDays((int) $task->due_days_offset)->toDateString(),
                    'status' => 'pending',
                ]);
            }

            return $onboarding->fresh(['tasks']) ?? $onboarding;
        });
    }

    public function completeOnboardingTask(OnboardingTaskAssignment $assignment, ?string $notes = null): void
    {
        $assignment->update([
            'status' => 'completed',
            'completed_at' => now('UTC'),
            'notes' => $notes,
        ]);

        $remaining = OnboardingTaskAssignment::where('employee_onboarding_id', $assignment->employee_onboarding_id)
            ->whereIn('status', ['pending', 'in_progress'])
            ->count();

        if ($remaining === 0) {
            EmployeeOnboarding::where('id', $assignment->employee_onboarding_id)->update([
                'status' => 'completed',
                'completed_at' => now('UTC'),
            ]);
        }
    }

    public function startOffboardingWithClearances(Employment $employment, EmployeeTermination $termination): EmployeeOffboarding
    {
        return DB::transaction(function () use ($employment, $termination): EmployeeOffboarding {
            $offboarding = EmployeeOffboarding::create([
                'employment_id' => $employment->id,
                'employee_termination_id' => $termination->id,
                'status' => 'in_progress',
            ]);

            $defaultClearances = [
                ['area' => 'IT Assets', 'item' => 'Return company laptop, badge, and revoke SSO/VPN access'],
                ['area' => 'Finance', 'item' => 'Settle corporate card balances and travel advances'],
                ['area' => 'Line Manager', 'item' => 'Complete knowledge transfer and project handover'],
            ];

            foreach ($defaultClearances as $c) {
                ExitClearance::create([
                    'employee_offboarding_id' => $offboarding->id,
                    'department_or_area' => $c['area'],
                    'clearance_item' => $c['item'],
                    'status' => 'pending',
                ]);
            }

            return $offboarding->fresh(['clearances']) ?? $offboarding;
        });
    }

    public function clearExitItem(ExitClearance $clearance, int $actorUserId, ?string $remarks = null): void
    {
        $clearance->update([
            'status' => 'cleared',
            'cleared_by_user_id' => $actorUserId,
            'cleared_at' => now('UTC'),
            'remarks' => $remarks,
        ]);

        $pending = ExitClearance::where('employee_offboarding_id', $clearance->employee_offboarding_id)
            ->where('status', '!=', 'cleared')
            ->count();

        if ($pending === 0) {
            EmployeeOffboarding::where('id', $clearance->employee_offboarding_id)->update([
                'status' => 'cleared',
            ]);
        }
    }

    public function computeFinalSettlement(
        EmployeeOffboarding $offboarding,
        int $currencyId,
        string $unpaidSalary,
        string $leaveEncashment,
        string $severanceGratuity,
        string $deductions,
    ): FinalSettlement {
        $gross = bcadd(bcadd($unpaidSalary, $leaveEncashment, 4), $severanceGratuity, 4);
        $net = bcsub($gross, $deductions, 4);

        return FinalSettlement::create([
            'employee_offboarding_id' => $offboarding->id,
            'currency_id' => $currencyId,
            'unpaid_salary_amount' => $unpaidSalary,
            'leave_encashment_amount' => $leaveEncashment,
            'severance_or_gratuity_amount' => $severanceGratuity,
            'deductions_amount' => $deductions,
            'net_settlement_amount' => $net,
            'status' => 'approved',
        ]);
    }
}
