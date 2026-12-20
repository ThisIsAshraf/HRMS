<?php

declare(strict_types=1);

namespace App\Domains\Administration\Services;

class EmailTemplateService
{
    public function __construct(
        private readonly SystemSettingsService $settingsService,
    ) {}

    /**
     * @return array<string, array{key:string,label:string,audience:string,placeholders:array<int,string>,subject:string,body:string}>
     */
    public function definitions(): array
    {
        return [
            'intake_ready_for_review' => [
                'key' => 'intake_ready_for_review',
                'label' => 'Onboarding Intake Ready for Review',
                'audience' => 'HR / Admin Reviewers',
                'placeholders' => ['{{candidate_name}}', '{{offer_number}}', '{{review_url}}'],
                'subject' => 'Onboarding Intake Ready for Review: {{offer_number}}',
                'body' => "Candidate {{candidate_name}} submitted onboarding details, ID/checkbook uploads, and banking info for Offer {{offer_number}}.\n\nReview in HRMS: {{review_url}}",
            ],
            'intake_approved' => [
                'key' => 'intake_approved',
                'label' => 'Onboarding Approved — Welcome Email',
                'audience' => 'Employee',
                'placeholders' => ['{{candidate_name}}', '{{offer_number}}', '{{employee_number}}', '{{login_url}}'],
                'subject' => 'Onboarding Approved — Welcome to the Team ({{offer_number}})',
                'body' => "Hello {{candidate_name}},\n\nYour pre-employment onboarding details, ID/checkbook documents, and banking information for Offer {{offer_number}} have been approved by HR.\n\nEmployee ID: {{employee_number}}\nHRMS Portal Login: {{login_url}}\n\nWelcome aboard!",
            ],
            'intake_changes_requested' => [
                'key' => 'intake_changes_requested',
                'label' => 'Onboarding Corrections Requested',
                'audience' => 'Candidate',
                'placeholders' => ['{{candidate_name}}', '{{offer_number}}', '{{hr_remarks}}', '{{intake_url}}'],
                'subject' => 'Action Required: Onboarding Corrections ({{offer_number}})',
                'body' => "Hello {{candidate_name}},\n\nHR/Admin reviewed your onboarding submission for Offer {{offer_number}} and requested corrections:\n\n{{hr_remarks}}\n\nPlease update your details and re-upload required documents here:\n{{intake_url}}",
            ],
            'ess_employee_update' => [
                'key' => 'ess_employee_update',
                'label' => 'ESS Employee / Bank Details Update Alert',
                'audience' => 'HR / Admin Team',
                'placeholders' => ['{{prefix}}', '{{priority_tag}}', '{{summary_title}}', '{{employee_name}}', '{{employee_number}}', '{{account_email}}', '{{timestamp}}', '{{details_block}}', '{{profile_url}}'],
                'subject' => '{{prefix}}{{priority_tag}} {{summary_title}} — {{employee_name}} ({{employee_number}})',
                'body' => "Hello HR / Admin Team,\n\nAn employee has updated their record from the Employee Self-Service (ESS) Portal:\n\nEmployee Name : {{employee_name}}\nEmployee ID   : {{employee_number}}\nAccount Email : {{account_email}}\nUpdate Type   : {{summary_title}}\nUpdated At    : {{timestamp}}\n\nUpdated Details:\n{{details_block}}\n\nReview Full Profile in Admin Panel: {{profile_url}}",
            ],
            'ess_approval_request' => [
                'key' => 'ess_approval_request',
                'label' => 'ESS Change Approval Request Alert',
                'audience' => 'Manager / HR Admin',
                'placeholders' => ['{{prefix}}', '{{category}}', '{{summary}}', '{{employee_name}}', '{{employee_number}}', '{{details_block}}', '{{portal_url}}'],
                'subject' => '{{prefix}} [PENDING APPROVAL] {{summary}} — {{employee_name}} ({{employee_number}})',
                'body' => "Hello Manager / HR Admin,\n\n{{employee_name}} ({{employee_number}}) submitted an ESS change request that requires your approval before it takes effect:\n\nCategory : {{category}}\nAction   : {{summary}}\n\n{{details_block}}\nReview & Approve in Portal: {{portal_url}}",
            ],
        ];
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function allTemplates(): array
    {
        $cfg = $this->settingsService->allSettings();
        $list = [];

        foreach ($this->definitions() as $key => $def) {
            $savedSub = trim((string) ($cfg["email_tpl_{$key}_subject"] ?? ''));
            $savedBody = trim((string) ($cfg["email_tpl_{$key}_body"] ?? ''));

            $list[] = [
                'key' => $key,
                'label' => $def['label'],
                'audience' => $def['audience'],
                'placeholders' => $def['placeholders'],
                'subject' => $savedSub !== '' ? $savedSub : $def['subject'],
                'body' => $savedBody !== '' ? $savedBody : $def['body'],
                'default_subject' => $def['subject'],
                'default_body' => $def['body'],
            ];
        }

        return $list;
    }

    /**
     * @param  array<string, string>  $vars
     * @return array{subject:string,body:string}
     */
    public function render(string $key, array $vars, bool $includeSignature = true): array
    {
        $defs = $this->definitions();
        $def = $defs[$key] ?? ['subject' => '', 'body' => ''];
        $cfg = $this->settingsService->allSettings();

        $subject = trim((string) ($cfg["email_tpl_{$key}_subject"] ?? '')) ?: $def['subject'];
        $body = trim((string) ($cfg["email_tpl_{$key}_body"] ?? '')) ?: $def['body'];

        foreach ($vars as $k => $v) {
            $token = str_starts_with($k, '{{') ? $k : '{{' . $k . '}}';
            $subject = str_replace($token, $v, $subject);
            $body = str_replace($token, $v, $body);
        }

        $finalBody = $includeSignature ? $this->appendSignature($body, $cfg) : $body;

        return [
            'subject' => trim($subject),
            'body' => $finalBody,
        ];
    }

    /**
     * @param  array<string, string>|null  $cfg
     */
    public function signatureEnabled(?array $cfg = null): bool
    {
        $settings = $cfg ?? $this->settingsService->allSettings();
        $raw = strtolower(trim((string) ($settings['email_signature_enabled'] ?? '1')));

        return ! in_array($raw, ['0', 'false', 'off', 'no'], true);
    }

    /**
     * @param  array<string, string>|null  $cfg
     */
    public function renderSignatureText(?array $cfg = null): string
    {
        $settings = $cfg ?? $this->settingsService->allSettings();
        if (! $this->signatureEnabled($settings)) {
            return '';
        }

        $closing = trim((string) ($settings['email_signature_closing'] ?? ''));
        $name = trim((string) ($settings['email_signature_name'] ?? ''));
        $title = trim((string) ($settings['email_signature_title'] ?? ''));
        $company = trim((string) ($settings['email_signature_company'] ?? ''));
        $email = trim((string) ($settings['email_signature_email'] ?? ''));
        $phone = trim((string) ($settings['email_signature_phone'] ?? ''));
        $footer = trim((string) ($settings['email_signature_footer'] ?? ''));

        $lines = ['--'];
        if ($closing !== '') {
            $lines[] = $closing;
        }
        $identity = implode(' | ', array_values(array_filter([$name, $title], static fn(string $v): bool => $v !== '')));
        if ($identity !== '') {
            $lines[] = $identity;
        }
        if ($company !== '') {
            $lines[] = $company;
        }
        $contact = implode(' | ', array_values(array_filter([
            $email !== '' ? "Email: {$email}" : '',
            $phone !== '' ? "Direct Line: {$phone}" : '',
        ], static fn(string $v): bool => $v !== '')));
        if ($contact !== '') {
            $lines[] = $contact;
        }
        if ($footer !== '') {
            $lines[] = $footer;
        }

        return count($lines) <= 1 ? '' : "\n\n" . implode("\n", $lines);
    }

    /**
     * @param  array<string, string>|null  $cfg
     */
    public function appendSignature(string $body, ?array $cfg = null): string
    {
        $sig = $this->renderSignatureText($cfg);
        if ($sig === '') {
            return $body;
        }
        $marker = trim($sig);
        if ($marker !== '' && str_contains($body, $marker)) {
            return $body;
        }

        return rtrim($body) . $sig;
    }

    /**
     * @param  array<string, array{subject?:string,body?:string}>  $templates
     */
    public function saveTemplates(array $templates, int $actorUserId): void
    {
        $defs = $this->definitions();
        $pairs = [];

        foreach ($defs as $key => $def) {
            if (! isset($templates[$key]) || ! is_array($templates[$key])) {
                continue;
            }
            $pairs["email_tpl_{$key}_subject"] = trim((string) ($templates[$key]['subject'] ?? $def['subject']));
            $pairs["email_tpl_{$key}_body"] = trim((string) ($templates[$key]['body'] ?? $def['body']));
        }

        if ($pairs !== []) {
            $this->settingsService->setMany($pairs, $actorUserId);
        }
    }
}
