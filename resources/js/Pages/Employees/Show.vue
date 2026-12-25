<script setup lang="ts">
import { computed, ref, watch } from "vue";
import { router, useForm, usePage } from "@inertiajs/vue3";
import AppLayout from "@/Layouts/AppLayout.vue";
import { useDateTimeFormat } from "@/composables/useDateTimeFormat";
import EmployeeSubRecordEditModal, {
    type EditableRecordKind,
} from "@/Pages/Employees/EmployeeSubRecordEditModal.vue";
import EmployeeDocumentsTab from "@/Pages/Employees/EmployeeDocumentsTab.vue";
import EmployeeContractsTab from "@/Pages/Employees/EmployeeContractsTab.vue";
import EmployeeMobilityTab from "@/Pages/Employees/EmployeeMobilityTab.vue";
import EmployeePersonalTab from "@/Pages/Employees/EmployeePersonalTab.vue";
import EmployeeAvatarControl from "@/components/Employees/EmployeeAvatarControl.vue";
import GenderSelect, {
    type GenderOptionItem,
} from "@/components/Employees/GenderSelect.vue";
import { Button } from "@/components/ui/button";
import { Input } from "@/components/ui/input";
import { Label } from "@/components/ui/label";
import { Card, CardContent, CardHeader, CardTitle } from "@/components/ui/card";
import { Badge } from "@/components/ui/badge";

const editModalOpen = ref(false);
const editModalKind = ref<EditableRecordKind | null>(null);
const editModalRecord = ref<Record<string, any> | null>(null);
const openEditModal = (
    kind: EditableRecordKind,
    record: Record<string, any>,
): void => {
    editModalKind.value = kind;
    editModalRecord.value = record;
    editModalOpen.value = true;
};
const deleteBankAccount = (uuid: string): void => {
    if (!confirm("Delete this bank account permanently?")) return;
    router.delete(`/bank-accounts/${uuid}`, { preserveScroll: true });
};

const cleanDisplayText = (val: unknown): string =>
    String(val ?? "")
        .replace(/^s:\d+:"(.*)";$/s, "$1")
        .replace(/(\d+)\.0+$/, "$1");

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
            branch?: { name: string } | null;
            department?: { name: string } | null;
            job_position?: { title: string } | null;
        }>;
    };
    person: {
        first_name: string;
        middle_name?: string | null;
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

const inertiaPage = usePage();
const { formatDate, formatDateTime } = useDateTimeFormat();
const genderOptions = computed<GenderOptionItem[]>(() => {
    const list = ((inertiaPage.props as any)?.siteSettings?.gender_options ??
        []) as GenderOptionItem[];
    return Array.isArray(list) && list.length > 0
        ? list
        : [
              { code: "male", name: "Male" },
              { code: "female", name: "Female" },
              { code: "non_binary", name: "Non-Binary" },
              { code: "prefer_not_to_say", name: "Prefer Not to Say" },
          ];
});

const headerGenderLabel = computed(() => {
    const code = String(props.person.gender_code ?? "").trim();
    if (!code) return null;
    return genderOptions.value.find((o) => o.code === code)?.name ?? code;
});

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

const editingHeaderHireDate = ref(false);
const headerHireDateForm = useForm({
    hire_date: String(props.employment.hire_date ?? "").slice(0, 10),
    sync_initial_dates: true,
});

const submitHeaderHireDate = (): void => {
    headerHireDateForm.patch(`/employees/${props.employment.uuid}/hire-date`, {
        preserveScroll: true,
        onSuccess: () => {
            editingHeaderHireDate.value = false;
        },
    });
};

const editingHeaderName = ref(false);
const headerNameForm = useForm({
    first_name: String(props.person.first_name ?? ""),
    middle_name: String(props.person.middle_name ?? ""),
    last_name: String(props.person.last_name ?? ""),
    preferred_name: String(props.person.preferred_name ?? ""),
    sync_user_name: true,
});

watch(
    () => [props.person.first_name, props.person.middle_name, props.person.last_name, props.person.preferred_name],
    ([fn, mn, ln, pn]) => {
        headerNameForm.first_name = String(fn ?? "");
        headerNameForm.middle_name = String(mn ?? "");
        headerNameForm.last_name = String(ln ?? "");
        headerNameForm.preferred_name = String(pn ?? "");
    },
);

const submitHeaderName = (): void => {
    headerNameForm.patch(`/employees/${props.employment.uuid}/name`, {
        preserveScroll: true,
        onSuccess: () => {
            editingHeaderName.value = false;
        },
    });
};

const clearNameField = (field: "middle_name" | "last_name" | "preferred_name"): void => {
    if (!confirm(`Clear ${field.replace("_", " ")} from this employee record?`)) return;
    router.delete(`/employees/${props.employment.uuid}/name/${field}`, {
        preserveScroll: true,
    });
};

const deleteThisEmployee = (): void => {
    if (!confirm(`Archive / delete employee ${props.person.first_name} ${props.person.last_name ?? ""} (${props.employment.employee_number})?`)) {
        return;
    }
    router.delete(`/employees/${props.employment.uuid}`);
};

const editingHeaderGender = ref(false);
const headerGenderForm = useForm({
    gender_code: String(props.person.gender_code ?? ""),
});

const submitHeaderGender = (): void => {
    headerGenderForm.patch(`/employees/${props.employment.uuid}/gender`, {
        preserveScroll: true,
        onSuccess: () => {
            editingHeaderGender.value = false;
        },
    });
};

const deleteHeaderGender = (): void => {
    if (!confirm("Delete / clear gender from this employee record?")) return;
    router.delete(`/employees/${props.employment.uuid}/gender`, {
        preserveScroll: true,
        onSuccess: () => {
            editingHeaderGender.value = false;
        },
    });
};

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

watch(
    () => props.person.gender_code,
    (val) => {
        const clean = String(val ?? "");
        headerGenderForm.gender_code = clean;
        personalForm.gender_code = clean;
    },
);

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
    start_date: String(props.employment.hire_date ?? "").slice(0, 10),
    end_date: "",
    notice_period_days: 30,
});

watch(
    () => props.employment.hire_date,
    (newVal, oldVal) => {
        const cleanNew = String(newVal ?? "").slice(0, 10);
        const cleanOld = String(oldVal ?? "").slice(0, 10);
        headerHireDateForm.hire_date = cleanNew;
        if (!contractForm.start_date || contractForm.start_date === cleanOld) {
            contractForm.start_date = cleanNew;
        }
    },
);

const mgrForm = useForm({
    manager_employment_id: "",
    manager_type: "primary",
});

const bankQuery = ref("");
const bankDropdownOpen = ref(false);
const bankIsSearching = ref(false);

const selectedBank = computed(() => {
    const list = props.banks ?? [];
    return list.find((bk) => String(bk.id) === String(bankForm.bank_id)) ?? null;
});

const bankInputValue = computed(() => {
    if (bankIsSearching.value) {
        return bankQuery.value;
    }
    return selectedBank.value
        ? `${selectedBank.value.name} (${selectedBank.value.country_iso2})`
        : bankQuery.value;
});

const filteredBanks = computed(() => {
    const query = bankQuery.value.trim().toLowerCase();
    const list = props.banks ?? [];
    const matches = !query
        ? list
        : list.filter((bk) => {
            const hay = `${bk.name ?? ""} ${bk.code ?? ""} ${bk.country_iso2 ?? ""}`.toLowerCase();
            return hay.includes(query);
        });
    return matches.slice(0, 50);
});

const selectBank = (bk: { id: number; name: string; code?: string; country_iso2?: string }): void => {
    bankForm.bank_id = bk.id;
    bankQuery.value = `${bk.name} (${bk.country_iso2})`;
    bankIsSearching.value = false;
    bankDropdownOpen.value = false;
};

const onBankInputFocus = (): void => {
    bankIsSearching.value = true;
    bankQuery.value = "";
    bankDropdownOpen.value = true;
};

const onBankInput = (event: Event): void => {
    const target = event.target as HTMLInputElement | null;
    bankIsSearching.value = true;
    bankQuery.value = target?.value ?? "";
    bankDropdownOpen.value = true;
};

const clearBankQuery = (): void => {
    bankIsSearching.value = true;
    bankQuery.value = "";
    bankDropdownOpen.value = true;
};

const onBankInputBlur = (): void => {
    window.setTimeout(() => {
        bankDropdownOpen.value = false;
        bankIsSearching.value = false;
        bankQuery.value = "";
    }, 160);
};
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

const changeStatus = (): void => {
    router.post(`/employees/${props.employment.uuid}/status`, {
        status_code: statusCode.value,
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
    })),
);
</script>

<template>
    <AppLayout>
        <div class="space-y-6">
            <!-- Header with Profile Photo, Inline Hire Date Edit, Inline Gender Edit/Delete & Status Switcher -->
            <div
                class="flex flex-col md:flex-row md:items-center md:justify-between gap-4 bg-white p-5 rounded-lg border"
            >
                <div class="flex items-start sm:items-center gap-4">
                    <EmployeeAvatarControl
                        :employment-uuid="employment.uuid"
                        :first-name="person.first_name"
                        :last-name="person.last_name"
                        :has-photo="person.has_photo"
                    />
                    <div>
                        <div class="flex flex-wrap items-center gap-2">
                            <h1 class="text-2xl font-bold text-slate-900">
                                {{ person.first_name }}
                                <template v-if="person.middle_name"> {{ person.middle_name }}</template>
                                <template v-if="person.last_name"> {{ person.last_name }}</template>
                            </h1>
                            <Badge>{{ employment.status.name }}</Badge>
                            <Badge
                                v-if="person.preferred_name"
                                variant="outline"
                                class="text-[11px]"
                            >
                                Preferred: {{ person.preferred_name }}
                            </Badge>
                            <button
                                type="button"
                                class="inline-flex items-center px-2 py-0.5 text-[11px] font-medium rounded border border-slate-300 bg-slate-50 text-slate-700 hover:bg-slate-100 transition-colors"
                                @click="
                                    editingHeaderName = !editingHeaderName;
                                    if (editingHeaderName) {
                                        editingHeaderHireDate = false;
                                        editingHeaderGender = false;
                                    }
                                "
                            >
                                {{ editingHeaderName ? "Close" : "Edit Name" }}
                            </button>
                        </div>
                        <p
                            class="text-sm text-slate-500 mt-0.5 flex flex-wrap items-center gap-x-1.5 gap-y-1"
                        >
                            <span>
                                ID:
                                <span
                                    class="font-mono font-semibold text-slate-800"
                                    >{{ employment.employee_number }}</span
                                >
                                · {{ employment.legal_entity.legal_name }} ({{
                                    employment.legal_entity.code
                                }}) · TZ: {{ employment.work_timezone }} ·
                                Hired:
                                <span
                                    class="font-mono font-semibold text-slate-800"
                                    >{{
                                        formatDate(employment.hire_date)
                                    }}</span
                                >
                            </span>
                            <button
                                type="button"
                                class="inline-flex items-center px-2 py-0.5 text-[11px] font-medium rounded border border-slate-300 bg-slate-50 text-slate-700 hover:bg-slate-100 transition-colors"
                                @click="
                                    editingHeaderHireDate =
                                        !editingHeaderHireDate;
                                    if (editingHeaderHireDate)
                                        editingHeaderGender = false;
                                "
                            >
                                {{
                                    editingHeaderHireDate
                                        ? "Close"
                                        : "Edit Hire Date"
                                }}
                            </button>
                            <span>
                                · Gender:
                                <span class="font-semibold text-slate-800">{{
                                    headerGenderLabel ?? "Not Set"
                                }}</span>
                            </span>
                            <button
                                type="button"
                                class="inline-flex items-center px-2 py-0.5 text-[11px] font-medium rounded border border-slate-300 bg-slate-50 text-slate-700 hover:bg-slate-100 transition-colors"
                                @click="
                                    editingHeaderGender = !editingHeaderGender;
                                    if (editingHeaderGender)
                                        editingHeaderHireDate = false;
                                "
                            >
                                {{
                                    editingHeaderGender
                                        ? "Close"
                                        : headerGenderLabel
                                          ? "Edit Gender"
                                          : "Set Gender"
                                }}
                            </button>
                        </p>

                        <!-- Inline Admin Name Editor & Optional Field Clear -->
                        <form
                            v-if="editingHeaderName"
                            class="mt-2 p-3 rounded-lg border border-slate-200 bg-slate-50 space-y-2.5 text-xs"
                            @submit.prevent="submitHeaderName"
                        >
                            <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-2">
                                <div>
                                    <Label class="text-[11px] text-slate-600">First Name *</Label>
                                    <Input
                                        v-model="headerNameForm.first_name"
                                        class="mt-0.5 h-8 text-xs bg-white"
                                        required
                                    />
                                </div>
                                <div>
                                    <div class="flex items-center justify-between">
                                        <Label class="text-[11px] text-slate-600">Middle Name</Label>
                                        <button
                                            v-if="person.middle_name"
                                            type="button"
                                            class="text-[10px] text-red-600 hover:underline"
                                            @click="clearNameField('middle_name')"
                                        >
                                            Clear
                                        </button>
                                    </div>
                                    <Input
                                        v-model="headerNameForm.middle_name"
                                        placeholder="Optional"
                                        class="mt-0.5 h-8 text-xs bg-white"
                                    />
                                </div>
                                <div>
                                    <div class="flex items-center justify-between">
                                        <Label class="text-[11px] text-slate-600">Last Name</Label>
                                        <button
                                            v-if="person.last_name"
                                            type="button"
                                            class="text-[10px] text-red-600 hover:underline"
                                            @click="clearNameField('last_name')"
                                        >
                                            Clear
                                        </button>
                                    </div>
                                    <Input
                                        v-model="headerNameForm.last_name"
                                        placeholder="Optional"
                                        class="mt-0.5 h-8 text-xs bg-white"
                                    />
                                </div>
                                <div>
                                    <div class="flex items-center justify-between">
                                        <Label class="text-[11px] text-slate-600">Preferred Name</Label>
                                        <button
                                            v-if="person.preferred_name"
                                            type="button"
                                            class="text-[10px] text-red-600 hover:underline"
                                            @click="clearNameField('preferred_name')"
                                        >
                                            Clear
                                        </button>
                                    </div>
                                    <Input
                                        v-model="headerNameForm.preferred_name"
                                        placeholder="Optional"
                                        class="mt-0.5 h-8 text-xs bg-white"
                                    />
                                </div>
                            </div>
                            <div class="flex flex-wrap items-center justify-between gap-2">
                                <label class="inline-flex items-center gap-1.5 text-slate-700 cursor-pointer">
                                    <input v-model="headerNameForm.sync_user_name" type="checkbox" />
                                    <span>Also sync linked login account display name</span>
                                </label>
                                <div class="flex items-center gap-2">
                                    <Button
                                        type="submit"
                                        size="sm"
                                        class="h-8 text-xs"
                                        :disabled="headerNameForm.processing"
                                    >
                                        Save Name
                                    </Button>
                                    <Button
                                        type="button"
                                        size="sm"
                                        variant="outline"
                                        class="h-8 text-xs"
                                        @click="editingHeaderName = false"
                                    >
                                        Cancel
                                    </Button>
                                </div>
                            </div>
                            <p v-if="headerNameForm.errors.first_name" class="text-red-600">
                                {{ headerNameForm.errors.first_name }}
                            </p>
                        </form>

                        <!-- Inline Hire Date Editor -->
                        <form
                            v-if="editingHeaderHireDate"
                            class="mt-2 p-2.5 rounded-lg border border-slate-200 bg-slate-50 flex flex-wrap items-center gap-2 text-xs"
                            @submit.prevent="submitHeaderHireDate"
                        >
                            <Input
                                v-model="headerHireDateForm.hire_date"
                                type="date"
                                class="h-8 w-40 text-xs bg-white"
                                required
                            />
                            <label
                                class="inline-flex items-center gap-1.5 text-slate-700 cursor-pointer"
                            >
                                <input
                                    v-model="
                                        headerHireDateForm.sync_initial_dates
                                    "
                                    type="checkbox"
                                />
                                <span>Sync initial start dates</span>
                            </label>
                            <Button
                                type="submit"
                                size="sm"
                                class="h-8 text-xs"
                                :disabled="headerHireDateForm.processing"
                            >
                                Save
                            </Button>
                            <Button
                                type="button"
                                size="sm"
                                variant="outline"
                                class="h-8 text-xs"
                                @click="editingHeaderHireDate = false"
                            >
                                Cancel
                            </Button>
                            <span
                                v-if="headerHireDateForm.errors.hire_date"
                                class="w-full text-red-600"
                            >
                                {{ headerHireDateForm.errors.hire_date }}
                            </span>
                        </form>

                        <!-- Inline Gender Editor + Delete -->
                        <form
                            v-if="editingHeaderGender"
                            class="mt-2 p-2.5 rounded-lg border border-slate-200 bg-slate-50 flex flex-wrap items-center gap-2 text-xs"
                            @submit.prevent="submitHeaderGender"
                        >
                            <GenderSelect
                                v-model="headerGenderForm.gender_code"
                                select-class="h-8 w-48 rounded-md border border-slate-300 px-2 text-xs bg-white"
                            />
                            <Button
                                type="submit"
                                size="sm"
                                class="h-8 text-xs"
                                :disabled="headerGenderForm.processing"
                            >
                                Save
                            </Button>
                            <button
                                v-if="headerGenderLabel"
                                type="button"
                                class="h-8 px-2.5 text-xs font-medium rounded-md border border-red-200 bg-white text-red-600 hover:bg-red-50"
                                @click="deleteHeaderGender"
                            >
                                Delete
                            </button>
                            <Button
                                type="button"
                                size="sm"
                                variant="outline"
                                class="h-8 text-xs"
                                @click="editingHeaderGender = false"
                            >
                                Cancel
                            </Button>
                            <span
                                v-if="headerGenderForm.errors.gender_code"
                                class="w-full text-red-600"
                            >
                                {{ headerGenderForm.errors.gender_code }}
                            </span>
                        </form>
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
                        size="sm"
                        variant="outline"
                        class="text-red-600 border-red-200 hover:bg-red-50"
                        @click="deleteThisEmployee"
                        >Delete Employee</Button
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
                    >Personal, Contacts, Emergency, Dependents & References</Button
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

            <!-- Tab 1: Overview, Hire Date & Paginated Mobility History -->
            <EmployeeMobilityTab
                v-if="activeTab === 'overview'"
                :employment-uuid="employment.uuid"
                :hire-date="employment.hire_date"
                :assignments="employment.assignments"
                :branches="branches"
                :departments="departments"
                :job-positions="jobPositions"
                :transfer-form="transferForm"
            />

            <!-- Tab 2: Personal Bio, Gender, Paginated Contacts/Addresses & Emergency/Dependents -->
            <EmployeePersonalTab
                v-if="activeTab === 'personal'"
                :employment-uuid="employment.uuid"
                :person="person"
                :personal-form="personalForm"
                :contact-form="contactForm"
                :address-form="addressForm"
                :ec-form="ecForm"
                :dep-form="depForm"
                :contacts="contacts"
                :addresses="addresses"
                :emergency-contacts="emergencyContacts"
                :dependents="dependents"
                :countries="countries"
                @edit-sub-record="openEditModal"
            />

            <!-- Tab 3: Personal Documents & Expiry Tracking -->
            <EmployeeDocumentsTab
                v-if="activeTab === 'documents'"
                :employment-uuid="employment.uuid"
                :documents="documents"
                :doc-types="documentTypes"
                :doc-form="docForm"
            />

            <!-- Tab 4: Contracts & Managers -->
            <EmployeeContractsTab
                v-if="activeTab === 'contracts'"
                :employment-uuid="employment.uuid"
                :contracts="contracts"
                :managers="managers"
                :contract-form="contractForm"
                :mgr-form="mgrForm"
                :manager-select-options="managerSelectOptions"
                :available-managers="availableManagers"
            />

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
                            <div class="grid grid-cols-1 sm:grid-cols-3 gap-1.5">
                                <div class="relative">
                                    <div class="flex items-center rounded-md border border-slate-300 bg-white focus-within:ring-1 focus-within:ring-slate-500">
                                        <input
                                            :value="bankInputValue"
                                            type="text"
                                            autocomplete="off"
                                            placeholder="Type to search bank..."
                                            aria-label="Search bank"
                                            class="w-full rounded-l-md bg-transparent px-2 py-1.5 text-xs focus:outline-none"
                                            @focus="onBankInputFocus"
                                            @input="onBankInput"
                                            @blur="onBankInputBlur"
                                        />
                                        <button
                                            v-if="bankIsSearching || bankQuery"
                                            type="button"
                                            class="px-2 py-1 text-xs text-slate-500 hover:text-slate-800"
                                            title="Clear search"
                                            @mousedown.prevent="clearBankQuery"
                                        >
                                            ×
                                        </button>
                                    </div>
                                    <input type="hidden" :value="bankForm.bank_id" required />
                                    <div
                                        v-if="bankDropdownOpen"
                                        class="absolute z-30 mt-1 max-h-56 w-full overflow-y-auto rounded-md border border-slate-300 bg-white shadow-lg"
                                    >
                                        <button
                                            v-for="bk in filteredBanks"
                                            :key="bk.id"
                                            type="button"
                                            class="flex w-full items-center justify-between px-2.5 py-1.5 text-left text-xs hover:bg-slate-100"
                                            :class="String(bk.id) === String(bankForm.bank_id) ? 'bg-slate-50 font-medium' : ''"
                                            @mousedown.prevent="selectBank(bk)"
                                        >
                                            <span class="truncate">{{ bk.name }}</span>
                                            <span class="ml-2 shrink-0 text-[11px] text-slate-500">{{ bk.country_iso2 }}</span>
                                        </button>
                                        <div
                                            v-if="filteredBanks.length === 0"
                                            class="px-2.5 py-2 text-xs text-slate-500"
                                        >
                                            No matching banks found.
                                        </div>
                                    </div>
                                </div>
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
                            <div class="grid grid-cols-1 sm:grid-cols-2 gap-1.5">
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
                            <div class="grid grid-cols-1 sm:grid-cols-3 gap-1.5">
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
                                {{
                                    cleanDisplayText(b.account_number_masked)
                                }}
                                ({{ b.currency_code }})</span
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
                                    >Edit</Button
                                >
                                <Button
                                    size="sm"
                                    variant="outline"
                                    class="text-red-600 border-red-200 hover:bg-red-50"
                                    @click="deleteBankAccount(b.uuid)"
                                    >Delete</Button
                                >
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
                                <span class="font-mono text-slate-500">{{ formatDateTime(bh.created_at) }}</span>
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
                                    {{ b.bank_name }} ({{
                                        cleanDisplayText(
                                            b.account_number_masked,
                                        )
                                    }})
                                </option>
                            </select>
                            <div class="grid grid-cols-1 sm:grid-cols-2 gap-2">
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
                                        cleanDisplayText(
                                            sp.account_number_masked,
                                        )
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
        <EmployeeSubRecordEditModal
            :open="editModalOpen"
            :kind="editModalKind"
            :employment-uuid="employment.uuid"
            :record="editModalRecord"
            :countries="countries"
            @close="editModalOpen = false"
        />
    </AppLayout>
</template>
