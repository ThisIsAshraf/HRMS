<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('permissions') || ! Schema::hasTable('roles') || ! Schema::hasTable('role_permissions')) {
            return;
        }

        $now = now('UTC');

        $permId = DB::table('permissions')->where('code', 'settings.manage')->value('id');
        if ($permId === null) {
            $permRow = [
                'code' => 'settings.manage',
                'module' => 'Administration',
                'name' => 'Manage System & Site Settings',
                'description' => 'Configure global branding, Command Dashboard, SMTP, SSO, backups, server limits, and system settings (Global Super Administrator only by default).',
            ];
            if (Schema::hasColumn('permissions', 'created_at')) {
                $permRow['created_at'] = $now;
                $permRow['updated_at'] = $now;
            }
            $permId = DB::table('permissions')->insertGetId($permRow);
        }

        // Assign settings.manage ONLY to Global Super Administrator by default (manageable in Role Permission Matrix)
        $superAdminRoleId = DB::table('roles')->where('code', 'global_super_admin')->value('id');
        if ($superAdminRoleId !== null) {
            $exists = DB::table('role_permissions')
                ->where('role_id', (int) $superAdminRoleId)
                ->where('permission_id', (int) $permId)
                ->exists();

            if (! $exists) {
                $pivotRow = [
                    'role_id' => (int) $superAdminRoleId,
                    'permission_id' => (int) $permId,
                ];
                if (Schema::hasColumn('role_permissions', 'created_at')) {
                    $pivotRow['created_at'] = $now;
                    $pivotRow['updated_at'] = $now;
                }
                DB::table('role_permissions')->insert($pivotRow);
            }
        }
    }

    public function down(): void
    {
        if (! Schema::hasTable('permissions')) {
            return;
        }

        $permId = DB::table('permissions')->where('code', 'settings.manage')->value('id');
        if ($permId !== null) {
            DB::table('role_permissions')->where('permission_id', (int) $permId)->delete();
            DB::table('permissions')->where('id', (int) $permId)->delete();
        }
    }
};
