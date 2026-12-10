<script setup lang="ts">
import { router, useForm } from '@inertiajs/vue3';
import AppLayout from '@/Layouts/AppLayout.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import { Badge } from '@/components/ui/badge';

const props = defineProps<{
    legalEntities: Array<{ id: number; code: string; legal_name: string }>;
    departments: Array<{ id: number; legal_entity_id: number; name: string }>;
    jobPositions: Array<{ id: number; legal_entity_id: number; title: string }>;
    openings: Array<{ id: number; uuid: string; title: string; requisition_code: string; legal_entity_code: string; status: string }>;
    applications: Array<{ id: number; uuid: string; first_name: string; last_name: string | null; primary_email: string; opening_title: string; stage_code: string; stage_name: string; status: string }>;
}>();

const openingForm = useForm({
    legal_entity_id: props.legalEntities[0]?.id ?? '',
    department_id: props.departments[0]?.id ?? '',
    job_position_id: props.jobPositions[0]?.id ?? '',
    requisition_code: 'REQ-2026-01',
    title: '',
    headcount_requested: 1,
    description: 'Full-time role',
});

const appForm = useForm({
    job_opening_id: props.openings[0]?.id ?? '',
    first_name: '',
    last_name: '',
    primary_email: '',
    source: 'linkedin',
});

const moveStage = (uuid: string, stageCode: string): void => {
    router.post(`/recruitment/applications/${uuid}/stage`, { stage_code: stageCode });
};
</script>

<template>
    <AppLayout>
        <div class="space-y-6">
            <div>
                <h1 class="text-2xl font-bold tracking-tight text-slate-900">Recruitment (ATS) & Talent Pipeline</h1>
                <p class="text-sm text-slate-500">Manage approved requisitions, candidate stages, offers, and seamless conversion to EmployeeCore.</p>
            </div>

            <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
                <Card>
                    <CardHeader>
                        <CardTitle class="text-base">Publish Job Requisition & Opening</CardTitle>
                        <CardDescription>Create a scoped opening linked to an approved position.</CardDescription>
                    </CardHeader>
                    <CardContent>
                        <form class="space-y-3" @submit.prevent="openingForm.post('/recruitment/openings', { onSuccess: () => openingForm.reset('title') })">
                            <div>
                                <Label>Legal Entity</Label>
                                <select v-model="openingForm.legal_entity_id" class="mt-1 w-full rounded-md border border-slate-300 px-3 py-2 text-sm">
                                    <option v-for="le in legalEntities" :key="le.id" :value="le.id">{{ le.code }} - {{ le.legal_name }}</option>
                                </select>
                            </div>
                            <div class="grid grid-cols-2 gap-2">
                                <div>
                                    <Label>Requisition Code</Label>
                                    <Input v-model="openingForm.requisition_code" required />
                                </div>
                                <div>
                                    <Label>Job Title</Label>
                                    <Input v-model="openingForm.title" placeholder="Senior Cloud Architect" required />
                                </div>
                            </div>
                            <Button type="submit" size="sm" :disabled="openingForm.processing">Publish Opening</Button>
                        </form>
                    </CardContent>
                </Card>

                <Card>
                    <CardHeader>
                        <CardTitle class="text-base">Add Candidate Application</CardTitle>
                    </CardHeader>
                    <CardContent>
                        <form class="space-y-3" @submit.prevent="appForm.post('/recruitment/applications', { onSuccess: () => appForm.reset('first_name', 'last_name', 'primary_email') })">
                            <div>
                                <Label>Job Opening</Label>
                                <select v-model="appForm.job_opening_id" class="mt-1 w-full rounded-md border border-slate-300 px-3 py-2 text-sm" required>
                                    <option v-for="op in openings" :key="op.id" :value="op.id">{{ op.title }} ({{ op.legal_entity_code }})</option>
                                </select>
                            </div>
                            <div class="grid grid-cols-2 gap-2">
                                <div>
                                    <Label>First Name</Label>
                                    <Input v-model="appForm.first_name" required />
                                </div>
                                <div>
                                    <Label>Last Name</Label>
                                    <Input v-model="appForm.last_name" />
                                </div>
                            </div>
                            <div>
                                <Label>Email</Label>
                                <Input v-model="appForm.primary_email" type="email" required />
                            </div>
                            <Button type="submit" size="sm" :disabled="appForm.processing">Add Candidate</Button>
                        </form>
                    </CardContent>
                </Card>
            </div>

            <Card>
                <CardHeader><CardTitle class="text-base">Active Candidate Pipeline</CardTitle></CardHeader>
                <CardContent class="space-y-2 text-xs">
                    <div v-for="app in applications" :key="app.uuid" class="p-3 rounded border bg-slate-50 flex items-center justify-between">
                        <div>
                            <p class="font-semibold text-sm">{{ app.first_name }} {{ app.last_name }} ({{ app.primary_email }})</p>
                            <p class="text-slate-500">Applied for: {{ app.opening_title }}</p>
                        </div>
                        <div class="flex items-center gap-2">
                            <Badge>{{ app.stage_name }}</Badge>
                            <button v-if="app.stage_code === 'applied'" type="button" class="text-blue-700 underline" @click="moveStage(app.uuid, 'interview')">Advance to Interview</button>
                            <button v-if="app.stage_code === 'interview'" type="button" class="text-emerald-700 underline" @click="moveStage(app.uuid, 'offer')">Extend Offer</button>
                        </div>
                    </div>
                </CardContent>
            </Card>
        </div>
    </AppLayout>
</template>
