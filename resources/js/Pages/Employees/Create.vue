<script setup lang="ts">
import { computed } from 'vue';
import { useForm } from '@inertiajs/vue3';
import AppLayout from '@/Layouts/AppLayout.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';

const props = defineProps<{
    legalEntities: Array<{ id: number; code: string; legal_name: string; country_id: number; timezone: string }>;
    branches: Array<{ id: number; legal_entity_id: number; code: string; name: string }>;
    departments: Array<{ id: number; legal_entity_id: number; code: string; name: string }>;
    jobPositions: Array<{ id: number; legal_entity_id: number; department_id: number | null; code: string; title: string }>;
    employmentTypes: Array<{ id: number; code: string; name: string }>;
    identifierTypes: Array<{ id: number; country_id: number | null; code: string; name: string }>;
    existingPersons: Array<{ id: number; uuid: string; first_name: string; last_name: string | null }>;
}>();

const form = useForm({
    person_id: '' as string | number,
    first_name: '',
    last_name: '',
    work_email: '',
    identifier_type_id: '' as string | number,
    identifier_value: '',
    legal_entity_id: props.legalEntities[0]?.id ?? 1,
    employee_number: '',
    employment_type_id: props.employmentTypes[0]?.id ?? 1,
    hire_date: new Date().toISOString().slice(0, 10),
    probation_days: 90,
    branch_id: '' as string | number,
    department_id: '' as string | number,
    job_position_id: '' as string | number,
    create_user_account: true,
});

const filteredBranches = computed(() => props.branches.filter((b) => b.legal_entity_id === Number(form.legal_entity_id)));
const filteredDepartments = computed(() => props.departments.filter((d) => d.legal_entity_id === Number(form.legal_entity_id)));
const filteredPositions = computed(() => props.jobPositions.filter((p) => p.legal_entity_id === Number(form.legal_entity_id)));

const submit = (): void => {
    form.post('/employees');
};
</script>

<template>
    <AppLayout>
        <div class="max-w-3xl space-y-6">
            <div>
                <h1 class="text-2xl font-bold tracking-tight text-slate-900">Hire / Onboard Employee</h1>
                <p class="text-sm text-slate-500">Create a global person identity or assign an existing person to a new country/legal entity.</p>
            </div>

            <form class="space-y-6" @submit.prevent="submit">
                <Card>
                    <CardHeader>
                        <CardTitle class="text-base">1. Global Person Identity</CardTitle>
                        <CardDescription>Select an existing person for intercompany mobility/rehire, or register a new person.</CardDescription>
                    </CardHeader>
                    <CardContent class="space-y-4">
                        <div>
                            <Label>Link to Existing Person (Optional)</Label>
                            <select v-model="form.person_id" class="mt-1 w-full rounded-md border border-slate-300 px-3 py-2 text-sm">
                                <option value="">-- Create New Person Identity --</option>
                                <option v-for="p in existingPersons" :key="p.id" :value="p.id">{{ p.first_name }} {{ p.last_name }}</option>
                            </select>
                        </div>

                        <div v-if="!form.person_id" class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                            <div>
                                <Label>First Name *</Label>
                                <Input v-model="form.first_name" required />
                            </div>
                            <div>
                                <Label>Last Name</Label>
                                <Input v-model="form.last_name" />
                            </div>
                            <div>
                                <Label>Work Email</Label>
                                <Input v-model="form.work_email" type="email" />
                            </div>
                            <div>
                                <Label>Gov ID Number (Encrypted at Rest)</Label>
                                <Input v-model="form.identifier_value" placeholder="NID / SSN / Passport" />
                            </div>
                        </div>
                    </CardContent>
                </Card>

                <Card>
                    <CardHeader>
                        <CardTitle class="text-base">2. Legal Entity Employment & Initial Assignment</CardTitle>
                    </CardHeader>
                    <CardContent class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                        <div>
                            <Label>Legal Entity *</Label>
                            <select v-model="form.legal_entity_id" class="mt-1 w-full rounded-md border border-slate-300 px-3 py-2 text-sm" required>
                                <option v-for="le in legalEntities" :key="le.id" :value="le.id">{{ le.code }} - {{ le.legal_name }}</option>
                            </select>
                        </div>
                        <div>
                            <Label>Employee Number *</Label>
                            <Input v-model="form.employee_number" placeholder="BD-2026-001" required />
                        </div>
                        <div>
                            <Label>Branch *</Label>
                            <select v-model="form.branch_id" class="mt-1 w-full rounded-md border border-slate-300 px-3 py-2 text-sm" required>
                                <option value="" disabled>Select Branch</option>
                                <option v-for="b in filteredBranches" :key="b.id" :value="b.id">{{ b.name }}</option>
                            </select>
                        </div>
                        <div>
                            <Label>Department *</Label>
                            <select v-model="form.department_id" class="mt-1 w-full rounded-md border border-slate-300 px-3 py-2 text-sm" required>
                                <option value="" disabled>Select Department</option>
                                <option v-for="d in filteredDepartments" :key="d.id" :value="d.id">{{ d.name }}</option>
                            </select>
                        </div>
                        <div>
                            <Label>Job Position *</Label>
                            <select v-model="form.job_position_id" class="mt-1 w-full rounded-md border border-slate-300 px-3 py-2 text-sm" required>
                                <option value="" disabled>Select Position</option>
                                <option v-for="pos in filteredPositions" :key="pos.id" :value="pos.id">{{ pos.title }}</option>
                            </select>
                        </div>
                        <div>
                            <Label>Employment Type *</Label>
                            <select v-model="form.employment_type_id" class="mt-1 w-full rounded-md border border-slate-300 px-3 py-2 text-sm" required>
                                <option v-for="et in employmentTypes" :key="et.id" :value="et.id">{{ et.name }}</option>
                            </select>
                        </div>
                        <div>
                            <Label>Hire Date *</Label>
                            <Input v-model="form.hire_date" type="date" required />
                        </div>
                        <div>
                            <Label>Probation Period (Days)</Label>
                            <Input v-model.number="form.probation_days" type="number" min="0" max="365" />
                        </div>
                    </CardContent>
                </Card>

                <Button type="submit" :disabled="form.processing">Complete Onboarding</Button>
            </form>
        </div>
    </AppLayout>
</template>
