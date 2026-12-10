<script setup lang="ts">
import { router } from '@inertiajs/vue3';
import AppLayout from '@/Layouts/AppLayout.vue';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';

defineProps<{
    instances: Array<{
        id: number;
        uuid: string;
        subject_type: string;
        subject_id: number;
        current_step_order: number;
        status: string;
        workflow_name: string;
        module: string;
        initiator_name: string | null;
        active_step_name: string | null;
    }>;
    notifications: Array<{ id: number; title: string; body: string; sent_at: string }>;
}>();

const act = (uuid: string, decision: 'approved' | 'rejected'): void => {
    router.post(`/approvals/${uuid}/act`, { decision });
};
</script>

<template>
    <AppLayout>
        <div class="space-y-6">
            <div>
                <h1 class="text-2xl font-bold tracking-tight text-slate-900">Unified Approvals Inbox & Alerts</h1>
                <p class="text-sm text-slate-500">Action pending leave, expense, and lifecycle workflow steps—including active out-of-office delegations.</p>
            </div>

            <div class="grid grid-cols-1 lg:grid-cols-3 gap-6">
                <Card class="lg:col-span-2">
                    <CardHeader>
                        <CardTitle class="text-base">Workflow Approval Queue ({{ instances.length }})</CardTitle>
                        <CardDescription>Every decision records actor attribution and automatic delegation tracking.</CardDescription>
                    </CardHeader>
                    <CardContent class="space-y-3 text-xs">
                        <div v-for="inst in instances" :key="inst.uuid" class="p-3 rounded border bg-slate-50 flex flex-col sm:flex-row sm:items-center sm:justify-between gap-2">
                            <div>
                                <p class="font-semibold text-sm text-slate-900">{{ inst.workflow_name }} <span class="text-slate-400">({{ inst.subject_type }} #{{ inst.subject_id }})</span></p>
                                <p class="text-slate-600">
                                    Initiated by: {{ inst.initiator_name ?? 'System' }} · Active Step: <strong>{{ inst.active_step_name ?? 'Completed' }}</strong>
                                </p>
                            </div>
                            <div class="flex items-center gap-2">
                                <Badge :variant="inst.status === 'approved' ? 'default' : 'secondary'">{{ inst.status }}</Badge>
                                <template v-if="inst.status === 'in_progress'">
                                    <Button size="sm" @click="act(inst.uuid, 'approved')">Approve</Button>
                                    <Button size="sm" variant="destructive" @click="act(inst.uuid, 'rejected')">Reject</Button>
                                </template>
                            </div>
                        </div>
                        <p v-if="instances.length === 0" class="text-slate-400 py-6 text-center">No workflow instances queued yet.</p>
                    </CardContent>
                </Card>

                <Card>
                    <CardHeader><CardTitle class="text-base">In-App Notifications ({{ notifications.length }})</CardTitle></CardHeader>
                    <CardContent class="space-y-2 text-xs">
                        <div v-for="n in notifications" :key="n.id" class="p-2.5 rounded border bg-amber-50/60">
                            <p class="font-semibold text-slate-900">{{ n.title }}</p>
                            <p class="text-slate-600 mt-0.5">{{ n.body }}</p>
                        </div>
                        <p v-if="notifications.length === 0" class="text-slate-400 py-4 text-center">No notifications yet.</p>
                    </CardContent>
                </Card>
            </div>
        </div>
    </AppLayout>
</template>
