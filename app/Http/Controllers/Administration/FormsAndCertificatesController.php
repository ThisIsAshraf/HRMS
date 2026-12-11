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
}
