<script setup lang="ts">
import { computed } from 'vue';
import { Link, useForm } from '@inertiajs/vue3';
import { ArrowLeft } from '@lucide/vue';
import AppLayout from '@/Layouts/AppLayout.vue';
import FileDropzone from '@/components/FileDropzone.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';

const props = defineProps<{
    legalEntities: Array<{ id: number; code: string; legal_name: string }>;
    branches: Array<{ id: number; legal_entity_id: number; name: string }>;
    departments: Array<{ id: number; legal_entity_id: number; name: string }>;
    jobPositions: Array<{ id: number; legal_entity_id: number; title: string }>;
    employmentTypes: Array<{ id: number; name: string }>;
    countries: Array<{ id: number; name: string }>;
    availableManagers: Array<{ id: number; employee_number: string; first_name: string; last_name: string | null }>;
    existingPersons: Array<{ id: number; first_name: string; last_name: string | null }>;
}>();

const form = useForm<{
    person_id: number | string;
    first_name: string;
    last_name: string;
    preferred_name: string;
    date_of_birth: string;
    gender_code: string;
    marital_status: string;
    blood_group: string;
    work_email: string;
    personal_phone: string;
    identifier_value: string;
    address_country_id: number | string;
    address_line_1: string;
    postal_code: string;
    emergency_name: string;
    emergency_relationship: string;
    emergency_phone: string;
    dependent_name: string;
    dependent_relationship: string;
    legal_entity_id: number | string;
    employee_number: string;
    employment_type_id: number | string;
    branch_id: number | string;
    department_id: number | string;
    job_position_id: number | string;
    manager_employment_id: number | string;
    hire_date: string;
    probation_days: number;
    photo: File | null;
}>({
    person_id: '',
    first_name: '',
    last_name: '',
    preferred_name: '',
    date_of_birth: '',
    gender_code: '',
    marital_status: '',
    blood_group: '',
    work_email: '',
    personal_phone: '',
    identifier_value: '',
    address_country_id: props.countries[0]?.id ?? '',
    address_line_1: '',
    postal_code: '',
    emergency_name: '',
    emergency_relationship: 'Spouse',
    emergency_phone: '',
    dependent_name: '',
    dependent_relationship: 'Child',
    legal_entity_id: props.legalEntities[0]?.id ?? '',
    employee_number: '',
    employment_type_id: props.employmentTypes[0]?.id ?? '',
    branch_id: '',
    department_id: '',
    job_position_id: '',
    manager_employment_id: '',
    hire_date: new Date().toISOString().slice(0, 10),
    probation_days: 90,
    photo: null,
});

const filteredBranches = computed(() => props.branches.filter((b) => b.legal_entity_id === Number(form.legal_entity_id)));
const filteredDepts = computed(() => props.departments.filter((d) => d.legal_entity_id === Number(form.legal_entity_id)));
const filteredPositions = computed(() => props.jobPositions.filter((p) => p.legal_entity_id === Number(form.legal_entity_id)));

const submit = (): void => {
    form.post('/employees', { forceFormData: true });
};
</script>

<template>
    <AppLayout>
        <form class="space-y-6" @submit.prevent="submit">
            <div class="flex flex-wrap items-center justify-between gap-3">
                <div>
                    <h1 class="text-2xl font-bold tracking-tight text-slate-900">Hire / Onboard Employee (Full 360° Record)</h1>
                    <p class="text-sm text-slate-500">Create a global person identity, profile photo, contacts, address, emergency contact, dependent, and country employment assignment.</p>
                </div>
                <div class="flex items-center gap-2">
                    <Link href="/employees">
                        <Button type="button" variant="outline" size="sm">
                            <ArrowLeft class="w-4 h-4 mr-1.5" />
                            Back to Directory
                        </Button>
                    </Link>
                    <Button type="submit" size="sm" :disabled="form.processing">Complete Full 360° Onboarding</Button>
                </div>
            </div>

            <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
                <!-- Card 1: Global Person Identity & Bio -->
                <Card>
                    <CardHeader>
                        <CardTitle class="text-base">1. Global Person Identity, Photo & Bio</CardTitle>
                        <CardDescription>Select an existing person for intercompany mobility/rehire, or register a new person.</CardDescription>
                    </CardHeader>
                    <CardContent class="space-y-3 text-sm">
                        <div>
                            <Label>Link to Existing Person (Optional)</Label>
                            <select v-model="form.person_id" class="mt-1 w-full rounded-md border border-slate-300 px-3 py-2 text-sm">
                                <option value="">-- Create New Person Identity --</option>
                                <option v-for="p in existingPersons" :key="p.id" :value="p.id">{{ p.first_name }} {{ p.last_name }}</option>
                            </select>
                        </div>

                        <div class="grid grid-cols-1 sm:grid-cols-3 gap-2">
                            <div><Label>First Name *</Label><Input v-model="form.first_name" :required="!form.person_id" /></div>
                            <div><Label>Last Name</Label><Input v-model="form.last_name" /></div>
                            <div><Label>Preferred Name</Label><Input v-model="form.preferred_name" /></div>
                        </div>

                        <div class="grid grid-cols-2 sm:grid-cols-4 gap-2">
                            <div><Label>Date of Birth</Label><Input v-model="form.date_of_birth" type="date" /></div>
                            <div>
                                <Label>Gender</Label>
                                <select v-model="form.gender_code" class="mt-1 w-full rounded-md border border-slate-300 px-2 py-2 text-xs">
                                    <option value="">Select</option>
                                    <option value="male">Male</option>
                                    <option value="female">Female</option>
                                    <option value="non_binary">Non-Binary</option>
                                </select>
                            </div>
                            <div>
                                <Label>Marital Status</Label>
                                <select v-model="form.marital_status" class="mt-1 w-full rounded-md border border-slate-300 px-2 py-2 text-xs">
                                    <option value="">Select</option>
                                    <option value="single">Single</option>
                                    <option value="married">Married</option>
                                </select>
                            </div>
                            <div><Label>Blood Group</Label><Input v-model="form.blood_group" placeholder="O+" /></div>
                        </div>

                        <div class="grid grid-cols-1 sm:grid-cols-3 gap-2">
                            <div><Label>Work Email</Label><Input v-model="form.work_email" type="email" /></div>
                            <div><Label>Mobile Phone</Label><Input v-model="form.personal_phone" placeholder="+1 555 0199" /></div>
                            <div><Label>Gov ID (Encrypted)</Label><Input v-model="form.identifier_value" placeholder="NID / SSN / Passport" /></div>
                        </div>

                        <div class="pt-1">
                            <Label class="mb-1.5 block">Profile Photograph (Optional)</Label>
                            <FileDropzone
                                v-model="form.photo"
                                accept="image/png,image/jpeg,image/webp"
                                label="Upload Employee Headshot / Avatar"
                                hint="PNG, JPG, or WebP · Live preview shown automatically"
                                compact
                            />
                        </div>
                    </CardContent>
                </Card>

                <!-- Card 2: Legal Entity Employment & Reporting Line -->
                <Card>
                    <CardHeader>
                        <CardTitle class="text-base">2. Legal Entity Employment & Assignment</CardTitle>
                        <CardDescription>Assign country legal entity, branch, department, position, and line manager.</CardDescription>
                    </CardHeader>
                    <CardContent class="space-y-3 text-sm">
                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                            <div>
                                <Label>Legal Entity *</Label>
                                <select v-model="form.legal_entity_id" class="mt-1 w-full rounded-md border border-slate-300 px-3 py-2 text-sm" required>
                                    <option v-for="le in legalEntities" :key="le.id" :value="le.id">{{ le.code }} - {{ le.legal_name }}</option>
                                </select>
                            </div>
                            <div>
                                <Label>Employee Number *</Label>
                                <Input v-model="form.employee_number" placeholder="EMP-2026-001" required />
                            </div>
                        </div>

                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                            <div>
                                <Label>Branch *</Label>
                                <select v-model="form.branch_id" class="mt-1 w-full rounded-md border border-slate-300 px-3 py-2 text-sm" required>
                                    <option value="">Select Branch</option>
                                    <option v-for="b in filteredBranches" :key="b.id" :value="b.id">{{ b.name }}</option>
                                </select>
                            </div>
                            <div>
                                <Label>Department *</Label>
                                <select v-model="form.department_id" class="mt-1 w-full rounded-md border border-slate-300 px-3 py-2 text-sm" required>
                                    <option value="">Select Department</option>
                                    <option v-for="d in filteredDepts" :key="d.id" :value="d.id">{{ d.name }}</option>
                                </select>
                            </div>
                        </div>

                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                            <div>
                                <Label>Job Position *</Label>
                                <select v-model="form.job_position_id" class="mt-1 w-full rounded-md border border-slate-300 px-3 py-2 text-sm" required>
                                    <option value="">Select Position</option>
                                    <option v-for="p in filteredPositions" :key="p.id" :value="p.id">{{ p.title }}</option>
                                </select>
                            </div>
                            <div>
                                <Label>Employment Type *</Label>
                                <select v-model="form.employment_type_id" class="mt-1 w-full rounded-md border border-slate-300 px-3 py-2 text-sm" required>
                                    <option v-for="et in employmentTypes" :key="et.id" :value="et.id">{{ et.name }}</option>
                                </select>
                            </div>
                        </div>

                        <div class="grid grid-cols-1 sm:grid-cols-3 gap-2">
                            <div><Label>Hire Date *</Label><Input v-model="form.hire_date" type="date" required /></div>
                            <div><Label>Probation (Days)</Label><Input v-model="form.probation_days" type="number" min="0" /></div>
                            <div>
                                <Label>Reporting Manager</Label>
                                <select v-model="form.manager_employment_id" class="mt-1 w-full rounded-md border border-slate-300 px-2 py-2 text-xs">
                                    <option value="">None</option>
                                    <option v-for="m in availableManagers" :key="m.id" :value="m.id">{{ m.employee_number }} - {{ m.first_name }}</option>
                                </select>
                            </div>
                        </div>
                    </CardContent>
                </Card>

                <!-- Card 3: Home Address -->
                <Card>
                    <CardHeader><CardTitle class="text-base">3. Residential Address (Optional)</CardTitle></CardHeader>
                    <CardContent class="space-y-3 text-sm">
                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-2">
                            <div>
                                <Label>Country</Label>
                                <select v-model="form.address_country_id" class="mt-1 w-full rounded-md border border-slate-300 px-2 py-2 text-xs">
                                    <option v-for="c in countries" :key="c.id" :value="c.id">{{ c.name }}</option>
                                </select>
                            </div>
                            <div><Label>Postal / ZIP Code</Label><Input v-model="form.postal_code" /></div>
                        </div>
                        <div><Label>Street Address</Label><Input v-model="form.address_line_1" placeholder="Street, City, Region" /></div>
                    </CardContent>
                </Card>

                <!-- Card 4: Emergency Contact & Dependent -->
                <Card>
                    <CardHeader><CardTitle class="text-base">4. Emergency Contact & Dependent (Optional)</CardTitle></CardHeader>
                    <CardContent class="space-y-3 text-sm">
                        <div class="grid grid-cols-1 sm:grid-cols-3 gap-2">
                            <div><Label>Emergency Contact</Label><Input v-model="form.emergency_name" placeholder="Full Name" /></div>
                            <div><Label>Relationship</Label><Input v-model="form.emergency_relationship" /></div>
                            <div><Label>Emergency Phone</Label><Input v-model="form.emergency_phone" /></div>
                        </div>
                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-2">
                            <div><Label>Dependent Name</Label><Input v-model="form.dependent_name" placeholder="Spouse / Child Name" /></div>
                            <div><Label>Dependent Relation</Label><Input v-model="form.dependent_relationship" /></div>
                        </div>
                    </CardContent>
                </Card>
            </div>

            <div class="flex justify-end gap-2">
                <Link href="/employees"><Button type="button" variant="outline">Cancel</Button></Link>
                <Button type="submit" :disabled="form.processing">Complete Full 360° Onboarding</Button>
            </div>
        </form>
    </AppLayout>
</template>
