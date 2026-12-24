<script setup lang="ts">
import { ref, watch } from "vue";
import { Link, router, useForm, usePage } from "@inertiajs/vue3";
import AppLayout from "@/Layouts/AppLayout.vue";
import MyProfileEditor from "@/components/Ess/MyProfileEditor.vue";
import FileDropzone from "@/components/FileDropzone.vue";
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

const page = usePage();
const authUser = (
    page.props.auth as { user?: { name?: string; email?: string } }
)?.user;

const props = defineProps<{
    canManageHr: boolean;
    canPublishAnnouncements: boolean;
    canChangePassword?: boolean;
    avatarUrl: string | null;
    myChangeRequests?: Paginated<{
        id: number;
        uuid: string;
        request_number: string;
        category: string;
        summary: string;
        status: string;
        rejection_reason: string | null;
        reviewed_by_name: string | null;
        created_at: string | null;
        changes: Record<string, string>;
    }> | null;
    myEmployment: {
        id: number;
        uuid: string;
        employee_number: string;
        first_name: string;
        middle_name?: string | null;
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
        address_line_2: string | null;
        postal_code: string | null;
    }>;
    emergencyContacts: Array<{
        id: number;
        name: string;
        phone: string;
        relationship_name: string | null;
    }>;
    references?: Array<Record<string, any>>;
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
        masked_account_number: string;
        swift_bic: string | null;
        country_routing_details: string | null;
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
        document_type_id?: number;
        title: string;
        document_number?: string | null;
        expiry_date: string | null;
        notes?: string | null;
        type_name: string;
        verification_status?: string;
        verification_label?: string;
        current_version_number?: number;
        original_filename?: string | null;
        mime_type?: string | null;
        file_size_bytes?: number;
        uploaded_at?: string | null;
        has_file?: boolean;
        can_preview_inline?: boolean;
        preview_url?: string | null;
        download_url?: string | null;
    }> | null;
    docFilters?: {
        doc_q?: string;
        doc_type_id?: string;
        doc_status?: string;
    };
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

const avatarLoadFailed = ref(false);
watch(
    () => props.avatarUrl,
    () => {
        avatarLoadFailed.value = false;
    },
);

const avatarForm = useForm<{ avatar: File | null }>({ avatar: null });
const passwordForm = useForm({
    current_password: "",
    password: "",
    password_confirmation: "",
});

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
        <div class="space-y-5 sm:space-y-6 min-w-0">
            <div
                class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3"
            >
                <div class="min-w-0">
                    <h1
                        class="text-xl sm:text-2xl font-bold tracking-tight text-slate-900 break-words"
                    >
                        Employee Self-Service (ESS) Portal
                    </h1>
                    <p
                        class="text-xs sm:text-sm text-slate-500 break-words mt-0.5"
                    >
                        {{
                            myEmployment
                                ? `${myEmployment.first_name} ${myEmployment.last_name ?? ""} (${myEmployment.employee_number}) · ${myEmployment.legal_name}${myEmployment.department_name ? ` · ${myEmployment.department_name}` : ""}`
                                : `Signed in as ${authUser?.name ?? "Standalone Operator"} (${authUser?.email ?? ""}) · Standalone System Account`
                        }}
                    </p>
                </div>
                <div
                    v-if="myEmployment"
                    class="grid grid-cols-2 sm:flex sm:flex-wrap gap-2 w-full sm:w-auto shrink-0"
                >
                    <Button
                        size="sm"
                        class="w-full sm:w-auto"
                        @click="clockPunch('clock_in')"
                        >Clock In</Button
                    >
                    <Button
                        size="sm"
                        variant="outline"
                        class="w-full sm:w-auto"
                        @click="clockPunch('clock_out')"
                        >Clock Out</Button
                    >
                    <Link
                        v-if="canManageHr"
                        :href="`/employees/${myEmployment.uuid}`"
                        class="col-span-2 sm:col-span-1"
                    >
                        <Button
                            size="sm"
                            variant="secondary"
                            class="w-full sm:w-auto"
                            >Full 360° HR Vault</Button
                        >
                    </Link>
                </div>
            </div>

            <!-- Linked Employee: Full Self-Service Profile Editor -->
            <MyProfileEditor
                v-if="myEmployment"
                :avatar-url="avatarUrl"
                :can-change-password="canChangePassword ?? false"
                :my-employment="myEmployment"
                :contacts="contacts"
                :addresses="addresses"
                :emergency-contacts="emergencyContacts"
                :dependents="dependents"
                :references="(references as any) ?? []"
                :bank-accounts="bankAccounts"
                :countries="countries"
                :document-types="documentTypes"
                :relationships="relationships"
                :my-documents="myDocuments"
                :doc-filters="docFilters"
            />

            <!-- Unlinked Standalone Operator / Admin Account Card (Never exposes another employee's record) -->
            <Card v-else class="min-w-0 overflow-hidden">
                <CardHeader class="pb-3">
                    <div
                        class="flex flex-col sm:flex-row sm:items-center gap-3.5 min-w-0"
                    >
                        <img
                            v-if="avatarUrl && !avatarLoadFailed"
                            :src="avatarUrl"
                            alt="Operator Avatar"
                            class="w-12 h-12 rounded-full object-cover border shrink-0"
                            @error="avatarLoadFailed = true"
                        />
                        <div
                            v-else
                            class="w-12 h-12 rounded-full bg-slate-900 text-white font-bold flex items-center justify-center text-base shrink-0"
                        >
                            {{ (authUser?.name ?? "A").slice(0, 1) }}
                        </div>
                        <div class="min-w-0">
                            <CardTitle
                                class="text-base flex flex-wrap items-center gap-2"
                            >
                                <span class="break-words">{{
                                    authUser?.name ?? "Standalone Administrator"
                                }}</span>
                                <Badge variant="secondary"
                                    >Standalone Operator Account</Badge
                                >
                            </CardTitle>
                            <CardDescription class="break-words mt-1">
                                {{ authUser?.email }} · This operator login is
                                not linked to an employee payroll profile. You
                                can update your own avatar/password below or
                                link an employee profile under Users, Roles
                                &amp; Entity Scopes.
                            </CardDescription>
                        </div>
                    </div>
                </CardHeader>
                <CardContent
                    class="grid grid-cols-1 gap-6 text-xs"
                    :class="canChangePassword ? 'lg:grid-cols-2' : 'max-w-xl'"
                >
                    <form
                        class="space-y-2.5 min-w-0"
                        @submit.prevent="
                            avatarForm.post('/ess/profile/avatar', {
                                forceFormData: true,
                                onSuccess: () => avatarForm.reset('avatar'),
                            })
                        "
                    >
                        <p class="font-semibold text-slate-800">
                            Update Your Operator Avatar
                        </p>
                        <FileDropzone
                            v-model="avatarForm.avatar"
                            accept=".jpg,.jpeg,.png,.webp"
                            compact
                            label="Choose Photo (JPG/PNG/WebP)"
                            required
                        />
                        <div class="flex flex-wrap items-center gap-2">
                            <Button
                                type="submit"
                                size="sm"
                                class="w-full sm:w-auto"
                                :disabled="
                                    avatarForm.processing || !avatarForm.avatar
                                "
                            >
                                Update Photo
                            </Button>
                            <Button
                                v-if="avatarUrl"
                                type="button"
                                size="sm"
                                variant="outline"
                                class="w-full sm:w-auto text-red-600 border-red-200 hover:bg-red-50"
                                @click="
                                    router.delete('/ess/profile/avatar', {
                                        preserveScroll: true,
                                    })
                                "
                            >
                                Remove Photo
                            </Button>
                        </div>
                    </form>

                    <form
                        v-if="canChangePassword"
                        class="space-y-2 min-w-0"
                        @submit.prevent="
                            passwordForm.post('/ess/profile/password', {
                                onSuccess: () => passwordForm.reset(),
                            })
                        "
                    >
                        <p class="font-semibold text-slate-800">
                            Change Your Login Password
                        </p>
                        <Input
                            v-model="passwordForm.current_password"
                            type="password"
                            placeholder="Current Password *"
                            required
                        />
                        <Input
                            v-model="passwordForm.password"
                            type="password"
                            placeholder="New Password (min 6 chars) *"
                            required
                        />
                        <Input
                            v-model="passwordForm.password_confirmation"
                            type="password"
                            placeholder="Confirm New Password *"
                            required
                        />
                        <Button
                            type="submit"
                            size="sm"
                            class="w-full sm:w-auto"
                            :disabled="passwordForm.processing"
                        >
                            Change Password
                        </Button>
                    </form>
                </CardContent>
            </Card>

            <!-- Employee's Own Pending / Recent Profile & Bank Change Requests -->
            <Card
                v-if="
                    myEmployment &&
                    myChangeRequests &&
                    myChangeRequests.total > 0
                "
                class="min-w-0 overflow-hidden"
            >
                <CardHeader class="pb-2">
                    <CardTitle class="text-sm">
                        My Profile &amp; Bank Change Approval Requests ({{
                            myChangeRequests.total
                        }})
                    </CardTitle>
                    <CardDescription class="text-xs">
                        Track your pending, approved, and rejected self-service
                        change requests. Approved updates reflect immediately
                        across ESS and HR profiles.
                    </CardDescription>
                </CardHeader>
                <CardContent class="space-y-2.5 text-xs">
                    <div
                        v-for="cr in myChangeRequests.data"
                        :key="cr.uuid"
                        class="p-3 rounded-lg border bg-slate-50 space-y-2 min-w-0"
                    >
                        <div
                            class="flex flex-col sm:flex-row sm:items-center justify-between gap-2"
                        >
                            <div class="space-y-0.5 min-w-0">
                                <p
                                    class="font-semibold text-slate-900 break-words"
                                >
                                    <span
                                        class="font-mono text-slate-500 mr-1.5"
                                        >{{ cr.request_number }}</span
                                    >
                                    {{ cr.summary }}
                                </p>
                                <p
                                    v-if="cr.reviewed_by_name"
                                    class="text-slate-500 text-[11px]"
                                >
                                    Reviewed by {{ cr.reviewed_by_name }}
                                </p>
                                <p
                                    v-if="cr.rejection_reason"
                                    class="text-red-600 text-[11px] break-words"
                                >
                                    Rejection reason: {{ cr.rejection_reason }}
                                </p>
                            </div>
                            <div class="flex items-center gap-2 shrink-0">
                                <Badge
                                    :variant="
                                        cr.status === 'approved'
                                            ? 'default'
                                            : cr.status === 'rejected'
                                              ? 'destructive'
                                              : 'outline'
                                    "
                                >
                                    {{ cr.status }}
                                </Badge>
                                <button
                                    v-if="cr.status === 'pending'"
                                    type="button"
                                    class="px-2.5 py-1 text-[11px] rounded border border-red-200 bg-white text-red-600 hover:bg-red-50 cursor-pointer"
                                    @click="
                                        router.delete(
                                            `/ess/change-requests/${cr.uuid}`,
                                            { preserveScroll: true },
                                        )
                                    "
                                >
                                    Withdraw
                                </button>
                            </div>
                        </div>
                        <div
                            v-if="Object.keys(cr.changes ?? {}).length > 0"
                            class="grid grid-cols-1 sm:grid-cols-2 gap-1 pt-1.5 border-t text-[11px] text-slate-700"
                        >
                            <div
                                v-for="(val, key) in cr.changes"
                                :key="key"
                                class="break-words"
                            >
                                <span class="font-semibold text-slate-600"
                                    >{{ key }}:</span
                                >
                                {{ val }}
                            </div>
                        </div>
                    </div>
                    <div
                        v-if="myChangeRequests.last_page > 1"
                        class="flex flex-wrap gap-1 pt-1"
                    >
                        <template
                            v-for="(lnk, i) in myChangeRequests.links"
                            :key="i"
                        >
                            <Link
                                v-if="lnk.url"
                                :href="lnk.url"
                                class="px-2.5 py-1 rounded border"
                                :class="
                                    lnk.active
                                        ? 'bg-slate-900 text-white'
                                        : 'bg-white text-slate-700 hover:bg-slate-100'
                                "
                                v-html="lnk.label"
                            />
                        </template>
                    </div>
                </CardContent>
            </Card>

            <!-- Quick Self-Service Cards (Only shown for linked employees) -->
            <div
                v-if="myEmployment"
                class="grid grid-cols-1 md:grid-cols-3 gap-4 min-w-0"
            >
                <Card class="min-w-0">
                    <CardHeader class="pb-2"
                        ><CardTitle class="text-sm"
                            >My Leave Balances</CardTitle
                        ></CardHeader
                    >
                    <CardContent class="space-y-1.5 text-xs">
                        <div
                            v-for="lb in myLeaveBalances"
                            :key="lb.id"
                            class="flex items-center justify-between gap-2 p-2 rounded bg-emerald-50/60 border"
                        >
                            <span class="min-w-0 break-words">{{
                                lb.leave_type_name
                            }}</span>
                            <span
                                class="font-mono font-bold text-emerald-800 shrink-0"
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

                <Card class="min-w-0">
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
                            class="flex items-center justify-between gap-2 p-2 rounded bg-slate-50 border"
                        >
                            <span class="min-w-0 break-words"
                                >{{ ps.payslip_number }} ·
                                <strong
                                    >{{ ps.currency_code }}
                                    {{ ps.net_pay_amount }}</strong
                                ></span
                            >
                            <Link
                                :href="`/payroll/payslips/${ps.uuid}`"
                                class="text-emerald-700 font-medium underline shrink-0"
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
                                            : 'bg-white text-slate-700'
                                    "
                                    v-html="lnk.label"
                                />
                            </template>
                        </div>
                    </CardContent>
                </Card>

                <Card class="min-w-0">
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
                            class="flex flex-wrap sm:flex-nowrap items-center justify-between gap-2 p-2 rounded bg-slate-50 border"
                        >
                            <div class="min-w-0 flex items-center gap-1.5">
                                <span class="min-w-0 truncate"
                                    >{{ doc.title }} ({{ doc.type_name }})</span
                                >
                                <Badge
                                    v-if="doc.verification_status"
                                    variant="outline"
                                    class="text-[10px] capitalize shrink-0"
                                    :class="
                                        doc.verification_status === 'verified'
                                            ? 'border-emerald-300 bg-emerald-50 text-emerald-700'
                                            : doc.verification_status === 'rejected'
                                              ? 'border-rose-300 bg-rose-50 text-rose-700'
                                              : 'border-amber-300 bg-amber-50 text-amber-700'
                                    "
                                >
                                    {{ doc.verification_label ?? doc.verification_status }}
                                </Badge>
                            </div>
                            <div
                                v-if="doc.has_file !== false"
                                class="flex items-center gap-2 shrink-0"
                            >
                                <a
                                    v-if="doc.can_preview_inline && doc.preview_url"
                                    :href="doc.preview_url"
                                    target="_blank"
                                    rel="noopener"
                                    class="text-blue-700 font-medium underline"
                                    >Preview</a
                                >
                                <a
                                    :href="doc.download_url ?? `/ess/profile/documents/${doc.uuid}/download`"
                                    class="text-sky-700 font-medium underline"
                                    >Download</a
                                >
                            </div>
                        </div>
                        <p
                            v-if="!myDocuments || myDocuments.data.length === 0"
                            class="text-slate-500"
                        >
                            No submitted or approved documents yet.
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
                                            : 'bg-white text-slate-700'
                                    "
                                    v-html="lnk.label"
                                />
                            </template>
                        </div>
                        <p class="text-slate-500 pt-1">
                            Attendance Logs:
                            {{ myAttendance?.total ?? 0 }} day(s) recorded
                        </p>
                    </CardContent>
                </Card>
            </div>

            <!-- Announcements & HR Helpdesk Requests -->
            <div class="grid grid-cols-1 lg:grid-cols-2 gap-6 min-w-0">
                <Card class="min-w-0 overflow-hidden">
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
                            <div class="grid grid-cols-1 sm:grid-cols-2 gap-2">
                                <select
                                    v-model="announcementForm.legal_entity_id"
                                    class="w-full min-w-0 rounded-md border border-slate-300 px-2 py-2 sm:py-1.5 text-xs bg-white"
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
                                    class="w-full min-w-0 rounded-md border border-slate-300 px-2 py-2 sm:py-1.5 text-xs bg-white"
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
                            <Button
                                type="submit"
                                size="sm"
                                class="w-full sm:w-auto"
                                >Publish Announcement</Button
                            >
                        </form>

                        <div class="space-y-2 text-xs">
                            <div
                                v-for="a in announcements.data"
                                :key="a.uuid"
                                class="p-3 rounded bg-slate-50 border space-y-1.5 min-w-0"
                            >
                                <div
                                    class="flex flex-col sm:flex-row sm:items-center justify-between gap-1.5"
                                >
                                    <span
                                        class="font-semibold text-sm break-words min-w-0"
                                        >{{ a.title }}</span
                                    >
                                    <Badge
                                        class="w-fit shrink-0"
                                        :variant="
                                            a.priority === 'urgent'
                                                ? 'destructive'
                                                : 'secondary'
                                        "
                                        >{{ a.legal_entity_code ?? "GLOBAL" }} ·
                                        {{ a.priority }}</Badge
                                    >
                                </div>
                                <p class="text-slate-600 break-words">
                                    {{ a.body }}
                                </p>
                            </div>
                            <p
                                v-if="announcements.data.length === 0"
                                class="text-slate-500"
                            >
                                No announcements posted yet.
                            </p>
                            <div
                                v-if="announcements.last_page > 1"
                                class="flex flex-wrap gap-1 pt-1"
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
                                                : 'bg-white text-slate-700 hover:bg-slate-100'
                                        "
                                        v-html="lnk.label"
                                    />
                                </template>
                            </div>
                        </div>
                    </CardContent>
                </Card>

                <Card class="min-w-0 overflow-hidden">
                    <CardHeader>
                        <CardTitle class="text-base"
                            >{{
                                canManageHr && !myEmployment
                                    ? "Employee HR Service Requests"
                                    : "Submit HR Request / Letter"
                            }}
                            ({{ hrRequests.total }})</CardTitle
                        >
                        <CardDescription>{{
                            canManageHr && !myEmployment
                                ? "Review and approve self-service requests submitted by employees."
                                : "Request NOC letters, salary certificates, or profile/payroll assistance."
                        }}</CardDescription>
                    </CardHeader>
                    <CardContent class="space-y-4">
                        <form
                            v-if="myEmployment"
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
                                class="w-full min-w-0 rounded-md border border-slate-300 px-2 py-2 sm:py-1.5 text-xs bg-white"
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
                                class="w-full sm:w-auto"
                                >Submit Request</Button
                            >
                        </form>

                        <div class="space-y-2 text-xs">
                            <div
                                v-for="req in hrRequests.data"
                                :key="req.uuid"
                                class="p-2.5 rounded bg-slate-50 border flex flex-col sm:flex-row sm:items-center justify-between gap-2 min-w-0"
                            >
                                <div class="min-w-0">
                                    <p class="font-semibold break-words">
                                        {{ req.subject }}
                                        <span class="text-slate-500"
                                            >({{ req.category }})</span
                                        >
                                    </p>
                                    <p class="text-slate-500 break-words">
                                        <span v-if="canManageHr"
                                            >{{ req.first_name }} ({{
                                                req.employee_number
                                            }}): </span
                                        >{{ req.details }}
                                    </p>
                                </div>
                                <div
                                    class="flex flex-wrap items-center gap-1.5 shrink-0"
                                >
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
                            <p
                                v-if="hrRequests.data.length === 0"
                                class="text-slate-500"
                            >
                                No HR service requests submitted yet.
                            </p>
                            <div
                                v-if="hrRequests.last_page > 1"
                                class="flex flex-wrap gap-1 pt-1"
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
                                                : 'bg-white text-slate-700 hover:bg-slate-100'
                                        "
                                        v-html="lnk.label"
                                    />
                                </template>
                            </div>
                        </div>
                    </CardContent>
                </Card>
            </div>
        </div>
    </AppLayout>
</template>
