<script setup lang="ts">
import { computed, ref, watch } from "vue";
import { router, useForm } from "@inertiajs/vue3";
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

interface IdTypeItem {
    code: string;
    name: string;
    is_active: boolean;
}

interface RelationshipItem {
    id: number;
    code: string;
    name: string;
    usage_count: number;
}

interface FamilySettingsPayload {
    org_prefix: string;
    ec_max_count: number;
    dep_max_count: number;
    require_address: boolean;
    require_identifier: boolean;
    require_dependent_phone: boolean;
    require_photo: boolean;
    max_photo_mb: number;
    identifier_types: IdTypeItem[];
    relationships: RelationshipItem[];
}

interface LogRow {
    id: number;
    ref_code: string;
    actor_name: string;
    ip_address: string;
    occurred_at: string;
    summary: string;
}

const props = defineProps<{
    familySettings?: FamilySettingsPayload | null;
    familyLogs?: LogRow[];
    perPage?: number;
}>();

const rulesForm = useForm({
    family_ec_max_count: Number(props.familySettings?.ec_max_count ?? 5),
    family_dep_max_count: Number(props.familySettings?.dep_max_count ?? 10),
    family_max_photo_mb: Number(props.familySettings?.max_photo_mb ?? 5),
    family_require_address: Boolean(
        props.familySettings?.require_address ?? false,
    ),
    family_require_identifier: Boolean(
        props.familySettings?.require_identifier ?? false,
    ),
    family_require_dependent_phone: Boolean(
        props.familySettings?.require_dependent_phone ?? false,
    ),
    family_require_photo: Boolean(props.familySettings?.require_photo ?? false),
});

watch(
    () => props.familySettings,
    (val) => {
        if (!val) return;
        rulesForm.family_ec_max_count = Number(val.ec_max_count ?? 5);
        rulesForm.family_dep_max_count = Number(val.dep_max_count ?? 10);
        rulesForm.family_max_photo_mb = Number(val.max_photo_mb ?? 5);
        rulesForm.family_require_address = Boolean(val.require_address);
        rulesForm.family_require_identifier = Boolean(val.require_identifier);
        rulesForm.family_require_dependent_phone = Boolean(
            val.require_dependent_phone,
        );
        rulesForm.family_require_photo = Boolean(val.require_photo);
    },
);

const submitRules = (): void => {
    rulesForm.post("/administration/settings/family-records/rules", {
        preserveScroll: true,
    });
};

// ID Document Types (NID / Passport / Birth Cert / etc.) CRUD
const addIdForm = useForm({
    name: "",
    code: "",
    is_active: true,
});

const submitAddIdType = (): void => {
    addIdForm.post("/administration/settings/family-records/id-types", {
        preserveScroll: true,
        onSuccess: () => addIdForm.reset("name", "code"),
    });
};

const editingIdCode = ref<string | null>(null);
const editIdForm = useForm({
    name: "",
    is_active: true,
});

const startEditIdType = (item: IdTypeItem): void => {
    editingIdCode.value = item.code;
    editIdForm.clearErrors();
    editIdForm.name = item.name;
    editIdForm.is_active = item.is_active;
};

const submitEditIdType = (code: string): void => {
    editIdForm.patch(
        `/administration/settings/family-records/id-types/${code}`,
        {
            preserveScroll: true,
            onSuccess: () => {
                editingIdCode.value = null;
            },
        },
    );
};

const deleteIdType = (item: IdTypeItem): void => {
    if (!confirm(`Delete ID document type '${item.name}' (${item.code})?`)) {
        return;
    }
    router.delete(
        `/administration/settings/family-records/id-types/${item.code}`,
        {
            preserveScroll: true,
        },
    );
};

// Relationships CRUD
const addRelForm = useForm({
    name: "",
    code: "",
});

const submitAddRelationship = (): void => {
    addRelForm.post("/administration/settings/family-records/relationships", {
        preserveScroll: true,
        onSuccess: () => addRelForm.reset("name", "code"),
    });
};

const editingRelId = ref<number | null>(null);
const editRelForm = useForm({
    name: "",
});

const startEditRelationship = (item: RelationshipItem): void => {
    editingRelId.value = item.id;
    editRelForm.clearErrors();
    editRelForm.name = item.name;
};

const submitEditRelationship = (id: number): void => {
    editRelForm.patch(
        `/administration/settings/family-records/relationships/${id}`,
        {
            preserveScroll: true,
            onSuccess: () => {
                editingRelId.value = null;
            },
        },
    );
};

const deleteRelationship = (item: RelationshipItem): void => {
    if (!confirm(`Delete relationship option '${item.name}'?`)) return;
    router.delete(
        `/administration/settings/family-records/relationships/${item.id}`,
        {
            preserveScroll: true,
        },
    );
};

// Pagination for ID Types
const idSearch = ref("");
const idPage = ref(1);
const idPageSize = ref<number>(Math.max(5, Number(props.perPage || 15)));

const filteredIdTypes = computed(() => {
    const all = props.familySettings?.identifier_types ?? [];
    const q = idSearch.value.trim().toLowerCase();
    return q
        ? all.filter((t) => `${t.name} ${t.code}`.toLowerCase().includes(q))
        : all;
});
const idTotalPages = computed(() =>
    Math.max(1, Math.ceil(filteredIdTypes.value.length / idPageSize.value)),
);
const pagedIdTypes = computed(() => {
    const safe = Math.min(Math.max(1, idPage.value), idTotalPages.value);
    const start = (safe - 1) * idPageSize.value;
    return filteredIdTypes.value.slice(start, start + idPageSize.value);
});
const idRangeStart = computed(() =>
    filteredIdTypes.value.length === 0
        ? 0
        : (idPage.value - 1) * idPageSize.value + 1,
);
const idRangeEnd = computed(() =>
    Math.min(filteredIdTypes.value.length, idPage.value * idPageSize.value),
);

// Pagination for Relationships
const relSearch = ref("");
const relPage = ref(1);
const relPageSize = ref<number>(Math.max(5, Number(props.perPage || 15)));

const filteredRelationships = computed(() => {
    const all = props.familySettings?.relationships ?? [];
    const q = relSearch.value.trim().toLowerCase();
    return q
        ? all.filter((r) => `${r.name} ${r.code}`.toLowerCase().includes(q))
        : all;
});
const relTotalPages = computed(() =>
    Math.max(
        1,
        Math.ceil(filteredRelationships.value.length / relPageSize.value),
    ),
);
const pagedRelationships = computed(() => {
    const safe = Math.min(Math.max(1, relPage.value), relTotalPages.value);
    const start = (safe - 1) * relPageSize.value;
    return filteredRelationships.value.slice(start, start + relPageSize.value);
});
const relRangeStart = computed(() =>
    filteredRelationships.value.length === 0
        ? 0
        : (relPage.value - 1) * relPageSize.value + 1,
);
const relRangeEnd = computed(() =>
    Math.min(
        filteredRelationships.value.length,
        relPage.value * relPageSize.value,
    ),
);

// Pagination for Audit Logs
const logSearch = ref("");
const logPage = ref(1);
const logPageSize = ref<number>(Math.max(5, Number(props.perPage || 15)));
const filteredLogs = computed(() => {
    const list = props.familyLogs ?? [];
    const q = logSearch.value.trim().toLowerCase();
    return q
        ? list.filter((l) =>
              `${l.ref_code} ${l.actor_name} ${l.summary}`
                  .toLowerCase()
                  .includes(q),
          )
        : list;
});
const logTotalPages = computed(() =>
    Math.max(1, Math.ceil(filteredLogs.value.length / logPageSize.value)),
);
const pagedLogs = computed(() => {
    const safe = Math.min(Math.max(1, logPage.value), logTotalPages.value);
    const start = (safe - 1) * logPageSize.value;
    return filteredLogs.value.slice(start, start + logPageSize.value);
});
const logRangeStart = computed(() =>
    filteredLogs.value.length === 0
        ? 0
        : (logPage.value - 1) * logPageSize.value + 1,
);
const logRangeEnd = computed(() =>
    Math.min(filteredLogs.value.length, logPage.value * logPageSize.value),
);

watch(
    () => props.perPage,
    (v) => {
        if (v && v > 0) {
            idPageSize.value = v;
            relPageSize.value = v;
            logPageSize.value = v;
        }
    },
);
</script>

<template>
    <div class="space-y-6">
        <!-- Top Row: Field Requirement Rules + ID Document Types (NID / etc.) -->
        <div class="grid grid-cols-1 lg:grid-cols-12 gap-6 items-start">
            <Card class="lg:col-span-5">
                <CardHeader class="pb-3">
                    <CardTitle class="text-base">
                        Collection Rules &amp; Required Fields
                    </CardTitle>
                    <CardDescription class="text-xs">
                        Record prefixes follow your org prefix:
                        <code class="font-mono font-semibold"
                            >{{
                                familySettings?.org_prefix || "NSG"
                            }}-EC-0001</code
                        >
                        and
                        <code class="font-mono font-semibold"
                            >{{
                                familySettings?.org_prefix || "NSG"
                            }}-DEP-0001</code
                        >.
                    </CardDescription>
                </CardHeader>
                <CardContent>
                    <form class="space-y-3 text-xs" @submit.prevent="submitRules">
                        <div class="grid grid-cols-1 sm:grid-cols-3 gap-2">
                            <div>
                                <Label class="text-xs">Max Emergency</Label>
                                <Input
                                    v-model.number="
                                        rulesForm.family_ec_max_count
                                    "
                                    type="number"
                                    min="0"
                                    max="50"
                                    class="mt-1 font-mono"
                                    required
                                />
                            </div>
                            <div>
                                <Label class="text-xs">Max Dependents</Label>
                                <Input
                                    v-model.number="
                                        rulesForm.family_dep_max_count
                                    "
                                    type="number"
                                    min="0"
                                    max="50"
                                    class="mt-1 font-mono"
                                    required
                                />
                            </div>
                            <div>
                                <Label class="text-xs">Max Photo (MB)</Label>
                                <Input
                                    v-model.number="
                                        rulesForm.family_max_photo_mb
                                    "
                                    type="number"
                                    min="1"
                                    max="15"
                                    class="mt-1 font-mono"
                                    required
                                />
                            </div>
                        </div>
                        <p class="text-[11px] text-slate-500">
                            Set Max Emergency or Max Dependents to
                            <code>0</code> for unlimited records.
                        </p>

                        <div
                            class="space-y-2 rounded-lg border border-slate-200 bg-slate-50 p-3"
                        >
                            <label
                                class="flex items-center gap-2 cursor-pointer"
                            >
                                <input
                                    v-model="rulesForm.family_require_address"
                                    type="checkbox"
                                />
                                <span
                                    >Require <strong>Residential Address</strong>
                                    on all records</span
                                >
                            </label>

                            <label
                                class="flex items-center gap-2 cursor-pointer"
                            >
                                <input
                                    v-model="
                                        rulesForm.family_require_identifier
                                    "
                                    type="checkbox"
                                />
                                <span
                                    >Require
                                    <strong>NID / Government ID Number</strong>
                                    on all records</span
                                >
                            </label>

                            <label
                                class="flex items-center gap-2 cursor-pointer"
                            >
                                <input
                                    v-model="
                                        rulesForm.family_require_dependent_phone
                                    "
                                    type="checkbox"
                                />
                                <span
                                    >Require <strong>Phone Number</strong> on
                                    Dependents (always required on Emergency
                                    Contacts)</span
                                >
                            </label>

                            <label
                                class="flex items-center gap-2 cursor-pointer"
                            >
                                <input
                                    v-model="rulesForm.family_require_photo"
                                    type="checkbox"
                                />
                                <span
                                    >Require <strong>Photo Upload</strong> when
                                    creating new records</span
                                >
                            </label>
                        </div>

                        <Button
                            type="submit"
                            size="sm"
                            :disabled="rulesForm.processing"
                        >
                            {{
                                rulesForm.processing
                                    ? "Saving..."
                                    : "Save Collection Rules"
                            }}
                        </Button>
                    </form>
                </CardContent>
            </Card>

            <!-- ID Document Types (NID / Passport / Birth Certificate / etc.) -->
            <Card class="lg:col-span-7">
                <CardHeader class="pb-3">
                    <div class="flex flex-wrap items-center justify-between gap-2">
                        <div>
                            <CardTitle class="text-base">
                                ID Document Types — NID, Passport, Birth Cert
                                ({{ filteredIdTypes.length }})
                            </CardTitle>
                            <CardDescription class="text-xs">
                                Manage dropdown options for collecting NID or
                                other ID numbers on Emergency Contacts &amp;
                                Dependents.
                            </CardDescription>
                        </div>
                        <Input
                            v-model="idSearch"
                            placeholder="Filter ID types..."
                            class="h-8 w-44 text-xs"
                            @input="idPage = 1"
                        />
                    </div>
                </CardHeader>
                <CardContent class="space-y-3 text-xs">
                    <form
                        class="grid grid-cols-1 sm:grid-cols-12 gap-2 p-2.5 rounded-lg border bg-slate-50"
                        @submit.prevent="submitAddIdType"
                    >
                        <div class="sm:col-span-5">
                            <Input
                                v-model="addIdForm.name"
                                placeholder="e.g. National ID (NID) / Iqama"
                                class="h-8 text-xs bg-white"
                                required
                            />
                        </div>
                        <div class="sm:col-span-4">
                            <Input
                                v-model="addIdForm.code"
                                placeholder="Code (optional)"
                                class="h-8 text-xs font-mono bg-white"
                            />
                        </div>
                        <div class="sm:col-span-3">
                            <Button
                                type="submit"
                                size="sm"
                                class="h-8 w-full"
                                :disabled="addIdForm.processing"
                            >
                                Add ID Type
                            </Button>
                        </div>
                    </form>

                    <div class="space-y-2">
                        <div
                            v-for="item in pagedIdTypes"
                            :key="item.code"
                            class="p-2.5 rounded-lg bg-slate-50/80 border border-slate-200 space-y-2"
                        >
                            <div
                                class="flex flex-wrap items-center justify-between gap-2"
                            >
                                <div class="flex items-center gap-2">
                                    <span class="font-semibold text-slate-900">{{
                                        item.name
                                    }}</span>
                                    <Badge
                                        variant="outline"
                                        class="font-mono text-[10px]"
                                    >
                                        {{ item.code }}
                                    </Badge>
                                    <Badge
                                        :variant="
                                            item.is_active
                                                ? 'default'
                                                : 'secondary'
                                        "
                                        class="text-[10px]"
                                    >
                                        {{
                                            item.is_active ? "Active" : "Hidden"
                                        }}
                                    </Badge>
                                </div>
                                <div class="flex items-center gap-1.5">
                                    <button
                                        type="button"
                                        class="px-2.5 py-1 text-xs font-medium rounded-md border border-slate-300 bg-white text-slate-700 hover:bg-slate-100"
                                        @click="
                                            editingIdCode === item.code
                                                ? (editingIdCode = null)
                                                : startEditIdType(item)
                                        "
                                    >
                                        {{
                                            editingIdCode === item.code
                                                ? "Close"
                                                : "Edit"
                                        }}
                                    </button>
                                    <button
                                        type="button"
                                        class="px-2.5 py-1 text-xs font-medium rounded-md border border-red-200 bg-white text-red-600 hover:bg-red-50"
                                        @click="deleteIdType(item)"
                                    >
                                        Delete
                                    </button>
                                </div>
                            </div>

                            <form
                                v-if="editingIdCode === item.code"
                                class="flex flex-wrap items-center gap-2 p-2 rounded bg-white border"
                                @submit.prevent="submitEditIdType(item.code)"
                            >
                                <Input
                                    v-model="editIdForm.name"
                                    class="h-8 text-xs flex-1 min-w-[10rem]"
                                    required
                                />
                                <label class="flex items-center gap-1.5">
                                    <input
                                        v-model="editIdForm.is_active"
                                        type="checkbox"
                                    />
                                    Active
                                </label>
                                <Button type="submit" size="sm">Save</Button>
                            </form>
                        </div>
                    </div>

                    <div
                        v-if="filteredIdTypes.length > 0"
                        class="flex flex-wrap items-center justify-between gap-2 pt-2 border-t text-slate-600"
                    >
                        <span>
                            Showing
                            <strong>{{ idRangeStart }}–{{ idRangeEnd }}</strong>
                            of <strong>{{ filteredIdTypes.length }}</strong> ·
                            Page <strong>{{ idPage }}</strong> of
                            <strong>{{ idTotalPages }}</strong>
                        </span>
                        <div class="flex items-center gap-1.5">
                            <select
                                v-model.number="idPageSize"
                                class="h-7 rounded border border-slate-300 px-1.5 text-xs bg-white"
                                @change="idPage = 1"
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
                                :disabled="idPage <= 1"
                                @click="idPage--"
                            >
                                Prev
                            </Button>
                            <Button
                                size="sm"
                                variant="outline"
                                class="h-7 px-2.5 text-xs"
                                :disabled="idPage >= idTotalPages"
                                @click="idPage++"
                            >
                                Next
                            </Button>
                        </div>
                    </div>
                </CardContent>
            </Card>
        </div>

        <!-- Relationship Options CRUD -->
        <Card>
            <CardHeader class="pb-3">
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <div>
                        <CardTitle class="text-base">
                            Family &amp; Emergency Relationship Options ({{
                                filteredRelationships.length
                            }})
                        </CardTitle>
                        <CardDescription class="text-xs">
                            Manage relationship choices (Spouse, Child, Parent,
                            Sibling, Legal Guardian, etc.) shared across
                            Emergency Contacts &amp; Dependents.
                        </CardDescription>
                    </div>
                    <Input
                        v-model="relSearch"
                        placeholder="Search relationships..."
                        class="h-8 w-48 text-xs"
                        @input="relPage = 1"
                    />
                </div>
            </CardHeader>
            <CardContent class="space-y-3 text-xs">
                <form
                    class="grid grid-cols-1 sm:grid-cols-12 gap-2 p-2.5 rounded-lg border bg-slate-50"
                    @submit.prevent="submitAddRelationship"
                >
                    <div class="sm:col-span-6">
                        <Input
                            v-model="addRelForm.name"
                            placeholder="Relationship Name (e.g. Father / Mother / Spouse)"
                            class="h-8 text-xs bg-white"
                            required
                        />
                    </div>
                    <div class="sm:col-span-4">
                        <Input
                            v-model="addRelForm.code"
                            placeholder="Code (optional)"
                            class="h-8 text-xs font-mono bg-white"
                        />
                    </div>
                    <div class="sm:col-span-2">
                        <Button
                            type="submit"
                            size="sm"
                            class="h-8 w-full"
                            :disabled="addRelForm.processing"
                        >
                            Add Option
                        </Button>
                    </div>
                </form>

                <div class="grid grid-cols-1 md:grid-cols-2 gap-2">
                    <div
                        v-for="rel in pagedRelationships"
                        :key="rel.id"
                        class="p-2.5 rounded-lg bg-slate-50/80 border border-slate-200 space-y-2"
                    >
                        <div class="flex items-center justify-between gap-2">
                            <div class="flex items-center gap-2">
                                <span class="font-semibold text-slate-900">{{
                                    rel.name
                                }}</span>
                                <Badge
                                    variant="outline"
                                    class="font-mono text-[10px]"
                                >
                                    {{ rel.code }}
                                </Badge>
                                <span class="text-[11px] text-slate-500">
                                    ({{ rel.usage_count }} linked)
                                </span>
                            </div>
                            <div class="flex items-center gap-1.5">
                                <button
                                    type="button"
                                    class="px-2.5 py-1 text-xs font-medium rounded-md border border-slate-300 bg-white text-slate-700 hover:bg-slate-100"
                                    @click="
                                        editingRelId === rel.id
                                            ? (editingRelId = null)
                                            : startEditRelationship(rel)
                                    "
                                >
                                    {{
                                        editingRelId === rel.id
                                            ? "Close"
                                            : "Edit"
                                    }}
                                </button>
                                <button
                                    type="button"
                                    class="px-2.5 py-1 text-xs font-medium rounded-md border border-red-200 bg-white text-red-600 hover:bg-red-50 disabled:opacity-40"
                                    :disabled="rel.usage_count > 0"
                                    :title="
                                        rel.usage_count > 0
                                            ? 'In use by existing records'
                                            : 'Delete relationship'
                                    "
                                    @click="deleteRelationship(rel)"
                                >
                                    Delete
                                </button>
                            </div>
                        </div>

                        <form
                            v-if="editingRelId === rel.id"
                            class="flex items-center gap-2 p-2 rounded bg-white border"
                            @submit.prevent="submitEditRelationship(rel.id)"
                        >
                            <Input
                                v-model="editRelForm.name"
                                class="h-8 text-xs flex-1"
                                required
                            />
                            <Button type="submit" size="sm">Save</Button>
                        </form>
                    </div>
                </div>

                <div
                    v-if="filteredRelationships.length > 0"
                    class="flex flex-wrap items-center justify-between gap-2 pt-2 border-t text-slate-600"
                >
                    <span>
                        Showing
                        <strong>{{ relRangeStart }}–{{ relRangeEnd }}</strong>
                        of <strong>{{ filteredRelationships.length }}</strong> ·
                        Page <strong>{{ relPage }}</strong> of
                        <strong>{{ relTotalPages }}</strong>
                    </span>
                    <div class="flex items-center gap-1.5">
                        <select
                            v-model.number="relPageSize"
                            class="h-7 rounded border border-slate-300 px-1.5 text-xs bg-white"
                            @change="relPage = 1"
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
                            :disabled="relPage <= 1"
                            @click="relPage--"
                        >
                            Prev
                        </Button>
                        <Button
                            size="sm"
                            variant="outline"
                            class="h-7 px-2.5 text-xs"
                            :disabled="relPage >= relTotalPages"
                            @click="relPage++"
                        >
                            Next
                        </Button>
                    </div>
                </div>
            </CardContent>
        </Card>

        <!-- Paginated Audit Log Table -->
        <Card>
            <CardHeader class="pb-3">
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <CardTitle class="text-base">
                        Emergency &amp; Dependent Settings Audit History ({{
                            filteredLogs.length
                        }})
                    </CardTitle>
                    <Input
                        v-model="logSearch"
                        placeholder="Search audit history..."
                        class="h-8 w-52 text-xs"
                        @input="logPage = 1"
                    />
                </div>
            </CardHeader>
            <CardContent class="space-y-2 text-xs">
                <div
                    v-if="pagedLogs.length === 0"
                    class="p-4 text-center text-slate-500 border rounded-lg bg-slate-50"
                >
                    No configuration changes logged yet.
                </div>
                <div v-else class="overflow-x-auto rounded-lg border">
                    <table class="w-full text-left border-collapse">
                        <thead class="bg-slate-50 border-b text-[11px] text-slate-600">
                            <tr>
                                <th class="py-2 px-3 font-semibold">Ref #</th>
                                <th class="py-2 px-3 font-semibold">Admin</th>
                                <th class="py-2 px-3 font-semibold">Change</th>
                                <th class="py-2 px-3 font-semibold">
                                    Time (UTC)
                                </th>
                            </tr>
                        </thead>
                        <tbody class="divide-y">
                            <tr v-for="l in pagedLogs" :key="l.id">
                                <td class="py-2 px-3 font-mono font-semibold">
                                    {{ l.ref_code }}
                                </td>
                                <td class="py-2 px-3">
                                    {{ l.actor_name }} ({{ l.ip_address }})
                                </td>
                                <td class="py-2 px-3">{{ l.summary }}</td>
                                <td class="py-2 px-3 font-mono text-[11px]">
                                    {{ l.occurred_at }}
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>

                <div
                    v-if="filteredLogs.length > 0"
                    class="flex flex-wrap items-center justify-between gap-2 pt-2 border-t text-slate-600"
                >
                    <span>
                        Showing
                        <strong>{{ logRangeStart }}–{{ logRangeEnd }}</strong>
                        of <strong>{{ filteredLogs.length }}</strong> · Page
                        <strong>{{ logPage }}</strong> of
                        <strong>{{ logTotalPages }}</strong>
                    </span>
                    <div class="flex items-center gap-1.5">
                        <select
                            v-model.number="logPageSize"
                            class="h-7 rounded border border-slate-300 px-1.5 text-xs bg-white"
                            @change="logPage = 1"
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
                            :disabled="logPage <= 1"
                            @click="logPage--"
                        >
                            Prev
                        </Button>
                        <Button
                            size="sm"
                            variant="outline"
                            class="h-7 px-2.5 text-xs"
                            :disabled="logPage >= logTotalPages"
                            @click="logPage++"
                        >
                            Next
                        </Button>
                    </div>
                </div>
            </CardContent>
        </Card>
    </div>
</template>
