<script setup lang="ts">
import { router, useForm } from '@inertiajs/vue3';
import AppLayout from '@/Layouts/AppLayout.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import { Badge } from '@/components/ui/badge';

const props = defineProps<{
    legalEntities: Array<{ id: number; code: string; legal_name: string }>;
    employments: Array<{ id: number; employee_number: string; first_name: string; last_name: string | null; legal_entity_code: string; work_timezone: string }>;
    leaveTypes: Array<{ id: number; code: string; name: string }>;
    entitlements: Array<{ id: number; employee_number: string; first_name: string; leave_type_name: string; leave_year: number; entitled_days: string; carried_forward_days: string; encashed_days: string; used_days: string; available_balance_days: string }>;
    encashments: Array<{ id: number; employee_number: string; first_name: string; leave_type_name: string; encashed_days: string; payout_amount: string; currency_code: string }>;
    leaveRequests: Array<{ id: number; uuid: string; employee_number: string; first_name: string; leave_type_name: string; start_date: string; end_date: string; total_days: string; status: string }>;
    teamAvailability: Array<{ id: number; employee_number: string; first_name: string; last_name: string | null; leave_type_name: string; start_date: string; end_date: string; total_days: string; legal_entity_code: string }>;
    attendanceRecords: Array<{ id: number; employee_number: string; first_name: string; work_date: string; status: string; worked_minutes: number; late_minutes: number }>;
    corrections: Array<{ id: number; uuid: string; employee_number: string; first_name: string; work_date: string; reason: string; status: string }>;
    timesheets: Array<{ id: number; uuid: string; employee_number: string; first_name: string; period_start_date: string; period_end_date: string; total_regular_hours: string; total_overtime_hours: string; status: string }>;
    holidays: Array<{ id: number; holiday_date: string; name: string; holiday_type: string; legal_entity_code: string; weekend_days: string }>;
    shifts: Array<{ id: number; code: string; name: string; start_time: string; end_time: string; legal_entity_code: string }>;
    shiftAssignments: Array<{ id: number; employee_number: string; first_name: string; shift_name: string; start_time: string; end_time: string; effective_from: string }>;
    overtimeRequests: Array<{ id: number; uuid: string; employee_number: string; first_name: string; overtime_date: string; requested_hours: string; status: string }>;
}>();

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

const carryForwardForm = useForm({
    employment_id: props.employments[0]?.id ?? '',
    leave_type_id: props.leaveTypes[0]?.id ?? '',
    from_year: 2026,
    to_year: 2027,
    days: 3,
});

const encashForm = useForm({
    employment_id: props.employments[0]?.id ?? '',
    leave_type_id: props.leaveTypes[0]?.id ?? '',
    leave_year: 2026,
    days: 2,
    payout_amount: 500,
});

const shiftForm = useForm({
    legal_entity_id: props.legalEntities[0]?.id ?? '',
    code: 'SH-DAY',
    name: 'Standard Day Shift',
    start_time: '09:00:00',
    end_time: '18:00:00',
    grace_late_minutes: 15,
});

const assignShiftForm = useForm({
    employment_id: props.employments[0]?.id ?? '',
    shift_id: props.shifts[0]?.id ?? '',
    effective_from: '2026-01-01',
});

const correctionForm = useForm({
    employment_id: props.employments[0]?.id ?? '',
    work_date: '2026-12-10',
    requested_clock_in_utc: '2026-12-10 03:00:00',
    requested_clock_out_utc: '2026-12-10 12:00:00',
    reason: 'Biometric terminal offline during morning entry',
});

const otForm = useForm({
    employment_id: props.employments[0]?.id ?? '',
    overtime_date: '2026-12-12',
    requested_hours: 3,
    reason: 'Production release cutover window',
});

const holidayForm = useForm({
    legal_entity_id: props.legalEntities[0]?.id ?? '',
    calendar_year: 2026,
    weekend_days: 'friday,saturday',
    holiday_date: '2026-12-16',
    name: 'Victory Day National Holiday',
    holiday_type: 'national',
});

const timesheetForm = useForm({
    employment_id: props.employments[0]?.id ?? '',
    period_start_date: '2026-12-07',
    period_end_date: '2026-12-13',
    total_regular_hours: 40,
    total_overtime_hours: 2,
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
                    <h1 class="text-2xl font-bold tracking-tight text-slate-900">Leave, Carry-Forward, Team Calendar, Shifts, Timesheets & Attendance</h1>
                    <p class="text-sm text-slate-500">Double-entry leave ledger, carry-forward/encashment, team availability calendar, shift rosters, weekly timesheets, and attendance corrections.</p>
                </div>
                <div class="flex gap-2">
                    <Button size="sm" @click="clockPunch('clock_in')">Clock In (UTC + Local)</Button>
                    <Button size="sm" variant="outline" @click="clockPunch('clock_out')">Clock Out</Button>
                </div>
            </div>

            <!-- Row 1: Policy Allocation, Carry-Forward & Encashment -->
            <div class="grid grid-cols-1 lg:grid-cols-3 gap-5">
                <Card>
                    <CardHeader><CardTitle class="text-base">1. Publish Leave Policy & Allocate</CardTitle></CardHeader>
                    <CardContent>
                        <form class="space-y-2" @submit.prevent="policyForm.post('/leave-attendance/policies')">
                            <select v-model="policyForm.legal_entity_id" class="w-full rounded-md border border-slate-300 px-2 py-1.5 text-xs">
                                <option v-for="le in legalEntities" :key="le.id" :value="le.id">{{ le.code }} - {{ le.legal_name }}</option>
                            </select>
                            <select v-model="policyForm.leave_type_id" class="w-full rounded-md border border-slate-300 px-2 py-1.5 text-xs">
                                <option v-for="lt in leaveTypes" :key="lt.id" :value="lt.id">{{ lt.name }}</option>
                            </select>
                            <div class="grid grid-cols-2 gap-2">
                                <Input v-model="policyForm.code" placeholder="POL-AL-26" class="text-xs" required />
                                <Input v-model="policyForm.annual_entitlement_days" type="number" step="0.5" class="text-xs" required />
                            </div>
                            <Button type="submit" size="sm">Publish & Allocate</Button>
                        </form>
                    </CardContent>
                </Card>

                <Card>
                    <CardHeader><CardTitle class="text-base">2. Year-End Leave Carry-Forward</CardTitle></CardHeader>
                    <CardContent>
                        <form class="space-y-2" @submit.prevent="carryForwardForm.post('/leave-attendance/carry-forward')">
                            <select v-model="carryForwardForm.employment_id" class="w-full rounded-md border border-slate-300 px-2 py-1.5 text-xs">
                                <option v-for="e in employments" :key="e.id" :value="e.id">{{ e.employee_number }} - {{ e.first_name }}</option>
                            </select>
                            <div class="grid grid-cols-3 gap-2">
                                <Input v-model="carryForwardForm.from_year" type="number" class="text-xs" required />
                                <Input v-model="carryForwardForm.to_year" type="number" class="text-xs" required />
                                <Input v-model="carryForwardForm.days" type="number" step="0.5" class="text-xs" required />
                            </div>
                            <Button type="submit" size="sm" variant="secondary">Execute Carry-Forward</Button>
                        </form>
                    </CardContent>
                </Card>

                <Card>
                    <CardHeader><CardTitle class="text-base">3. Leave Encashment Payout</CardTitle></CardHeader>
                    <CardContent>
                        <form class="space-y-2" @submit.prevent="encashForm.post('/leave-attendance/encashments')">
                            <select v-model="encashForm.employment_id" class="w-full rounded-md border border-slate-300 px-2 py-1.5 text-xs">
                                <option v-for="e in employments" :key="e.id" :value="e.id">{{ e.employee_number }} - {{ e.first_name }}</option>
                            </select>
                            <div class="grid grid-cols-2 gap-2">
                                <Input v-model="encashForm.days" type="number" step="0.5" placeholder="Days" class="text-xs" required />
                                <Input v-model="encashForm.payout_amount" type="number" step="0.01" placeholder="Payout" class="text-xs" required />
                            </div>
                            <Button type="submit" size="sm">Approve Encashment</Button>
                        </form>
                    </CardContent>
                </Card>
            </div>

            <!-- Row 2: Shift Roster, Weekly Timesheets & Attendance Corrections -->
            <div class="grid grid-cols-1 lg:grid-cols-3 gap-5">
                <Card>
                    <CardHeader><CardTitle class="text-base">Work Shifts & Roster Assignments</CardTitle></CardHeader>
                    <CardContent class="space-y-3 text-xs">
                        <form class="space-y-2 border-b pb-3" @submit.prevent="shiftForm.post('/leave-attendance/shifts')">
                            <div class="grid grid-cols-3 gap-1.5">
                                <select v-model="shiftForm.legal_entity_id" class="rounded-md border border-slate-300 px-2 py-1.5">
                                    <option v-for="le in legalEntities" :key="le.id" :value="le.id">{{ le.code }}</option>
                                </select>
                                <Input v-model="shiftForm.code" placeholder="SH-DAY" required />
                                <Input v-model="shiftForm.name" placeholder="Day Shift" required />
                            </div>
                            <Button type="submit" size="sm" variant="secondary">Create Shift</Button>
                        </form>

                        <form class="space-y-2 border-b pb-3" @submit.prevent="assignShiftForm.post('/leave-attendance/shift-assignments')">
                            <select v-model="assignShiftForm.employment_id" class="w-full rounded-md border border-slate-300 px-2 py-1.5">
                                <option v-for="e in employments" :key="e.id" :value="e.id">{{ e.employee_number }} - {{ e.first_name }}</option>
                            </select>
                            <select v-model="assignShiftForm.shift_id" class="w-full rounded-md border border-slate-300 px-2 py-1.5" required>
                                <option v-for="s in shifts" :key="s.id" :value="s.id">{{ s.legal_entity_code }} · {{ s.name }}</option>
                            </select>
                            <Button type="submit" size="sm" :disabled="shifts.length === 0">Assign Shift</Button>
                        </form>

                        <div v-for="sa in shiftAssignments" :key="sa.id" class="p-2 rounded bg-slate-50 border flex justify-between">
                            <span><strong>{{ sa.first_name }}</strong> → {{ sa.shift_name }}</span>
                            <span class="font-mono">{{ sa.effective_from }}</span>
                        </div>
                    </CardContent>
                </Card>

                <Card>
                    <CardHeader><CardTitle class="text-base">Weekly / Monthly Timesheets ({{ timesheets.length }})</CardTitle></CardHeader>
                    <CardContent class="space-y-3 text-xs">
                        <form class="space-y-2 border-b pb-3" @submit.prevent="timesheetForm.post('/leave-attendance/timesheets')">
                            <select v-model="timesheetForm.employment_id" class="w-full rounded-md border border-slate-300 px-2 py-1.5">
                                <option v-for="e in employments" :key="e.id" :value="e.id">{{ e.employee_number }} - {{ e.first_name }}</option>
                            </select>
                            <div class="grid grid-cols-2 gap-1.5">
                                <Input v-model="timesheetForm.period_start_date" type="date" required />
                                <Input v-model="timesheetForm.period_end_date" type="date" required />
                            </div>
                            <div class="grid grid-cols-2 gap-1.5">
                                <Input v-model="timesheetForm.total_regular_hours" type="number" step="0.5" placeholder="Regular Hrs" required />
                                <Input v-model="timesheetForm.total_overtime_hours" type="number" step="0.5" placeholder="OT Hrs" />
                            </div>
                            <Button type="submit" size="sm">Submit Timesheet</Button>
                        </form>

                        <div v-for="ts in timesheets" :key="ts.uuid" class="p-2 rounded bg-slate-50 border flex items-center justify-between">
                            <div>
                                <p class="font-semibold">{{ ts.first_name }} ({{ ts.employee_number }})</p>
                                <p class="text-slate-500">{{ ts.period_start_date }}..{{ ts.period_end_date }} · {{ ts.total_regular_hours }}h (+{{ ts.total_overtime_hours }}h OT)</p>
                            </div>
                            <div class="flex items-center gap-1.5">
                                <Badge>{{ ts.status }}</Badge>
                                <Button v-if="ts.status === 'submitted'" size="sm" variant="outline" @click="router.post(`/leave-attendance/timesheets/${ts.uuid}/approve`)">Approve</Button>
                            </div>
                        </div>
                    </CardContent>
                </Card>

                <Card>
                    <CardHeader><CardTitle class="text-base">Attendance Correction Requests</CardTitle></CardHeader>
                    <CardContent class="space-y-3 text-xs">
                        <form class="space-y-2 border-b pb-3" @submit.prevent="correctionForm.post('/leave-attendance/corrections')">
                            <select v-model="correctionForm.employment_id" class="w-full rounded-md border border-slate-300 px-2 py-1.5">
                                <option v-for="e in employments" :key="e.id" :value="e.id">{{ e.employee_number }} - {{ e.first_name }}</option>
                            </select>
                            <Input v-model="correctionForm.reason" placeholder="Reason for manual attendance correction" required />
                            <Button type="submit" size="sm">Submit Correction</Button>
                        </form>

                        <div v-for="c in corrections" :key="c.uuid" class="p-2.5 rounded bg-slate-50 border flex items-center justify-between">
                            <div>
                                <p class="font-semibold">{{ c.first_name }} · {{ c.work_date }}</p>
                                <p class="text-slate-500">{{ c.reason }}</p>
                            </div>
                            <div class="flex items-center gap-1.5">
                                <Badge>{{ c.status }}</Badge>
                                <Button v-if="c.status === 'pending'" size="sm" @click="router.post(`/leave-attendance/corrections/${c.uuid}/decide`, { decision: 'approved' })">Approve</Button>
                            </div>
                        </div>
                    </CardContent>
                </Card>
            </div>

            <!-- Row 3: Leave Requests, Team Availability Calendar & Balances -->
            <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
                <Card>
                    <CardHeader><CardTitle class="text-base">Leave Applications & Team Availability Calendar</CardTitle></CardHeader>
                    <CardContent class="space-y-3 text-xs">
                        <form class="space-y-2 border-b pb-3" @submit.prevent="leaveForm.post('/leave-attendance/requests')">
                            <div class="grid grid-cols-2 gap-2">
                                <select v-model="leaveForm.employment_id" class="rounded-md border border-slate-300 px-2 py-1.5">
                                    <option v-for="e in employments" :key="e.id" :value="e.id">{{ e.employee_number }} - {{ e.first_name }}</option>
                                </select>
                                <select v-model="leaveForm.leave_type_id" class="rounded-md border border-slate-300 px-2 py-1.5">
                                    <option v-for="lt in leaveTypes" :key="lt.id" :value="lt.id">{{ lt.name }}</option>
                                </select>
                            </div>
                            <div class="grid grid-cols-2 gap-2">
                                <Input v-model="leaveForm.start_date" type="date" required />
                                <Input v-model="leaveForm.end_date" type="date" required />
                            </div>
                            <Button type="submit" size="sm">Submit Leave</Button>
                        </form>

                        <div v-for="lr in leaveRequests" :key="lr.uuid" class="p-2.5 rounded bg-slate-50 border flex items-center justify-between">
                            <div>
                                <p class="font-semibold">{{ lr.first_name }} ({{ lr.employee_number }}) · {{ lr.leave_type_name }}</p>
                                <p class="text-slate-500">{{ lr.start_date }} → {{ lr.end_date }} ({{ lr.total_days }}d)</p>
                            </div>
                            <div class="flex items-center gap-1.5">
                                <Badge>{{ lr.status }}</Badge>
                                <Button v-if="lr.status === 'pending'" size="sm" @click="router.post(`/leave-attendance/requests/${lr.uuid}/decide`, { decision: 'approved' })">Approve</Button>
                            </div>
                        </div>

                        <div v-if="teamAvailability.length > 0" class="border-t pt-2 space-y-1">
                            <p class="font-semibold text-slate-700">Team Availability Calendar (Approved Absences)</p>
                            <div v-for="ta in teamAvailability" :key="ta.id" class="p-2 rounded bg-amber-50/60 border flex justify-between">
                                <span><strong>{{ ta.first_name }} {{ ta.last_name }}</strong> ({{ ta.legal_entity_code }}) · {{ ta.leave_type_name }}</span>
                                <span class="font-mono">{{ ta.start_date }} → {{ ta.end_date }}</span>
                            </div>
                        </div>
                    </CardContent>
                </Card>

                <Card>
                    <CardHeader>
                        <CardTitle class="text-base">Double-Entry Leave Balance Ledger ({{ entitlements.length }})</CardTitle>
                        <CardDescription>Tracks entitled, carried-forward, encashed, used, and net available days.</CardDescription>
                    </CardHeader>
                    <CardContent class="space-y-2 text-xs">
                        <div v-for="ent in entitlements" :key="ent.id" class="p-2.5 rounded bg-emerald-50/50 border flex justify-between">
                            <span><strong>{{ ent.first_name }}</strong> ({{ ent.employee_number }}) · {{ ent.leave_type_name }} ({{ ent.leave_year }}) [CF: {{ ent.carried_forward_days }}d · Enc: {{ ent.encashed_days }}d]</span>
                            <span class="font-mono font-bold text-emerald-800">{{ ent.available_balance_days }}d</span>
                        </div>
                    </CardContent>
                </Card>
            </div>

            <!-- Row 4: Public Holiday Calendar & Weekend Configuration -->
            <Card>
                <CardHeader><CardTitle class="text-base">Public Holiday Calendar & Country Weekend Configuration ({{ holidays.length }})</CardTitle></CardHeader>
                <CardContent class="space-y-3 text-xs">
                    <form class="grid grid-cols-1 md:grid-cols-6 gap-2 border-b pb-3" @submit.prevent="holidayForm.post('/leave-attendance/holidays')">
                        <select v-model="holidayForm.legal_entity_id" class="rounded-md border border-slate-300 px-2 py-1.5">
                            <option v-for="le in legalEntities" :key="le.id" :value="le.id">{{ le.code }}</option>
                        </select>
                        <Input v-model="holidayForm.weekend_days" placeholder="friday,saturday" required />
                        <Input v-model="holidayForm.holiday_date" type="date" required />
                        <Input v-model="holidayForm.name" placeholder="Holiday Name" required />
                        <select v-model="holidayForm.holiday_type" class="rounded-md border border-slate-300 px-2 py-1.5">
                            <option value="national">National</option>
                            <option value="religious">Religious</option>
                            <option value="company">Company</option>
                        </select>
                        <Button type="submit" size="sm">Add Holiday</Button>
                    </form>
                    <div class="grid grid-cols-1 md:grid-cols-3 gap-2">
                        <div v-for="h in holidays" :key="h.id" class="p-2 rounded bg-slate-50 border flex justify-between">
                            <span><strong>{{ h.holiday_date }}</strong> · {{ h.name }} ({{ h.legal_entity_code }})</span>
                            <Badge variant="outline">{{ h.holiday_type }}</Badge>
                        </div>
                    </div>
                </CardContent>
            </Card>

            <!-- Row 5: Overtime Requests & Manager Approvals -->
            <Card>
                <CardHeader><CardTitle class="text-base">Overtime Requests & Approvals ({{ overtimeRequests.length }})</CardTitle></CardHeader>
                <CardContent class="space-y-3 text-xs">
                    <form class="grid grid-cols-1 md:grid-cols-5 gap-2 border-b pb-3" @submit.prevent="otForm.post('/leave-attendance/overtime')">
                        <select v-model="otForm.employment_id" class="rounded-md border border-slate-300 px-2 py-1.5">
                            <option v-for="e in employments" :key="e.id" :value="e.id">{{ e.employee_number }} - {{ e.first_name }}</option>
                        </select>
                        <Input v-model="otForm.overtime_date" type="date" required />
                        <Input v-model="otForm.requested_hours" type="number" step="0.5" placeholder="Hours" required />
                        <Input v-model="otForm.reason" placeholder="Reason" />
                        <Button type="submit" size="sm">Request Overtime</Button>
                    </form>
                    <div class="grid grid-cols-1 md:grid-cols-2 gap-2">
                        <div v-for="ot in overtimeRequests" :key="ot.uuid" class="p-2 rounded bg-slate-50 border flex items-center justify-between">
                            <span><strong>{{ ot.first_name }}</strong> ({{ ot.employee_number }}) · {{ ot.overtime_date }} ({{ ot.requested_hours }}h)</span>
                            <div class="flex items-center gap-1.5">
                                <Badge>{{ ot.status }}</Badge>
                                <Button v-if="ot.status === 'pending'" size="sm" variant="outline" @click="router.post(`/leave-attendance/overtime/${ot.uuid}/decide`, { decision: 'approved' })">Approve</Button>
                            </div>
                        </div>
                    </div>
                </CardContent>
            </Card>
        </div>
    </AppLayout>
</template>
