<script setup lang="ts">
import { computed, ref, watch } from "vue";
import { router, useForm, usePage } from "@inertiajs/vue3";
import { useDateTimeFormat } from "@/composables/useDateTimeFormat";
import { Button } from "@/components/ui/button";
import { Input } from "@/components/ui/input";
import { Label } from "@/components/ui/label";
import { Badge } from "@/components/ui/badge";

interface FamilyRecordRow {
    id: number;
    record_code?: string;
    name?: string;
    full_name: string;
    relationship?: string;
    relationship_name?: string | null;
    phone?: string;
    phone_masked?: string;
    address?: string;
    identifier_type?: string;
    identifier_type_label?: string;
    identifier_number?: string;
    date_of_birth?: string | null;
    is_primary?: boolean;
    is_beneficiary?: boolean;
    has_photo?: boolean;
    photo_url?: string | null;
}

const props = defineProps<{
    myEmployment: { id: number; uuid: string } | null;
    emergencyContacts: FamilyRecordRow[];
    dependents: FamilyRecordRow[];
    relationships: Array<{ id: number; code: string; name: string }>;
}>();

const inertiaPage = usePage();
const { formatDate } = useDateTimeFormat();

const siteSettings = computed(
    () => ((inertiaPage.props as any)?.siteSettings ?? {}) as Record<string, any>,
);
const familySettings = computed(() => {
    const raw = siteSettings.value.family_settings;
    return {
        org_prefix: String(raw?.org_prefix || siteSettings.value.org_prefix || "NSG"),
        require_address: Boolean(raw?.require_address ?? false),
        require_identifier: Boolean(raw?.require_identifier ?? false),
        require_dependent_phone: Boolean(raw?.require_dependent_phone ?? false),
        require_photo: Boolean(raw?.require_photo ?? false),
        max_photo_mb: Number(raw?.max_photo_mb ?? 5),
        active_identifier_types: Array.isArray(raw?.active_identifier_types) && raw.active_identifier_types.length
            ? raw.active_identifier_types
            : [
                  { code: "nid", name: "National ID (NID)" },
                  { code: "smart_nid", name: "Smart NID Card" },
                  { code: "birth_certificate", name: "Birth Certificate" },
                  { code: "passport", name: "Passport" },
                  { code: "driving_license", name: "Driving License" },
              ],
    };
});

const relationshipOptions = computed(() =>
    props.relationships?.length
        ? props.relationships
        : [
              { id: 1, code: "spouse", name: "Spouse" },
              { id: 2, code: "child", name: "Child" },
              { id: 3, code: "parent", name: "Parent" },
              { id: 4, code: "sibling", name: "Sibling" },
          ],
);

const createFileRef = ref<HTMLInputElement | null>(null);
const createForm = useForm({
    type: "emergency" as "emergency" | "dependent",
    full_name: "",
    relationship: relationshipOptions.value[0]?.name ?? "Spouse",
    phone: "",
    address: "",
    identifier_type:
        familySettings.value.active_identifier_types[0]?.code ?? "nid",
    identifier_number: "",
    date_of_birth: "",
    is_primary: true,
    is_beneficiary: true,
    photo: null as File | null,
});

const onCreatePhoto = (e: Event): void => {
    createForm.photo = (e.target as HTMLInputElement).files?.[0] ?? null;
};

const submitCreate = (): void => {
    createForm.post("/ess/profile/family", {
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
            if (createFileRef.value) createFileRef.value.value = "";
        },
    });
};

// Edit / Update request state
const editingKey = ref<string | null>(null);
const editForm = useForm({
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
    photo: null as File | null,
});

const startEdit = (
    kind: "emergency" | "dependent",
    raw: FamilyRecordRow,
): void => {
    editingKey.value = `${kind}-${raw.id}`;
    editForm.clearErrors();
    editForm.full_name = String(raw.full_name ?? raw.name ?? "");
    editForm.relationship = String(
        raw.relationship ??
            raw.relationship_name ??
            relationshipOptions.value[0]?.name ??
            "Spouse",
    );
    editForm.phone = String(raw.phone ?? raw.phone_masked ?? "");
    editForm.address = String(raw.address ?? "");
    editForm.identifier_type =
        String(raw.identifier_type || "") ||
        (familySettings.value.active_identifier_types[0]?.code ?? "nid");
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

const onEditPhoto = (e: Event): void => {
    const f = (e.target as HTMLInputElement).files?.[0] ?? null;
    editForm.photo = f;
    if (f) editForm.remove_photo = false;
};

const submitEdit = (kind: "emergency" | "dependent", id: number): void => {
    editForm.post(`/ess/profile/family/${kind}/${id}`, {
        forceFormData: true,
        preserveScroll: true,
        onSuccess: () => {
            editingKey.value = null;
        },
    });
};

const requestDelete = (
    kind: "emergency" | "dependent",
    raw: FamilyRecordRow,
): void => {
    const displayName = raw.full_name || raw.name || "this record";
    if (
        !confirm(
            `Submit removal request for ${displayName}? It will take effect once approved by Global Admin, HR, or your Manager.`,
        )
    ) {
        return;
    }
    router.delete(`/ess/profile/family/${kind}/${raw.id}`, {
        preserveScroll: true,
    });
};

// Search & Pagination
const search = ref("");
const currentPage = ref(1);
const configuredPerPage = computed(() =>
    Math.max(5, Number(siteSettings.value.pagination_per_page || 15)),
);
const pageSize = ref(configuredPerPage.value);
watch(configuredPerPage, (v) => {
    pageSize.value = v;
});

const combinedRows = computed(() => {
    const ecs = (props.emergencyContacts ?? []).map((ec) => ({
        rowKey: `emergency-${ec.id}`,
        kind: "emergency" as const,
        raw: ec,
        text: `emergency ${ec.record_code ?? ""} ${ec.full_name ?? ec.name ?? ""} ${ec.relationship ?? ec.relationship_name ?? ""} ${ec.phone ?? ""} ${ec.address ?? ""} ${ec.identifier_number ?? ""}`.toLowerCase(),
    }));
    const deps = (props.dependents ?? []).map((d) => ({
        rowKey: `dependent-${d.id}`,
        kind: "dependent" as const,
        raw: d,
        text: `dependent ${d.record_code ?? ""} ${d.full_name} ${d.relationship ?? d.relationship_name ?? ""} ${d.phone ?? ""} ${d.address ?? ""} ${d.identifier_number ?? ""}`.toLowerCase(),
    }));
    const all = [...ecs, ...deps];
    const q = search.value.trim().toLowerCase();
    return q ? all.filter((r) => r.text.includes(q)) : all;
});

const totalPages = computed(() =>
    Math.max(1, Math.ceil(combinedRows.value.length / pageSize.value)),
);
const pagedRows = computed(() => {
    const safe = Math.min(Math.max(1, currentPage.value), totalPages.value);
    const start = (safe - 1) * pageSize.value;
    return combinedRows.value.slice(start, start + pageSize.value);
});
</script>

<template>
    <div class="grid grid-cols-1 lg:grid-cols-12 gap-6 items-start">
        <!-- Request New Emergency Contact / Dependent -->
        <form
            class="lg:col-span-5 rounded-lg border bg-slate-50/70 p-3.5 space-y-2.5"
            @submit.prevent="submitCreate"
        >
            <div class="flex flex-wrap items-center justify-between gap-2">
                <p class="font-semibold text-slate-900">
                    Add Emergency Contact / Dependent
                </p>
                <Badge variant="secondary" class="text-[10px]">
                    Requires HR / Manager Approval
                </Badge>
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-2 gap-2">
                <div>
                    <Label class="text-[11px]">Record Type *</Label>
                    <select
                        v-model="createForm.type"
                        class="mt-0.5 h-8 w-full rounded-md border border-slate-300 px-2 bg-white"
                    >
                        <option value="emergency">Emergency Contact</option>
                        <option value="dependent">
                            Dependent / Beneficiary
                        </option>
                    </select>
                </div>

                <div>
                    <Label class="text-[11px]">Relationship *</Label>
                    <select
                        v-model="createForm.relationship"
                        class="mt-0.5 h-8 w-full rounded-md border border-slate-300 px-2 bg-white"
                    >
                        <option
                            v-for="r in relationshipOptions"
                            :key="r.id"
                            :value="r.name"
                        >
                            {{ r.name }}
                        </option>
                    </select>
                </div>

                <div class="col-span-2">
                    <Label class="text-[11px]">Full Name *</Label>
                    <Input
                        v-model="createForm.full_name"
                        placeholder="Full legal name"
                        class="mt-0.5 h-8 bg-white"
                        required
                    />
                    <p
                        v-if="createForm.errors.full_name"
                        class="text-[11px] text-red-600 mt-0.5"
                    >
                        {{ createForm.errors.full_name }}
                    </p>
                </div>

                <div>
                    <Label class="text-[11px]">
                        Phone Number
                        {{
                            createForm.type === "emergency" ||
                            familySettings.require_dependent_phone
                                ? "*"
                                : ""
                        }}
                    </Label>
                    <Input
                        v-model="createForm.phone"
                        placeholder="+880 17XX..."
                        class="mt-0.5 h-8 bg-white"
                        :required="
                            createForm.type === 'emergency' ||
                            familySettings.require_dependent_phone
                        "
                    />
                </div>

                <div v-if="createForm.type === 'dependent'">
                    <Label class="text-[11px]">Date of Birth</Label>
                    <Input
                        v-model="createForm.date_of_birth"
                        type="date"
                        class="mt-0.5 h-8 bg-white"
                    />
                </div>
                <div v-else class="flex items-end pb-1">
                    <label class="flex items-center gap-1.5 cursor-pointer">
                        <input
                            v-model="createForm.is_primary"
                            type="checkbox"
                        />
                        <span>Primary Contact</span>
                    </label>
                </div>

                <div>
                    <Label class="text-[11px]">ID Document Type</Label>
                    <select
                        v-model="createForm.identifier_type"
                        class="mt-0.5 h-8 w-full rounded-md border border-slate-300 px-2 bg-white"
                    >
                        <option
                            v-for="idOpt in familySettings.active_identifier_types"
                            :key="idOpt.code"
                            :value="idOpt.code"
                        >
                            {{ idOpt.name }}
                        </option>
                    </select>
                </div>

                <div>
                    <Label class="text-[11px]">
                        NID / ID Number
                        {{ familySettings.require_identifier ? "*" : "" }}
                    </Label>
                    <Input
                        v-model="createForm.identifier_number"
                        placeholder="NID / Passport / Birth Cert #"
                        class="mt-0.5 h-8 font-mono bg-white"
                        :required="familySettings.require_identifier"
                    />
                </div>

                <div class="col-span-2">
                    <Label class="text-[11px]">
                        Residential Address
                        {{ familySettings.require_address ? "*" : "" }}
                    </Label>
                    <Input
                        v-model="createForm.address"
                        placeholder="House / Street, Area, City"
                        class="mt-0.5 h-8 bg-white"
                        :required="familySettings.require_address"
                    />
                </div>

                <div class="col-span-2">
                    <Label class="text-[11px]">
                        Photo (JPG/PNG/WEBP, max
                        {{ familySettings.max_photo_mb }} MB){{
                            familySettings.require_photo ? " *" : ""
                        }}
                    </Label>
                    <input
                        ref="createFileRef"
                        type="file"
                        accept="image/jpeg,image/png,image/webp"
                        class="mt-1 block w-full text-[11px]"
                        :required="familySettings.require_photo"
                        @change="onCreatePhoto"
                    />
                </div>
            </div>

            <Button
                type="submit"
                size="sm"
                :disabled="createForm.processing || !myEmployment"
            >
                {{
                    createForm.processing
                        ? "Submitting..."
                        : "Submit Addition for Approval"
                }}
            </Button>
        </form>

        <!-- Saved Emergency Contacts & Dependents (Edit / Remove require Approval) -->
        <div class="lg:col-span-7 space-y-2.5">
            <div class="flex flex-wrap items-center justify-between gap-2">
                <p class="font-semibold text-slate-900">
                    Registered Emergency Contacts &amp; Dependents ({{
                        combinedRows.length
                    }})
                </p>
                <Input
                    v-model="search"
                    placeholder="Filter name, phone, NID..."
                    class="h-8 w-52 text-xs"
                    @input="currentPage = 1"
                />
            </div>

            <div
                v-if="pagedRows.length === 0"
                class="p-4 rounded-lg border bg-slate-50 text-center text-slate-500"
            >
                No emergency contacts or dependents registered yet.
            </div>

            <div
                v-for="item in pagedRows"
                :key="item.rowKey"
                class="p-3 rounded-lg border bg-slate-50/80 space-y-2.5"
            >
                <div class="flex items-start justify-between gap-3">
                    <div class="flex items-start gap-2.5 min-w-0">
                        <a
                            v-if="item.raw.photo_url"
                            :href="item.raw.photo_url"
                            target="_blank"
                            rel="noopener"
                            class="w-10 h-10 rounded-full overflow-hidden border bg-white shrink-0 block"
                        >
                            <img
                                :src="item.raw.photo_url"
                                :alt="item.raw.full_name || item.raw.name"
                                class="w-full h-full object-cover"
                            />
                        </a>
                        <div
                            v-else
                            class="w-10 h-10 rounded-full border bg-slate-200 text-slate-700 font-bold flex items-center justify-center shrink-0"
                        >
                            {{
                                String(
                                    item.raw.full_name || item.raw.name || "?",
                                )
                                    .slice(0, 2)
                                    .toUpperCase()
                            }}
                        </div>

                        <div class="space-y-0.5 min-w-0">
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
                                <strong class="text-slate-900">
                                    {{ item.raw.full_name || item.raw.name }}
                                </strong>
                                <span class="text-slate-600">
                                    ({{
                                        item.raw.relationship ||
                                        item.raw.relationship_name
                                    }})
                                </span>
                            </div>

                            <p class="text-slate-600">
                                <span v-if="item.raw.phone">
                                    Phone:
                                    <span class="font-mono">{{
                                        item.raw.phone
                                    }}</span>
                                </span>
                                <span
                                    v-if="item.raw.identifier_number"
                                    class="ml-2 font-mono"
                                >
                                    ·
                                    {{
                                        item.raw.identifier_type_label || "ID"
                                    }}: {{ item.raw.identifier_number }}
                                </span>
                                <span
                                    v-if="item.raw.date_of_birth"
                                    class="ml-2"
                                >
                                    · DOB:
                                    {{ formatDate(item.raw.date_of_birth) }}
                                </span>
                            </p>

                            <p v-if="item.raw.address" class="text-slate-500">
                                Address: {{ item.raw.address }}
                            </p>
                        </div>
                    </div>

                    <div class="flex items-center gap-1.5 shrink-0">
                        <Button
                            type="button"
                            size="sm"
                            variant="outline"
                            class="h-7 px-2.5 text-xs"
                            @click="
                                editingKey === item.rowKey
                                    ? (editingKey = null)
                                    : startEdit(item.kind, item.raw)
                            "
                        >
                            {{ editingKey === item.rowKey ? "Close" : "Edit" }}
                        </Button>
                        <Button
                            type="button"
                            size="sm"
                            variant="outline"
                            class="h-7 px-2.5 text-xs text-red-600 border-red-200 hover:bg-red-50"
                            @click="requestDelete(item.kind, item.raw)"
                        >
                            Remove
                        </Button>
                    </div>
                </div>

                <!-- Inline Edit Form (Submits Change Request for Approval) -->
                <form
                    v-if="editingKey === item.rowKey"
                    class="p-3 rounded-md border border-amber-300 bg-white space-y-2.5"
                    @submit.prevent="submitEdit(item.kind, item.raw.id)"
                >
                    <p class="text-[11px] font-medium text-amber-800">
                        Changes below will be sent to Global Admin / HR / your
                        Manager for approval before updating your official
                        record.
                    </p>
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-2">
                        <div>
                            <Label class="text-[11px]">Full Name *</Label>
                            <Input
                                v-model="editForm.full_name"
                                class="mt-0.5 h-8"
                                required
                            />
                        </div>
                        <div>
                            <Label class="text-[11px]">Relationship *</Label>
                            <select
                                v-model="editForm.relationship"
                                class="mt-0.5 h-8 w-full rounded-md border border-slate-300 px-2 bg-white"
                            >
                                <option
                                    v-for="r in relationshipOptions"
                                    :key="r.id"
                                    :value="r.name"
                                >
                                    {{ r.name }}
                                </option>
                            </select>
                        </div>
                        <div>
                            <Label class="text-[11px]">Phone Number</Label>
                            <Input
                                v-model="editForm.phone"
                                class="mt-0.5 h-8"
                                :required="item.kind === 'emergency'"
                            />
                        </div>
                        <div>
                            <Label class="text-[11px]">ID Document Type</Label>
                            <select
                                v-model="editForm.identifier_type"
                                class="mt-0.5 h-8 w-full rounded-md border border-slate-300 px-2 bg-white"
                            >
                                <option
                                    v-for="idOpt in familySettings.active_identifier_types"
                                    :key="idOpt.code"
                                    :value="idOpt.code"
                                >
                                    {{ idOpt.name }}
                                </option>
                            </select>
                        </div>
                        <div>
                            <Label class="text-[11px]">NID / ID Number</Label>
                            <Input
                                v-model="editForm.identifier_number"
                                class="mt-0.5 h-8 font-mono"
                            />
                        </div>
                        <div v-if="item.kind === 'dependent'">
                            <Label class="text-[11px]">Date of Birth</Label>
                            <Input
                                v-model="editForm.date_of_birth"
                                type="date"
                                class="mt-0.5 h-8"
                            />
                        </div>
                        <div class="sm:col-span-2">
                            <Label class="text-[11px]">
                                Residential Address
                            </Label>
                            <Input
                                v-model="editForm.address"
                                class="mt-0.5 h-8"
                            />
                        </div>
                        <div class="sm:col-span-2 flex flex-wrap items-center justify-between gap-2">
                            <div>
                                <Label class="text-[11px] block">
                                    Replace / Upload Photo
                                </Label>
                                <input
                                    type="file"
                                    accept="image/jpeg,image/png,image/webp"
                                    class="mt-0.5 text-[11px]"
                                    @change="onEditPhoto"
                                />
                            </div>
                            <label
                                v-if="item.raw.has_photo"
                                class="flex items-center gap-1.5 text-red-600 cursor-pointer"
                            >
                                <input
                                    v-model="editForm.remove_photo"
                                    type="checkbox"
                                />
                                Remove existing photo
                            </label>
                        </div>
                    </div>
                    <div class="flex items-center gap-2">
                        <Button
                            type="submit"
                            size="sm"
                            :disabled="editForm.processing"
                        >
                            Submit Update for Approval
                        </Button>
                        <Button
                            type="button"
                            size="sm"
                            variant="outline"
                            @click="editingKey = null"
                        >
                            Cancel
                        </Button>
                    </div>
                </form>
            </div>

            <!-- Pagination Footer -->
            <div
                v-if="combinedRows.length > 0"
                class="flex flex-wrap items-center justify-between gap-2 pt-2 border-t text-slate-600"
            >
                <span>
                    Page <strong>{{ currentPage }}</strong> of
                    <strong>{{ totalPages }}</strong> ({{
                        combinedRows.length
                    }}
                    records)
                </span>
                <div class="flex items-center gap-1.5">
                    <select
                        v-model.number="pageSize"
                        class="h-7 rounded border border-slate-300 px-1.5 text-xs bg-white"
                        @change="currentPage = 1"
                    >
                        <option :value="5">5 / page</option>
                        <option :value="15">15 / page</option>
                        <option :value="25">25 / page</option>
                    </select>
                    <Button
                        type="button"
                        size="sm"
                        variant="outline"
                        class="h-7 px-2.5 text-xs"
                        :disabled="currentPage <= 1"
                        @click="currentPage--"
                    >
                        Prev
                    </Button>
                    <Button
                        type="button"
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
    </div>
</template>
