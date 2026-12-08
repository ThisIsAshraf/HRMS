<?php

declare(strict_types=1);

namespace App\Domains\Payroll\Services;

use App\Domains\Compensation\Models\EmployeeCompensation;
use App\Domains\Organization\Models\LegalEntity;
use App\Domains\Payroll\Calculators\MultiCountryStatutoryEngine;
use App\Domains\Payroll\Models\PayrollItem;
use App\Domains\Payroll\Models\PayrollPeriod;
use App\Domains\Payroll\Models\PayrollRun;
use App\Domains\Payroll\Models\PayrollRunEmployee;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use InvalidArgumentException;

class PayrollProcessingService
{
    public function __construct(
        private readonly MultiCountryStatutoryEngine $statutoryEngine,
    ) {}

    /**
     * Execute a full payroll calculation run for a legal entity and payroll period.
     */
    public function createAndCalculateRun(
        LegalEntity $legalEntity,
        PayrollPeriod $period,
        int $actorUserId,
        string $runType = 'regular',
    ): PayrollRun {
        if ($period->legal_entity_id !== $legalEntity->id) {
            throw new InvalidArgumentException('Payroll period does not belong to the specified legal entity.');
        }

        return DB::transaction(function () use ($legalEntity, $period, $actorUserId, $runType): PayrollRun {
            $countryIso2 = (string) DB::table('countries')->where('id', $legalEntity->country_id)->value('iso2');
            $periodsPerYear = (int) (DB::table('pay_frequencies')->where('id', $period->pay_frequency_id)->value('periods_per_year') ?? 12);

            $runNumber = sprintf('PR-%s-%s-%s', $legalEntity->code, $period->code, strtoupper(Str::random(4)));

            $run = PayrollRun::create([
                'legal_entity_id' => $legalEntity->id,
                'payroll_period_id' => $period->id,
                'currency_id' => $legalEntity->base_currency_id,
                'run_number' => $runNumber,
                'run_type' => $runType,
                'status' => 'calculated',
                'calculated_by_user_id' => $actorUserId,
                'calculated_at' => now('UTC'),
            ]);

            $activeCompensations = EmployeeCompensation::where('legal_entity_id', $legalEntity->id)
                ->where('status', 'active')
                ->whereDate('effective_from', '<=', $period->period_end_date)
                ->where(function ($q) use ($period): void {
                    $q->whereNull('effective_to')->orWhereDate('effective_to', '>=', $period->period_start_date);
                })
                ->get();

            $runGross = '0.0000';
            $runDeductions = '0.0000';
            $runNet = '0.0000';
            $runEmployerCost = '0.0000';
            $ruleVersionUsed = '';

            foreach ($activeCompensations as $comp) {
                $basic = number_format((float) $comp->basic_salary_amount, 4, '.', '');
                $gross = number_format((float) $comp->gross_salary_amount, 4, '.', '');
                $allowances = bcsub($gross, $basic, 4);

                // Approved ad-hoc payroll adjustments for this period
                $adjustments = DB::table('payroll_adjustments')
                    ->join('payroll_adjustment_types', 'payroll_adjustment_types.id', '=', 'payroll_adjustments.payroll_adjustment_type_id')
                    ->where('payroll_adjustments.employment_id', $comp->employment_id)
                    ->where('payroll_adjustments.payroll_period_id', $period->id)
                    ->where('payroll_adjustments.status', 'approved')
                    ->select([
                        'payroll_adjustments.id',
                        'payroll_adjustments.amount',
                        'payroll_adjustments.description',
                        'payroll_adjustment_types.code',
                        'payroll_adjustment_types.name',
                        'payroll_adjustment_types.effect',
                        'payroll_adjustment_types.is_taxable',
                    ])
                    ->get();

                $extraTaxableEarnings = '0.0000';
                $extraNonTaxableEarnings = '0.0000';
                $extraDeductions = '0.0000';

                foreach ($adjustments as $adj) {
                    $amt = number_format((float) $adj->amount, 4, '.', '');
                    if ($adj->effect === 'addition') {
                        if ($adj->is_taxable) {
                            $extraTaxableEarnings = bcadd($extraTaxableEarnings, $amt, 4);
                        } else {
                            $extraNonTaxableEarnings = bcadd($extraNonTaxableEarnings, $amt, 4);
                        }
                    } else {
                        $extraDeductions = bcadd($extraDeductions, $amt, 4);
                    }
                }

                $taxableGross = bcadd($gross, $extraTaxableEarnings, 4);
                $totalEarnings = bcadd($taxableGross, $extraNonTaxableEarnings, 4);

                $statutory = $this->statutoryEngine->calculateForCountry($countryIso2, $basic, $taxableGross, $periodsPerYear);
                $ruleVersionUsed = $statutory->ruleVersion;

                $totalDeductions = bcadd(
                    bcadd($statutory->taxAmount, $statutory->statutoryEmployeeAmount, 4),
                    $extraDeductions,
                    4
                );
                $netPay = bcsub($totalEarnings, $totalDeductions, 4);

                $runEmp = PayrollRunEmployee::create([
                    'payroll_run_id' => $run->id,
                    'employment_id' => $comp->employment_id,
                    'legal_entity_id' => $legalEntity->id,
                    'employee_compensation_id' => $comp->id,
                    'status' => 'calculated',
                    'worked_days' => 30.00,
                ]);

                $item = PayrollItem::create([
                    'payroll_run_employee_id' => $runEmp->id,
                    'currency_id' => $legalEntity->base_currency_id,
                    'exchange_rate_snapshot' => '1.00000000',
                    'basic_amount' => $basic,
                    'total_earnings_amount' => $totalEarnings,
                    'total_deductions_amount' => $totalDeductions,
                    'tax_amount' => $statutory->taxAmount,
                    'statutory_employee_amount' => $statutory->statutoryEmployeeAmount,
                    'statutory_employer_amount' => $statutory->statutoryEmployerAmount,
                    'net_pay_amount' => $netPay,
                    'calculation_trace' => [
                        'country' => $countryIso2,
                        'rule_version' => $statutory->ruleVersion,
                    ],
                ]);

                // Persist itemized component breakdown
                DB::table('payroll_item_components')->insert([
                    'payroll_item_id' => $item->id,
                    'component_code' => 'BASIC',
                    'component_name' => 'Basic Salary',
                    'entry_type' => 'earning',
                    'amount' => $basic,
                    'is_taxable' => true,
                    'created_at' => now('UTC'),
                    'updated_at' => now('UTC'),
                ]);

                if (bccomp($allowances, '0.0000', 4) > 0) {
                    DB::table('payroll_item_components')->insert([
                        'payroll_item_id' => $item->id,
                        'component_code' => 'ALLOWANCES',
                        'component_name' => 'Fixed Allowances',
                        'entry_type' => 'earning',
                        'amount' => $allowances,
                        'is_taxable' => true,
                        'created_at' => now('UTC'),
                        'updated_at' => now('UTC'),
                    ]);
                }

                foreach ($statutory->lines as $line) {
                    DB::table('payroll_item_components')->insert([
                        'payroll_item_id' => $item->id,
                        'component_code' => $line['code'],
                        'component_name' => $line['name'],
                        'entry_type' => $line['entry_type'],
                        'amount' => $line['amount'],
                        'is_taxable' => false,
                        'created_at' => now('UTC'),
                        'updated_at' => now('UTC'),
                    ]);
                }

                $runGross = bcadd($runGross, $totalEarnings, 4);
                $runDeductions = bcadd($runDeductions, $totalDeductions, 4);
                $runNet = bcadd($runNet, $netPay, 4);
                $runEmployerCost = bcadd($runEmployerCost, bcadd($totalEarnings, $statutory->statutoryEmployerAmount, 4), 4);
            }

            $run->update([
                'total_gross_amount' => $runGross,
                'total_deductions_amount' => $runDeductions,
                'total_net_amount' => $runNet,
                'total_employer_cost_amount' => $runEmployerCost,
                'rule_versions_snapshot' => ['statutory_engine' => $ruleVersionUsed],
            ]);

            return $run->fresh(['employees.item']) ?? $run;
        });
    }

    public function approveAndFinalizeRun(PayrollRun $run, int $approverUserId): PayrollRun
    {
        return DB::transaction(function () use ($run, $approverUserId): PayrollRun {
            DB::table('payroll_approvals')->insert([
                'payroll_run_id' => $run->id,
                'step_number' => 1,
                'approver_user_id' => $approverUserId,
                'decision' => 'approved',
                'comments' => 'Payroll run approved and finalized',
                'decided_at' => now('UTC'),
            ]);

            $run->update([
                'status' => 'finalized',
                'approved_by_user_id' => $approverUserId,
                'approved_at' => now('UTC'),
                'finalized_at' => now('UTC'),
            ]);

            // Generate published payslip records for every employee in the run
            foreach ($run->employees()->with('item')->get() as $runEmp) {
                $item = $runEmp->item;
                if ($item === null) {
                    continue;
                }

                $payslipNumber = sprintf('PS-%s-%d', $run->run_number, $runEmp->employment_id);
                $payslipId = DB::table('payslips')->insertGetId([
                    'uuid' => (string) Str::uuid(),
                    'payroll_item_id' => $item->id,
                    'employment_id' => $runEmp->employment_id,
                    'payslip_number' => $payslipNumber,
                    'current_version' => 1,
                    'is_published' => true,
                    'published_at' => now('UTC'),
                    'created_at' => now('UTC'),
                    'updated_at' => now('UTC'),
                ]);

                DB::table('payslip_versions')->insert([
                    'payslip_id' => $payslipId,
                    'version_number' => 1,
                    'disk' => 'local',
                    'storage_key' => "private/payslips/{$payslipNumber}-v1.json",
                    'snapshot_payload' => json_encode([
                        'payslip_number' => $payslipNumber,
                        'basic_amount' => $item->basic_amount,
                        'total_earnings_amount' => $item->total_earnings_amount,
                        'total_deductions_amount' => $item->total_deductions_amount,
                        'tax_amount' => $item->tax_amount,
                        'statutory_employee_amount' => $item->statutory_employee_amount,
                        'net_pay_amount' => $item->net_pay_amount,
                    ]),
                    'generated_at' => now('UTC'),
                ]);
            }

            return $run->fresh() ?? $run;
        });
    }
}
