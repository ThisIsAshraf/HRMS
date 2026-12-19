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

    protected $description = 'Truncate all HRMS transactional, organization, country/currency & demo data while preserving system_settings, admin@noorstaffing.com, RBAC, and core system types.';

    /**
     * Tables strictly preserved during data wipe.
     *
     * @var array<int, string>
     */
    private const PRESERVED_TABLES = [
        'migrations',
        'system_settings',
        'users',
        'mfa_methods',
        'user_identities',
        'password_reset_tokens',
        'personal_access_tokens',
        'permission_groups',
        'roles',
        'permissions',
        'role_permissions',
        'user_roles',
        'user_scope_assignments',
        'cache',
        'cache_locks',
        'sessions',
        // Core system enum/type lookup tables
        'time_zones',
        'identifier_types',
        'employment_statuses',
        'employment_types',
        'document_categories',
        'document_types',
        'document_verification_statuses',
        'leave_types',
        'pay_frequencies',
        'component_types',
        'calculation_methods',
        'payroll_adjustment_types',
        'payroll_payment_methods',
        'contact_types',
        'address_types',
        'relationships',
        'contract_types',
        'attendance_sources',
        'application_stages',
        'expense_categories',
        'termination_reasons',
        'banks',
        'bank_account_types',
        'translations',
    ];

    public function handle(): int
    {
        if (! $this->option('force') && ! $this->confirm('This will permanently wipe all organization entities, countries, currencies, employees, payroll, leave, attendance, recruitment, audit logs, and non-admin users (preserving only admin@noorstaffing.com, system_settings, RBAC, and core system types). Continue?')) {
            $this->warn('Operation cancelled.');

            return self::SUCCESS;
        }

        $driver = DB::getDriverName();
        $dbName = DB::getDatabaseName();

        if ($driver === 'sqlite') {
            $rows = DB::select("SELECT name AS tbl FROM sqlite_master WHERE type = 'table' AND name NOT LIKE 'sqlite_%' ORDER BY name");
        } else {
            $rows = DB::select(
                "SELECT table_name AS tbl FROM information_schema.tables WHERE table_schema = ? AND table_type = 'BASE TABLE' ORDER BY table_name",
                [$dbName]
            );
        }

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

            // Retain only admin@noorstaffing.com and clear dangling person_id / entity scopes
            $adminEmail = 'admin@noorstaffing.com';
            $adminUser = DB::table('users')->where('email', $adminEmail)->first();

            if ($adminUser) {
                if (Schema::hasTable('user_identities')) {
                    DB::table('user_identities')->where('user_id', '!=', $adminUser->id)->delete();
                }
                if (Schema::hasTable('mfa_methods')) {
                    DB::table('mfa_methods')->where('user_id', '!=', $adminUser->id)->delete();
                }

                $hasConfirmedTotp = Schema::hasTable('mfa_methods')
                    && DB::table('mfa_methods')
                    ->where('user_id', $adminUser->id)
                    ->where('method_type', 'totp')
                    ->whereNotNull('confirmed_at')
                    ->whereRaw('LENGTH(COALESCE(encrypted_secret, "")) >= 16')
                    ->exists();

                DB::table('users')->where('id', '!=', $adminUser->id)->delete();
                DB::table('users')->where('id', $adminUser->id)->update([
                    'person_id' => null,
                    'is_active' => true,
                    'mfa_enabled' => $hasConfirmedTotp,
                    'updated_at' => now('UTC'),
                ]);

                $superRoleId = (int) DB::table('roles')->where('code', 'global_super_admin')->value('id');
                DB::table('user_roles')->where('user_id', '!=', $adminUser->id)->delete();
                if ($superRoleId > 0) {
                    DB::table('user_roles')->updateOrInsert(
                        ['user_id' => $adminUser->id, 'role_id' => $superRoleId],
                        ['created_at' => now('UTC'), 'updated_at' => now('UTC')]
                    );
                }

                DB::table('user_scope_assignments')->delete();
                DB::table('user_scope_assignments')->insert([
                    'user_id' => $adminUser->id,
                    'role_id' => $superRoleId > 0 ? $superRoleId : null,
                    'scope_type' => 'global',
                    'scope_id' => null,
                    'include_children' => true,
                    'created_at' => now('UTC'),
                    'updated_at' => now('UTC'),
                ]);
            }
        } catch (Throwable $e) {
            Schema::enableForeignKeyConstraints();
            $this->error('Database wipe failed: ' . $e->getMessage());

            return self::FAILURE;
        }

        Schema::enableForeignKeyConstraints();

        foreach (['avatars', 'private/documents'] as $dir) {
            if (Storage::disk('local')->exists($dir)) {
                Storage::disk('local')->deleteDirectory($dir);
            }
        }

        $this->info("Database wipe completed cleanly on '{$dbName}'.");
        $this->line('Preserved tables (' . count($skipped) . '): ' . implode(', ', $skipped));
        $this->line('Truncated tables (' . count($truncated) . '): ' . count($truncated) . ' tables emptied.');
        $this->line('Retained sole user: admin@noorstaffing.com (Global Scope).');

        return self::SUCCESS;
    }
}
