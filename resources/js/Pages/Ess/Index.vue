<script setup lang="ts">
import { Link, router, useForm } from "@inertiajs/vue3";
import AppLayout from "@/Layouts/AppLayout.vue";
import MyProfileEditor from "@/components/Ess/MyProfileEditor.vue";
import { Button } from "@/components/ui/button";
import { Input } from "@/components/ui/input";
import {
    Card,
    CardContent,
    CardDescription,
    CardHeader,
    CardTitle,
} from "@/components/ui/card";
import { Badge } from "@/components/ui/badge";

interface Paginated<T> {
    data: T[];
    current_page: number;
    last_page: number;
    total: number;
    links: Array<{ url: string | null; label: string; active: boolean }>;
}

const props = defineProps<{
    canManageHr: boolean;
    canPublishAnnouncements: boolean;
    avatarUrl: string | null;
    myEmployment: {
        id: number;
        uuid: string;
        employee_number: string;
        first_name: string;
        last_name: string | null;
        preferred_name?: string | null;
        marital_status?: string | null;
        blood_group?: string | null;
        legal_name: string;
        legal_entity_code: string;
        department_name?: string | null;
        branch_name?: string | null;
        position_title?: string | null;
        work_timezone: string;
    } | null;
    contacts: Record<string, string>;
    addresses: Array<{
        id: number;
        type_code: string;
        type_name: string;
        country_id: number;
        country_name: string | null;
        address_line_1: string;
        city: string | null;
        postal_code: string | null;
    }>;
    emergencyContacts: Array<{
        id: number;
        name: string;
        phone: string;
        relationship_name: string | null;
    }>;
    dependents: Array<{
        id: number;
        full_name: string;
        date_of_birth: string | null;
        relationship_name: string | null;
    }>;
    bankAccounts: Array<{
        id: number;
        account_holder_name: string;
        bank_name: string;
        account_number_masked: string;
        swift_bic: string | null;
        routing_code: string | null;
        branch_address: string | null;
        verification_status: string;
        is_primary: boolean;
        currency_code: string | null;
    }>;
    countries: Array<{ id: number; iso2: string; name: string }>;
    documentTypes: Array<{ id: number; code: string; name: string }>;
    relationships: Array<{ id: number; code: string; name: string }>;
    legalEntities: Array<{ id: number; code: string; legal_name: string }>;
    announcements: Paginated<{
        id: number;
        uuid: string;
        title: string;
        body: string;
        priority: string;
        legal_entity_code: string | null;
        published_at: string;
    }>;
    hrRequests: Paginated<{
        id: number;
        uuid: string;
        category: string;
        subject: string;
        details: string;
        status: string;
        employee_number: string;
        first_name: string;
        last_name: string | null;
    }>;
    myPayslips: Paginated<{
        uuid: string;
        payslip_number: string;
        net_pay_amount: string;
        currency_code: string;
    }> | null;
    myDocuments: Paginated<{
        uuid: string;
        title: string;
        expiry_date: string | null;
        type_name: string;
    }> | null;
    myLeaveBalances: Array<{
        id: number;
        leave_type_name: string;
        available_balance_days: string;
    }>;
    myAttendance: Paginated<{
        id: number;
        work_date: string;
        status: string;
        worked_minutes: number;
    }> | null;
}>();

const announcementForm = useForm({
    legal_entity_id: "",
    title: "",
    body: "",
    priority: "normal",
});

const requestForm = useForm({
    category: "bank_update",
    subject: "",
    details: "",
});

const clockPunch = (action: "clock_in" | "clock_out"): void => {
    if (!props.myEmployment?.id) return;
    router.post("/leave-attendance/clock", {
        employment_id: props.myEmployment.id,
        action,
    });
};
</script>

<template>
    <AppLayout>
        <div class="space-y-6">
            <div
                class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3"
            >
                <div>
                    <h1
                        class="text-2xl font-bold tracking-tight text-slate-900"
                    >
                        Employee Self-Service (ESS) Portal
                    </h1>
                    <p class="text-sm text-slate-500">
                        {{
                            myEmployment
                                ? `${myEmployment.first_name} ${myEmployment.last_name ?? ""} (${myEmployment.employee_number}) · ${myEmployment.legal_name}${myEmployment.department_name ? ` · ${myEmployment.department_name}` : ""}`
                                : "Self-service workspace for profile, payslips, documents, leave, attendance & HR requests."
                        }}
                    </p>
                </div>
                <div class="flex flex-wrap gap-2">
                    <Button
                        size="sm"
                        :disabled="!myEmployment"
                        @click="clockPunch('clock_in')"
                        >Clock In</Button
                    >
                    <Button
                        size="sm"
                        variant="outline"
                        :disabled="!myEmployment"
                        @click="clockPunch('clock_out')"
                        >Clock Out</Button
                    >
                    <Link
                        v-if="myEmployment && canManageHr"
                        :href="`/employees/${myEmployment.uuid}`"
                    >
                        <Button size="sm" variant="secondary"
                            >Full 360° HR Vault</Button
                        >
                    </Link>
                </div>
            </div>

            <!-- Full Self-Service Profile Editor (Photo, Password, Personal, Addresses, Bank, Documents, Family) -->
            <MyProfileEditor
                :avatar-url="avatarUrl"
                :my-employment="myEmployment"
                :contacts="contacts"
                :addresses="addresses"
                :emergency-contacts="emergencyContacts"
                :dependents="dependents"
                :bank-accounts="bankAccounts"
                :countries="countries"
                :document-types="documentTypes"
                :relationships="relationships"
            />

            <!-- Quick Self-Service Cards -->
            <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
                <Card>
                    <CardHeader class="pb-2"
                        ><CardTitle class="text-sm"
                            >My Leave Balances</CardTitle
                        ></CardHeader
                    >
                    <CardContent class="space-y-1.5 text-xs">
                        <div
                            v-for="lb in myLeaveBalances"
                            :key="lb.id"
                            class="flex justify-between p-2 rounded bg-emerald-50/60 border"
                        >
                            <span>{{ lb.leave_type_name }}</span>
                            <span class="font-mono font-bold text-emerald-800"
                                >{{ lb.available_balance_days }} days</span
                            >
                        </div>
                        <p
                            v-if="myLeaveBalances.length === 0"
                            class="text-slate-500"
                        >
                            No leave quotas allocated yet.
                        </p>
                    </CardContent>
                </Card>

                <Card>
                    <CardHeader class="pb-2"
                        ><CardTitle class="text-sm"
                            >My Payslips ({{
                                myPayslips?.total ?? 0
                            }})</CardTitle
                        ></CardHeader
                    >
                    <CardContent class="space-y-1.5 text-xs">
                        <div
                            v-for="ps in myPayslips?.data ?? []"
                            :key="ps.uuid"
                            class="flex justify-between items-center p-2 rounded bg-slate-50 border"
                        >
                            <span
                                >{{ ps.payslip_number }} ·
                                <strong
                                    >{{ ps.currency_code }}
                                    {{ ps.net_pay_amount }}</strong
                                ></span
                            >
                            <Link
                                :href="`/payroll/payslips/${ps.uuid}`"
                                class="text-emerald-700 underline"
                                >View</Link
                            >
                        </div>
                        <p
                            v-if="!myPayslips || myPayslips.data.length === 0"
                            class="text-slate-500"
                        >
                            No payslips generated yet.
                        </p>
                        <div
                            v-if="myPayslips && myPayslips.last_page > 1"
                            class="flex flex-wrap gap-1 pt-1"
                        >
                            <template
                                v-for="(lnk, i) in myPayslips.links"
                                :key="i"
                            >
                                <Link
                                    v-if="lnk.url"
                                    :href="lnk.url"
                                    class="px-2 py-0.5 rounded border"
                                    :class="
                                        lnk.active
                                            ? 'bg-slate-900 text-white'
                                            : 'bg-white'
                                    "
                                    v-html="lnk.label"
                                />
                            </template>
                        </div>
                    </CardContent>
                </Card>

                <Card>
                    <CardHeader class="pb-2"
                        ><CardTitle class="text-sm"
                            >My Documents ({{ myDocuments?.total ?? 0 }}) &amp;
                            Attendance</CardTitle
                        ></CardHeader
                    >
                    <CardContent class="space-y-1.5 text-xs">
                        <div
                            v-for="doc in myDocuments?.data ?? []"
                            :key="doc.uuid"
                            class="flex justify-between items-center p-2 rounded bg-slate-50 border"
                        >
                            <span class="truncate"
                                >{{ doc.title }} ({{ doc.type_name }})</span
                            >
                            <a
                                :href="`/ess/profile/documents/${doc.uuid}/download`"
                                class="text-sky-700 underline shrink-0 ml-2"
                                >Download</a
                            >
                        </div>
                        <p class="text-slate-500 pt-1">
                            Attendance Logs:
                            {{ myAttendance?.total ?? 0 }} day(s) recorded
                        </p>
                        <div
                            v-if="myDocuments && myDocuments.last_page > 1"
                            class="flex flex-wrap gap-1 pt-1"
                        >
                            <template
                                v-for="(lnk, i) in myDocuments.links"
                                :key="i"
                            >
                                <Link
                                    v-if="lnk.url"
                                    :href="lnk.url"
                                    class="px-2 py-0.5 rounded border"
                                    :class="
                                        lnk.active
                                            ? 'bg-slate-900 text-white'
                                            : 'bg-white'
                                    "
                                    v-html="lnk.label"
                                />
                            </template>
                        </div>
                    </CardContent>
                </Card>
            </div>

            <!-- Announcements & Own HR Helpdesk Requests -->
            <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
                <Card>
                    <CardHeader>
                        <CardTitle class="text-base"
                            >Company Announcements ({{
                                announcements.total
                            }})</CardTitle
                        >
                        <CardDescription
                            >Global and country-specific corporate
                            bulletins.</CardDescription
                        >
                    </CardHeader>
                    <CardContent class="space-y-4">
                        <form
                            v-if="canPublishAnnouncements"
                            class="space-y-2 border-b pb-3"
                            @submit.prevent="
                                announcementForm.post('/ess/announcements', {
                                    onSuccess: () =>
                                        announcementForm.reset('title', 'body'),
                                })
                            "
                        >
                            <div class="grid grid-cols-2 gap-2">
                                <select
                                    v-model="announcementForm.legal_entity_id"
                                    class="rounded-md border border-slate-300 px-2 py-1.5 text-xs"
                                >
                                    <option value="">
                                        All Global Entities
                                    </option>
                                    <option
                                        v-for="le in legalEntities"
                                        :key="le.id"
                                        :value="le.id"
                                    >
                                        {{ le.code }} - {{ le.legal_name }}
                                    </option>
                                </select>
                                <select
                                    v-model="announcementForm.priority"
                                    class="rounded-md border border-slate-300 px-2 py-1.5 text-xs"
                                >
                                    <option value="normal">
                                        Normal Priority
                                    </option>
                                    <option value="important">Important</option>
                                    <option value="urgent">
                                        Urgent Notice
                                    </option>
                                </select>
                            </div>
                            <Input
                                v-model="announcementForm.title"
                                placeholder="Announcement Headline"
                                class="text-xs"
                                required
                            />
                            <Input
                                v-model="announcementForm.body"
                                placeholder="Announcement message..."
                                class="text-xs"
                                required
                            />
                            <Button type="submit" size="sm"
                                >Publish Announcement</Button
                            >
                        </form>

                        <div class="space-y-2 text-xs">
                            <div
                                v-for="a in announcements.data"
                                :key="a.uuid"
                                class="p-3 rounded bg-slate-50 border space-y-1"
                            >
                                <div class="flex justify-between items-center">
                                    <span class="font-semibold text-sm">{{
                                        a.title
                                    }}</span>
                                    <Badge
                                        :variant="
                                            a.priority === 'urgent'
                                                ? 'destructive'
                                                : 'secondary'
                                        "
                                        >{{ a.legal_entity_code ?? "GLOBAL" }} ·
                                        {{ a.priority }}</Badge
                                    >
                                </div>
                                <p class="text-slate-600">{{ a.body }}</p>
                            </div>
                            <p
                                v-if="announcements.data.length === 0"
                                class="text-slate-500"
                            >
                                No announcements posted yet.
                            </p>
                        </div>

                        <div
                            v-if="announcements.last_page > 1"
                            class="flex flex-wrap gap-1 pt-1 text-xs"
                        >
                            <template
                                v-for="(lnk, i) in announcements.links"
                                :key="i"
                            >
                                <Link
                                    v-if="lnk.url"
                                    :href="lnk.url"
                                    class="px-2.5 py-1 rounded border"
                                    :class="
                                        lnk.active
                                            ? 'bg-slate-900 text-white'
                                            : 'bg-white'
                                    "
                                    v-html="lnk.label"
                                />
                            </template>
                        </div>
                    </CardContent>
                </Card>

                <Card>
                    <CardHeader>
                        <CardTitle class="text-base"
                            >Submit HR Request / Letter ({{
                                hrRequests.total
                            }})</CardTitle
                        >
                        <CardDescription
                            >Request NOC letters, salary certificates, or
                            profile/payroll assistance.</CardDescription
                        >
                    </CardHeader>
                    <CardContent class="space-y-4">
                        <form
                            class="space-y-2 border-b pb-3"
                            @submit.prevent="
                                requestForm.post('/ess/requests', {
                                    onSuccess: () =>
                                        requestForm.reset('subject', 'details'),
                                })
                            "
                        >
                            <select
                                v-model="requestForm.category"
                                class="w-full rounded-md border border-slate-300 px-2 py-1.5 text-xs"
                            >
                                <option value="bank_update">
                                    Bank Account Verification Request
                                </option>
                                <option value="salary_certificate">
                                    Salary Certificate
                                </option>
                                <option value="noc_letter">
                                    NOC / Visa Letter
                                </option>
                                <option value="profile_change">
                                    Profile Correction
                                </option>
                            </select>
                            <Input
                                v-model="requestForm.subject"
                                placeholder="Request Subject"
                                class="text-xs"
                                required
                            />
                            <Input
                                v-model="requestForm.details"
                                placeholder="Details for HR review"
                                class="text-xs"
                                required
                            />
                            <Button
                                type="submit"
                                size="sm"
                                :disabled="!myEmployment"
                                >Submit Request</Button
                            >
                        </form>

                        <div class="space-y-2 text-xs">
                            <div
                                v-for="req in hrRequests.data"
                                :key="req.uuid"
                                class="p-2.5 rounded bg-slate-50 border flex items-center justify-between gap-2"
                            >
                                <div>
                                    <p class="font-semibold">
                                        {{ req.subject }}
                                        <span class="text-slate-500"
                                            >({{ req.category }})</span
                                        >
                                    </p>
                                    <p class="text-slate-500">
                                        <span v-if="canManageHr"
                                            >{{ req.first_name }} ({{
                                                req.employee_number
                                            }}): </span
                                        >{{ req.details }}
                                    </p>
                                </div>
                                <div class="flex items-center gap-1.5 shrink-0">
                                    <Badge>{{ req.status }}</Badge>
                                    <Button
                                        v-if="
                                            canManageHr && req.status === 'open'
                                        "
                                        size="sm"
                                        variant="outline"
                                        @click="
                                            router.post(
                                                `/ess/requests/${req.uuid}/resolve`,
                                                { status: 'approved' },
                                            )
                                        "
                                        >Approve</Button
                                    >
                                </div>
                            </div>
                        </div>

                        <div
                            v-if="hrRequests.last_page > 1"
                            class="flex flex-wrap gap-1 pt-1 text-xs"
                        >
                            <template
                                v-for="(lnk, i) in hrRequests.links"
                                :key="i"
                            >
                                <Link
                                    v-if="lnk.url"
                                    :href="lnk.url"
                                    class="px-2.5 py-1 rounded border"
                                    :class="
                                        lnk.active
                                            ? 'bg-slate-900 text-white'
                                            : 'bg-white'
                                    "
                                    v-html="lnk.label"
                                />
                            </template>
                        </div>
                    </CardContent>
                </Card>
            </div>
        </div>
    </AppLayout>
</template>
