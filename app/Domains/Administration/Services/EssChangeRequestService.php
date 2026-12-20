<?php

declare(strict_types=1);

namespace App\Domains\Administration\Services;

use App\Domains\Identity\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Throwable;

class EssChangeRequestService
{
    public function __construct(
        private readonly SystemSettingsService $settingsService,
        private readonly RuntimeMailerService $mailerService,
    ) {}

    public function requiresApproval(string $category): bool
    {
        $cfg = $this->settingsService->allSettings();

        return match ($category) {
            'bank' => ($cfg['ess_require_approval_bank'] ?? '1') === '1',
            'emergency' => ($cfg['ess_require_approval_emergency'] ?? '1') === '1',
            default => ($cfg['ess_require_approval_profile'] ?? '1') === '1',
        };
    }

    /**
     * @param  array<string, mixed>  $payload
     * @param  array<string, string>  $displayFields
     */
    public function submitRequest(
        User $actor,
        object $employment,
        string $category,
        string $actionType,
        string $summary,
        array $payload,
        array $displayFields = [],
    ): string {
        $now = now('UTC');
        $uuid = (string) Str::uuid();
        $manager = $this->resolveManager($employment);

        DB::table('ess_change_requests')->insert([
            'uuid' => $uuid,
            'employment_id' => (int) $employment->id,
            'requested_by_user_id' => $actor->id,
            'manager_user_id' => $manager['user_id'] ?? null,
            'category' => $category,
            'action_type' => $actionType,
            'summary' => $summary,
            'payload_json' => (string) json_encode($payload),
            'status' => 'pending',
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        $this->sendApprovalEmail($actor, $employment, $category, $summary, $displayFields, $manager['email'] ?? null);

        return $uuid;
    }

    /**
     * @return array{user_id:int|null,email:string|null}
     */
    private function resolveManager(object $employment): array
    {
        try {
            $managerEmpId = DB::table('employee_assignments')
                ->where('employment_id', (int) $employment->id)
                ->where('is_primary', true)
                ->whereNull('effective_to')
                ->value('manager_employment_id');

            if (! $managerEmpId) {
                return ['user_id' => null, 'email' => null];
            }

            $personId = DB::table('employments')->where('id', (int) $managerEmpId)->value('person_id');
            if (! $personId) {
                return ['user_id' => null, 'email' => null];
            }

            $user = DB::table('users')->where('person_id', (int) $personId)->first(['id', 'email']);

            return [
                'user_id' => $user ? (int) $user->id : null,
                'email' => $user ? (string) $user->email : null,
            ];
        } catch (Throwable) {
            return ['user_id' => null, 'email' => null];
        }
    }

    /**
     * @param  array<string, string>  $displayFields
     */
    private function sendApprovalEmail(
        User $actor,
        object $employment,
        string $category,
        string $summary,
        array $displayFields,
        ?string $managerEmail,
    ): void {
        $cfg = $this->settingsService->allSettings();
        $recipients = array_values(array_unique(array_filter(
            array_map('trim', preg_split('/[,;\s]+/', (string) ($cfg['admin_notification_emails'] ?? '')) ?: []),
            static fn(string $e): bool => $e !== '' && filter_var($e, FILTER_VALIDATE_EMAIL) !== false
        )));

        if (($cfg['ess_notify_manager_on_change'] ?? '1') === '1' && $managerEmail && filter_var($managerEmail, FILTER_VALIDATE_EMAIL)) {
            $recipients[] = $managerEmail;
        }
        $recipients = array_values(array_unique($recipients));

        if ($recipients === []) {
            return;
        }

        try {
            $this->mailerService->configureFromSettings();
            $person = DB::table('persons')->where('id', (int) $employment->person_id)->first();
            $fullName = trim(((string) ($person->first_name ?? '')) . ' ' . ((string) ($person->last_name ?? ''))) ?: $actor->name;
            $empNumber = (string) ($employment->employee_number ?? 'N/A');
            $prefix = trim((string) ($cfg['admin_alert_subject_prefix'] ?? '[HRMS Approval Required]'));
            $subject = "{$prefix} [PENDING APPROVAL] {$summary} — {$fullName} ({$empNumber})";

            $detailLines = [];
            foreach ($displayFields as $k => $v) {
                if (trim((string) $v) !== '') {
                    $detailLines[] = " - {$k}: {$v}";
                }
            }
            $rendered = app(EmailTemplateService::class)->render('ess_approval_request', [
                'prefix' => $prefix,
                'category' => strtoupper($category),
                'summary' => $summary,
                'employee_name' => $fullName,
                'employee_number' => $empNumber,
                'details_block' => $detailLines !== [] ? implode("\n", $detailLines) . "\n" : '',
                'portal_url' => url('/ess'),
            ], true);
            $subject = $rendered['subject'] !== '' ? $rendered['subject'] : $subject;

            Mail::mailer('smtp')->raw($rendered['body'], static function ($msg) use ($recipients, $subject): void {
                $msg->to($recipients)->subject($subject);
            });
        } catch (Throwable) {
            // Never block submission if SMTP is temporarily unreachable
        }
    }
}