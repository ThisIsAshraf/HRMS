<script setup lang="ts">
import { router, useForm } from '@inertiajs/vue3';
import AppLayout from '@/Layouts/AppLayout.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { Badge } from '@/components/ui/badge';

const props = defineProps<{
    legalEntities: Array<{ id: number; code: string; legal_name: string }>;
    branches: Array<{ id: number; legal_entity_id: number; name: string }>;
    departments: Array<{ id: number; legal_entity_id: number; name: string }>;
    jobPositions: Array<{ id: number; legal_entity_id: number; title: string }>;
    openings: Array<{ id: number; title: string; requisition_code: string; legal_entity_code: string; status: string }>;
    applications: Array<{ id: number; uuid: string; first_name: string; last_name: string | null; primary_email: string; opening_title: string; stage_code: string; stage_name: string }>;
    interviews: Array<{ id: number; first_name: string; last_name: string | null; opening_title: string; round_name: string; interview_mode: string; scheduled_start_utc: string; status: string }>;
    offers: Array<{ id: number; uuid: string; first_name: string; last_name: string | null; opening_title: string; offered_gross_salary: string; currency_code: string; proposed_joining_date: string; status: string }>;
    onboardingTasks: Array<{ id: number; task_title: string; employee_number: string; first_name: string; status: string; due_date: string | null }>;
    exitClearances: Array<{ id: number; offboarding_uuid: string; department_or_area: string; clearance_item: string; employee_number: string; first_name: string; status: string }>;
    finalSettlements: Array<{ id: number; employee_number: string; first_name: string; net_settlement_amount: string; currency_code: string; status: string }>;
}>();

const openingForm = useForm({
    legal_entity_id: props.legalEntities[0]?.id ?? '',
    branch_id: props.branches[0]?.id ?? '',
    department_id: props.departments[0]?.id ?? '',
    job_position_id: props.jobPositions[0]?.id ?? '',
    requisition_code: 'REQ-2026-01',
    title: 'Senior Full-Stack Engineer',
    headcount_requested: 1,
    description: 'Enterprise HRMS & multi-country payroll platform engineering.',
});

const appForm = useForm({
    job_opening_id: props.openings[0]?.id ?? '',
    first_name: '',
    last_name: '',
    primary_email: '',
    source: 'LinkedIn',
});

const interviewForm = useForm({
    application_id: props.applications[0]?.id ?? '',
    round_name: 'Technical Architecture Round',
    interview_mode: 'video',
    scheduled_start_utc: '2026-12-15 14:00:00',
    scheduled_end_utc: '2026-12-15 15:00:00',
    timezone: 'UTC',
    meeting_link_or_location: 'https://meet.google.com/noor-hrms',
});

const offerForm = useForm({
    application_id: props.applications[0]?.id ?? '',
    offered_gross_salary: 95000,
    proposed_joining_date: '2027-01-01',
    offer_expiry_date: '2026-12-25',
});

const hireOffer = (offerUuid: string): void => {
    const branchId = props.branches[0]?.id;
    if (!branchId) return;
    router.post(`/recruitment/offers/${offerUuid}/hire`, {
        employee_number: `EMP-${Math.floor(1000 + Math.random() * 9000)}`,
        branch_id: branchId,
    });
};
</script>

<template>
    <AppLayout>
        <div class="space-y-6">
            <div>
                <h1 class="text-2xl font-bold tracking-tight text-slate-900">Recruitment (ATS), Interviews, Offers & Lifecycle Boards</h1>
                <p class="text-sm text-slate-500">End-to-end hiring pipeline, interview scheduling, offer-to-hire conversion, onboarding tasks, and exit clearances.</p>
            </div>

            <!-- Row 1: Requisition, Candidate Application, Interview & Offer -->
            <div class="grid grid-cols-1 lg:grid-cols-3 gap-5">
                <Card>
                    <CardHeader><CardTitle class="text-base">1. Publish Job Requisition</CardTitle></CardHeader>
                    <CardContent>
                        <form class="space-y-2" @submit.prevent="openingForm.post('/recruitment/openings')">
                            <select v-model="openingForm.legal_entity_id" class="w-full rounded-md border border-slate-300 px-2 py-1.5 text-xs">
                                <option v-for="le in legalEntities" :key="le.id" :value="le.id">{{ le.code }} - {{ le.legal_name }}</option>
                            </select>
                            <div class="grid grid-cols-2 gap-2">
                                <select v-model="openingForm.department_id" class="rounded-md border border-slate-300 px-2 py-1.5 text-xs">
                                    <option v-for="d in departments" :key="d.id" :value="d.id">{{ d.name }}</option>
                                </select>
                                <select v-model="openingForm.job_position_id" class="rounded-md border border-slate-300 px-2 py-1.5 text-xs">
                                    <option v-for="p in jobPositions" :key="p.id" :value="p.id">{{ p.title }}</option>
                                </select>
                            </div>
                            <Input v-model="openingForm.title" placeholder="Role Title" class="text-xs" required />
                            <Button type="submit" size="sm">Publish Opening</Button>
                        </form>
                    </CardContent>
                </Card>

                <Card>
                    <CardHeader><CardTitle class="text-base">2. Add Candidate Application</CardTitle></CardHeader>
                    <CardContent>
                        <form class="space-y-2" @submit.prevent="appForm.post('/recruitment/applications', { onSuccess: () => appForm.reset('first_name', 'last_name', 'primary_email') })">
                            <select v-model="appForm.job_opening_id" class="w-full rounded-md border border-slate-300 px-2 py-1.5 text-xs" required>
                                <option v-for="o in openings" :key="o.id" :value="o.id">{{ o.title }} ({{ o.legal_entity_code }})</option>
                            </select>
                            <div class="grid grid-cols-2 gap-2">
                                <Input v-model="appForm.first_name" placeholder="First Name" class="text-xs" required />
                                <Input v-model="appForm.last_name" placeholder="Last Name" class="text-xs" />
                            </div>
                            <Input v-model="appForm.primary_email" type="email" placeholder="candidate@example.com" class="text-xs" required />
                            <Button type="submit" size="sm" :disabled="openings.length === 0">Add Candidate</Button>
                        </form>
                    </CardContent>
                </Card>

                <Card>
                    <CardHeader><CardTitle class="text-base">3. Schedule Interview & Extend Offer</CardTitle></CardHeader>
                    <CardContent class="space-y-3">
                        <form class="space-y-1.5 border-b pb-2.5" @submit.prevent="interviewForm.post('/recruitment/interviews')">
                            <select v-model="interviewForm.application_id" class="w-full rounded-md border border-slate-300 px-2 py-1 text-xs" required>
                                <option v-for="a in applications" :key="a.id" :value="a.id">{{ a.first_name }} {{ a.last_name }} ({{ a.opening_title }})</option>
                            </select>
                            <Input v-model="interviewForm.round_name" placeholder="Round Name" class="text-xs" required />
                            <Button type="submit" size="sm" variant="secondary" :disabled="applications.length === 0">Schedule Interview</Button>
                        </form>
                        <form class="space-y-1.5" @submit.prevent="offerForm.post('/recruitment/offers')">
                            <div class="grid grid-cols-2 gap-2">
                                <Input v-model="offerForm.offered_gross_salary" type="number" placeholder="Gross Salary" class="text-xs" required />
                                <Input v-model="offerForm.proposed_joining_date" type="date" class="text-xs" required />
                            </div>
                            <Button type="submit" size="sm" :disabled="applications.length === 0">Extend Offer</Button>
                        </form>
                    </CardContent>
                </Card>
            </div>

            <!-- Row 2: Pipeline, Offers & Onboarding/Offboarding Boards -->
            <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
                <Card>
                    <CardHeader><CardTitle class="text-base">Candidate Pipeline & Active Offers</CardTitle></CardHeader>
                    <CardContent class="space-y-3 text-xs">
                        <div v-for="a in applications" :key="a.uuid" class="p-2.5 rounded bg-slate-50 border flex items-center justify-between">
                            <div>
                                <p class="font-semibold">{{ a.first_name }} {{ a.last_name }} · {{ a.opening_title }}</p>
                                <p class="text-slate-500">{{ a.primary_email }}</p>
                            </div>
                            <div class="flex items-center gap-1.5">
                                <Badge variant="outline">{{ a.stage_name }}</Badge>
                                <Button size="sm" variant="secondary" @click="router.post(`/recruitment/applications/${a.uuid}/stage`, { stage_code: 'interview' })">Interview</Button>
                            </div>
                        </div>

                        <div v-if="offers.length > 0" class="border-t pt-2 space-y-1.5">
                            <p class="font-semibold text-slate-700">Extended Job Offers ({{ offers.length }})</p>
                            <div v-for="of in offers" :key="of.uuid" class="p-2.5 rounded bg-emerald-50/60 border flex items-center justify-between">
                                <span><strong>{{ of.first_name }} {{ of.last_name }}</strong> · {{ of.currency_code }} {{ of.offered_gross_salary }}</span>
                                <Button v-if="of.status !== 'accepted'" size="sm" @click="hireOffer(of.uuid)">Accept & Convert to Employee</Button>
                                <Badge v-else>Hired</Badge>
                            </div>
                        </div>
                    </CardContent>
                </Card>

                <Card>
                    <CardHeader><CardTitle class="text-base">Onboarding Tasks & Offboarding Clearances</CardTitle></CardHeader>
                    <CardContent class="space-y-3 text-xs">
                        <div>
                            <p class="font-semibold text-slate-700 mb-1">Onboarding Checklist Tasks ({{ onboardingTasks.length }})</p>
                            <div v-for="t in onboardingTasks" :key="t.id" class="p-2 rounded bg-slate-50 border flex justify-between items-center mb-1">
                                <span>{{ t.first_name }} ({{ t.employee_number }}): <strong>{{ t.task_title }}</strong></span>
                                <Button v-if="t.status !== 'completed'" size="sm" variant="outline" @click="router.post(`/recruitment/onboarding-tasks/${t.id}/complete`)">Mark Done</Button>
                                <Badge v-else>Completed</Badge>
                            </div>
                        </div>
                        <div class="border-t pt-2">
                            <p class="font-semibold text-slate-700 mb-1">Exit Clearances ({{ exitClearances.length }}) & Settlements ({{ finalSettlements.length }})</p>
                            <div v-for="ec in exitClearances" :key="ec.id" class="p-2 rounded bg-amber-50/50 border flex justify-between items-center mb-1">
                                <span>{{ ec.first_name }} · {{ ec.department_or_area }}: {{ ec.clearance_item }}</span>
                                <Button v-if="ec.status !== 'cleared'" size="sm" variant="outline" @click="router.post(`/recruitment/exit-clearances/${ec.id}/clear`)">Sign Off</Button>
                                <Badge v-else>Cleared</Badge>
                            </div>
                        </div>
                    </CardContent>
                </Card>
            </div>
        </div>
    </AppLayout>
</template>
