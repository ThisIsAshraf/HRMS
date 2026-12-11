<?php

declare(strict_types=1);

namespace App\Http\Controllers\Administration;

use App\Domains\Administration\Services\ScopeAuthorizationService;
use App\Domains\Administration\Services\SystemSettingsService;
use App\Domains\Identity\Models\User;
use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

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
            'offer_heading_color' => ['required', 'string', 'max:20'],
            'offer_logo_height' => ['required', 'integer', 'min:20', 'max:160'],
            'offer_logo_width' => ['required', 'integer', 'min:40', 'max:400'],
            'offer_confidential_label' => ['nullable', 'string', 'max:120'],
            'offer_salutation' => ['required', 'string', 'max:180'],
            'offer_intro_p1' => ['required', 'string', 'max:1000'],
            'offer_intro_p2' => ['required', 'string', 'max:1000'],
            'offer_clause_a' => ['required', 'string', 'max:3000'],
            'offer_clause_b' => ['required', 'string', 'max:2000'],
            'offer_clause_c' => ['required', 'string', 'max:1500'],
            'offer_clause_d' => ['required', 'string', 'max:1500'],
            'offer_clause_e_intro' => ['required', 'string', 'max:1500'],
            'offer_holidays_heading' => ['required', 'string', 'max:180'],
            'offer_holidays_list' => ['required', 'string', 'max:3000'],
            'offer_clause_e_outro' => ['required', 'string', 'max:3000'],
            'offer_clause_f' => ['required', 'string', 'max:2000'],
            'offer_clause_g' => ['required', 'string', 'max:2500'],
            'offer_clause_h' => ['required', 'string', 'max:2500'],
            'offer_clause_i' => ['required', 'string', 'max:1500'],
            'offer_clause_j' => ['required', 'string', 'max:2500'],
            'offer_closing_legal' => ['required', 'string', 'max:2500'],
            'offer_closing_welcome' => ['required', 'string', 'max:300'],
            'offer_signer_closing' => ['required', 'string', 'max:120'],
            'offer_signer_name' => ['required', 'string', 'max:200'],
            'offer_it_title' => ['required', 'string', 'max:250'],
            'offer_it_intro' => ['required', 'string', 'max:1500'],
            'offer_it_criteria_intro' => ['required', 'string', 'max:500'],
            'offer_it_criteria_list' => ['required', 'string', 'max:2500'],
            'offer_it_standards_intro' => ['required', 'string', 'max:500'],
            'offer_it_standards_list' => ['required', 'string', 'max:3500'],
            'offer_it_ack_closing' => ['required', 'string', 'max:1000'],
            'offer_email_subject' => ['required', 'string', 'max:220'],
            'offer_email_body' => ['required', 'string', 'max:2500'],
        ]);

        $pairs = [];
        foreach ($validated as $k => $v) {
            $pairs[$k] = (string) ($v ?? '');
        }

        $this->settingsService->upsertMany('forms_templates', $pairs);

        return redirect()->back()->with('success', '4-Page Employment Offer Letter & Remote IT Policy template saved.');
    }
}
