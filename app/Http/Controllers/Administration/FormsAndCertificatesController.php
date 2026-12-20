<?php

declare(strict_types=1);

namespace App\Http\Controllers\Administration;

use App\Domains\Administration\Services\ScopeAuthorizationService;
use App\Domains\Administration\Services\SystemSettingsService;
use App\Domains\Identity\Models\User;
use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;

class FormsAndCertificatesController extends Controller
{
    public function __construct(
        private readonly ScopeAuthorizationService $scopeService,
        private readonly SystemSettingsService $settingsService,
    ) {}

    public function updatePayslipTemplate(Request $request): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $this->scopeService->authorizePermission($user, 'audit.view');

        $validated = $request->validate([
            'payslip_show_logo' => ['required', 'in:0,1'],
            'payslip_heading_color' => ['required', 'string', 'max:20'],
            'payslip_table_header_bg' => ['required', 'string', 'max:20'],
            'payslip_logo_height' => ['required', 'integer', 'min:20', 'max:160'],
            'payslip_logo_width' => ['required', 'integer', 'min:40', 'max:400'],
            'payslip_company_address' => ['required', 'string', 'max:500'],
            'payslip_statement_title' => ['required', 'string', 'max:180'],
            'payslip_rate_label' => ['required', 'string', 'max:80'],
            'payslip_disclaimer_code' => ['nullable', 'string', 'max:40'],
            'payslip_footer_note' => ['required', 'string', 'max:300'],
            'payslip_email_subject' => ['required', 'string', 'max:200'],
            'payslip_email_body' => ['required', 'string', 'max:2000'],
            'payslip_auto_email_on_publish' => ['required', 'in:0,1'],
        ]);

        $pairs = [
            'payslip_show_logo' => $validated['payslip_show_logo'],
            'payslip_heading_color' => $validated['payslip_heading_color'],
            'payslip_table_header_bg' => $validated['payslip_table_header_bg'],
            'payslip_logo_height' => (string) $validated['payslip_logo_height'],
            'payslip_logo_width' => (string) $validated['payslip_logo_width'],
            'payslip_company_address' => $validated['payslip_company_address'],
            'payslip_statement_title' => $validated['payslip_statement_title'],
            'payslip_rate_label' => $validated['payslip_rate_label'],
            'payslip_disclaimer_code' => $validated['payslip_disclaimer_code'] ?? '[E&OE]',
            'payslip_footer_note' => $validated['payslip_footer_note'],
            'payslip_email_subject' => $validated['payslip_email_subject'],
            'payslip_email_body' => $validated['payslip_email_body'],
            'payslip_auto_email_on_publish' => $validated['payslip_auto_email_on_publish'],
        ];

        $this->settingsService->upsertMany('forms_templates', $pairs);

        return redirect()->back()->with('success', 'Monthly Payslip / Consulting Fee Statement template & email settings saved.');
    }

    public function updateOfferLetterTemplate(Request $request): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $this->scopeService->authorizePermission($user, 'audit.view');

        $validated = $request->validate([
            'offer_show_logo' => ['required', 'in:0,1'],
            'offer_logo_mode' => ['nullable', 'in:auto,branding_logo,custom_upload'],
            'offer_logo_alignment' => ['required', 'in:left,center,right'],
            'offer_heading_color' => ['required', 'string', 'max:20'],
            'offer_logo_height' => ['required', 'integer', 'min:20', 'max:220'],
            'offer_logo_width' => ['required', 'integer', 'min:40', 'max:480'],
            'offer_logo_image' => ['nullable', 'image', 'max:4096'],
            'remove_offer_logo' => ['nullable', 'boolean'],
            'offer_body_font_family' => ['required', 'in:serif,sans,mono'],
            'offer_body_font_size' => ['required', 'numeric', 'min:8', 'max:16'],
            'offer_heading_font_family' => ['required', 'in:serif,sans,mono'],
            'offer_heading_font_size' => ['required', 'numeric', 'min:9', 'max:20'],
            'offer_list_font_family' => ['required', 'in:serif,sans,mono'],
            'offer_list_font_size' => ['required', 'numeric', 'min:8', 'max:16'],
            'offer_signature_font_family' => ['required', 'in:serif,sans,mono'],
            'offer_signature_font_size' => ['required', 'numeric', 'min:8', 'max:16'],
            'offer_confidential_label' => ['nullable', 'string', 'max:120'],
            'offer_salutation' => ['required', 'string', 'max:180'],
            'offer_intro_p1' => ['required', 'string', 'max:1000'],
            'offer_intro_p2' => ['required', 'string', 'max:1000'],
            'offer_clause_a_label' => ['required', 'string', 'max:120'],
            'offer_clause_a_body' => ['required', 'string', 'max:1500'],
            'offer_clause_a_sub1' => ['required', 'string', 'max:1500'],
            'offer_clause_a_sub2' => ['required', 'string', 'max:1500'],
            'offer_clause_a_sub3' => ['required', 'string', 'max:1500'],
            'offer_clause_b_label' => ['required', 'string', 'max:120'],
            'offer_clause_b_body' => ['required', 'string', 'max:2000'],
            'offer_clause_c_label' => ['required', 'string', 'max:120'],
            'offer_clause_c_body' => ['required', 'string', 'max:1500'],
            'offer_clause_d_label' => ['required', 'string', 'max:120'],
            'offer_clause_d_body' => ['required', 'string', 'max:1500'],
            'offer_clause_e_label' => ['required', 'string', 'max:120'],
            'offer_clause_e_body' => ['required', 'string', 'max:1500'],
            'offer_holidays_heading' => ['required', 'string', 'max:180'],
            'offer_holidays_page1' => ['required', 'string', 'max:1000'],
            'offer_holidays_page2' => ['required', 'string', 'max:3000'],
            'offer_holidays_extra_pto' => ['required', 'string', 'max:500'],
            'offer_clause_e_probation' => ['required', 'string', 'max:1500'],
            'offer_clause_e_notice' => ['required', 'string', 'max:2000'],
            'offer_clause_f_label' => ['required', 'string', 'max:120'],
            'offer_clause_f_body' => ['required', 'string', 'max:2000'],
            'offer_clause_g_label' => ['required', 'string', 'max:120'],
            'offer_clause_g_body' => ['required', 'string', 'max:2000'],
            'offer_clause_g_sub1' => ['required', 'string', 'max:1500'],
            'offer_clause_h_label' => ['required', 'string', 'max:120'],
            'offer_clause_h_body' => ['required', 'string', 'max:2500'],
            'offer_clause_i_label' => ['required', 'string', 'max:120'],
            'offer_clause_i_body' => ['required', 'string', 'max:1500'],
            'offer_clause_j_label' => ['required', 'string', 'max:120'],
            'offer_clause_j_body' => ['required', 'string', 'max:1000'],
            'offer_clause_j_sub1' => ['required', 'string', 'max:1500'],
            'offer_clause_j_sub2' => ['required', 'string', 'max:1500'],
            'offer_closing_legal' => ['required', 'string', 'max:2500'],
            'offer_closing_welcome' => ['required', 'string', 'max:300'],
            'offer_signer_closing' => ['required', 'string', 'max:120'],
            'offer_signer_name' => ['required', 'string', 'max:150'],
            'offer_signer_title' => ['required', 'string', 'max:150'],
            'offer_it_title' => ['required', 'string', 'max:250'],
            'offer_it_intro' => ['required', 'string', 'max:1500'],
            'offer_it_criteria_intro' => ['required', 'string', 'max:500'],
            'offer_it_criteria_list' => ['required', 'string', 'max:2500'],
            'offer_it_standards_intro' => ['required', 'string', 'max:500'],
            'offer_it_standards_list' => ['required', 'string', 'max:3500'],
            'offer_it_ack_closing' => ['required', 'string', 'max:1000'],
            'offer_default_cc' => ['nullable', 'string', 'max:500'],
            'offer_default_bcc' => ['nullable', 'string', 'max:500'],
            'intake_enabled' => ['nullable', 'in:0,1'],
            'intake_max_upload_kb' => ['nullable', 'integer', 'min:256', 'max:2048'],
            'intake_require_checkbook' => ['nullable', 'in:0,1'],
            'intake_reviewer_emails' => ['nullable', 'string', 'max:1000'],
            'intake_custom_fields_json' => ['nullable', 'string', 'max:8000'],
            'offer_email_subject' => ['required', 'string', 'max:220'],
            'offer_email_body' => ['required', 'string', 'max:2500'],
            'offer_signed_email_subject' => ['required', 'string', 'max:220'],
            'offer_signed_email_body' => ['required', 'string', 'max:2500'],
        ]);

        $skipKeys = ['offer_logo_image', 'remove_offer_logo'];
        $pairs = [];
        foreach ($validated as $k => $v) {
            if (in_array($k, $skipKeys, true)) {
                continue;
            }
            $pairs[$k] = (string) ($v ?? '');
        }
        $pairs['offer_logo_mode'] = (string) ($validated['offer_logo_mode'] ?? 'auto');

        if (! empty($validated['remove_offer_logo'])) {
            $pairs['offer_logo_url'] = '';
            $pairs['offer_logo_mode'] = 'branding_logo';
        }

        $offerLogo = $request->file('offer_logo_image');
        if ($offerLogo instanceof UploadedFile) {
            $ext = strtolower($offerLogo->getClientOriginalExtension() ?: 'png');
            $filename = 'offer-logo-' . Str::random(8) . '.' . $ext;
            $offerLogo->storeAs('branding', $filename, 'public');

            // Persist a backup copy so wipe/restore preserves the offer logo too
            $backupDir = storage_path('app/branding_backup');
            File::ensureDirectoryExists($backupDir);
            $storedPath = storage_path('app/public/branding/' . $filename);
            if (is_file($storedPath)) {
                @copy($storedPath, $backupDir . '/' . $filename);
            }

            $pairs['offer_logo_url'] = '/storage/branding/' . $filename;
            $pairs['offer_logo_mode'] = 'custom_upload';
        }

        $this->settingsService->upsertMany('forms_templates', $pairs);

        return redirect()->back()->with('success', '4-Page Offer Letter logo, typography, alignment, Remote IT Policy & email templates saved.');
    }
}
