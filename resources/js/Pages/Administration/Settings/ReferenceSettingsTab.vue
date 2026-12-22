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

interface ReferenceTypeItem {
    code: string;
    name: string;
    is_active: boolean;
}

interface ReferenceSettingsPayload {
    org_prefix: string;
    min_count: number;
    max_count: number;
    require_email_or_phone: boolean;
    types: ReferenceTypeItem[];
}

interface LogRow {
    id: number;
    ref_code: string;
    actor_name: string;
    actor_email: string;
    ip_address: string;
    occurred_at: string;
    summary: string;
}

const props = defineProps<{
    referenceSettings?: ReferenceSettingsPayload | null;
    referenceLogs?: LogRow[];
    perPage?: number;
}>();

const rulesForm = useForm({
    reference_min_count: Number(props.referenceSettings?.min_count ?? 2),
    reference_max_count: Number(props.referenceSettings?.max_count ?? 10),
    reference_require_email_or_phone: Boolean(
        props.referenceSettings?.require_email_or_phone ?? true,
    ),
});

const submitRules = (): void => {
    rulesForm.post("/administration/settings/reference-types/rules", {
        preserveScroll: true,
    });
};

const addTypeForm = useForm({
    name: "",
    code: "",
    is_active: true,
});

const submitAddType = (): void => {
    addTypeForm.post("/administration/settings/reference-types", {
        preserveScroll: true,
        onSuccess: () => addTypeForm.reset("name", "code"),
    });
};

const editingCode = ref<string | null>(null);
const editTypeForm = useForm({
    name: "",
    is_active: true,
});

const startEditType = (item: ReferenceTypeItem): void => {
    editingCode.value = item.code;
    editTypeForm.clearErrors();
    editTypeForm.name = item.name;
    editTypeForm.is_active = item.is_active;
};

const submitEditType = (code: string): void => {
    editTypeForm.patch(`/administration/settings/reference-types/${code}`, {
        preserveScroll: true,
        onSuccess: () => {
            editingCode.value = null;
        },
    });
};

const deleteType = (item: ReferenceTypeItem): void => {
    if (!confirm(`Delete reference type '${item.name}' (${item.code})?`)) return;
    router.delete(`/administration/settings/reference-types/${item.code}`, {
        preserveScroll: true,
    });
};

// Pagination for Reference Types
const search = ref("");
const page = ref(1);
const pageSize = ref<number>(Math.max(5, Number(props.perPage || 15)));

watch(
    () => props.perPage,
    (v) => {
        if (v && v > 0) pageSize.value = v;
    },
);

const allTypes = computed<ReferenceTypeItem[]>(
    () => props.referenceSettings?.types ?? [],
);

const filteredTypes = computed(() => {
    const q = search.value.trim().toLowerCase();
    if (!q) return allTypes.value;
    return allTypes.value.filter((t) =>
        `${t.name} ${t.code}`.toLowerCase().includes(q),
    );
});

const totalPages = computed(() =>
    Math.max(1, Math.ceil(filteredTypes.value.length / pageSize.value)),
);
watch(totalPages, (maxP) => {
    if (page.value > maxP) page.value = maxP;
});

const pagedTypes = computed(() => {
    const safe = Math.min(Math.max(1, page.value), totalPages.value);
    const start = (safe - 1) * pageSize.value;
    return filteredTypes.value.slice(start, start + pageSize.value);
});

const rangeStart = computed(() =>
    filteredTypes.value.length === 0 ? 0 : (page.value - 1) * pageSize.value + 1,
);
const rangeEnd = computed(() =>
    Math.min(filteredTypes.value.length, page.value * pageSize.value),
);

// Pagination for Change History
const logPage = ref(1);
const logPageSize = ref<number>(Math.max(5, Number(props.perPage || 15)));
const logTotalPages = computed(() =>
    Math.max(1, Math.ceil((props.referenceLogs ?? []).length / logPageSize.value)),
);
const pagedLogs = computed(() => {
    const list = props.referenceLogs ?? [];
    const safe = Math.min(Math.max(1, logPage.value), logTotalPages.value);
    const start = (safe - 1) * logPageSize.value;
    return list.slice(start, start + logPageSize.value);
});
</script>

<template>
    <div class="space-y-6">
        <div class="grid grid-cols-1 lg:grid-cols-12 gap-6 items-start">
            <!-- Left: Reference Collection Rules -->
            <Card class="lg:col-span-4">
                <CardHeader class="pb-3">
                    <CardTitle class="text-base">
                        Reference Collection Rules
                    </CardTitle>
                    <CardDescription class="text-xs">
                        Applies to all employee profiles. Reference IDs use your
                        configured prefix
                        <code class="font-mono font-semibold"
                            >{{
                                referenceSettings?.org_prefix || "NSG"
                            }}-REF-0001</code
                        >.
                    </CardDescription>
                </CardHeader>
                <CardContent>
                    <form class="space-y-3 text-xs" @submit.prevent="submitRules">
                        <div>
                            <Label class="text-xs">
                                Recommended / Minimum References
                            </Label>
                            <Input
                                v-model.number="rulesForm.reference_min_count"
                                type="number"
                                min="0"
                                max="20"
                                class="mt-1 font-mono"
                                required
                            />
                            <p class="text-[11px] text-slate-500 mt-0.5">
                                Shown as target indicator (e.g. 2 / 2 min
                                required).
                            </p>
                        </div>

                        <div>
                            <Label class="text-xs">
                                Maximum References Per Employee
                            </Label>
                            <Input
                                v-model.number="rulesForm.reference_max_count"
                                type="number"
                                min="0"
                                max="50"
                                class="mt-1 font-mono"
                                required
                            />
                            <p class="text-[11px] text-slate-500 mt-0.5">
                                Set <code>0</code> for unlimited references.
                            </p>
                        </div>

                        <label
                            class="flex items-start gap-2 rounded-md border border-slate-200 bg-slate-50 p-2.5 cursor-pointer"
                        >
                            <input
                                v-model="
                                    rulesForm.reference_require_email_or_phone
                                "
                                type="checkbox"
                                class="mt-0.5"
                            />
                            <span>
                                Require at least an <strong>email</strong> or
                                <strong>phone number</strong> when adding a
                                reference.
                            </span>
                        </label>

                        <Button
                            type="submit"
                            size="sm"
                            :disabled="rulesForm.processing"
                        >
                            {{
                                rulesForm.processing
                                    ? "Saving..."
                                    : "Save Reference Rules"
                            }}
                        </Button>
                    </form>
                </CardContent>
            </Card>

            <!-- Right: Reference Type Dropdown Options CRUD -->
            <Card class="lg:col-span-8">
                <CardHeader class="pb-3">
                    <div class="flex flex-wrap items-center justify-between gap-2">
                        <div>
                            <CardTitle class="text-base">
                                Reference Relationship Types ({{
                                    filteredTypes.length
                                }})
                            </CardTitle>
                            <CardDescription class="text-xs">
                                Manage the dropdown options displayed on
                                Employee 360° → Personal, Contacts, Emergency,
                                Dependents &amp; References.
                            </CardDescription>
                        </div>
                        <Input
                            v-model="search"
                            placeholder="Search types..."
                            class="w-44 h-8 text-xs"
                            @input="page = 1"
                        />
                    </div>
                </CardHeader>

                <CardContent class="space-y-3 text-xs">
                    <form
                        class="grid grid-cols-1 sm:grid-cols-12 gap-2 p-3 rounded-lg border bg-slate-50"
                        @submit.prevent="submitAddType"
                    >
                        <div class="sm:col-span-5">
                            <Input
                                v-model="addTypeForm.name"
                                placeholder="Display Name (e.g. Former Director)"
                                class="h-8 text-xs bg-white"
                                required
                            />
                            <p
                                v-if="addTypeForm.errors.name"
                                class="text-[11px] text-red-600 mt-0.5"
                            >
                                {{ addTypeForm.errors.name }}
                            </p>
                        </div>
                        <div class="sm:col-span-4">
                            <Input
                                v-model="addTypeForm.code"
                                placeholder="Code (optional, auto-generated)"
                                class="h-8 text-xs font-mono bg-white"
                            />
                            <p
                                v-if="addTypeForm.errors.code"
                                class="text-[11px] text-red-600 mt-0.5"
                            >
                                {{ addTypeForm.errors.code }}
                            </p>
                        </div>
                        <div class="sm:col-span-3 flex items-center">
                            <Button
                                type="submit"
                                size="sm"
                                class="h-8 w-full"
                                :disabled="addTypeForm.processing"
                            >
                                Add Type
                            </Button>
                        </div>
                    </form>

                    <div class="space-y-2">
                        <div
                            v-for="item in pagedTypes"
                            :key="item.code"
                            class="p-2.5 rounded-lg bg-slate-50/80 border border-slate-200 space-y-2"
                        >
                            <div
                                class="flex flex-wrap items-center justify-between gap-2"
                            >
                                <div class="flex items-center gap-2">
                                    <span class="font-semibold text-slate-900">
                                        {{ item.name }}
                                    </span>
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
                                            item.is_active
                                                ? "Active"
                                                : "Hidden"
                                        }}
                                    </Badge>
                                </div>

                                <div class="flex items-center gap-1.5">
                                    <button
                                        type="button"
                                        class="px-2.5 py-1 text-xs font-medium rounded-md border border-slate-300 bg-white text-slate-700 hover:bg-slate-100"
                                        @click="
                                            editingCode === item.code
                                                ? (editingCode = null)
                                                : startEditType(item)
                                        "
                                    >
                                        {{
                                            editingCode === item.code
                                                ? "Close"
                                                : "Edit"
                                        }}
                                    </button>
                                    <button
                                        type="button"
                                        class="px-2.5 py-1 text-xs font-medium rounded-md border border-red-200 bg-white text-red-600 hover:bg-red-50"
                                        @click="deleteType(item)"
                                    >
                                        Delete
                                    </button>
                                </div>
                            </div>

                            <form
                                v-if="editingCode === item.code"
                                class="flex flex-wrap items-center gap-2 p-2 rounded-md bg-white border border-slate-200"
                                @submit.prevent="submitEditType(item.code)"
                            >
                                <Input
                                    v-model="editTypeForm.name"
                                    class="h-8 text-xs flex-1 min-w-[12rem]"
                                    required
                                />
                                <label class="flex items-center gap-1.5 text-xs">
                                    <input
                                        v-model="editTypeForm.is_active"
                                        type="checkbox"
                                    />
                                    Active
                                </label>
                                <Button
                                    type="submit"
                                    size="sm"
                                    :disabled="editTypeForm.processing"
                                >
                                    Save
                                </Button>
                                <Button
                                    type="button"
                                    size="sm"
                                    variant="outline"
                                    @click="editingCode = null"
                                >
                                    Cancel
                                </Button>
                            </form>
                        </div>
                    </div>

                    <div
                        v-if="filteredTypes.length > 0"
                        class="flex flex-wrap items-center justify-between gap-2 pt-2 border-t text-slate-600"
                    >
                        <span>
                            Showing
                            <strong>{{ rangeStart }}–{{ rangeEnd }}</strong> of
                            <strong>{{ filteredTypes.length }}</strong> · Page
                            <strong>{{ page }}</strong> of
                            <strong>{{ totalPages }}</strong>
                        </span>
                        <div class="flex items-center gap-1.5">
                            <select
                                v-model.number="pageSize"
                                class="h-7 rounded border border-slate-300 px-1.5 text-xs bg-white"
                                @change="page = 1"
                            >
                                <option :value="5">5 / page</option>
                                <option :value="10">10 / page</option>
                                <option :value="15">15 / page</option>
                                <option :value="25">25 / page</option>
                            </select>
                            <Button
                                size="sm"
                                variant="outline"
                                class="h-7 px-2.5 text-xs"
                                :disabled="page <= 1"
                                @click="page--"
                            >
                                Prev
                            </Button>
                            <Button
                                size="sm"
                                variant="outline"
                                class="h-7 px-2.5 text-xs"
                                :disabled="page >= totalPages"
                                @click="page++"
                            >
                                Next
                            </Button>
                        </div>
                    </div>
                </CardContent>
            </Card>
        </div>

        <!-- Audit Log Table -->
        <Card>
            <CardHeader class="pb-3">
                <CardTitle class="text-base">
                    Reference Settings Audit History ({{
                        (referenceLogs ?? []).length
                    }})
                </CardTitle>
            </CardHeader>
            <CardContent class="space-y-2 text-xs">
                <div
                    v-if="pagedLogs.length === 0"
                    class="p-4 text-center text-slate-500 border rounded-lg bg-slate-50"
                >
                    No reference settings updates logged yet.
                </div>
                <div v-else class="overflow-x-auto rounded-lg border">
                    <table class="w-full text-left border-collapse">
                        <thead class="bg-slate-50 border-b text-[11px] text-slate-600">
                            <tr>
                                <th class="py-2 px-3 font-semibold">Ref #</th>
                                <th class="py-2 px-3 font-semibold">Admin</th>
                                <th class="py-2 px-3 font-semibold">Change</th>
                                <th class="py-2 px-3 font-semibold">Time (UTC)</th>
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
                    v-if="(referenceLogs ?? []).length > logPageSize"
                    class="flex items-center justify-end gap-1.5 pt-2"
                >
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
            </CardContent>
        </Card>
    </div>
</template>
