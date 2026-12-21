<script setup lang="ts">
import { Card, CardContent, CardHeader, CardTitle } from "@/components/ui/card";
import { Badge } from "@/components/ui/badge";

const reportCatalog = [
    {
        key: "employees",
        title: "Employee Master & Demographics",
        sources: "employments, persons, legal_entities, companies, countries, employee_assignments, job_positions",
        pulls: "Employee number, name, configured gender label, DOB, company, entity, country, branch, department, job title, status, hire date, tenure, timezone.",
        bestFor: "Headcount rosters, title/gender/country filtering, onboarding audits.",
    },
    {
        key: "tenure_milestones",
        title: "Tenure, Anniversaries & Project Duration",
        sources: "employments, persons, companies, employee_project_assignments, projects",
        pulls: "Hire date, completed years/months, tenure band, next work anniversary & days left, next birthday, customer/project start & duration.",
        bestFor: "Long-service recognition, upcoming anniversary/birthday planning, client assignment tracking.",
    },
    {
        key: "profile_completeness",
        title: "HR Profile Completeness & Data Audit",
        sources: "employments, persons, employee_bank_accounts, person_identifiers, emergency_contacts, assignment_managers",
        pulls: "Flags active employees missing DOB, Gender, Bank Account, Gov/Tax ID, Emergency Contact, or Reporting Manager with completion score.",
        bestFor: "Post-import data hygiene so payroll, birthday, and org-chart reports stay 100% accurate.",
    },
    {
        key: "span_of_control",
        title: "Manager Span of Control & Hierarchy",
        sources: "assignment_managers, employee_assignments, employments, departments, job_positions",
        pulls: "Each manager's direct reports count by country, entity, department, and title.",
        bestFor: "Org design, manager workload balance, and reporting-line audits.",
    },
    {
        key: "attrition_retention",
        title: "Attrition, Separations & Rehire Eligibility",
        sources: "employee_terminations, termination_reasons, employments, departments, job_positions",
        pulls: "Hire date, last working date, exit date, tenure at exit, termination reason, rehire eligibility.",
        bestFor: "Turnover tracking and retention reviews.",
    },
    {
        key: "compensation_progression",
        title: "Initial vs. Current Salary & Promotion Growth",
        sources: "employee_compensations, salary_revision_history, employee_promotions, employee_assignments",
        pulls: "Initial basic/gross salary, current salary, FX-normalized base salary, total raise %, count of promotions with/without raise, and latest raise details.",
        bestFor: "Career growth audits, pay equity analysis, and compensation benchmarking.",
    },
    {
        key: "promotion_raise_events",
        title: "Promotions (With / Without Raise) & Salary Revision Ledger",
        sources: "employee_promotions, salary_revision_history, employee_compensations, job_positions",
        pulls: "Chronological ledger classifying Promotion With Raise, Promotion Without Raise (0%), and Merit Raises with org-prefixed event references and raise %.",
        bestFor: "HR leadership reviews, promotion governance, and budget reconciliation.",
    },
    {
        key: "payroll_summary",
        title: "Payroll & Statutory Expenses",
        sources: "payroll_runs, payroll_periods, currencies, legal_entities",
        pulls: "Run number, period, currency, gross, deductions, net pay, employer cost, status.",
        bestFor: "Finance reconciliation and run-rate reviews.",
    },
    {
        key: "leave_balances",
        title: "Leave Balances & Entitlements",
        sources: "leave_entitlements, leave_types, employments",
        pulls: "Entitled, carried-forward, used, and available days by leave year.",
        bestFor: "Accrual audits and year-end carryover planning.",
    },
    {
        key: "absences",
        title: "Leave & Absence History",
        sources: "leave_requests, leave_types, employments",
        pulls: "Start/end dates, total days, leave type, and approval status.",
        bestFor: "Absence trends and pending leave follow-ups.",
    },
    {
        key: "attendance",
        title: "Attendance, Late & Overtime",
        sources: "attendance_records, employments",
        pulls: "Work date, status, worked minutes, late minutes, overtime minutes.",
        bestFor: "Shift discipline, tardiness, and overtime checks.",
    },
    {
        key: "recruitment",
        title: "Recruitment Pipeline & Offers",
        sources: "applications, candidates, job_openings, application_stages",
        pulls: "Entity, opening title, candidate contact, current stage, status.",
        bestFor: "Hiring funnel conversion and requisition tracking.",
    },
    {
        key: "performance",
        title: "Performance Appraisals & PIPs",
        sources: "performance_reviews, review_cycles, employments",
        pulls: "Cycle, self/manager/final ratings, and review status.",
        bestFor: "Calibration and appraisal completion tracking.",
    },
    {
        key: "training",
        title: "Training & Certifications",
        sources: "employee_certifications, employments",
        pulls: "Certification name, issuing authority, issued date, expiry date.",
        bestFor: "Credential renewals and compliance readiness.",
    },
    {
        key: "expenses",
        title: "Expenses & Reimbursements",
        sources: "expense_claims, currencies, employments",
        pulls: "Claim number, title, currency, claimed vs. approved amounts, status.",
        bestFor: "Reimbursement audits and department spend checks.",
    },
    {
        key: "documents_expiry",
        title: "Document & Visa Expiry",
        sources: "employee_documents, document_types, employments",
        pulls: "Document type, title, expiry date, days remaining, and urgency bucket.",
        bestFor: "Work permits, passports, and contract renewal alerts.",
    },
];
</script>

<template>
    <Card class="border-slate-300 bg-slate-50/70">
        <CardHeader class="pb-3">
            <div class="flex flex-wrap items-center justify-between gap-2">
                <CardTitle class="text-base text-slate-900">
                    Admin Reporting Guide — What Pulls From Where
                </CardTitle>
                <Badge variant="secondary">RBAC Scoped</Badge>
            </div>
            <p class="text-xs text-slate-600">
                Every report respects your assigned Legal Entity / Manager scope, formats dates using Site Settings, prefixes exports with your Org Prefix, and logs CSV/Excel downloads to the security audit trail.
            </p>
        </CardHeader>
        <CardContent class="space-y-4 text-xs">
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
                        <tr
                            v-for="item in reportCatalog"
                            :key="item.key"
                            class="align-top hover:bg-slate-50"
                        >
                            <td class="p-2.5 font-semibold text-slate-900 whitespace-nowrap">
                                {{ item.title }}
                            </td>
                            <td class="p-2.5 text-slate-700">{{ item.pulls }}</td>
                            <td class="p-2.5 font-mono text-[11px] text-slate-500">
                                {{ item.sources }}
                            </td>
                            <td class="p-2.5 text-slate-600">{{ item.bestFor }}</td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </CardContent>
    </Card>
</template>
