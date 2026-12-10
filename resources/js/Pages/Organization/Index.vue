<script setup lang="ts">
import { useForm } from '@inertiajs/vue3';
import AppLayout from '@/Layouts/AppLayout.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import { Badge } from '@/components/ui/badge';

const props = defineProps<{
    legalEntities: Array<{ id: number; code: string; legal_name: string; country_name: string; currency_code: string; timezone: string }>;
    branches: Array<{ id: number; legal_entity_id: number; code: string; name: string; timezone: string; is_head_office: boolean; legal_entity_code: string }>;
    departments: Array<{ id: number; legal_entity_id: number; code: string; name: string; legal_entity_code: string }>;
    teams: Array<{ id: number; department_id: number; code: string; name: string; department_name: string }>;
    costCentres: Array<{ id: number; legal_entity_id: number; code: string; name: string; legal_entity_code: string }>;
    projects: Array<{ id: number; legal_entity_id: number; code: string; name: string; status: string; legal_entity_code: string; cost_centre_code: string | null }>;
    projectAssignments: Array<{ id: number; role_name: string; allocation_percentage: number; project_code: string; project_name: string; employee_number: string; first_name: string; last_name: string | null }>;
    employments: Array<{ id: number; employee_number: string; first_name: string; last_name: string | null }>;
    jobGrades: Array<{ id: number; code: string; name: string; level_order: number }>;
    positions: Array<{ id: number; legal_entity_id: number; department_id: number | null; code: string; title: string; budgeted_headcount: number; legal_entity_code: string; department_name: string | null; grade_code: string | null }>;
}>();

const branchForm = useForm({ legal_entity_id: props.legalEntities[0]?.id ?? '', code: '', name: '' });
const deptForm = useForm({ legal_entity_id: props.legalEntities[0]?.id ?? '', code: '', name: '' });
const teamForm = useForm({ department_id: props.departments[0]?.id ?? '', code: '', name: '' });
const ccForm = useForm({ legal_entity_id: props.legalEntities[0]?.id ?? '', code: '', name: '' });
const projectForm = useForm({ legal_entity_id: props.legalEntities[0]?.id ?? '', cost_centre_id: '', code: '', name: '' });
const assignProjectForm = useForm({
    project_id: props.projects[0]?.id ?? '',
    employment_id: props.employments[0]?.id ?? '',
    role_name: 'Lead Engineer',
    allocation_percentage: 50,
    effective_from: new Date().toISOString().slice(0, 10),
});
const gradeForm = useForm({ code: '', name: '', level_order: 1 });
const posForm = useForm({
    legal_entity_id: props.legalEntities[0]?.id ?? '',
    department_id: props.departments[0]?.id ?? '',
    job_grade_id: '',
    code: '',
    title: '',
    budgeted_headcount: 1,
});
</script>

<template>
    <AppLayout>
        <div class="space-y-6">
            <div>
                <h1 class="text-2xl font-bold tracking-tight text-slate-900">Organization Hierarchy, Cost Centres & Projects</h1>
                <p class="text-sm text-slate-500">Manage legal entities, branches, departments, teams, cost centres, project assignments, job grades, and positions.</p>
            </div>

            <!-- Row 1: Branches, Departments, Teams -->
            <div class="grid grid-cols-1 lg:grid-cols-3 gap-5">
                <Card>
                    <CardHeader><CardTitle class="text-base">Add Branch</CardTitle></CardHeader>
                    <CardContent>
                        <form class="space-y-2.5" @submit.prevent="branchForm.post('/organization/branches', { onSuccess: () => branchForm.reset('code', 'name') })">
                            <select v-model="branchForm.legal_entity_id" class="w-full rounded-md border border-slate-300 px-3 py-2 text-sm">
                                <option v-for="le in legalEntities" :key="le.id" :value="le.id">{{ le.code }} - {{ le.legal_name }}</option>
                            </select>
                            <div class="grid grid-cols-2 gap-2">
                                <Input v-model="branchForm.code" placeholder="BR-CTG" required />
                                <Input v-model="branchForm.name" placeholder="Chattogram Hub" required />
                            </div>
                            <Button type="submit" size="sm">Create Branch</Button>
                        </form>
                    </CardContent>
                </Card>

                <Card>
                    <CardHeader><CardTitle class="text-base">Add Department</CardTitle></CardHeader>
                    <CardContent>
                        <form class="space-y-2.5" @submit.prevent="deptForm.post('/organization/departments', { onSuccess: () => deptForm.reset('code', 'name') })">
                            <select v-model="deptForm.legal_entity_id" class="w-full rounded-md border border-slate-300 px-3 py-2 text-sm">
                                <option v-for="le in legalEntities" :key="le.id" :value="le.id">{{ le.code }} - {{ le.legal_name }}</option>
                            </select>
                            <div class="grid grid-cols-2 gap-2">
                                <Input v-model="deptForm.code" placeholder="ENG" required />
                                <Input v-model="deptForm.name" placeholder="Engineering" required />
                            </div>
                            <Button type="submit" size="sm">Create Department</Button>
                        </form>
                    </CardContent>
                </Card>

                <Card>
                    <CardHeader><CardTitle class="text-base">Add Squad / Team</CardTitle></CardHeader>
                    <CardContent>
                        <form class="space-y-2.5" @submit.prevent="teamForm.post('/organization/teams', { onSuccess: () => teamForm.reset('code', 'name') })">
                            <select v-model="teamForm.department_id" class="w-full rounded-md border border-slate-300 px-3 py-2 text-sm" required>
                                <option v-for="d in departments" :key="d.id" :value="d.id">{{ d.legal_entity_code }} · {{ d.name }}</option>
                            </select>
                            <div class="grid grid-cols-2 gap-2">
                                <Input v-model="teamForm.code" placeholder="TM-CORE" required />
                                <Input v-model="teamForm.name" placeholder="Core Platform Squad" required />
                            </div>
                            <Button type="submit" size="sm" :disabled="departments.length === 0">Create Team</Button>
                        </form>
                    </CardContent>
                </Card>
            </div>

            <!-- Row 2: Cost Centres, Projects & Project Assignments -->
            <div class="grid grid-cols-1 lg:grid-cols-3 gap-5">
                <Card>
                    <CardHeader><CardTitle class="text-base">Add Cost Centre</CardTitle></CardHeader>
                    <CardContent>
                        <form class="space-y-2.5" @submit.prevent="ccForm.post('/organization/cost-centres', { onSuccess: () => ccForm.reset('code', 'name') })">
                            <select v-model="ccForm.legal_entity_id" class="w-full rounded-md border border-slate-300 px-3 py-2 text-sm">
                                <option v-for="le in legalEntities" :key="le.id" :value="le.id">{{ le.code }} - {{ le.legal_name }}</option>
                            </select>
                            <div class="grid grid-cols-2 gap-2">
                                <Input v-model="ccForm.code" placeholder="CC-400" required />
                                <Input v-model="ccForm.name" placeholder="R&D Cost Centre" required />
                            </div>
                            <Button type="submit" size="sm">Create Cost Centre</Button>
                        </form>
                    </CardContent>
                </Card>

                <Card>
                    <CardHeader><CardTitle class="text-base">Create Client / Internal Project</CardTitle></CardHeader>
                    <CardContent>
                        <form class="space-y-2.5" @submit.prevent="projectForm.post('/organization/projects', { onSuccess: () => projectForm.reset('code', 'name') })">
                            <div class="grid grid-cols-2 gap-2">
                                <select v-model="projectForm.legal_entity_id" class="rounded-md border border-slate-300 px-2 py-1.5 text-xs">
                                    <option v-for="le in legalEntities" :key="le.id" :value="le.id">{{ le.code }}</option>
                                </select>
                                <select v-model="projectForm.cost_centre_id" class="rounded-md border border-slate-300 px-2 py-1.5 text-xs">
                                    <option value="">No Cost Centre</option>
                                    <option v-for="cc in costCentres" :key="cc.id" :value="cc.id">{{ cc.code }}</option>
                                </select>
                            </div>
                            <div class="grid grid-cols-2 gap-2">
                                <Input v-model="projectForm.code" placeholder="PRJ-ERP" class="text-xs" required />
                                <Input v-model="projectForm.name" placeholder="Global ERP Rollout" class="text-xs" required />
                            </div>
                            <Button type="submit" size="sm">Create Project</Button>
                        </form>
                    </CardContent>
                </Card>

                <Card>
                    <CardHeader><CardTitle class="text-base">Assign Employee to Project</CardTitle></CardHeader>
                    <CardContent>
                        <form class="space-y-2.5" @submit.prevent="assignProjectForm.post('/organization/projects/assign')">
                            <div class="grid grid-cols-2 gap-2">
                                <select v-model="assignProjectForm.project_id" class="rounded-md border border-slate-300 px-2 py-1.5 text-xs" required>
                                    <option v-for="pr in projects" :key="pr.id" :value="pr.id">{{ pr.code }} - {{ pr.name }}</option>
                                </select>
                                <select v-model="assignProjectForm.employment_id" class="rounded-md border border-slate-300 px-2 py-1.5 text-xs" required>
                                    <option v-for="e in employments" :key="e.id" :value="e.id">{{ e.employee_number }} - {{ e.first_name }}</option>
                                </select>
                            </div>
                            <div class="grid grid-cols-2 gap-2">
                                <Input v-model="assignProjectForm.role_name" placeholder="Project Role" class="text-xs" required />
                                <Input v-model="assignProjectForm.allocation_percentage" type="number" min="5" max="100" class="text-xs" required />
                            </div>
                            <Button type="submit" size="sm" :disabled="projects.length === 0 || employments.length === 0">Assign to Project</Button>
                        </form>
                    </CardContent>
                </Card>
            </div>

            <!-- Row 3: Job Grades & Job Positions -->
            <div class="grid grid-cols-1 lg:grid-cols-2 gap-5">
                <Card>
                    <CardHeader><CardTitle class="text-base">Add Job Grade / Band</CardTitle></CardHeader>
                    <CardContent>
                        <form class="space-y-2.5" @submit.prevent="gradeForm.post('/organization/job-grades', { onSuccess: () => gradeForm.reset('code', 'name') })">
                            <div class="grid grid-cols-3 gap-2">
                                <Input v-model="gradeForm.code" placeholder="L5" required />
                                <Input v-model="gradeForm.name" placeholder="Senior Band" required />
                                <Input v-model="gradeForm.level_order" type="number" min="1" required />
                            </div>
                            <Button type="submit" size="sm">Save Grade</Button>
                        </form>
                    </CardContent>
                </Card>

                <Card>
                    <CardHeader><CardTitle class="text-base">Add Job Position</CardTitle></CardHeader>
                    <CardContent>
                        <form class="space-y-2.5" @submit.prevent="posForm.post('/organization/job-positions', { onSuccess: () => posForm.reset('code', 'title') })">
                            <div class="grid grid-cols-2 gap-2">
                                <select v-model="posForm.legal_entity_id" class="rounded-md border border-slate-300 px-2 py-1.5 text-sm">
                                    <option v-for="le in legalEntities" :key="le.id" :value="le.id">{{ le.code }}</option>
                                </select>
                                <select v-model="posForm.department_id" class="rounded-md border border-slate-300 px-2 py-1.5 text-sm">
                                    <option value="">No Dept</option>
                                    <option v-for="d in departments" :key="d.id" :value="d.id">{{ d.name }}</option>
                                </select>
                            </div>
                            <div class="grid grid-cols-2 gap-2">
                                <Input v-model="posForm.code" placeholder="POS-SWE-01" required />
                                <Input v-model="posForm.title" placeholder="Senior Engineer" required />
                            </div>
                            <Button type="submit" size="sm">Create Position</Button>
                        </form>
                    </CardContent>
                </Card>
            </div>

            <!-- Interactive Organization Tree & Active Project Roster -->
            <Card>
                <CardHeader>
                    <CardTitle class="text-base">Multi-Country Organizational Tree ({{ legalEntities.length }} Legal Entities) & Active Projects ({{ projects.length }})</CardTitle>
                    <CardDescription>Live hierarchy across countries, branches, departments, teams, cost centres, and project allocations.</CardDescription>
                </CardHeader>
                <CardContent class="space-y-4 text-xs">
                    <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                        <div v-for="le in legalEntities" :key="le.id" class="p-4 rounded-lg border bg-white space-y-2">
                            <div class="flex items-center justify-between border-b pb-2">
                                <div>
                                    <p class="font-bold text-sm text-slate-900">{{ le.legal_name }}</p>
                                    <p class="text-slate-500">{{ le.code }} · {{ le.country_name }} · {{ le.currency_code }} ({{ le.timezone }})</p>
                                </div>
                                <Badge>Active</Badge>
                            </div>
                            <div>
                                <p class="font-semibold text-slate-700">Branches:</p>
                                <div class="flex flex-wrap gap-1 mt-1">
                                    <Badge v-for="b in branches.filter(x => x.legal_entity_id === le.id)" :key="b.id" variant="outline">{{ b.name }} ({{ b.code }})</Badge>
                                </div>
                            </div>
                            <div>
                                <p class="font-semibold text-slate-700">Departments & Teams:</p>
                                <div class="space-y-1 mt-1">
                                    <div v-for="d in departments.filter(x => x.legal_entity_id === le.id)" :key="d.id" class="pl-2 border-l-2 border-emerald-500">
                                        <span class="font-medium">{{ d.name }} ({{ d.code }})</span>
                                        <span v-for="t in teams.filter(x => x.department_id === d.id)" :key="t.id" class="ml-1.5 text-slate-500">[Team: {{ t.name }}]</span>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>

                    <div v-if="projectAssignments.length > 0" class="border-t pt-3 space-y-1.5">
                        <p class="font-semibold text-slate-800">Active Employee Project Allocations</p>
                        <div v-for="pa in projectAssignments" :key="pa.id" class="p-2 rounded bg-slate-50 border flex justify-between">
                            <span><strong>{{ pa.first_name }} {{ pa.last_name }}</strong> ({{ pa.employee_number }}) → {{ pa.project_code }} ({{ pa.project_name }}) · {{ pa.role_name }}</span>
                            <Badge variant="secondary">{{ pa.allocation_percentage }}% Allocation</Badge>
                        </div>
                    </div>
                </CardContent>
            </Card>
        </div>
    </AppLayout>
</template>
