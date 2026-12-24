<script setup lang="ts">
import { computed, ref, watch } from "vue";
import { Link, usePage } from "@inertiajs/vue3";
import { useDateTimeFormat } from "@/composables/useDateTimeFormat";
import { Button } from "@/components/ui/button";
import { Input } from "@/components/ui/input";
import { Badge } from "@/components/ui/badge";
import { Card, CardContent, CardHeader, CardTitle } from "@/components/ui/card";

interface TenureRow {
    employment_uuid?: string;
    employee_number: string;
    first_name: string;
    last_name: string;
    gender: string;
    company: string;
    legal_entity: string;
    country: string;
    department: string;
    job_title: string;
    status: string;
    hire_date: string;
    completed_years: number;
    completed_months: number;
    tenure_display: string;
    tenure_band: string;
    next_anniversary_date: string;
    upcoming_anniversary_year: number | null;
    days_until_anniversary: number | null;
    date_of_birth: string;
    next_birthday_date: string;
    days_until_birthday: number | null;
    customer_or_project: string;
    project_start_date: string;
    project_tenure: string;
}

const props = defineProps<{
    tenureRows: TenureRow[];
    tenureBands: Array<{ band: string; count: number }>;
    completenessSummary?: {
        total_audited: number;
        complete_profiles: number;
        missing_dob: number;
        missing_gender: number;
        missing_bank: number;
        missing_identifier: number;
        missing_emergency: number;
        missing_manager: number;
    };
    expiryRadar?: {
        documents_expired: number;
        documents_expiring_60d: number;
        contracts_expiring_60d: number;
        probations_due_30d: number;
    };
    perPage?: number;
}>();

const emit = defineEmits<{
    (e: "openDataset", dataset: string): void;
}>();

const page = usePage();
const { formatDate } = useDateTimeFormat();

const configuredPerPage = computed(() => {
    const shared = Number(
        (page.props as Record<string, any>)?.siteSettings?.pagination_per_page ||
            0,
    );
    return props.perPage || (shared > 0 ? shared : 15);
});

const search = ref("");
const bandFilter = ref("all");
const sortMode = ref<"tenure_desc" | "anniversary_asc" | "birthday_asc">("tenure_desc");
const currentPage = ref(1);
const pageSize = ref<number>(configuredPerPage.value);

watch(configuredPerPage, (val) => {
    if (val > 0) pageSize.value = val;
});

const filteredRows = computed(() => {
    const q = search.value.trim().toLowerCase();
    const list = (props.tenureRows ?? []).filter((r) => {
        if (bandFilter.value !== "all" && r.tenure_band !== bandFilter.value) {
            return false;
        }
        if (!q) return true;
        return `${r.employee_number} ${r.first_name} ${r.last_name} ${r.company} ${r.country} ${r.department} ${r.job_title} ${r.customer_or_project}`
            .toLowerCase()
            .includes(q);
    });

    return [...list].sort((a, b) => {
        if (sortMode.value === "anniversary_asc") {
            return (a.days_until_anniversary ?? 9999) - (b.days_until_anniversary ?? 9999);
        }
        if (sortMode.value === "birthday_asc") {
            return (a.days_until_birthday ?? 9999) - (b.days_until_birthday ?? 9999);
        }
        return (
            b.completed_years * 12 +
            b.completed_months -
            (a.completed_years * 12 + a.completed_months)
        );
    });
});

const totalPages = computed(() =>
    Math.max(1, Math.ceil(filteredRows.value.length / pageSize.value)),
);
const pagedRows = computed(() => {
    const safe = Math.min(Math.max(1, currentPage.value), totalPages.value);
    const start = (safe - 1) * pageSize.value;
    return filteredRows.value.slice(start, start + pageSize.value);
});
const rangeStart = computed(() =>
    filteredRows.value.length === 0
        ? 0
        : (currentPage.value - 1) * pageSize.value + 1,
);
const rangeEnd = computed(() =>
    Math.min(filteredRows.value.length, currentPage.value * pageSize.value),
);
</script>

<template>
    <div class="space-y-5 text-xs">
        <!-- Compliance, Completeness & Expiry Radar Strip -->
        <div class="grid grid-cols-1 lg:grid-cols-2 gap-4">
            <Card>
                <CardHeader class="pb-2 flex flex-row items-center justify-between gap-2">
                    <CardTitle class="text-sm">HR Profile Completeness Audit</CardTitle>
                    <Button
                        size="sm"
                        variant="outline"
                        class="h-7 text-xs"
                        @click="emit('openDataset', 'profile_completeness')"
                    >
                        Open Full Audit Report
                    </Button>
                </CardHeader>
                <CardContent class="grid grid-cols-2 sm:grid-cols-3 gap-2">
                    <div class="p-2.5 rounded-lg border bg-emerald-50/70">
                        <p class="text-[11px] text-slate-600">Complete Profiles</p>
                        <p class="text-lg font-bold text-emerald-700">
                            {{ completenessSummary?.complete_profiles ?? 0 }} /
                            {{ completenessSummary?.total_audited ?? 0 }}
                        </p>
                    </div>
                    <div class="p-2.5 rounded-lg border bg-amber-50/70">
                        <p class="text-[11px] text-slate-600">Missing Birth Date</p>
                        <p class="text-lg font-bold text-amber-700">
                            {{ completenessSummary?.missing_dob ?? 0 }}
                        </p>
                    </div>
                    <div class="p-2.5 rounded-lg border bg-amber-50/70">
                        <p class="text-[11px] text-slate-600">Missing Gender</p>
                        <p class="text-lg font-bold text-amber-700">
                            {{ completenessSummary?.missing_gender ?? 0 }}
                        </p>
                    </div>
                    <div class="p-2.5 rounded-lg border bg-slate-50">
                        <p class="text-[11px] text-slate-600">Missing Bank Acct</p>
                        <p class="text-base font-bold text-slate-800">
                            {{ completenessSummary?.missing_bank ?? 0 }}
                        </p>
                    </div>
                    <div class="p-2.5 rounded-lg border bg-slate-50">
                        <p class="text-[11px] text-slate-600">Missing Gov/Tax ID</p>
                        <p class="text-base font-bold text-slate-800">
                            {{ completenessSummary?.missing_identifier ?? 0 }}
                        </p>
                    </div>
                    <div class="p-2.5 rounded-lg border bg-slate-50">
                        <p class="text-[11px] text-slate-600">No Reporting Manager</p>
                        <p class="text-base font-bold text-slate-800">
                            {{ completenessSummary?.missing_manager ?? 0 }}
                        </p>
                    </div>
                </CardContent>
            </Card>

            <Card>
                <CardHeader class="pb-2 flex flex-row items-center justify-between gap-2">
                    <CardTitle class="text-sm">Probation, Contract &amp; Document Expiry Radar</CardTitle>
                    <Button
                        size="sm"
                        variant="outline"
                        class="h-7 text-xs"
                        @click="emit('openDataset', 'documents_expiry')"
                    >
                        Open Expiry Report
                    </Button>
                </CardHeader>
                <CardContent class="grid grid-cols-1 sm:grid-cols-2 gap-2.5">
                    <div class="p-3 rounded-lg border border-red-200 bg-red-50/70">
                        <p class="text-[11px] text-red-700 font-medium">Expired Documents</p>
                        <p class="text-xl font-bold text-red-700 mt-0.5">
                            {{ expiryRadar?.documents_expired ?? 0 }}
                        </p>
                    </div>
                    <div class="p-3 rounded-lg border border-amber-200 bg-amber-50/70">
                        <p class="text-[11px] text-amber-800 font-medium">Docs Expiring (Next 60d)</p>
                        <p class="text-xl font-bold text-amber-800 mt-0.5">
                            {{ expiryRadar?.documents_expiring_60d ?? 0 }}
                        </p>
                    </div>
                    <div class="p-3 rounded-lg border border-blue-200 bg-blue-50/70">
                        <p class="text-[11px] text-blue-800 font-medium">Contracts Ending (Next 60d)</p>
                        <p class="text-xl font-bold text-blue-800 mt-0.5">
                            {{ expiryRadar?.contracts_expiring_60d ?? 0 }}
                        </p>
                    </div>
                    <div class="p-3 rounded-lg border border-indigo-200 bg-indigo-50/70">
                        <p class="text-[11px] text-indigo-800 font-medium">Probations Due (<= 30d)</p>
                        <p class="text-xl font-bold text-indigo-800 mt-0.5">
                            {{ expiryRadar?.probations_due_30d ?? 0 }}
                        </p>
                    </div>
                </CardContent>
            </Card>
        </div>

        <!-- Employee Tenure, Work Anniversaries, Birthdays & Customer/Project Duration Table -->
        <Card>
            <CardHeader class="pb-3 space-y-3">
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <div class="flex flex-wrap items-center gap-2">
                        <CardTitle class="text-base">
                            Employee Tenure, Anniversaries &amp; Customer/Project Duration ({{ filteredRows.length }})
                        </CardTitle>
                        <Button
                            size="sm"
                            variant="outline"
                            class="h-7 text-xs"
                            @click="emit('openDataset', 'tenure_milestones')"
                        >
                            Export via Register
                        </Button>
                    </div>
                    <div class="flex flex-wrap items-center gap-2">
                        <select
                            v-model="bandFilter"
                            class="h-8 rounded-md border border-slate-300 px-2 text-xs bg-white"
                            @change="currentPage = 1"
                        >
                            <option value="all">All Tenure Bands</option>
                            <option
                                v-for="tb in tenureBands"
                                :key="tb.band"
                                :value="tb.band"
                            >
                                {{ tb.band }} ({{ tb.count }})
                            </option>
                        </select>
                        <select
                            v-model="sortMode"
                            class="h-8 rounded-md border border-slate-300 px-2 text-xs bg-white"
                            @change="currentPage = 1"
                        >
                            <option value="tenure_desc">Longest Tenure First</option>
                            <option value="anniversary_asc">Soonest Anniversary First</option>
                            <option value="birthday_asc">Soonest Birthday First</option>
                        </select>
                        <Input
                            v-model="search"
                            placeholder="Search employee, dept, customer..."
                            class="w-56 h-8 text-xs"
                            @input="currentPage = 1"
                        />
                    </div>
                </div>
            </CardHeader>

            <CardContent class="space-y-3 overflow-x-auto">
                <table class="w-full text-left border-collapse">
                    <thead class="border-b bg-slate-50 text-slate-600 uppercase text-[11px]">
                        <tr>
                            <th class="p-2.5">Employee</th>
                            <th class="p-2.5">Country / Dept / Title</th>
                            <th class="p-2.5">Hire Date</th>
                            <th class="p-2.5">Company Tenure</th>
                            <th class="p-2.5">Next Anniversary</th>
                            <th class="p-2.5">Next Birthday</th>
                            <th class="p-2.5">Customer / Project</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y">
                        <tr v-if="pagedRows.length === 0">
                            <td colspan="7" class="p-6 text-center text-slate-500">
                                No employee tenure records match your filters.
                            </td>
                        </tr>
                        <tr
                            v-for="r in pagedRows"
                            :key="r.employee_number"
                            class="hover:bg-slate-50"
                        >
                            <td class="p-2.5 whitespace-nowrap">
                                <Link
                                    v-if="r.employment_uuid"
                                    :href="`/employees/${r.employment_uuid}`"
                                    class="font-semibold text-blue-700 hover:underline"
                                >
                                    {{ r.first_name }} {{ r.last_name }}
                                </Link>
                                <span v-else class="font-semibold text-slate-900">
                                    {{ r.first_name }} {{ r.last_name }}
                                </span>
                                <p class="font-mono text-[11px] text-slate-500">
                                    {{ r.employee_number }} · {{ r.gender }}
                                </p>
                            </td>
                            <td class="p-2.5">
                                <p class="font-medium text-slate-800">
                                    {{ r.job_title || "—" }}
                                </p>
                                <p class="text-[11px] text-slate-500">
                                    {{ r.country }} ({{ r.legal_entity }}) ·
                                    {{ r.department || "—" }}
                                </p>
                            </td>
                            <td class="p-2.5 font-mono whitespace-nowrap">
                                {{ r.hire_date ? formatDate(r.hire_date) : "—" }}
                            </td>
                            <td class="p-2.5 whitespace-nowrap">
                                <span class="font-semibold text-slate-900">
                                    {{ r.tenure_display }}
                                </span>
                                <Badge variant="outline" class="ml-1.5 text-[10px]">
                                    {{ r.tenure_band }}
                                </Badge>
                            </td>
                            <td class="p-2.5 whitespace-nowrap">
                                <template v-if="r.next_anniversary_date">
                                    <span class="font-mono">
                                        {{ formatDate(r.next_anniversary_date) }}
                                    </span>
                                    <Badge
                                        class="ml-1.5 text-[10px]"
                                        :variant="
                                            (r.days_until_anniversary ?? 999) <= 30
                                                ? 'default'
                                                : 'secondary'
                                        "
                                    >
                                        Yr {{ r.upcoming_anniversary_year }} ·
                                        {{ r.days_until_anniversary }}d
                                    </Badge>
                                </template>
                                <span v-else class="text-slate-400">—</span>
                            </td>
                            <td class="p-2.5 whitespace-nowrap">
                                <template v-if="r.next_birthday_date">
                                    <span class="font-mono">
                                        {{ formatDate(r.next_birthday_date) }}
                                    </span>
                                    <Badge
                                        class="ml-1.5 text-[10px]"
                                        :variant="
                                            (r.days_until_birthday ?? 999) <= 30
                                                ? 'default'
                                                : 'secondary'
                                        "
                                    >
                                        in {{ r.days_until_birthday }}d
                                    </Badge>
                                </template>
                                <span v-else class="text-amber-700 text-[11px]">
                                    DOB Missing
                                </span>
                            </td>
                            <td class="p-2.5">
                                <p class="font-medium text-slate-800">
                                    {{ r.customer_or_project || r.company }}
                                </p>
                                <p
                                    v-if="r.project_start_date"
                                    class="text-[11px] text-slate-500"
                                >
                                    Since {{ formatDate(r.project_start_date) }} ({{
                                        r.project_tenure
                                    }})
                                </p>
                            </td>
                        </tr>
                    </tbody>
                </table>

                <div
                    v-if="filteredRows.length > 0"
                    class="flex flex-wrap items-center justify-between gap-2 pt-2 border-t border-slate-200 text-slate-600"
                >
                    <span>
                        Showing <strong>{{ rangeStart }}–{{ rangeEnd }}</strong> of
                        <strong>{{ filteredRows.length }}</strong> · Page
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
            </CardContent>
        </Card>
    </div>
</template>
