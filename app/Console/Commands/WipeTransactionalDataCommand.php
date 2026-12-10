<?php

declare(strict_types=1);

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Throwable;

class WipeTransactionalDataCommand extends Command
{
    protected $signature = 'hrms:wipe-data {--force : Skip interactive confirmation prompt}';

    protected $description = 'Truncate all HRMS transactional & company data while preserving system_settings, user logins/passwords, RBAC, and core reference lookup tables.';

    /**
     * Tables strictly preserved during data wipe.
     *
     * @var array<int, string>
     */
    private const PRESERVED_TABLES = [
        'migrations',
        'system_settings',
        'users',
        'password_reset_tokens',
        'personal_access_tokens',
        'roles',
        'permissions',
        'role_permissions',
        'user_roles',
        'user_scope_assignments',
        'cache',
        'cache_locks',
        'sessions',
        // Core system lookup / dropdown reference tables
        'countries',
        'currencies',
        'employment_statuses',
        'employment_types',
        'document_types',
        'document_verification_statuses',
        'leave_types',
        'pay_frequencies',
        'contact_types',
        'address_types',
        'relationships',
        'contract_types',
        'attendance_sources',
        'termination_reasons',
        'banks',
        'bank_account_types',
    ];

    public function handle(): int
    {
        if (! $this->option('force') && ! $this->confirm('This will permanently wipe all organization entities, employees, payroll, leave, attendance, recruitment, and audit logs (preserving system_settings, user logins, RBAC, and lookup types). Continue?')) {
            $this->warn('Operation cancelled.');

            return self::SUCCESS;
        }

        $dbName = DB::getDatabaseName();
        $rows = DB::select(
            "SELECT table_name AS tbl FROM information_schema.tables WHERE table_schema = ? AND table_type = 'BASE TABLE' ORDER BY table_name",
            [$dbName]
        );

        $truncated = [];
        $skipped = [];

        Schema::disableForeignKeyConstraints();

        try {
            foreach ($rows as $row) {
                $table = (string) ($row->tbl ?? '');
                if ($table === '') {
                    continue;
                }

                if (in_array($table, self::PRESERVED_TABLES, true)) {
                    $skipped[] = $table;

                    continue;
                }

                DB::table($table)->truncate();
                $truncated[] = $table;
            }
        } catch (Throwable $e) {
            Schema::enableForeignKeyConstraints();
            $this->error('Database wipe failed: '.$e->getMessage());

            return self::FAILURE;
        }

        Schema::enableForeignKeyConstraints();

        foreach (['avatars', 'private/documents'] as $dir) {
            if (Storage::disk('local')->exists($dir)) {
                Storage::disk('local')->deleteDirectory($dir);
            }
        }

        $this->info("Database wipe completed cleanly on '{$dbName}'.");
        $this->line('Preserved tables ('.count($skipped).'): '.implode(', ', $skipped));
        $this->line('Truncated tables ('.count($truncated).'): '.count($truncated).' tables emptied.');

        return self::SUCCESS;
    }
}
