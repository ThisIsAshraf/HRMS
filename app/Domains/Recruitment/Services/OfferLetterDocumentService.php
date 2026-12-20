<?php

declare(strict_types=1);

namespace App\Domains\Recruitment\Services;

use App\Domains\Administration\Services\RuntimeMailerService;
use App\Domains\Administration\Services\SystemSettingsService;
use App\Domains\Recruitment\Support\OfferLetterFormattingHelper;
use App\Mail\OfferLetterMail;
use Barryvdh\DomPDF\Facade\Pdf;
use Carbon\CarbonImmutable;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Throwable;

class OfferLetterDocumentService
{
    public function __construct(
        private readonly SystemSettingsService $settingsService,
    ) {}

    /**
     * Complete line-by-line defaults matching "BD Offer Letter - Aiatul Al-Amin Ador_2.pdf".
     *
     * @return array<string, string>
     */
    public function defaultTemplateSettings(): array
    {
        return [
            'offer_show_logo' => '1',
            'offer_logo_mode' => 'crimson_badge',
            'offer_logo_url' => '',
            'offer_logo_alignment' => 'center',
            'offer_heading_color' => '#980000',
            'offer_logo_height' => '66',
            'offer_logo_width' => '205',
            'offer_body_font_family' => 'serif',
            'offer_body_font_size' => '11.5',
            'offer_heading_font_family' => 'serif',
            'offer_heading_font_size' => '11.5',
            'offer_list_font_family' => 'serif',
            'offer_list_font_size' => '11.5',
            'offer_signature_font_family' => 'serif',
            'offer_signature_font_size' => '11.5',
            'offer_confidential_label' => 'Private and Confidential',
            'offer_salutation' => 'Dear {{candidate_name}},',
            'offer_intro_p1' => 'This Contract is an agreement of the principal terms of your responsibilities and payment terms in your position as {{position}}.',
            'offer_intro_p2' => 'Your start date is {{start_date}}. Upon your start date you will report directly to {{reporting_to}}.',
            'offer_clause_a_label' => '(a) Monthly Rate:',
            'offer_clause_a_body' => 'Your monthly rate will be {{monthly_rate}}, less all necessary taxes and exchange rates to your local currency, based on a 40-hour work week. No overtime will be paid unless you have received special approval in advance.',
            'offer_clause_a_sub1' => "For partial months (e.g., if your employment starts in the middle of the month), your first months' salary will be pro-rated according to the number of days you worked in that month.",
            'offer_clause_a_sub2' => 'You will also be entitled for a performance bonus of $25 every three months subject to the standards are met.',
            'offer_clause_a_sub3' => 'This monthly rate will be covered by the Company for services rendered.',
            'offer_clause_b_label' => '(b) Working Hours:',
            'offer_clause_b_body' => 'Monday through Friday, 9:00 am to 5:30 pm US Eastern Time (may be modified by your Project Lead as needed). Contractors are expected to be online and accessible for the entirety of their work shift, aside from the allotted 30-minute lunch break. Your hours will be tracked electronically in uAttend.',
            'offer_clause_c_label' => '(c) Payment Process:',
            'offer_clause_c_body' => 'Monthly payment will be made via electronic transfer. Instructions for setting up the payment process will be provided on your first day of employment.',
            'offer_clause_d_label' => '(d) Performance Reviews:',
            'offer_clause_d_body' => 'This position will have annual performance reviews. Your monthly rate will be evaluated at that time, based on the results of your performance review.',
            'offer_clause_e_label' => '(e) Paid Leave:',
            'offer_clause_e_body' => 'All NSG Corporate Holidays, as announced by the HR Department, will be paid days off (10 days per year).',
            'offer_holidays_heading' => '2025 Paid Company Holidays',
            'offer_holidays_page1' => "New Year's Day: January 1, 2025",
            'offer_holidays_page2' => "Martin Luther King, Jr. Day: January 20, 2025\nPresidents Day: February 17, 2025\nMemorial Day: May 26, 2025\nJuneteenth: June 19, 2025\nIndependence Day: July 4, 2025\nLabor Day: September 1, 2025\nThanksgiving: November 27, 2025\nDay after Thanksgiving: November 28, 2025\nChristmas: December 25, 2025",
            'offer_holidays_extra_pto' => '3 Additional Holiday PTO days that will be announced via BD Operations Team.',
            'offer_clause_e_probation' => 'There is a 6 month probationary period. You will receive a salary review after the probation period ends along with additional 5 days of paid time off (PTO) to be used as sick or vacation leave.',
            'offer_clause_e_notice' => "Paid time off must be approved by your Project Lead and the Bangladesh Team Lead, in writing, at least two weeks in advance. Emergency sick leave must be requested in writing to your Project Lead and the BD Team Lead at least two hours prior to the start of your shift.\nUnused PTO does not carry over from year to year.",
            'offer_clause_f_label' => '(f) Unpaid Leave:',
            'offer_clause_f_body' => 'All other leave will be unpaid and must be requested in writing to your Manager and the BD Team Lead at least two weeks in advance. Emergency sick leave will be unpaid and must be requested in writing to your Manager and the BD Team Lead as soon as possible, but at least two hours prior to the start of your shift.',
            'offer_clause_g_label' => '(g) Work Environment:',
            'offer_clause_g_body' => 'The Contractor must establish an approved and appropriate work environment within their home and have the resources to do their job effectively. This location should be a dedicated workstation and free from noise or distraction. Employees are responsible for maintaining a stable and reliable Internet connection that allows them to work virtually.',
            'offer_clause_g_sub1' => 'If you will be working from a location other than your approved workstation, your Manager and the BD Team Lead must be informed in writing at least two weeks in advance.',
            'offer_clause_h_label' => '(h) Outside Employment:',
            'offer_clause_h_body' => 'An employee is required to obtain written supervisor approval before engaging in any outside employment or business relationship that interferes with the working hours of the project. Employees must disclose any second job and its working hours. The second job hours cannot overlap with our company work hours. Failure to disclose additional employment is grounds for termination. Any Updates to second job schedules must be reported promptly.',
            'offer_clause_i_label' => '(i) Festival Bonus:',
            'offer_clause_i_body' => 'Contractors will be eligible for two festival bonuses per year. Each festival bonus will equate to 50% of your monthly salary (total of 1 month salary for the year).',
            'offer_clause_j_label' => '(j) Resignation & Termination:',
            'offer_clause_j_body' => 'There is a 30 day notice period for resignation.',
            'offer_clause_j_sub1' => 'The company will provide a 30 day notice for terminations due to role elimination or budgeting reasons. The company will not provide advance notice if there is cause for immediate termination such as poor work performance.',
            'offer_clause_j_sub2' => 'A Contractor who is either terminated or leaves the Company of their own volition will not collect any additional compensation packages and/or bonus or incentive payments.',
            'offer_closing_legal' => 'By signing, you acknowledge that this Offer Letter represents the contracted agreement between you and the Company. While contracted by the Company, it is understood that you agree to devote your best efforts to furthering the business and affairs of the Company and any affiliates to the exclusion of any other person or entity and you agree not to accept other employment or affiliation with any other entity without the express prior written consent of the Company.',
            'offer_closing_welcome' => 'Noor Staffing Group looks forward to working together.',
            'offer_signer_closing' => 'Sincerely,',
            'offer_signer_name' => 'David L. Giampietro,',
            'offer_signer_title' => 'General Counsel',
            'offer_it_title' => 'Information Technology Requirements for Remote Employees',
            'offer_it_intro' => 'NSG employees working in a remote, home office setting are required to adhere to the following Information Technology (IT) requirements and remote work standards.',
            'offer_it_criteria_intro' => 'The following four criteria are must-have requirements to be eligible for a remote position with NSG:',
            'offer_it_criteria_list' => "Stable and reliable internet service in the employee's home.\nEthernet connection required. No Wifi or shared connections.\nSecure, fully functioning personal computer. No shared, public or other devices where security might be compromised.\nBackup power supply/internet access in the case of power outages.",
            'offer_it_standards_intro' => 'In addition to the above criteria, all NSG employees must adhere to the following remote working IT standards.',
            'offer_it_standards_list' => "The remote employee agrees to work from a secure, home-based location with secure and reliable wired internet access.\nThe remote employee will not use company programs or data for purposes other than company business.\nThe remote employee will implement the steps for good information security in the home-office setting and will check with his/her manager when security matters are an issue.\nThe remote employee will log off from computer when not present to ensure confidentiality and data is securely stored.\nThe remote employee will safeguard confidential information and ensure that there are security controls in place on their personal device to protect data and prevent unauthorized disclosure.\nThe remote employee will ensure that company's electronic sensitive data is stored only in approved locations.",
            'offer_it_ack_closing' => 'Your signature below confirms that your remote office setup, computer and internet access are in adherence with the NSG IT policy for remote employees.',
            'offer_default_cc' => '',
            'offer_default_bcc' => '',
            'offer_email_subject' => 'Offer Letter ({{offer_number}}) - {{position}} | {{company_name}}',
            'offer_email_body' => "Hello {{candidate_name}},\n\nPlease review and digitally sign your Offer Letter ({{offer_number}}) for the position of {{position}} starting {{start_date}}.\n\nDirect E-Sign Link:\n{{sign_url}}\n\nA copy of your 4-page Offer Letter PDF is also attached for your records.",
            'offer_signed_email_subject' => 'Re: Offer Letter ({{offer_number}}) - Signed by {{candidate_name}}',
            'offer_signed_email_body' => "Hello Team,\n\n{{candidate_name}} has digitally signed Offer Letter {{offer_number}} ({{position}}) on {{signed_at}}.\n\nPrint Name: {{print_name}}\nVerification Hash: {{signature_hash}}\n\nThe executed 4-page PDF is attached.",
        ];
    }

    /**
     * @param  array<string, string>  $payload
     * @return array{uuid:string,sign_token:string,offer_number:string}
     */
    public function createOfferDocument(int $actorUserId, array $payload): array
    {
        $cfg = $this->settingsService->allSettings();
        $orgPrefix = strtoupper(trim((string) ($cfg['org_prefix'] ?? 'NSG')));

        $existingCount = DB::table('audit_logs')->where('action', 'offer_letter.generated')->count() + 1;
        $offerNumber = sprintf('%s-OFR-%s-%04d', $orgPrefix, now('UTC')->format('Y'), $existingCount);
        $uuid = (string) Str::uuid();
        $signToken = Str::random(40);

        $record = [
            'uuid' => $uuid,
            'sign_token' => $signToken,
            'offer_number' => $offerNumber,
            'actor_user_id' => (string) $actorUserId,
            'candidate_name' => trim($payload['candidate_name']),
            'candidate_address' => OfferLetterFormattingHelper::cleanAddress((string) $payload['candidate_address']),
            'candidate_email' => trim($payload['candidate_email']),
            'candidate_phone' => OfferLetterFormattingHelper::cleanPhone((string) $payload['candidate_phone']),
            'position' => trim($payload['position']),
            'start_date' => OfferLetterFormattingHelper::formatStartDate((string) $payload['start_date']),
            'reporting_to' => trim($payload['reporting_to']),
            'monthly_rate' => OfferLetterFormattingHelper::formatMonthlyRate((string) $payload['monthly_rate']),
            'offer_date' => OfferLetterFormattingHelper::formatOfferHeaderDate((string) $payload['offer_date']),
            'signed_status' => 'pending',
            'signed_at' => '',
            'signed_print_name' => '',
            'signed_date_label' => $this->settingsService->formatDate((string) $payload['offer_date']),
            'signature_type' => '',
            'signature_data' => '',
            'signature_ip' => '',
            'signature_hash' => '',
            'signed_notified_at' => '',
            'signed_notify_error' => '',
            'cc_emails' => trim((string) ($payload['cc_emails'] ?? '')),
            'bcc_emails' => trim((string) ($payload['bcc_emails'] ?? '')),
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

        return [
            'uuid' => $uuid,
            'sign_token' => $signToken,
            'offer_number' => $offerNumber,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function findRecordByUuidOrToken(string $idOrToken): array
    {
        $row = DB::table('audit_logs')
            ->where('action', 'offer_letter.generated')
            ->where(function ($q) use ($idOrToken): void {
                $q->where('uuid', $idOrToken)
                    ->orWhere('new_values', 'like', '%"sign_token":"' . $idOrToken . '"%');
            })
            ->first();

        abort_if($row === null, 404);

        /** @var array<string, mixed> $record */
        $record = is_string($row->new_values) ? (json_decode($row->new_values, true) ?? []) : [];
        if (empty($record['actor_user_id']) && ! empty($row->actor_user_id)) {
            $record['actor_user_id'] = (string) $row->actor_user_id;
        }

        return $record;
    }

    /**
     * @return array{record:array<string,mixed>,already_signed:bool}
     */
    public function recordCandidateSignature(
        string $token,
        string $printName,
        string $signatureType,
        string $signatureData,
        string $ipAddress,
    ): array {
        $record = $this->findRecordByUuidOrToken($token);
        if (($record['signed_status'] ?? 'pending') === 'signed') {
            return ['record' => $record, 'already_signed' => true];
        }

        $signedAtUtc = now('UTC');
        $hash = hash('sha256', ($record['offer_number'] ?? '') . '|' . $printName . '|' . $signedAtUtc->toIso8601String() . '|' . $ipAddress);

        $record['signed_status'] = 'signed';
        $record['signed_at'] = $this->settingsService->formatDateTime($signedAtUtc->toDateTimeString());
        $record['signed_print_name'] = trim($printName);
        $record['signed_date_label'] = $signedAtUtc->format('M-d-Y');
        $record['signature_type'] = $signatureType;
        $record['signature_data'] = $signatureData;
        $record['signature_ip'] = $ipAddress;
        $record['signature_hash'] = $hash;

        DB::table('audit_logs')
            ->where('uuid', $record['uuid'])
            ->where('action', 'offer_letter.generated')
            ->update([
                'new_values' => (string) json_encode($record),
            ]);

        return ['record' => $record, 'already_signed' => false];
    }

    public function markSignedNotificationResult(string $uuid, ?string $errorMessage = null): void
    {
        $record = $this->findRecordByUuidOrToken($uuid);

        if ($errorMessage === null) {
            $record['signed_notified_at'] = now('UTC')->toDateTimeString() . ' UTC';
            $record['signed_notify_error'] = '';
        } else {
            $record['signed_notify_error'] = mb_substr($errorMessage, 0, 500);
        }

        DB::table('audit_logs')
            ->where('uuid', $record['uuid'])
            ->where('action', 'offer_letter.generated')
            ->update([
                'new_values' => (string) json_encode($record),
            ]);
    }

    /**
     * @return array{record:array<string,mixed>,tpl:array<string,mixed>,pdf:\Barryvdh\DomPDF\PDF,filename:string,sign_url:string}
     */
    public function buildPdfBundle(string $uuidOrToken): array
    {
        $record = $this->findRecordByUuidOrToken($uuidOrToken);
        $cfg = array_merge($this->defaultTemplateSettings(), $this->settingsService->allSettings());

        $logoAbsolutePath = '';
        $logoMode = (string) ($cfg['offer_logo_mode'] ?? 'crimson_badge');
        $preferredLogoUrl = '';

        if ($logoMode === 'custom_upload') {
            $preferredLogoUrl = trim((string) ($cfg['offer_logo_url'] ?? '')) ?: trim((string) ($cfg['logo_url'] ?? ''));
        } elseif ($logoMode === 'branding_logo') {
            $preferredLogoUrl = trim((string) ($cfg['logo_url'] ?? ''));
        } elseif (trim((string) ($cfg['offer_logo_url'] ?? '')) !== '') {
            // If an explicit custom offer logo was uploaded, honor it
            $preferredLogoUrl = trim((string) $cfg['offer_logo_url']);
        }

        if ($preferredLogoUrl !== '' && ($cfg['offer_show_logo'] ?? '1') === '1') {
            $rel = ltrim(str_replace('/storage/', '', $preferredLogoUrl), '/');
            $candidates = [
                storage_path('app/public/' . $rel),
                storage_path('app/branding_backup/' . basename($rel)),
                public_path(ltrim($preferredLogoUrl, '/')),
            ];
            foreach ($candidates as $candidate) {
                if (is_file($candidate)) {
                    $logoAbsolutePath = $candidate;
                    break;
                }
            }
        }

        $resolvedLogoSrc = $logoAbsolutePath !== ''
            ? $logoAbsolutePath
            : OfferLetterFormattingHelper::defaultCrimsonBadgeDataUri((string) ($cfg['offer_heading_color'] ?? '#980000'));

        $signUrl = url('/offer/sign/' . ($record['sign_token'] ?? $record['uuid']));

        $offerUuid = (string) ($record['uuid'] ?? $record['sign_token'] ?? '');
        $intakeUrl = '';
        if ($offerUuid !== '' && ($cfg['intake_enabled'] ?? '1') === '1') {
            try {
                $intakeRow = app(OfferOnboardingIntakeService::class)->ensureIntakeForOfferUuid($offerUuid);
                $intakeUrl = url('/offer/intake/' . $intakeRow->intake_token);
            } catch (Throwable $e) {
                Log::warning('Failed to ensure onboarding intake link for offer email', [
                    'uuid' => $offerUuid,
                    'error' => $e->getMessage(),
                ]);
            }
        }

        $cleanAddress = OfferLetterFormattingHelper::cleanAddress((string) ($record['candidate_address'] ?? ''));
        $cleanPhone = OfferLetterFormattingHelper::cleanPhone((string) ($record['candidate_phone'] ?? ''));
        $cleanStartDate = OfferLetterFormattingHelper::formatStartDate((string) ($record['start_date'] ?? ''));
        $cleanMonthlyRate = OfferLetterFormattingHelper::formatMonthlyRate((string) ($record['monthly_rate'] ?? ''));
        $cleanOfferDate = OfferLetterFormattingHelper::formatOfferHeaderDate((string) ($record['offer_date'] ?? ''));
        $cleanSignedDate = OfferLetterFormattingHelper::formatSignatureDate((string) ($record['signed_date_label'] ?? $cleanOfferDate));

        $replacements = [
            '{{candidate_name}}' => (string) ($record['candidate_name'] ?? ''),
            '{{address}}' => $cleanAddress,
            '{{email}}' => (string) ($record['candidate_email'] ?? ''),
            '{{phone}}' => $cleanPhone,
            '{{position}}' => (string) ($record['position'] ?? ''),
            '{{start_date}}' => $cleanStartDate,
            '{{reporting_to}}' => (string) ($record['reporting_to'] ?? ''),
            '{{monthly_rate}}' => $cleanMonthlyRate,
            '{{offer_date}}' => $cleanOfferDate,
            '{{offer_number}}' => (string) ($record['offer_number'] ?? ''),
            '{{company_name}}' => (string) ($cfg['site_title'] ?? 'Noor Staffing Group'),
            '{{sign_url}}' => $signUrl,
        ];

        $render = static fn(string $key): string => strtr((string) ($cfg[$key] ?? ''), $replacements);

        $parseHolidayLines = static function (string $raw): array {
            $out = [];
            foreach (array_filter(array_map('trim', explode("\n", $raw))) as $line) {
                if (str_contains($line, ':')) {
                    [$k, $v] = explode(':', $line, 2);
                    $out[] = ['bold' => trim($k) . ':', 'rest' => ' ' . trim($v)];
                } else {
                    $out[] = ['bold' => '', 'rest' => $line];
                }
            }

            return $out;
        };

        $mapFontCss = static fn(string $key): string => match ($key) {
            'sans' => 'Helvetica, Arial, "DejaVu Sans", sans-serif',
            'mono' => '"Courier New", Courier, "DejaVu Sans Mono", monospace',
            default => '"Times New Roman", Times, serif',
        };

        $criteriaLines = array_values(array_filter(array_map('trim', explode("\n", $render('offer_it_criteria_list')))));
        $standardsLines = array_values(array_filter(array_map('trim', explode("\n", $render('offer_it_standards_list')))));

        $align = in_array($cfg['offer_logo_alignment'] ?? 'center', ['left', 'center', 'right'], true)
            ? (string) $cfg['offer_logo_alignment']
            : 'center';

        $tpl = [
            'site_title' => (string) ($cfg['site_title'] ?? 'Noor Staffing Group'),
            'show_logo' => (string) ($cfg['offer_show_logo'] ?? '1'),
            'logo_path' => $logoAbsolutePath,
            'resolved_logo_src' => $resolvedLogoSrc,
            'logo_alignment' => $align,
            'candidate_address_clean' => $cleanAddress,
            'candidate_phone_clean' => $cleanPhone,
            'offer_date_formatted' => $cleanOfferDate,
            'signed_date_formatted' => $cleanSignedDate,
            'clause_a_parts' => OfferLetterFormattingHelper::splitClauseLabel($render('offer_clause_a_label')),
            'clause_b_parts' => OfferLetterFormattingHelper::splitClauseLabel($render('offer_clause_b_label')),
            'clause_c_parts' => OfferLetterFormattingHelper::splitClauseLabel($render('offer_clause_c_label')),
            'clause_d_parts' => OfferLetterFormattingHelper::splitClauseLabel($render('offer_clause_d_label')),
            'clause_e_parts' => OfferLetterFormattingHelper::splitClauseLabel($render('offer_clause_e_label')),
            'clause_f_parts' => OfferLetterFormattingHelper::splitClauseLabel($render('offer_clause_f_label')),
            'clause_g_parts' => OfferLetterFormattingHelper::splitClauseLabel($render('offer_clause_g_label')),
            'clause_h_parts' => OfferLetterFormattingHelper::splitClauseLabel($render('offer_clause_h_label')),
            'clause_i_parts' => OfferLetterFormattingHelper::splitClauseLabel($render('offer_clause_i_label')),
            'clause_j_parts' => OfferLetterFormattingHelper::splitClauseLabel($render('offer_clause_j_label')),
            'logo_height' => (string) ($cfg['offer_logo_height'] ?? '66'),
            'logo_width' => (string) ($cfg['offer_logo_width'] ?? '205'),
            'heading_color' => (string) ($cfg['offer_heading_color'] ?? '#8b0000'),
            'body_font_css' => $mapFontCss((string) ($cfg['offer_body_font_family'] ?? 'serif')),
            'body_font_size' => (string) ($cfg['offer_body_font_size'] ?? '11.5'),
            'heading_font_css' => $mapFontCss((string) ($cfg['offer_heading_font_family'] ?? 'serif')),
            'heading_font_size' => (string) ($cfg['offer_heading_font_size'] ?? '11.5'),
            'list_font_css' => $mapFontCss((string) ($cfg['offer_list_font_family'] ?? 'serif')),
            'list_font_size' => (string) ($cfg['offer_list_font_size'] ?? '11.5'),
            'signature_font_css' => $mapFontCss((string) ($cfg['offer_signature_font_family'] ?? 'serif')),
            'signature_font_size' => (string) ($cfg['offer_signature_font_size'] ?? '11.5'),
            'confidential_label' => $render('offer_confidential_label'),
            'salutation_prefix' => 'Dear ',
            'salutation_name' => (string) ($record['candidate_name'] ?? ''),
            'intro_p1' => $render('offer_intro_p1'),
            'intro_p2' => $render('offer_intro_p2'),
            'clause_a_label' => $render('offer_clause_a_label'),
            'clause_a_body' => $render('offer_clause_a_body'),
            'clause_a_sub1' => $render('offer_clause_a_sub1'),
            'clause_a_sub2' => $render('offer_clause_a_sub2'),
            'clause_a_sub3' => $render('offer_clause_a_sub3'),
            'clause_b_label' => $render('offer_clause_b_label'),
            'clause_b_body' => $render('offer_clause_b_body'),
            'clause_c_label' => $render('offer_clause_c_label'),
            'clause_c_body' => $render('offer_clause_c_body'),
            'clause_d_label' => $render('offer_clause_d_label'),
            'clause_d_body' => $render('offer_clause_d_body'),
            'clause_e_label' => $render('offer_clause_e_label'),
            'clause_e_body' => $render('offer_clause_e_body'),
            'holidays_heading' => $render('offer_holidays_heading'),
            'holidays_page1' => $parseHolidayLines($render('offer_holidays_page1')),
            'holidays_page2' => $parseHolidayLines($render('offer_holidays_page2')),
            'holidays_extra_pto' => $render('offer_holidays_extra_pto'),
            'clause_e_probation' => $render('offer_clause_e_probation'),
            'clause_e_notice' => $render('offer_clause_e_notice'),
            'clause_f_label' => $render('offer_clause_f_label'),
            'clause_f_body' => $render('offer_clause_f_body'),
            'clause_g_label' => $render('offer_clause_g_label'),
            'clause_g_body' => $render('offer_clause_g_body'),
            'clause_g_sub1' => $render('offer_clause_g_sub1'),
            'clause_h_label' => $render('offer_clause_h_label'),
            'clause_h_body' => $render('offer_clause_h_body'),
            'clause_i_label' => $render('offer_clause_i_label'),
            'clause_i_body' => $render('offer_clause_i_body'),
            'clause_j_label' => $render('offer_clause_j_label'),
            'clause_j_body' => $render('offer_clause_j_body'),
            'clause_j_sub1' => $render('offer_clause_j_sub1'),
            'clause_j_sub2' => $render('offer_clause_j_sub2'),
            'closing_legal' => $render('offer_closing_legal'),
            'closing_welcome' => $render('offer_closing_welcome'),
            'signer_closing' => $render('offer_signer_closing'),
            'signer_name' => $render('offer_signer_name'),
            'signer_title' => $render('offer_signer_title'),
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
        ])->setPaper('letter', 'portrait');

        $safeName = preg_replace('/[^A-Za-z0-9 _-]+/', '', (string) ($record['candidate_name'] ?? 'Candidate')) ?: 'Candidate';
        $filename = "Offer Letter - {$safeName}.pdf";

        return [
            'record' => $record,
            'tpl' => $tpl,
            'pdf' => $pdf,
            'filename' => $filename,
            'sign_url' => $signUrl,
        ];
    }

    /**
     * @param  array<int, UploadedFile>  $uploadedFiles
     */
    public function emailOfferLetter(
        string $uuid,
        ?string $overrideTo = null,
        ?string $ccRaw = null,
        ?string $bccRaw = null,
        ?string $customSubject = null,
        ?string $customBody = null,
        array $uploadedFiles = [],
        bool $isSignedConfirmation = false,
    ): string {
        $bundle = $this->buildPdfBundle($uuid);
        $record = $bundle['record'];

        $cfg = array_merge(
            $this->defaultTemplateSettings(),
            app(RuntimeMailerService::class)->configureFromSettings(),
        );

        $parseEmails = static function (?string $raw): array {
            if ($raw === null || trim($raw) === '') {
                return [];
            }
            $parts = preg_split('/[,;\s]+/', trim($raw)) ?: [];

            return array_values(array_unique(array_filter(
                array_map(static fn(string $e): string => strtolower(trim($e)), $parts),
                static fn(string $e): bool => (bool) filter_var($e, FILTER_VALIDATE_EMAIL),
            )));
        };

        if ($isSignedConfirmation) {
            $signedTo = $parseEmails((string) ($cfg['offer_signed_to_emails'] ?? ''));
            if ($signedTo === []) {
                $signedTo = $parseEmails((string) ($cfg['admin_notification_emails'] ?? ''));
            }
            if ($signedTo === [] && ! empty($record['actor_user_id'])) {
                $actorEmail = DB::table('users')->where('id', (int) $record['actor_user_id'])->value('email');
                $signedTo = $parseEmails(is_string($actorEmail) ? $actorEmail : null);
            }
            if ($signedTo === []) {
                $signedTo = $parseEmails((string) ($cfg['smtp_from_address'] ?? config('mail.from.address')));
            }

            $recipient = $signedTo[0] ?? 'admin@noorstaffing.com';
            $candidateEmail = $parseEmails((string) ($record['candidate_email'] ?? ''));

            $ccList = array_values(array_diff(
                array_unique(array_merge(
                    array_slice($signedTo, 1),
                    $candidateEmail,
                    $parseEmails((string) ($cfg['offer_signed_cc_emails'] ?? '')),
                    $parseEmails((string) ($record['cc_emails'] ?? '')),
                    $parseEmails($ccRaw),
                )),
                [$recipient],
            ));

            $bccList = array_values(array_diff(
                array_unique(array_merge(
                    $parseEmails((string) ($cfg['offer_signed_bcc_emails'] ?? '')),
                    $parseEmails((string) ($record['bcc_emails'] ?? '')),
                    $parseEmails($bccRaw),
                )),
                array_merge([$recipient], $ccList),
            ));
        } else {
            $recipient = strtolower(trim((string) ($overrideTo ?: ($record['candidate_email'] ?? ''))));
            if ($recipient === '' || ! filter_var($recipient, FILTER_VALIDATE_EMAIL)) {
                throw new \RuntimeException('A valid recipient email address is required.');
            }

            $ccList = array_values(array_diff(
                array_unique(array_merge(
                    $parseEmails((string) ($cfg['offer_default_cc'] ?? '')),
                    $parseEmails((string) ($record['cc_emails'] ?? '')),
                    $parseEmails($ccRaw),
                )),
                [$recipient],
            ));

            $bccList = array_values(array_diff(
                array_unique(array_merge(
                    $parseEmails((string) ($cfg['offer_default_bcc'] ?? '')),
                    $parseEmails((string) ($record['bcc_emails'] ?? '')),
                    $parseEmails($bccRaw),
                )),
                array_merge([$recipient], $ccList),
            ));
        }

        $offerUuid = (string) ($record['uuid'] ?? $record['sign_token'] ?? '');
        $intakeUrl = '';
        if ($offerUuid !== '' && ($cfg['intake_enabled'] ?? '1') === '1') {
            try {
                $intakeRow = app(OfferOnboardingIntakeService::class)->ensureIntakeForOfferUuid($offerUuid);
                $intakeUrl = url('/offer/intake/' . $intakeRow->intake_token);
            } catch (Throwable $e) {
                Log::warning('Failed to ensure onboarding intake link for offer email', [
                    'uuid' => $offerUuid,
                    'error' => $e->getMessage(),
                ]);
            }
        }

        $replacements = [            '{{candidate_name}}' => (string) ($record['candidate_name'] ?? ''),
            '{{position}}' => (string) ($record['position'] ?? ''),
            '{{start_date}}' => (string) ($record['start_date'] ?? ''),
            '{{offer_number}}' => (string) ($record['offer_number'] ?? ''),
            '{{monthly_rate}}' => (string) ($record['monthly_rate'] ?? ''),
            '{{company_name}}' => (string) ($cfg['site_title'] ?? 'Noor Staffing Group'),
            '{{sign_url}}' => $bundle['sign_url'],
            '{{intake_url}}' => $intakeUrl,
            '{{signed_at}}' => (string) ($record['signed_at'] ?? ''),
            '{{print_name}}' => (string) ($record['signed_print_name'] ?? ''),
            '{{signature_hash}}' => (string) ($record['signature_hash'] ?? ''),
        ];

        $subjectTpl = $customSubject ?: ($isSignedConfirmation ? $cfg['offer_signed_email_subject'] : $cfg['offer_email_subject']);
        $bodyTpl = $customBody ?: ($isSignedConfirmation ? $cfg['offer_signed_email_body'] : $cfg['offer_email_body']);

        $subject = strtr((string) $subjectTpl, $replacements);
        $body = strtr((string) $bodyTpl, $replacements);
        if (!$isSignedConfirmation && $intakeUrl !== '' && !str_contains($body, $intakeUrl)) {
            $body .= "\n\nOnboarding Intake & Document Upload Link:\n" . $intakeUrl;
        }

        $body = app(\App\Domains\Administration\Services\EmailTemplateService::class)->appendSignature($body, $cfg);

        $extras = [];
        foreach ($uploadedFiles as $file) {
            if ($file instanceof UploadedFile && $file->isValid()) {
                $bytes = file_get_contents($file->getRealPath());
                if ($bytes !== false) {
                    $extras[] = [
                        'name' => $file->getClientOriginalName(),
                        'mime' => $file->getMimeType() ?: 'application/octet-stream',
                        'bytes' => $bytes,
                    ];
                }
            }
        }

        Mail::to($recipient)->send(new OfferLetterMail(
            subjectLine: $subject,
            bodyText: $body,
            pdfBytes: $bundle['pdf']->output(),
            pdfFilename: $bundle['filename'],
            ccEmails: $ccList,
            bccEmails: $bccList,
            extraAttachments: $extras,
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
