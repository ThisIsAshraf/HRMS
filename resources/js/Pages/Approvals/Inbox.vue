<script setup lang="ts">
import { ref } from 'vue';
import { Link, router } from '@inertiajs/vue3';
import AppLayout from '@/Layouts/AppLayout.vue';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';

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
    pendingLeaves?: Array<{
        uuid: string;
        start_date: string;
        end_date: string;
        total_days: string;
        employee_number: string;
        first_name: string;
        last_name: string | null;
        leave_type_name: string;
    }>;
    pendingExpenses?: Array<{
        uuid: string;
        claim_number: string;
        total_claimed_amount: string;
        employee_number: string;
        first_name: string;
        last_name: string | null;
    }>;
    notifications: Array<{ id: number; title: string; body: string; sent_at: string }>;
}>();

const commentsByUuid = ref<Record<string, string>>({});

const act = (uuid: string, decision: 'approved' | 'rejected'): void => {
    router.post(`/approvals/${uuid}/act`, {
        decision,
        comments: commentsByUuid.value[uuid] || null,
    });
};
</script>

<template>
    <AppLayout>
        <div class="space-y-6 min-w-0">
            <div>
                <h1 class="text-2xl font-bold tracking-tight text-slate-900">Unified Approvals Inbox & Alerts</h1>
                <p class="text-sm text-slate-500">Action pending leave, expense, and lifecycle workflow steps—including active out-of-office delegations.</p>
            </div>

            <div class="grid grid-cols-1 lg:grid-cols-3 gap-6 min-w-0">
                <Card class="lg:col-span-2 min-w-0">
                    <CardHeader>
                        <CardTitle class="text-base">Workflow Approval Queue ({{ instances.length }})</CardTitle>
                        <CardDescription>Every decision records actor attribution and automatic delegation tracking.</CardDescription>
                    </CardHeader>
                    <CardContent class="space-y-4 text-xs">
                        <div v-for="inst in instances" :key="inst.uuid" class="p-3 rounded border bg-slate-50 flex flex-col gap-2.5">
                            <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-2">
                                <div class="min-w-0">
                                    <p class="font-semibold text-sm text-slate-900 break-words">
                                        {{ inst.workflow_name }} <span class="text-slate-400">({{ inst.subject_type }} #{{ inst.subject_id }})</span>
                                    </p>
                                    <p class="text-slate-600">
                                        Initiated by: {{ inst.initiator_name ?? 'System' }} · Active Step: <strong>{{ inst.active_step_name ?? 'Completed' }}</strong>
                                    </p>
                                </div>
                                <Badge :variant="inst.status === 'approved' ? 'default' : 'secondary'">{{ inst.status }}</Badge>
                            </div>

                            <div v-if="inst.status === 'in_progress'" class="flex flex-col sm:flex-row items-stretch sm:items-center gap-2">
                                <Input
                                    v-model="commentsByUuid[inst.uuid]"
                                    placeholder="Optional decision notes / delegation comment..."
                                    class="h-8 text-xs bg-white flex-1"
                                />
                                <div class="flex items-center gap-2 shrink-0">
                                    <Button size="sm" @click="act(inst.uuid, 'approved')">Approve</Button>
                                    <Button size="sm" variant="destructive" @click="act(inst.uuid, 'rejected')">Reject</Button>
                                </div>
                            </div>
                        </div>

                        <div v-if="(pendingLeaves?.length ?? 0) > 0" class="border-t pt-3 space-y-2">
                            <p class="font-semibold text-slate-800">Pending Leave Requests ({{ pendingLeaves?.length }})</p>
                            <div v-for="lv in pendingLeaves" :key="lv.uuid" class="p-2.5 rounded border bg-amber-50/40 flex flex-wrap items-center justify-between gap-2">
                                <span><strong>{{ lv.first_name }} {{ lv.last_name ?? '' }}</strong> ({{ lv.employee_number }}) · {{ lv.leave_type_name }} ({{ lv.start_date }} → {{ lv.end_date }}, {{ lv.total_days }}d)</span>
                                <Button size="sm" @click="router.post(`/leave-attendance/requests/${lv.uuid}/decide`, { decision: 'approved' })">Approve Leave</Button>
                            </div>
                        </div>

                        <div v-if="(pendingExpenses?.length ?? 0) > 0" class="border-t pt-3 space-y-2">
                            <p class="font-semibold text-slate-800">Pending Expense Claims ({{ pendingExpenses?.length }})</p>
                            <div v-for="exp in pendingExpenses" :key="exp.uuid" class="p-2.5 rounded border bg-blue-50/40 flex flex-wrap items-center justify-between gap-2">
                                <span><strong>{{ exp.claim_number }}</strong> — {{ exp.first_name }} {{ exp.last_name ?? '' }} ({{ exp.employee_number }}) · {{ exp.total_claimed_amount }}</span>
                                <Link href="/talent-expenses"><Button size="sm" variant="outline">Review Claim</Button></Link>
                            </div>
                        </div>

                        <div v-if="instances.length === 0 && (pendingLeaves?.length ?? 0) === 0 && (pendingExpenses?.length ?? 0) === 0" class="text-slate-500 py-6 text-center space-y-2">
                            <p>No workflow instances or pending approval items queued right now.</p>
                            <p class="text-[11px] text-slate-400">
                                Submitting a leave request, expense claim, or workflow item automatically enqueues an approval step here.
                            </p>
                        </div>
                    </CardContent>
                </Card>

                <Card class="min-w-0">
                    <CardHeader><CardTitle class="text-base">In-App Notifications ({{ notifications.length }})</CardTitle></CardHeader>
                    <CardContent class="space-y-2 text-xs">
                        <div v-for="n in notifications" :key="n.id" class="p-2.5 rounded border bg-amber-50/60 break-words">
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
