<?php

declare(strict_types=1);

namespace App\Domains\Workflow\Services;

use App\Domains\Workflow\Models\Workflow;
use App\Domains\Workflow\Models\WorkflowCondition;
use App\Domains\Workflow\Models\WorkflowInstance;
use App\Domains\Workflow\Models\WorkflowInstanceStep;
use App\Domains\Workflow\Models\WorkflowStep;
use App\Domains\Workflow\Models\WorkflowVersion;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

class WorkflowEngineService
{
    /**
     * Start a published workflow instance for a module subject (leave, expense, bank_change, etc.).
     *
     * @param  array<string, mixed>  $contextPayload
     */
    public function startWorkflow(
        string $module,
        ?int $legalEntityId,
        string $subjectType,
        int $subjectId,
        int $initiatorUserId,
        array $contextPayload = [],
    ): ?WorkflowInstance {
        return DB::transaction(function () use ($module, $legalEntityId, $subjectType, $subjectId, $initiatorUserId, $contextPayload): ?WorkflowInstance {
            $workflow = Workflow::where('module', $module)
                ->where('is_active', true)
                ->where(function ($q) use ($legalEntityId): void {
                    $q->whereNull('legal_entity_id');
                    if ($legalEntityId !== null) {
                        $q->orWhere('legal_entity_id', $legalEntityId);
                    }
                })
                ->orderByRaw('CASE WHEN legal_entity_id IS NOT NULL THEN 0 ELSE 1 END')
                ->first();

            if ($workflow === null) {
                return null;
            }

            /** @var WorkflowVersion|null $version */
            $version = $workflow->versions()
                ->with('steps.conditions')
                ->where('is_published', true)
                ->orderByDesc('version_number')
                ->first();

            if ($version === null || $version->steps->isEmpty()) {
                return null;
            }

            $applicableSteps = [];
            /** @var WorkflowStep $step */
            foreach ($version->steps as $step) {
                if ($this->stepMatchesConditions($step, $contextPayload)) {
                    $applicableSteps[] = $step;
                }
            }

            if ($applicableSteps === []) {
                return null;
            }

            $instance = WorkflowInstance::create([
                'workflow_version_id' => $version->id,
                'subject_type' => $subjectType,
                'subject_id' => $subjectId,
                'current_step_order' => $applicableSteps[0]->step_order,
                'status' => 'in_progress',
                'initiated_by_user_id' => $initiatorUserId,
            ]);

            foreach ($applicableSteps as $idx => $step) {
                WorkflowInstanceStep::create([
                    'workflow_instance_id' => $instance->id,
                    'workflow_step_id' => $step->id,
                    'step_order' => $step->step_order,
                    'status' => $idx === 0 ? 'active' : 'pending',
                    'activated_at' => $idx === 0 ? now('UTC') : null,
                ]);
            }

            return $instance->fresh(['steps']) ?? $instance;
        });
    }

    /**
     * Record an approval or rejection action, supporting active approval delegations.
     */
    public function actOnStep(
        WorkflowInstance $instance,
        int $actorUserId,
        string $decision,
        ?string $comments = null,
        ?int $delegatedFromUserId = null,
    ): WorkflowInstance {
        if (! in_array($decision, ['approved', 'rejected'], true)) {
            throw new InvalidArgumentException('Decision must be approved or rejected.');
        }

        if ($instance->status !== 'in_progress') {
            throw new InvalidArgumentException('Workflow instance is already finalized.');
        }

        return DB::transaction(function () use ($instance, $actorUserId, $decision, $comments, $delegatedFromUserId): WorkflowInstance {
            /** @var WorkflowInstanceStep|null $activeStep */
            $activeStep = $instance->steps()->where('status', 'active')->orderBy('step_order')->first();
            if ($activeStep === null) {
                throw new InvalidArgumentException('No active step found on workflow instance.');
            }

            // Auto-detect active delegation if not explicitly supplied
            if ($delegatedFromUserId === null) {
                $module = (string) DB::table('workflows')
                    ->join('workflow_versions', 'workflow_versions.workflow_id', '=', 'workflows.id')
                    ->where('workflow_versions.id', $instance->workflow_version_id)
                    ->value('workflows.module');

                $today = now('UTC')->toDateString();
                $delegator = DB::table('approval_delegations')
                    ->where('delegatee_user_id', $actorUserId)
                    ->where('is_active', true)
                    ->whereDate('start_date', '<=', $today)
                    ->whereDate('end_date', '>=', $today)
                    ->where(function ($q) use ($module): void {
                        $q->whereNull('module')->orWhere('module', $module);
                    })
                    ->value('delegator_user_id');

                if ($delegator !== null) {
                    $delegatedFromUserId = (int) $delegator;
                }
            }

            DB::table('workflow_actions')->insert([
                'workflow_instance_step_id' => $activeStep->id,
                'actor_user_id' => $actorUserId,
                'delegated_from_user_id' => $delegatedFromUserId,
                'action' => $decision,
                'comments' => $comments,
                'acted_at' => now('UTC'),
            ]);

            if ($decision === 'rejected') {
                $activeStep->update([
                    'status' => 'rejected',
                    'completed_at' => now('UTC'),
                ]);

                $instance->update([
                    'status' => 'rejected',
                    'completed_at' => now('UTC'),
                ]);

                return $instance->fresh(['steps']) ?? $instance;
            }

            $activeStep->update([
                'status' => 'approved',
                'completed_at' => now('UTC'),
            ]);

            /** @var WorkflowInstanceStep|null $nextStep */
            $nextStep = $instance->steps()
                ->where('status', 'pending')
                ->where('step_order', '>', $activeStep->step_order)
                ->orderBy('step_order')
                ->first();

            if ($nextStep !== null) {
                $nextStep->update([
                    'status' => 'active',
                    'activated_at' => now('UTC'),
                ]);
                $instance->update([
                    'current_step_order' => $nextStep->step_order,
                ]);
            } else {
                $instance->update([
                    'status' => 'approved',
                    'completed_at' => now('UTC'),
                ]);
            }

            return $instance->fresh(['steps']) ?? $instance;
        });
    }

    /**
     * @param  array<string, mixed>  $context
     */
    private function stepMatchesConditions(WorkflowStep $step, array $context): bool
    {
        if ($step->conditions->isEmpty()) {
            return true;
        }

        /** @var WorkflowCondition $cond */
        foreach ($step->conditions as $cond) {
            $actual = data_get($context, $cond->field_path);
            $expected = $cond->comparison_value;

            $matched = match ($cond->operator) {
                '>' => is_numeric($actual) && is_numeric($expected) && (float) $actual > (float) $expected,
                '>=' => is_numeric($actual) && is_numeric($expected) && (float) $actual >= (float) $expected,
                '<' => is_numeric($actual) && is_numeric($expected) && (float) $actual < (float) $expected,
                '<=' => is_numeric($actual) && is_numeric($expected) && (float) $actual <= (float) $expected,
                '==' => (string) $actual === $expected,
                '!=' => (string) $actual !== $expected,
                default => false,
            };

            if (! $matched) {
                return false;
            }
        }

        return true;
    }
}
