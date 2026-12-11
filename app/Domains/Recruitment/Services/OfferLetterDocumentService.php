<?php

declare(strict_types=1);

namespace App\Domains\Recruitment\Services;

use App\Domains\Administration\Services\SystemSettingsService;
use App\Mail\PayslipStatementMail;
use Barryvdh\DomPDF\Facade\Pdf;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;

class OfferLetterDocumentService
{
    public function __construct(
        private readonly SystemSettingsService $settingsService,
    ) {}

    /**
     * Default complete line-by-line text matching "BD Offer Letter - Aiatul Al-Amin Ador.pdf" (Pages 1–4).
     *
     * @return array<string, string>
     */
    public function defaultTemplateSettings(): array
    {
        return [
            'offer_show_logo' => '1',
            'offer_heading_color' => '#7d1c2f',
            'offer_logo_height' => '48',
            'offer_logo_width' => '170',
            'offer_confidential_label' => 'Private and Confidential',
            'offer_salutation' => 'Dear {{candidate_name}},',
            'offer_intro_p1' => 'This Contract is an agreement of the principal terms of your responsibilities and payment terms in your position as {{position}}.',
            'offer_intro_p2' => 'Your start date is {{start_date}}. Upon your start date you will report directly to {{reporting_to}}.',
            'offer_clause_a' => "(a) Monthly Rate: Your monthly rate will be {{monthly_rate}}, less all necessary taxes and exchange rates to your local currency, based on a 40-hour work week. No overtime will be paid unless you have received special approval in advance.\nFor partial months (e.g., if your employment starts in the middle of the month), your first months' salary will be pro-rated according to the number of days you worked in that month.\nYou will also be entitled for a performance bonus of \$25 every three months subject to the standards are met.\nThis monthly rate will be covered by the Company for services rendered.",
            'offer_clause_b' => '(b) Working Hours: Monday through Friday, 9:00 am to 5:30 pm US Eastern Time (may be modified by your Project Lead as needed). Contractors are expected to be online and accessible for the entirety of their work shift, aside from the allotted 30-minute lunch break. Your hours will be tracked electronically in uAttend.',
            'offer_clause_c' => '(c) Payment Process: Monthly payment will be made via electronic transfer. Instructions for setting up the payment process will be provided on your first day of employment.',
            'offer_clause_d' => '(d) Performance Reviews: This position will have annual performance reviews. Your monthly rate will be evaluated at that time, based on the results of your performance review.',
            'offer_clause_e_intro' => '(e) Paid Leave: All NSG Corporate Holidays, as announced by the HR Department, will be paid days off (10 days per year).',
            'offer_holidays_heading' => '2026 Paid Company Holidays',
            'offer_holidays_list' => "New Year's Day: January 1, 2026\nMartin Luther King, Jr. Day: January 19, 2026\nPresidents Day: February 16, 2026\nMemorial Day: May 25, 2026\nJuneteenth: June 19, 2026\nIndependence Day: July 3, 2026\nLabor Day: September 7, 2026\nThanksgiving: November 26, 2026\nDay after Thanksgiving: November 27, 2026\nChristmas: December 25, 2026\n3 Additional Holiday PTO days that will be announced via BD Operations Team.",
            'offer_clause_e_outro' => "There is a 6 month probationary period. You will receive a salary review after the probation period ends along with additional 5 days of paid time off (PTO) to be used as sick or vacation leave.\nPaid time off must be approved by your Project Lead and the Bangladesh Team Lead, in writing, at least two weeks in advance. Emergency sick leave must be requested in writing to your Project Lead and the BD Team Lead at least two hours prior to the start of your shift.\nUnused PTO does not carry over from year to year.",
            'offer_clause_f' => '(f) Unpaid Leave: All other leave will be unpaid and must be requested in writing to your Manager and the BD Team Lead at least two weeks in advance. Emergency sick leave will be unpaid and must be requested in writing to your Manager and the BD Team Lead as soon as possible, but at least two hours prior to the start of your shift.',
            'offer_clause_g' => "(g) Work Environment: The Contractor must establish an approved and appropriate work environment within their home and have the resources to do their job effectively. This location should be a dedicated workstation and free from noise or distraction. Employees are responsible for maintaining a stable and reliable Internet connection that allows them to work virtually.\nIf you will be working from a location other than your approved workstation, your Manager and the BD Team Lead must be informed in writing at least two weeks in advance.",
            'offer_clause_h' => '(h) Outside Employment: An employee is required to obtain written supervisor approval before engaging in any outside employment or business relationship that interferes with the working hours of the project. Employees must disclose any second job and its working hours. The second job hours cannot overlap with our company work hours. Failure to disclose additional employment is grounds for termination. Any Updates to second job schedules must be reported promptly.',
            'offer_clause_i' => '(i) Festival Bonus: Contractors will be eligible for two festival bonuses per year. Each festival bonus will equate to 50% of your monthly salary (total of 1 month salary for the year).',
            'offer_clause_j' => "(j) Resignation & Termination: There is a 30 day notice period for resignation.\nThe company will provide a 30 day notice for terminations due to role elimination or budgeting reasons. The company will not provide advance notice if there is cause for immediate termination such as poor work performance.\nA Contractor who is either terminated or leaves the Company of their own volition will not collect any additional compensation packages and/or bonus or incentive payments.",
            'offer_closing_legal' => 'By signing, you acknowledge that this Offer Letter represents the contracted agreement between you and the Company. While contracted by the Company, it is understood that you agree to devote your best efforts to furthering the business and affairs of the Company and any affiliates to the exclusion of any other person or entity and you agree not to accept other employment or affiliation with any other entity without the express prior written consent of the Company.',
            'offer_closing_welcome' => 'Noor Staffing Group looks forward to working together.',
            'offer_signer_closing' => 'Sincerely,',
            'offer_signer_name' => 'David L. Giampietro, General Counsel',
            'offer_it_title' => 'Information Technology Requirements for Remote Employees',
            'offer_it_intro' => 'NSG employees working in a remote, home office setting are required to adhere to the following Information Technology (IT) requirements and remote work standards.',
            'offer_it_criteria_intro' => 'The following four criteria are must-have requirements to be eligible for a remote position with NSG:',
            'offer_it_criteria_list' => "Stable and reliable internet service in the employee's home.\nEthernet connection required. No Wifi or shared connections.\nSecure, fully functioning personal computer. No shared, public or other devices where security might be compromised.\nBackup power supply/internet access in the case of power outages.",
            'offer_it_standards_intro' => 'In addition to the above criteria, all NSG employees must adhere to the following remote working IT standards.',
            'offer_it_standards_list' => "The remote employee agrees to work from a secure, home-based location with secure and reliable wired internet access.\nThe remote employee will not use company programs or data for purposes other than company business.\nThe remote employee will implement the steps for good information security in the home-office setting and will check with his/her manager when security matters are an issue.\nThe remote employee will log off from computer when not present to ensure confidentiality and data is securely stored.\nThe remote employee will safeguard confidential information and ensure that there are security controls in place on their personal device to protect data and prevent unauthorized disclosure.\nThe remote employee will ensure that company's electronic sensitive data is stored only in approved locations.",
            'offer_it_ack_closing' => 'Your signature below confirms that your remote office setup, computer and internet access are in adherence with the NSG IT policy for remote employees.',
            'offer_email_subject' => 'Offer Letter ({{offer_number}}) - {{position}} | {{company_name}}',
            'offer_email_body' => "Dear {{candidate_name}},\n\nPlease find attached your formal Offer Letter ({{offer_number}}) for the position of {{position}} starting {{start_date}}.\n\nPlease review, sign, and return a signed copy at your earliest convenience.\n\nWelcome to {{company_name}}!",
        ];
    }

    /**
     * Persist a generated Offer Letter snapshot in system_backup_snapshots (or dedicated JSON archive) so it is paginated, downloadable & emailable anytime.
     *
     * @param  array<string, string>  $payload
     */
    public function createOfferDocument(int $actorUserId, array $payload): string
    {
        $cfg = $this->settingsService->allSettings();
        $orgPrefix = strtoupper(trim((string) ($cfg['org_prefix'] ?? 'NSG')));

        $existingCount = DB::table('audit_logs')->where('action', 'offer_letter.generated')->count() + 1;
        $offerNumber = sprintf('%s-OFR-%s-%04d', $orgPrefix, now('UTC')->format('Y'), $existingCount);
        $uuid = (string) Str::uuid();

        $record = [
            'uuid' => $uuid,
            'offer_number' => $offerNumber,
            'candidate_name' => trim($payload['candidate_name']),
            'candidate_address' => trim($payload['candidate_address']),
            'candidate_email' => trim($payload['candidate_email']),
            'candidate_phone' => trim($payload['candidate_phone']),
            'position' => trim($payload['position']),
            'start_date' => trim($payload['start_date']),
            'reporting_to' => trim($payload['reporting_to']),
            'monthly_rate' => trim($payload['monthly_rate']),
            'offer_date' => CarbonImmutable::parse($payload['offer_date'])->format('m/d/Y'),
            'signed_date_label' => CarbonImmutable::parse($payload['offer_date'])->format('M-d-Y'),
            'generated_at' => now('UTC')->toDateTimeString(),
        ];

        DB::table('audit_logs')->insert([
            'uuid' => $uuid,
            'actor_user_id' => $actorUserId,
            'action' => 'offer_letter.generated',
            'auditable_type' => 'OfferLetter',
            'auditable_id' => $existingCount,
            'new_values' => (string) json_encode($record),
            'occurred_at' => now('UTC'),
        ]);

        return $uuid;
    }

    /**
     * Build 4-page DomPDF bundle for an offer letter UUID.
     *
     * @return array{record:array<string,string>,tpl:array<string,mixed>,pdf:\Barryvdh\DomPDF\PDF,filename:string}
     */
    public function buildPdfBundle(string $uuid): array
    {
        $row = DB::table('audit_logs')
            ->where('uuid', $uuid)
            ->where('action', 'offer_letter.generated')
            ->first();

        abort_if($row === null, 404);

        /** @var array<string, string> $record */
        $record = is_string($row->new_values) ? (json_decode($row->new_values, true) ?? []) : [];

        $cfg = array_merge($this->defaultTemplateSettings(), $this->settingsService->allSettings());

        $logoAbsolutePath = '';
        if (! empty($cfg['logo_url']) && ($cfg['offer_show_logo'] ?? '1') === '1') {
            $rel = ltrim(str_replace('/storage/', '', (string) $cfg['logo_url']), '/');
            $candidate = storage_path('app/public/' . $rel);
            if (file_exists($candidate)) {
                $logoAbsolutePath = $candidate;
            }
        }

        $replacements = [
            '{{candidate_name}}' => $record['candidate_name'] ?? '',
            '{{address}}' => $record['candidate_address'] ?? '',
            '{{email}}' => $record['candidate_email'] ?? '',
            '{{phone}}' => $record['candidate_phone'] ?? '',
            '{{position}}' => $record['position'] ?? '',
            '{{start_date}}' => $record['start_date'] ?? '',
            '{{reporting_to}}' => $record['reporting_to'] ?? '',
            '{{monthly_rate}}' => $record['monthly_rate'] ?? '',
            '{{offer_date}}' => $record['offer_date'] ?? '',
            '{{offer_number}}' => $record['offer_number'] ?? '',
            '{{company_name}}' => (string) ($cfg['site_title'] ?? 'Noor Staffing Group'),
        ];

        $render = static fn(string $key): string => strtr((string) ($cfg[$key] ?? ''), $replacements);

        $holidaysLines = array_values(array_filter(array_map('trim', explode("\n", $render('offer_holidays_list')))));
        $criteriaLines = array_values(array_filter(array_map('trim', explode("\n", $render('offer_it_criteria_list')))));
        $standardsLines = array_values(array_filter(array_map('trim', explode("\n", $render('offer_it_standards_list')))));

        $tpl = [
            'site_title' => (string) ($cfg['site_title'] ?? 'Noor Staffing Group'),
            'logo_path' => $logoAbsolutePath,
            'logo_height' => (string) ($cfg['offer_logo_height'] ?? '48'),
            'logo_width' => (string) ($cfg['offer_logo_width'] ?? '170'),
            'heading_color' => (string) ($cfg['offer_heading_color'] ?? '#7d1c2f'),
            'confidential_label' => $render('offer_confidential_label'),
            'salutation' => $render('offer_salutation'),
            'intro_p1' => $render('offer_intro_p1'),
            'intro_p2' => $render('offer_intro_p2'),
            'clause_a' => $render('offer_clause_a'),
            'clause_b' => $render('offer_clause_b'),
            'clause_c' => $render('offer_clause_c'),
            'clause_d' => $render('offer_clause_d'),
            'clause_e_intro' => $render('offer_clause_e_intro'),
            'holidays_heading' => $render('offer_holidays_heading'),
            'holidays_lines' => $holidaysLines,
            'clause_e_outro' => $render('offer_clause_e_outro'),
            'clause_f' => $render('offer_clause_f'),
            'clause_g' => $render('offer_clause_g'),
            'clause_h' => $render('offer_clause_h'),
            'clause_i' => $render('offer_clause_i'),
            'clause_j' => $render('offer_clause_j'),
            'closing_legal' => $render('offer_closing_legal'),
            'closing_welcome' => $render('offer_closing_welcome'),
            'signer_closing' => $render('offer_signer_closing'),
            'signer_name' => $render('offer_signer_name'),
            'it_title' => $render('offer_it_title'),
            'it_intro' => $render('offer_it_intro'),
            'it_criteria_intro' => $render('offer_it_criteria_intro'),
            'it_criteria_lines' => $criteriaLines,
            'it_standards_intro' => $render('offer_it_standards_intro'),
            'it_standards_lines' => $standardsLines,
            'it_ack_closing' => $render('offer_it_ack_closing'),
        ];

        $pdf = Pdf::loadView('pdf.offer_letter', [
            'record' => $record,
            'tpl' => $tpl,
        ])->setPaper('a4', 'portrait');

        $safeName = preg_replace('/[^A-Za-z0-9 _-]+/', '', (string) ($record['candidate_name'] ?? 'Candidate')) ?: 'Candidate';
        $filename = "Offer Letter - {$safeName}.pdf";

        return [
            'record' => $record,
            'tpl' => $tpl,
            'pdf' => $pdf,
            'filename' => $filename,
        ];
    }

    public function emailOfferLetter(string $uuid, ?string $overrideEmail = null): string
    {
        $bundle = $this->buildPdfBundle($uuid);
        $record = $bundle['record'];

        $recipient = trim((string) ($overrideEmail ?: ($record['candidate_email'] ?? '')));
        if ($recipient === '' || ! filter_var($recipient, FILTER_VALIDATE_EMAIL)) {
            throw new \RuntimeException('Candidate does not have a valid email address.');
        }

        $cfg = array_merge($this->defaultTemplateSettings(), $this->settingsService->allSettings());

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

        $replacements = [
            '{{candidate_name}}' => $record['candidate_name'] ?? '',
            '{{position}}' => $record['position'] ?? '',
            '{{start_date}}' => $record['start_date'] ?? '',
            '{{offer_number}}' => $record['offer_number'] ?? '',
            '{{monthly_rate}}' => $record['monthly_rate'] ?? '',
            '{{company_name}}' => (string) ($cfg['site_title'] ?? 'Noor Staffing Group'),
        ];

        $subject = strtr((string) $cfg['offer_email_subject'], $replacements);
        $body = strtr((string) $cfg['offer_email_body'], $replacements);

        if (($cfg['email_signature_enabled'] ?? '1') === '1') {
            $body .= "\n\n--\n" . trim((string) ($cfg['email_signature_closing'] ?? ''))
                . "\n" . trim((string) ($cfg['email_signature_name'] ?? '')) . ' | ' . trim((string) ($cfg['email_signature_title'] ?? ''))
                . "\n" . trim((string) ($cfg['email_signature_company'] ?? ''));
        }

        Mail::to($recipient)->send(new PayslipStatementMail(
            subjectLine: $subject,
            bodyText: $body,
            pdfBytes: $bundle['pdf']->output(),
            pdfFilename: $bundle['filename'],
        ));

        return $recipient;
    }
}
