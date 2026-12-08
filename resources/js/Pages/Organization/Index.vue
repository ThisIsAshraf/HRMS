<script setup lang="ts">
import { useForm } from '@inertiajs/vue3';
import AppLayout from '@/Layouts/AppLayout.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import { Badge } from '@/components/ui/badge';

const props = defineProps<{
    legalEntities: Array<{ id: number; uuid: string; code: string; legal_name: string; timezone: string; country_name: string; currency_code: string }>;
    branches: Array<{ id: number; code: string; name: string; timezone: string; is_head_office: boolean; legal_entity_code: string }>;
    departments: Array<{ id: number; code: string; name: string; legal_entity_code: string }>;
    jobPositions: Array<{ id: number; code: string; title: string; headcount_limit: number; legal_entity_code: string; department_name: string | null }>;
}>();

const defaultEntityId = props.legalEntities[0]?.id ?? 1;

const branchForm = useForm({ legal_entity_id: defaultEntityId, code: '', name: '', timezone: '', is_head_office: false });
const deptForm = useForm({ legal_entity_id: defaultEntityId, code: '', name: '' });
const posForm = useForm({ legal_entity_id: defaultEntityId, department_id: '', code: '', title: '', headcount_limit: 1 });
</script>

<template>
    <AppLayout>
        <div class="space-y-6">
            <div>
                <h1 class="text-2xl font-bold tracking-tight text-slate-900">Organization Structure</h1>
                <p class="text-sm text-slate-500">Manage legal entities, branches, departments, and authorized job positions.</p>
            </div>

            <!-- Quick Creation Grid -->
            <div class="grid grid-cols-1 lg:grid-cols-3 gap-4">
                <Card>
                    <CardHeader>
                        <CardTitle class="text-base">Add Branch</CardTitle>
                        <CardDescription>Create a regional office under a legal entity.</CardDescription>
                    </CardHeader>
                    <CardContent>
                        <form class="space-y-3" @submit.prevent="branchForm.post('/organization/branches', { onSuccess: () => branchForm.reset('code', 'name', 'timezone') })">
                            <div>
                                <Label>Legal Entity</Label>
                                <select v-model="branchForm.legal_entity_id" class="mt-1 w-full rounded-md border border-slate-300 px-3 py-2 text-sm">
                                    <option v-for="le in legalEntities" :key="le.id" :value="le.id">{{ le.code }} - {{ le.legal_name }}</option>
                                </select>
                            </div>
                            <div class="grid grid-cols-2 gap-2">
                                <div>
                                    <Label>Branch Code</Label>
                                    <Input v-model="branchForm.code" placeholder="BR-CTG" required />
                                </div>
                                <div>
                                    <Label>Branch Name</Label>
                                    <Input v-model="branchForm.name" placeholder="Chattogram Hub" required />
                                </div>
                            </div>
                            <Button type="submit" size="sm" :disabled="branchForm.processing">Create Branch</Button>
                        </form>
                    </CardContent>
                </Card>

                <Card>
                    <CardHeader>
                        <CardTitle class="text-base">Add Department</CardTitle>
                        <CardDescription>Define functional departments per entity.</CardDescription>
                    </CardHeader>
                    <CardContent>
                        <form class="space-y-3" @submit.prevent="deptForm.post('/organization/departments', { onSuccess: () => deptForm.reset('code', 'name') })">
                            <div>
                                <Label>Legal Entity</Label>
                                <select v-model="deptForm.legal_entity_id" class="mt-1 w-full rounded-md border border-slate-300 px-3 py-2 text-sm">
                                    <option v-for="le in legalEntities" :key="le.id" :value="le.id">{{ le.code }} - {{ le.legal_name }}</option>
                                </select>
                            </div>
                            <div class="grid grid-cols-2 gap-2">
                                <div>
                                    <Label>Dept Code</Label>
                                    <Input v-model="deptForm.code" placeholder="ENG" required />
                                </div>
                                <div>
                                    <Label>Department Name</Label>
                                    <Input v-model="deptForm.name" placeholder="Engineering" required />
                                </div>
                            </div>
                            <Button type="submit" size="sm" :disabled="deptForm.processing">Create Department</Button>
                        </form>
                    </CardContent>
                </Card>

                <Card>
                    <CardHeader>
                        <CardTitle class="text-base">Add Job Position</CardTitle>
                        <CardDescription>Define budgeted positions & headcount caps.</CardDescription>
                    </CardHeader>
                    <CardContent>
                        <form class="space-y-3" @submit.prevent="posForm.post('/organization/job-positions', { onSuccess: () => posForm.reset('code', 'title') })">
                            <div>
                                <Label>Legal Entity</Label>
                                <select v-model="posForm.legal_entity_id" class="mt-1 w-full rounded-md border border-slate-300 px-3 py-2 text-sm">
                                    <option v-for="le in legalEntities" :key="le.id" :value="le.id">{{ le.code }} - {{ le.legal_name }}</option>
                                </select>
                            </div>
                            <div class="grid grid-cols-2 gap-2">
                                <div>
                                    <Label>Position Code</Label>
                                    <Input v-model="posForm.code" placeholder="POS-SWE-01" required />
                                </div>
                                <div>
                                    <Label>Job Title</Label>
                                    <Input v-model="posForm.title" placeholder="Senior Engineer" required />
                                </div>
                            </div>
                            <Button type="submit" size="sm" :disabled="posForm.processing">Create Position</Button>
                        </form>
                    </CardContent>
                </Card>
            </div>

            <!-- Directory Tables -->
            <div class="grid grid-cols-1 lg:grid-cols-2 gap-4">
                <Card>
                    <CardHeader><CardTitle class="text-base">Branches ({{ branches.length }})</CardTitle></CardHeader>
                    <CardContent class="space-y-2 text-sm">
                        <div v-for="b in branches" :key="b.id" class="flex items-center justify-between border-b pb-2">
                            <div>
                                <p class="font-medium">{{ b.name }} <span class="text-xs text-slate-400">({{ b.code }})</span></p>
                                <p class="text-xs text-slate-500">{{ b.legal_entity_code }} · {{ b.timezone }}</p>
                            </div>
                            <Badge v-if="b.is_head_office" variant="secondary">HQ</Badge>
                        </div>
                    </CardContent>
                </Card>

                <Card>
                    <CardHeader><CardTitle class="text-base">Departments & Positions</CardTitle></CardHeader>
                    <CardContent class="space-y-2 text-sm">
                        <div v-for="d in departments" :key="d.id" class="flex items-center justify-between border-b pb-2">
                            <span>{{ d.name }} ({{ d.code }})</span>
                            <Badge variant="outline">{{ d.legal_entity_code }}</Badge>
                        </div>
                        <div v-for="p in jobPositions" :key="p.id" class="flex items-center justify-between border-b pb-2 text-xs">
                            <span><strong>{{ p.title }}</strong> ({{ p.code }})</span>
                            <Badge>{{ p.legal_entity_code }}</Badge>
                        </div>
                    </CardContent>
                </Card>
            </div>
        </div>
    </AppLayout>
</template>
