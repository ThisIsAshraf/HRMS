<script setup lang="ts">
import { computed,  ref  } from "vue";
import { router, useForm } from "@inertiajs/vue3";
import AppLayout from "@/Layouts/AppLayout.vue";
import EmployeeSubRecordEditModal, { type EditableRecordKind } from '@/Pages/Employees/EmployeeSubRecordEditModal.vue';

const editModalOpen = ref(false);
const editModalKind = ref<EditableRecordKind | null>(null);
const editModalRecord = ref<Record<string, any> | null>(null);
const openEditModal = (kind: EditableRecordKind, record: Record<string, any>): void => {
    editModalKind.value = kind;
    editModalRecord.value = record;
    editModalOpen.value = true;
};
const deleteBankAccount = (uuid: string): void => {
    if (!confirm("Delete this bank account permanently?")) return;
    router.delete(`/bank-accounts/`, { preserveScroll: true });
};

const cleanDisplayText = (val: unknown): string => String(val ?? "").replace(/^s:\d+:"(.*)";$/s, "$1").replace(/(\d+)\.0+$/, "$1");
import FileDropzone from "@/components/FileDropzone.vue";
import { Button } from "@/components/ui/button";
import { Input } from "@/components/ui/input";
import { Label } from "@/components/ui/label";
import {
    Card,
    CardContent,
    CardDescription,
    CardHeader,
    CardTitle,
} from "@/components/ui/card";
import { Badge } from "@/components/ui/badge";
import SearchableSelect from '@/components/SearchableSelect.vue';

const props = defineProps<{
    employment: {
        id: number;
        uuid: string;
        employee_number: string;
        hire_date: string;
        work_timezone: string;
        legal_entity: { id: number; code: string; legal_name: string };
        status: { code: string; name: string };
        type: { name: string };
        assignments: Array<{
            id: number;
            branch_id?: number | null;
            department_id?: number | null;
            job_position_id?: number | null;
            effective_from: string;
            effective_to: string | null;
            is_current: boolean;
            change_reason: string | null;
            branch?: { name: string };
            department?: { name: string };
            job_position?: { title: string };
        }>;
    };
    person: {
        first_name: string;
        last_name: string | null;
        preferred_name: string | null;
        date_of_birth: string | null;
        gender_code: string | null;
        marital_status: string | null;
        blood_group: string | null;
        has_photo: boolean;
        primary_email_masked: string;
        primary_email_unmasked: string | null;
        primary_phone_masked: string;
    };
    canViewUnmasked: boolean;
    documents: Array<{
        id: number;
        uuid: string;
        title: string;
        document_type_name: string;
        masked_document_number: string | null;
        current_version: number;
        verification_status: string;
        expiry_date: string | null;
        days_until_expiry: number | null;
        is_expiring_soon: boolean;
        versions: Array<{
            uuid: string;
            version_number: number;
            original_filename: string;
            uploaded_at: string;
        }>;
    }>;
    bankAccounts: Array<{
        id: number;
        uuid: string;
        bank_name: string;
        account_holder_name: string;
        account_number_masked: string;
        routing_code: string | null;
        currency_code: string;
        is_primary: boolean;
        verification_status: string;
    }>;
    bankHistory?: Array<{
        id: number;
        action: string;
        old_masked_number: string | null;
        new_masked_number: string | null;
        created_at: string;
    }>;
    splitInstructions: Array<{
        id: number;
        bank_name: string;
        account_number_masked: string;
        split_type: string;
        split_value: string;
        priority_order: number;
    }>;
    managers: Array<{
        id: number;
        manager_type: string;
        employee_number: string;
        first_name: string;
        last_name: string | null;
    }>;
    contacts: Array<{
        id: number;
        contact_type: string;
        value: string;
        is_primary: boolean;
    }>;
    addresses: Array<{
        id: number;
        address_type: string;
        address_line_1: string;
        postal_code: string | null;
        country_name: string | null;
    }>;
    emergencyContacts: Array<{
        id: number;
        full_name: string;
        relationship: string;
        phone_masked: string;
    }>;
    dependents: Array<{
        id: number;
        full_name: string;
        relationship: string;
        date_of_birth: string | null;
        is_beneficiary: boolean;
    }>;
    contracts: Array<{
        id: number;
        contract_number: string;
        contract_type: string;
        start_date: string;
        end_date: string | null;
        notice_period_days: number;
        status: string;
    }>;
    customFields: Array<{
        id: number;
        field_key: string;
        label: string;
        data_type: string;
        value: unknown;
    }>;
    availableManagers: Array<{
        id: number;
        employee_number: string;
        first_name: string;
        last_name: string | null;
    }>;
    employmentStatuses: Array<{ id: number; code: string; name: string }>;
    documentTypes: Array<{
        id: number;
        code: string;
        name: string;
        has_expiry: boolean;
    }>;
    currencies: Array<{ id: number; code: string }>;
    banks?: Array<{
        id: number;
        name: string;
        code: string;
        country_iso2: string;
    }>;
    bankAccountTypes?: Array<{ id: number; code: string; name: string }>;
    countries: Array<{ id: number; iso2: string; name: string }>;
    branches: Array<{ id: number; name: string }>;
    departments: Array<{ id: number; name: string }>;
    jobPositions: Array<{ id: number; title: string }>;
}>();

const initialTab = new URLSearchParams(window.location.search).get("tab");
const validTabs = [
    "overview",
    "personal",
    "documents",
    "contracts",
    "banking",
    "custom",
] as const;
const activeTab = ref<(typeof validTabs)[number]>(
    validTabs.includes(initialTab as (typeof validTabs)[number])
        ? (initialTab as (typeof validTabs)[number])
        : "overview",
);
const statusCode = ref(props.employment.status.code);

const currentAssignment =
    props.employment.assignments.find((a) => a.is_current) ??
    props.employment.assignments[0];

const personalForm = useForm({
    preferred_name: props.person.preferred_name ?? "",
    date_of_birth: props.person.date_of_birth ?? "",
    gender_code: props.person.gender_code ?? "",
    marital_status: props.person.marital_status ?? "",
    blood_group: props.person.blood_group ?? "",
});

const contactForm = useForm({
    contact_type: "personal_email",
    value: "",
    is_primary: true,
});
const addressForm = useForm({
    address_type: "permanent",
    country_id: props.countries[0]?.id ?? "",
    address_line_1: "",
    postal_code: "",
});

const docForm = useForm<{
    document_type_id: number | string;
    title: string;
    document_number: string;
    issue_date: string;
    expiry_date: string;
    file: File | null;
}>({
    document_type_id: props.documentTypes[0]?.id ?? "",
    title: "",
    document_number: "",
    issue_date: "",
    expiry_date: "",
    file: null,
});

const transferForm = useForm({
    effective_from: new Date().toISOString().slice(0, 10),
    branch_id: currentAssignment?.branch_id ?? props.branches[0]?.id ?? "",
    department_id:
        currentAssignment?.department_id ?? props.departments[0]?.id ?? "",
    job_position_id:
        currentAssignment?.job_position_id ?? props.jobPositions[0]?.id ?? "",
    change_reason: "",
});

const ecForm = useForm({
    full_name: "",
    relationship: "Spouse",
    phone: "",
    is_primary: true,
});
const depForm = useForm({
    full_name: "",
    relationship: "Child",
    date_of_birth: "",
    is_beneficiary: true,
});
const contractForm = useForm({
    contract_number: `CTR-${props.employment.employee_number}-01`,
    contract_type: "permanent",
    start_date: props.employment.hire_date,
    end_date: "",
    notice_period_days: 30,
});
const mgrForm = useForm({
    manager_employment_id: "",
    manager_type: "primary",
});

const bankForm = useForm({
    bank_id: props.banks?.[0]?.id ?? "",
    bank_account_type_id: props.bankAccountTypes?.[0]?.id ?? "",
    currency_id: props.currencies[0]?.id ?? "",
    account_holder_name:
        `${props.person.first_name} ${props.person.last_name ?? ""}`.trim(),
    account_number: "",
    iban: "",
    swift_bic: "",
    routing_number: "",
    is_primary: true,
});

const submitBankAccount = (): void => {
    router.post(
        `/employees/${props.employment.uuid}/bank-accounts`,
        {
            bank_id: bankForm.bank_id,
            bank_account_type_id: bankForm.bank_account_type_id,
            currency_id: bankForm.currency_id,
            account_holder_name: bankForm.account_holder_name,
            account_number: bankForm.account_number,
            iban: bankForm.iban || null,
            swift_bic: bankForm.swift_bic || null,
            country_routing_details: bankForm.routing_number
                ? { routing_number: bankForm.routing_number }
                : {},
            is_primary: bankForm.is_primary,
        },
        {
            onSuccess: () =>
                bankForm.reset(
                    "account_number",
                    "iban",
                    "swift_bic",
                    "routing_number",
                ),
        },
    );
};

const uploadDocVersion = (documentUuid: string, e: Event): void => {
    const file = (e.target as HTMLInputElement).files?.[0];
    if (!file) return;
    router.post(
        `/documents/${documentUuid}/versions`,
        { file },
        { forceFormData: true },
    );
};

const splitForm = useForm({
    employee_bank_account_id: props.bankAccounts[0]?.id ?? "",
    split_type: "percentage",
    split_value: "100",
    priority_order: 1,
});

const cfValues = ref<Record<string, unknown>>(
    Object.fromEntries(
        props.customFields.map((f) => [f.field_key, f.value ?? ""]),
    ),
);

const uploadAvatar = (e: Event): void => {
    const file = (e.target as HTMLInputElement).files?.[0];
    if (!file) return;
    router.post(
        `/employees/${props.employment.uuid}/photo`,
        { photo: file },
        { forceFormData: true },
    );
};

const changeStatus = (): void => {
    router.post(`/employees/${props.employment.uuid}/status`, {
        status_code: statusCode.value,
    });
};

const submitDoc = (): void => {
    docForm.post(`/employees/${props.employment.uuid}/documents`, {
        forceFormData: true,
        onSuccess: () =>
            docForm.reset(
                "title",
                "document_number",
                "issue_date",
                "expiry_date",
                "file",
            ),
    });
};

const saveCustomFields = (): void => {
    router.post(`/employees/${props.employment.uuid}/custom-fields`, {
        values: cfValues.value as Record<string, string>,
    });
};

const managerSelectOptions = computed(() =>
    (props.availableManagers || []).map((m: any) => ({
        value: m.id,
        label: `${m.employee_number} - ${m.first_name} ${m.last_name}`,
    }))
);
</script>

<template>
    <AppLayout>
        <div class="space-y-6">
            <!-- Header with Profile Photo & Status Switcher -->
            <div
                class="flex flex-col md:flex-row md:items-center md:justify-between gap-4 bg-white p-5 rounded-lg border"
            >
                <div class="flex items-center gap-4">
                    <div class="relative">
                        <img
                            v-if="person.has_photo"
                            :src="`/employees/${employment.uuid}/photo`"
                            alt="Profile Photo"
                            class="h-16 w-16 rounded-full object-cover border"
                        />
                        <div
                            v-else
                            class="h-16 w-16 rounded-full bg-slate-900 text-white flex items-center justify-center font-bold text-lg"
                        >
                            {{ person.first_name[0]
                            }}{{ person.last_name?.[0] ?? "" }}
                        </div>
                        <label
                            class="block mt-1 text-[11px] text-emerald-700 font-medium cursor-pointer hover:underline text-center"
                        >
                            Upload Photo
                            <input
                                type="file"
                                accept="image/*"
                                class="hidden"
                                @change="uploadAvatar"
                            />
                        </label>
                    </div>
                    <div>
                        <div class="flex items-center gap-2">
                            <h1 class="text-2xl font-bold text-slate-900">
                                {{ person.first_name }} {{ person.last_name }}
                            </h1>
                            <Badge>{{ employment.status.name }}</Badge>
                        </div>
                        <p class="text-sm text-slate-500 mt-0.5">
                            ID:
                            <span
                                class="font-mono font-semibold text-slate-800"
                                >{{ employment.employee_number }}</span
                            >
                            · {{ employment.legal_entity.legal_name }} ({{
                                employment.legal_entity.code
                            }}) · TZ: {{ employment.work_timezone }}
                        </p>
                    </div>
                </div>

                <div class="flex items-center gap-2">
                    <select
                        v-model="statusCode"
                        class="rounded-md border border-slate-300 px-2.5 py-1.5 text-xs"
                    >
                        <option
                            v-for="st in employmentStatuses"
                            :key="st.id"
                            :value="st.code"
                        >
                            {{ st.name }}
                        </option>
                    </select>
                    <Button size="sm" variant="outline" @click="changeStatus"
                        >Update Status</Button
                    >
                    <Button
                        v-if="employment.status.code === 'probation'"
                        size="sm"
                        @click="
                            router.post(
                                `/employees/${employment.uuid}/confirm-probation`,
                            )
                        "
                        >Confirm Probation</Button
                    >
                </div>
            </div>

            <!-- 360° Navigation Tabs -->
            <div class="flex flex-wrap gap-2 border-b pb-2">
                <Button
                    size="sm"
                    :variant="activeTab === 'overview' ? 'default' : 'ghost'"
                    @click="activeTab = 'overview'"
                    >Mobility & History</Button
                >
                <Button
                    size="sm"
                    :variant="activeTab === 'personal' ? 'default' : 'ghost'"
                    @click="activeTab = 'personal'"
                    >Personal, Contacts, Emergency & Dependents</Button
                >
                <Button
                    size="sm"
                    :variant="activeTab === 'documents' ? 'default' : 'ghost'"
                    @click="activeTab = 'documents'"
                    >Personal Documents ({{ documents.length }})</Button
                >
                <Button
                    size="sm"
                    :variant="activeTab === 'contracts' ? 'default' : 'ghost'"
                    @click="activeTab = 'contracts'"
                    >Contracts & Managers</Button
                >
                <Button
                    size="sm"
                    :variant="activeTab === 'banking' ? 'default' : 'ghost'"
                    @click="activeTab = 'banking'"
                    >Banking & Split Payments</Button
                >
                <Button
                    size="sm"
                    :variant="activeTab === 'custom' ? 'default' : 'ghost'"
                    @click="activeTab = 'custom'"
                    >Custom Fields ({{ customFields.length }})</Button
                >
            </div>

            <!-- Tab 1: Overview & Mobility -->
            <div
                v-if="activeTab === 'overview'"
                class="grid grid-cols-1 lg:grid-cols-2 gap-6"
            >
                <Card>
                    <CardHeader
                        ><CardTitle class="text-base"
                            >Internal Employee Transfer / Promotion</CardTitle
                        ></CardHeader
                    >
                    <CardContent>
                        <form
                            class="space-y-3"
                            @submit.prevent="
                                transferForm.post(
                                    `/employees/${employment.uuid}/assignments`,
                                    {
                                        onSuccess: () =>
                                            transferForm.reset('change_reason'),
                                    },
                                )
                            "
                        >
                            <Input
                                v-model="transferForm.effective_from"
                                type="date"
                                required
                            />
                            <div class="grid grid-cols-3 gap-2">
                                <select
                                    v-model="transferForm.branch_id"
                                    class="rounded-md border border-slate-300 px-2 py-1.5 text-xs"
                                >
                                    <option
                                        v-for="b in branches"
                                        :key="b.id"
                                        :value="b.id"
                                    >
                                        {{ b.name }}
                                    </option>
                                </select>
                                <select
                                    v-model="transferForm.department_id"
                                    class="rounded-md border border-slate-300 px-2 py-1.5 text-xs"
                                >
                                    <option
                                        v-for="d in departments"
                                        :key="d.id"
                                        :value="d.id"
                                    >
                                        {{ d.name }}
                                    </option>
                                </select>
                                <select
                                    v-model="transferForm.job_position_id"
                                    class="rounded-md border border-slate-300 px-2 py-1.5 text-xs"
                                >
                                    <option
                                        v-for="p in jobPositions"
                                        :key="p.id"
                                        :value="p.id"
                                    >
                                        {{ p.title }}
                                    </option>
                                </select>
                            </div>
                            <Input
                                v-model="transferForm.change_reason"
                                placeholder="Transfer / Promotion reason"
                                required
                            />
                            <Button type="submit" size="sm"
                                >Record Transfer</Button
                            >
                        </form>
                    </CardContent>
                </Card>

                <Card>
                    <CardHeader
                        ><CardTitle class="text-base"
                            >Employment & Transfer History</CardTitle
                        ></CardHeader
                    >
                    <CardContent class="space-y-2 text-xs">
                        <div
                            v-for="a in employment.assignments"
                            :key="a.id"
                            class="p-2.5 rounded border bg-slate-50 flex justify-between"
                        >
                            <div>
                                <p class="font-semibold">
                                    {{ a.job_position?.title }} ·
                                    {{ a.department?.name }}
                                </p>
                                <p class="text-slate-500">
                                    {{ a.branch?.name }} ·
                                    {{ a.effective_from }} →
                                    {{ a.effective_to ?? "Present" }}
                                </p>
                            </div>
                            <Badge v-if="a.is_current">Current</Badge>
                        </div>
                    </CardContent>
                </Card>
            </div>

            <!-- Tab 2: Personal, Contacts, Addresses, Emergency & Dependents -->
            <div
                v-if="activeTab === 'personal'"
                class="grid grid-cols-1 lg:grid-cols-2 gap-6"
            >
                <Card>
                    <CardHeader
                        ><CardTitle class="text-base"
                            >Personal Bio & Contact Details</CardTitle
                        ></CardHeader
                    >
                    <CardContent class="space-y-4">
                        <form
                            class="space-y-2 border-b pb-3"
                            @submit.prevent="
                                personalForm.post(
                                    `/employees/${employment.uuid}/personal`,
                                )
                            "
                        >
                            <div class="grid grid-cols-3 gap-2">
                                <Input
                                    v-model="personalForm.preferred_name"
                                    placeholder="Preferred Name"
                                    class="text-xs"
                                />
                                <Input
                                    v-model="personalForm.blood_group"
                                    placeholder="Blood Group (O+)"
                                    class="text-xs"
                                />
                                <Input
                                    v-model="personalForm.marital_status"
                                    placeholder="Marital Status"
                                    class="text-xs"
                                />
                            </div>
                            <Button type="submit" size="sm"
                                >Save Bio Details</Button
                            >
                        </form>

                        <form
                            class="space-y-2 border-b pb-3"
                            @submit.prevent="
                                contactForm.post(
                                    `/employees/${employment.uuid}/contacts`,
                                    {
                                        onSuccess: () =>
                                            contactForm.reset('value'),
                                    },
                                )
                            "
                        >
                            <div class="grid grid-cols-2 gap-2">
                                <select
                                    v-model="contactForm.contact_type"
                                    class="rounded-md border border-slate-300 px-2 py-1.5 text-xs"
                                >
                                    <option value="personal_email">
                                        Personal Email
                                    </option>
                                    <option value="mobile_phone">
                                        Mobile Phone
                                    </option>
                                    <option value="whatsapp">WhatsApp</option>
                                </select>
                                <Input
                                    v-model="contactForm.value"
                                    placeholder="+1 555 0100 / user@mail.com"
                                    class="text-xs"
                                    required
                                />
                            </div>
                            <Button type="submit" size="sm" variant="secondary"
                                >Add Contact</Button
                            >
                        </form>

                        <form
                            class="space-y-2"
                            @submit.prevent="
                                addressForm.post(
                                    `/employees/${employment.uuid}/addresses`,
                                    {
                                        onSuccess: () =>
                                            addressForm.reset(
                                                'address_line_1',
                                                'postal_code',
                                            ),
                                    },
                                )
                            "
                        >
                            <div class="grid grid-cols-2 gap-2">
                                <select
                                    v-model="addressForm.country_id"
                                    class="rounded-md border border-slate-300 px-2 py-1.5 text-xs"
                                >
                                    <option
                                        v-for="c in countries"
                                        :key="c.id"
                                        :value="c.id"
                                    >
                                        {{ c.name }}
                                    </option>
                                </select>
                                <Input
                                    v-model="addressForm.postal_code"
                                    placeholder="Postal / ZIP Code"
                                    class="text-xs"
                                />
                            </div>
                            <Input
                                v-model="addressForm.address_line_1"
                                placeholder="Street Address"
                                class="text-xs"
                                required
                            />
                            <Button type="submit" size="sm" variant="secondary"
                                >Add Address</Button
                            >
                        </form>

                        <div class="text-xs space-y-1 pt-2 border-t">
                            <div
                                v-for="c in contacts"
                                :key="c.id"
                                class="px-3 py-2 rounded-lg bg-slate-50/80 border border-slate-200 flex justify-between items-center gap-3 hover:bg-slate-50 transition-colors"
                            >
                                <span
                                    ><strong class="font-medium">{{
                                        c.contact_type
                                    }}</strong
                                    >: {{ c.value }}</span
                                >
                                <div class="flex items-center gap-1.5 shrink-0">
                                    <button type="button" class="px-2.5 py-1 text-xs font-medium rounded-md border border-slate-300 bg-white text-slate-700 hover:bg-slate-50 transition-colors" @click="openEditModal('contact', c)">Edit</button>
                                    <button type="button" class="px-2.5 py-1 text-xs font-medium rounded-md border border-red-200 bg-white text-red-600 hover:bg-red-50 transition-colors" @click="router.delete(`/employees/${employment.uuid}/sub/contact/${c.id}`)">Delete</button>
                                </div>
                            </div>
                            <div
                                v-for="ad in addresses"
                                :key="ad.id"
                                class="px-3 py-2 rounded-lg bg-slate-50/80 border border-slate-200 flex justify-between items-center gap-3 hover:bg-slate-50 transition-colors"
                            >
                                <span
                                    >{{ ad.address_line_1 }} ({{
                                        ad.country_name
                                    }}
                                    {{ ad.postal_code }})</span
                                >
                                <div class="flex items-center gap-1.5 shrink-0">
                                    <button type="button" class="px-2.5 py-1 text-xs font-medium rounded-md border border-slate-300 bg-white text-slate-700 hover:bg-slate-50 transition-colors" @click="openEditModal('address', ad)">Edit</button>
                                    <button type="button" class="px-2.5 py-1 text-xs font-medium rounded-md border border-red-200 bg-white text-red-600 hover:bg-red-50 transition-colors" @click="router.delete(`/employees/${employment.uuid}/sub/address/${ad.id}`)">Delete</button>
                                </div>
                            </div>
                        </div>
                    </CardContent>
                </Card>

                <Card>
                    <CardHeader
                        ><CardTitle class="text-base"
                            >Emergency Contacts & Dependents</CardTitle
                        ></CardHeader
                    >
                    <CardContent class="space-y-4">
                        <form
                            class="space-y-2 border-b pb-3"
                            @submit.prevent="
                                ecForm.post(
                                    `/employees/${employment.uuid}/emergency-contacts`,
                                    {
                                        onSuccess: () =>
                                            ecForm.reset('full_name', 'phone'),
                                    },
                                )
                            "
                        >
                            <div class="grid grid-cols-3 gap-2">
                                <Input
                                    v-model="ecForm.full_name"
                                    placeholder="Emergency Name"
                                    class="text-xs"
                                    required
                                />
                                <Input
                                    v-model="ecForm.relationship"
                                    placeholder="Relationship"
                                    class="text-xs"
                                    required
                                />
                                <Input
                                    v-model="ecForm.phone"
                                    placeholder="Phone"
                                    class="text-xs"
                                    required
                                />
                            </div>
                            <Button type="submit" size="sm"
                                >Add Emergency Contact</Button
                            >
                        </form>
                        <form
                            class="space-y-2"
                            @submit.prevent="
                                depForm.post(
                                    `/employees/${employment.uuid}/dependents`,
                                    {
                                        onSuccess: () =>
                                            depForm.reset('full_name'),
                                    },
                                )
                            "
                        >
                            <div class="grid grid-cols-3 gap-2">
                                <Input
                                    v-model="depForm.full_name"
                                    placeholder="Dependent Name"
                                    class="text-xs"
                                    required
                                />
                                <Input
                                    v-model="depForm.relationship"
                                    placeholder="Child / Spouse"
                                    class="text-xs"
                                    required
                                />
                                <Input
                                    v-model="depForm.date_of_birth"
                                    type="date"
                                    class="text-xs"
                                />
                            </div>
                            <Button type="submit" size="sm" variant="secondary"
                                >Add Dependent</Button
                            >
                        </form>
                        <div class="text-xs space-y-1 pt-2 border-t">
                            <div
                                v-for="ec in emergencyContacts"
                                :key="ec.id"
                                class="px-3 py-2 rounded-lg bg-slate-50/80 border border-slate-200 flex justify-between items-center gap-3 hover:bg-slate-50 transition-colors"
                            >
                                <span
                                    ><strong>{{ ec.full_name }}</strong> ({{
                                        ec.relationship
                                    }}) ·
                                    <span class="font-mono">{{
                                        ec.phone_masked
                                    }}</span></span
                                >
                                <div class="flex items-center gap-1.5 shrink-0">
                                    <button type="button" class="px-2.5 py-1 text-xs font-medium rounded-md border border-slate-300 bg-white text-slate-700 hover:bg-slate-50 transition-colors" @click="openEditModal('emergency', ec)">Edit</button>
                                    <button type="button" class="px-2.5 py-1 text-xs font-medium rounded-md border border-red-200 bg-white text-red-600 hover:bg-red-50 transition-colors" @click="router.delete(`/employees/${employment.uuid}/sub/emergency/${ec.id}`)">Delete</button>
                                </div>
                            </div>
                            <div
                                v-for="d in dependents"
                                :key="d.id"
                                class="px-3 py-2 rounded-lg bg-slate-50/80 border border-slate-200 flex justify-between items-center gap-3 hover:bg-slate-50 transition-colors"
                            >
                                <span
                                    ><strong>{{ d.full_name }}</strong> ({{
                                        d.relationship
                                    }})</span
                                >
                                <div class="flex items-center gap-1.5 shrink-0">
                                    <button type="button" class="px-2.5 py-1 text-xs font-medium rounded-md border border-slate-300 bg-white text-slate-700 hover:bg-slate-50 transition-colors" @click="openEditModal('dependent', d)">Edit</button>
                                    <button type="button" class="px-2.5 py-1 text-xs font-medium rounded-md border border-red-200 bg-white text-red-600 hover:bg-red-50 transition-colors" @click="router.delete(`/employees/${employment.uuid}/sub/dependent/${d.id}`)">Delete</button>
                                </div>
                            </div>
                        </div>
                    </CardContent>
                </Card>
            </div>

            <!-- Tab 3: Personal Documents & Expiry Tracking -->
            <div
                v-if="activeTab === 'documents'"
                class="grid grid-cols-1 lg:grid-cols-2 gap-6"
            >
                <Card>
                    <CardHeader>
                        <CardTitle class="text-base"
                            >Upload Encrypted Employee Document</CardTitle
                        >
                        <CardDescription
                            >Passport, NID, Driving Licence, CV, Degree,
                            Contract, Offer Letter, Visa, Tax, or Reference
                            Letter.</CardDescription
                        >
                    </CardHeader>
                    <CardContent>
                        <form class="space-y-2.5" @submit.prevent="submitDoc">
                            <select
                                v-model="docForm.document_type_id"
                                class="w-full rounded-md border border-slate-300 px-2 py-1.5 text-sm"
                            >
                                <option
                                    v-for="dt in documentTypes"
                                    :key="dt.id"
                                    :value="dt.id"
                                >
                                    {{ dt.name }}
                                </option>
                            </select>
                            <Input
                                v-model="docForm.title"
                                placeholder="Document Title (e.g. UK Work Visa 2026)"
                                required
                            />
                            <div class="grid grid-cols-2 gap-2">
                                <Input
                                    v-model="docForm.document_number"
                                    placeholder="Document / Passport Number"
                                />
                                <Input
                                    v-model="docForm.expiry_date"
                                    type="date"
                                />
                            </div>
                            <FileDropzone
                                v-model="docForm.file"
                                accept=".pdf,.png,.jpg,.jpeg,.doc,.docx"
                                label="Upload Encrypted Document Attachment"
                                hint="Passport, NID, Visa, Contract, Offer Letter, Degree (Max 10 MB)"
                                compact
                                required
                            />
                            <Button type="submit" size="sm"
                                >Upload Encrypted Document</Button
                            >
                        </form>
                    </CardContent>
                </Card>

                <Card>
                    <CardHeader
                        ><CardTitle class="text-base"
                            >Versioned Document Vault & Expiry
                            Tracker</CardTitle
                        ></CardHeader
                    >
                    <CardContent class="space-y-2.5 text-xs">
                        <div
                            v-for="doc in documents"
                            :key="doc.uuid"
                            class="p-3 rounded bg-slate-50 border space-y-1.5"
                        >
                            <div class="flex items-center justify-between">
                                <div>
                                    <p class="font-semibold text-sm">
                                        {{ doc.title }}
                                        <span class="text-slate-500 font-normal"
                                            >({{
                                                doc.document_type_name
                                            }})</span
                                        >
                                    </p>
                                    <p class="text-slate-500">
                                        Version: v{{ doc.current_version }} ·
                                        No:
                                        {{
                                            doc.masked_document_number ?? "N/A"
                                        }}
                                        · Expiry:
                                        {{ doc.expiry_date ?? "No Expiry" }}
                                    </p>
                                </div>
                                <div class="flex items-center gap-1.5">
                                    <Badge
                                        v-if="doc.is_expiring_soon"
                                        variant="destructive"
                                        >Expiring ({{
                                            doc.days_until_expiry
                                        }}d)</Badge
                                    >
                                    <Badge>{{ doc.verification_status }}</Badge>
                                </div>
                            </div>
                            <div class="flex flex-wrap gap-2 pt-1">
                                <a
                                    v-for="v in doc.versions"
                                    :key="v.uuid"
                                    :href="`/documents/versions/${v.uuid}/signed-url`"
                                    target="_blank"
                                    class="text-emerald-700 font-medium underline"
                                >
                                    Download v{{ v.version_number }} ({{
                                        v.original_filename
                                    }})
                                </a>
                                <Button
                                    v-if="
                                        doc.verification_status !== 'verified'
                                    "
                                    size="sm"
                                    variant="outline"
                                    @click="
                                        router.post(
                                            `/documents/${doc.uuid}/verify`,
                                            { status: 'verified' },
                                        )
                                    "
                                >
                                    Verify
                                </Button>
                            </div>
                        </div>
                    </CardContent>
                </Card>
            </div>

            <!-- Tab 4: Contracts & Managers -->
            <div
                v-if="activeTab === 'contracts'"
                class="grid grid-cols-1 lg:grid-cols-2 gap-6"
            >
                <Card>
                    <CardHeader
                        ><CardTitle class="text-base"
                            >Employment Contracts</CardTitle
                        ></CardHeader
                    >
                    <CardContent class="space-y-3">
                        <form
                            class="space-y-2"
                            @submit.prevent="
                                contractForm.post(
                                    `/employees/${employment.uuid}/contracts`,
                                )
                            "
                        >
                            <div class="grid grid-cols-2 gap-2">
                                <Input
                                    v-model="contractForm.contract_number"
                                    placeholder="CTR-001"
                                    required
                                />
                                <select
                                    v-model="contractForm.contract_type"
                                    class="rounded-md border border-slate-300 px-2 py-1.5 text-sm"
                                >
                                    <option value="permanent">Permanent</option>
                                    <option value="fixed_term">
                                        Fixed Term
                                    </option>
                                    <option value="probationary">
                                        Probationary
                                    </option>
                                </select>
                            </div>
                            <div class="grid grid-cols-2 gap-2">
                                <Input
                                    v-model="contractForm.start_date"
                                    type="date"
                                    required
                                />
                                <Input
                                    v-model="contractForm.notice_period_days"
                                    type="number"
                                    required
                                />
                            </div>
                            <Button type="submit" size="sm"
                                >Issue Contract</Button
                            >
                        </form>
                        <div class="border-t pt-2 space-y-1.5 text-xs">
                            <div
                                v-for="c in contracts"
                                :key="c.id"
                                class="p-2 rounded bg-slate-50 border flex justify-between"
                            >
                                <span
                                    ><strong>{{ c.contract_number }}</strong>
                                    ({{ c.contract_type }} ·
                                    {{ c.notice_period_days }}d notice)</span
                                >
                                <Badge>{{ c.status }}</Badge>
                            </div>
                        </div>
                    </CardContent>
                </Card>

                <Card>
                    <CardHeader
                        ><CardTitle class="text-base"
                            >Reporting Line & Dotted-Line Managers</CardTitle
                        ></CardHeader
                    >
                    <CardContent class="space-y-3">
                        <form
                            class="space-y-2"
                            @submit.prevent="
                                mgrForm.post(
                                    `/employees/${employment.uuid}/managers`,
                                )
                            "
                        >
                            <div class="grid grid-cols-2 gap-2">
                                <SearchableSelect
                                    v-model="mgrForm.manager_employment_id"
                                    :options="managerSelectOptions"
                                    placeholder="Select reporting manager..."
                                    search-placeholder="Search name or emp #..."
                                />
                                <select
                                    v-model="mgrForm.manager_type"
                                    class="rounded-md border border-slate-300 px-2 py-1.5 text-sm"
                                >
                                    <option value="primary">
                                        Primary Line Manager
                                    </option>
                                    <option value="dotted_line">
                                        Dotted-Line / Matrix
                                    </option>
                                    <option value="functional">
                                        Functional Lead
                                    </option>
                                </select>
                            </div>
                            <Button
                                type="submit"
                                size="sm"
                                :disabled="availableManagers.length === 0"
                                >Assign Manager</Button
                            >
                        </form>
                        <div class="border-t pt-2 space-y-1.5 text-xs">
                            <div
                                v-for="m in managers"
                                :key="m.id"
                                class="p-2 rounded bg-slate-50 border flex justify-between"
                            >
                                <span
                                    ><strong
                                        >{{ m.first_name }}
                                        {{ m.last_name }}</strong
                                    >
                                    ({{ m.employee_number }})</span
                                >
                                <Badge variant="outline">{{
                                    m.manager_type
                                }}</Badge>
                            </div>
                        </div>
                    </CardContent>
                </Card>
            </div>

            <!-- Tab 5: Banking & Split Payments -->
            <div
                v-if="activeTab === 'banking'"
                class="grid grid-cols-1 lg:grid-cols-2 gap-6"
            >
                <Card>
                    <CardHeader
                        ><CardTitle class="text-base"
                            >Bank Accounts, Encryption & Change History ({{
                                bankAccounts.length
                            }})</CardTitle
                        ></CardHeader
                    >
                    <CardContent class="space-y-3 text-xs">
                        <form
                            class="space-y-2 border-b pb-3"
                            @submit.prevent="submitBankAccount"
                        >
                            <div class="grid grid-cols-3 gap-1.5">
                                <select
                                    v-model="bankForm.bank_id"
                                    class="rounded-md border border-slate-300 px-2 py-1.5"
                                    required
                                >
                                    <option
                                        v-for="bk in banks ?? []"
                                        :key="bk.id"
                                        :value="bk.id"
                                    >
                                        {{ bk.name }} ({{ bk.country_iso2 }})
                                    </option>
                                </select>
                                <select
                                    v-model="bankForm.bank_account_type_id"
                                    class="rounded-md border border-slate-300 px-2 py-1.5"
                                    required
                                >
                                    <option
                                        v-for="bat in bankAccountTypes ?? []"
                                        :key="bat.id"
                                        :value="bat.id"
                                    >
                                        {{ bat.name }}
                                    </option>
                                </select>
                                <select
                                    v-model="bankForm.currency_id"
                                    class="rounded-md border border-slate-300 px-2 py-1.5"
                                    required
                                >
                                    <option
                                        v-for="cur in currencies"
                                        :key="cur.id"
                                        :value="cur.id"
                                    >
                                        {{ cur.code }}
                                    </option>
                                </select>
                            </div>
                            <div class="grid grid-cols-2 gap-1.5">
                                <Input
                                    v-model="bankForm.account_holder_name"
                                    placeholder="Account Holder Name"
                                    required
                                />
                                <Input
                                    v-model="bankForm.account_number"
                                    placeholder="Account Number (Encrypted at Rest)"
                                    required
                                />
                            </div>
                            <div class="grid grid-cols-3 gap-1.5">
                                <Input
                                    v-model="bankForm.routing_number"
                                    placeholder="ABA Routing (9 digits)"
                                />
                                <Input
                                    v-model="bankForm.iban"
                                    placeholder="IBAN (Optional)"
                                />
                                <Input
                                    v-model="bankForm.swift_bic"
                                    placeholder="SWIFT / BIC"
                                />
                            </div>
                            <Button type="submit" size="sm"
                                >Add Encrypted Bank Account</Button
                            >
                        </form>

                        <div
                            v-for="b in bankAccounts"
                            :key="b.uuid"
                            class="px-3.5 py-2.5 rounded-lg bg-slate-50/80 border border-slate-200 flex flex-wrap items-center justify-between gap-2 hover:bg-slate-50 transition-colors"
                        >
                            <span
                                ><strong>{{ b.bank_name }}</strong> ·
                                {{ cleanDisplayText(b.account_number_masked) }} ({{
                                    b.currency_code
                                }})</span
                            >
                            <div class="flex items-center gap-1.5">
                                <Badge>{{ b.verification_status }}</Badge>
                                <Button
                                    v-if="b.verification_status !== 'verified'"
                                    size="sm"
                                    variant="outline"
                                    @click="
                                        router.post(
                                            `/bank-accounts/${b.uuid}/verify`,
                                            { status: 'verified' },
                                        )
                                    "
                                    >Verify</Button
                                >
                                <Button
                                    size="sm"
                                    variant="outline"
                                    @click="openEditModal('bank', b)"
                                >Edit</Button>
                                <Button
                                    size="sm"
                                    variant="outline"
                                    class="text-red-600 border-red-200 hover:bg-red-50"
                                    @click="deleteBankAccount(b.uuid)"
                                >Delete</Button>
                            </div>
                        </div>

                        <div
                            v-if="bankHistory && bankHistory.length > 0"
                            class="border-t pt-2 space-y-1"
                        >
                            <p class="font-semibold text-slate-700">
                                Bank Change Audit History
                            </p>
                            <div
                                v-for="bh in bankHistory"
                                :key="bh.id"
                                class="px-3 py-1.5 rounded-md bg-amber-50/70 border border-amber-200/70 flex justify-between items-center gap-2 text-slate-700"
                            >
                                <span
                                    >{{ bh.action }}:
                                    {{ bh.old_masked_number ?? "None" }} →
                                    {{ bh.new_masked_number ?? "N/A" }}</span
                                >
                                <span class="font-mono text-slate-500">{{
                                    bh.created_at
                                }}</span>
                            </div>
                        </div>
                    </CardContent>
                </Card>

                <Card>
                    <CardHeader
                        ><CardTitle class="text-base"
                            >Split Payroll Payment Instructions</CardTitle
                        ></CardHeader
                    >
                    <CardContent class="space-y-3">
                        <form
                            class="space-y-2"
                            @submit.prevent="
                                splitForm.post(
                                    `/employees/${employment.uuid}/split-payments`,
                                )
                            "
                        >
                            <select
                                v-model="splitForm.employee_bank_account_id"
                                class="w-full rounded-md border border-slate-300 px-2 py-1.5 text-sm"
                                required
                            >
                                <option
                                    v-for="b in bankAccounts"
                                    :key="b.id"
                                    :value="b.id"
                                >
                                    {{ b.bank_name }} ({{ cleanDisplayText(b.account_number_masked) }})
                                </option>
                            </select>
                            <div class="grid grid-cols-2 gap-2">
                                <select
                                    v-model="splitForm.split_type"
                                    class="rounded-md border border-slate-300 px-2 py-1.5 text-sm"
                                >
                                    <option value="percentage">
                                        Percentage (%)
                                    </option>
                                    <option value="fixed_amount">
                                        Fixed Amount
                                    </option>
                                    <option value="remainder">Remainder</option>
                                </select>
                                <Input
                                    v-model="splitForm.split_value"
                                    type="number"
                                    step="0.01"
                                    required
                                />
                            </div>
                            <Button
                                type="submit"
                                size="sm"
                                :disabled="bankAccounts.length === 0"
                                >Add Split Rule</Button
                            >
                        </form>
                        <div class="border-t pt-2 space-y-1.5 text-xs">
                            <div
                                v-for="sp in splitInstructions"
                                :key="sp.id"
                                class="p-2 rounded bg-slate-50 border flex justify-between"
                            >
                                <span
                                    >{{ sp.bank_name }} ({{
                                        cleanDisplayText(sp.account_number_masked)
                                    }})</span
                                >
                                <Badge variant="secondary"
                                    >{{ sp.split_type }}:
                                    {{ sp.split_value }}</Badge
                                >
                            </div>
                        </div>
                    </CardContent>
                </Card>
            </div>

            <!-- Tab 6: Dynamic Custom Fields -->
            <div v-if="activeTab === 'custom'">
                <Card>
                    <CardHeader
                        ><CardTitle class="text-base"
                            >Country & Entity Custom Fields</CardTitle
                        ></CardHeader
                    >
                    <CardContent class="space-y-3">
                        <div
                            v-for="cf in customFields"
                            :key="cf.id"
                            class="max-w-md"
                        >
                            <Label>{{ cf.label }}</Label>
                            <Input
                                v-model="cfValues[cf.field_key] as string"
                                class="mt-1"
                            />
                        </div>
                        <Button
                            v-if="customFields.length > 0"
                            size="sm"
                            @click="saveCustomFields"
                            >Save Custom Attributes</Button
                        >
                        <p v-else class="text-sm text-slate-500">
                            No custom fields configured for employment records
                            yet.
                        </p>
                    </CardContent>
                </Card>
            </div>
        </div>
        <EmployeeSubRecordEditModal :open="editModalOpen" :kind="editModalKind" :employment-uuid="employment.uuid" :record="editModalRecord" :countries="countries" @close="editModalOpen = false" />
    </AppLayout>
</template>
