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
    employments: Array<{ id: number; employee_number: string; first_name: string; last_name: string | null; legal_entity_code: string; work_timezone: string }>;
    leaveTypes: Array<{ id: number; code: string; name: string }>;
    entitlements: Array<{ id: number; employee_number: string; first_name: string; leave_type_name: string; leave_year: number; entitled_days: string; used_days: string; available_balance_days: string }>;
    leaveRequests: Array<{ id: number; uuid: string; employee_number: string; first_name: string; leave_type_name: string; start_date: string; end_date: string; total_days: string; status: string }>;
    attendanceRecords: Array<{ id: number; employee_number: string; first_name: string; work_date: string; status: string; worked_minutes: number }>;
    holidays: Array<{ id: number; holiday_date: string; name: string; holiday_type: string; legal_entity_code: string; weekend_days: string }>;
    shifts: Array<{ id: number; code: string; name: string; start_time: string; end_time: string; legal_entity_code: string }>;
    overtimeRequests: Array<{ id: number; uuid: string; employee_number: string; first_name: string; overtime_date: string; requested_hours: string; status: string }>;
}>();

const holidayForm = useForm({
    legal_entity_id: props.legalEntities[0]?.id ?? '',
    calendar_year: 2026,
    weekend_days: 'friday,saturday',
    holiday_date: '2026-12-16',
    name: 'Victory Day',
    holiday_type: 'national',
});

const policyForm = useForm({
    legal_entity_id: props.legalEntities[0]?.id ?? '',
    leave_type_id: props.leaveTypes[0]?.id ?? '',
    code: 'POL-AL-2026',
    name: 'Annual Leave 2026',
    annual_entitlement_days: 20,
    allow_carry_forward: true,
    max_carry_forward_days: 5,
    leave_year: 2026,
});

const leaveForm = useForm({
    employment_id: props.employments[0]?.id ?? '',
    leave_type_id: props.leaveTypes[0]?.id ?? '',
    start_date: '2026-12-20',
    end_date: '2026-12-21',
    day_portion: 'full_day',
    reason: '',
});

const shiftForm = useForm({
    legal_entity_id: props.legalEntities[0]?.id ?? '',
    code: 'SH-DAY',
    name: 'Standard Day Shift',
    start_time: '09:00:00',
    end_time: '18:00:00',
    grace_late_minutes: 15,
});

const otForm = useForm({
    employment_id: props.employments[0]?.id ?? '',
    overtime_date: '2026-12-10',
    requested_hours: 2.5,
    reason: 'Production release support',
});

const clockPunch = (action: 'clock_in' | 'clock_out'): void => {
    if (!leaveForm.employment_id) return;
    router.post('/leave-attendance/clock', { employment_id: leaveForm.employment_id, action });
};
</script>

<template>
    <AppLayout>
        <div class="space-y-6">
            <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
                <div>
                    <h1 class="text-2xl font-bold tracking-tight text-slate-900">Leave, Holiday Calendars, Shifts & Attendance</h1>
                    <p class="text-sm text-slate-500">Country weekend/holiday exclusion, double-entry leave ledger, UTC/local attendance, shifts, and overtime.</p>
                </div>
                <div class="flex gap-2">
                    <Button size="sm" @click="clockPunch('clock_in')">Clock In (UTC + Local)</Button>
                    <Button size="sm" variant="outline" @click="clockPunch('clock_out')">Clock Out</Button>
                </div>
            </div>

            <!-- Row 1: Policy Allocation, Holiday Calendar, Shift Builder -->
            <div class="grid grid-cols-1 lg:grid-cols-3 gap-5">
                <Card>
                    <CardHeader><CardTitle class="text-base">1. Publish Leave Policy & Allocate</CardTitle></CardHeader>
                    <CardContent>
                        <form class="space-y-2.5" @submit.prevent="policyForm.post('/leave-attendance/policies')">
                            <select v-model="policyForm.legal_entity_id" class="w-full rounded-md border border-slate-300 px-2 py-1.5 text-sm">
                                <option v-for="le in legalEntities" :key="le.id" :value="le.id">{{ le.code }} - {{ le.legal_name }}</option>
                            </select>
                            <select v-model="policyForm.leave_type_id" class="w-full rounded-md border border-slate-300 px-2 py-1.5 text-sm">
                                <option v-for="lt in leaveTypes" :key="lt.id" :value="lt.id">{{ lt.name }}</option>
                            </select>
                            <div class="grid grid-cols-2 gap-2">
                                <Input v-model="policyForm.code" placeholder="POL-AL-26" required />
                                <Input v-model="policyForm.annual_entitlement_days" type="number" step="0.5" required />
                            </div>
                            <Button type="submit" size="sm">Publish & Allocate Balances</Button>
                        </form>
                    </CardContent>
                </Card>

                <Card>
                    <CardHeader><CardTitle class="text-base">2. Country Holiday & Weekend Calendar</CardTitle></CardHeader>
                    <CardContent>
                        <form class="space-y-2.5" @submit.prevent="holidayForm.post('/leave-attendance/holidays')">
                            <div class="grid grid-cols-2 gap-2">
                                <select v-model="holidayForm.legal_entity_id" class="rounded-md border border-slate-300 px-2 py-1.5 text-sm">
                                    <option v-for="le in legalEntities" :key="le.id" :value="le.id">{{ le.code }}</option>
                                </select>
                                <Input v-model="holidayForm.weekend_days" placeholder="friday,saturday" required />
                            </div>
                            <div class="grid grid-cols-2 gap-2">
                                <Input v-model="holidayForm.holiday_date" type="date" required />
                                <Input v-model="holidayForm.name" placeholder="Public Holiday Name" required />
                            </div>
                            <Button type="submit" size="sm">Add Public Holiday</Button>
                        </form>
                    </CardContent>
                </Card>

                <Card>
                    <CardHeader><CardTitle class="text-base">3. Define Work Shift & Overtime</CardTitle></CardHeader>
                    <CardContent class="space-y-3">
                        <form class="space-y-2 border-b pb-3" @submit.prevent="shiftForm.post('/leave-attendance/shifts')">
                            <div class="grid grid-cols-2 gap-2">
                                <select v-model="shiftForm.legal_entity_id" class="rounded-md border border-slate-300 px-2 py-1.5 text-xs">
                                    <option v-for="le in legalEntities" :key="le.id" :value="le.id">{{ le.code }}</option>
                                </select>
                                <Input v-model="shiftForm.name" placeholder="Shift Name" class="text-xs" required />
                            </div>
                            <Button type="submit" size="sm" variant="secondary">Save Shift</Button>
                        </form>
                        <form class="space-y-2" @submit.prevent="otForm.post('/leave-attendance/overtime')">
                            <div class="grid grid-cols-2 gap-2">
                                <Input v-model="otForm.overtime_date" type="date" class="text-xs" required />
                                <Input v-model="otForm.requested_hours" type="number" step="0.5" class="text-xs" required />
                            </div>
                            <Button type="submit" size="sm">Log Overtime Request</Button>
                        </form>
                    </CardContent>
                </Card>
            </div>

            <!-- Row 2: Leave Request & Balances Ledger -->
            <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
                <Card>
                    <CardHeader><CardTitle class="text-base">Submit Leave Request & Approvals</CardTitle></CardHeader>
                    <CardContent class="space-y-4">
                        <form class="space-y-2.5 border-b pb-4" @submit.prevent="leaveForm.post('/leave-attendance/requests')">
                            <div class="grid grid-cols-2 gap-2">
                                <select v-model="leaveForm.employment_id" class="rounded-md border border-slate-300 px-2 py-1.5 text-sm">
                                    <option v-for="e in employments" :key="e.id" :value="e.id">{{ e.employee_number }} - {{ e.first_name }}</option>
                                </select>
                                <select v-model="leaveForm.leave_type_id" class="rounded-md border border-slate-300 px-2 py-1.5 text-sm">
                                    <option v-for="lt in leaveTypes" :key="lt.id" :value="lt.id">{{ lt.name }}</option>
                                </select>
                            </div>
                            <div class="grid grid-cols-2 gap-2">
                                <Input v-model="leaveForm.start_date" type="date" required />
                                <Input v-model="leaveForm.end_date" type="date" required />
                            </div>
                            <Button type="submit" size="sm">Submit Leave</Button>
                        </form>

                        <div class="space-y-2 text-xs">
                            <div v-for="lr in leaveRequests" :key="lr.uuid" class="p-2.5 rounded bg-slate-50 border flex items-center justify-between">
                                <div>
                                    <p class="font-semibold">{{ lr.first_name }} ({{ lr.employee_number }}) · {{ lr.leave_type_name }}</p>
                                    <p class="text-slate-500">{{ lr.start_date }} → {{ lr.end_date }} ({{ lr.total_days }} working days)</p>
                                </div>
                                <div class="flex items-center gap-1.5">
                                    <Badge>{{ lr.status }}</Badge>
                                    <Button v-if="lr.status === 'pending'" size="sm" @click="router.post(`/leave-attendance/requests/${lr.uuid}/decide`, { decision: 'approved' })">Approve</Button>
                                </div>
                            </div>
                        </div>
                    </CardContent>
                </Card>

                <Card>
                    <CardHeader>
                        <CardTitle class="text-base">Leave Balance Ledger & Holiday Schedule</CardTitle>
                        <CardDescription>Real-time available days after pending and approved deductions.</CardDescription>
                    </CardHeader>
                    <CardContent class="space-y-3 text-xs">
                        <div v-for="ent in entitlements" :key="ent.id" class="p-2.5 rounded bg-emerald-50/50 border flex justify-between">
                            <span><strong>{{ ent.first_name }}</strong> ({{ ent.employee_number }}) · {{ ent.leave_type_name }} ({{ ent.leave_year }})</span>
                            <span class="font-mono font-bold text-emerald-800">Available: {{ ent.available_balance_days }}d</span>
                        </div>
                        <div class="border-t pt-2 space-y-1">
                            <p class="font-semibold text-slate-700">Configured Public Holidays ({{ holidays.length }}) & Shifts ({{ shifts.length }})</p>
                            <div v-for="h in holidays" :key="h.id" class="flex justify-between p-1.5 bg-slate-50 rounded border">
                                <span>{{ h.legal_entity_code }} · {{ h.name }} (Weekends: {{ h.weekend_days }})</span>
                                <span class="font-mono">{{ h.holiday_date }}</span>
                            </div>
                        </div>
                    </CardContent>
                </Card>
            </div>
        </div>
    </AppLayout>
</template>
