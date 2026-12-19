<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Domains\EmployeeCore\Services\EmployeeAccountProvisioningService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

class SyncEmployeeAccountsCommand extends Command
{
    protected $signature = 'hrms:sync-accounts {--reset-defaults : Force reset non-admin employee (123456) and manager (654321) passwords to default}';

    protected $description = 'Provision and reconcile all employee (123456) and manager (654321) ESS/Manager login accounts';

    public function handle(EmployeeAccountProvisioningService $provisioning): int
    {
        $stats = $provisioning->repairExistingEmployeeAccounts();

        if ((bool) $this->option('reset-defaults')) {
            $managerRoleIds = DB::table('roles')
                ->whereIn('code', ['department_manager', 'reporting_manager'])
                ->pluck('id')
                ->map(static fn ($id): int => (int) $id)
                ->all();

            $protectedRoleIds = DB::table('roles')
                ->whereIn('code', [
                    'global_super_admin',
                    'global_hr_admin',
                    'regional_hr_manager',
                    'country_hr_manager',
                    'branch_hr_manager',
                    'payroll_admin',
                    'finance_officer',
                    'it_admin',
                    'auditor',
                ])
                ->pluck('id')
                ->map(static fn ($id): int => (int) $id)
                ->all();

            $empHash = Hash::make(EmployeeAccountProvisioningService::DEFAULT_EMPLOYEE_PASSWORD);
            $mgrHash = Hash::make(EmployeeAccountProvisioningService::DEFAULT_MANAGER_PASSWORD);

            $users = DB::table('users')
                ->whereNotNull('person_id')
                ->whereNull('deleted_at')
                ->get(['id', 'email', 'person_id']);

            $resetCount = 0;
            foreach ($users as $u) {
                if (strtolower(trim((string) $u->email)) === 'admin@noorstaffing.com') {
                    continue;
                }
                if ($protectedRoleIds !== [] && DB::table('user_roles')->where('user_id', $u->id)->whereIn('role_id', $protectedRoleIds)->exists()) {
                    continue;
                }
                if (DB::table('user_scope_assignments')->where('user_id', $u->id)->where('scope_type', 'global')->exists()) {
                    continue;
                }

                $empIds = DB::table('employments')
                    ->where('person_id', (int) $u->person_id)
                    ->whereNull('deleted_at')
                    ->pluck('id')
                    ->all();

                $hasDirectReports = $empIds !== [] && DB::table('assignment_managers')
                    ->whereIn('manager_employment_id', $empIds)
                    ->whereNull('effective_to')
                    ->exists();

                $hasMgrRole = $managerRoleIds !== [] && DB::table('user_roles')
                    ->where('user_id', $u->id)
                    ->whereIn('role_id', $managerRoleIds)
                    ->exists();

                $isMgr = $hasDirectReports || $hasMgrRole;

                DB::table('users')->where('id', $u->id)->update([
                    'password' => $isMgr ? $mgrHash : $empHash,
                    'is_active' => 1,
                    'updated_at' => now('UTC'),
                ]);
                $resetCount++;
            }

            $this->info("Reset default passwords (123456 staff / 654321 managers) for {$resetCount} non-admin account(s).");
        }

        $this->info(sprintf(
            'Synced employee accounts: %d created, %d verified/updated (%d managers, %d staff, %d protected admins skipped).',
            $stats['created'],
            $stats['updated'],
            $stats['managers'],
            $stats['employees'],
            $stats['skipped_admins']
        ));

        return self::SUCCESS;
    }
}
