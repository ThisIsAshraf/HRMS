<script setup lang="ts">
import { useForm } from '@inertiajs/vue3';
import AppLayout from '@/Layouts/AppLayout.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import { Badge } from '@/components/ui/badge';

const props = defineProps<{
    legalEntities: Array<{ id: number; code: string; legal_name: string; country_name: string; currency_code: string; timezone: string }>;
    branches: Array<{ id: number; legal_entity_id: number; code: string; name: string; timezone: string; is_head_office: boolean; legal_entity_code: string }>;
    departments: Array<{ id: number; legal_entity_id: number; code: string; name: string; legal_entity_code: string }>;
    teams: Array<{ id: number; department_id: number; code: string; name: string; department_name: string }>;
    costCentres: Array<{ id: number; legal_entity_id: number; code: string; name: string; legal_entity_code: string }>;
    jobGrades: Array<{ id: number; code: string; name: string; level_order: number }>;
    positions: Array<{ id: number; legal_entity_id: number; department_id: number | null; code: string; title: string; budgeted_headcount: number; legal_entity_code: string; department_name: string | null; grade_code: string | null }>;
}>();

const branchForm = useForm({ legal_entity_id: props.legalEntities[0]?.id ?? '', code: '', name: '' });
const deptForm = useForm({ legal_entity_id: props.legalEntities[0]?.id ?? '', code: '', name: '' });
const teamForm = useForm({ department_id: props.departments[0]?.id ?? '', code: '', name: '' });
const ccForm = useForm({ legal_entity_id: props.legalEntities[0]?.id ?? '', code: '', name: '' });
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
                <h1 class="text-2xl font-bold tracking-tight text-slate-900">Organization Hierarchy & Structure</h1>
                <p class="text-sm text-slate-500">Manage legal entities, branches, departments, teams, cost centres, job grades, and budgeted positions.</p>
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

            <!-- Row 2: Cost Centres, Job Grades, Job Positions -->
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

            <!-- Interactive Organization Tree -->
            <Card>
                <CardHeader>
                    <CardTitle class="text-base">Multi-Country Organizational Tree ({{ legalEntities.length }} Legal Entities)</CardTitle>
                    <CardDescription>Live hierarchy across countries, branches, departments, teams, cost centres, and budgeted positions.</CardDescription>
                </CardHeader>
                <CardContent class="grid grid-cols-1 md:grid-cols-2 gap-4 text-xs">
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
                            <p class="font-semibold text-slate-700">Departments & Positions:</p>
                            <div class="space-y-1 mt-1">
                                <div v-for="d in departments.filter(x => x.legal_entity_id === le.id)" :key="d.id" class="pl-2 border-l-2 border-emerald-500">
                                    <span class="font-medium">{{ d.name }} ({{ d.code }})</span>
                                    <span v-for="t in teams.filter(x => x.department_id === d.id)" :key="t.id" class="ml-1.5 text-slate-500">[Team: {{ t.name }}]</span>
                                </div>
                                <div class="flex flex-wrap gap-1 mt-1">
                                    <Badge v-for="p in positions.filter(x => x.legal_entity_id === le.id)" :key="p.id" variant="secondary">
                                        {{ p.title }} (HC: {{ p.budgeted_headcount }})
                                    </Badge>
                                </div>
                            </div>
                        </div>
                        <div v-if="costCentres.filter(x => x.legal_entity_id === le.id).length > 0">
                            <p class="font-semibold text-slate-700">Cost Centres:</p>
                            <div class="flex flex-wrap gap-1 mt-1">
                                <Badge v-for="cc in costCentres.filter(x => x.legal_entity_id === le.id)" :key="cc.id" variant="outline">{{ cc.code }}: {{ cc.name }}</Badge>
                            </div>
                        </div>
                    </div>
                </CardContent>
            </Card>
        </div>
    </AppLayout>
</template>
