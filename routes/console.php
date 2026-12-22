<?php

declare(strict_types=1);

use App\Domains\Administration\Services\MilestoneAlertService;
use App\Domains\Administration\Services\SystemBackupService;
use App\Domains\Administration\Services\SystemSettingsService;
use App\Domains\EmployeeCore\Services\EmployeeEntityReconciliationService;
use App\Domains\Identity\Services\PortablePasswordService;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Artisan::command('hrms:backup-scheduled', function (SystemBackupService $backupService, SystemSettingsService $settingsService): void {
    $cfg = $settingsService->allSettings();
    $freq = (string) ($cfg['backup_frequency'] ?? 'daily');
    $targetHour = substr((string) ($cfg['backup_hour'] ?? '02:00'), 0, 2);
    $now = now('UTC');

    $shouldRun = match ($freq) {
        'hourly' => true,
        'weekly' => $now->isSunday() && $now->format('H') === $targetHour,
        default => $now->format('H') === $targetHour,
    };

    if (! $shouldRun) {
        $this->info("Skipping scheduled backup (frequency={$freq}, target_hour={$targetHour} UTC, current={$now->format('H')} UTC).");

        return;
    }

    $label = $backupService->generateDefaultBackupLabel('hrms_backup');
    $meta = $backupService->createSnapshot($label, null);
    $pruned = $backupService->pruneExpiredSnapshots();

    $this->info("Scheduled backup '{$meta['label']}' created ({$meta['tables']} tables, {$meta['rows']} rows). Pruned: {$pruned}.");
})->purpose('Run automated HRMS database & attachment snapshot according to Admin Site Settings');

Artisan::command('hrms:send-milestone-alerts {--force : Ignore send hour and daily deduplication}', function (MilestoneAlertService $alertService): void {
    $force = (bool) $this->option('force');
    $s = $alertService->settings();
    $targetHour = substr((string) ($s['milestone_send_hour'] ?? '08:00'), 0, 2);
    $now = now('UTC');

    if (! $force && $now->format('H') !== $targetHour) {
        $this->info("Skipping milestone alerts (target_hour={$targetHour} UTC, current={$now->format('H')} UTC).");

        return;
    }

    $result = $alertService->dispatchDigestEmail(null, $force, null);
    $this->info("[{$result['status']}] {$result['message']}");
})->purpose('Send upcoming Work Anniversary, Birthday, Probation & Contract expiry email alerts to configured HR / Global Admin recipients');

Artisan::command('hrms:reconcile-bd-employees {--dry-run : Preview counts without writing changes} {--emp=* : Optional specific non-manager employee_number(s) to move to LE-NSG-BD}', function (EmployeeEntityReconciliationService $reconcileService): void {
    $dryRun = (bool) $this->option('dry-run');
    /** @var array<int, string> $empNumbers */
    $empNumbers = (array) $this->option('emp');

    $stats = $reconcileService->reconcileBangladeshEmployeesOnly($dryRun, $empNumbers, null);

    $this->info(($dryRun ? '[DRY RUN] ' : '') . 'Bangladesh Employees-Only Reconciliation Summary (Managers Excluded):');
    foreach ($stats as $key => $val) {
        $this->line(sprintf('  %-40s : %d', $key, $val));
    }
})->purpose('Reconcile non-manager Bangladesh (LE-NSG-BD) employees across assignments, departments, positions, scopes, numbers, and timezones without touching Managers');

Artisan::command('hrms:ensure-admin-login {--password= : Optional explicit admin password to save as portable $2y$ bcrypt} {--reset-if-unsupported : Reset to Admin@123456 if hash is Argon2 and neither libargon2 nor ext-sodium is installed}', function (PortablePasswordService $portablePasswords): void {
    $explicit = $this->option('password');
    $resetUnsupported = (bool) $this->option('reset-if-unsupported');

    $res = $portablePasswords->ensureAdminAndRepairUnverifiableHashes(
        is_string($explicit) && trim($explicit) !== '' ? trim($explicit) : null,
        $resetUnsupported,
    );

    $this->info('Admin & Cross-Platform Password Health Check:');
    foreach ($res as $k => $v) {
        $this->line(sprintf('  %-24s : %s', $k, (string) $v));
    }
})->purpose('Ensure admin@noorstaffing.com and all user password hashes are portable across Windows XAMPP and Rocky Linux');

Schedule::command('hrms:backup-scheduled')->hourly();
Schedule::command('hrms:send-milestone-alerts')->hourly();
