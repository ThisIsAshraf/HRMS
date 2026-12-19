<script setup lang="ts">
import { computed, ref, watch } from "vue";
import { Link, useForm } from "@inertiajs/vue3";
import {
    ArrowLeft,
    Plus,
    Trash2,
    FileCheck2,
    ShieldCheck,
    Landmark,
} from "@lucide/vue";
import AppLayout from "@/Layouts/AppLayout.vue";
import FileDropzone from "@/components/FileDropzone.vue";
import SearchableSelect, { type SelectOption } from "@/components/SearchableSelect.vue";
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

interface OnboardingDocItem {
    document_type_id: number | string;
    title: string;
    document_number: string;
    expiry_date: string;
    file: File | null;
}

const props = defineProps<{
    nextEmployeeNumbers?: Record<string, string>;
    legalEntities: Array<{
        id: number;
        code: string;
        legal_name: string;
        company_name?: string;
    }>;
    branches: Array<{ id: number; legal_entity_id: number; name: string }>;
    departments: Array<{
        id: number;
        legal_entity_id: number;
        name: string;
        company_name?: string;
        company_type?: string;
    }>;
    jobPositions: Array<{ id: number; legal_entity_id: number; title: string }>;
    employmentTypes: Array<{ id: number; name: string }>;
    documentTypes?: Array<{
        id: number;
        code: string;
        name: string;
        has_expiry: boolean;
    }>;
    countries: Array<{ id: number; name: string }>;
    availableManagers: Array<{
        id: number;
        employee_number: string;
        first_name: string;
        last_name: string | null;
    }>;
    existingPersons: Array<{
        id: number;
        first_name: string;
        last_name: string | null;
    }>;
}>();

const defaultResumeTypeId =
    props.documentTypes?.find(
        (d) =>
            d.code.toLowerCase().includes("cv") ||
            d.code.toLowerCase().includes("resume"),
    )?.id ??
    props.documentTypes?.[0]?.id ??
    "";

const defaultIdTypeId =
    props.documentTypes?.find(
        (d) =>
            d.code.toLowerCase().includes("passport") ||
            d.code.toLowerCase().includes("nid"),
    )?.id ??
    props.documentTypes?.[1]?.id ??
    defaultResumeTypeId;

const manualEmpNumberEdited = ref(false);
const managerDropdownOpen = ref(false);
const positionSearch = ref("");
const useCustomPosition = ref(false);
const managerSearch = ref("");
const initialEntityId = props.legalEntities[0]?.id ?? "";

const form = useForm<{
    person_id: number | string;
    first_name: string;
    last_name: string;
    preferred_name: string;
    date_of_birth: string;
    gender_code: string;
    marital_status: string;
    blood_group: string;
    personal_email: string;
    work_email: string;
    personal_phone: string;
    identifier_value: string;
    tax_id: string;
    address_country_id: number | string;
    address_line_1: string;
    postal_code: string;
    bank_name: string;
    bank_account: string;
    bank_swift_address: string;
    bank_routing_code: string;
    bank_street_address: string;
    emergency_name: string;
    emergency_relationship: string;
    emergency_phone: string;
    dependent_name: string;
    dependent_relationship: string;
    legal_entity_id: number | string;
    employee_number: string;
    employment_type_id: number | string;
    branch_id: number | string;
    department_id: number | string;
    job_position_id: number | string;
    custom_position_title: string;
    manager_employment_id: number | string;
    manager_employment_ids: number[];
    hire_date: string;
    probation_days: number;
    create_user_account: boolean;
    is_manager: boolean;
    redirect_to_offer_letter: boolean;
    photo: File | null;
    documents: OnboardingDocItem[];
}>({
    person_id: "",
    first_name: "",
    last_name: "",
    preferred_name: "",
    date_of_birth: "",
    gender_code: "",
    marital_status: "",
    blood_group: "",
    personal_email: "",
    work_email: "",
    personal_phone: "",
    identifier_value: "",
    tax_id: "",
    address_country_id: props.countries[0]?.id ?? "",
    address_line_1: "",
    postal_code: "",
    bank_name: "",
    bank_account: "",
    bank_swift_address: "",
    bank_routing_code: "",
    bank_street_address: "",
    emergency_name: "",
    emergency_relationship: "Spouse",
    emergency_phone: "",
    dependent_name: "",
    dependent_relationship: "Child",
    legal_entity_id: initialEntityId,
    employee_number:
        (initialEntityId
            ? props.nextEmployeeNumbers?.[`entity_${initialEntityId}`]
            : undefined) ??
        props.nextEmployeeNumbers?.default ??
        "",
    employment_type_id: props.employmentTypes[0]?.id ?? "",
    branch_id: "",
    department_id: "",
    job_position_id: "",
    custom_position_title: "",
    manager_employment_id: "",
    manager_employment_ids: [],
    hire_date: new Date().toISOString().slice(0, 10),
    probation_days: 90,
    create_user_account: true,
    is_manager: false,
    redirect_to_offer_letter: true,
    photo: null,
    documents: [
        {
            document_type_id: defaultResumeTypeId,
            title: "Curriculum Vitae / Resume",
            document_number: "",
            expiry_date: "",
            file: null,
        },
        {
            document_type_id: defaultIdTypeId,
            title: "National ID / Passport",
            document_number: "",
            expiry_date: "",
            file: null,
        },
    ],
});

watch(
    [() => form.legal_entity_id, () => form.department_id],
    ([entityId, deptId]) => {
        if (manualEmpNumberEdited.value) {
            return;
        }
        if (deptId && props.nextEmployeeNumbers?.[String(deptId)]) {
            form.employee_number = props.nextEmployeeNumbers[String(deptId)];
            return;
        }
        if (entityId && props.nextEmployeeNumbers?.[`entity_${entityId}`]) {
            form.employee_number =
                props.nextEmployeeNumbers[`entity_${entityId}`];
            return;
        }
        form.employee_number = props.nextEmployeeNumbers?.default ?? "";
    },
);

const previewLoginEmail = computed(() =>
    (
        form.work_email ||
        form.personal_email ||
        "office.email@noorstaffing.com"
    ).trim(),
);
const previewDefaultPassword = computed(() =>
    form.is_manager ? "654321" : "123456",
);

const addDocumentSlot = (): void => {
    form.documents.push({
        document_type_id: props.documentTypes?.[0]?.id ?? "",
        title: "",
        document_number: "",
        expiry_date: "",
        file: null,
    });
};

const removeDocumentSlot = (idx: number): void => {
    form.documents.splice(idx, 1);
};

const filteredBranches = computed(() =>
    props.branches.filter(
        (b) => b.legal_entity_id === Number(form.legal_entity_id),
    ),
);

const filteredDepts = computed(() => {
    const seenNames = new Set<string>();
    return props.departments.filter((d) => {
        const matchesEntity =
            d.legal_entity_id === Number(form.legal_entity_id);
        const isGlobalHq = d.company_type === "parent";
        if (!matchesEntity && !isGlobalHq) {
            return false;
        }
        const dedupeKey = `${d.company_type ?? ""}:${d.name.toLowerCase()}`;
        if (seenNames.has(dedupeKey)) {
            return false;
        }
        seenNames.add(dedupeKey);
        return true;
    });
});

const filteredPositions = computed(() => {
    const entityId = Number(form.legal_entity_id);
    const scoped = props.jobPositions.filter(
        (pos) => pos.legal_entity_id === entityId,
    );
    const source = scoped.length > 0 ? scoped : props.jobPositions;
    const q = positionSearch.value.trim().toLowerCase();
    const seen = new Set<string>();
    return source.filter((pos) => {
        const title = (pos.title || "").trim();
        const key = title.toLowerCase();
        if (!key || seen.has(key)) return false;
        seen.add(key);
        return !q || key.includes(q);
    });
});

const positionOptions = computed<SelectOption[]>(() => {
    const entityId = Number(form.legal_entity_id);
    const scoped = props.jobPositions.filter(
        (p) => p.legal_entity_id === entityId,
    );
    const source = scoped.length > 0 ? scoped : props.jobPositions;
    const seen = new Set<string>();
    const options: SelectOption[] = [];

    for (const pos of source) {
        const title = (pos.title || "").trim();
        const key = title.toLowerCase();
        if (!key || seen.has(key)) continue;
        seen.add(key);
        options.push({
            value: pos.id,
            label: title,
        });
    }

    return options;
});

const managerOptions = computed<SelectOption[]>(() =>
    (props.availableManagers || []).map((m) => ({
        value: m.id,
        label: `${m.employee_number} - ${m.first_name} ${m.last_name ?? ""}`.trim(),
    })),
);

watch(
    () => form.manager_employment_ids,
    (ids) => {
        form.manager_employment_id = ids[0] ?? "";
    },
    { deep: true },
);
const filteredManagers = computed(() => {
    const q = managerSearch.value.trim().toLowerCase();
    const base = props.availableManagers || [];
    if (!q) return base;
    return base.filter((m) => {
        const text = `${m.employee_number} ${m.first_name} ${m.last_name ?? ""}`.toLowerCase();
        return text.includes(q);
    });
});

const selectedManagers = computed(() =>
    (props.availableManagers || []).filter((m) =>
        form.manager_employment_ids.includes(Number(m.id)),
    ),
);

const toggleManagerSelection = (id: number): void => {
    const numId = Number(id);
    const idx = form.manager_employment_ids.indexOf(numId);
    if (idx >= 0) {
        form.manager_employment_ids.splice(idx, 1);
    } else {
        form.manager_employment_ids.push(numId);
    }
    form.manager_employment_id = form.manager_employment_ids[0] ?? "";
};

const selectedManagerLabel = computed(() => {
    if (!form.manager_employment_ids.length) return "Select managers (None)";
    return selectedManagers.value
        .map((m) => `${m.employee_number} - ${m.first_name}`)
        .join(", ");
});

const submit = (): void => {
    form.post("/employees", { forceFormData: true });
};
</script>

<template>
    <AppLayout>
        <form class="space-y-6" @submit.prevent="submit">
            <div class="flex flex-wrap items-center justify-between gap-3">
                <div>
                    <h1
                        class="text-2xl font-bold tracking-tight text-slate-900"
                    >
                        Hire / Onboard Employee or Manager (Full 360° Record)
                    </h1>
                    <p class="text-sm text-slate-500">
                        Creates global identity, office/personal emails,
                        dashboard login credentials, payroll bank details &amp;
                        Tax ID, profile photo, and Resume/CV vault.
                    </p>
                </div>
                <div class="flex items-center gap-2">
                    <Link href="/employees">
                        <Button type="button" variant="outline" size="sm">
                            <ArrowLeft class="w-4 h-4 mr-1.5" />
                            Back to Directory
                        </Button>
                    </Link>
                    <Button type="submit" size="sm" :disabled="form.processing"
                        >Complete Full 360° Onboarding</Button
                    >
                </div>
            </div>

            <div class="grid grid-cols-1 xl:grid-cols-2 gap-5">
                <!-- Card 1: Global Person Identity & Bio -->
                <Card>
                    <CardHeader>
                        <CardTitle class="text-base"
                            >1. Global Person Identity, Photo &amp;
                            Bio</CardTitle
                        >
                        <CardDescription
                            >Work / Office Email becomes the dashboard login
                            username; Personal Email receives the Offer Letter
                            &amp; E-Sign link.</CardDescription
                        >
                    </CardHeader>
                    <CardContent class="space-y-3 text-sm">
                        <div>
                            <Label>Link to Existing Person (Optional)</Label>
                            <select
                                v-model="form.person_id"
                                class="mt-1 w-full rounded-md border border-slate-300 px-3 py-2 text-sm"
                            >
                                <option value="">
                                    -- Create New Person Identity --
                                </option>
                                <option
                                    v-for="p in existingPersons"
                                    :key="p.id"
                                    :value="p.id"
                                >
                                    {{ p.first_name }} {{ p.last_name }}
                                </option>
                            </select>
                        </div>

                        <div class="grid grid-cols-1 sm:grid-cols-2 2xl:grid-cols-3 gap-3">
                            <div>
                                <Label>First Name *</Label
                                ><Input
                                    v-model="form.first_name"
                                    :required="!form.person_id"
                                />
                            </div>
                            <div>
                                <Label>Last Name</Label
                                ><Input v-model="form.last_name" />
                            </div>
                            <div>
                                <Label>Preferred Name</Label
                                ><Input v-model="form.preferred_name" />
                            </div>
                        </div>

                        <div class="grid grid-cols-1 sm:grid-cols-2 2xl:grid-cols-4 gap-3">
                            <div>
                                <Label>Date of Birth</Label
                                ><Input
                                    v-model="form.date_of_birth"
                                    type="date"
                                />
                            </div>
                            <div>
                                <Label>Gender</Label>
                                <select
                                    v-model="form.gender_code"
                                    class="mt-1 w-full rounded-md border border-slate-300 px-2 py-2 text-xs"
                                >
                                    <option value="">Select</option>
                                    <option value="male">Male</option>
                                    <option value="female">Female</option>
                                    <option value="non_binary">
                                        Non-Binary
                                    </option>
                                </select>
                            </div>
                            <div>
                                <Label>Marital Status</Label>
                                <select
                                    v-model="form.marital_status"
                                    class="mt-1 w-full rounded-md border border-slate-300 px-2 py-2 text-xs"
                                >
                                    <option value="">Select</option>
                                    <option value="single">Single</option>
                                    <option value="married">Married</option>
                                </select>
                            </div>
                            <div>
                                <Label>Blood Group</Label
                                ><Input
                                    v-model="form.blood_group"
                                    placeholder="O+"
                                />
                            </div>
                        </div>

                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                            <div>
                                <Label
                                    >Personal Email (For Offer Letter &amp;
                                    E-Sign) *</Label
                                >
                                <Input
                                    v-model="form.personal_email"
                                    type="email"
                                    placeholder="personal@gmail.com"
                                    :required="!form.work_email"
                                />
                            </div>
                            <div>
                                <Label
                                    >Office / Work Email (Dashboard Login
                                    Username)</Label
                                >
                                <Input
                                    v-model="form.work_email"
                                    type="email"
                                    placeholder="name@noorstaffing.com"
                                />
                            </div>
                        </div>

                        <div class="grid grid-cols-1 sm:grid-cols-2 2xl:grid-cols-3 gap-3">
                            <div>
                                <Label>Mobile Phone</Label
                                ><Input
                                    v-model="form.personal_phone"
                                    placeholder="+1 555 0199"
                                />
                            </div>
                            <div>
                                <Label>Gov ID (NID / SSN)</Label
                                ><Input
                                    v-model="form.identifier_value"
                                    placeholder="NID / SSN / Passport"
                                />
                            </div>
                            <div>
                                <Label>Tax ID / TIN</Label
                                ><Input
                                    v-model="form.tax_id"
                                    placeholder="Tax ID / TIN / EIN"
                                />
                            </div>
                        </div>

                        <div class="pt-1">
                            <Label class="mb-1.5 block"
                                >Profile Photograph (Optional)</Label
                            >
                            <FileDropzone
                                v-model="form.photo"
                                accept="image/png,image/jpeg,image/webp"
                                label="Upload Employee Headshot / Avatar"
                                hint="PNG, JPG, or WebP · Live preview shown automatically"
                                compact
                            />
                        </div>
                    </CardContent>
                </Card>

                <!-- Card 2: Legal Entity Employment, Manager Role & Dashboard Login -->
                <Card>
                    <CardHeader>
                        <CardTitle class="text-base"
                            >2. Company, Legal Entity, Role &amp; Portal
                            Access</CardTitle
                        >
                        <CardDescription
                            >Global HQ departments are available across all
                            countries and subsidiaries
                            automatically.</CardDescription
                        >
                    </CardHeader>
                    <CardContent class="space-y-3 text-sm">
                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                            <div>
                                <Label>Company &amp; Legal Entity *</Label>
                                <select
                                    v-model="form.legal_entity_id"
                                    class="mt-1 w-full rounded-md border border-slate-300 px-3 py-2 text-sm"
                                    required
                                >
                                    <option
                                        v-for="le in legalEntities"
                                        :key="le.id"
                                        :value="le.id"
                                    >
                                        {{
                                            le.company_name
                                                ? `${le.company_name} · `
                                                : ""
                                        }}{{ le.code }} - {{ le.legal_name }}
                                    </option>
                                </select>
                            </div>
                            <div>
                                <Label>Employee Number (Auto-Sequence)</Label>
                                <Input
                                    v-model="form.employee_number"
                                    placeholder="Auto-generated"
                                    class="font-mono"
                                    @input="manualEmpNumberEdited = true"
                                />
                            </div>
                        </div>

                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                            <div>
                                <Label>Branch *</Label>
                                <select
                                    v-model="form.branch_id"
                                    class="mt-1 w-full rounded-md border border-slate-300 px-3 py-2 text-sm"
                                    required
                                >
                                    <option value="">Select Branch</option>
                                    <option
                                        v-for="b in filteredBranches"
                                        :key="b.id"
                                        :value="b.id"
                                    >
                                        {{ b.name }}
                                    </option>
                                </select>
                            </div>
                            <div>
                                <Label>Department (Entity + Global HQ) *</Label>
                                <select
                                    v-model="form.department_id"
                                    class="mt-1 w-full rounded-md border border-slate-300 px-3 py-2 text-sm"
                                    required
                                >
                                    <option value="">Select Department</option>
                                    <option
                                        v-for="d in filteredDepts"
                                        :key="d.id"
                                        :value="d.id"
                                    >
                                        {{
                                            d.company_type === "parent"
                                                ? "[Global HQ]"
                                                : (d.company_name ?? "")
                                        }}
                                        · {{ d.name }}
                                    </option>
                                </select>
                            </div>
                        </div>

                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                            <div>
                                <div class="flex items-center justify-between gap-2">
                                    <Label>Job Position *</Label>
                                    <label class="inline-flex items-center gap-1 text-[11px] font-medium text-sky-700 cursor-pointer">
                                        <input
                                            type="checkbox"
                                            v-model="useCustomPosition"
                                            @change="if (useCustomPosition) form.job_position_id = ''; else form.custom_position_title = '';"
                                        />
                                        Custom Position
                                    </label>
                                </div>
                                <Input
                                    v-if="useCustomPosition"
                                    v-model="form.custom_position_title"
                                    placeholder="Enter custom job title"
                                    class="mt-1"
                                    required
                                />
                                <SearchableSelect
                                    v-else
                                    class="mt-1"
                                    :model-value="form.job_position_id"
                                    :options="positionOptions"
                                    placeholder="Select Position"
                                    search-placeholder="Search job position..."
                                    empty-text="No matching position"
                                    @update:model-value="(val) => { form.job_position_id = Array.isArray(val) ? (val[0] ?? '') : val; }"
                                />
                            </div>
                            <div>
                                <Label>Employment Type *</Label>
                                <select
                                    v-model="form.employment_type_id"
                                    class="mt-1 w-full rounded-md border border-slate-300 px-3 py-2 text-sm"
                                    required
                                >
                                    <option
                                        v-for="et in employmentTypes"
                                        :key="et.id"
                                        :value="et.id"
                                    >
                                        {{ et.name }}
                                    </option>
                                </select>
                            </div>
                        </div>

                        <div class="grid grid-cols-1 sm:grid-cols-2 2xl:grid-cols-3 gap-3">
                            <div>
                                <Label>Hire Date *</Label
                                ><Input
                                    v-model="form.hire_date"
                                    type="date"
                                    required
                                />
                            </div>
                            <div>
                                <Label>Probation (Days)</Label
                                ><Input
                                    v-model="form.probation_days"
                                    type="number"
                                    min="0"
                                />
                            </div>
                            <div>
                                <Label>Reports To (Managers)</Label>
                                <SearchableSelect
                                    class="mt-1"
                                    multiple
                                    v-model="form.manager_employment_ids"
                                    :options="managerOptions"
                                    placeholder="Select managers (None)..."
                                    search-placeholder="Search manager by ID or name..."
                                    empty-text="No matching manager"
                                />
                            </div>
                        </div>

                        <!-- Manager Portal & Auto Dashboard Login Box -->
                        <div
                            class="rounded-lg border border-emerald-200 bg-emerald-50/70 p-3 space-y-2 text-xs"
                        >
                            <div
                                class="flex flex-wrap items-center justify-between gap-2"
                            >
                                <label
                                    class="inline-flex items-center gap-2 font-semibold text-emerald-950 cursor-pointer"
                                >
                                    <input
                                        v-model="form.create_user_account"
                                        type="checkbox"
                                    />
                                    <ShieldCheck
                                        class="w-4 h-4 text-emerald-700"
                                    />
                                    <span
                                        >Auto-create Dashboard Login
                                        Account</span
                                    >
                                </label>
                                <label
                                    class="inline-flex items-center gap-2 font-bold text-slate-900 cursor-pointer bg-white px-2.5 py-1 rounded border border-emerald-300"
                                >
                                    <input
                                        v-model="form.is_manager"
                                        type="checkbox"
                                    />
                                    <span
                                        >Onboard as Manager (Manager Portal
                                        Access)</span
                                    >
                                </label>
                            </div>
                            <p
                                v-if="form.create_user_account"
                                class="text-emerald-900 font-mono"
                            >
                                Login Username:
                                <strong>{{ previewLoginEmail }}</strong> ·
                                Default Password:
                                <strong>{{ previewDefaultPassword }}</strong>
                                <span
                                    class="font-sans text-emerald-800 block mt-0.5"
                                    >(Employee/Manager can change their password
                                    anytime inside
                                    <strong
                                        >My ESS → Security &amp;
                                        Password</strong
                                    >
                                    after logging in.)</span
                                >
                            </p>
                        </div>

                        <div
                            class="rounded-lg border border-sky-200 bg-sky-50/70 p-3"
                        >
                            <label
                                class="flex items-start gap-2.5 text-xs font-medium text-sky-950 cursor-pointer"
                            >
                                <input
                                    v-model="form.redirect_to_offer_letter"
                                    type="checkbox"
                                    class="mt-0.5"
                                />
                                <span>
                                    <strong
                                        >Open Offer Letter &amp; E-Sign
                                        Generator immediately after
                                        saving</strong
                                    ><br />
                                    <span class="text-sky-800"
                                        >Automatically pre-fills this employee's
                                        Name, Personal Email, Phone, Address
                                        &amp; Position so you can send the
                                        4-page Offer Letter for digital
                                        signature right away.</span
                                    >
                                </span>
                            </label>
                        </div>
                    </CardContent>
                </Card>

                <!-- Card 3: Home Address -->
                <Card>
                    <CardHeader
                        ><CardTitle class="text-base"
                            >3. Residential Address (Used on Offer
                            Letter)</CardTitle
                        ></CardHeader
                    >
                    <CardContent class="space-y-3 text-sm">
                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                            <div>
                                <Label>Country</Label>
                                <select
                                    v-model="form.address_country_id"
                                    class="mt-1 w-full rounded-md border border-slate-300 px-2 py-2 text-xs"
                                >
                                    <option
                                        v-for="c in countries"
                                        :key="c.id"
                                        :value="c.id"
                                    >
                                        {{ c.name }}
                                    </option>
                                </select>
                            </div>
                            <div>
                                <Label>Postal / ZIP Code</Label
                                ><Input
                                    v-model="form.postal_code"
                                    placeholder="10001 / 1230"
                                />
                            </div>
                        </div>
                        <div>
                            <Label>Street Address</Label
                            ><Input
                                v-model="form.address_line_1"
                                placeholder="Street, City, Region"
                            />
                        </div>
                    </CardContent>
                </Card>

                <!-- Card 4: Emergency Contact & Dependent -->
                <Card>
                    <CardHeader
                        ><CardTitle class="text-base"
                            >4. Emergency Contact &amp; Dependent
                            (Optional)</CardTitle
                        ></CardHeader
                    >
                    <CardContent class="space-y-3 text-sm">
                        <div class="grid grid-cols-1 sm:grid-cols-2 2xl:grid-cols-3 gap-3">
                            <div>
                                <Label>Emergency Contact</Label
                                ><Input
                                    v-model="form.emergency_name"
                                    placeholder="Full Name"
                                />
                            </div>
                            <div>
                                <Label>Relationship</Label
                                ><Input v-model="form.emergency_relationship" />
                            </div>
                            <div>
                                <Label>Emergency Phone</Label
                                ><Input v-model="form.emergency_phone" />
                            </div>
                        </div>
                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                            <div>
                                <Label>Dependent Name</Label
                                ><Input
                                    v-model="form.dependent_name"
                                    placeholder="Spouse / Child Name"
                                />
                            </div>
                            <div>
                                <Label>Dependent Relation</Label
                                ><Input v-model="form.dependent_relationship" />
                            </div>
                        </div>
                    </CardContent>
                </Card>
            </div>

            <!-- Card 5: Direct Deposit / Payroll Banking Details -->
            <Card>
                <CardHeader>
                    <CardTitle class="text-base flex items-center gap-2">
                        <Landmark class="w-4 h-4 text-sky-700" />
                        5. Direct Deposit &amp; Payroll Banking Details
                        (Encrypted Vault)
                    </CardTitle>
                    <CardDescription
                        >Capture primary bank account, SWIFT/BIC code, routing
                        number, and branch street address for payroll
                        disbursement.</CardDescription
                    >
                </CardHeader>
                <CardContent class="space-y-3 text-sm">
                    <div class="grid grid-cols-1 sm:grid-cols-4 gap-3">
                        <div>
                            <Label>Bank Name</Label>
                            <Input
                                v-model="form.bank_name"
                                placeholder="e.g. JPMorgan Chase / BRAC Bank"
                            />
                        </div>
                        <div>
                            <Label>Bank Account Number (Encrypted)</Label>
                            <Input
                                v-model="form.bank_account"
                                placeholder="Account / IBAN Number"
                                class="font-mono"
                            />
                        </div>
                        <div>
                            <Label>Bank SWIFT / BIC Address</Label>
                            <Input
                                v-model="form.bank_swift_address"
                                placeholder="e.g. CHASUS33 / BRAKBDDH"
                                class="font-mono uppercase"
                            />
                        </div>
                        <div>
                            <Label>Bank Routing Code</Label>
                            <Input
                                v-model="form.bank_routing_code"
                                placeholder="ABA / Routing # (e.g. 021000021)"
                                class="font-mono"
                            />
                        </div>
                    </div>
                    <div>
                        <Label>Bank Street Address</Label>
                        <Input
                            v-model="form.bank_street_address"
                            placeholder="Branch Street Address, City, Postal Code"
                        />
                    </div>
                </CardContent>
            </Card>

            <!-- Card 6: Full-Width Resume / CV & Onboarding Document Vault -->
            <Card>
                <CardHeader
                    class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-2"
                >
                    <div>
                        <CardTitle class="text-base flex items-center gap-2">
                            <FileCheck2 class="w-4 h-4 text-emerald-600" />
                            6. Resume / CV &amp; Onboarding Documents (Encrypted
                            Vault Upload)
                        </CardTitle>
                        <CardDescription
                            >Attach the candidate's Resume / CV, National ID /
                            Passport, Offer Letter, Degree Certificates, or Work
                            Visa directly into their encrypted 360°
                            vault.</CardDescription
                        >
                    </div>
                    <Button
                        type="button"
                        size="sm"
                        variant="outline"
                        @click="addDocumentSlot"
                    >
                        <Plus class="w-4 h-4 mr-1.5" />
                        Add Another Document
                    </Button>
                </CardHeader>
                <CardContent class="space-y-4 text-xs">
                    <div
                        v-for="(doc, idx) in form.documents"
                        :key="idx"
                        class="rounded-xl border border-slate-200 bg-slate-50/60 p-4 space-y-3"
                    >
                        <div class="flex items-center justify-between">
                            <span class="font-bold text-slate-800"
                                >Document #{{ idx + 1 }}</span
                            >
                            <button
                                v-if="form.documents.length > 1"
                                type="button"
                                class="inline-flex items-center gap-1 text-red-600 hover:underline font-medium"
                                @click="removeDocumentSlot(idx)"
                            >
                                <Trash2 class="w-3.5 h-3.5" /> Remove
                            </button>
                        </div>

                        <div class="grid grid-cols-1 sm:grid-cols-4 gap-3">
                            <div>
                                <Label class="text-[11px]"
                                    >Document Category</Label
                                >
                                <select
                                    v-model="doc.document_type_id"
                                    class="mt-1 w-full rounded-md border border-slate-300 bg-white px-2.5 py-2 text-xs"
                                >
                                    <option
                                        v-for="dt in documentTypes ?? []"
                                        :key="dt.id"
                                        :value="dt.id"
                                    >
                                        {{ dt.name }}
                                    </option>
                                </select>
                            </div>
                            <div>
                                <Label class="text-[11px]"
                                    >Document Title</Label
                                >
                                <Input
                                    v-model="doc.title"
                                    placeholder="e.g. Resume / Offer Letter"
                                    class="mt-1 h-8 text-xs bg-white"
                                />
                            </div>
                            <div>
                                <Label class="text-[11px]"
                                    >Document / ID Number (Optional)</Label
                                >
                                <Input
                                    v-model="doc.document_number"
                                    placeholder="Passport / NID / Ref #"
                                    class="mt-1 h-8 text-xs bg-white"
                                />
                            </div>
                            <div>
                                <Label class="text-[11px]"
                                    >Expiry Date (If Applicable)</Label
                                >
                                <Input
                                    v-model="doc.expiry_date"
                                    type="date"
                                    class="mt-1 h-8 text-xs bg-white"
                                />
                            </div>
                        </div>

                        <FileDropzone
                            v-model="doc.file"
                            accept=".pdf,.doc,.docx,.png,.jpg,.jpeg"
                            :label="`Attach ${doc.title || 'Document'} (PDF, DOCX, PNG, JPG)`"
                            hint="Stored in encrypted private vault with SHA-256 checksum & version history"
                            compact
                        />
                    </div>
                </CardContent>
            </Card>

            <div class="flex justify-end gap-2">
                <Link href="/employees"
                    ><Button type="button" variant="outline"
                        >Cancel</Button
                    ></Link
                >
                <Button type="submit" :disabled="form.processing"
                    >Complete Full 360° Onboarding</Button
                >
            </div>
        </form>
    </AppLayout>
</template>
