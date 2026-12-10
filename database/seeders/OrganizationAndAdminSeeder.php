<?php

declare(strict_types=1);

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

class OrganizationAndAdminSeeder extends Seeder
{
    public function run(): void
    {
        $now = now('UTC');
        $currencies = DB::table('currencies')->pluck('id', 'code');
        $countries = DB::table('countries')->pluck('id', 'iso2');

        // 1. Parent Organization Group
        DB::table('organization_groups')->updateOrInsert(
            ['code' => 'NOOR-GRP'],
            [
                'uuid' => (string) Str::uuid(),
                'name' => 'Noor Staffing Group',
                'registration_number' => 'NSG-GLOBAL-001',
                'default_currency_id' => $currencies['USD'],
                'status' => 'active',
                'created_at' => $now,
                'updated_at' => $now,
            ]
        );
        $groupId = (int) DB::table('organization_groups')->where('code', 'NOOR-GRP')->value('id');

        // 2. Parent Holding Company
        DB::table('companies')->updateOrInsert(
            ['organization_group_id' => $groupId, 'code' => 'NSG-HQ'],
            [
                'uuid' => (string) Str::uuid(),
                'name' => 'Noor Staffing Group Holdings',
                'company_type' => 'parent',
                'status' => 'active',
                'created_at' => $now,
                'updated_at' => $now,
            ]
        );
        $parentCompanyId = (int) DB::table('companies')->where('code', 'NSG-HQ')->value('id');

        // 3. Six Country Subsidiaries, Legal Entities & Head Office Branches
        $entities = [
            ['iso2' => 'US', 'curr' => 'USD', 'tz' => 'America/New_York', 'comp_code' => 'NSG-US', 'comp_name' => 'Noor Staffing Group – USA', 'le_code' => 'LE-US-01', 'le_name' => 'Noor Staffing USA Inc.', 'branch_code' => 'BR-NYC', 'branch_name' => 'New York Headquarters'],
            ['iso2' => 'BD', 'curr' => 'BDT', 'tz' => 'Asia/Dhaka', 'comp_code' => 'NSG-BD', 'comp_name' => 'Noor Staffing Group – Bangladesh', 'le_code' => 'LE-BD-01', 'le_name' => 'Noor Staffing Bangladesh Ltd.', 'branch_code' => 'BR-DAC', 'branch_name' => 'Dhaka Corporate Office'],
            ['iso2' => 'PH', 'curr' => 'PHP', 'tz' => 'Asia/Manila', 'comp_code' => 'NSG-PH', 'comp_name' => 'Noor Staffing Group – Philippines', 'le_code' => 'LE-PH-01', 'le_name' => 'Noor Staffing Philippines Inc.', 'branch_code' => 'BR-MNL', 'branch_name' => 'Manila Operations Center'],
            ['iso2' => 'IN', 'curr' => 'INR', 'tz' => 'Asia/Kolkata', 'comp_code' => 'NSG-IN', 'comp_name' => 'Noor Staffing Group – India', 'le_code' => 'LE-IN-01', 'le_name' => 'Noor Staffing India Pvt. Ltd.', 'branch_code' => 'BR-BLR', 'branch_name' => 'Bengaluru Delivery Hub'],
            ['iso2' => 'PE', 'curr' => 'PEN', 'tz' => 'America/Lima', 'comp_code' => 'NSG-PE', 'comp_name' => 'Noor Staffing Group – Peru', 'le_code' => 'LE-PE-01', 'le_name' => 'Noor Staffing Peru S.A.C.', 'branch_code' => 'BR-LIM', 'branch_name' => 'Lima Branch'],
            ['iso2' => 'CO', 'curr' => 'COP', 'tz' => 'America/Bogota', 'comp_code' => 'NSG-CO', 'comp_name' => 'Noor Staffing Group – Colombia', 'le_code' => 'LE-CO-01', 'le_name' => 'Noor Staffing Colombia S.A.S.', 'branch_code' => 'BR-BOG', 'branch_name' => 'Bogota Branch'],
        ];

        foreach ($entities as $e) {
            DB::table('companies')->updateOrInsert(
                ['organization_group_id' => $groupId, 'code' => $e['comp_code']],
                [
                    'parent_company_id' => $parentCompanyId,
                    'uuid' => (string) Str::uuid(),
                    'name' => $e['comp_name'],
                    'company_type' => 'subsidiary',
                    'status' => 'active',
                    'created_at' => $now,
                    'updated_at' => $now,
                ]
            );
            $companyId = (int) DB::table('companies')->where('code', $e['comp_code'])->value('id');

            DB::table('legal_entities')->updateOrInsert(
                ['company_id' => $companyId, 'code' => $e['le_code']],
                [
                    'uuid' => (string) Str::uuid(),
                    'country_id' => $countries[$e['iso2']],
                    'legal_name' => $e['le_name'],
                    'base_currency_id' => $currencies[$e['curr']],
                    'timezone' => $e['tz'],
                    'status' => 'active',
                    'created_at' => $now,
                    'updated_at' => $now,
                ]
            );
            $legalEntityId = (int) DB::table('legal_entities')->where('code', $e['le_code'])->value('id');

            DB::table('branches')->updateOrInsert(
                ['legal_entity_id' => $legalEntityId, 'code' => $e['branch_code']],
                [
                    'uuid' => (string) Str::uuid(),
                    'country_id' => $countries[$e['iso2']],
                    'name' => $e['branch_name'],
                    'timezone' => $e['tz'],
                    'is_head_office' => true,
                    'status' => 'active',
                    'created_at' => $now,
                    'updated_at' => $now,
                ]
            );
        }

        // 4. Global Super Administrator Person & User Account
        $adminEmail = 'admin@noorstaffing.com';
        $existingUser = DB::table('users')->where('email', $adminEmail)->first();

        if (! $existingUser) {
            $personId = DB::table('persons')->insertGetId([
                'uuid' => (string) Str::uuid(),
                'first_name' => 'Global',
                'last_name' => 'Administrator',
                'preferred_name' => 'System Admin',
                'created_at' => $now,
                'updated_at' => $now,
            ]);

            $userId = DB::table('users')->insertGetId([
                'uuid' => (string) Str::uuid(),
                'person_id' => $personId,
                'name' => 'Global Administrator',
                'email' => $adminEmail,
                'email_verified_at' => $now,
                'password' => Hash::make('Admin@12345!'),
                'preferred_locale' => 'en',
                'timezone' => 'UTC',
                'is_active' => true,
                'mfa_enabled' => false,
                'created_at' => $now,
                'updated_at' => $now,
            ]);

            $superRoleId = (int) DB::table('roles')->where('code', 'global_super_admin')->value('id');

            DB::table('user_roles')->insert([
                'user_id' => $userId,
                'role_id' => $superRoleId,
                'created_at' => $now,
                'updated_at' => $now,
            ]);

            DB::table('user_scope_assignments')->insert([
                'user_id' => $userId,
                'role_id' => $superRoleId,
                'scope_type' => 'global',
                'scope_id' => null,
                'include_children' => true,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        } else {
            DB::table('users')->where('id', $existingUser->id)->update([
                'password' => Hash::make('Admin@12345!'),
                'is_active' => true,
                'updated_at' => $now,
            ]);
        }
    
            $usaEntityId = (int) DB::table('legal_entities')->where('code', 'LE-US-01')->value('id');
            $bdEntityId = (int) DB::table('legal_entities')->where('code', 'LE-BD-01')->value('id');
            if ($usaEntityId > 0) {
                DB::table('departments')->updateOrInsert(
                    ['legal_entity_id' => $usaEntityId, 'code' => 'ENG'],
                    ['uuid' => (string) \Illuminate\Support\Str::uuid(), 'name' => 'Engineering & Platform', 'status' => 'active', 'created_at' => now('UTC'), 'updated_at' => now('UTC')]
                );
                DB::table('departments')->updateOrInsert(
                    ['legal_entity_id' => $usaEntityId, 'code' => 'HR'],
                    ['uuid' => (string) \Illuminate\Support\Str::uuid(), 'name' => 'People & Talent Operations', 'status' => 'active', 'created_at' => now('UTC'), 'updated_at' => now('UTC')]
                );
            }
            if ($bdEntityId > 0) {
                DB::table('departments')->updateOrInsert(
                    ['legal_entity_id' => $bdEntityId, 'code' => 'OPS'],
                    ['uuid' => (string) \Illuminate\Support\Str::uuid(), 'name' => 'Global Delivery Operations', 'status' => 'active', 'created_at' => now('UTC'), 'updated_at' => now('UTC')]
                );
            }
}
}
