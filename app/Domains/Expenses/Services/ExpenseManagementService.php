<?php

declare(strict_types=1);

namespace App\Domains\Expenses\Services;

use App\Domains\EmployeeCore\Models\Employment;
use App\Domains\Expenses\Models\ExpenseClaim;
use App\Domains\Expenses\Models\ExpenseItem;
use App\Domains\Expenses\Models\Reimbursement;
use App\Domains\Workflow\Services\WorkflowEngineService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use InvalidArgumentException;

class ExpenseManagementService
{
    public function __construct(
        private readonly WorkflowEngineService $workflowEngine,
    ) {}

    /**
     * @param  array<int, array<string, mixed>>  $items
     */
    public function submitClaim(Employment $employment, int $currencyId, string $title, array $items, int $initiatorUserId): ExpenseClaim
    {
        if ($items === []) {
            throw new InvalidArgumentException('Expense claim must include at least one item.');
        }

        return DB::transaction(function () use ($employment, $currencyId, $title, $items, $initiatorUserId): ExpenseClaim {
            $totalClaimed = '0.0000';
            foreach ($items as $item) {
                $amt = number_format((float) $item['claimed_amount'], 4, '.', '');
                $catId = (int) $item['expense_category_id'];

                $policy = DB::table('expense_policies')
                    ->where('legal_entity_id', $employment->legal_entity_id)
                    ->where('expense_category_id', $catId)
                    ->where('is_active', true)
                    ->first();

                if ($policy !== null && $policy->max_claim_amount !== null && bccomp($amt, (string) $policy->max_claim_amount, 4) > 0) {
                    throw new InvalidArgumentException("Expense item exceeds policy limit of {$policy->max_claim_amount}.");
                }

                $totalClaimed = bcadd($totalClaimed, $amt, 4);
            }

            $claim = ExpenseClaim::create([
                'employment_id' => $employment->id,
                'currency_id' => $currencyId,
                'claim_number' => 'EXP-'.date('Y').'-'.strtoupper(Str::random(6)),
                'title' => $title,
                'total_claimed_amount' => $totalClaimed,
                'total_approved_amount' => '0.0000',
                'status' => 'submitted',
                'submitted_at' => now('UTC'),
            ]);

            foreach ($items as $item) {
                ExpenseItem::create([
                    'expense_claim_id' => $claim->id,
                    'expense_category_id' => (int) $item['expense_category_id'],
                    'expense_date' => (string) $item['expense_date'],
                    'merchant_name' => $item['merchant_name'] ?? null,
                    'description' => (string) $item['description'],
                    'claimed_amount' => number_format((float) $item['claimed_amount'], 4, '.', ''),
                ]);
            }

            $this->workflowEngine->startWorkflow(
                'expense',
                $employment->legal_entity_id,
                'expense_claim',
                $claim->id,
                $initiatorUserId,
                ['total_claimed_amount' => (float) $totalClaimed]
            );

            return $claim->fresh(['items']) ?? $claim;
        });
    }

    public function approveAndQueueReimbursement(ExpenseClaim $claim, int $approverUserId, string $payoutChannel = 'with_payroll'): Reimbursement
    {
        return DB::transaction(function () use ($claim, $approverUserId, $payoutChannel): Reimbursement {
            DB::table('expense_approvals')->insert([
                'expense_claim_id' => $claim->id,
                'step_number' => 1,
                'approver_user_id' => $approverUserId,
                'decision' => 'approved',
                'comments' => 'Approved for reimbursement',
                'decided_at' => now('UTC'),
            ]);

            $claim->items()->each(static function (ExpenseItem $item): void {
                $item->update(['approved_amount' => $item->claimed_amount]);
            });

            $claim->update([
                'total_approved_amount' => $claim->total_claimed_amount,
                'status' => 'finance_approved',
            ]);

            return Reimbursement::create([
                'expense_claim_id' => $claim->id,
                'currency_id' => $claim->currency_id,
                'amount' => $claim->total_claimed_amount,
                'payout_channel' => $payoutChannel,
                'status' => 'pending',
            ]);
        });
    }
}
