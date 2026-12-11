<?php

declare(strict_types=1);

use App\Domains\Administration\Services\SystemBackupService;
use App\Domains\Administration\Services\SystemSettingsService;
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

    $label = 'auto_' . $freq . '_' . $now->format('Ymd_His');
    $meta = $backupService->createSnapshot($label, null);
    $pruned = $backupService->pruneExpiredSnapshots();

    $this->info("Scheduled backup '{$meta['label']}' created ({$meta['tables']} tables, {$meta['rows']} rows). Pruned: {$pruned}.");
})->purpose('Run automated HRMS database & attachment snapshot according to Admin Site Settings');

Schedule::command('hrms:backup-scheduled')->hourly();
