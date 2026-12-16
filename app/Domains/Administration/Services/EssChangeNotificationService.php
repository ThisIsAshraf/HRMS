<?php

declare(strict_types=1);

namespace App\Domains\Administration\Services;

use App\Domains\Identity\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Throwable;

class EssChangeNotificationService
{
    public function __construct(
        private readonly SystemSettingsService $settingsService,
        private readonly RuntimeMailerService $mailerService,
    ) {}

    /**
     * Record an employee self-service profile/bank/emergency change in audit logs
     * and email configured Admin/HR recipients when enabled in Site Settings.
     *
     * @param  'bank'|'emergency'|'profile'  $category
     * @param  array<string, string>  $changedFields
     */
    public function notifyChange(
        User $actor,
        object $employment,
        string $category,
        string $summaryTitle,
        array $changedFields = [],
    ): void {
        $now = now('UTC');

        $person = DB::table('persons')->where('id', (int) $employment->person_id)->first();
        $fullName = trim(((string) ($person->first_name ?? '')) . ' ' . ((string) ($person->last_name ?? ''))) ?: $actor->name;
        $empNumber = (string) ($employment->employee_number ?? 'N/A');
        $empUuid = (string) ($employment->uuid ?? '');

        // 1. Always record in immutable audit_logs so Admin sees every ESS change
        try {
            DB::table('audit_logs')->insert([
                'uuid' => (string) Str::uuid(),
                'actor_user_id' => $actor->id,
                'legal_entity_id' => (int) ($employment->legal_entity_id ?? 0) ?: null,
                'action' => "ess.{$category}.updated",
                'auditable_type' => 'employment',
                'auditable_id' => (int) $employment->id,
                'new_values' => (string) json_encode([
                    'employee_number' => $empNumber,
                    'employee_name' => $fullName,
                    'summary' => $summaryTitle,
                    'fields' => $changedFields,
                ]),
                'occurred_at' => $now,
            ]);
        } catch (Throwable) {
            // Never block employee self-service save if audit insert fails
        }

        // 2. Check Admin Notification settings
        $cfg = $this->settingsService->allSettings();

        $enabled = match ($category) {
            'bank' => ($cfg['notify_admin_on_bank_change'] ?? '1') === '1',
            'emergency' => ($cfg['notify_admin_on_emergency_change'] ?? '1') === '1',
            default => ($cfg['notify_admin_on_profile_change'] ?? '1') === '1',
        };

        if (! $enabled) {
            return;
        }

        $rawRecipients = (string) ($cfg['admin_notification_emails'] ?? '');
        $recipients = array_values(array_unique(array_filter(
            array_map('trim', preg_split('/[,;\s]+/', $rawRecipients) ?: []),
            static fn(string $email): bool => $email !== '' && filter_var($email, FILTER_VALIDATE_EMAIL) !== false
        )));

        if ($recipients === []) {
            return;
        }

        try {
            $this->mailerService->configureFromSettings();

            $prefix = trim((string) ($cfg['admin_alert_subject_prefix'] ?? '[HRMS Employee Update]'));
            $priorityTag = $category === 'bank' ? ' [BANK DETAILS CHANGED]' : ($category === 'emergency' ? ' [EMERGENCY CONTACT UPDATED]' : '');
            $subject = trim("{$prefix}{$priorityTag} {$summaryTitle} — {$fullName} ({$empNumber})");

            $profileUrl = $empUuid !== '' ? url("/employees/{$empUuid}") : url('/employees');
            $timestamp = $this->settingsService->formatDateTime($now->toDateTimeString(), (int) ($employment->legal_entity_id ?? 0) ?: null);

            $lines = [
                "Hello HR / Admin Team,",
                "",
                "An employee has updated their record from the Employee Self-Service (ESS) Portal:",
                "",
                "Employee Name : {$fullName}",
                "Employee ID   : {$empNumber}",
                "Account Email : {$actor->email}",
                "Update Type   : {$summaryTitle}",
                "Updated At    : {$timestamp}",
            ];

            if ($changedFields !== []) {
                $lines[] = "";
                $lines[] = "Updated Details:";
                foreach ($changedFields as $label => $value) {
                    if (trim((string) $value) !== '') {
                        $lines[] = " - {$label}: {$value}";
                    }
                }
            }

            $lines[] = "";
            $lines[] = "Review Full Profile in Admin Panel: {$profileUrl}";

            if (($cfg['email_signature_enabled'] ?? '1') === '1') {
                $lines[] = "";
                $lines[] = "--";
                $lines[] = trim((string) ($cfg['email_signature_name'] ?? 'HR Operations Desk')) . ' | ' . trim((string) ($cfg['email_signature_company'] ?? 'NOOR STAFFING GROUP'));
            }

            $body = implode("\n", $lines);

            Mail::mailer('smtp')->raw($body, static function ($msg) use ($recipients, $subject): void {
                $msg->to($recipients)->subject($subject);
            });
        } catch (Throwable) {
            // Do not break ESS form submission if SMTP server is temporarily unreachable
        }
    }
}
