<script setup lang="ts">
import { computed, ref, watch } from "vue";
import { useForm, usePage } from "@inertiajs/vue3";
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

interface AssignmentItem {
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
}

const props = defineProps<{
    employmentUuid: string;
    hireDate: string;
    assignments: AssignmentItem[];
    branches: Array<{ id: number; name: string }>;
    departments: Array<{ id: number; name: string }>;
    jobPositions: Array<{ id: number; title: string }>;
    transferForm: any;
    perPage?: number;
}>();

const inertiaPage = usePage();
const { formatDate } = useDateTimeFormat();
const configuredPerPage = computed(() => {
    const pageProps = (inertiaPage.props as any) ?? {};
    const shared = Number(
        pageProps?.siteSettings?.pagination_per_page ??
            pageProps?.systemSettings?.pagination_per_page ??
            pageProps?.platformSettings?.per_page ??
            0,
    );
    return props.perPage || (shared > 0 ? shared : 15);
});

const hireDateForm = useForm({
    hire_date: String(props.hireDate ?? "").slice(0, 10),
    sync_initial_dates: true,
});

watch(
    () => props.hireDate,
    (val) => {
        hireDateForm.hire_date = String(val ?? "").slice(0, 10);
    },
);

const submitHireDate = (): void => {
    hireDateForm.patch(`/employees/${props.employmentUuid}/hire-date`, {
        preserveScroll: true,
    });
};

const historySearch = ref("");
const historyPage = ref(1);
const historyPageSize = ref<number>(configuredPerPage.value);

watch(configuredPerPage, (val) => {
    if (val > 0) {
        historyPageSize.value = val;
    }
});

const filteredAssignments = computed(() => {
    const q = historySearch.value.trim().toLowerCase();
    const list = props.assignments ?? [];
    if (!q) return list;
    return list.filter((a) =>
        `${a.job_position?.title ?? ""} ${a.department?.name ?? ""} ${a.branch?.name ?? ""} ${a.effective_from ?? ""} ${a.effective_to ?? ""} ${a.change_reason ?? ""}`
            .toLowerCase()
            .includes(q),
    );
});

const historyTotalPages = computed(() =>
    Math.max(1, Math.ceil(filteredAssignments.value.length / historyPageSize.value)),
);

const pagedAssignments = computed(() => {
    const safePage = Math.min(Math.max(1, historyPage.value), historyTotalPages.value);
    const start = (safePage - 1) * historyPageSize.value;
    return filteredAssignments.value.slice(start, start + historyPageSize.value);
});

const historyRangeStart = computed(() =>
    filteredAssignments.value.length === 0
        ? 0
        : (historyPage.value - 1) * historyPageSize.value + 1,
);

const historyRangeEnd = computed(() =>
    Math.min(filteredAssignments.value.length, historyPage.value * historyPageSize.value),
);
</script>

<template>
    <div class="space-y-6">
        <!-- Official Hire Date & Joining Record Card -->
        <Card>
            <CardHeader class="pb-3">
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <div>
                        <CardTitle class="text-base">
                            Official Hire Date &amp; Joining Record
                        </CardTitle>
                        <CardDescription class="text-xs">
                            Update the employee's official hire/joining date and optionally keep initial assignment, contract, and payroll start dates aligned.
                        </CardDescription>
                    </div>
                    <Badge variant="outline" class="font-mono text-xs">
                        Current Hire Date: {{ formatDate(hireDate) }}
                    </Badge>
                </div>
            </CardHeader>
            <CardContent>
                <form
                    class="flex flex-col md:flex-row md:items-end gap-3"
                    @submit.prevent="submitHireDate"
                >
                    <div class="w-full md:w-56">
                        <Label class="text-xs">Hire / Joining Date *</Label>
                        <Input
                            v-model="hireDateForm.hire_date"
                            type="date"
                            class="mt-1 h-9 text-xs"
                            required
                        />
                    </div>

                    <label
                        class="flex items-center gap-2 rounded-md border border-slate-200 bg-slate-50 px-3 py-2 text-xs text-slate-700 cursor-pointer"
                    >
                        <input
                            v-model="hireDateForm.sync_initial_dates"
                            type="checkbox"
                        />
                        <span>
                            Also sync initial assignment, contract &amp; compensation start dates
                        </span>
                    </label>

                    <Button
                        type="submit"
                        size="sm"
                        class="h-9"
                        :disabled="hireDateForm.processing"
                    >
                        {{ hireDateForm.processing ? "Saving..." : "Update Hire Date" }}
                    </Button>
                </form>
                <p
                    v-if="hireDateForm.errors.hire_date"
                    class="mt-2 text-xs text-red-600"
                >
                    {{ hireDateForm.errors.hire_date }}
                </p>
            </CardContent>
        </Card>

        <!-- Transfer Form & Paginated Assignment History -->
        <div class="grid grid-cols-1 lg:grid-cols-2 gap-6 items-start">
            <Card>
                <CardHeader>
                    <CardTitle class="text-base">
                        Internal Employee Transfer / Promotion
                    </CardTitle>
                </CardHeader>
                <CardContent>
                    <form
                        class="space-y-3"
                        @submit.prevent="
                            transferForm.post(
                                `/employees/${employmentUuid}/assignments`,
                                {
                                    preserveScroll: true,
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
                                class="rounded-md border border-slate-300 px-2 py-1.5 text-xs bg-white"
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
                                class="rounded-md border border-slate-300 px-2 py-1.5 text-xs bg-white"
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
                                class="rounded-md border border-slate-300 px-2 py-1.5 text-xs bg-white"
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
                        <Button
                            type="submit"
                            size="sm"
                            :disabled="transferForm.processing"
                        >
                            Record Transfer
                        </Button>
                    </form>
                </CardContent>
            </Card>

            <Card>
                <CardHeader class="pb-3">
                    <div class="flex flex-wrap items-center justify-between gap-2">
                        <CardTitle class="text-base">
                            Employment &amp; Transfer History ({{ filteredAssignments.length }})
                        </CardTitle>
                        <Input
                            v-if="assignments.length > 1"
                            v-model="historySearch"
                            placeholder="Search history..."
                            class="w-44 h-8 text-xs"
                            @input="historyPage = 1"
                        />
                    </div>
                </CardHeader>
                <CardContent class="space-y-2 text-xs">
                    <div
                        v-if="pagedAssignments.length === 0"
                        class="p-4 text-center text-slate-500 border rounded-lg bg-slate-50"
                    >
                        No assignment history records found.
                    </div>

                    <div
                        v-for="a in pagedAssignments"
                        :key="a.id"
                        class="p-2.5 rounded border bg-slate-50 flex justify-between items-start gap-2"
                    >
                        <div>
                            <p class="font-semibold text-slate-900">
                                {{ a.job_position?.title }} ·
                                {{ a.department?.name }}
                            </p>
                            <p class="text-slate-500">
                                {{ a.branch?.name }} ·
                                {{ formatDate(a.effective_from) }} →
                                {{ a.effective_to ? formatDate(a.effective_to) : "Present" }}
                            </p>
                            <p
                                v-if="a.change_reason"
                                class="text-[11px] text-slate-500 mt-0.5"
                            >
                                Reason: {{ a.change_reason }}
                            </p>
                        </div>
                        <Badge v-if="a.is_current">Current</Badge>
                    </div>

                    <div
                        v-if="filteredAssignments.length > 0"
                        class="flex flex-wrap items-center justify-between gap-2 pt-2 border-t border-slate-200 text-slate-600"
                    >
                        <span>
                            Showing
                            <strong>{{ historyRangeStart }}–{{ historyRangeEnd }}</strong>
                            of <strong>{{ filteredAssignments.length }}</strong> · Page
                            <strong>{{ historyPage }}</strong> of
                            <strong>{{ historyTotalPages }}</strong>
                        </span>
                        <div class="flex items-center gap-1.5">
                            <select
                                v-model.number="historyPageSize"
                                class="h-7 rounded border border-slate-300 px-1.5 text-xs bg-white"
                                @change="historyPage = 1"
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
                                :disabled="historyPage <= 1"
                                @click="historyPage--"
                            >
                                Prev
                            </Button>
                            <Button
                                size="sm"
                                variant="outline"
                                class="h-7 px-2.5 text-xs"
                                :disabled="historyPage >= historyTotalPages"
                                @click="historyPage++"
                            >
                                Next
                            </Button>
                        </div>
                    </div>
                </CardContent>
            </Card>
        </div>
    </div>
</template>
