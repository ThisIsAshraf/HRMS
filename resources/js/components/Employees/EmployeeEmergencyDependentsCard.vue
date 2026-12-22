<script setup lang="ts">
import { computed, onBeforeUnmount, ref, watch } from "vue";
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

export interface IdentifierTypeOption {
    code: string;
    name: string;
    is_active: boolean;
}

export interface RelationshipOption {
    id: number;
    code: string;
    name: string;
    usage_count?: number;
}

export interface EmergencyContactItem {
    id: number;
    record_code?: string;
    name?: string;
    full_name: string;
    relationship: string;
    relationship_code?: string;
    phone?: string;
    phone_masked: string;
    address?: string;
    identifier_type?: string;
    identifier_type_label?: string;
    identifier_number?: string;
    is_primary?: boolean;
    has_photo?: boolean;
    photo_url?: string | null;
}

export interface DependentItem {
    id: number;
    record_code?: string;
    full_name: string;
    relationship: string;
    relationship_code?: string;
    date_of_birth: string | null;
    phone?: string;
    address?: string;
    identifier_type?: string;
    identifier_type_label?: string;
    identifier_number?: string;
    is_beneficiary: boolean;
    has_photo?: boolean;
    photo_url?: string | null;
}

const props = defineProps<{
    employmentUuid: string;
    emergencyContacts: EmergencyContactItem[];
    dependents: DependentItem[];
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

const familySettings = computed(() => {
    const raw = siteSettings.value.family_settings;
    if (raw && Array.isArray(raw.identifier_types)) {
        return raw as {
            org_prefix: string;
            ec_max_count: number;
            dep_max_count: number;
            require_address: boolean;
            require_identifier: boolean;
            require_dependent_phone: boolean;
            require_photo: boolean;
            max_photo_mb: number;
            identifier_types: IdentifierTypeOption[];
            active_identifier_types: IdentifierTypeOption[];
            relationships: RelationshipOption[];
        };
    }

    const fallbackIdTypes: IdentifierTypeOption[] = [
        { code: "nid", name: "National ID (NID)", is_active: true },
        { code: "smart_nid", name: "Smart NID Card", is_active: true },
        { code: "birth_certificate", name: "Birth Certificate", is_active: true },
        { code: "passport", name: "Passport", is_active: true },
        { code: "driving_license", name: "Driving License", is_active: true },
        { code: "other_gov_id", name: "Other Government ID", is_active: true },
    ];

    const fallbackRels: RelationshipOption[] = [
        { id: 1, code: "spouse", name: "Spouse" },
        { id: 2, code: "child", name: "Child" },
        { id: 3, code: "parent", name: "Parent" },
        { id: 4, code: "sibling", name: "Sibling" },
        { id: 5, code: "guardian", name: "Legal Guardian" },
        { id: 6, code: "other", name: "Other" },
    ];

    return {
        org_prefix: String(siteSettings.value.org_prefix || "NSG"),
        ec_max_count: 5,
        dep_max_count: 10,
        require_address: false,
        require_identifier: false,
        require_dependent_phone: false,
        require_photo: false,
        max_photo_mb: 5,
        identifier_types: fallbackIdTypes,
        active_identifier_types: fallbackIdTypes,
        relationships: fallbackRels,
    };
});

const activeIdTypes = computed<IdentifierTypeOption[]>(
    () =>
        familySettings.value.active_identifier_types ??
        familySettings.value.identifier_types ??
        [],
);

const editIdTypesFor = (existingCode: string): IdentifierTypeOption[] => {
    const base = [...activeIdTypes.value];
    if (existingCode && !base.some((t) => t.code === existingCode)) {
        const found = familySettings.value.identifier_types.find(
            (t) => t.code === existingCode,
        );
        base.push(
            found ?? {
                code: existingCode,
                name: existingCode.toUpperCase().replace(/_/g, " "),
                is_active: false,
            },
        );
    }
    return base;
};

const relationshipOptions = computed<RelationshipOption[]>(
    () => familySettings.value.relationships ?? [],
);

const initialsFor = (name: string): string => {
    const parts = String(name || "")
        .trim()
        .split(/\s+/)
        .filter(Boolean);
    if (parts.length === 0) return "?";
    if (parts.length === 1) return parts[0].slice(0, 2).toUpperCase();
    return (parts[0][0] + parts[parts.length - 1][0]).toUpperCase();
};

// Active form mode: "emergency" | "dependent"
const activeCreateKind = ref<"emergency" | "dependent">("emergency");
const createPhotoPreview = ref<string | null>(null);
const createFileInputRef = ref<HTMLInputElement | null>(null);

const revokePreview = (urlRef: { value: string | null }): void => {
    if (urlRef.value && urlRef.value.startsWith("blob:")) {
        URL.revokeObjectURL(urlRef.value);
    }
    urlRef.value = null;
};

const defaultRelationshipFor = (kind: "emergency" | "dependent"): string => {
    const target = kind === "emergency" ? "spouse" : "child";
    const found = relationshipOptions.value.find(
        (r) => r.code === target || r.name.toLowerCase() === target,
    );
    return found ? found.name : relationshipOptions.value[0]?.name ?? "Spouse";
};

const createForm = useForm<{
    full_name: string;
    relationship: string;
    phone: string;
    address: string;
    identifier_type: string;
    identifier_number: string;
    date_of_birth: string;
    is_primary: boolean;
    is_beneficiary: boolean;
    photo: File | null;
}>({
    full_name: "",
    relationship: defaultRelationshipFor("emergency"),
    phone: "",
    address: "",
    identifier_type: activeIdTypes.value[0]?.code ?? "nid",
    identifier_number: "",
    date_of_birth: "",
    is_primary: true,
    is_beneficiary: true,
    photo: null,
});

const switchCreateKind = (kind: "emergency" | "dependent"): void => {
    activeCreateKind.value = kind;
    createForm.clearErrors();
    createForm.relationship = defaultRelationshipFor(kind);
    if (kind === "dependent") {
        const bc = activeIdTypes.value.find((t) => t.code === "birth_certificate");
        if (bc && !createForm.identifier_number) {
            createForm.identifier_type = bc.code;
        }
    } else if (!createForm.identifier_number) {
        createForm.identifier_type = activeIdTypes.value[0]?.code ?? "nid";
    }
};

const onCreatePhotoChange = (event: Event): void => {
    const input = event.target as HTMLInputElement;
    const file = input.files?.[0] ?? null;
    revokePreview(createPhotoPreview);
    createForm.photo = file;
    if (file) {
        createPhotoPreview.value = URL.createObjectURL(file);
    }
};

const clearCreatePhoto = (): void => {
    revokePreview(createPhotoPreview);
    createForm.photo = null;
    if (createFileInputRef.value) {
        createFileInputRef.value.value = "";
    }
};

const isCreateMaxReached = computed(() => {
    if (activeCreateKind.value === "emergency") {
        return (
            familySettings.value.ec_max_count > 0 &&
            (props.emergencyContacts?.length ?? 0) >=
                familySettings.value.ec_max_count
        );
    }
    return (
        familySettings.value.dep_max_count > 0 &&
        (props.dependents?.length ?? 0) >= familySettings.value.dep_max_count
    );
});

const submitCreate = (): void => {
    const endpoint =
        activeCreateKind.value === "emergency"
            ? `/employees/${props.employmentUuid}/family-records/emergency`
            : `/employees/${props.employmentUuid}/family-records/dependent`;

    createForm.post(endpoint, {
        forceFormData: true,
        preserveScroll: true,
        onSuccess: () => {
            createForm.reset(
                "full_name",
                "phone",
                "address",
                "identifier_number",
                "date_of_birth",
                "photo",
            );
            clearCreatePhoto();
            currentPage.value = 1;
        },
    });
};

// Inline Edit / Update State (supports multipart photo upload cleanly via POST)
const editingKey = ref<string | null>(null);
const editPhotoPreview = ref<string | null>(null);
const editFileInputRef = ref<HTMLInputElement | null>(null);

const editForm = useForm<{
    full_name: string;
    relationship: string;
    phone: string;
    address: string;
    identifier_type: string;
    identifier_number: string;
    date_of_birth: string;
    is_primary: boolean;
    is_beneficiary: boolean;
    remove_photo: boolean;
    photo: File | null;
}>({
    full_name: "",
    relationship: "Spouse",
    phone: "",
    address: "",
    identifier_type: "nid",
    identifier_number: "",
    date_of_birth: "",
    is_primary: false,
    is_beneficiary: true,
    remove_photo: false,
    photo: null,
});

const startEdit = (
    kind: "emergency" | "dependent",
    raw: Record<string, any>,
): void => {
    const key = `${kind}-${raw.id}`;
    editingKey.value = key;
    revokePreview(editPhotoPreview);
    editForm.clearErrors();

    editForm.full_name = String(raw.full_name ?? raw.name ?? "");
    editForm.relationship = String(
        raw.relationship ?? defaultRelationshipFor(kind),
    );
    editForm.phone = String(raw.phone ?? raw.phone_masked ?? "");
    editForm.address = String(raw.address ?? "");
    editForm.identifier_type =
        String(raw.identifier_type || "") ||
        (activeIdTypes.value[0]?.code ?? "nid");
    editForm.identifier_number = String(raw.identifier_number ?? "");
    editForm.date_of_birth = raw.date_of_birth
        ? String(raw.date_of_birth).slice(0, 10)
        : "";
    editForm.is_primary = Boolean(raw.is_primary);
    editForm.is_beneficiary =
        raw.is_beneficiary !== undefined ? Boolean(raw.is_beneficiary) : true;
    editForm.remove_photo = false;
    editForm.photo = null;
};

const cancelEdit = (): void => {
    editingKey.value = null;
    revokePreview(editPhotoPreview);
    editForm.clearErrors();
};

const onEditPhotoChange = (event: Event): void => {
    const input = event.target as HTMLInputElement;
    const file = input.files?.[0] ?? null;
    revokePreview(editPhotoPreview);
    editForm.photo = file;
    if (file) {
        editForm.remove_photo = false;
        editPhotoPreview.value = URL.createObjectURL(file);
    }
};

const submitEdit = (kind: "emergency" | "dependent", id: number): void => {
    editForm.post(
        `/employees/${props.employmentUuid}/family-records/${kind}/${id}`,
        {
            forceFormData: true,
            preserveScroll: true,
            onSuccess: () => {
                cancelEdit();
            },
        },
    );
};

const deleteRecord = (
    kind: "emergency" | "dependent",
    raw: Record<string, any>,
): void => {
    const label = kind === "emergency" ? "emergency contact" : "dependent";
    const code = raw.record_code ? `${raw.record_code} ` : "";
    if (
        !confirm(
            `Delete ${label} ${code}(${raw.full_name || raw.name}) permanently?`,
        )
    ) {
        return;
    }

    router.delete(
        `/employees/${props.employmentUuid}/family-records/${kind}/${raw.id}`,
        {
            preserveScroll: true,
            onSuccess: () => {
                if (editingKey.value === `${kind}-${raw.id}`) {
                    cancelEdit();
                }
            },
        },
    );
};

onBeforeUnmount(() => {
    revokePreview(createPhotoPreview);
    revokePreview(editPhotoPreview);
});

// Filtering & Pagination
const kindFilter = ref<"all" | "emergency" | "dependent">("all");
const searchQuery = ref("");
const currentPage = ref(1);
const configuredPerPage = computed(() => {
    const shared = Number(siteSettings.value.pagination_per_page || 0);
    return props.perPage || (shared > 0 ? shared : 15);
});
const pageSize = ref<number>(configuredPerPage.value);

watch(configuredPerPage, (val) => {
    if (val > 0) pageSize.value = val;
});

const combinedRows = computed(() => {
    const ecRows = (props.emergencyContacts ?? []).map((ec) => ({
        rowKey: `emergency-${ec.id}`,
        kind: "emergency" as const,
        raw: ec,
        searchText:
            `emergency ${ec.record_code ?? ""} ${ec.full_name} ${ec.relationship} ${ec.phone ?? ec.phone_masked} ${ec.address ?? ""} ${ec.identifier_type_label ?? ""} ${ec.identifier_number ?? ""}`.toLowerCase(),
    }));

    const depRows = (props.dependents ?? []).map((d) => ({
        rowKey: `dependent-${d.id}`,
        kind: "dependent" as const,
        raw: d,
        searchText:
            `dependent ${d.record_code ?? ""} ${d.full_name} ${d.relationship} ${d.phone ?? ""} ${d.address ?? ""} ${d.identifier_type_label ?? ""} ${d.identifier_number ?? ""} ${d.date_of_birth ?? ""}`.toLowerCase(),
    }));

    let list = [...ecRows, ...depRows];
    if (kindFilter.value !== "all") {
        list = list.filter((r) => r.kind === kindFilter.value);
    }

    const q = searchQuery.value.trim().toLowerCase();
    if (q) {
        list = list.filter((r) => r.searchText.includes(q));
    }

    return list;
});

const totalPages = computed(() =>
    Math.max(1, Math.ceil(combinedRows.value.length / pageSize.value)),
);

watch(totalPages, (maxP) => {
    if (currentPage.value > maxP) currentPage.value = maxP;
});

const pagedRows = computed(() => {
    const safe = Math.min(Math.max(1, currentPage.value), totalPages.value);
    const start = (safe - 1) * pageSize.value;
    return combinedRows.value.slice(start, start + pageSize.value);
});

const rangeStart = computed(() =>
    combinedRows.value.length === 0
        ? 0
        : (currentPage.value - 1) * pageSize.value + 1,
);

const rangeEnd = computed(() =>
    Math.min(combinedRows.value.length, currentPage.value * pageSize.value),
);
</script>

<template>
    <Card>
        <CardHeader class="pb-3">
            <div class="flex flex-wrap items-start justify-between gap-2">
                <div>
                    <div class="flex flex-wrap items-center gap-2">
                        <CardTitle class="text-base">
                            Emergency Contacts &amp; Dependents
                        </CardTitle>
                        <Badge variant="outline" class="text-[11px]">
                            {{ emergencyContacts.length }} Emergency ·
                            {{ dependents.length }} Dependent(s)
                        </Badge>
                    </div>
                    <CardDescription class="text-xs mt-0.5">
                        Collect full name, relationship, address, phone, photo,
                        and NID / government ID with full edit &amp; delete
                        controls.
                    </CardDescription>
                </div>

                <Link
                    v-if="canManageSettings"
                    href="/administration/settings?tab=family-settings"
                    class="text-xs font-medium text-blue-700 hover:underline shrink-0"
                >
                    Manage ID Types &amp; Rules →
                </Link>
            </div>
        </CardHeader>

        <CardContent class="space-y-4">
            <!-- Segmented Switcher + Complete Creation Form -->
            <div
                class="rounded-lg border border-slate-200 bg-slate-50/70 p-3 space-y-3 text-xs"
            >
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <div
                        class="inline-flex rounded-md border border-slate-300 bg-white p-0.5"
                    >
                        <button
                            type="button"
                            class="px-3 py-1 rounded text-xs font-medium transition-colors"
                            :class="
                                activeCreateKind === 'emergency'
                                    ? 'bg-slate-900 text-white'
                                    : 'text-slate-600 hover:text-slate-900'
                            "
                            @click="switchCreateKind('emergency')"
                        >
                            + Emergency Contact
                        </button>
                        <button
                            type="button"
                            class="px-3 py-1 rounded text-xs font-medium transition-colors"
                            :class="
                                activeCreateKind === 'dependent'
                                    ? 'bg-slate-900 text-white'
                                    : 'text-slate-600 hover:text-slate-900'
                            "
                            @click="switchCreateKind('dependent')"
                        >
                            + Dependent
                        </button>
                    </div>

                    <span class="font-mono text-[11px] text-slate-500">
                        ID Prefix: {{ familySettings.org_prefix }}-{{
                            activeCreateKind === "emergency" ? "EC" : "DEP"
                        }}-####
                    </span>
                </div>

                <form class="space-y-2.5" @submit.prevent="submitCreate">
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-2">
                        <div>
                            <Label class="text-[11px] text-slate-600">
                                {{
                                    activeCreateKind === "emergency"
                                        ? "Emergency Contact Full Name *"
                                        : "Dependent Full Name *"
                                }}
                            </Label>
                            <Input
                                v-model="createForm.full_name"
                                placeholder="Full legal name"
                                class="mt-0.5 h-8 text-xs bg-white"
                                required
                                :disabled="isCreateMaxReached"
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
                                Relationship *
                            </Label>
                            <select
                                v-model="createForm.relationship"
                                class="mt-0.5 h-8 w-full rounded-md border border-slate-300 px-2 text-xs bg-white"
                                :disabled="isCreateMaxReached"
                            >
                                <option
                                    v-for="rel in relationshipOptions"
                                    :key="rel.id"
                                    :value="rel.name"
                                >
                                    {{ rel.name }}
                                </option>
                            </select>
                        </div>

                        <div>
                            <Label class="text-[11px] text-slate-600">
                                Phone Number
                                {{
                                    activeCreateKind === "emergency" ||
                                    familySettings.require_dependent_phone
                                        ? "*"
                                        : ""
                                }}
                            </Label>
                            <Input
                                v-model="createForm.phone"
                                placeholder="+880 17XX XXXXXX / +1 555..."
                                class="mt-0.5 h-8 text-xs bg-white"
                                :required="
                                    activeCreateKind === 'emergency' ||
                                    familySettings.require_dependent_phone
                                "
                                :disabled="isCreateMaxReached"
                            />
                            <p
                                v-if="createForm.errors.phone"
                                class="text-[11px] text-red-600 mt-0.5"
                            >
                                {{ createForm.errors.phone }}
                            </p>
                        </div>

                        <div v-if="activeCreateKind === 'dependent'">
                            <Label class="text-[11px] text-slate-600">
                                Date of Birth
                            </Label>
                            <Input
                                v-model="createForm.date_of_birth"
                                type="date"
                                class="mt-0.5 h-8 text-xs bg-white"
                                :disabled="isCreateMaxReached"
                            />
                        </div>

                        <div
                            v-else
                            class="flex items-end pb-1"
                        >
                            <label
                                class="flex items-center gap-2 text-xs font-medium text-slate-700 cursor-pointer"
                            >
                                <input
                                    v-model="createForm.is_primary"
                                    type="checkbox"
                                    :disabled="isCreateMaxReached"
                                />
                                Set as Primary Emergency Contact
                            </label>
                        </div>

                        <div>
                            <Label class="text-[11px] text-slate-600">
                                ID Document Type (NID / etc.)
                            </Label>
                            <select
                                v-model="createForm.identifier_type"
                                class="mt-0.5 h-8 w-full rounded-md border border-slate-300 px-2 text-xs bg-white"
                                :disabled="isCreateMaxReached"
                            >
                                <option
                                    v-for="idOpt in activeIdTypes"
                                    :key="idOpt.code"
                                    :value="idOpt.code"
                                >
                                    {{ idOpt.name }}
                                </option>
                            </select>
                        </div>

                        <div>
                            <Label class="text-[11px] text-slate-600">
                                NID / ID Number
                                {{
                                    familySettings.require_identifier ? "*" : ""
                                }}
                            </Label>
                            <Input
                                v-model="createForm.identifier_number"
                                placeholder="Enter NID / Passport / Birth Cert #"
                                class="mt-0.5 h-8 text-xs font-mono bg-white"
                                :required="familySettings.require_identifier"
                                :disabled="isCreateMaxReached"
                            />
                            <p
                                v-if="createForm.errors.identifier_number"
                                class="text-[11px] text-red-600 mt-0.5"
                            >
                                {{ createForm.errors.identifier_number }}
                            </p>
                        </div>
                    </div>

                    <div>
                        <Label class="text-[11px] text-slate-600">
                            Residential Address
                            {{ familySettings.require_address ? "*" : "" }}
                        </Label>
                        <Input
                            v-model="createForm.address"
                            placeholder="House / Street, Area, City, Postal Code"
                            class="mt-0.5 h-8 text-xs bg-white"
                            :required="familySettings.require_address"
                            :disabled="isCreateMaxReached"
                        />
                        <p
                            v-if="createForm.errors.address"
                            class="text-[11px] text-red-600 mt-0.5"
                        >
                            {{ createForm.errors.address }}
                        </p>
                    </div>

                    <div
                        class="flex flex-wrap items-center justify-between gap-3 pt-1"
                    >
                        <div class="flex items-center gap-2.5">
                            <div
                                v-if="createPhotoPreview"
                                class="relative w-10 h-10 rounded-full overflow-hidden border border-slate-300 bg-white shrink-0"
                            >
                                <img
                                    :src="createPhotoPreview"
                                    alt="Preview"
                                    class="w-full h-full object-cover"
                                />
                            </div>
                            <div>
                                <Label class="text-[11px] text-slate-600 block">
                                    Photo (JPG / PNG / WEBP, max
                                    {{ familySettings.max_photo_mb }} MB){{
                                        familySettings.require_photo ? " *" : ""
                                    }}
                                </Label>
                                <div class="flex items-center gap-2 mt-0.5">
                                    <input
                                        ref="createFileInputRef"
                                        type="file"
                                        accept="image/jpeg,image/png,image/webp"
                                        class="text-[11px] text-slate-600 file:mr-2 file:py-1 file:px-2.5 file:rounded file:border file:border-slate-300 file:bg-white file:text-xs file:font-medium hover:file:bg-slate-50"
                                        :required="familySettings.require_photo"
                                        :disabled="isCreateMaxReached"
                                        @change="onCreatePhotoChange"
                                    />
                                    <button
                                        v-if="createPhotoPreview"
                                        type="button"
                                        class="text-[11px] text-red-600 hover:underline"
                                        @click="clearCreatePhoto"
                                    >
                                        Clear
                                    </button>
                                </div>
                                <p
                                    v-if="createForm.errors.photo"
                                    class="text-[11px] text-red-600 mt-0.5"
                                >
                                    {{ createForm.errors.photo }}
                                </p>
                            </div>
                        </div>

                        <label
                            v-if="activeCreateKind === 'dependent'"
                            class="flex items-center gap-2 text-xs font-medium text-slate-700 cursor-pointer"
                        >
                            <input
                                v-model="createForm.is_beneficiary"
                                type="checkbox"
                                :disabled="isCreateMaxReached"
                            />
                            Insurance / Benefits Beneficiary
                        </label>
                    </div>

                    <div class="flex items-center justify-between pt-1">
                        <Button
                            type="submit"
                            size="sm"
                            :disabled="
                                createForm.processing || isCreateMaxReached
                            "
                        >
                            {{
                                createForm.processing
                                    ? "Saving..."
                                    : activeCreateKind === "emergency"
                                      ? "Add Emergency Contact"
                                      : "Add Dependent"
                            }}
                        </Button>
                        <span
                            v-if="isCreateMaxReached"
                            class="text-[11px] text-amber-700 font-medium"
                        >
                            Maximum configured limit reached.
                        </span>
                    </div>
                </form>
            </div>

            <!-- Filter & Paginated List -->
            <div class="space-y-2.5 text-xs pt-1 border-t">
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <div class="inline-flex rounded border border-slate-200 bg-slate-50 p-0.5">
                        <button
                            type="button"
                            class="px-2 py-0.5 rounded text-[11px] font-medium"
                            :class="
                                kindFilter === 'all'
                                    ? 'bg-white shadow-sm text-slate-900'
                                    : 'text-slate-600'
                            "
                            @click="
                                kindFilter = 'all';
                                currentPage = 1;
                            "
                        >
                            All ({{
                                emergencyContacts.length + dependents.length
                            }})
                        </button>
                        <button
                            type="button"
                            class="px-2 py-0.5 rounded text-[11px] font-medium"
                            :class="
                                kindFilter === 'emergency'
                                    ? 'bg-white shadow-sm text-slate-900'
                                    : 'text-slate-600'
                            "
                            @click="
                                kindFilter = 'emergency';
                                currentPage = 1;
                            "
                        >
                            Emergency ({{ emergencyContacts.length }})
                        </button>
                        <button
                            type="button"
                            class="px-2 py-0.5 rounded text-[11px] font-medium"
                            :class="
                                kindFilter === 'dependent'
                                    ? 'bg-white shadow-sm text-slate-900'
                                    : 'text-slate-600'
                            "
                            @click="
                                kindFilter = 'dependent';
                                currentPage = 1;
                            "
                        >
                            Dependents ({{ dependents.length }})
                        </button>
                    </div>

                    <Input
                        v-model="searchQuery"
                        placeholder="Search name, phone, NID, address..."
                        class="h-7 w-52 text-xs"
                        @input="currentPage = 1"
                    />
                </div>

                <div
                    v-if="pagedRows.length === 0"
                    class="p-4 text-center text-slate-500 border rounded-lg bg-slate-50"
                >
                    No emergency contacts or dependents found.
                </div>

                <div
                    v-for="item in pagedRows"
                    :key="item.rowKey"
                    class="p-3 rounded-lg bg-slate-50/80 border border-slate-200 space-y-2.5"
                >
                    <div class="flex items-start justify-between gap-3">
                        <div class="flex items-start gap-3 min-w-0">
                            <!-- Photo Avatar or Initials -->
                            <a
                                v-if="item.raw.photo_url"
                                :href="item.raw.photo_url"
                                target="_blank"
                                rel="noopener"
                                title="Click to view full photo"
                                class="w-11 h-11 rounded-full overflow-hidden border border-slate-300 bg-white shrink-0 block"
                            >
                                <img
                                    :src="item.raw.photo_url"
                                    :alt="item.raw.full_name"
                                    class="w-full h-full object-cover"
                                />
                            </a>
                            <div
                                v-else
                                class="w-11 h-11 rounded-full border border-slate-300 bg-slate-200 text-slate-700 font-bold text-xs flex items-center justify-center shrink-0"
                            >
                                {{ initialsFor(item.raw.full_name) }}
                            </div>

                            <div class="space-y-1 min-w-0">
                                <div class="flex flex-wrap items-center gap-1.5">
                                    <Badge
                                        v-if="item.raw.record_code"
                                        variant="outline"
                                        class="font-mono text-[10px] bg-white"
                                    >
                                        {{ item.raw.record_code }}
                                    </Badge>
                                    <Badge
                                        :variant="
                                            item.kind === 'emergency'
                                                ? 'default'
                                                : 'secondary'
                                        "
                                        class="text-[10px]"
                                    >
                                        {{
                                            item.kind === "emergency"
                                                ? "Emergency"
                                                : "Dependent"
                                        }}
                                    </Badge>
                                    <span
                                        class="font-semibold text-slate-900 text-sm"
                                    >
                                        {{ item.raw.full_name }}
                                    </span>
                                    <span class="text-slate-600">
                                        ({{ item.raw.relationship }})
                                    </span>
                                    <Badge
                                        v-if="
                                            item.kind === 'emergency' &&
                                            item.raw.is_primary
                                        "
                                        variant="outline"
                                        class="text-[10px] bg-emerald-50 text-emerald-700 border-emerald-200"
                                    >
                                        Primary
                                    </Badge>
                                    <Badge
                                        v-if="
                                            item.kind === 'dependent' &&
                                            item.raw.is_beneficiary
                                        "
                                        variant="outline"
                                        class="text-[10px] bg-blue-50 text-blue-700 border-blue-200"
                                    >
                                        Beneficiary
                                    </Badge>
                                </div>

                                <div
                                    class="flex flex-wrap items-center gap-x-3 gap-y-1 text-slate-700"
                                >
                                    <span
                                        v-if="
                                            item.raw.phone ||
                                            (item.kind === 'emergency' &&
                                                item.raw.phone_masked)
                                        "
                                    >
                                        Phone:
                                        <strong class="font-mono">{{
                                            item.raw.phone ||
                                            item.raw.phone_masked
                                        }}</strong>
                                    </span>

                                    <span
                                        v-if="item.raw.identifier_number"
                                        class="px-1.5 py-0.5 rounded bg-white border border-slate-200 font-mono text-[11px]"
                                    >
                                        {{
                                            item.raw.identifier_type_label ||
                                            "ID"
                                        }}:
                                        <strong>{{
                                            item.raw.identifier_number
                                        }}</strong>
                                    </span>

                                    <span
                                        v-if="
                                            item.kind === 'dependent' &&
                                            item.raw.date_of_birth
                                        "
                                        class="text-slate-500"
                                    >
                                        DOB:
                                        {{ formatDate(item.raw.date_of_birth) }}
                                    </span>
                                </div>

                                <p
                                    v-if="item.raw.address"
                                    class="text-slate-600 break-words"
                                >
                                    Address: {{ item.raw.address }}
                                </p>
                            </div>
                        </div>

                        <div class="flex items-center gap-1.5 shrink-0">
                            <button
                                type="button"
                                class="px-2.5 py-1 text-xs font-medium rounded-md border border-slate-300 bg-white text-slate-700 hover:bg-slate-100 transition-colors"
                                @click="
                                    editingKey === item.rowKey
                                        ? cancelEdit()
                                        : startEdit(item.kind, item.raw)
                                "
                            >
                                {{
                                    editingKey === item.rowKey
                                        ? "Close"
                                        : "Edit"
                                }}
                            </button>
                            <button
                                type="button"
                                class="px-2.5 py-1 text-xs font-medium rounded-md border border-red-200 bg-white text-red-600 hover:bg-red-50 transition-colors"
                                @click="deleteRecord(item.kind, item.raw)"
                            >
                                Delete
                            </button>
                        </div>
                    </div>

                    <!-- Inline Edit / Update Form (Full CRUD including Photo & NID) -->
                    <form
                        v-if="editingKey === item.rowKey"
                        class="p-3 rounded-md bg-white border border-slate-300 space-y-2.5"
                        @submit.prevent="submitEdit(item.kind, item.raw.id)"
                    >
                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-2">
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
                                    Relationship *
                                </Label>
                                <select
                                    v-model="editForm.relationship"
                                    class="mt-0.5 h-8 w-full rounded-md border border-slate-300 px-2 text-xs bg-white"
                                >
                                    <option
                                        v-for="rel in relationshipOptions"
                                        :key="rel.id"
                                        :value="rel.name"
                                    >
                                        {{ rel.name }}
                                    </option>
                                </select>
                            </div>

                            <div>
                                <Label class="text-[11px] text-slate-600">
                                    Phone Number
                                    {{
                                        item.kind === "emergency" ||
                                        familySettings.require_dependent_phone
                                            ? "*"
                                            : ""
                                    }}
                                </Label>
                                <Input
                                    v-model="editForm.phone"
                                    class="mt-0.5 h-8 text-xs"
                                    :required="
                                        item.kind === 'emergency' ||
                                        familySettings.require_dependent_phone
                                    "
                                />
                                <p
                                    v-if="editForm.errors.phone"
                                    class="text-[11px] text-red-600 mt-0.5"
                                >
                                    {{ editForm.errors.phone }}
                                </p>
                            </div>

                            <div v-if="item.kind === 'dependent'">
                                <Label class="text-[11px] text-slate-600">
                                    Date of Birth
                                </Label>
                                <Input
                                    v-model="editForm.date_of_birth"
                                    type="date"
                                    class="mt-0.5 h-8 text-xs"
                                />
                            </div>

                            <div v-else class="flex items-end pb-1">
                                <label
                                    class="flex items-center gap-2 text-xs font-medium text-slate-700 cursor-pointer"
                                >
                                    <input
                                        v-model="editForm.is_primary"
                                        type="checkbox"
                                    />
                                    Primary Emergency Contact
                                </label>
                            </div>

                            <div>
                                <Label class="text-[11px] text-slate-600">
                                    ID Document Type (NID / etc.)
                                </Label>
                                <select
                                    v-model="editForm.identifier_type"
                                    class="mt-0.5 h-8 w-full rounded-md border border-slate-300 px-2 text-xs bg-white"
                                >
                                    <option
                                        v-for="idOpt in editIdTypesFor(
                                            item.raw.identifier_type || '',
                                        )"
                                        :key="idOpt.code"
                                        :value="idOpt.code"
                                    >
                                        {{ idOpt.name
                                        }}{{
                                            idOpt.is_active ? "" : " (Archived)"
                                        }}
                                    </option>
                                </select>
                            </div>

                            <div>
                                <Label class="text-[11px] text-slate-600">
                                    NID / ID Number
                                </Label>
                                <Input
                                    v-model="editForm.identifier_number"
                                    class="mt-0.5 h-8 text-xs font-mono"
                                    :required="
                                        familySettings.require_identifier
                                    "
                                />
                                <p
                                    v-if="editForm.errors.identifier_number"
                                    class="text-[11px] text-red-600 mt-0.5"
                                >
                                    {{ editForm.errors.identifier_number }}
                                </p>
                            </div>
                        </div>

                        <div>
                            <Label class="text-[11px] text-slate-600">
                                Residential Address
                            </Label>
                            <Input
                                v-model="editForm.address"
                                class="mt-0.5 h-8 text-xs"
                                :required="familySettings.require_address"
                            />
                            <p
                                v-if="editForm.errors.address"
                                class="text-[11px] text-red-600 mt-0.5"
                            >
                                {{ editForm.errors.address }}
                            </p>
                        </div>

                        <div
                            class="flex flex-wrap items-center justify-between gap-3 pt-1"
                        >
                            <div class="flex items-center gap-2.5">
                                <div
                                    v-if="editPhotoPreview || item.raw.photo_url"
                                    class="w-10 h-10 rounded-full overflow-hidden border border-slate-300 bg-slate-100 shrink-0"
                                >
                                    <img
                                        :src="
                                            editPhotoPreview ||
                                            item.raw.photo_url ||
                                            ''
                                        "
                                        alt="Photo"
                                        class="w-full h-full object-cover"
                                    />
                                </div>
                                <div>
                                    <Label class="text-[11px] text-slate-600 block">
                                        Replace / Upload Photo
                                    </Label>
                                    <input
                                        ref="editFileInputRef"
                                        type="file"
                                        accept="image/jpeg,image/png,image/webp"
                                        class="mt-0.5 text-[11px] text-slate-600 file:mr-2 file:py-1 file:px-2 file:rounded file:border file:border-slate-300 file:bg-slate-50 file:text-xs"
                                        @change="onEditPhotoChange"
                                    />
                                    <p
                                        v-if="editForm.errors.photo"
                                        class="text-[11px] text-red-600 mt-0.5"
                                    >
                                        {{ editForm.errors.photo }}
                                    </p>
                                </div>
                            </div>

                            <div class="flex flex-wrap items-center gap-3">
                                <label
                                    v-if="
                                        item.raw.has_photo && !editPhotoPreview
                                    "
                                    class="flex items-center gap-1.5 text-xs text-red-600 cursor-pointer"
                                >
                                    <input
                                        v-model="editForm.remove_photo"
                                        type="checkbox"
                                    />
                                    Remove current photo
                                </label>

                                <label
                                    v-if="item.kind === 'dependent'"
                                    class="flex items-center gap-1.5 text-xs text-slate-700 cursor-pointer"
                                >
                                    <input
                                        v-model="editForm.is_beneficiary"
                                        type="checkbox"
                                    />
                                    Beneficiary
                                </label>
                            </div>
                        </div>

                        <div class="flex items-center gap-2 pt-1">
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
                    v-if="combinedRows.length > 0"
                    class="flex flex-wrap items-center justify-between gap-2 pt-2 border-t border-slate-200 text-slate-600"
                >
                    <span>
                        Showing
                        <strong>{{ rangeStart }}–{{ rangeEnd }}</strong> of
                        <strong>{{ combinedRows.length }}</strong> · Page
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
