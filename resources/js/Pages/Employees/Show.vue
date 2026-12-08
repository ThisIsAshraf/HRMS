<script setup lang="ts">
import { useForm } from '@inertiajs/vue3';
import AppLayout from '@/Layouts/AppLayout.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import { Badge } from '@/components/ui/badge';

const props = defineProps<{
    employment: {
        id: number;
        uuid: string;
        employee_number: string;
        hire_date: string;
        employment_end_date: string | null;
        work_timezone: string;
        person: { first_name: string; last_name: string | null };
        legal_entity: { code: string; legal_name: string };
        assignments: Array<{
            id: number;
            effective_from: string;
            effective_to: string | null;
            is_primary: boolean;
            change_reason: string | null;
            branch: { name: string } | null;
            department: { name: string } | null;
            job_position: { title: string } | null;
        }>;
    };
    statusName: string;
    statusCode: string;
    identifiers: Array<{ id: number; type_name: string; display_value: string }>;
    personEmployments: Array<{ uuid: string; employee_number: string; legal_entity_code: string; legal_entity_name: string; status_name: string }>;
    branches: Array<{ id: number; name: string }>;
    departments: Array<{ id: number; name: string }>;
    jobPositions: Array<{ id: number; title: string }>;
    terminationReasons: Array<{ id: number; name: string }>;
}>();

const assignForm = useForm({
    branch_id: props.branches[0]?.id ?? '',
    department_id: props.departments[0]?.id ?? '',
    job_position_id: props.jobPositions[0]?.id ?? '',
    effective_from: new Date().toISOString().slice(0, 10),
    change_reason: 'promotion',
    justification: '',
});

const probationForm = useForm({
    confirmed_date: new Date().toISOString().slice(0, 10),
    notes: '',
});

const termForm = useForm({
    termination_reason_id: props.terminationReasons[0]?.id ?? '',
    last_working_date: new Date().toISOString().slice(0, 10),
    termination_effective_date: new Date().toISOString().slice(0, 10),
    is_eligible_for_rehire: true,
    remarks: '',
});
</script>

<template>
    <AppLayout>
        <div class="space-y-6">
            <div class="flex items-center justify-between">
                <div>
                    <h1 class="text-2xl font-bold text-slate-900">
                        {{ employment.person.first_name }} {{ employment.person.last_name }}
                    </h1>
                    <p class="text-sm text-slate-500">
                        {{ employment.employee_number }} · {{ employment.legal_entity.legal_name }} ({{ employment.work_timezone }})
                    </p>
                </div>
                <Badge :variant="statusCode === 'active' ? 'default' : 'secondary'" class="text-sm px-3 py-1">
                    {{ statusName }}
                </Badge>
            </div>

            <!-- Cross-Entity Employments for this Person -->
            <Card v-if="personEmployments.length > 1">
                <CardHeader>
                    <CardTitle class="text-base">Global Person Multi-Entity Employments</CardTitle>
                </CardHeader>
                <CardContent class="flex flex-wrap gap-3 text-xs">
                    <div v-for="pe in personEmployments" :key="pe.uuid" class="rounded border px-3 py-2 bg-slate-50">
                        <strong>{{ pe.employee_number }}</strong> — {{ pe.legal_entity_name }} ({{ pe.status_name }})
                    </div>
                </CardContent>
            </Card>

            <!-- Effective-Dated Organizational Assignment History -->
            <Card>
                <CardHeader>
                    <CardTitle class="text-base">Effective-Dated Organizational Assignment History</CardTitle>
                    <CardDescription>Historical transfers and promotions are preserved with non-overlapping effective dates.</CardDescription>
                </CardHeader>
                <CardContent class="space-y-3 text-sm">
                    <div v-for="a in employment.assignments" :key="a.id" class="flex items-center justify-between border-b pb-2">
                        <div>
                            <p class="font-medium">{{ a.job_position?.title }} · {{ a.department?.name }}</p>
                            <p class="text-xs text-slate-500">{{ a.branch?.name }} ({{ a.change_reason ?? 'assignment' }})</p>
                        </div>
                        <div class="text-right font-mono text-xs">
                            {{ a.effective_from }} → {{ a.effective_to ?? 'Present' }}
                        </div>
                    </div>
                </CardContent>
            </Card>

            <!-- Lifecycle Actions -->
            <div class="grid grid-cols-1 lg:grid-cols-2 gap-4">
                <Card>
                    <CardHeader>
                        <CardTitle class="text-base">Transfer / Promotion (Effective-Dated)</CardTitle>
                    </CardHeader>
                    <CardContent>
                        <form class="space-y-3" @submit.prevent="assignForm.post(`/employees/${employment.uuid}/assignments`)">
                            <div>
                                <Label>New Branch</Label>
                                <select v-model="assignForm.branch_id" class="mt-1 w-full rounded-md border border-slate-300 px-3 py-2 text-sm">
                                    <option v-for="b in branches" :key="b.id" :value="b.id">{{ b.name }}</option>
                                </select>
                            </div>
                            <div>
                                <Label>New Department</Label>
                                <select v-model="assignForm.department_id" class="mt-1 w-full rounded-md border border-slate-300 px-3 py-2 text-sm">
                                    <option v-for="d in departments" :key="d.id" :value="d.id">{{ d.name }}</option>
                                </select>
                            </div>
                            <div>
                                <Label>New Position</Label>
                                <select v-model="assignForm.job_position_id" class="mt-1 w-full rounded-md border border-slate-300 px-3 py-2 text-sm">
                                    <option v-for="p in jobPositions" :key="p.id" :value="p.id">{{ p.title }}</option>
                                </select>
                            </div>
                            <div class="grid grid-cols-2 gap-2">
                                <div>
                                    <Label>Effective Date</Label>
                                    <Input v-model="assignForm.effective_from" type="date" required />
                                </div>
                                <div>
                                    <Label>Reason</Label>
                                    <select v-model="assignForm.change_reason" class="mt-1 w-full rounded-md border border-slate-300 px-3 py-2 text-sm">
                                        <option value="promotion">Promotion</option>
                                        <option value="transfer">Department / Branch Transfer</option>
                                    </select>
                                </div>
                            </div>
                            <Button type="submit" size="sm" :disabled="assignForm.processing">Apply Effective-Dated Change</Button>
                        </form>
                    </CardContent>
                </Card>

                <div class="space-y-4">
                    <Card v-if="statusCode === 'probation'">
                        <CardHeader><CardTitle class="text-base">Confirm Probation</CardTitle></CardHeader>
                        <CardContent>
                            <form class="space-y-3" @submit.prevent="probationForm.post(`/employees/${employment.uuid}/probation/confirm`)">
                                <div>
                                    <Label>Confirmation Date</Label>
                                    <Input v-model="probationForm.confirmed_date" type="date" required />
                                </div>
                                <Button type="submit" size="sm">Confirm & Activate Employee</Button>
                            </form>
                        </CardContent>
                    </Card>

                    <Card v-if="statusCode === 'active' || statusCode === 'probation'">
                        <CardHeader><CardTitle class="text-base text-red-700">Process Separation / Termination</CardTitle></CardHeader>
                        <CardContent>
                            <form class="space-y-3" @submit.prevent="termForm.post(`/employees/${employment.uuid}/terminate`)">
                                <div>
                                    <Label>Reason</Label>
                                    <select v-model="termForm.termination_reason_id" class="mt-1 w-full rounded-md border border-slate-300 px-3 py-2 text-sm">
                                        <option v-for="tr in terminationReasons" :key="tr.id" :value="tr.id">{{ tr.name }}</option>
                                    </select>
                                </div>
                                <div class="grid grid-cols-2 gap-2">
                                    <div>
                                        <Label>Last Working Date</Label>
                                        <Input v-model="termForm.last_working_date" type="date" required />
                                    </div>
                                    <div>
                                        <Label>Effective Date</Label>
                                        <Input v-model="termForm.termination_effective_date" type="date" required />
                                    </div>
                                </div>
                                <Button type="submit" variant="destructive" size="sm">Finalize Termination</Button>
                            </form>
                        </CardContent>
                    </Card>
                </div>
            </div>
        </div>
    </AppLayout>
</template>
