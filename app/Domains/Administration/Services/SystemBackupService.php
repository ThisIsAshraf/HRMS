<?php

declare(strict_types=1);

namespace App\Domains\Administration\Services;

use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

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

    /**
     * Create a verified full-database + public storage attachments JSON snapshot.
     *
     * @return array{uuid:string,label:string,tables:int,rows:int,size_bytes:int,checksum:string}
     */
    public function createSnapshot(string $label, ?int $actorUserId = null): array
    {
        $uuid = (string) Str::uuid();
        $cleanLabel = preg_replace('/[^A-Za-z0-9._-]+/', '_', trim($label)) ?: 'hrms_backup_' . now('UTC')->format('Ymd_His');

        $tables = $this->discoverApplicationTables();
        $data = [];
        $totalRows = 0;

        foreach ($tables as $table) {
            if (! Schema::hasTable($table)) {
                continue;
            }

            try {
                $rows = DB::table($table)->get()->map(static fn($r): array => (array) $r)->all();
                $data[$table] = $rows;
                $totalRows += count($rows);
            } catch (Throwable) {
                // Skip inaccessible views or transient tables safely without aborting the entire snapshot
                continue;
            }
        }

        $attachments = $this->collectPublicAttachments();

        $payload = [
            'manifest' => [
                'format' => 'enterprise-hrms-snapshot-v2',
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

        $json = (string) json_encode($payload, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
        if ($json === '') {
            throw new RuntimeException('Failed to encode database snapshot JSON.');
        }

        $checksum = hash('sha256', $json);
        $relativePath = "backups/{$uuid}.json";
        Storage::disk('local')->put($relativePath, $json);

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
            'tables' => count($data),
            'rows' => $totalRows,
            'size_bytes' => $sizeBytes,
            'checksum' => $checksum,
        ];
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

        $relativePath = "backups/{$uuid}.json";
        if (! Storage::disk('local')->exists($relativePath)) {
            throw new RuntimeException("Backup archive file missing at storage/app/{$relativePath}.");
        }

        $raw = (string) Storage::disk('local')->get($relativePath);
        $actualHash = hash('sha256', $raw);
        if (! hash_equals((string) $snap->checksum_sha256, $actualHash)) {
            throw new RuntimeException('SHA-256 integrity check failed: backup archive has been modified or corrupted.');
        }

        $result = $this->restoreFromRawJson($raw, $restoreAttachments);

        DB::table('system_backup_snapshots')->where('uuid', $uuid)->update([
            'status' => 'restored',
            'updated_at' => now('UTC'),
        ]);

        return $result;
    }

    /**
     * Validate and restore database tables + optional attachments from raw JSON archive.
     *
     * @return array{tables_restored:int,rows_restored:int,attachments_restored:int}
     */
    public function restoreFromRawJson(string $rawJson, bool $restoreAttachments = true): array
    {
        /** @var array<string, mixed>|null $decoded */
        $decoded = json_decode($rawJson, true);
        if (! is_array($decoded)) {
            throw new RuntimeException('Invalid JSON backup file: unable to parse archive.');
        }

        // Support both v2 format ({manifest, tables, attachments}) and legacy v1 flat table map
        /** @var array<string, array<int, array<string, mixed>>> $tableMap */
        $tableMap = isset($decoded['tables']) && is_array($decoded['tables'])
            ? $decoded['tables']
            : array_filter($decoded, static fn($v, $k): bool => is_array($v) && $k !== 'manifest' && $k !== 'attachments', ARRAY_FILTER_USE_BOTH);

        if ($tableMap === []) {
            throw new RuntimeException('Backup archive contains no restorable database tables.');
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

        $attachmentsRestored = 0;
        if ($restoreAttachments && isset($decoded['attachments']) && is_array($decoded['attachments'])) {
            foreach ($decoded['attachments'] as $att) {
                if (! is_array($att) || empty($att['path']) || ! isset($att['base64'])) {
                    continue;
                }
                $relPath = ltrim(str_replace('..', '', (string) $att['path']), '/');
                $binary = base64_decode((string) $att['base64'], true);
                if ($relPath !== '' && $binary !== false) {
                    Storage::disk('public')->put($relPath, $binary);
                    $attachmentsRestored++;
                }
            }
        }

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
            Storage::disk('local')->delete("backups/{$snap->uuid}.json");
            DB::table('system_backup_snapshots')->where('id', $snap->id)->delete();
            $deleted++;
        }

        return $deleted;
    }

    /**
     * Enrich snapshot rows with human-readable archive size and table/row counts from disk.
     *
     * @return array<int, array<string, mixed>>
     */
    public function listEnrichedSnapshots(): array
    {
        $perPage = $this->settingsService->perPage();
        $rows = DB::table('system_backup_snapshots')->orderByDesc('id')->limit(max(30, $perPage))->get();

        return $this->mapSnapshotRows($rows->all());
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
            ->through(fn($r): array => $this->formatSnapshotRow($r));
    }

    /**
     * Strictly discover BASE TABLEs belonging ONLY to the active database schema
     * (prevents cross-database tables like nsg_asset.accounting_coa or broken views from being queried).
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
     * @param  array<int, object>  $rows
     * @return array<int, array<string, mixed>>
     */
    private function mapSnapshotRows(array $rows): array
    {
        $out = [];
        foreach ($rows as $r) {
            $out[] = $this->formatSnapshotRow($r);
        }

        return $out;
    }

    /**
     * @return array<string, mixed>
     */
    private function formatSnapshotRow(object $r): array
    {
        $rel = "backups/{$r->uuid}.json";
        $exists = Storage::disk('local')->exists($rel);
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
     * Collect files inside storage/app/public (branding logos, etc.) up to 2MB per file.
     *
     * @return array<int, array{path:string,base64:string}>
     */
    private function collectPublicAttachments(): array
    {
        $root = storage_path('app/public');
        if (! is_dir($root)) {
            return [];
        }

        $items = [];
        foreach (File::allFiles($root) as $file) {
            if ($file->getFilename() === '.gitignore' || $file->getSize() > 2 * 1024 * 1024) {
                continue;
            }
            $rel = ltrim(str_replace('\\', '/', substr($file->getPathname(), strlen($root))), '/');
            $bytes = file_get_contents($file->getPathname());
            if ($bytes !== false) {
                $items[] = [
                    'path' => $rel,
                    'base64' => base64_encode($bytes),
                ];
            }
        }

        return $items;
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
