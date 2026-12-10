<script setup lang="ts">
import { Link, router, useForm } from '@inertiajs/vue3';
import AppLayout from '@/Layouts/AppLayout.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import { Badge } from '@/components/ui/badge';

const props = defineProps<{
    myEmployment: { id: number; uuid: string; employee_number: string; first_name: string; last_name: string | null; legal_name: string; legal_entity_code: string; work_timezone: string } | null;
    legalEntities: Array<{ id: number; code: string; legal_name: string }>;
    employments: Array<{ id: number; employee_number: string; first_name: string; last_name: string | null }>;
    announcements: Array<{ id: number; uuid: string; title: string; body: string; priority: string; legal_entity_code: string | null; published_at: string }>;
    hrRequests: Array<{ id: number; uuid: string; category: string; subject: string; details: string; status: string; employee_number: string; first_name: string }>;
    myPayslips: Array<{ uuid: string; payslip_number: string; net_pay_amount: string; currency_code: string }>;
    myDocuments: Array<{ uuid: string; title: string; expiry_date: string | null; type_name: string }>;
    myLeaveBalances: Array<{ id: number; leave_type_name: string; available_balance_days: string }>;
    myAttendance: Array<{ id: number; work_date: string; status: string; worked_minutes: number }>;
}>();

const profileForm = useForm({
    employment_id: props.myEmployment?.id ?? props.employments[0]?.id ?? '',
    preferred_name: props.myEmployment?.first_name ?? '',
    marital_status: 'married',
    phone: '',
});

const announcementForm = useForm({
    legal_entity_id: '',
    title: '',
    body: '',
    priority: 'normal',
});

const requestForm = useForm({
    employment_id: props.myEmployment?.id ?? props.employments[0]?.id ?? '',
    category: 'bank_update',
    subject: '',
    details: '',
});

const clockPunch = (action: 'clock_in' | 'clock_out'): void => {
    const empId = props.myEmployment?.id ?? props.employments[0]?.id;
    if (!empId) return;
    router.post('/leave-attendance/clock', { employment_id: empId, action });
};
</script>

<template>
    <AppLayout>
        <div class="space-y-6">
            <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
                <div>
                    <h1 class="text-2xl font-bold tracking-tight text-slate-900">Employee Self-Service (ESS) Portal</h1>
                    <p class="text-sm text-slate-500">
                        {{ myEmployment ? `${myEmployment.first_name} ${myEmployment.last_name ?? ''} (${myEmployment.employee_number}) · ${myEmployment.legal_name}` : 'Self-service workspace for profile, payslips, documents, leave, attendance & HR requests.' }}
                    </p>
                </div>
                <div class="flex flex-wrap gap-2">
                    <Button size="sm" @click="clockPunch('clock_in')">Clock In</Button>
                    <Button size="sm" variant="outline" @click="clockPunch('clock_out')">Clock Out</Button>
                    <Link v-if="myEmployment" :href="`/employees/${myEmployment.uuid}`">
                        <Button size="sm" variant="secondary">Full 360° Vault</Button>
                    </Link>
                </div>
            </div>

            <!-- Inline Permitted Profile Update -->
            <Card>
                <CardHeader class="pb-3">
                    <CardTitle class="text-base">Update My Permitted Profile Details</CardTitle>
                    <CardDescription>Directly update your preferred display name, marital status, and personal mobile contact.</CardDescription>
                </CardHeader>
                <CardContent>
                    <form class="grid grid-cols-1 md:grid-cols-4 gap-2.5 text-xs" @submit.prevent="profileForm.post('/ess/profile')">
                        <select v-model="profileForm.employment_id" class="rounded-md border border-slate-300 px-2 py-1.5" required>
                            <option v-for="e in employments" :key="e.id" :value="e.id">{{ e.employee_number }} - {{ e.first_name }}</option>
                        </select>
                        <Input v-model="profileForm.preferred_name" placeholder="Preferred Name" />
                        <Input v-model="profileForm.phone" placeholder="Personal Mobile (+1 555 0199)" />
                        <Button type="submit" size="sm" :disabled="employments.length === 0">Save My Profile</Button>
                    </form>
                </CardContent>
            </Card>

            <!-- Quick Self-Service Cards -->
            <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
                <Card>
                    <CardHeader class="pb-2"><CardTitle class="text-sm">My Leave Balances</CardTitle></CardHeader>
                    <CardContent class="space-y-1.5 text-xs">
                        <div v-for="lb in myLeaveBalances" :key="lb.id" class="flex justify-between p-2 rounded bg-emerald-50/60 border">
                            <span>{{ lb.leave_type_name }}</span>
                            <span class="font-mono font-bold text-emerald-800">{{ lb.available_balance_days }} days</span>
                        </div>
                        <Link href="/leave-attendance" class="inline-block text-emerald-700 font-medium hover:underline pt-1">Apply for Leave →</Link>
                    </CardContent>
                </Card>

                <Card>
                    <CardHeader class="pb-2"><CardTitle class="text-sm">My Recent Payslips</CardTitle></CardHeader>
                    <CardContent class="space-y-1.5 text-xs">
                        <div v-for="ps in myPayslips" :key="ps.uuid" class="flex justify-between items-center p-2 rounded bg-slate-50 border">
                            <span>{{ ps.payslip_number }} · <strong>{{ ps.currency_code }} {{ ps.net_pay_amount }}</strong></span>
                            <Link :href="`/payroll/payslips/${ps.uuid}`" class="text-emerald-700 underline">View</Link>
                        </div>
                        <Link href="/payroll" class="inline-block text-emerald-700 font-medium hover:underline pt-1">All Payslips & Compensation →</Link>
                    </CardContent>
                </Card>

                <Card>
                    <CardHeader class="pb-2"><CardTitle class="text-sm">My Personal Documents & Attendance</CardTitle></CardHeader>
                    <CardContent class="space-y-1.5 text-xs">
                        <div v-for="doc in myDocuments" :key="doc.uuid" class="flex justify-between p-2 rounded bg-slate-50 border">
                            <span>{{ doc.title }} ({{ doc.type_name }})</span>
                            <span class="font-mono">{{ doc.expiry_date ?? 'Valid' }}</span>
                        </div>
                        <p class="text-slate-500 pt-1">Recent Attendance Logs: {{ myAttendance.length }} days recorded</p>
                    </CardContent>
                </Card>
            </div>

            <!-- Announcements & HR Helpdesk Requests -->
            <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
                <Card>
                    <CardHeader>
                        <CardTitle class="text-base">Company Announcements ({{ announcements.length }})</CardTitle>
                        <CardDescription>Global and country-specific corporate bulletins.</CardDescription>
                    </CardHeader>
                    <CardContent class="space-y-4">
                        <form class="space-y-2 border-b pb-3" @submit.prevent="announcementForm.post('/ess/announcements', { onSuccess: () => announcementForm.reset('title', 'body') })">
                            <div class="grid grid-cols-2 gap-2">
                                <select v-model="announcementForm.legal_entity_id" class="rounded-md border border-slate-300 px-2 py-1.5 text-xs">
                                    <option value="">All Global Entities</option>
                                    <option v-for="le in legalEntities" :key="le.id" :value="le.id">{{ le.code }} - {{ le.legal_name }}</option>
                                </select>
                                <select v-model="announcementForm.priority" class="rounded-md border border-slate-300 px-2 py-1.5 text-xs">
                                    <option value="normal">Normal Priority</option>
                                    <option value="important">Important</option>
                                    <option value="urgent">Urgent Notice</option>
                                </select>
                            </div>
                            <Input v-model="announcementForm.title" placeholder="Announcement Headline" class="text-xs" required />
                            <Input v-model="announcementForm.body" placeholder="Announcement message..." class="text-xs" required />
                            <Button type="submit" size="sm">Publish Announcement</Button>
                        </form>

                        <div class="space-y-2 text-xs">
                            <div v-for="a in announcements" :key="a.uuid" class="p-3 rounded bg-slate-50 border space-y-1">
                                <div class="flex justify-between items-center">
                                    <span class="font-semibold text-sm">{{ a.title }}</span>
                                    <Badge :variant="a.priority === 'urgent' ? 'destructive' : 'secondary'">{{ a.legal_entity_code ?? 'GLOBAL' }} · {{ a.priority }}</Badge>
                                </div>
                                <p class="text-slate-600">{{ a.body }}</p>
                            </div>
                        </div>
                    </CardContent>
                </Card>

                <Card>
                    <CardHeader>
                        <CardTitle class="text-base">Submit HR Request / Bank Update Approval</CardTitle>
                        <CardDescription>Request bank account updates, NOC letters, salary certificates, or profile changes.</CardDescription>
                    </CardHeader>
                    <CardContent class="space-y-4">
                        <form class="space-y-2 border-b pb-3" @submit.prevent="requestForm.post('/ess/requests', { onSuccess: () => requestForm.reset('subject', 'details') })">
                            <div class="grid grid-cols-2 gap-2">
                                <select v-model="requestForm.employment_id" class="rounded-md border border-slate-300 px-2 py-1.5 text-xs" required>
                                    <option v-for="e in employments" :key="e.id" :value="e.id">{{ e.employee_number }} - {{ e.first_name }}</option>
                                </select>
                                <select v-model="requestForm.category" class="rounded-md border border-slate-300 px-2 py-1.5 text-xs">
                                    <option value="bank_update">Bank Account Update Request</option>
                                    <option value="salary_certificate">Salary Certificate</option>
                                    <option value="noc_letter">NOC / Visa Letter</option>
                                    <option value="profile_change">Profile Correction</option>
                                </select>
                            </div>
                            <Input v-model="requestForm.subject" placeholder="Request Subject" class="text-xs" required />
                            <Input v-model="requestForm.details" placeholder="Details (e.g. New IBAN / Swift details for HR verification)" class="text-xs" required />
                            <Button type="submit" size="sm" :disabled="employments.length === 0">Submit Request</Button>
                        </form>

                        <div class="space-y-2 text-xs">
                            <div v-for="req in hrRequests" :key="req.uuid" class="p-2.5 rounded bg-slate-50 border flex items-center justify-between">
                                <div>
                                    <p class="font-semibold">{{ req.subject }} <span class="text-slate-500">({{ req.category }})</span></p>
                                    <p class="text-slate-500">{{ req.first_name }} ({{ req.employee_number }}): {{ req.details }}</p>
                                </div>
                                <div class="flex items-center gap-1.5">
                                    <Badge>{{ req.status }}</Badge>
                                    <Button v-if="req.status === 'open'" size="sm" variant="outline" @click="router.post(`/ess/requests/${req.uuid}/resolve`, { status: 'approved' })">Approve</Button>
                                </div>
                            </div>
                        </div>
                    </CardContent>
                </Card>
            </div>
        </div>
    </AppLayout>
</template>
