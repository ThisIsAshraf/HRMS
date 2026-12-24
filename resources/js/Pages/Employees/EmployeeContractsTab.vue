<script setup lang="ts">
import { computed, onMounted, ref, watch } from "vue";
import { router, useForm, usePage } from "@inertiajs/vue3";
import SearchableSelect from "@/components/SearchableSelect.vue";
import { useDateTimeFormat } from "@/composables/useDateTimeFormat";
import { Button } from "@/components/ui/button";
import { Input } from "@/components/ui/input";
import { Badge } from "@/components/ui/badge";
import { Card, CardContent, CardHeader, CardTitle } from "@/components/ui/card";

const props = defineProps<{
    employmentUuid: string;
    contracts: any[];
    managers: any[];
    contractForm: any;
    mgrForm: any;
    managerSelectOptions: any[];
    availableManagers: any[];
    perPage?: number;
}>();

const inertiaPage = usePage();
const { formatDate } = useDateTimeFormat();
const siteSettings = computed(
    () => ((inertiaPage.props as any)?.siteSettings ?? {}) as Record<string, any>,
);
const orgPrefix = computed(() =>
    String(siteSettings.value.org_prefix || "NSG")
        .trim()
        .toUpperCase(),
);
const configuredPerPage = computed(() => {
    const shared = Number(siteSettings.value.pagination_per_page || 0);
    return props.perPage || (shared > 0 ? shared : 15);
});

const contractPageSize = ref<number>(configuredPerPage.value);
const mgrPageSize = ref<number>(configuredPerPage.value);

watch(configuredPerPage, (val) => {
    if (val > 0) {
        contractPageSize.value = val;
        mgrPageSize.value = val;
    }
});

const suggestedContractNumber = computed(() => {
    const nextSeq = (props.contracts?.length ?? 0) + 1;
    return `${orgPrefix.value}-CTR-${String(nextSeq).padStart(3, "0")}`;
});

const applySuggestedContractNumber = () => {
    if (props.contractForm) {
        props.contractForm.contract_number = suggestedContractNumber.value;
    }
};

onMounted(() => {
    if (
        props.contractForm &&
        !String(props.contractForm.contract_number || "").trim()
    ) {
        props.contractForm.contract_number = suggestedContractNumber.value;
    }
});

const contractSearch = ref("");
const contractPage = ref(1);
const mgrSearch = ref("");
const mgrPage = ref(1);

// Inline Contract Edit state
const editingContractId = ref<number | null>(null);
const editContractForm = useForm({
    contract_number: "",
    contract_type: "permanent",
    start_date: "",
    end_date: "",
    notice_period_days: 30,
    status: "active",
});

// Inline Manager Type Edit state
const editingMgrId = ref<number | null>(null);
const editMgrForm = useForm({
    manager_type: "primary",
});

const normalizeContractTypeCode = (labelOrCode: string): string => {
    const v = (labelOrCode || "").trim().toLowerCase().replace(/\s+/g, "_");
    if (["permanent", "fixed_term", "probationary"].includes(v)) return v;
    return "permanent";
};

const normalizeManagerTypeCode = (labelOrCode: string): string => {
    const v = (labelOrCode || "").trim().toLowerCase().replace(/[\s-]+/g, "_");
    if (["primary", "dotted_line", "functional"].includes(v)) return v;
    return "primary";
};

const startEditContract = (c: any) => {
    editingContractId.value = c.id;
    editContractForm.contract_number = c.contract_number ?? "";
    editContractForm.contract_type = normalizeContractTypeCode(c.contract_type);
    editContractForm.start_date = c.start_date
        ? String(c.start_date).slice(0, 10)
        : "";
    editContractForm.end_date = c.end_date
        ? String(c.end_date).slice(0, 10)
        : "";
    editContractForm.notice_period_days = Number(c.notice_period_days ?? 30);
    editContractForm.status = c.status ?? "active";
};

const submitEditContract = (id: number) => {
    editContractForm.patch(`/employees/${props.employmentUuid}/contracts/${id}`, {
        preserveScroll: true,
        preserveState: true,
        onSuccess: () => {
            editingContractId.value = null;
        },
    });
};

const startEditManager = (m: any) => {
    editingMgrId.value = m.id;
    editMgrForm.manager_type = normalizeManagerTypeCode(m.manager_type);
};

const submitEditManager = (id: number) => {
    editMgrForm.patch(`/employees/${props.employmentUuid}/managers/${id}`, {
        preserveScroll: true,
        preserveState: true,
        onSuccess: () => {
            editingMgrId.value = null;
        },
    });
};

const filteredContracts = computed(() => {
    const q = contractSearch.value.trim().toLowerCase();
    if (!q) return props.contracts ?? [];
    return (props.contracts ?? []).filter((c) =>
        `${c.contract_number} ${c.contract_type} ${c.status}`
            .toLowerCase()
            .includes(q),
    );
});
const contractTotalPages = computed(() =>
    Math.max(
        1,
        Math.ceil(filteredContracts.value.length / contractPageSize.value),
    ),
);
watch(contractTotalPages, (maxP) => {
    if (contractPage.value > maxP) contractPage.value = maxP;
});
const pagedContracts = computed(() => {
    const safePage = Math.min(
        Math.max(1, contractPage.value),
        contractTotalPages.value,
    );
    const start = (safePage - 1) * contractPageSize.value;
    return filteredContracts.value.slice(start, start + contractPageSize.value);
});
const contractRangeStart = computed(() =>
    filteredContracts.value.length === 0
        ? 0
        : (contractPage.value - 1) * contractPageSize.value + 1,
);
const contractRangeEnd = computed(() =>
    Math.min(
        filteredContracts.value.length,
        contractPage.value * contractPageSize.value,
    ),
);

const filteredManagers = computed(() => {
    const q = mgrSearch.value.trim().toLowerCase();
    if (!q) return props.managers ?? [];
    return (props.managers ?? []).filter((m) =>
        `${m.first_name} ${m.last_name} ${m.employee_number} ${m.manager_type}`
            .toLowerCase()
            .includes(q),
    );
});
const mgrTotalPages = computed(() =>
    Math.max(1, Math.ceil(filteredManagers.value.length / mgrPageSize.value)),
);
watch(mgrTotalPages, (maxP) => {
    if (mgrPage.value > maxP) mgrPage.value = maxP;
});
const pagedManagers = computed(() => {
    const safePage = Math.min(Math.max(1, mgrPage.value), mgrTotalPages.value);
    const start = (safePage - 1) * mgrPageSize.value;
    return filteredManagers.value.slice(start, start + mgrPageSize.value);
});
const mgrRangeStart = computed(() =>
    filteredManagers.value.length === 0
        ? 0
        : (mgrPage.value - 1) * mgrPageSize.value + 1,
);
const mgrRangeEnd = computed(() =>
    Math.min(
        filteredManagers.value.length,
        mgrPage.value * mgrPageSize.value,
    ),
);

const submitNewContract = () => {
    props.contractForm.post(`/employees/${props.employmentUuid}/contracts`, {
        preserveScroll: true,
        preserveState: true,
        onSuccess: () => {
            props.contractForm.contract_number = `${orgPrefix.value}-CTR-${String((props.contracts?.length ?? 0) + 1).padStart(3, "0")}`;
        },
    });
};

const deleteContract = (id: number) => {
    if (!confirm("Delete this employment contract permanently?")) return;
    router.delete(`/employees/${props.employmentUuid}/contracts/${id}`, {
        preserveScroll: true,
        preserveState: true,
    });
};

const deleteManager = (id: number) => {
    if (!confirm("Remove this reporting manager?")) return;
    router.delete(`/employees/${props.employmentUuid}/managers/${id}`, {
        preserveScroll: true,
        preserveState: true,
    });
};
</script>

<template>
    <div class="grid grid-cols-1 lg:grid-cols-2 gap-6 items-start">
        <!-- Left Card: Employment Contracts -->
        <Card>
            <CardHeader class="pb-3">
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <CardTitle class="text-base"
                        >Employment Contracts ({{
                            filteredContracts.length
                        }})</CardTitle
                    >
                    <Input
                        v-model="contractSearch"
                        placeholder="Search contracts..."
                        class="w-44 h-8 text-xs"
                        @input="contractPage = 1"
                    />
                </div>
            </CardHeader>
            <CardContent class="space-y-3">
                <form class="space-y-2" @submit.prevent="submitNewContract">
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-2">
                        <div class="flex gap-1.5">
                            <Input
                                v-model="contractForm.contract_number"
                                :placeholder="suggestedContractNumber"
                                required
                            />
                            <button
                                type="button"
                                class="px-2.5 text-xs font-medium rounded-md border border-slate-300 bg-slate-50 text-slate-700 hover:bg-slate-100 shrink-0"
                                :title="`Generate with ${orgPrefix} prefix`"
                                @click="applySuggestedContractNumber"
                            >
                                Auto #
                            </button>
                        </div>
                        <select
                            v-model="contractForm.contract_type"
                            class="rounded-md border border-slate-300 px-2 py-1.5 text-sm bg-white"
                        >
                            <option value="permanent">Permanent</option>
                            <option value="fixed_term">Fixed Term</option>
                            <option value="probationary">Probationary</option>
                        </select>
                    </div>
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-2">
                        <Input
                            v-model="contractForm.start_date"
                            type="date"
                            required
                        />
                        <Input
                            v-model="contractForm.notice_period_days"
                            type="number"
                            min="0"
                            max="365"
                            placeholder="Notice days"
                            required
                        />
                    </div>
                    <Button
                        type="submit"
                        size="sm"
                        :disabled="contractForm.processing"
                        >Issue Contract</Button
                    >
                </form>

                <div class="border-t pt-3 space-y-2 text-xs">
                    <div
                        v-if="pagedContracts.length === 0"
                        class="p-4 text-center text-slate-500 border rounded-lg bg-slate-50"
                    >
                        No contracts found.
                    </div>

                    <div
                        v-for="c in pagedContracts"
                        :key="c.id"
                        class="p-2.5 rounded-lg bg-slate-50/80 border border-slate-200 space-y-2"
                    >
                        <div
                            class="flex flex-wrap items-center justify-between gap-2"
                        >
                            <div>
                                <p class="font-semibold text-slate-900">
                                    {{ c.contract_number }}
                                    <span class="font-normal text-slate-500">
                                        ({{ c.contract_type }} ·
                                        {{ c.notice_period_days }}d notice)
                                    </span>
                                </p>
                                <p class="text-[11px] text-slate-500 mt-0.5">
                                    Start:
                                    {{
                                        c.start_date
                                            ? formatDate(c.start_date)
                                            : "N/A"
                                    }}
                                    <span v-if="c.end_date">
                                        · End: {{ formatDate(c.end_date) }}</span
                                    >
                                </p>
                            </div>
                            <div class="flex items-center gap-1.5 shrink-0">
                                <Badge>{{ c.status }}</Badge>
                                <button
                                    type="button"
                                    class="px-2.5 py-1 text-xs font-medium rounded-md border border-slate-300 bg-white text-slate-700 hover:bg-slate-100"
                                    @click="startEditContract(c)"
                                >
                                    Edit
                                </button>
                                <button
                                    type="button"
                                    class="px-2.5 py-1 text-xs font-medium rounded-md border border-red-200 bg-white text-red-600 hover:bg-red-50"
                                    @click="deleteContract(c.id)"
                                >
                                    Delete
                                </button>
                            </div>
                        </div>

                        <form
                            v-if="editingContractId === c.id"
                            class="p-2.5 rounded-md bg-white border border-slate-200 space-y-2"
                            @submit.prevent="submitEditContract(c.id)"
                        >
                            <div class="grid grid-cols-1 sm:grid-cols-2 gap-2">
                                <Input
                                    v-model="editContractForm.contract_number"
                                    class="h-8 text-xs"
                                    placeholder="Contract #"
                                    required
                                />
                                <select
                                    v-model="editContractForm.contract_type"
                                    class="h-8 rounded-md border border-slate-300 px-2 text-xs bg-white"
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
                            <div class="grid grid-cols-1 sm:grid-cols-3 gap-2">
                                <Input
                                    v-model="editContractForm.start_date"
                                    type="date"
                                    class="h-8 text-xs"
                                    required
                                />
                                <Input
                                    v-model="editContractForm.end_date"
                                    type="date"
                                    class="h-8 text-xs"
                                />
                                <Input
                                    v-model.number="
                                        editContractForm.notice_period_days
                                    "
                                    type="number"
                                    min="0"
                                    max="365"
                                    class="h-8 text-xs"
                                    required
                                />
                            </div>
                            <div class="flex items-center gap-2">
                                <Button
                                    type="submit"
                                    size="sm"
                                    :disabled="editContractForm.processing"
                                    >Save</Button
                                >
                                <Button
                                    type="button"
                                    size="sm"
                                    variant="outline"
                                    @click="editingContractId = null"
                                >
                                    Cancel
                                </Button>
                            </div>
                        </form>
                    </div>

                    <div
                        v-if="filteredContracts.length > 0"
                        class="flex flex-wrap items-center justify-between gap-2 pt-2 border-t border-slate-200 text-slate-600"
                    >
                        <span>
                            Showing
                            <strong
                                >{{ contractRangeStart }}–{{
                                    contractRangeEnd
                                }}</strong
                            >
                            of <strong>{{ filteredContracts.length }}</strong> ·
                            Page <strong>{{ contractPage }}</strong> of
                            <strong>{{ contractTotalPages }}</strong>
                        </span>
                        <div class="flex items-center gap-1.5">
                            <select
                                v-model.number="contractPageSize"
                                class="h-7 rounded border border-slate-300 px-1.5 text-xs bg-white"
                                @change="contractPage = 1"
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
                                :disabled="contractPage <= 1"
                                @click="contractPage--"
                            >
                                Prev
                            </Button>
                            <Button
                                size="sm"
                                variant="outline"
                                class="h-7 px-2.5 text-xs"
                                :disabled="contractPage >= contractTotalPages"
                                @click="contractPage++"
                            >
                                Next
                            </Button>
                        </div>
                    </div>
                </div>
            </CardContent>
        </Card>

        <!-- Right Card: Reporting Line & Managers -->
        <Card>
            <CardHeader class="pb-3">
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <CardTitle class="text-base"
                        >Reporting Line &amp; Managers ({{
                            filteredManagers.length
                        }})</CardTitle
                    >
                    <Input
                        v-model="mgrSearch"
                        placeholder="Search managers..."
                        class="w-44 h-8 text-xs"
                        @input="mgrPage = 1"
                    />
                </div>
            </CardHeader>
            <CardContent class="space-y-3">
                <form
                    class="space-y-2"
                    @submit.prevent="
                        mgrForm.post(
                            `/employees/${props.employmentUuid}/managers`,
                            { preserveScroll: true, preserveState: true },
                        )
                    "
                >
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-2">
                        <SearchableSelect
                            v-model="mgrForm.manager_employment_id"
                            :options="managerSelectOptions"
                            placeholder="Select reporting manager..."
                            search-placeholder="Search name or emp #..."
                        />
                        <select
                            v-model="mgrForm.manager_type"
                            class="rounded-md border border-slate-300 px-2 py-1.5 text-sm bg-white"
                        >
                            <option value="primary">
                                Primary Line Manager
                            </option>
                            <option value="dotted_line">
                                Dotted-Line / Matrix
                            </option>
                            <option value="functional">Functional Lead</option>
                        </select>
                    </div>
                    <Button
                        type="submit"
                        size="sm"
                        :disabled="
                            availableManagers.length === 0 || mgrForm.processing
                        "
                    >
                        Assign Manager
                    </Button>
                </form>

                <div class="border-t pt-3 space-y-2 text-xs">
                    <div
                        v-if="pagedManagers.length === 0"
                        class="p-4 text-center text-slate-500 border rounded-lg bg-slate-50"
                    >
                        No managers assigned.
                    </div>

                    <div
                        v-for="m in pagedManagers"
                        :key="m.id"
                        class="p-2.5 rounded-lg bg-slate-50/80 border border-slate-200 space-y-2"
                    >
                        <div
                            class="flex flex-wrap items-center justify-between gap-2"
                        >
                            <span>
                                <strong
                                    >{{ m.first_name }}
                                    {{ m.last_name }}</strong
                                >
                                <span class="text-slate-500 ml-1"
                                    >({{ m.employee_number }})</span
                                >
                            </span>
                            <div class="flex items-center gap-1.5 shrink-0">
                                <Badge variant="outline">{{
                                    m.manager_type
                                }}</Badge>
                                <button
                                    type="button"
                                    class="px-2.5 py-1 text-xs font-medium rounded-md border border-slate-300 bg-white text-slate-700 hover:bg-slate-100"
                                    @click="startEditManager(m)"
                                >
                                    Edit
                                </button>
                                <button
                                    type="button"
                                    class="px-2.5 py-1 text-xs font-medium rounded-md border border-red-200 bg-white text-red-600 hover:bg-red-50"
                                    @click="deleteManager(m.id)"
                                >
                                    Delete
                                </button>
                            </div>
                        </div>

                        <form
                            v-if="editingMgrId === m.id"
                            class="flex flex-wrap items-center gap-2 p-2 rounded-md bg-white border border-slate-200"
                            @submit.prevent="submitEditManager(m.id)"
                        >
                            <select
                                v-model="editMgrForm.manager_type"
                                class="h-8 flex-1 min-w-[11rem] rounded-md border border-slate-300 px-2 text-xs bg-white"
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
                            <Button
                                type="submit"
                                size="sm"
                                :disabled="editMgrForm.processing"
                                >Save</Button
                            >
                            <Button
                                type="button"
                                size="sm"
                                variant="outline"
                                @click="editingMgrId = null"
                            >
                                Cancel
                            </Button>
                        </form>
                    </div>

                    <div
                        v-if="filteredManagers.length > 0"
                        class="flex flex-wrap items-center justify-between gap-2 pt-2 border-t border-slate-200 text-slate-600"
                    >
                        <span>
                            Showing
                            <strong>{{ mgrRangeStart }}–{{ mgrRangeEnd }}</strong>
                            of <strong>{{ filteredManagers.length }}</strong> ·
                            Page <strong>{{ mgrPage }}</strong> of
                            <strong>{{ mgrTotalPages }}</strong>
                        </span>
                        <div class="flex items-center gap-1.5">
                            <select
                                v-model.number="mgrPageSize"
                                class="h-7 rounded border border-slate-300 px-1.5 text-xs bg-white"
                                @change="mgrPage = 1"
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
                                :disabled="mgrPage <= 1"
                                @click="mgrPage--"
                            >
                                Prev
                            </Button>
                            <Button
                                size="sm"
                                variant="outline"
                                class="h-7 px-2.5 text-xs"
                                :disabled="mgrPage >= mgrTotalPages"
                                @click="mgrPage++"
                            >
                                Next
                            </Button>
                        </div>
                    </div>
                </div>
            </CardContent>
        </Card>
    </div>
</template>
