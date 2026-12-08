<?php

declare(strict_types=1);

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class RolesAndPermissionsSeeder extends Seeder
{
    public function run(): void
    {
        $now = now('UTC');

        $groups = [
            ['code' => 'organization', 'name' => 'Organization Management', 'sort_order' => 1],
            ['code' => 'employee', 'name' => 'Employee Core & Lifecycle', 'sort_order' => 2],
            ['code' => 'documents', 'name' => 'Personal Documents', 'sort_order' => 3],
            ['code' => 'banking', 'name' => 'Banking & Payments', 'sort_order' => 4],
            ['code' => 'payroll', 'name' => 'Compensation & Payroll', 'sort_order' => 5],
            ['code' => 'leave_attendance', 'name' => 'Leave & Attendance', 'sort_order' => 6],
            ['code' => 'talent', 'name' => 'Recruitment, Performance & Training', 'sort_order' => 7],
            ['code' => 'expenses', 'name' => 'Expenses & Reimbursements', 'sort_order' => 8],
            ['code' => 'admin_security', 'name' => 'Administration, RBAC & Audit', 'sort_order' => 9],
        ];

        foreach ($groups as $g) {
            DB::table('permission_groups')->updateOrInsert(['code' => $g['code']], array_merge($g, ['created_at' => $now, 'updated_at' => $now]));
        }

        $groupMap = DB::table('permission_groups')->pluck('id', 'code');

        $permissions = [
            // Organization
            ['group' => 'organization', 'code' => 'org.view', 'name' => 'View Organization Structure', 'module' => 'Organization', 'field' => false],
            ['group' => 'organization', 'code' => 'org.manage', 'name' => 'Manage Companies, Entities & Branches', 'module' => 'Organization', 'field' => false],
            // Employee
            ['group' => 'employee', 'code' => 'employee.view', 'name' => 'View Employee Profiles', 'module' => 'EmployeeCore', 'field' => false],
            ['group' => 'employee', 'code' => 'employee.create', 'name' => 'Create & Onboard Employees', 'module' => 'EmployeeCore', 'field' => false],
            ['group' => 'employee', 'code' => 'employee.update', 'name' => 'Update Employee Records & Assignments', 'module' => 'EmployeeCore', 'field' => false],
            ['group' => 'employee', 'code' => 'employee.terminate', 'name' => 'Process Transfers & Terminations', 'module' => 'EmployeeCore', 'field' => false],
            ['group' => 'employee', 'code' => 'employee.pii.unmasked', 'name' => 'View Unmasked NID / SSN / Passport Numbers', 'module' => 'Identity', 'field' => true],
            // Documents
            ['group' => 'documents', 'code' => 'documents.view', 'name' => 'View & Download Employee Documents', 'module' => 'Documents', 'field' => false],
            ['group' => 'documents', 'code' => 'documents.manage', 'name' => 'Upload & Verify Employee Documents', 'module' => 'Documents', 'field' => false],
            // Banking
            ['group' => 'banking', 'code' => 'banking.view.masked', 'name' => 'View Masked Bank Details', 'module' => 'Banking', 'field' => true],
            ['group' => 'banking', 'code' => 'banking.view.unmasked', 'name' => 'View Unmasked Bank Account / IBAN', 'module' => 'Banking', 'field' => true],
            ['group' => 'banking', 'code' => 'banking.manage', 'name' => 'Approve & Verify Employee Bank Accounts', 'module' => 'Banking', 'field' => false],
            // Payroll & Compensation
            ['group' => 'payroll', 'code' => 'compensation.view', 'name' => 'View Employee Salary & Compensation', 'module' => 'Compensation', 'field' => true],
            ['group' => 'payroll', 'code' => 'compensation.manage', 'name' => 'Manage Salary Structures & Revisions', 'module' => 'Compensation', 'field' => false],
            ['group' => 'payroll', 'code' => 'payroll.process', 'name' => 'Create & Calculate Payroll Runs', 'module' => 'Payroll', 'field' => false],
            ['group' => 'payroll', 'code' => 'payroll.approve', 'name' => 'Approve & Finalize Payroll Runs', 'module' => 'Payroll', 'field' => false],
            ['group' => 'payroll', 'code' => 'payroll.disburse', 'name' => 'Initiate Payment Batches & Reconcile', 'module' => 'Payroll', 'field' => false],
            // Leave & Attendance
            ['group' => 'leave_attendance', 'code' => 'leave.view', 'name' => 'View Leave Balances & Requests', 'module' => 'Leave', 'field' => false],
            ['group' => 'leave_attendance', 'code' => 'leave.approve', 'name' => 'Approve or Reject Leave Requests', 'module' => 'Leave', 'field' => false],
            ['group' => 'leave_attendance', 'code' => 'leave.policy.manage', 'name' => 'Manage Leave Policies & Holiday Calendars', 'module' => 'Leave', 'field' => false],
            ['group' => 'leave_attendance', 'code' => 'attendance.view', 'name' => 'View Attendance & Timesheets', 'module' => 'Attendance', 'field' => false],
            ['group' => 'leave_attendance', 'code' => 'attendance.approve', 'name' => 'Approve Attendance Corrections & Overtime', 'module' => 'Attendance', 'field' => false],
            // Talent
            ['group' => 'talent', 'code' => 'recruitment.manage', 'name' => 'Manage Requisitions, Candidates & Offers', 'module' => 'Recruitment', 'field' => false],
            ['group' => 'talent', 'code' => 'performance.manage', 'name' => 'Manage Review Cycles, KPIs & PIPs', 'module' => 'Performance', 'field' => false],
            ['group' => 'talent', 'code' => 'training.manage', 'name' => 'Manage Training Courses & Certifications', 'module' => 'Training', 'field' => false],
            // Expenses
            ['group' => 'expenses', 'code' => 'expenses.approve.manager', 'name' => 'Approve Team Expense Claims', 'module' => 'Expenses', 'field' => false],
            ['group' => 'expenses', 'code' => 'expenses.approve.finance', 'name' => 'Finance Approve & Reimburse Expenses', 'module' => 'Expenses', 'field' => false],
            // Admin & Security
            ['group' => 'admin_security', 'code' => 'reports.view', 'name' => 'View & Export HR Reports', 'module' => 'Reporting', 'field' => false],
            ['group' => 'admin_security', 'code' => 'workflows.manage', 'name' => 'Configure Dynamic Approval Workflows', 'module' => 'Workflow', 'field' => false],
            ['group' => 'admin_security', 'code' => 'forms.manage', 'name' => 'Configure Custom Fields & Dynamic Forms', 'module' => 'Administration', 'field' => false],
            ['group' => 'admin_security', 'code' => 'rbac.manage', 'name' => 'Manage Users, Roles & Organizational Scopes', 'module' => 'Administration', 'field' => false],
            ['group' => 'admin_security', 'code' => 'audit.view', 'name' => 'View Immutable Audit & Security Logs', 'module' => 'Administration', 'field' => false],
            // Self-Service
            ['group' => 'employee', 'code' => 'ess.access', 'name' => 'Access Employee Self-Service Portal', 'module' => 'EmployeeCore', 'field' => false],
        ];

        foreach ($permissions as $p) {
            DB::table('permissions')->updateOrInsert(
                ['code' => $p['code']],
                [
                    'permission_group_id' => $groupMap[$p['group']],
                    'name' => $p['name'],
                    'module' => $p['module'],
                    'is_field_level' => $p['field'],
                    'created_at' => $now,
                    'updated_at' => $now,
                ]
            );
        }

        $allPermissionIds = DB::table('permissions')->pluck('id', 'code');

        // 11 Enterprise System Roles (Section 14B)
        $roles = [
            'global_super_admin' => ['name' => 'Global Super Administrator', 'perms' => $allPermissionIds->keys()->all()],
            'global_hr_admin' => ['name' => 'Global HR Administrator', 'perms' => ['org.view', 'org.manage', 'employee.view', 'employee.create', 'employee.update', 'employee.terminate', 'employee.pii.unmasked', 'documents.view', 'documents.manage', 'banking.view.masked', 'compensation.view', 'compensation.manage', 'leave.view', 'leave.approve', 'leave.policy.manage', 'attendance.view', 'attendance.approve', 'recruitment.manage', 'performance.manage', 'training.manage', 'reports.view', 'workflows.manage', 'forms.manage', 'ess.access']],
            'country_hr_manager' => ['name' => 'Country HR Manager', 'perms' => ['org.view', 'employee.view', 'employee.create', 'employee.update', 'employee.terminate', 'employee.pii.unmasked', 'documents.view', 'documents.manage', 'banking.view.masked', 'banking.manage', 'compensation.view', 'compensation.manage', 'leave.view', 'leave.approve', 'leave.policy.manage', 'attendance.view', 'attendance.approve', 'recruitment.manage', 'performance.manage', 'training.manage', 'reports.view', 'ess.access']],
            'branch_hr_manager' => ['name' => 'Branch HR Manager', 'perms' => ['org.view', 'employee.view', 'employee.create', 'employee.update', 'documents.view', 'documents.manage', 'leave.view', 'leave.approve', 'attendance.view', 'attendance.approve', 'recruitment.manage', 'training.manage', 'reports.view', 'ess.access']],
            'payroll_admin' => ['name' => 'Payroll Administrator', 'perms' => ['org.view', 'employee.view', 'banking.view.masked', 'banking.view.unmasked', 'banking.manage', 'compensation.view', 'compensation.manage', 'payroll.process', 'payroll.approve', 'leave.view', 'attendance.view', 'reports.view', 'ess.access']],
            'finance_officer' => ['name' => 'Finance Officer', 'perms' => ['org.view', 'employee.view', 'banking.view.masked', 'banking.view.unmasked', 'compensation.view', 'payroll.approve', 'payroll.disburse', 'expenses.approve.finance', 'reports.view', 'ess.access']],
            'department_manager' => ['name' => 'Department Manager', 'perms' => ['org.view', 'employee.view', 'leave.view', 'leave.approve', 'attendance.view', 'attendance.approve', 'performance.manage', 'expenses.approve.manager', 'reports.view', 'ess.access']],
            'reporting_manager' => ['name' => 'Reporting Manager', 'perms' => ['employee.view', 'leave.view', 'leave.approve', 'attendance.view', 'attendance.approve', 'performance.manage', 'expenses.approve.manager', 'ess.access']],
            'employee' => ['name' => 'Employee', 'perms' => ['ess.access']],
            'auditor' => ['name' => 'Auditor', 'perms' => ['org.view', 'employee.view', 'documents.view', 'banking.view.masked', 'compensation.view', 'leave.view', 'attendance.view', 'reports.view', 'audit.view']],
            'it_admin' => ['name' => 'IT Administrator', 'perms' => ['org.view', 'rbac.manage', 'workflows.manage', 'forms.manage', 'audit.view', 'ess.access']],
        ];

        foreach ($roles as $code => $config) {
            DB::table('roles')->updateOrInsert(
                ['code' => $code],
                [
                    'name' => $config['name'],
                    'is_system_role' => true,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]
            );

            $roleId = (int) DB::table('roles')->where('code', $code)->value('id');
            DB::table('role_permissions')->where('role_id', $roleId)->delete();

            $pivotRows = [];
            foreach ($config['perms'] as $permCode) {
                if (isset($allPermissionIds[$permCode])) {
                    $pivotRows[] = [
                        'role_id' => $roleId,
                        'permission_id' => $allPermissionIds[$permCode],
                    ];
                }
            }
            if ($pivotRows !== []) {
                DB::table('role_permissions')->insert($pivotRows);
            }
        }
    }
}
