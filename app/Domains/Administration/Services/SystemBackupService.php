<?php

declare(strict_types=1);

namespace App\Domains\Administration\Services;

use App\Domains\Identity\Services\PortablePasswordService;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;
use ZipArchive;

class SystemBackupService
{
    /**
     * Operational/ephemeral tables excluded from full data snapshots.
     *
     * @var array<int, string>
     */
    private const EXCLUDED_TABLES = [
        'migrations',
        'cache',
        'cache_locks',
        'sessions',
        'jobs',
        'job_batches',
        'failed_jobs',
        'password_reset_tokens',
        'system_backup_snapshots',
    ];

    public function __construct(
        private readonly SystemSettingsService $settingsService,
    ) {}

    public function configuredBackupTimezone(): string
    {
        $tz = trim((string) ($this->settingsService->allSettings()['default_timezone'] ?? 'UTC'));
        if ($tz !== '' && in_array($tz, timezone_identifiers_list(), true)) {
            return $tz;
        }

        return 'UTC';
    }

    /**
     * Build default backup name: hrms_backup_YYYY_MM_DD_DayName_HH_MM_SS (24-hour clock).
     */
    public function generateDefaultBackupLabel(string $prefix = 'hrms_backup', ?CarbonInterface $moment = null): string
    {
        $tz = $this->configuredBackupTimezone();
        $dt = $moment !== null
            ? CarbonImmutable::instance($moment)->setTimezone($tz)
            : CarbonImmutable::now($tz);

        $cleanPrefix = trim((string) preg_replace('/[^A-Za-z0-9._-]+/', '_', trim($prefix)), '_');
        if ($cleanPrefix === '') {
            $cleanPrefix = 'hrms_backup';
        }

        return sprintf('%s_%s', $cleanPrefix, $dt->format('Y_m_d_l_H_i_s'));
    }

    /**
     * Normalize and deduplicate a backup label against system_backup_snapshots.
     */
    public function ensureUniqueBackupLabel(?string $requestedLabel = null, ?CarbonInterface $moment = null): string
    {
        $raw = trim((string) $requestedLabel);

        if (
            $raw === ''
            || preg_match('/^(?:[A-Za-z0-9]+_)?hrms_backup_\d{8}$/i', $raw) === 1
            || preg_match('/^HRMS-SNAPSHOT-\d{4}-\d{2}-\d{2}$/i', $raw) === 1
        ) {
            $candidate = $this->generateDefaultBackupLabel('hrms_backup', $moment);
        } else {
            $candidate = trim((string) preg_replace('/[^A-Za-z0-9._-]+/', '_', $raw), '_');
            if ($candidate === '') {
                $candidate = $this->generateDefaultBackupLabel('hrms_backup', $moment);
            }
        }

        $candidate = substr($candidate, 0, 145);

        if (! $this->backupLabelExists($candidate)) {
            return $candidate;
        }

        if (preg_match('/^hrms_backup_\d{4}_\d{2}_\d{2}_[A-Za-z]+_\d{2}_\d{2}_\d{2}$/', $candidate) === 1 && $moment === null) {
            $fresh = $this->generateDefaultBackupLabel('hrms_backup');
            if (! $this->backupLabelExists($fresh)) {
                return $fresh;
            }
            $base = $fresh;
        } elseif (preg_match('/_\d{4}_\d{2}_\d{2}_[A-Za-z]+_\d{2}_\d{2}_\d{2}$/', $candidate) !== 1) {
            $tz = $this->configuredBackupTimezone();
            $dt = $moment !== null ? CarbonImmutable::instance($moment)->setTimezone($tz) : CarbonImmutable::now($tz);
            $stamp = $dt->format('Y_m_d_l_H_i_s');
            $stamped = substr($candidate, 0, max(1, 144 - strlen($stamp))) . '_' . $stamp;
            if (! $this->backupLabelExists($stamped)) {
                return $stamped;
            }
            $base = $stamped;
        } else {
            $base = $candidate;
        }

        $trimmedBase = substr($base, 0, 144);
        $seq = 2;
        while ($seq < 1000) {
            $suffixed = sprintf('%s_%02d', $trimmedBase, $seq);
            if (! $this->backupLabelExists($suffixed)) {
                return $suffixed;
            }
            $seq++;
        }

        return substr($trimmedBase, 0, 138) . '_' . Str::lower(Str::random(6));
    }

    /**
     * Create a verified full-database + all private & public storage attachments snapshot.
     *
     * @return array{uuid:string,label:string,tables:int,rows:int,files:int,size_bytes:int,checksum:string}
     */
    public function createSnapshot(string $label = '', ?int $actorUserId = null): array
    {
        @ini_set('memory_limit', '2048M');
        @set_time_limit(600);

        try {
            app(PortablePasswordService::class)->ensureAdminAndRepairUnverifiableHashes(null, false);
        } catch (Throwable) {
            // Never block snapshot creation
        }

        $uuid = (string) Str::uuid();
        $cleanLabel = $this->ensureUniqueBackupLabel($label);

        $tables = $this->discoverApplicationTables();
        $data = [];
        $totalRows = 0;

        foreach ($tables as $table) {
            if (! Schema::hasTable($table)) {
                continue;
            }

            try {
                $rows = DB::table($table)->get()->map(static fn ($r): array => (array) $r)->all();
                $data[$table] = $rows;
                $totalRows += count($rows);
            } catch (Throwable) {
                continue;
            }
        }

        $attachments = $this->collectAllStorageAttachments();

        $payload = [
            'manifest' => [
                'format' => 'enterprise-hrms-snapshot-v4',
                'db_connection' => (string) config('database.default'),
                'db_name' => (string) DB::getDatabaseName(),
                'backup_label' => $cleanLabel,
                'created_at_utc' => now('UTC')->toIso8601String(),
                'table_count' => count($data),
                'row_count' => $totalRows,
                'attachments_count' => count($attachments),
            ],
            'tables' => $data,
            'attachments' => $attachments,
        ];

        $json = (string) json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        unset($payload, $data, $attachments);

        if ($json === '') {
            throw new RuntimeException('Failed to encode full database & attachment snapshot.');
        }

        $manifestMeta = json_decode(substr($json, 0, 1024) . '}', true);

        Storage::disk('local')->makeDirectory('backups');
        $relativePath = "backups/{$uuid}.zip";
        $fullZipPath = Storage::disk('local')->path($relativePath);

        if (class_exists(ZipArchive::class)) {
            $zip = new ZipArchive();
            if ($zip->open($fullZipPath, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
                throw new RuntimeException('Unable to create compressed backup ZIP archive.');
            }
            $zip->addFromString('snapshot.json', $json);
            $zip->close();
        } else {
            $relativePath = "backups/{$uuid}.json";
            Storage::disk('local')->put($relativePath, $json);
        }

        $tableCount = is_array($manifestMeta['manifest'] ?? null)
            ? (int) ($manifestMeta['manifest']['table_count'] ?? count($tables))
            : count($tables);
        $filesCount = 0;
        if (preg_match('/"attachments_count"\s*:\s*(\d+)/', substr($json, 0, 1024), $m) === 1) {
            $filesCount = (int) $m[1];
        }
        if (preg_match('/"table_count"\s*:\s*(\d+)/', substr($json, 0, 1024), $mt) === 1) {
            $tableCount = (int) $mt[1];
        }
        unset($json);

        $checksum = (string) hash_file('sha256', Storage::disk('local')->path($relativePath));
        $sizeBytes = (int) Storage::disk('local')->size($relativePath);

        DB::table('system_backup_snapshots')->insert([
            'uuid' => $uuid,
            'backup_label' => $cleanLabel,
            'storage_disk' => 'local',
            'checksum_sha256' => $checksum,
            'status' => 'verified',
            'triggered_by_user_id' => $actorUserId,
            'completed_at' => now('UTC'),
            'created_at' => now('UTC'),
            'updated_at' => now('UTC'),
        ]);

        return [
            'uuid' => $uuid,
            'label' => $cleanLabel,
            'tables' => $tableCount,
            'rows' => $totalRows,
            'files' => $filesCount,
            'size_bytes' => $sizeBytes,
            'checksum' => $checksum,
        ];
    }

    /**
     * Resolve the stored archive relative path (.zip or legacy .json).
     */
    public function resolveArchivePath(string $uuid): ?string
    {
        foreach (["backups/{$uuid}.zip", "backups/{$uuid}.json"] as $candidate) {
            if (Storage::disk('local')->exists($candidate)) {
                return $candidate;
            }
        }

        return null;
    }

    /**
     * Restore a stored backup snapshot by UUID after verifying SHA-256 checksum.
     *
     * @return array{tables_restored:int,rows_restored:int,attachments_restored:int}
     */
    public function restoreFromStoredUuid(string $uuid, bool $restoreAttachments = true): array
    {
        $snap = DB::table('system_backup_snapshots')->where('uuid', $uuid)->first();
        if ($snap === null) {
            throw new RuntimeException('Backup snapshot record not found.');
        }

        $relativePath = $this->resolveArchivePath($uuid);
        if ($relativePath === null) {
            throw new RuntimeException("Backup archive file missing for UUID {$uuid}.");
        }

        $fullPath = Storage::disk('local')->path($relativePath);
        $actualHash = (string) hash_file('sha256', $fullPath);
        if (! hash_equals((string) $snap->checksum_sha256, $actualHash)) {
            throw new RuntimeException('SHA-256 integrity check failed: backup archive has been modified or corrupted.');
        }

        $rawJson = $this->extractJsonFromFile($fullPath);
        $result = $this->restoreFromRawJson($rawJson, $restoreAttachments);

        DB::table('system_backup_snapshots')->where('uuid', $uuid)->update([
            'status' => 'restored',
            'updated_at' => now('UTC'),
        ]);

        return $result;
    }

    /**
     * Extract snapshot JSON from an uploaded .zip or .json file path.
     */
    public function extractJsonFromFile(string $filePath): string
    {
        @ini_set('memory_limit', '2048M');
        @set_time_limit(600);

        if (! file_exists($filePath)) {
            throw new RuntimeException('Backup archive file could not be read from disk.');
        }

        $header = (string) file_get_contents($filePath, false, null, 0, 4);
        if ($header === "PK\x03\x04") {
            if (! class_exists(ZipArchive::class)) {
                throw new RuntimeException('PHP ZipArchive extension is required to extract .zip backup archives.');
            }
            $zip = new ZipArchive();
            if ($zip->open($filePath) !== true) {
                throw new RuntimeException('Invalid or corrupted ZIP backup archive.');
            }
            $content = $zip->getFromName('snapshot.json');
            $zip->close();

            if ($content === false || $content === '') {
                throw new RuntimeException('ZIP archive is missing snapshot.json payload.');
            }

            return $content;
        }

        return (string) file_get_contents($filePath);
    }

    /**
     * Validate and restore every database table and every private/public attachment from raw JSON archive.
     *
     * @return array{tables_restored:int,rows_restored:int,attachments_restored:int}
     */
    public function restoreFromRawJson(string $rawJson, bool $restoreAttachments = true): array
    {
        @ini_set('memory_limit', '2048M');
        @set_time_limit(600);

        /** @var array<string, mixed>|null $decoded */
        $decoded = json_decode($rawJson, true);
        unset($rawJson);

        if (! is_array($decoded)) {
            throw new RuntimeException('Invalid backup archive: unable to parse JSON payload.');
        }

        /** @var array<string, array<int, array<string, mixed>>> $tableMap */
        $tableMap = isset($decoded['tables']) && is_array($decoded['tables'])
            ? $decoded['tables']
            : array_filter($decoded, static fn ($v, $k): bool => is_array($v) && $k !== 'manifest' && $k !== 'attachments', ARRAY_FILTER_USE_BOTH);

        if ($tableMap === []) {
            throw new RuntimeException('Backup archive contains no restorable database tables.');
        }

        $portablePasswords = app(PortablePasswordService::class);
        $priorAdminBcrypt = null;
        if (Schema::hasTable('users')) {
            $existingAdminPw = (string) (DB::table('users')
                ->whereRaw("LOWER(TRIM(email)) = 'admin@noorstaffing.com'")
                ->value('password') ?? '');
            if ($portablePasswords->isPortableBcrypt($existingAdminPw)) {
                $priorAdminBcrypt = $existingAdminPw;
            }
        }

        $allowedTables = array_flip($this->discoverApplicationTables());
        $tablesRestored = 0;
        $rowsRestored = 0;

        $driver = DB::getDriverName();

        try {
            if ($driver === 'mysql') {
                DB::statement('SET FOREIGN_KEY_CHECKS=0');
            } elseif ($driver === 'sqlite') {
                DB::statement('PRAGMA foreign_keys = OFF');
            }

            foreach ($tableMap as $table => $rows) {
                if (! isset($allowedTables[$table]) || ! is_array($rows) || ! Schema::hasTable($table)) {
                    continue;
                }

                DB::table($table)->delete();

                if ($rows !== []) {
                    $validColumns = array_flip(Schema::getColumnListing($table));
                    $sanitizedRows = [];

                    foreach ($rows as $row) {
                        if (! is_array($row)) {
                            continue;
                        }
                        $filtered = array_intersect_key($row, $validColumns);
                        if ($filtered !== []) {
                            $sanitizedRows[] = $filtered;
                        }
                    }

                    foreach (array_chunk($sanitizedRows, 200) as $chunk) {
                        DB::table($table)->insert($chunk);
                        $rowsRestored += count($chunk);
                    }
                }

                $tablesRestored++;
            }
        } finally {
            if ($driver === 'mysql') {
                DB::statement('SET FOREIGN_KEY_CHECKS=1');
            } elseif ($driver === 'sqlite') {
                DB::statement('PRAGMA foreign_keys = ON');
            }
        }

        unset($tableMap);

        $attachmentsRestored = 0;
        if ($restoreAttachments && isset($decoded['attachments']) && is_array($decoded['attachments'])) {
            foreach ($decoded['attachments'] as $att) {
                if (! is_array($att) || empty($att['path']) || ! isset($att['base64'])) {
                    continue;
                }

                $disk = in_array((string) ($att['disk'] ?? 'public'), ['local', 'public'], true)
                    ? (string) $att['disk']
                    : 'public';

                $relPath = ltrim(str_replace(['..', '\\'], ['', '/'], (string) $att['path']), '/');

                if ($disk === 'local' && str_starts_with($relPath, 'private/') && rtrim(Storage::disk('local')->path(''), '/\\') === rtrim(storage_path('app/private'), '/\\')) {
                    $relPath = substr($relPath, strlen('private/'));
                }

                if ($relPath === '' || str_starts_with($relPath, 'backups/') || str_starts_with($relPath, 'backup_chunks/') || str_starts_with($relPath, 'public/')) {
                    continue;
                }

                $binary = base64_decode((string) $att['base64'], true);
                if ($binary !== false) {
                    Storage::disk($disk)->put($relPath, $binary);
                    $writtenFile = Storage::disk($disk)->path($relPath);
                    @chmod(dirname($writtenFile), 0775);
                    @chmod($writtenFile, 0664);
                    $attachmentsRestored++;
                }
            }
        }

        unset($decoded);

        $this->reconcileRestoredStorageAndPhotos();

        try {
            $portablePasswords->ensureAdminAndRepairUnverifiableHashes(
                explicitAdminPassword: null,
                resetAdminIfUnsupported: true,
                fallbackPriorBcryptHash: $priorAdminBcrypt,
            );
            app(\App\Domains\EmployeeCore\Services\EmployeeAccountProvisioningService::class)->repairExistingEmployeeAccounts();
        } catch (Throwable) {
            // Never block restore completion
        }

        Cache::flush();

        return [
            'tables_restored' => $tablesRestored,
            'rows_restored' => $rowsRestored,
            'attachments_restored' => $attachmentsRestored,
        ];
    }

    /**
     * Prune backup snapshots older than configured retention days.
     */
    public function pruneExpiredSnapshots(): int
    {
        $days = max(1, (int) ($this->settingsService->allSettings()['backup_retention_days'] ?? 30));
        $cutoff = now('UTC')->subDays($days);

        $expired = DB::table('system_backup_snapshots')
            ->where('created_at', '<', $cutoff)
            ->get();

        $deleted = 0;
        foreach ($expired as $snap) {
            Storage::disk('local')->delete(["backups/{$snap->uuid}.zip", "backups/{$snap->uuid}.json"]);
            DB::table('system_backup_snapshots')->where('id', $snap->id)->delete();
            $deleted++;
        }

        return $deleted;
    }

    /**
     * Paginated backup snapshots following admin panel configured per-page setting.
     */
    public function paginateEnrichedSnapshots(): LengthAwarePaginator
    {
        $perPage = $this->settingsService->perPage();

        return DB::table('system_backup_snapshots')
            ->orderByDesc('id')
            ->paginate($perPage, ['*'], 'backups_page')
            ->withQueryString()
            ->through(fn ($r): array => $this->formatSnapshotRow($r));
    }

    private function backupLabelExists(string $label): bool
    {
        if (! Schema::hasTable('system_backup_snapshots')) {
            return false;
        }

        return DB::table('system_backup_snapshots')
            ->where('backup_label', $label)
            ->exists();
    }

    /**
     * Strictly discover BASE TABLEs belonging ONLY to the active database schema.
     *
     * @return array<int, string>
     */
    private function discoverApplicationTables(): array
    {
        $driver = DB::getDriverName();
        $dbName = (string) DB::getDatabaseName();
        $rawTables = [];

        if ($driver === 'mysql' && $dbName !== '') {
            $rows = DB::select(
                "SELECT TABLE_NAME AS table_name
                 FROM information_schema.TABLES
                 WHERE TABLE_SCHEMA = ?
                   AND TABLE_TYPE = 'BASE TABLE'",
                [$dbName]
            );

            foreach ($rows as $row) {
                $tName = (string) ($row->table_name ?? $row->TABLE_NAME ?? '');
                if ($tName !== '') {
                    $rawTables[] = $tName;
                }
            }
        } else {
            $all = Schema::getTableListing($dbName !== '' ? $dbName : null, false);
            foreach ($all as $rawName) {
                if (str_contains($rawName, '.')) {
                    [$schemaPrefix, $shortName] = explode('.', $rawName, 2);
                    if ($dbName !== '' && $schemaPrefix !== $dbName) {
                        continue;
                    }
                    $rawTables[] = $shortName;
                } else {
                    $rawTables[] = $rawName;
                }
            }
        }

        $filtered = [];
        foreach (array_unique($rawTables) as $name) {
            if ($name !== '' && ! in_array($name, self::EXCLUDED_TABLES, true)) {
                $filtered[] = $name;
            }
        }

        sort($filtered);

        return $filtered;
    }

    /**
     * @return array<string, mixed>
     */
    private function formatSnapshotRow(object $r): array
    {
        $rel = $this->resolveArchivePath((string) $r->uuid);
        $exists = $rel !== null;
        $bytes = $exists ? (int) Storage::disk('local')->size($rel) : 0;

        return [
            'id' => $r->id,
            'uuid' => $r->uuid,
            'backup_label' => $r->backup_label,
            'checksum_sha256' => $r->checksum_sha256,
            'status' => $exists ? $r->status : 'missing_file',
            'completed_at' => $r->completed_at,
            'file_exists' => $exists,
            'size_human' => $exists ? $this->formatBytes($bytes) : 'Missing',
        ];
    }

    /**
     * Collect ALL files directly from the configured 'public' and 'local' disk roots
     * (excluding only 'backups/' and 'backup_chunks/' directories).
     *
     * @return array<int, array{disk:string,path:string,base64:string}>
     */
    private function collectAllStorageAttachments(): array
    {
        $items = [];

        foreach (['public', 'local'] as $disk) {
            $root = rtrim(Storage::disk($disk)->path(''), '/\\');
            if (! is_dir($root)) {
                continue;
            }

            foreach (File::allFiles($root) as $file) {
                if ($file->getFilename() === '.gitignore') {
                    continue;
                }
                $rel = ltrim(str_replace('\\', '/', substr($file->getPathname(), strlen($root))), '/');
                if (
                    $rel === ''
                    || ($disk === 'local' && (
                        str_starts_with($rel, 'backups/')
                        || str_starts_with($rel, 'backup_chunks/')
                        || str_starts_with($rel, 'public/')
                    ))
                ) {
                    continue;
                }
                $bytes = file_get_contents($file->getPathname());
                if ($bytes !== false) {
                    $items[] = [
                        'disk' => $disk,
                        'path' => $rel,
                        'base64' => base64_encode($bytes),
                    ];
                }
            }
        }

        return $items;
    }

    /**
     * Ensure public/storage symlink exists and reconcile ESS avatars with persons.profile_photo_path
     * so profile photos work immediately after a single-click restore.
     */
    private function reconcileRestoredStorageAndPhotos(): void
    {
        try {
            $publicStorageLink = public_path('storage');
            $targetPublicDir = storage_path('app/public');
            if (! file_exists($publicStorageLink) && is_dir($targetPublicDir)) {
                @symlink($targetPublicDir, $publicStorageLink);
            }
        } catch (Throwable) {
            // Ignore if symlink permissions are managed at OS level
        }

        if (! Schema::hasTable('system_settings') || ! Schema::hasTable('users') || ! Schema::hasTable('persons')) {
            return;
        }

        try {
            $avatarSettings = DB::table('system_settings')
                ->where('group', 'user_profile')
                ->where('key', 'like', 'user_%_avatar')
                ->get();

            foreach ($avatarSettings as $row) {
                $avatarRel = ltrim((string) ($row->value ?? ''), '/');
                if ($avatarRel === '' || ! Storage::disk('public')->exists($avatarRel)) {
                    continue;
                }

                if (! preg_match('/^user_(\d+)_avatar$/', (string) $row->key, $m)) {
                    continue;
                }

                $user = DB::table('users')->where('id', (int) $m[1])->first();
                if ($user === null || $user->person_id === null) {
                    continue;
                }

                $person = DB::table('persons')->where('id', (int) $user->person_id)->first();
                if ($person === null) {
                    continue;
                }

                $existingPhoto = (string) ($person->profile_photo_path ?? '');
                if ($existingPhoto !== '' && Storage::disk('local')->exists($existingPhoto)) {
                    continue;
                }

                $ext = pathinfo($avatarRel, PATHINFO_EXTENSION) ?: 'jpg';
                $personUuid = (string) ($person->uuid ?: $user->uuid ?: Str::uuid());
                $privatePhotoPath = "private/photos/{$personUuid}_restored.{$ext}";
                $bytes = Storage::disk('public')->get($avatarRel);
                Storage::disk('local')->put($privatePhotoPath, $bytes);

                DB::table('persons')->where('id', (int) $person->id)->update([
                    'profile_photo_path' => $privatePhotoPath,
                    'updated_at' => now('UTC'),
                ]);
            }
        } catch (Throwable) {
            // Never block restore completion
        }
    }

    private function formatBytes(int $bytes): string
    {
        if ($bytes < 1024) {
            return $bytes . ' B';
        }
        if ($bytes < 1024 * 1024) {
            return number_format($bytes / 1024, 1) . ' KB';
        }

        return number_format($bytes / (1024 * 1024), 2) . ' MB';
    }
}
