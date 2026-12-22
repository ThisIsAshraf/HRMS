<script setup lang="ts">
import { computed, ref, watch } from "vue";
import { Link, router, useForm, usePage } from "@inertiajs/vue3";
import { useDateTimeFormat } from "@/composables/useDateTimeFormat";
import { Button } from "@/components/ui/button";
import { Input } from "@/components/ui/input";
import { Label } from "@/components/ui/label";
import { Badge } from "@/components/ui/badge";
import {
    Card,
    CardContent,
    CardDescription,
    CardHeader,
    CardTitle,
} from "@/components/ui/card";

export interface ReferenceTypeOption {
    code: string;
    name: string;
    is_active: boolean;
}

export interface EmployeeReferenceItem {
    id: number;
    uuid: string;
    reference_code: string;
    full_name: string;
    relationship_type: string;
    relationship_label: string;
    company_organization: string;
    job_title: string;
    email: string;
    phone: string;
    known_duration: string;
    verification_status: string;
    verified_at: string | null;
    verified_by_name: string | null;
    notes: string;
    created_at: string | null;
}

const props = defineProps<{
    employmentUuid: string;
    references?: EmployeeReferenceItem[];
    perPage?: number;
}>();

const inertiaPage = usePage();
const { formatDate } = useDateTimeFormat();

const siteSettings = computed(
    () => ((inertiaPage.props as any)?.siteSettings ?? {}) as Record<string, any>,
);

const canManageSettings = computed(() => {
    const perms = (inertiaPage.props as any)?.auth?.user?.permissions ?? [];
    return Array.isArray(perms) && perms.includes("settings.manage");
});

const referenceList = computed<EmployeeReferenceItem[]>(() => {
    if (Array.isArray(props.references)) {
        return props.references;
    }
    const shared = (inertiaPage.props as any)?.references;
    return Array.isArray(shared) ? shared : [];
});

const refSettings = computed(() => {
    const raw = siteSettings.value.reference_settings;
    if (raw && Array.isArray(raw.types)) {
        return raw as {
            org_prefix: string;
            min_count: number;
            max_count: number;
            require_email_or_phone: boolean;
            types: ReferenceTypeOption[];
            active_types: ReferenceTypeOption[];
        };
    }

    const fallbackTypes: ReferenceTypeOption[] = [
        { code: "former_manager", name: "Former Manager / Supervisor", is_active: true },
        { code: "colleague", name: "Professional / Colleague", is_active: true },
        { code: "client", name: "Client / Stakeholder", is_active: true },
        { code: "academic", name: "Academic / Professor", is_active: true },
        { code: "personal", name: "Personal / Character", is_active: true },
    ];

    return {
        org_prefix: String(siteSettings.value.org_prefix || "NSG"),
        min_count: 2,
        max_count: 10,
        require_email_or_phone: true,
        types: fallbackTypes,
        active_types: fallbackTypes,
    };
});

const activeTypeOptions = computed<ReferenceTypeOption[]>(
    () => refSettings.value.active_types ?? refSettings.value.types ?? [],
);

const editTypeOptionsFor = (existingCode: string): ReferenceTypeOption[] => {
    const base = [...activeTypeOptions.value];
    if (existingCode && !base.some((t) => t.code === existingCode)) {
        const found = refSettings.value.types.find((t) => t.code === existingCode);
        base.push(
            found ?? {
                code: existingCode,
                name: existingCode.replace(/_/g, " "),
                is_active: false,
            },
        );
    }
    return base;
};

const isMaxReached = computed(
    () =>
        refSettings.value.max_count > 0 &&
        referenceList.value.length >= refSettings.value.max_count,
);

const configuredPerPage = computed(() => {
    const shared = Number(siteSettings.value.pagination_per_page || 0);
    return props.perPage || (shared > 0 ? shared : 15);
});

const statusOptions = [
    { value: "pending", label: "Pending Check" },
    { value: "contacted", label: "Contacted" },
    { value: "verified", label: "Verified" },
    { value: "flagged", label: "Flagged / Issue" },
    { value: "declined", label: "Declined" },
];

const statusBadgeClasses = (status: string): string => {
    switch (status) {
        case "verified":
            return "bg-emerald-100 text-emerald-800 border-emerald-200";
        case "contacted":
            return "bg-blue-100 text-blue-800 border-blue-200";
        case "flagged":
            return "bg-red-100 text-red-800 border-red-200";
        case "declined":
            return "bg-slate-200 text-slate-700 border-slate-300";
        default:
            return "bg-amber-100 text-amber-800 border-amber-200";
    }
};

const statusLabel = (status: string): string => {
    const found = statusOptions.find((o) => o.value === status);
    return found ? found.label : status;
};

// Create form
const createForm = useForm({
    full_name: "",
    relationship_type: activeTypeOptions.value[0]?.code ?? "former_manager",
    company_organization: "",
    job_title: "",
    email: "",
    phone: "",
    known_duration: "",
    verification_status: "pending",
    notes: "",
});

watch(activeTypeOptions, (opts) => {
    if (opts.length > 0 && !opts.some((o) => o.code === createForm.relationship_type)) {
        createForm.relationship_type = opts[0].code;
    }
});

const submitNewReference = (): void => {
    createForm.post(`/employees/${props.employmentUuid}/references`, {
        preserveScroll: true,
        preserveState: true,
        onSuccess: () => {
            createForm.reset(
                "full_name",
                "company_organization",
                "job_title",
                "email",
                "phone",
                "known_duration",
                "notes",
            );
            createForm.verification_status = "pending";
            searchQuery.value = "";
            currentPage.value = 1;
        },
    });
};

// Inline Edit state
const editingId = ref<number | null>(null);
const editForm = useForm({
    full_name: "",
    relationship_type: "former_manager",
    company_organization: "",
    job_title: "",
    email: "",
    phone: "",
    known_duration: "",
    verification_status: "pending",
    notes: "",
});

const startEdit = (refItem: EmployeeReferenceItem): void => {
    editingId.value = refItem.id;
    editForm.clearErrors();
    editForm.full_name = refItem.full_name;
    editForm.relationship_type = refItem.relationship_type;
    editForm.company_organization = refItem.company_organization ?? "";
    editForm.job_title = refItem.job_title ?? "";
    editForm.email = refItem.email ?? "";
    editForm.phone = refItem.phone ?? "";
    editForm.known_duration = refItem.known_duration ?? "";
    editForm.verification_status = refItem.verification_status || "pending";
    editForm.notes = refItem.notes ?? "";
};

const cancelEdit = (): void => {
    editingId.value = null;
    editForm.clearErrors();
};

const submitEdit = (id: number): void => {
    editForm.patch(`/employees/${props.employmentUuid}/references/${id}`, {
        preserveScroll: true,
        preserveState: true,
        onSuccess: () => {
            editingId.value = null;
        },
    });
};

const deleteReference = (item: EmployeeReferenceItem): void => {
    if (
        !confirm(
            `Delete reference ${item.reference_code} (${item.full_name}) from this employee record?`,
        )
    ) {
        return;
    }
    router.delete(`/employees/${props.employmentUuid}/references/${item.id}`, {
        preserveScroll: true,
        preserveState: true,
        onSuccess: () => {
            if (editingId.value === item.id) {
                editingId.value = null;
            }
        },
    });
};

// Search & Pagination
const searchQuery = ref("");
const currentPage = ref(1);
const pageSize = ref<number>(configuredPerPage.value);

watch(configuredPerPage, (val) => {
    if (val > 0) pageSize.value = val;
});

const filteredReferences = computed(() => {
    const q = searchQuery.value.trim().toLowerCase();
    if (!q) return referenceList.value;
    return referenceList.value.filter((r) =>
        `${r.reference_code} ${r.full_name} ${r.relationship_label} ${r.company_organization} ${r.job_title} ${r.email} ${r.phone} ${r.verification_status} ${r.notes}`
            .toLowerCase()
            .includes(q),
    );
});

const totalPages = computed(() =>
    Math.max(1, Math.ceil(filteredReferences.value.length / pageSize.value)),
);

watch(totalPages, (maxP) => {
    if (currentPage.value > maxP) currentPage.value = maxP;
});

const pagedReferences = computed(() => {
    const safe = Math.min(Math.max(1, currentPage.value), totalPages.value);
    const start = (safe - 1) * pageSize.value;
    return filteredReferences.value.slice(start, start + pageSize.value);
});

const rangeStart = computed(() =>
    filteredReferences.value.length === 0
        ? 0
        : (currentPage.value - 1) * pageSize.value + 1,
);

const rangeEnd = computed(() =>
    Math.min(filteredReferences.value.length, currentPage.value * pageSize.value),
);
</script>

<template>
    <Card>
        <CardHeader class="pb-3">
            <div class="flex flex-wrap items-center justify-between gap-2">
                <div>
                    <div class="flex flex-wrap items-center gap-2">
                        <CardTitle class="text-base">
                            Employee References ({{ referenceList.length }})
                        </CardTitle>
                        <Badge
                            v-if="refSettings.min_count > 0"
                            variant="outline"
                            class="text-[11px]"
                            :class="
                                referenceList.length >= refSettings.min_count
                                    ? 'bg-emerald-50 text-emerald-700 border-emerald-200'
                                    : 'bg-amber-50 text-amber-800 border-amber-200'
                            "
                        >
                            {{ referenceList.length }} /
                            {{ refSettings.min_count }} min required
                        </Badge>
                        <Badge
                            variant="outline"
                            class="text-[11px] font-mono text-slate-600"
                        >
                            Prefix: {{ refSettings.org_prefix }}-REF-####
                        </Badge>
                    </div>
                    <CardDescription class="text-xs mt-0.5">
                        Collect 2, 3, or more professional/personal references,
                        track verification status, and edit or remove entries
                        anytime.
                    </CardDescription>
                </div>

                <Link
                    v-if="canManageSettings"
                    href="/administration/settings?tab=reference-types"
                    class="text-xs font-medium text-blue-700 hover:underline shrink-0"
                >
                    Manage Reference Types &amp; Rules →
                </Link>
            </div>
        </CardHeader>

        <CardContent class="space-y-4">
            <!-- Add New Reference Form -->
            <form
                class="rounded-lg border border-slate-200 bg-slate-50/70 p-3 space-y-2.5 text-xs"
                @submit.prevent="submitNewReference"
            >
                <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-2">
                    <div>
                        <Label class="text-[11px] text-slate-600">
                            Reference Full Name *
                        </Label>
                        <Input
                            v-model="createForm.full_name"
                            placeholder="e.g. Sarah Jenkins"
                            class="mt-0.5 h-8 text-xs bg-white"
                            required
                            :disabled="isMaxReached"
                        />
                        <p
                            v-if="createForm.errors.full_name"
                            class="text-[11px] text-red-600 mt-0.5"
                        >
                            {{ createForm.errors.full_name }}
                        </p>
                    </div>

                    <div>
                        <Label class="text-[11px] text-slate-600">
                            Reference Type *
                        </Label>
                        <select
                            v-model="createForm.relationship_type"
                            class="mt-0.5 h-8 w-full rounded-md border border-slate-300 px-2 text-xs bg-white"
                            :disabled="isMaxReached"
                        >
                            <option
                                v-for="t in activeTypeOptions"
                                :key="t.code"
                                :value="t.code"
                            >
                                {{ t.name }}
                            </option>
                        </select>
                        <p
                            v-if="createForm.errors.relationship_type"
                            class="text-[11px] text-red-600 mt-0.5"
                        >
                            {{ createForm.errors.relationship_type }}
                        </p>
                    </div>

                    <div>
                        <Label class="text-[11px] text-slate-600">
                            Company / Organization
                        </Label>
                        <Input
                            v-model="createForm.company_organization"
                            placeholder="e.g. Acme Staffing Ltd"
                            class="mt-0.5 h-8 text-xs bg-white"
                            :disabled="isMaxReached"
                        />
                    </div>

                    <div>
                        <Label class="text-[11px] text-slate-600">
                            Job Title / Position
                        </Label>
                        <Input
                            v-model="createForm.job_title"
                            placeholder="e.g. Operations Manager"
                            class="mt-0.5 h-8 text-xs bg-white"
                            :disabled="isMaxReached"
                        />
                    </div>

                    <div>
                        <Label class="text-[11px] text-slate-600">
                            Email Address
                            <span v-if="refSettings.require_email_or_phone" class="text-slate-400">(or phone)</span>
                        </Label>
                        <Input
                            v-model="createForm.email"
                            type="email"
                            placeholder="reference@company.com"
                            class="mt-0.5 h-8 text-xs bg-white"
                            :disabled="isMaxReached"
                        />
                        <p
                            v-if="createForm.errors.email"
                            class="text-[11px] text-red-600 mt-0.5"
                        >
                            {{ createForm.errors.email }}
                        </p>
                    </div>

                    <div>
                        <Label class="text-[11px] text-slate-600">
                            Phone Number
                            <span v-if="refSettings.require_email_or_phone" class="text-slate-400">(or email)</span>
                        </Label>
                        <Input
                            v-model="createForm.phone"
                            placeholder="+880 17XX XXXXXX / +1 ..."
                            class="mt-0.5 h-8 text-xs bg-white"
                            :disabled="isMaxReached"
                        />
                        <p
                            v-if="createForm.errors.phone"
                            class="text-[11px] text-red-600 mt-0.5"
                        >
                            {{ createForm.errors.phone }}
                        </p>
                    </div>

                    <div>
                        <Label class="text-[11px] text-slate-600">
                            Duration Known
                        </Label>
                        <Input
                            v-model="createForm.known_duration"
                            placeholder="e.g. 2.5 years"
                            class="mt-0.5 h-8 text-xs bg-white"
                            :disabled="isMaxReached"
                        />
                    </div>

                    <div>
                        <Label class="text-[11px] text-slate-600">
                            Verification Status
                        </Label>
                        <select
                            v-model="createForm.verification_status"
                            class="mt-0.5 h-8 w-full rounded-md border border-slate-300 px-2 text-xs bg-white"
                            :disabled="isMaxReached"
                        >
                            <option
                                v-for="s in statusOptions"
                                :key="s.value"
                                :value="s.value"
                            >
                                {{ s.label }}
                            </option>
                        </select>
                    </div>
                </div>

                <div>
                    <Label class="text-[11px] text-slate-600">
                        Verification Notes / Feedback
                    </Label>
                    <textarea
                        v-model="createForm.notes"
                        rows="2"
                        placeholder="Optional feedback, call summary, or notes about this reference..."
                        class="mt-0.5 w-full rounded-md border border-slate-300 px-2.5 py-1.5 text-xs bg-white focus:outline-none focus:ring-1 focus:ring-slate-400"
                        :disabled="isMaxReached"
                    />
                </div>

                <div class="flex flex-wrap items-center justify-between gap-2">
                    <Button
                        type="submit"
                        size="sm"
                        :disabled="createForm.processing || isMaxReached"
                    >
                        {{
                            createForm.processing
                                ? "Saving..."
                                : "Add Reference"
                        }}
                    </Button>
                    <span
                        v-if="isMaxReached"
                        class="text-[11px] text-amber-700 font-medium"
                    >
                        Limit of {{ refSettings.max_count }} references reached.
                    </span>
                </div>
            </form>

            <!-- Search + Reference List -->
            <div class="space-y-2.5 text-xs">
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <span class="font-semibold text-slate-700">
                        Saved References ({{ filteredReferences.length }})
                    </span>
                    <Input
                        v-model="searchQuery"
                        placeholder="Search code, name, company, email, status..."
                        class="w-64 h-8 text-xs"
                        @input="currentPage = 1"
                    />
                </div>

                <div
                    v-if="pagedReferences.length === 0"
                    class="p-5 text-center text-slate-500 border rounded-lg bg-slate-50"
                >
                    No references recorded yet. Add 2 or 3 references using the
                    form above.
                </div>

                <div
                    v-for="item in pagedReferences"
                    :key="item.id"
                    class="p-3 rounded-lg bg-slate-50/80 border border-slate-200 space-y-2.5"
                >
                    <!-- View Mode -->
                    <div
                        class="flex flex-wrap items-start justify-between gap-3"
                    >
                        <div class="space-y-1 min-w-0">
                            <div class="flex flex-wrap items-center gap-2">
                                <Badge
                                    variant="outline"
                                    class="font-mono text-[10px] bg-white"
                                >
                                    {{ item.reference_code }}
                                </Badge>
                                <span class="font-semibold text-sm text-slate-900">
                                    {{ item.full_name }}
                                </span>
                                <Badge variant="secondary" class="text-[10px]">
                                    {{ item.relationship_label }}
                                </Badge>
                                <span
                                    class="px-2 py-0.5 rounded-full border text-[10px] font-medium"
                                    :class="statusBadgeClasses(item.verification_status)"
                                >
                                    {{ statusLabel(item.verification_status) }}
                                </span>
                            </div>

                            <p
                                v-if="item.job_title || item.company_organization"
                                class="text-slate-700"
                            >
                                <span v-if="item.job_title">{{ item.job_title }}</span>
                                <span v-if="item.job_title && item.company_organization">
                                    at
                                </span>
                                <strong v-if="item.company_organization">{{
                                    item.company_organization
                                }}</strong>
                                <span
                                    v-if="item.known_duration"
                                    class="text-slate-500"
                                >
                                    · Known {{ item.known_duration }}
                                </span>
                            </p>
                            <p v-else-if="item.known_duration" class="text-slate-500">
                                Known {{ item.known_duration }}
                            </p>

                            <div class="flex flex-wrap items-center gap-3 text-slate-600">
                                <span v-if="item.email">
                                    Email:
                                    <a
                                        :href="`mailto:${item.email}`"
                                        class="text-blue-700 hover:underline font-medium"
                                        >{{ item.email }}</a
                                    >
                                </span>
                                <span v-if="item.phone">
                                    Phone:
                                    <span class="font-mono text-slate-800">{{
                                        item.phone
                                    }}</span>
                                </span>
                            </div>

                            <p
                                v-if="item.notes"
                                class="text-[11px] text-slate-600 bg-white border border-slate-200 rounded px-2 py-1.5"
                            >
                                {{ item.notes }}
                            </p>

                            <p
                                v-if="item.verified_at"
                                class="text-[10px] text-emerald-700"
                            >
                                Verified on {{ formatDate(item.verified_at) }}
                                <span v-if="item.verified_by_name">
                                    by {{ item.verified_by_name }}
                                </span>
                            </p>
                        </div>

                        <div class="flex items-center gap-1.5 shrink-0">
                            <button
                                type="button"
                                class="px-2.5 py-1 text-xs font-medium rounded-md border border-slate-300 bg-white text-slate-700 hover:bg-slate-100 transition-colors"
                                @click="
                                    editingId === item.id
                                        ? cancelEdit()
                                        : startEdit(item)
                                "
                            >
                                {{ editingId === item.id ? "Close" : "Edit" }}
                            </button>
                            <button
                                type="button"
                                class="px-2.5 py-1 text-xs font-medium rounded-md border border-red-200 bg-white text-red-600 hover:bg-red-50 transition-colors"
                                @click="deleteReference(item)"
                            >
                                Delete
                            </button>
                        </div>
                    </div>

                    <!-- Inline Edit Form -->
                    <form
                        v-if="editingId === item.id"
                        class="p-3 rounded-md bg-white border border-slate-300 space-y-2.5"
                        @submit.prevent="submitEdit(item.id)"
                    >
                        <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-2">
                            <div>
                                <Label class="text-[11px] text-slate-600">
                                    Full Name *
                                </Label>
                                <Input
                                    v-model="editForm.full_name"
                                    class="mt-0.5 h-8 text-xs"
                                    required
                                />
                                <p
                                    v-if="editForm.errors.full_name"
                                    class="text-[11px] text-red-600 mt-0.5"
                                >
                                    {{ editForm.errors.full_name }}
                                </p>
                            </div>

                            <div>
                                <Label class="text-[11px] text-slate-600">
                                    Reference Type *
                                </Label>
                                <select
                                    v-model="editForm.relationship_type"
                                    class="mt-0.5 h-8 w-full rounded-md border border-slate-300 px-2 text-xs bg-white"
                                >
                                    <option
                                        v-for="t in editTypeOptionsFor(
                                            item.relationship_type,
                                        )"
                                        :key="t.code"
                                        :value="t.code"
                                    >
                                        {{ t.name
                                        }}{{ t.is_active ? "" : " (Archived)" }}
                                    </option>
                                </select>
                            </div>

                            <div>
                                <Label class="text-[11px] text-slate-600">
                                    Company / Organization
                                </Label>
                                <Input
                                    v-model="editForm.company_organization"
                                    class="mt-0.5 h-8 text-xs"
                                />
                            </div>

                            <div>
                                <Label class="text-[11px] text-slate-600">
                                    Job Title
                                </Label>
                                <Input
                                    v-model="editForm.job_title"
                                    class="mt-0.5 h-8 text-xs"
                                />
                            </div>

                            <div>
                                <Label class="text-[11px] text-slate-600">
                                    Email
                                </Label>
                                <Input
                                    v-model="editForm.email"
                                    type="email"
                                    class="mt-0.5 h-8 text-xs"
                                />
                                <p
                                    v-if="editForm.errors.email"
                                    class="text-[11px] text-red-600 mt-0.5"
                                >
                                    {{ editForm.errors.email }}
                                </p>
                            </div>

                            <div>
                                <Label class="text-[11px] text-slate-600">
                                    Phone
                                </Label>
                                <Input
                                    v-model="editForm.phone"
                                    class="mt-0.5 h-8 text-xs"
                                />
                                <p
                                    v-if="editForm.errors.phone"
                                    class="text-[11px] text-red-600 mt-0.5"
                                >
                                    {{ editForm.errors.phone }}
                                </p>
                            </div>

                            <div>
                                <Label class="text-[11px] text-slate-600">
                                    Duration Known
                                </Label>
                                <Input
                                    v-model="editForm.known_duration"
                                    class="mt-0.5 h-8 text-xs"
                                />
                            </div>

                            <div>
                                <Label class="text-[11px] text-slate-600">
                                    Verification Status
                                </Label>
                                <select
                                    v-model="editForm.verification_status"
                                    class="mt-0.5 h-8 w-full rounded-md border border-slate-300 px-2 text-xs bg-white"
                                >
                                    <option
                                        v-for="s in statusOptions"
                                        :key="s.value"
                                        :value="s.value"
                                    >
                                        {{ s.label }}
                                    </option>
                                </select>
                            </div>
                        </div>

                        <div>
                            <Label class="text-[11px] text-slate-600">
                                Notes / Verification Feedback
                            </Label>
                            <textarea
                                v-model="editForm.notes"
                                rows="2"
                                class="mt-0.5 w-full rounded-md border border-slate-300 px-2.5 py-1.5 text-xs bg-white focus:outline-none focus:ring-1 focus:ring-slate-400"
                            />
                        </div>

                        <div class="flex items-center gap-2">
                            <Button
                                type="submit"
                                size="sm"
                                :disabled="editForm.processing"
                            >
                                {{
                                    editForm.processing
                                        ? "Saving..."
                                        : "Save Changes"
                                }}
                            </Button>
                            <Button
                                type="button"
                                size="sm"
                                variant="outline"
                                @click="cancelEdit"
                            >
                                Cancel
                            </Button>
                        </div>
                    </form>
                </div>

                <!-- Pagination Footer -->
                <div
                    v-if="filteredReferences.length > 0"
                    class="flex flex-wrap items-center justify-between gap-2 pt-2 border-t border-slate-200 text-slate-600"
                >
                    <span>
                        Showing
                        <strong>{{ rangeStart }}–{{ rangeEnd }}</strong> of
                        <strong>{{ filteredReferences.length }}</strong> · Page
                        <strong>{{ currentPage }}</strong> of
                        <strong>{{ totalPages }}</strong>
                    </span>
                    <div class="flex items-center gap-1.5">
                        <select
                            v-model.number="pageSize"
                            class="h-7 rounded border border-slate-300 px-1.5 text-xs bg-white"
                            @change="currentPage = 1"
                        >
                            <option :value="5">5 / page</option>
                            <option :value="10">10 / page</option>
                            <option :value="15">15 / page</option>
                            <option :value="25">25 / page</option>
                            <option :value="50">50 / page</option>
                        </select>
                        <Button
                            size="sm"
                            variant="outline"
                            class="h-7 px-2.5 text-xs"
                            :disabled="currentPage <= 1"
                            @click="currentPage--"
                        >
                            Prev
                        </Button>
                        <Button
                            size="sm"
                            variant="outline"
                            class="h-7 px-2.5 text-xs"
                            :disabled="currentPage >= totalPages"
                            @click="currentPage++"
                        >
                            Next
                        </Button>
                    </div>
                </div>
            </div>
        </CardContent>
    </Card>
</template>
