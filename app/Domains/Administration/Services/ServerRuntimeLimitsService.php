<?php

declare(strict_types=1);

namespace App\Domains\Administration\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

class ServerRuntimeLimitsService
{
    private const PHP_DROPIN_PATH = '/etc/php.d/99-hrms-uploads.ini';

    private const NGINX_DROPIN_PATH = '/etc/nginx/conf.d/00-hrms-limits.conf';

    private const NGINX_VHOST_PATH = '/etc/nginx/conf.d/enterprise-hrms.conf';

    private const HELPER_BIN_PATH = '/usr/local/sbin/hrms-apply-server-limits';

    public function __construct(
        private readonly SystemSettingsService $settingsService,
    ) {}

    /**
     * @return array{
     *   server_client_max_body_mb:int,
     *   server_upload_max_filesize_mb:int,
     *   server_post_max_size_mb:int,
     *   server_memory_limit_mb:int,
     *   server_max_execution_seconds:int,
     *   server_backup_chunk_kb:int
     * }
     */
    public function configuredLimits(): array
    {
        $all = $this->settingsService->allSettings();

        $uploadMb = $this->clampInt($all['server_upload_max_filesize_mb'] ?? 1024, 16, 10240, 1024);
        $postMb = max($uploadMb, $this->clampInt($all['server_post_max_size_mb'] ?? 1024, 16, 10240, 1024));
        $clientBodyMb = max($postMb, $this->clampInt($all['server_client_max_body_mb'] ?? 1024, 16, 10240, 1024));
        $memoryMb = $this->clampInt($all['server_memory_limit_mb'] ?? 2048, 256, 16384, 2048);
        $timeoutSec = $this->clampInt($all['server_max_execution_seconds'] ?? 600, 60, 7200, 600);
        $chunkKb = $this->clampInt($all['server_backup_chunk_kb'] ?? 768, 256, 16384, 768);

        return [
            'server_client_max_body_mb' => $clientBodyMb,
            'server_upload_max_filesize_mb' => $uploadMb,
            'server_post_max_size_mb' => $postMb,
            'server_memory_limit_mb' => $memoryMb,
            'server_max_execution_seconds' => $timeoutSec,
            'server_backup_chunk_kb' => $chunkKb,
        ];
    }

    /**
     * Apply INI-modifiable limits (memory_limit & max_execution_time) to the active PHP process.
     */
    public function applyProcessRuntimeOverrides(): void
    {
        try {
            $limits = $this->configuredLimits();
            $currentMemMb = $this->parseIniSizeToMb((string) ini_get('memory_limit'));
            if ($currentMemMb !== -1.0 && $currentMemMb < $limits['server_memory_limit_mb']) {
                @ini_set('memory_limit', $limits['server_memory_limit_mb'] . 'M');
            }

            $currentExec = (int) ini_get('max_execution_time');
            if ($currentExec > 0 && $currentExec < $limits['server_max_execution_seconds']) {
                @set_time_limit($limits['server_max_execution_seconds']);
            }
        } catch (Throwable) {
            // Never interrupt request boot if DB is not migrated yet
        }
    }

    /**
     * Inspect live PHP INI, Nginx config, and Linux systemd root watcher status.
     *
     * @return array<string, mixed>
     */
    public function inspectRuntime(): array
    {
        $configured = $this->configuredLimits();
        $isLinux = PHP_OS_FAMILY === 'Linux';

        $uploadRaw = (string) (ini_get('upload_max_filesize') ?: '0');
        $postRaw = (string) (ini_get('post_max_size') ?: '0');
        $memRaw = (string) (ini_get('memory_limit') ?: '0');
        $execSec = (int) ini_get('max_execution_time');
        $inputSec = (int) ini_get('max_input_time');

        $statusFile = $this->ipcDir() . '/status.json';
        $readyFile = $this->ipcDir() . '/watcher_ready.json';

        $lastStatus = $this->readJsonFile($statusFile);
        $readyMeta = $this->readJsonFile($readyFile);

        $watcherInstalled = $isLinux && (
            $readyMeta !== null
            || @is_file(self::HELPER_BIN_PATH)
        );

        $nginxLive = $this->detectNginxLimits($lastStatus);

        $liveUploadMb = $this->parseIniSizeToMb($uploadRaw);
        $livePostMb = $this->parseIniSizeToMb($postRaw);
        $liveMemMb = $this->parseIniSizeToMb($memRaw);

        $phpUploadSynced = $liveUploadMb >= $configured['server_upload_max_filesize_mb'];
        $phpPostSynced = $livePostMb >= $configured['server_post_max_size_mb'];
        $phpMemSynced = $liveMemMb === -1.0 || $liveMemMb >= $configured['server_memory_limit_mb'];
        $nginxBodySynced = $nginxLive['client_max_body_mb'] !== null
            ? $nginxLive['client_max_body_mb'] >= $configured['server_client_max_body_mb']
            : ! $isLinux;
        $nginxTimeoutSynced = $nginxLive['fastcgi_read_timeout_sec'] !== null
            ? $nginxLive['fastcgi_read_timeout_sec'] >= $configured['server_max_execution_seconds']
            : ! $isLinux;

        return [
            'os_family' => PHP_OS_FAMILY,
            'is_linux' => $isLinux,
            'php_version' => PHP_VERSION,
            'sapi' => PHP_SAPI,
            'server_software' => (string) ($_SERVER['SERVER_SOFTWARE'] ?? PHP_SAPI),
            'php_ini_loaded' => (string) (php_ini_loaded_file() ?: 'Default compiled INI'),
            'php_dropin_path' => self::PHP_DROPIN_PATH,
            'php_dropin_exists' => @is_file(self::PHP_DROPIN_PATH) || (bool) ($lastStatus['php_dropin_written'] ?? false),
            'nginx_dropin_path' => self::NGINX_DROPIN_PATH,
            'nginx_dropin_exists' => @is_file(self::NGINX_DROPIN_PATH) || (bool) ($lastStatus['nginx_dropin_written'] ?? false),
            'nginx_vhost_path' => self::NGINX_VHOST_PATH,
            'watcher_installed' => $watcherInstalled,
            'configured' => $configured,
            'live_php' => [
                'upload_max_filesize_raw' => $uploadRaw,
                'upload_max_filesize_mb' => $liveUploadMb,
                'upload_synced' => $phpUploadSynced,
                'post_max_size_raw' => $postRaw,
                'post_max_size_mb' => $livePostMb,
                'post_synced' => $phpPostSynced,
                'memory_limit_raw' => $memRaw,
                'memory_limit_mb' => $liveMemMb,
                'memory_synced' => $phpMemSynced,
                'max_execution_time_sec' => $execSec,
                'max_input_time_sec' => $inputSec,
            ],
            'live_nginx' => [
                'client_max_body_raw' => $nginxLive['client_max_body_raw'],
                'client_max_body_mb' => $nginxLive['client_max_body_mb'],
                'body_synced' => $nginxBodySynced,
                'fastcgi_read_timeout_sec' => $nginxLive['fastcgi_read_timeout_sec'],
                'timeout_synced' => $nginxTimeoutSynced,
            ],
            'all_os_limits_synced' => $phpUploadSynced && $phpPostSynced && $phpMemSynced && $nginxBodySynced && $nginxTimeoutSynced,
            'last_os_apply' => $lastStatus,
        ];
    }

    /**
     * Trigger OS-level Nginx & PHP-FPM config update on Linux via the systemd.path root watcher.
     *
     * @param  array<string, int>  $limits
     * @return array{applied:bool,mode:string,message:string}
     */
    public function requestOsApply(array $limits): array
    {
        if (PHP_OS_FAMILY !== 'Linux') {
            return [
                'applied' => false,
                'mode' => 'local_dev_runtime',
                'message' => 'Saved to HRMS database and applied dynamically to Laravel runtime & chunked backup uploader (OS Nginx/PHP-FPM drop-in reload runs on Rocky Linux).',
            ];
        }

        $dir = $this->ipcDir();
        if (! is_dir($dir) && ! @mkdir($dir, 0775, true) && ! is_dir($dir)) {
            throw new RuntimeException('Unable to create storage/framework/server_limits IPC directory.');
        }

        $requestId = 'srv_' . now('UTC')->format('YmdHis') . '_' . Str::lower(Str::random(10));
        $payload = [
            'request_id' => $requestId,
            'requested_at_utc' => now('UTC')->toIso8601String(),
            'client_max_body_mb' => (int) $limits['server_client_max_body_mb'],
            'upload_max_filesize_mb' => (int) $limits['server_upload_max_filesize_mb'],
            'post_max_size_mb' => (int) $limits['server_post_max_size_mb'],
            'memory_limit_mb' => (int) $limits['server_memory_limit_mb'],
            'max_execution_seconds' => (int) $limits['server_max_execution_seconds'],
        ];

        $tmpFile = "{$dir}/request.json.tmp";
        $reqFile = "{$dir}/request.json";
        $statusFile = "{$dir}/status.json";

        if (@file_put_contents($tmpFile, json_encode($payload, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES)) === false) {
            throw new RuntimeException('Unable to write server limits request file.');
        }
        @chmod($tmpFile, 0664);
        @rename($tmpFile, $reqFile);

        // Poll up to 4 seconds (20 x 200ms) for systemd.path watcher completion
        for ($i = 0; $i < 20; $i++) {
            usleep(200_000);
            clearstatcache(true, $statusFile);
            $status = $this->readJsonFile($statusFile);
            if (! is_array($status) || ($status['request_id'] ?? '') !== $requestId) {
                continue;
            }

            if (($status['status'] ?? '') === 'error') {
                throw new RuntimeException((string) ($status['message'] ?? 'Nginx / PHP-FPM configuration test failed.'));
            }

            return [
                'applied' => true,
                'mode' => 'systemd_watcher',
                'message' => (string) ($status['message'] ?? 'Applied to Nginx & PHP-FPM and scheduled graceful service reload.'),
            ];
        }

        return [
            'applied' => false,
            'mode' => 'pending_watcher',
            'message' => 'Saved to HRMS database & active Laravel runtime. Install/enable the Rocky Linux root watcher (Step 3) so Nginx & PHP-FPM reload automatically.',
        ];
    }

    /**
     * Recent server-limit audit entries formatted with Admin Panel org_prefix.
     *
     * @return array<int, array<string, mixed>>
     */
    public function recentChangeLogs(): array
    {
        if (! Schema::hasTable('audit_logs')) {
            return [];
        }

        $prefix = strtoupper(trim((string) ($this->settingsService->allSettings()['org_prefix'] ?? 'NSG'))) ?: 'NSG';

        $rows = DB::table('audit_logs as al')
            ->leftJoin('users as u', 'u.id', '=', 'al.actor_user_id')
            ->where('al.action', 'settings.server_limits.updated')
            ->orderByDesc('al.id')
            ->limit(200)
            ->get([
                'al.id',
                'al.old_values',
                'al.new_values',
                'al.ip_address',
                'al.occurred_at',
                'u.name as actor_name',
                'u.email as actor_email',
            ]);

        $items = [];
        foreach ($rows as $r) {
            $old = is_string($r->old_values) ? (json_decode($r->old_values, true) ?: []) : [];
            $new = is_string($r->new_values) ? (json_decode($r->new_values, true) ?: []) : [];

            $items[] = [
                'id' => (int) $r->id,
                'ref_code' => sprintf('%s-SRV-%04d', $prefix, (int) $r->id),
                'actor_name' => (string) ($r->actor_name ?: 'System Admin'),
                'actor_email' => (string) ($r->actor_email ?: ''),
                'ip_address' => (string) ($r->ip_address ?: '-'),
                'occurred_at' => (string) ($r->occurred_at ?: ''),
                'old_summary' => $this->summarizeLimitArray($old),
                'new_summary' => $this->summarizeLimitArray($new),
                'os_mode' => (string) ($new['os_apply_mode'] ?? 'saved'),
            ];
        }

        return $items;
    }

    public function parseIniSizeToMb(string $raw): float
    {
        $clean = strtoupper(trim($raw));
        if ($clean === '') {
            return 0.0;
        }
        if ($clean === '-1') {
            return -1.0;
        }

        if (! preg_match('/^([0-9]+(?:\.[0-9]+)?)\s*([KMGT])?B?$/i', $clean, $m)) {
            return 0.0;
        }

        $num = (float) $m[1];
        $unit = strtoupper((string) ($m[2] ?? ''));

        return round(match ($unit) {
            'T' => $num * 1024 * 1024,
            'G' => $num * 1024,
            'M' => $num,
            'K' => $num / 1024,
            default => $num / (1024 * 1024),
        }, 2);
    }

    private function ipcDir(): string
    {
        return storage_path('framework/server_limits');
    }

    /**
     * @return array<string, mixed>|null
     */
    private function readJsonFile(string $path): ?array
    {
        if (! @is_file($path) || ! @is_readable($path)) {
            return null;
        }
        $raw = @file_get_contents($path);
        if ($raw === false || trim($raw) === '') {
            return null;
        }
        $decoded = json_decode($raw, true);

        return is_array($decoded) ? $decoded : null;
    }

    /**
     * @param  array<string, mixed>|null  $lastStatus
     * @return array{client_max_body_raw:string,client_max_body_mb:float|null,fastcgi_read_timeout_sec:int|null}
     */
    private function detectNginxLimits(?array $lastStatus): array
    {
        $bodyRaw = null;
        $timeoutSec = null;

        // Read vhost first (location-level fastcgi_read_timeout overrides global conf.d)
        foreach ([self::NGINX_VHOST_PATH, self::NGINX_DROPIN_PATH] as $confPath) {
            if (! @is_file($confPath) || ! @is_readable($confPath)) {
                continue;
            }
            $content = (string) @file_get_contents($confPath);
            if ($bodyRaw === null && preg_match('/client_max_body_size\s+([0-9]+[kKmMgG]?)\s*;/', $content, $m) === 1) {
                $bodyRaw = strtoupper($m[1]);
            }
            if ($timeoutSec === null && preg_match('/fastcgi_read_timeout\s+([0-9]+)s?\s*;/', $content, $mt) === 1) {
                $timeoutSec = (int) $mt[1];
            }
        }

        if ($bodyRaw === null && isset($lastStatus['applied_client_max_body_mb'])) {
            $bodyRaw = ((int) $lastStatus['applied_client_max_body_mb']) . 'M';
        }
        if ($timeoutSec === null && isset($lastStatus['applied_max_execution_seconds'])) {
            $timeoutSec = (int) $lastStatus['applied_max_execution_seconds'];
        }

        return [
            'client_max_body_raw' => $bodyRaw ?? (PHP_OS_FAMILY === 'Linux' ? 'Default (1M)' : 'N/A (Local Dev)'),
            'client_max_body_mb' => $bodyRaw !== null ? $this->parseIniSizeToMb($bodyRaw) : (PHP_OS_FAMILY === 'Linux' ? 1.0 : null),
            'fastcgi_read_timeout_sec' => $timeoutSec,
        ];
    }

    /**
     * @param  array<string, mixed>  $vals
     */
    private function summarizeLimitArray(array $vals): string
    {
        if ($vals === []) {
            return '-';
        }

        $body = $vals['server_client_max_body_mb'] ?? '?';
        $up = $vals['server_upload_max_filesize_mb'] ?? '?';
        $post = $vals['server_post_max_size_mb'] ?? '?';
        $mem = $vals['server_memory_limit_mb'] ?? '?';
        $sec = $vals['server_max_execution_seconds'] ?? '?';
        $chk = $vals['server_backup_chunk_kb'] ?? '?';

        return "Nginx {$body}M · Upload {$up}M · Post {$post}M · RAM {$mem}M · Timeout {$sec}s · Chunk {$chk}KB";
    }

    private function clampInt(mixed $val, int $min, int $max, int $fallback): int
    {
        if (! is_numeric($val)) {
            return $fallback;
        }

        return max($min, min($max, (int) $val));
    }
}
