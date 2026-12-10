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
    courses: Array<{ id: number; code: string; title: string; duration_hours: string }>;
    sessions: Array<{ id: number; course_title: string; start_utc: string }>;
    certifications: Array<{ id: number; employee_number: string; first_name: string; certification_name: string; issuing_authority: string }>;
    claims: Array<{ id: number; uuid: string; employee_number: string; first_name: string; title: string; total_claimed_amount: string; currency_code: string; status: string }>;
}>();

const cycleForm = useForm({ name: '2026 Annual Appraisal Cycle', period_start_date: '2026-01-01', period_end_date: '2026-12-31' });
const goalForm = useForm({ employment_id: props.employments[0]?.id ?? '', title: '99.95% System Uptime SLA', weight_percentage: 40, due_date: '2026-12-31' });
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
                <h1 class="text-2xl font-bold tracking-tight text-slate-900">Performance Appraisals, Training LMS & Multi-Item Expenses</h1>
                <p class="text-sm text-slate-500">Launch review cycles, score KPIs, schedule training courses, track certifications, and approve itemized expense claims.</p>
            </div>

            <div class="grid grid-cols-1 lg:grid-cols-3 gap-5">
                <Card>
                    <CardHeader><CardTitle class="text-base">1. Performance Cycle & KPIs</CardTitle></CardHeader>
                    <CardContent class="space-y-3">
                        <form class="space-y-2 border-b pb-3" @submit.prevent="cycleForm.post('/talent-expenses/review-cycles')">
                            <Input v-model="cycleForm.name" placeholder="Appraisal Cycle Name" class="text-xs" required />
                            <Button type="submit" size="sm">Launch Appraisal Cycle</Button>
                        </form>
                        <form class="space-y-2" @submit.prevent="goalForm.post('/talent-expenses/goals')">
                            <select v-model="goalForm.employment_id" class="w-full rounded-md border border-slate-300 px-2 py-1.5 text-xs">
                                <option v-for="e in employments" :key="e.id" :value="e.id">{{ e.employee_number }} - {{ e.first_name }}</option>
                            </select>
                            <Input v-model="goalForm.title" placeholder="KPI Goal Title" class="text-xs" required />
                            <Button type="submit" size="sm" variant="secondary">Assign KPI Goal</Button>
                        </form>
                    </CardContent>
                </Card>

                <Card>
                    <CardHeader><CardTitle class="text-base">2. Training Courses & Certifications</CardTitle></CardHeader>
                    <CardContent class="space-y-3">
                        <form class="space-y-2 border-b pb-3" @submit.prevent="courseForm.post('/talent-expenses/courses')">
                            <div class="grid grid-cols-2 gap-2">
                                <Input v-model="courseForm.code" placeholder="Course Code" class="text-xs" required />
                                <Input v-model="courseForm.title" placeholder="Course Title" class="text-xs" required />
                            </div>
                            <Button type="submit" size="sm">Publish Course & Session</Button>
                        </form>
                        <form class="space-y-2" @submit.prevent="certForm.post('/talent-expenses/certifications')">
                            <Input v-model="certForm.certification_name" placeholder="Certification Name" class="text-xs" required />
                            <Input v-model="certForm.issuing_authority" placeholder="Issuing Authority" class="text-xs" required />
                            <Button type="submit" size="sm" variant="secondary">Log Certification</Button>
                        </form>
                    </CardContent>
                </Card>

                <Card>
                    <CardHeader><CardTitle class="text-base">3. Multi-Item Expense Claim</CardTitle></CardHeader>
                    <CardContent>
                        <form class="space-y-2" @submit.prevent="claimForm.post('/talent-expenses/claims')">
                            <select v-model="claimForm.employment_id" class="w-full rounded-md border border-slate-300 px-2 py-1.5 text-xs">
                                <option v-for="e in employments" :key="e.id" :value="e.id">{{ e.employee_number }} - {{ e.first_name }}</option>
                            </select>
                            <Input v-model="claimForm.title" placeholder="Claim Title" class="text-xs" required />
                            <div class="grid grid-cols-2 gap-2">
                                <Input v-model="claimForm.description" placeholder="Line 1 Item" class="text-xs" required />
                                <Input v-model="claimForm.claimed_amount" type="number" step="0.01" class="text-xs" required />
                            </div>
                            <div class="grid grid-cols-2 gap-2">
                                <Input v-model="claimForm.second_description" placeholder="Line 2 Item (Optional)" class="text-xs" />
                                <Input v-model="claimForm.second_amount" type="number" step="0.01" class="text-xs" />
                            </div>
                            <Button type="submit" size="sm">Submit Multi-Item Claim</Button>
                        </form>
                    </CardContent>
                </Card>
            </div>

            <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
                <Card>
                    <CardHeader><CardTitle class="text-base">Active Appraisal Reviews ({{ reviews.length }}) & Courses ({{ courses.length }})</CardTitle></CardHeader>
                    <CardContent class="space-y-2 text-xs">
                        <div v-for="rev in reviews" :key="rev.uuid" class="p-2.5 rounded bg-slate-50 border flex items-center justify-between">
                            <span><strong>{{ rev.first_name }}</strong> ({{ rev.employee_number }}) · {{ rev.cycle_name }}</span>
                            <div class="flex items-center gap-2">
                                <Badge>{{ rev.status }} {{ rev.final_rating ? `(${rev.final_rating}/5)` : '' }}</Badge>
                                <Button v-if="rev.status !== 'completed'" size="sm" @click="router.post(`/talent-expenses/reviews/${rev.uuid}/rate`, { self_rating: 4.5, manager_rating: 4.8 })">Score 4.8/5</Button>
                            </div>
                        </div>
                    </CardContent>
                </Card>

                <Card>
                    <CardHeader><CardTitle class="text-base">Expense Claims Queue ({{ claims.length }})</CardTitle></CardHeader>
                    <CardContent class="space-y-2 text-xs">
                        <div v-for="c in claims" :key="c.uuid" class="p-2.5 rounded bg-slate-50 border flex items-center justify-between">
                            <div>
                                <p class="font-semibold">{{ c.title }} · {{ c.first_name }} ({{ c.employee_number }})</p>
                                <p class="text-slate-600">Total: <strong>{{ c.currency_code }} {{ c.total_claimed_amount }}</strong></p>
                            </div>
                            <div class="flex items-center gap-2">
                                <Badge>{{ c.status }}</Badge>
                                <Button v-if="c.status === 'submitted'" size="sm" @click="router.post(`/talent-expenses/claims/${c.uuid}/approve`)">Finance Approve</Button>
                            </div>
                        </div>
                    </CardContent>
                </Card>
            </div>
        </div>
    </AppLayout>
</template>
