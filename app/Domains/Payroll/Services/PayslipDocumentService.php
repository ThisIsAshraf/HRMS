<?php

declare(strict_types=1);

namespace App\Domains\Payroll\Services;

use App\Domains\Administration\Services\SystemSettingsService;
use App\Domains\EmployeeCore\Models\Employment;
use App\Domains\Organization\Models\LegalEntity;
use App\Mail\PayslipStatementMail;
use Barryvdh\DomPDF\Facade\Pdf;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;

class PayslipDocumentService
{
    public function __construct(
        private readonly SystemSettingsService $settingsService,
    ) {}

    /**
     * Generate or update a monthly payslip for any registered employee.
     *
     * @param  array{month_label:string,check_date:string,check_number?:string|null,hours_worked?:string|null,rate_label?:string|null,gross_amount?:float|null,deductions_amount?:float|null}  $input
     */
    public function generateForEmployment(Employment $employment, int $actorUserId, array $input): string
    {
        return DB::transaction(function () use ($employment, $actorUserId, $input): string {
            $cfg = $this->settingsService->allSettings();
            $orgPrefix = strtoupper(trim((string) ($cfg['org_prefix'] ?? 'NSG')));

            /** @var LegalEntity $entity */
            $entity = LegalEntity::findOrFail($employment->legal_entity_id);
            $monthLabel = trim($input['month_label']); // e.g., "Oct-24" or "Dec-26"
            $checkDate = CarbonImmutable::parse($input['check_date']);
            $periodCode = $checkDate->format('Y-m');

            $activeComp = DB::table('employee_compensations')
                ->where('employment_id', $employment->id)
                ->where('status', 'active')
                ->orderByDesc('id')
                ->first();

            $grossAmount = isset($input['gross_amount']) && $input['gross_amount'] !== null
                ? (float) $input['gross_amount']
                : (float) ($activeComp->gross_salary_amount ?? $activeComp->basic_salary_amount ?? 0);

            $basicAmount = (float) ($activeComp->basic_salary_amount ?? $grossAmount);
            $deductionsAmount = isset($input['deductions_amount']) && $input['deductions_amount'] !== null
                ? (float) $input['deductions_amount']
                : 0.0;

            $netAmount = max(0.0, $grossAmount - $deductionsAmount);

            $monthlyFreqId = (int) (DB::table('pay_frequencies')->where('code', 'monthly')->value('id')
                ?? DB::table('pay_frequencies')->value('id'));

            $periodId = (int) (DB::table('payroll_periods')
                ->where('legal_entity_id', $entity->id)
                ->where('code', $periodCode)
                ->value('id') ?? 0);

            if ($periodId === 0) {
                $periodId = DB::table('payroll_periods')->insertGetId([
                    'legal_entity_id' => $entity->id,
                    'pay_frequency_id' => $monthlyFreqId,
                    'code' => $periodCode,
                    'name' => $checkDate->format('F Y') . ' Statement Period',
                    'period_start_date' => $checkDate->startOfMonth()->toDateString(),
                    'period_end_date' => $checkDate->endOfMonth()->toDateString(),
                    'pay_date' => $checkDate->toDateString(),
                    'status' => 'closed',
                    'created_at' => now('UTC'),
                    'updated_at' => now('UTC'),
                ]);
            }

            $runId = (int) (DB::table('payroll_runs')
                ->where('legal_entity_id', $entity->id)
                ->where('payroll_period_id', $periodId)
                ->orderByDesc('id')
                ->value('id') ?? 0);

            if ($runId === 0) {
                $seq = DB::table('payroll_runs')->count() + 1;
                $runNumber = sprintf('%s-PAY-%s-%04d', $orgPrefix, $checkDate->format('Y'), $seq);
                $runId = DB::table('payroll_runs')->insertGetId([
                    'legal_entity_id' => $entity->id,
                    'payroll_period_id' => $periodId,
                    'currency_id' => $entity->base_currency_id,
                    'run_number' => $runNumber,
                    'run_type' => 'regular',
                    'status' => 'finalized',
                    'total_gross_amount' => $grossAmount,
                    'total_deductions_amount' => $deductionsAmount,
                    'total_net_amount' => $netAmount,
                    'total_employer_cost_amount' => $grossAmount,
                    'calculated_by_user_id' => $actorUserId,
                    'approved_by_user_id' => $actorUserId,
                    'calculated_at' => now('UTC'),
                    'approved_at' => now('UTC'),
                    'finalized_at' => now('UTC'),
                    'created_at' => now('UTC'),
                    'updated_at' => now('UTC'),
                ]);
            }

            $runEmpId = (int) (DB::table('payroll_run_employees')
                ->where('payroll_run_id', $runId)
                ->where('employment_id', $employment->id)
                ->value('id') ?? 0);

            if ($runEmpId === 0) {
                $runEmpId = DB::table('payroll_run_employees')->insertGetId([
                    'payroll_run_id' => $runId,
                    'employment_id' => $employment->id,
                    'legal_entity_id' => $entity->id,
                    'employee_compensation_id' => $activeComp->id ?? null,
                    'status' => 'calculated',
                    'worked_days' => 30.00,
                    'created_at' => now('UTC'),
                    'updated_at' => now('UTC'),
                ]);
            }

            $ytdTotal = (float) DB::table('payslips')
                ->join('payroll_items', 'payroll_items.id', '=', 'payslips.payroll_item_id')
                ->where('payslips.employment_id', $employment->id)
                ->whereYear('payslips.published_at', $checkDate->year)
                ->sum('payroll_items.net_pay_amount') + $netAmount;

            $checkNo = trim((string) ($input['check_number'] ?? ''));
            if ($checkNo === '') {
                $checkNo = (string) (100900 + DB::table('payslips')->count() + 1);
            }

            $trace = [
                'month_label' => $monthLabel,
                'check_date' => $checkDate->format('m/d/Y'),
                'check_number' => $checkNo,
                'hours_worked' => trim((string) ($input['hours_worked'] ?? '')),
                'rate_label' => trim((string) ($input['rate_label'] ?? ($cfg['payslip_rate_label'] ?? 'Per Month'))),
                'ytd_pay_amount' => number_format($ytdTotal, 2, '.', ''),
            ];

            $existingPayslip = DB::table('payslips')
                ->join('payroll_items', 'payroll_items.id', '=', 'payslips.payroll_item_id')
                ->where('payslips.employment_id', $employment->id)
                ->where('payroll_items.calculation_trace', 'like', '%"month_label":"' . $monthLabel . '"%')
                ->select(['payslips.id', 'payslips.uuid', 'payslips.payroll_item_id'])
                ->first();

            if ($existingPayslip !== null) {
                DB::table('payroll_items')->where('id', $existingPayslip->payroll_item_id)->update([
                    'basic_amount' => number_format($basicAmount, 4, '.', ''),
                    'total_earnings_amount' => number_format($grossAmount, 4, '.', ''),
                    'total_deductions_amount' => number_format($deductionsAmount, 4, '.', ''),
                    'net_pay_amount' => number_format($netAmount, 4, '.', ''),
                    'calculation_trace' => json_encode($trace),
                    'updated_at' => now('UTC'),
                ]);

                return (string) $existingPayslip->uuid;
            }

            $itemId = DB::table('payroll_items')->insertGetId([
                'payroll_run_employee_id' => $runEmpId,
                'currency_id' => $entity->base_currency_id,
                'exchange_rate_snapshot' => '1.00000000',
                'basic_amount' => number_format($basicAmount, 4, '.', ''),
                'total_earnings_amount' => number_format($grossAmount, 4, '.', ''),
                'total_deductions_amount' => number_format($deductionsAmount, 4, '.', ''),
                'tax_amount' => '0.0000',
                'statutory_employee_amount' => number_format($deductionsAmount, 4, '.', ''),
                'statutory_employer_amount' => '0.0000',
                'net_pay_amount' => number_format($netAmount, 4, '.', ''),
                'calculation_trace' => json_encode($trace),
                'created_at' => now('UTC'),
                'updated_at' => now('UTC'),
            ]);

            $nextSeq = DB::table('payslips')->count() + 1;
            $payslipNumber = sprintf('%s-PAY-%s-%04d', $orgPrefix, $checkDate->format('Y'), $nextSeq);
            $uuid = (string) Str::uuid();

            $payslipId = DB::table('payslips')->insertGetId([
                'uuid' => $uuid,
                'payroll_item_id' => $itemId,
                'employment_id' => $employment->id,
                'payslip_number' => $payslipNumber,
                'current_version' => 1,
                'is_published' => true,
                'published_at' => $checkDate->toDateTimeString(),
                'created_at' => now('UTC'),
                'updated_at' => now('UTC'),
            ]);

            DB::table('payslip_versions')->insert([
                'payslip_id' => $payslipId,
                'version_number' => 1,
                'disk' => 'local',
                'storage_key' => "private/payslips/{$payslipNumber}-v1.json",
                'snapshot_payload' => json_encode($trace),
                'generated_at' => now('UTC'),
            ]);

            return $uuid;
        });
    }

    /**
     * Build structured data & render A4 PDF for a payslip UUID.
     *
     * @return array{payslip:object,template:array<string,string>,trace:array<string,mixed>,pdf:\Barryvdh\DomPDF\PDF,filename:string}
     */
    public function buildPdfBundle(string $uuid): array
    {
        $payslip = DB::table('payslips')
            ->join('employments', 'employments.id', '=', 'payslips.employment_id')
            ->join('persons', 'persons.id', '=', 'employments.person_id')
            ->join('legal_entities', 'legal_entities.id', '=', 'employments.legal_entity_id')
            ->join('payroll_items', 'payroll_items.id', '=', 'payslips.payroll_item_id')
            ->join('currencies', 'currencies.id', '=', 'payroll_items.currency_id')
            ->leftJoin('users', 'users.person_id', '=', 'persons.id')
            ->leftJoin('person_contacts', function ($join): void {
                $join->on('person_contacts.person_id', '=', 'persons.id')
                    ->where('person_contacts.contact_type', '=', 'work_email');
            })
            ->where('payslips.uuid', $uuid)
            ->select([
                'payslips.id',
                'payslips.uuid',
                'payslips.payslip_number',
                'payslips.published_at',
                'employments.id as employment_id',
                'employments.legal_entity_id',
                'employments.employee_number',
                'persons.first_name',
                'persons.last_name',
                'legal_entities.legal_name',
                'legal_entities.code as legal_entity_code',
                'payroll_items.basic_amount',
                'payroll_items.total_earnings_amount',
                'payroll_items.total_deductions_amount',
                'payroll_items.tax_amount',
                'payroll_items.statutory_employee_amount',
                'payroll_items.net_pay_amount',
                'payroll_items.calculation_trace',
                'currencies.code as currency_code',
                'currencies.symbol as currency_symbol',
                DB::raw('COALESCE(person_contacts.value, users.email, "") as recipient_email'),
            ])
            ->first();

        abort_if($payslip === null, 404);

        /** @var array<string, mixed> $trace */
        $trace = is_string($payslip->calculation_trace)
            ? (json_decode($payslip->calculation_trace, true) ?? [])
            : [];

        $cfg = $this->settingsService->allSettings();
        $logoAbsolutePath = null;
        if (! empty($cfg['logo_url']) && ($cfg['payslip_show_logo'] ?? '1') === '1') {
            $rel = ltrim(str_replace('/storage/', '', (string) $cfg['logo_url']), '/');
            $candidate = storage_path('app/public/' . $rel);
            if (file_exists($candidate)) {
                $logoAbsolutePath = $candidate;
            }
        }

        $monthLabel = (string) ($trace['month_label'] ?? ($payslip->published_at ? CarbonImmutable::parse((string) $payslip->published_at)->format('M-y') : now('UTC')->format('M-y')));
        $checkDate = (string) ($trace['check_date'] ?? ($payslip->published_at ? CarbonImmutable::parse((string) $payslip->published_at)->format('m/d/Y') : now('UTC')->format('m/d/Y')));
        $checkNumber = (string) ($trace['check_number'] ?? preg_replace('/\D+/', '', (string) $payslip->payslip_number));
        $ytdPay = (string) ($trace['ytd_pay_amount'] ?? number_format((float) $payslip->net_pay_amount, 2, '.', ''));

        $template = [
            'site_title' => $cfg['site_title'] ?? 'Noor Staffing Group',
            'logo_path' => $logoAbsolutePath ?? '',
            'logo_height' => $cfg['payslip_logo_height'] ?? '52',
            'logo_width' => $cfg['payslip_logo_width'] ?? '180',
            'heading_color' => $cfg['payslip_heading_color'] ?? '#7d1c2f',
            'table_header_bg' => $cfg['payslip_table_header_bg'] ?? '#f1f5f9',
            'company_address' => $cfg['payslip_company_address'] ?? "622 Third Avenue, 7th Floor\nNew York, NY 10017",
            'statement_title' => $cfg['payslip_statement_title'] ?? 'Consulting Fee Statement - Please keep for your records',
            'rate_label' => (string) ($trace['rate_label'] ?? ($cfg['payslip_rate_label'] ?? 'Per Month')),
            'disclaimer_code' => $cfg['payslip_disclaimer_code'] ?? '[E&OE]',
            'footer_note' => $cfg['payslip_footer_note'] ?? 'This is an auto generated slip and does not require any signature',
            'month_label' => $monthLabel,
            'check_date' => $checkDate,
            'check_number' => $checkNumber,
            'hours_worked' => (string) ($trace['hours_worked'] ?? ''),
            'ytd_pay_amount' => $ytdPay,
        ];

        $pdf = Pdf::loadView('pdf.payslip', [
            'payslip' => $payslip,
            'tpl' => $template,
        ])->setPaper('a4', 'portrait');

        $fullName = trim("{$payslip->first_name} {$payslip->last_name}");
        $safeName = preg_replace('/[^A-Za-z0-9 _-]+/', '', $fullName) ?: 'Employee';
        $filename = "Salary_{$safeName}_{$monthLabel}.pdf";

        return [
            'payslip' => $payslip,
            'template' => $template,
            'trace' => $trace,
            'pdf' => $pdf,
            'filename' => $filename,
        ];
    }

    /**
     * Dispatch the generated PDF payslip to the employee's email via configured SMTP.
     */
    public function emailPayslip(string $uuid, ?string $overrideEmail = null): string
    {
        $bundle = $this->buildPdfBundle($uuid);
        $payslip = $bundle['payslip'];
        $tpl = $bundle['template'];

        $recipient = trim((string) ($overrideEmail ?: $payslip->recipient_email));
        if ($recipient === '' || ! filter_var($recipient, FILTER_VALIDATE_EMAIL)) {
            throw new \RuntimeException("Employee {$payslip->employee_number} ({$payslip->first_name}) does not have a valid email address.");
        }

        $cfg = $this->settingsService->allSettings();
        $this->configureRuntimeMailer($cfg);

        $fullName = trim("{$payslip->first_name} {$payslip->last_name}");
        $replacements = [
            '{{employee_name}}' => $fullName,
            '{{employee_id}}' => (string) $payslip->employee_number,
            '{{month}}' => $tpl['month_label'],
            '{{payslip_number}}' => (string) $payslip->payslip_number,
            '{{net_pay}}' => "{$payslip->currency_symbol} " . number_format((float) $payslip->net_pay_amount, 2),
            '{{check_date}}' => $tpl['check_date'],
            '{{company_name}}' => (string) ($cfg['site_title'] ?? 'Noor Staffing Group'),
        ];

        $subjectTpl = $cfg['payslip_email_subject'] ?? 'Monthly Salary / Consulting Fee Statement ({{month}}) - {{employee_name}}';
        $bodyTpl = $cfg['payslip_email_body'] ?? "Dear {{employee_name}},\n\nPlease find attached your {{month}} statement ({{payslip_number}}) for Net Payment of {{net_pay}} (Check Date: {{check_date}}).\n\nPlease keep this statement for your records.";

        $subject = strtr($subjectTpl, $replacements);
        $body = strtr($bodyTpl, $replacements);

        if (($cfg['email_signature_enabled'] ?? '1') === '1') {
            $body .= "\n\n--\n" . trim((string) ($cfg['email_signature_closing'] ?? ''))
                . "\n" . trim((string) ($cfg['email_signature_name'] ?? '')) . ' | ' . trim((string) ($cfg['email_signature_title'] ?? ''))
                . "\n" . trim((string) ($cfg['email_signature_company'] ?? ''));
        }

        $pdfBinary = $bundle['pdf']->output();

        Mail::to($recipient)->send(new PayslipStatementMail(
            subjectLine: $subject,
            bodyText: $body,
            pdfBytes: $pdfBinary,
            pdfFilename: $bundle['filename'],
        ));

        return $recipient;
    }

    /**
     * @param  array<string, string>  $cfg
     */
    private function configureRuntimeMailer(array $cfg): void
    {
        $host = trim((string) ($cfg['smtp_host'] ?? ''));
        if ($host !== '' && $host !== 'smtp.mailtrap.io') {
            Config::set('mail.default', 'smtp');
            Config::set('mail.mailers.smtp.host', $host);
            Config::set('mail.mailers.smtp.port', (int) ($cfg['smtp_port'] ?? 587));
            Config::set('mail.mailers.smtp.encryption', ($cfg['smtp_encryption'] ?? 'tls') === 'none' ? null : ($cfg['smtp_encryption'] ?? 'tls'));
            Config::set('mail.mailers.smtp.username', $cfg['smtp_username'] ?? null);
            Config::set('mail.mailers.smtp.password', $cfg['smtp_password'] ?? null);
        }

        if (! empty($cfg['smtp_from_address'])) {
            Config::set('mail.from.address', $cfg['smtp_from_address']);
        }
        if (! empty($cfg['smtp_from_name'])) {
            Config::set('mail.from.name', $cfg['smtp_from_name']);
        }
    }
}
