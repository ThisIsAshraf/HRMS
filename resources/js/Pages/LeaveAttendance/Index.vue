<script setup lang="ts">
import { router, useForm } from '@inertiajs/vue3';
import AppLayout from '@/Layouts/AppLayout.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import { Badge } from '@/components/ui/badge';

const props = defineProps<{
    employments: Array<{ id: number; uuid: string; employee_number: string; work_timezone: string; first_name: string; last_name: string | null; legal_entity_code: string }>;
    leaveTypes: Array<{ id: number; code: string; name: string }>;
    leavePolicies: Array<{ id: number; code: string; name: string; leave_type_name: string; legal_entity_code: string }>;
    leaveRequests: Array<{ id: number; uuid: string; employee_number: string; first_name: string; last_name: string | null; leave_type_name: string; start_date: string; end_date: string; total_days: string; status: string }>;
    attendanceRecords: Array<{ id: number; employee_number: string; first_name: string; last_name: string | null; work_date: string; work_timezone: string; worked_minutes: number; late_minutes: number; status: string }>;
}>();

const leaveForm = useForm({
    employment_id: props.employments[0]?.id ?? '',
    leave_type_id: props.leaveTypes[0]?.id ?? '',
    start_date: new Date().toISOString().slice(0, 10),
    end_date: new Date().toISOString().slice(0, 10),
    day_portion: 'full_day',
    reason: '',
});

const decideLeave = (uuid: string, decision: 'approved' | 'rejected'): void => {
    router.post(`/leave-attendance/requests/${uuid}/decide`, { decision });
};

const punch = (action: 'clock_in' | 'clock_out'): void => {
    if (!leaveForm.employment_id) return;
    router.post('/leave-attendance/clock', { employment_id: leaveForm.employment_id, action });
};
</script>

<template>
    <AppLayout>
        <div class="space-y-6">
            <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
                <div>
                    <h1 class="text-2xl font-bold tracking-tight text-slate-900">Leave & Attendance Operations</h1>
                    <p class="text-sm text-slate-500">Double-entry leave ledger with country holiday calendars & UTC-normalized time tracking.</p>
                </div>
                <div class="flex gap-2">
                    <Button size="sm" @click="punch('clock_in')">Clock In (Now UTC)</Button>
                    <Button size="sm" variant="outline" @click="punch('clock_out')">Clock Out</Button>
                </div>
            </div>

            <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
                <Card>
                    <CardHeader>
                        <CardTitle class="text-base">Submit Leave Request</CardTitle>
                        <CardDescription>Automatically excludes entity weekend days and public holidays.</CardDescription>
                    </CardHeader>
                    <CardContent>
                        <form class="space-y-3" @submit.prevent="leaveForm.post('/leave-attendance/requests', { onSuccess: () => leaveForm.reset('reason') })">
                            <div>
                                <Label>Employee</Label>
                                <select v-model="leaveForm.employment_id" class="mt-1 w-full rounded-md border border-slate-300 px-3 py-2 text-sm" required>
                                    <option v-for="e in employments" :key="e.id" :value="e.id">{{ e.employee_number }} - {{ e.first_name }} {{ e.last_name }} ({{ e.legal_entity_code }})</option>
                                </select>
                            </div>
                            <div class="grid grid-cols-2 gap-2">
                                <div>
                                    <Label>Leave Type</Label>
                                    <select v-model="leaveForm.leave_type_id" class="mt-1 w-full rounded-md border border-slate-300 px-3 py-2 text-sm">
                                        <option v-for="lt in leaveTypes" :key="lt.id" :value="lt.id">{{ lt.name }}</option>
                                    </select>
                                </div>
                                <div>
                                    <Label>Day Portion</Label>
                                    <select v-model="leaveForm.day_portion" class="mt-1 w-full rounded-md border border-slate-300 px-3 py-2 text-sm">
                                        <option value="full_day">Full Day</option>
                                        <option value="first_half">First Half (0.5)</option>
                                        <option value="second_half">Second Half (0.5)</option>
                                    </select>
                                </div>
                            </div>
                            <div class="grid grid-cols-2 gap-2">
                                <div>
                                    <Label>Start Date</Label>
                                    <Input v-model="leaveForm.start_date" type="date" required />
                                </div>
                                <div>
                                    <Label>End Date</Label>
                                    <Input v-model="leaveForm.end_date" type="date" required />
                                </div>
                            </div>
                            <Button type="submit" size="sm" :disabled="leaveForm.processing">Submit Request</Button>
                        </form>
                    </CardContent>
                </Card>

                <Card>
                    <CardHeader><CardTitle class="text-base">Recent Leave Requests</CardTitle></CardHeader>
                    <CardContent class="space-y-2 text-xs">
                        <div v-for="lr in leaveRequests" :key="lr.uuid" class="p-3 rounded border bg-slate-50 flex items-center justify-between">
                            <div>
                                <p class="font-semibold text-sm">{{ lr.first_name }} {{ lr.last_name }} · {{ lr.leave_type_name }}</p>
                                <p class="text-slate-500">{{ lr.start_date }} → {{ lr.end_date }} ({{ lr.total_days }} days)</p>
                            </div>
                            <div class="flex items-center gap-2">
                                <Badge>{{ lr.status }}</Badge>
                                <button v-if="lr.status === 'pending'" type="button" class="text-emerald-700 underline" @click="decideLeave(lr.uuid, 'approved')">Approve</button>
                            </div>
                        </div>
                    </CardContent>
                </Card>
            </div>
        </div>
    </AppLayout>
</template>
