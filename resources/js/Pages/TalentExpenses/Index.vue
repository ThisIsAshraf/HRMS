<script setup lang="ts">
import { router, useForm } from '@inertiajs/vue3';
import AppLayout from '@/Layouts/AppLayout.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { Badge } from '@/components/ui/badge';

const props = defineProps<{
    employments: Array<{ id: number; employee_number: string; first_name: string; last_name: string | null }>;
    expenseCategories: Array<{ id: number; code: string; name: string }>;
    reviewCycles: Array<{ id: number; name: string; period_start_date: string; period_end_date: string; status: string }>;
    reviews: Array<{ id: number; uuid: string; cycle_name: string; employee_number: string; first_name: string; final_rating: string | null; status: string }>;
    goals: Array<{ id: number; employee_number: string; first_name: string; title: string; weight_percentage: string }>;
    pips: Array<{ id: number; uuid: string; employee_number: string; first_name: string; title: string; start_date: string; end_date: string; status: string }>;
    devPlans: Array<{ id: number; uuid: string; employee_number: string; first_name: string; target_role_or_skill: string; status: string }>;
    employeeSkills: Array<{ id: number; employee_number: string; first_name: string; skill_code: string; skill_name: string; category: string; proficiency_level: number }>;
    courses: Array<{ id: number; code: string; title: string; duration_hours: string }>;
    sessions: Array<{ id: number; course_title: string; start_utc: string }>;
    certifications: Array<{ id: number; employee_number: string; first_name: string; certification_name: string; issuing_authority: string }>;
    claims: Array<{ id: number; uuid: string; employee_number: string; first_name: string; title: string; total_claimed_amount: string; currency_code: string; status: string }>;
}>();

const cycleForm = useForm({ name: '2026 Annual Appraisal Cycle', period_start_date: '2026-01-01', period_end_date: '2026-12-31' });
const goalForm = useForm({ employment_id: props.employments[0]?.id ?? '', title: '99.95% System Uptime SLA', weight_percentage: 40, due_date: '2026-12-31' });
const pipForm = useForm({
    employment_id: props.employments[0]?.id ?? '',
    title: '60-Day Delivery & Quality PIP',
    improvement_areas: 'Code review turnaround & test coverage',
    success_criteria: 'Zero Sev-1 regressions and 100% PR SLA',
    start_date: '2026-12-01',
    end_date: '2027-01-31',
});
const devPlanForm = useForm({
    employment_id: props.employments[0]?.id ?? '',
    target_role_or_skill: 'Staff Engineering Lead',
    action_plan: 'Lead cross-entity architecture guild & mentor 3 engineers',
    target_date: '2027-06-30',
});
const skillForm = useForm({
    employment_id: props.employments[0]?.id ?? '',
    skill_code: 'LARAVEL',
    skill_name: 'Laravel & Distributed Systems',
    category: 'Backend Architecture',
    proficiency_level: 5,
});
const courseForm = useForm({
    code: 'SEC-101',
    title: 'ISO-27001 & Data Privacy Compliance',
    duration_hours: 4,
    is_mandatory: true,
    start_utc: '2026-12-18 10:00:00',
    end_utc: '2026-12-18 14:00:00',
});
const certForm = useForm({
    employment_id: props.employments[0]?.id ?? '',
    certification_name: 'AWS Solutions Architect',
    issuing_authority: 'Amazon Web Services',
    issued_date: '2026-06-01',
});
const claimForm = useForm({
    employment_id: props.employments[0]?.id ?? '',
    title: 'Client On-Site Travel & Meals',
    expense_category_id: props.expenseCategories[0]?.id ?? '',
    expense_date: '2026-12-10',
    description: 'Flight & Airport Transfer',
    claimed_amount: 320,
    second_description: 'Client Dinner',
    second_amount: 85,
});
</script>

<template>
    <AppLayout>
        <div class="space-y-6">
            <div>
                <h1 class="text-2xl font-bold tracking-tight text-slate-900">Performance, PIPs, Development Plans, Skills Matrix, Training & Expenses</h1>
                <p class="text-sm text-slate-500">Appraisals, KPIs, PIPs, Individual Development Plans, Skills Matrix, LMS courses, certifications, and two-tier expense approvals.</p>
            </div>

            <!-- Row 1: Appraisals, PIPs & Development Plans -->
            <div class="grid grid-cols-1 lg:grid-cols-3 gap-5 text-xs">
                <Card>
                    <CardHeader><CardTitle class="text-base">1. Performance Cycle & KPIs</CardTitle></CardHeader>
                    <CardContent class="space-y-2.5">
                        <form class="space-y-1.5 border-b pb-2.5" @submit.prevent="cycleForm.post('/talent-expenses/review-cycles')">
                            <Input v-model="cycleForm.name" placeholder="Appraisal Cycle Name" required />
                            <Button type="submit" size="sm">Launch Appraisal Cycle</Button>
                        </form>
                        <form class="space-y-1.5" @submit.prevent="goalForm.post('/talent-expenses/goals')">
                            <select v-model="goalForm.employment_id" class="w-full rounded-md border border-slate-300 px-2 py-1.5">
                                <option v-for="e in employments" :key="e.id" :value="e.id">{{ e.employee_number }} - {{ e.first_name }}</option>
                            </select>
                            <Input v-model="goalForm.title" placeholder="KPI Goal Title" required />
                            <Button type="submit" size="sm" variant="secondary">Assign KPI Goal</Button>
                        </form>
                    </CardContent>
                </Card>

                <Card>
                    <CardHeader><CardTitle class="text-base">2. Performance Improvement Plan (PIP)</CardTitle></CardHeader>
                    <CardContent>
                        <form class="space-y-1.5" @submit.prevent="pipForm.post('/talent-expenses/pips')">
                            <select v-model="pipForm.employment_id" class="w-full rounded-md border border-slate-300 px-2 py-1.5">
                                <option v-for="e in employments" :key="e.id" :value="e.id">{{ e.employee_number }} - {{ e.first_name }}</option>
                            </select>
                            <Input v-model="pipForm.title" placeholder="PIP Title" required />
                            <Input v-model="pipForm.improvement_areas" placeholder="Improvement Areas" required />
                            <Input v-model="pipForm.success_criteria" placeholder="Success Criteria" required />
                            <Button type="submit" size="sm" variant="destructive">Create Active PIP</Button>
                        </form>
                    </CardContent>
                </Card>

                <Card>
                    <CardHeader><CardTitle class="text-base">3. Development Plan & Skills Matrix</CardTitle></CardHeader>
                    <CardContent class="space-y-2.5">
                        <form class="space-y-1.5 border-b pb-2.5" @submit.prevent="devPlanForm.post('/talent-expenses/development-plans')">
                            <Input v-model="devPlanForm.target_role_or_skill" placeholder="Target Role / Growth Path" required />
                            <Input v-model="devPlanForm.action_plan" placeholder="Action Plan" required />
                            <Button type="submit" size="sm">Save Development Plan</Button>
                        </form>
                        <form class="space-y-1.5" @submit.prevent="skillForm.post('/talent-expenses/skills')">
                            <div class="grid grid-cols-3 gap-1.5">
                                <Input v-model="skillForm.skill_code" placeholder="Code" required />
                                <Input v-model="skillForm.skill_name" placeholder="Skill Name" required />
                                <Input v-model="skillForm.proficiency_level" type="number" min="1" max="5" required />
                            </div>
                            <Button type="submit" size="sm" variant="secondary">Log Skill Level (1-5)</Button>
                        </form>
                    </CardContent>
                </Card>
            </div>

            <!-- Row 2: Training LMS & Two-Tier Multi-Item Expenses -->
            <div class="grid grid-cols-1 lg:grid-cols-2 gap-6 text-xs">
                <Card>
                    <CardHeader><CardTitle class="text-base">Training Programmes, Certifications & Skills Matrix ({{ employeeSkills.length }})</CardTitle></CardHeader>
                    <CardContent class="space-y-3">
                        <div class="grid grid-cols-2 gap-3 border-b pb-3">
                            <form class="space-y-1.5" @submit.prevent="courseForm.post('/talent-expenses/courses')">
                                <Input v-model="courseForm.code" placeholder="Course Code" required />
                                <Input v-model="courseForm.title" placeholder="Course Title" required />
                                <Button type="submit" size="sm">Publish Course</Button>
                            </form>
                            <form class="space-y-1.5" @submit.prevent="certForm.post('/talent-expenses/certifications')">
                                <Input v-model="certForm.certification_name" placeholder="Certification Name" required />
                                <Input v-model="certForm.issuing_authority" placeholder="Issuing Authority" required />
                                <Button type="submit" size="sm" variant="secondary">Log Certification</Button>
                            </form>
                        </div>
                        <div v-for="sk in employeeSkills" :key="sk.id" class="p-2 rounded bg-slate-50 border flex justify-between">
                            <span><strong>{{ sk.first_name }}</strong> ({{ sk.employee_number }}) · {{ sk.skill_name }} ({{ sk.category }})</span>
                            <Badge>Level {{ sk.proficiency_level }}/5</Badge>
                        </div>
                        <div v-for="pip in pips" :key="pip.uuid" class="p-2 rounded bg-red-50/50 border flex justify-between">
                            <span>PIP: <strong>{{ pip.first_name }}</strong> — {{ pip.title }}</span>
                            <Badge variant="destructive">{{ pip.status }}</Badge>
                        </div>
                    </CardContent>
                </Card>

                <Card>
                    <CardHeader><CardTitle class="text-base">Multi-Item Expense Claims & Two-Tier Approval ({{ claims.length }})</CardTitle></CardHeader>
                    <CardContent class="space-y-3">
                        <form class="space-y-1.5 border-b pb-3" @submit.prevent="claimForm.post('/talent-expenses/claims')">
                            <div class="grid grid-cols-2 gap-2">
                                <select v-model="claimForm.employment_id" class="rounded-md border border-slate-300 px-2 py-1.5">
                                    <option v-for="e in employments" :key="e.id" :value="e.id">{{ e.employee_number }} - {{ e.first_name }}</option>
                                </select>
                                <Input v-model="claimForm.title" placeholder="Claim Title" required />
                            </div>
                            <div class="grid grid-cols-2 gap-2">
                                <Input v-model="claimForm.description" placeholder="Line 1 Item" required />
                                <Input v-model="claimForm.claimed_amount" type="number" step="0.01" required />
                            </div>
                            <Button type="submit" size="sm">Submit Expense Claim</Button>
                        </form>
                        <div v-for="c in claims" :key="c.uuid" class="p-2.5 rounded bg-slate-50 border flex items-center justify-between">
                            <div>
                                <p class="font-semibold">{{ c.title }} · {{ c.first_name }} ({{ c.employee_number }})</p>
                                <p class="text-slate-600">Total: <strong>{{ c.currency_code }} {{ c.total_claimed_amount }}</strong></p>
                            </div>
                            <div class="flex items-center gap-1.5">
                                <Badge>{{ c.status }}</Badge>
                                <Button v-if="c.status === 'submitted'" size="sm" variant="outline" @click="router.post(`/talent-expenses/claims/${c.uuid}/manager-approve`)">Manager Approve</Button>
                                <Button v-if="c.status === 'submitted' || c.status === 'manager_approved'" size="sm" @click="router.post(`/talent-expenses/claims/${c.uuid}/approve`)">Finance Approve</Button>
                            </div>
                        </div>
                    </CardContent>
                </Card>
            </div>
        </div>
    </AppLayout>
</template>
