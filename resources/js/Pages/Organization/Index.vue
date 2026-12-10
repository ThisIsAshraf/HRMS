<script setup lang="ts">
import { ref } from 'vue';
import { Link, router, useForm } from '@inertiajs/vue3';
import AppLayout from '@/Layouts/AppLayout.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import { Badge } from '@/components/ui/badge';

interface Paginated<T> {
    data: T[];
    current_page: number;
    last_page: number;
    total: number;
    links: Array<{ url: string | null; label: string; active: boolean }>;
}

const props = defineProps<{
    countries?: Array<{ id: number; iso2: string; name: string }>;
    currencies?: Array<{ id: number; code: string; name: string }>;
    legalEntities: Array<{ id: number; code: string; legal_name: string; country_name: string; currency_code: string; timezone: string }>;
    branches: Paginated<{ id: number; legal_entity_id: number; code: string; name: string; timezone: string; is_head_office: boolean; legal_entity_code: string }>;
    departments: Paginated<{ id: number; legal_entity_id: number; code: string; name: string; legal_entity_code: string }>;
    teams: Array<{ id: number; department_id: number; code: string; name: string; department_name: string }>;
    costCentres: Array<{ id: number; legal_entity_id: number; code: string; name: string; legal_entity_code: string }>;
    projects: Array<{ id: number; legal_entity_id: number; code: string; name: string; status: string; legal_entity_code: string; cost_centre_code: string | null }>;
    projectAssignments: Array<{ id: number; role_name: string; allocation_percentage: number; project_code: string; project_name: string; employee_number: string; first_name: string; last_name: string | null }>;
    employments: Array<{ id: number; employee_number: string; first_name: string; last_name: string | null }>;
    jobGrades: Array<{ id: number; code: string; name: string; rank_order: number }>;
    positions: Paginated<{ id: number; legal_entity_id: number; department_id: number | null; code: string; title: string; budgeted_headcount: number; legal_entity_code: string; department_name: string | null; grade_code: string | null }>;
}>();

const editingBranchId = ref<number | null>(null);
const editBranchCode = ref('');
const editBranchName = ref('');

const editingDeptId = ref<number | null>(null);
const editDeptCode = ref('');
const editDeptName = ref('');

const editingPosId = ref<number | null>(null);
const editPosCode = ref('');
const editPosTitle = ref('');

const leForm = useForm({
    country_id: props.countries?.[0]?.id ?? 1,
    base_currency_id: props.currencies?.[0]?.id ?? 1,
    code: '',
    legal_name: '',
    timezone: 'UTC',
    registration_number: '',
});

const branchForm = useForm({ legal_entity_id: props.legalEntities[0]?.id ?? '', code: '', name: '' });
const deptForm = useForm({ legal_entity_id: props.legalEntities[0]?.id ?? '', code: '', name: '' });
const teamForm = useForm({ department_id: props.departments.data[0]?.id ?? '', code: '', name: '' });
const ccForm = useForm({ legal_entity_id: props.legalEntities[0]?.id ?? '', code: '', name: '' });
const projectForm = useForm({ legal_entity_id: props.legalEntities[0]?.id ?? '', cost_centre_id: '', code: '', name: '' });
const assignProjectForm = useForm({
    project_id: props.projects[0]?.id ?? '',
    employment_id: props.employments[0]?.id ?? '',
    role_name: 'Lead Engineer',
    allocation_percentage: 50,
    effective_from: new Date().toISOString().slice(0, 10),
});
const gradeForm = useForm({ code: '', name: '', rank_order: 1 });
const posForm = useForm({
    legal_entity_id: props.legalEntities[0]?.id ?? '',
    department_id: props.departments.data[0]?.id ?? '',
    job_grade_id: '',
    code: '',
    title: '',
    budgeted_headcount: 1,
});

const startEditBranch = (b: { id: number; code: string; name: string }): void => {
    editingBranchId.value = b.id;
    editBranchCode.value = b.code;
    editBranchName.value = b.name;
};

const saveBranch = (id: number): void => {
    router.patch(`/organization/branches/${id}`, { code: editBranchCode.value, name: editBranchName.value }, {
        onSuccess: () => { editingBranchId.value = null; },
    });
};

const startEditDept = (d: { id: number; code: string; name: string }): void => {
    editingDeptId.value = d.id;
    editDeptCode.value = d.code;
    editDeptName.value = d.name;
};

const saveDept = (id: number): void => {
    router.patch(`/organization/departments/${id}`, { code: editDeptCode.value, name: editDeptName.value }, {
        onSuccess: () => { editingDeptId.value = null; },
    });
};

const startEditPos = (p: { id: number; code: string; title: string }): void => {
    editingPosId.value = p.id;
    editPosCode.value = p.code;
    editPosTitle.value = p.title;
};

const savePos = (id: number): void => {
    router.patch(`/organization/job-positions/${id}`, { code: editPosCode.value, title: editPosTitle.value }, {
        onSuccess: () => { editingPosId.value = null; },
    });
};
</script>

<template>
    <AppLayout>
        <div class="space-y-6">
            <div>
                <h1 class="text-2xl font-bold tracking-tight text-slate-900">Organization Hierarchy, Cost Centres & Projects (Full CRUD & Pagination)</h1>
                <p class="text-sm text-slate-500">Create, edit/modify, and delete branches, departments, teams, cost centres, projects, job grades, and positions.</p>
            </div>

            
            <!-- Create Legal Entity / Subsidiary -->
            <Card>
                <CardHeader><CardTitle class="text-base">Register New Country Legal Entity / Subsidiary</CardTitle></CardHeader>
                <CardContent>
                    <form class="grid grid-cols-1 md:grid-cols-6 gap-2 text-xs" @submit.prevent="leForm.post('/organization/legal-entities', { onSuccess: () => leForm.reset('code', 'legal_name', 'registration_number') })">
                        <select v-model="leForm.country_id" class="rounded-md border border-slate-300 px-2 py-1.5">
                            <option v-for="c in countries ?? []" :key="c.id" :value="c.id">{{ c.name }}</option>
                        </select>
                        <select v-model="leForm.base_currency_id" class="rounded-md border border-slate-300 px-2 py-1.5">
                            <option v-for="cur in currencies ?? []" :key="cur.id" :value="cur.id">{{ cur.code }}</option>
                        </select>
                        <Input v-model="leForm.code" placeholder="LE-DE-01" required />
                        <Input v-model="leForm.legal_name" placeholder="Noor Staffing GmbH" required />
                        <Input v-model="leForm.timezone" placeholder="Europe/Berlin" required />
                        <Button type="submit" size="sm">Create Legal Entity</Button>
                    </form>
                </CardContent>
            </Card>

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
                                <option v-for="d in departments.data" :key="d.id" :value="d.id">{{ d.legal_entity_code }} · {{ d.name }}</option>
                            </select>
                            <div class="grid grid-cols-2 gap-2">
                                <Input v-model="teamForm.code" placeholder="TM-CORE" required />
                                <Input v-model="teamForm.name" placeholder="Core Platform Squad" required />
                            </div>
                            <Button type="submit" size="sm" :disabled="departments.data.length === 0">Create Team</Button>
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
                                <Input v-model="gradeForm.rank_order" type="number" min="1" required />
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
                                    <option v-for="d in departments.data" :key="d.id" :value="d.id">{{ d.name }}</option>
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

            <!-- Paginated CRUD Tables for Branches, Departments & Positions -->
            <div class="grid grid-cols-1 lg:grid-cols-3 gap-5 text-xs">
                <Card>
                    <CardHeader>
                        <CardTitle class="text-base">Branches ({{ branches.total }})</CardTitle>
                        <CardDescription>Page {{ branches.current_page }} of {{ branches.last_page }}</CardDescription>
                    </CardHeader>
                    <CardContent class="space-y-2">
                        <div v-for="b in branches.data" :key="b.id" class="p-2 rounded bg-slate-50 border">
                            <div v-if="editingBranchId === b.id" class="space-y-1.5">
                                <Input v-model="editBranchCode" class="h-7 text-xs" />
                                <Input v-model="editBranchName" class="h-7 text-xs" />
                                <div class="flex gap-1">
                                    <Button size="sm" @click="saveBranch(b.id)">Save</Button>
                                    <Button size="sm" variant="ghost" @click="editingBranchId = null">Cancel</Button>
                                </div>
                            </div>
                            <div v-else class="flex items-center justify-between">
                                <span><strong>{{ b.code }}</strong> · {{ b.name }} ({{ b.legal_entity_code }})</span>
                                <div class="space-x-1.5">
                                    <button type="button" class="text-emerald-700 underline" @click="startEditBranch(b)">Edit</button>
                                    <button type="button" class="text-red-600 underline" @click="router.delete(`/organization/branches/${b.id}`)">Delete</button>
                                </div>
                            </div>
                        </div>
                        <div v-if="branches.last_page > 1" class="flex flex-wrap gap-1 pt-2">
                            <template v-for="(lnk, i) in branches.links" :key="i">
                                <Link v-if="lnk.url" :href="lnk.url" class="px-2 py-0.5 rounded border" :class="lnk.active ? 'bg-slate-900 text-white' : ''" v-html="lnk.label" />
                            </template>
                        </div>
                    </CardContent>
                </Card>

                <Card>
                    <CardHeader>
                        <CardTitle class="text-base">Departments ({{ departments.total }})</CardTitle>
                        <CardDescription>Page {{ departments.current_page }} of {{ departments.last_page }}</CardDescription>
                    </CardHeader>
                    <CardContent class="space-y-2">
                        <div v-for="d in departments.data" :key="d.id" class="p-2 rounded bg-slate-50 border">
                            <div v-if="editingDeptId === d.id" class="space-y-1.5">
                                <Input v-model="editDeptCode" class="h-7 text-xs" />
                                <Input v-model="editDeptName" class="h-7 text-xs" />
                                <div class="flex gap-1">
                                    <Button size="sm" @click="saveDept(d.id)">Save</Button>
                                    <Button size="sm" variant="ghost" @click="editingDeptId = null">Cancel</Button>
                                </div>
                            </div>
                            <div v-else class="flex items-center justify-between">
                                <span><strong>{{ d.code }}</strong> · {{ d.name }} ({{ d.legal_entity_code }})</span>
                                <div class="space-x-1.5">
                                    <button type="button" class="text-emerald-700 underline" @click="startEditDept(d)">Edit</button>
                                    <button type="button" class="text-red-600 underline" @click="router.delete(`/organization/departments/${d.id}`)">Delete</button>
                                </div>
                            </div>
                        </div>
                        <div v-if="departments.last_page > 1" class="flex flex-wrap gap-1 pt-2">
                            <template v-for="(lnk, i) in departments.links" :key="i">
                                <Link v-if="lnk.url" :href="lnk.url" class="px-2 py-0.5 rounded border" :class="lnk.active ? 'bg-slate-900 text-white' : ''" v-html="lnk.label" />
                            </template>
                        </div>
                    </CardContent>
                </Card>

                <Card>
                    <CardHeader>
                        <CardTitle class="text-base">Job Positions ({{ positions.total }})</CardTitle>
                        <CardDescription>Page {{ positions.current_page }} of {{ positions.last_page }}</CardDescription>
                    </CardHeader>
                    <CardContent class="space-y-2">
                        <div v-for="p in positions.data" :key="p.id" class="p-2 rounded bg-slate-50 border">
                            <div v-if="editingPosId === p.id" class="space-y-1.5">
                                <Input v-model="editPosCode" class="h-7 text-xs" />
                                <Input v-model="editPosTitle" class="h-7 text-xs" />
                                <div class="flex gap-1">
                                    <Button size="sm" @click="savePos(p.id)">Save</Button>
                                    <Button size="sm" variant="ghost" @click="editingPosId = null">Cancel</Button>
                                </div>
                            </div>
                            <div v-else class="flex items-center justify-between">
                                <span><strong>{{ p.code }}</strong> · {{ p.title }} ({{ p.legal_entity_code }})</span>
                                <div class="space-x-1.5">
                                    <button type="button" class="text-emerald-700 underline" @click="startEditPos(p)">Edit</button>
                                    <button type="button" class="text-red-600 underline" @click="router.delete(`/organization/job-positions/${p.id}`)">Delete</button>
                                </div>
                            </div>
                        </div>
                        <div v-if="positions.last_page > 1" class="flex flex-wrap gap-1 pt-2">
                            <template v-for="(lnk, i) in positions.links" :key="i">
                                <Link v-if="lnk.url" :href="lnk.url" class="px-2 py-0.5 rounded border" :class="lnk.active ? 'bg-slate-900 text-white' : ''" v-html="lnk.label" />
                            </template>
                        </div>
                    </CardContent>
                </Card>
            </div>

            <!-- Interactive Organization Tree & Active Project Roster -->
            <Card>
                <CardHeader>
                    <CardTitle class="text-base">Multi-Country Organizational Tree ({{ legalEntities.length }} Legal Entities) & Active Projects ({{ projects.length }})</CardTitle>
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
                                <p class="font-semibold text-slate-700">Teams & Cost Centres:</p>
                                <div class="flex flex-wrap gap-1.5 mt-1">
                                    <Badge v-for="t in teams" :key="t.id" variant="outline">
                                        {{ t.name }}
                                        <button type="button" class="ml-1 text-red-600" @click="router.delete(`/organization/teams/${t.id}`)">×</button>
                                    </Badge>
                                    <Badge v-for="cc in costCentres.filter(x => x.legal_entity_id === le.id)" :key="cc.id" variant="secondary">
                                        {{ cc.code }}: {{ cc.name }}
                                        <button type="button" class="ml-1 text-red-600" @click="router.delete(`/organization/cost-centres/${cc.id}`)">×</button>
                                    </Badge>
                                </div>
                            </div>
                        </div>
                    </div>

                    <div v-if="projects.length > 0" class="border-t pt-3 space-y-1.5">
                        <p class="font-semibold text-slate-800">Active Projects</p>
                        <div v-for="pr in projects" :key="pr.id" class="p-2 rounded bg-slate-50 border flex justify-between items-center">
                            <span><strong>{{ pr.code }}</strong> — {{ pr.name }} ({{ pr.legal_entity_code }})</span>
                            <button type="button" class="text-red-600 underline" @click="router.delete(`/organization/projects/${pr.id}`)">Delete Project</button>
                        </div>
                    </div>
                </CardContent>
            </Card>
        </div>
    </AppLayout>
</template>
