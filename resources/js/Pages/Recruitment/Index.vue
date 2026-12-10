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
    employments: Array<{ id: number; employee_number: string; first_name: string; last_name: string | null }>;
    candidates: Array<{ id: number; first_name: string; last_name: string | null; primary_email: string; cv_filename: string | null }>;
    equipmentAssignments: Array<{ id: number; employee_number: string; first_name: string; item_type: string; asset_tag_or_identifier: string; status: string }>;
    resignations: Array<{ id: number; uuid: string; employee_number: string; first_name: string; proposed_last_working_date: string; reason: string; status: string }>;
    offboardings: Array<{ id: number; uuid: string; employee_number: string; first_name: string; status: string }>;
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
    scheduled_start_utc: '2026-12-20 10:00:00',
    scheduled_end_utc: '2026-12-20 11:00:00',
    timezone: 'UTC',
    meeting_link_or_location: 'https://meet.noorstaffing.com/panel-1',
});

const offerForm = useForm({
    application_id: props.applications[0]?.id ?? '',
    offered_gross_salary: 95000,
    proposed_joining_date: '2027-01-01',
    offer_expiry_date: '2026-12-25',
});

const equipForm = useForm({
    employment_id: props.employments[0]?.id ?? '',
    item_type: 'laptop',
    asset_tag_or_identifier: 'MBP-2026-001',
    assigned_date: new Date().toISOString().slice(0, 10),
});

const resignForm = useForm({
    employment_id: props.employments[0]?.id ?? '',
    resignation_date: new Date().toISOString().slice(0, 10),
    proposed_last_working_date: '2027-01-31',
    reason: '',
});

const terminationForm = useForm({
    employment_id: props.employments[0]?.id ?? '',
    last_working_date: new Date().toISOString().slice(0, 10),
    remarks: 'End of contract / separation processed by HR',
});

const settlementForm = useForm({
    offboarding_uuid: props.offboardings[0]?.uuid ?? '',
    unpaid_salary_amount: 4500,
    leave_encashment_amount: 1200,
    severance_or_gratuity_amount: 3000,
    deductions_amount: 250,
});

const exitInterviewForm = useForm({
    offboarding_uuid: props.offboardings[0]?.uuid ?? '',
    interview_date: new Date().toISOString().slice(0, 10),
    summary_notes: '',
});

const uploadCv = (candidateId: number, e: Event): void => {
    const file = (e.target as HTMLInputElement).files?.[0];
    if (!file) return;
    router.post(`/recruitment/candidates/${candidateId}/cv`, { cv: file }, { forceFormData: true });
};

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
                <h1 class="text-2xl font-bold tracking-tight text-slate-900">Recruitment (ATS), Interviews, CV Vault, Onboarding & Separation</h1>
                <p class="text-sm text-slate-500">Full hiring pipeline, interview scheduling, CV upload/download, offers, IT equipment, resignations, terminations, exit interviews & final settlements.</p>
            </div>

            <!-- Row 1: Requisition, Candidate & CV, Interview Scheduling -->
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
                    <CardHeader><CardTitle class="text-base">2. Add Candidate & CV Vault</CardTitle></CardHeader>
                    <CardContent class="space-y-3">
                        <form class="space-y-2 border-b pb-2.5" @submit.prevent="appForm.post('/recruitment/applications', { onSuccess: () => appForm.reset('first_name', 'last_name', 'primary_email') })">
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
                        <div class="space-y-1 text-xs">
                            <div v-for="cand in candidates" :key="cand.id" class="flex items-center justify-between p-1.5 rounded bg-slate-50 border">
                                <span class="truncate">{{ cand.first_name }} {{ cand.last_name }}</span>
                                <div class="flex items-center gap-2 shrink-0">
                                    <a v-if="cand.cv_filename" :href="`/recruitment/candidates/${cand.id}/cv`" class="text-blue-700 underline font-medium">Download CV</a>
                                    <label class="text-emerald-700 underline cursor-pointer font-medium">
                                        Upload CV
                                        <input type="file" class="hidden" @change="(e) => uploadCv(cand.id, e)" />
                                    </label>
                                </div>
                            </div>
                        </div>
                    </CardContent>
                </Card>

                <Card>
                    <CardHeader><CardTitle class="text-base">3. Schedule Interview & Extend Offer</CardTitle></CardHeader>
                    <CardContent class="space-y-3">
                        <form class="space-y-1.5 border-b pb-2.5" @submit.prevent="interviewForm.post('/recruitment/interviews')">
                            <select v-model="interviewForm.application_id" class="w-full rounded-md border border-slate-300 px-2 py-1 text-xs" required>
                                <option v-for="a in applications" :key="a.id" :value="a.id">{{ a.first_name }} {{ a.last_name }} ({{ a.opening_title }})</option>
                            </select>
                            <div class="grid grid-cols-2 gap-2">
                                <Input v-model="interviewForm.round_name" placeholder="Interview Round" class="text-xs" required />
                                <select v-model="interviewForm.interview_mode" class="rounded-md border border-slate-300 px-2 py-1 text-xs">
                                    <option value="video">Video Call</option>
                                    <option value="in_person">In-Person</option>
                                    <option value="technical_test">Technical Assessment</option>
                                </select>
                            </div>
                            <Button type="submit" size="sm" variant="secondary" :disabled="applications.length === 0">Schedule Interview</Button>
                        </form>

                        <form class="space-y-1.5" @submit.prevent="offerForm.post('/recruitment/offers')">
                            <div class="grid grid-cols-2 gap-2">
                                <Input v-model="offerForm.offered_gross_salary" type="number" placeholder="Gross Offer" class="text-xs" required />
                                <Input v-model="offerForm.proposed_joining_date" type="date" class="text-xs" required />
                            </div>
                            <Button type="submit" size="sm" :disabled="applications.length === 0">Extend Offer</Button>
                        </form>
                    </CardContent>
                </Card>
            </div>

            <!-- Row 2: IT Equipment, Resignations, Terminations, Exit Interviews & Final Settlement -->
            <div class="grid grid-cols-1 lg:grid-cols-3 gap-5 text-xs">
                <Card>
                    <CardHeader><CardTitle class="text-base">IT Equipment & Account Assignment</CardTitle></CardHeader>
                    <CardContent class="space-y-2.5">
                        <form class="space-y-1.5 border-b pb-2.5" @submit.prevent="equipForm.post('/recruitment/equipment')">
                            <select v-model="equipForm.employment_id" class="w-full rounded-md border border-slate-300 px-2 py-1.5" required>
                                <option v-for="e in employments" :key="e.id" :value="e.id">{{ e.employee_number }} - {{ e.first_name }}</option>
                            </select>
                            <div class="grid grid-cols-2 gap-2">
                                <select v-model="equipForm.item_type" class="rounded-md border border-slate-300 px-2 py-1.5">
                                    <option value="laptop">Laptop / MacBook</option>
                                    <option value="sso_account">Corporate SSO / Email</option>
                                    <option value="access_card">Office Access Badge</option>
                                </select>
                                <Input v-model="equipForm.asset_tag_or_identifier" placeholder="Asset Tag" required />
                            </div>
                            <Button type="submit" size="sm">Assign Equipment</Button>
                        </form>
                        <div v-for="eq in equipmentAssignments" :key="eq.id" class="p-2 rounded bg-slate-50 border flex justify-between">
                            <span><strong>{{ eq.first_name }}</strong>: {{ eq.item_type }} ({{ eq.asset_tag_or_identifier }})</span>
                            <Badge variant="outline">{{ eq.status }}</Badge>
                        </div>
                    </CardContent>
                </Card>

                <Card>
                    <CardHeader><CardTitle class="text-base">Resignations & Direct Termination</CardTitle></CardHeader>
                    <CardContent class="space-y-2.5">
                        <form class="space-y-1.5 border-b pb-2.5" @submit.prevent="resignForm.post('/recruitment/resignations', { onSuccess: () => resignForm.reset('reason') })">
                            <div class="grid grid-cols-2 gap-2">
                                <select v-model="resignForm.employment_id" class="rounded-md border border-slate-300 px-2 py-1.5" required>
                                    <option v-for="e in employments" :key="e.id" :value="e.id">{{ e.employee_number }} - {{ e.first_name }}</option>
                                </select>
                                <Input v-model="resignForm.proposed_last_working_date" type="date" required />
                            </div>
                            <Input v-model="resignForm.reason" placeholder="Resignation reason..." required />
                            <Button type="submit" size="sm" variant="outline">Submit Resignation</Button>
                        </form>

                        <form class="space-y-1.5" @submit.prevent="terminationForm.post('/recruitment/terminations')">
                            <div class="grid grid-cols-2 gap-2">
                                <select v-model="terminationForm.employment_id" class="rounded-md border border-slate-300 px-2 py-1.5" required>
                                    <option v-for="e in employments" :key="e.id" :value="e.id">{{ e.employee_number }} - {{ e.first_name }}</option>
                                </select>
                                <Input v-model="terminationForm.last_working_date" type="date" required />
                            </div>
                            <Input v-model="terminationForm.remarks" placeholder="Termination remarks" />
                            <Button type="submit" size="sm" variant="destructive">Initiate Termination & Offboarding</Button>
                        </form>
                    </CardContent>
                </Card>

                <Card>
                    <CardHeader><CardTitle class="text-base">Exit Interviews & Final Settlement</CardTitle></CardHeader>
                    <CardContent class="space-y-2.5">
                        <form v-if="offboardings.length > 0" class="space-y-1.5 border-b pb-2.5" @submit.prevent="router.post(`/recruitment/offboardings/${exitInterviewForm.offboarding_uuid}/exit-interview`, { interview_date: exitInterviewForm.interview_date, summary_notes: exitInterviewForm.summary_notes })">
                            <select v-model="exitInterviewForm.offboarding_uuid" class="w-full rounded-md border border-slate-300 px-2 py-1.5">
                                <option v-for="ob in offboardings" :key="ob.uuid" :value="ob.uuid">{{ ob.employee_number }} - {{ ob.first_name }}</option>
                            </select>
                            <Input v-model="exitInterviewForm.summary_notes" placeholder="Exit interview summary notes..." required />
                            <Button type="submit" size="sm" variant="secondary">Record Exit Interview</Button>
                        </form>

                        <form v-if="offboardings.length > 0" class="space-y-1.5" @submit.prevent="router.post(`/recruitment/offboardings/${settlementForm.offboarding_uuid}/settlement`, { unpaid_salary_amount: settlementForm.unpaid_salary_amount, leave_encashment_amount: settlementForm.leave_encashment_amount, severance_or_gratuity_amount: settlementForm.severance_or_gratuity_amount, deductions_amount: settlementForm.deductions_amount })">
                            <div class="grid grid-cols-2 gap-1.5">
                                <Input v-model="settlementForm.unpaid_salary_amount" type="number" placeholder="Unpaid Salary" required />
                                <Input v-model="settlementForm.leave_encashment_amount" type="number" placeholder="Leave Encashment" required />
                            </div>
                            <Button type="submit" size="sm">Calculate Final Settlement</Button>
                        </form>
                        <div v-for="fs in finalSettlements" :key="fs.id" class="p-2 rounded bg-emerald-50 border flex justify-between">
                            <span><strong>{{ fs.first_name }}</strong> ({{ fs.employee_number }})</span>
                            <span class="font-mono font-bold">{{ fs.currency_code }} {{ fs.net_settlement_amount }}</span>
                        </div>
                    </CardContent>
                </Card>
            </div>

            <!-- Row 3: Pipeline, Interviews, Offers & Clearances -->
            <div class="grid grid-cols-1 lg:grid-cols-2 gap-6 text-xs">
                <Card>
                    <CardHeader><CardTitle class="text-base">Pipeline, Scheduled Interviews ({{ interviews.length }}) & Offers</CardTitle></CardHeader>
                    <CardContent class="space-y-2">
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
                        <div v-for="iv in interviews" :key="iv.id" class="p-2 rounded bg-blue-50/60 border flex justify-between">
                            <span>Interview: <strong>{{ iv.first_name }}</strong> · {{ iv.round_name }} ({{ iv.interview_mode }})</span>
                            <Badge variant="secondary">{{ iv.status }}</Badge>
                        </div>
                        <div v-for="of in offers" :key="of.uuid" class="p-2.5 rounded bg-emerald-50/60 border flex items-center justify-between">
                            <span><strong>{{ of.first_name }} {{ of.last_name }}</strong> · {{ of.currency_code }} {{ of.offered_gross_salary }}</span>
                            <Button v-if="of.status !== 'accepted'" size="sm" @click="hireOffer(of.uuid)">Accept & Hire</Button>
                            <Badge v-else>Hired</Badge>
                        </div>
                    </CardContent>
                </Card>

                <Card>
                    <CardHeader><CardTitle class="text-base">Onboarding Tasks, Resignations & Exit Clearances</CardTitle></CardHeader>
                    <CardContent class="space-y-2">
                        <div v-for="res in resignations" :key="res.uuid" class="p-2 rounded bg-slate-50 border flex justify-between items-center">
                            <span>Resignation: <strong>{{ res.first_name }}</strong> (LWD: {{ res.proposed_last_working_date }})</span>
                            <Button v-if="res.status === 'submitted'" size="sm" @click="router.post(`/recruitment/resignations/${res.uuid}/accept`)">Accept</Button>
                            <Badge v-else>{{ res.status }}</Badge>
                        </div>
                        <div v-for="t in onboardingTasks" :key="t.id" class="p-2 rounded bg-slate-50 border flex justify-between items-center">
                            <span>{{ t.first_name }} ({{ t.employee_number }}): <strong>{{ t.task_title }}</strong></span>
                            <Button v-if="t.status !== 'completed'" size="sm" variant="outline" @click="router.post(`/recruitment/onboarding-tasks/${t.id}/complete`)">Complete</Button>
                            <Badge v-else>Done</Badge>
                        </div>
                        <div v-for="ec in exitClearances" :key="ec.id" class="p-2 rounded bg-amber-50/50 border flex justify-between items-center">
                            <span>{{ ec.first_name }} · {{ ec.department_or_area }}: {{ ec.clearance_item }}</span>
                            <Button v-if="ec.status !== 'cleared'" size="sm" variant="outline" @click="router.post(`/recruitment/exit-clearances/${ec.id}/clear`)">Sign Off</Button>
                            <Badge v-else>Cleared</Badge>
                        </div>
                    </CardContent>
                </Card>
            </div>
        </div>
    </AppLayout>
</template>
