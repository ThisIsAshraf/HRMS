<script setup lang="ts">
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { Badge } from '@/components/ui/badge';

const reportCatalog = [
    {
        key: 'employees',
        title: 'Employee Master & Demographics',
        sources: 'employments, persons, legal_entities, countries, employee_assignments',
        pulls: 'Employee number, name, gender, legal entity, country, branch, department, status, hire date, timezone.',
        bestFor: 'Headcount rosters, onboarding checks, entity/country verification.',
    },
    {
        key: 'payroll_summary',
        title: 'Payroll & Statutory Expenses',
        sources: 'payroll_runs, payroll_periods, currencies, legal_entities',
        pulls: 'Run number, period, currency, gross, deductions, net pay, employer cost, status.',
        bestFor: 'Finance reconciliation and run-rate reviews (requires compensation/payroll runs).',
    },
    {
        key: 'leave_balances',
        title: 'Leave Balances & Entitlements',
        sources: 'leave_entitlements, leave_types, employments',
        pulls: 'Entitled, carried-forward, used, and available days by leave year.',
        bestFor: 'Accrual audits and year-end carryover planning.',
    },
    {
        key: 'absences',
        title: 'Leave & Absence History',
        sources: 'leave_requests, leave_types, employments',
        pulls: 'Start/end dates, total days, leave type, and approval status.',
        bestFor: 'Absence trends and pending leave follow-ups.',
    },
    {
        key: 'attendance',
        title: 'Attendance, Late & Overtime',
        sources: 'attendance_records, employments',
        pulls: 'Work date, status, worked minutes, late minutes, overtime minutes.',
        bestFor: 'Shift discipline, tardiness, and overtime checks.',
    },
    {
        key: 'recruitment',
        title: 'Recruitment Pipeline & Offers',
        sources: 'applications, candidates, job_openings, application_stages',
        pulls: 'Entity, opening title, candidate contact, current stage, status.',
        bestFor: 'Hiring funnel conversion and requisition tracking.',
    },
    {
        key: 'performance',
        title: 'Performance Appraisals & PIPs',
        sources: 'performance_reviews, review_cycles, employments',
        pulls: 'Cycle, self/manager/final ratings, and review status.',
        bestFor: 'Calibration and appraisal completion tracking.',
    },
    {
        key: 'training',
        title: 'Training & Certifications',
        sources: 'employee_certifications, employments',
        pulls: 'Certification name, issuing authority, issued date, expiry date.',
        bestFor: 'Credential renewals and compliance readiness.',
    },
    {
        key: 'expenses',
        title: 'Expenses & Reimbursements',
        sources: 'expense_claims, currencies, employments',
        pulls: 'Claim number, title, currency, claimed vs. approved amounts, status.',
        bestFor: 'Reimbursement audits and department spend checks.',
    },
    {
        key: 'documents_expiry',
        title: 'Document & Visa Expiry',
        sources: 'employee_documents, document_types, employments',
        pulls: 'Document type, title, and upcoming/expired dates.',
        bestFor: 'Work permits, passports, and contract renewal alerts.',
    },
];
</script>

<template>
    <Card class="border-slate-300 bg-slate-50/70">
        <CardHeader class="pb-3">
            <div class="flex flex-wrap items-center justify-between gap-2">
                <CardTitle class="text-base text-slate-900">Admin Reporting Guide — What Pulls From Where</CardTitle>
                <Badge variant="secondary">RBAC Scoped</Badge>
            </div>
            <p class="text-xs text-slate-600">
                Every report respects your assigned Legal Entity / Manager scope and logs CSV and Excel (.xls) exports to the security audit trail.
            </p>
        </CardHeader>
        <CardContent class="space-y-4 text-xs">
            <div class="grid grid-cols-1 md:grid-cols-3 gap-3">
                <div class="rounded-lg border bg-white p-3 space-y-1">
                    <p class="font-semibold text-slate-900">1. Filter &amp; Generate</p>
                    <p class="text-slate-600">Pick <strong>Report Type</strong>, narrow by Entity, Branch, Department, Status, or Dates, then click <strong>Apply</strong>.</p>
                </div>
                <div class="rounded-lg border bg-white p-3 space-y-1">
                    <p class="font-semibold text-slate-900">2. Customize &amp; Drill Down</p>
                    <p class="text-slate-600">Use <strong>Columns</strong> and <strong>Saved Templates</strong> to save presets, or click country/department bars in charts to jump into the register.</p>
                </div>
                <div class="rounded-lg border bg-white p-3 space-y-1">
                    <p class="font-semibold text-slate-900">3. Export &amp; Print</p>
                    <p class="text-slate-600"><strong>Excel (.xls)</strong> and <strong>CSV Export</strong> apply active filters server-side; <strong>PDF Report</strong> opens print layout.</p>
                </div>
            </div>

            <div class="rounded-lg border bg-amber-50/80 border-amber-200 p-3 text-amber-950 space-y-1">
                <p class="font-semibold">Data Readiness Notes</p>
                <p>If <strong>Branch</strong> filtering returns 0 rows or <strong>Active Monthly Gross</strong> shows 0.00, verify that branch assignments and active compensation records are populated in the underlying HR/payroll tables—filters are not hiding existing rows intentionally.</p>
            </div>

            <div class="overflow-x-auto rounded-lg border bg-white">
                <table class="w-full text-left border-collapse">
                    <thead>
                        <tr class="border-b bg-slate-100 text-slate-700">
                            <th class="p-2.5 font-semibold">Report Type</th>
                            <th class="p-2.5 font-semibold">What It Pulls</th>
                            <th class="p-2.5 font-semibold">Source Tables</th>
                            <th class="p-2.5 font-semibold">Best For</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y">
                        <tr v-for="item in reportCatalog" :key="item.key" class="align-top hover:bg-slate-50">
                            <td class="p-2.5 font-semibold text-slate-900 whitespace-nowrap">{{ item.title }}</td>
                            <td class="p-2.5 text-slate-700">{{ item.pulls }}</td>
                            <td class="p-2.5 font-mono text-[11px] text-slate-500">{{ item.sources }}</td>
                            <td class="p-2.5 text-slate-600">{{ item.bestFor }}</td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </CardContent>
    </Card>
</template>
