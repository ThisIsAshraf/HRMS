<script setup lang="ts">
import { computed, ref, watch } from "vue";
import { Link, usePage } from "@inertiajs/vue3";
import { useDateTimeFormat } from "@/composables/useDateTimeFormat";
import { Button } from "@/components/ui/button";
import { Input } from "@/components/ui/input";
import { Badge } from "@/components/ui/badge";
import { Card, CardContent, CardHeader, CardTitle } from "@/components/ui/card";

const props = defineProps<{
    progressionRows: Array<Record<string, any>>;
    eventRows: Array<Record<string, any>>;
    fxSummary: {
        base_currency: string;
        rates_used: Record<string, number>;
        unconverted_currencies: string[];
        active_compensated_staff: number;
        total_monthly_base: number;
        total_annual_base: number;
        avg_monthly_base: number;
        by_entity: Array<Record<string, any>>;
        by_department: Array<Record<string, any>>;
        by_title: Array<Record<string, any>>;
        by_gender: Array<Record<string, any>>;
    };
    stats: {
        employees_with_salary: number;
        promotions_total: number;
        promotions_with_raise: number;
        promotions_without_raise: number;
        merit_raises_total: number;
        avg_raise_pct: number;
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

const subView = ref<"progression" | "events" | "fx">("progression");
const search = ref("");
const promoFilter = ref("all");
const currentPage = ref(1);
const pageSize = ref<number>(configuredPerPage.value);

watch(configuredPerPage, (val) => {
    if (val > 0) pageSize.value = val;
});

watch(subView, () => {
    search.value = "";
    promoFilter.value = "all";
    currentPage.value = 1;
});

const formatMoney = (val: unknown, currency = ""): string => {
    if (val === null || val === undefined || val === "" || val === "—") {
        return "—";
    }
    const n = Number(val);
    if (Number.isNaN(n)) return String(val);
    const formatted = n.toLocaleString(undefined, {
        minimumFractionDigits: 2,
        maximumFractionDigits: 2,
    });
    return currency ? `${currency} ${formatted}` : formatted;
};

const filteredProgression = computed(() => {
    const q = search.value.trim().toLowerCase();
    return (props.progressionRows ?? []).filter((r) => {
        if (promoFilter.value === "with_raise" && Number(r.promotions_with_raise || 0) <= 0)
            return false;
        if (
            promoFilter.value === "without_raise" &&
            Number(r.promotions_without_raise || 0) <= 0
        )
            return false;
        if (promoFilter.value === "any_raise" && Number(r.total_raise_pct_num ?? 0) <= 0)
            return false;
        if (promoFilter.value === "has_salary" && !r.current_gross) return false;
        if (!q) return true;
        return `${r.employee_number} ${r.first_name} ${r.last_name} ${r.country} ${r.legal_entity} ${r.department} ${r.job_title}`
            .toLowerCase()
            .includes(q);
    });
});

const filteredEvents = computed(() => {
    const q = search.value.trim().toLowerCase();
    return (props.eventRows ?? []).filter((r) => {
        if (promoFilter.value !== "all" && r.event_type !== promoFilter.value) {
            return false;
        }
        if (!q) return true;
        return `${r.event_ref} ${r.employee_number} ${r.first_name} ${r.last_name} ${r.event_type} ${r.previous_title} ${r.new_title} ${r.reason}`
            .toLowerCase()
            .includes(q);
    });
});

const activeList = computed(() =>
    subView.value === "events" ? filteredEvents.value : filteredProgression.value,
);

const totalPages = computed(() =>
    Math.max(1, Math.ceil(activeList.value.length / pageSize.value)),
);
const pagedList = computed(() => {
    const safe = Math.min(Math.max(1, currentPage.value), totalPages.value);
    const start = (safe - 1) * pageSize.value;
    return activeList.value.slice(start, start + pageSize.value);
});
const rangeStart = computed(() =>
    activeList.value.length === 0
        ? 0
        : (currentPage.value - 1) * pageSize.value + 1,
);
const rangeEnd = computed(() =>
    Math.min(activeList.value.length, currentPage.value * pageSize.value),
);

// Pagination for FX Job Title table (can be 80+ titles)
const fxTitlePage = ref(1);
const fxTitleTotalPages = computed(() =>
    Math.max(
        1,
        Math.ceil((props.fxSummary?.by_title?.length ?? 0) / pageSize.value),
    ),
);
const pagedFxTitles = computed(() => {
    const safe = Math.min(
        Math.max(1, fxTitlePage.value),
        fxTitleTotalPages.value,
    );
    const start = (safe - 1) * pageSize.value;
    return (props.fxSummary?.by_title ?? []).slice(start, start + pageSize.value);
});
</script>

<template>
    <div class="space-y-5 text-xs">
        <!-- Top Compensation & Promotion Summary Cards -->
        <div class="grid grid-cols-2 lg:grid-cols-6 gap-3">
            <div class="rounded-xl border bg-white p-3.5 shadow-2xs">
                <p class="text-[11px] uppercase tracking-wider text-slate-400 font-semibold">
                    FX Monthly Gross
                </p>
                <p class="mt-1 text-lg font-bold text-slate-900">
                    {{
                        formatMoney(
                            fxSummary.total_monthly_base,
                            fxSummary.base_currency,
                        )
                    }}
                </p>
                <p class="text-[11px] text-slate-500 mt-0.5">
                    {{ fxSummary.active_compensated_staff }} active packages
                </p>
            </div>
            <div class="rounded-xl border bg-white p-3.5 shadow-2xs">
                <p class="text-[11px] uppercase tracking-wider text-slate-400 font-semibold">
                    Annualized Payroll
                </p>
                <p class="mt-1 text-lg font-bold text-blue-700">
                    {{
                        formatMoney(
                            fxSummary.total_annual_base,
                            fxSummary.base_currency,
                        )
                    }}
                </p>
                <p class="text-[11px] text-slate-500 mt-0.5">
                    Avg {{ formatMoney(fxSummary.avg_monthly_base, fxSummary.base_currency) }}/mo
                </p>
            </div>
            <div class="rounded-xl border bg-white p-3.5 shadow-2xs">
                <p class="text-[11px] uppercase tracking-wider text-slate-400 font-semibold">
                    Promotions (Total)
                </p>
                <p class="mt-1 text-lg font-bold text-indigo-700">
                    {{ stats.promotions_total }}
                </p>
                <p class="text-[11px] text-slate-500 mt-0.5">
                    Recorded role promotions
                </p>
            </div>
            <div class="rounded-xl border bg-white p-3.5 shadow-2xs">
                <p class="text-[11px] uppercase tracking-wider text-slate-400 font-semibold">
                    Promo With Raise
                </p>
                <p class="mt-1 text-lg font-bold text-emerald-700">
                    {{ stats.promotions_with_raise }}
                </p>
                <p class="text-[11px] text-slate-500 mt-0.5">
                    Matched salary increase
                </p>
            </div>
            <div class="rounded-xl border bg-white p-3.5 shadow-2xs">
                <p class="text-[11px] uppercase tracking-wider text-slate-400 font-semibold">
                    Promo Without Raise
                </p>
                <p class="mt-1 text-lg font-bold text-amber-700">
                    {{ stats.promotions_without_raise }}
                </p>
                <p class="text-[11px] text-slate-500 mt-0.5">
                    Title / grade only (0%)
                </p>
            </div>
            <div class="rounded-xl border bg-white p-3.5 shadow-2xs">
                <p class="text-[11px] uppercase tracking-wider text-slate-400 font-semibold">
                    Avg Raise %
                </p>
                <p class="mt-1 text-lg font-bold text-emerald-700">
                    +{{ stats.avg_raise_pct.toFixed(2) }}%
                </p>
                <p class="text-[11px] text-slate-500 mt-0.5">
                    {{ stats.merit_raises_total }} merit raises
                </p>
            </div>
        </div>

        <!-- View Switcher -->
        <div class="flex flex-wrap items-center justify-between gap-2">
            <div class="inline-flex flex-wrap gap-1.5">
                <button
                    type="button"
                    class="rounded-md border px-3 py-1.5 font-semibold transition"
                    :class="
                        subView === 'progression'
                            ? 'bg-slate-900 text-white border-slate-900'
                            : 'bg-white text-slate-700 hover:bg-slate-50'
                    "
                    @click="subView = 'progression'"
                >
                    Initial vs. Current Salary ({{ progressionRows.length }})
                </button>
                <button
                    type="button"
                    class="rounded-md border px-3 py-1.5 font-semibold transition"
                    :class="
                        subView === 'events'
                            ? 'bg-slate-900 text-white border-slate-900'
                            : 'bg-white text-slate-700 hover:bg-slate-50'
                    "
                    @click="subView = 'events'"
                >
                    Promotions &amp; Raise Ledger ({{ eventRows.length }})
                </button>
                <button
                    type="button"
                    class="rounded-md border px-3 py-1.5 font-semibold transition"
                    :class="
                        subView === 'fx'
                            ? 'bg-slate-900 text-white border-slate-900'
                            : 'bg-white text-slate-700 hover:bg-slate-50'
                    "
                    @click="subView = 'fx'"
                >
                    FX-Normalized Cost &amp; Pay Equity ({{ fxSummary.base_currency }})
                </button>
            </div>

            <div class="flex flex-wrap gap-2">
                <Button
                    size="sm"
                    variant="outline"
                    class="h-8 text-xs"
                    @click="emit('openDataset', 'compensation_progression')"
                >
                    Export Salary Growth
                </Button>
                <Button
                    size="sm"
                    variant="outline"
                    class="h-8 text-xs"
                    @click="emit('openDataset', 'promotion_raise_events')"
                >
                    Export Promotion Ledger
                </Button>
            </div>
        </div>

        <!-- VIEW 1: EMPLOYEE INITIAL VS CURRENT SALARY & PROMOTION SUMMARY -->
        <Card v-if="subView === 'progression'">
            <CardHeader class="pb-3">
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <CardTitle class="text-base">
                        Employee Initial vs. Current Salary &amp; Career Growth ({{
                            filteredProgression.length
                        }})
                    </CardTitle>
                    <div class="flex flex-wrap items-center gap-2">
                        <select
                            v-model="promoFilter"
                            class="h-8 rounded-md border border-slate-300 px-2 text-xs bg-white"
                            @change="currentPage = 1"
                        >
                            <option value="all">All Employees</option>
                            <option value="has_salary">With Salary Record Only</option>
                            <option value="with_raise">Promoted With Raise</option>
                            <option value="without_raise">Promoted Without Raise</option>
                            <option value="any_raise">Positive Salary Growth (&gt; 0%)</option>
                        </select>
                        <Input
                            v-model="search"
                            placeholder="Search employee, dept, title..."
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
                            <th class="p-2.5">Initial → Current Role</th>
                            <th class="p-2.5 text-right">Initial Gross</th>
                            <th class="p-2.5 text-right">Current Gross</th>
                            <th class="p-2.5 text-right">Total Growth</th>
                            <th class="p-2.5">Promotions (With / Without Raise)</th>
                            <th class="p-2.5">Last Raise</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y">
                        <tr v-if="pagedList.length === 0">
                            <td colspan="7" class="p-6 text-center text-slate-500">
                                No employee compensation progression records match your filter.
                            </td>
                        </tr>
                        <tr
                            v-for="r in pagedList"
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
                                    {{ r.employee_number }} · {{ r.country }} ({{
                                        r.legal_entity
                                    }})
                                </p>
                            </td>
                            <td class="p-2.5">
                                <p class="font-medium text-slate-900">
                                    {{ r.job_title }}
                                </p>
                                <p
                                    v-if="
                                        r.initial_job_title &&
                                        r.initial_job_title !== r.job_title
                                    "
                                    class="text-[11px] text-slate-500"
                                >
                                    Started as: {{ r.initial_job_title }}
                                </p>
                                <p class="text-[11px] text-slate-500">
                                    {{ r.department || "—" }} · Hired
                                    {{ r.hire_date ? formatDate(r.hire_date) : "—" }}
                                </p>
                            </td>
                            <td class="p-2.5 text-right whitespace-nowrap font-mono">
                                <p class="font-semibold text-slate-800">
                                    {{ formatMoney(r.initial_gross, r.currency) }}
                                </p>
                                <p
                                    v-if="r.initial_salary_date"
                                    class="text-[10px] text-slate-500"
                                >
                                    {{ formatDate(r.initial_salary_date) }}
                                </p>
                            </td>
                            <td class="p-2.5 text-right whitespace-nowrap font-mono">
                                <p class="font-semibold text-slate-900">
                                    {{ formatMoney(r.current_gross, r.currency) }}
                                </p>
                                <p
                                    v-if="
                                        r.current_gross_base &&
                                        r.currency !== fxSummary.base_currency
                                    "
                                    class="text-[10px] text-slate-500"
                                >
                                    ≈
                                    {{
                                        formatMoney(
                                            r.current_gross_base,
                                            fxSummary.base_currency,
                                        )
                                    }}
                                </p>
                            </td>
                            <td class="p-2.5 text-right whitespace-nowrap font-mono">
                                <Badge
                                    v-if="r.total_raise_pct !== '—'"
                                    :variant="
                                        Number(r.total_raise_pct_num ?? 0) > 0
                                            ? 'default'
                                            : 'secondary'
                                    "
                                >
                                    {{ r.total_raise_pct }}
                                </Badge>
                                <span v-else class="text-slate-400">—</span>
                                <p
                                    v-if="r.total_raise_amount"
                                    class="text-[10px] text-slate-500 mt-0.5"
                                >
                                    {{ formatMoney(r.total_raise_amount, r.currency) }}
                                </p>
                            </td>
                            <td class="p-2.5 whitespace-nowrap">
                                <div class="flex flex-wrap gap-1">
                                    <Badge variant="outline">
                                        Total: {{ r.promotions_total }}
                                    </Badge>
                                    <Badge
                                        v-if="r.promotions_with_raise > 0"
                                        variant="default"
                                    >
                                        With Raise: {{ r.promotions_with_raise }}
                                    </Badge>
                                    <Badge
                                        v-if="r.promotions_without_raise > 0"
                                        variant="secondary"
                                    >
                                        No Raise: {{ r.promotions_without_raise }}
                                    </Badge>
                                </div>
                                <p
                                    v-if="r.last_promotion_date"
                                    class="text-[10px] text-slate-500 mt-0.5"
                                >
                                    Last: {{ formatDate(r.last_promotion_date) }} ({{
                                        r.last_promotion_type
                                    }})
                                </p>
                            </td>
                            <td class="p-2.5 whitespace-nowrap font-mono">
                                <template v-if="r.last_raise_date">
                                    <span class="font-semibold text-emerald-700">
                                        {{ r.last_raise_pct }}
                                    </span>
                                    <p class="text-[10px] text-slate-500">
                                        {{ formatDate(r.last_raise_date) }}
                                    </p>
                                </template>
                                <span v-else class="text-slate-400">—</span>
                            </td>
                        </tr>
                    </tbody>
                </table>

                <div
                    v-if="activeList.length > 0"
                    class="flex flex-wrap items-center justify-between gap-2 pt-2 border-t border-slate-200 text-slate-600"
                >
                    <span>
                        Showing <strong>{{ rangeStart }}–{{ rangeEnd }}</strong> of
                        <strong>{{ activeList.length }}</strong> · Page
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

        <!-- VIEW 2: PROMOTION & RAISE CHRONOLOGICAL LEDGER -->
        <Card v-else-if="subView === 'events'">
            <CardHeader class="pb-3">
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <CardTitle class="text-base">
                        Promotions (With &amp; Without Raise) &amp; Salary Revision Ledger ({{
                            filteredEvents.length
                        }})
                    </CardTitle>
                    <div class="flex flex-wrap items-center gap-2">
                        <select
                            v-model="promoFilter"
                            class="h-8 rounded-md border border-slate-300 px-2 text-xs bg-white"
                            @change="currentPage = 1"
                        >
                            <option value="all">All Event Types</option>
                            <option value="Promotion With Raise">
                                Promotion With Raise
                            </option>
                            <option value="Promotion Without Raise">
                                Promotion Without Raise
                            </option>
                            <option value="Salary Raise (No Promotion)">
                                Salary Raise (No Promotion)
                            </option>
                            <option value="Salary Adjustment (Decrease)">
                                Salary Adjustment (Decrease)
                            </option>
                        </select>
                        <Input
                            v-model="search"
                            placeholder="Search ref, employee, title..."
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
                            <th class="p-2.5">Ref / Date</th>
                            <th class="p-2.5">Employee</th>
                            <th class="p-2.5">Event Type</th>
                            <th class="p-2.5">Role Progression</th>
                            <th class="p-2.5 text-right">Prev → New Gross</th>
                            <th class="p-2.5 text-right">Raise %</th>
                            <th class="p-2.5">Reason</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y">
                        <tr v-if="pagedList.length === 0">
                            <td colspan="7" class="p-6 text-center text-slate-500">
                                No promotion or salary revision events recorded yet. Record a promotion under Employee 360° → Mobility &amp; History or a salary revision under Compensation &amp; Payroll.
                            </td>
                        </tr>
                        <tr
                            v-for="ev in pagedList"
                            :key="ev.event_ref"
                            class="hover:bg-slate-50"
                        >
                            <td class="p-2.5 whitespace-nowrap font-mono">
                                <p class="font-semibold text-slate-900">
                                    {{ formatDate(ev.event_date) }}
                                </p>
                                <p class="text-[10px] text-slate-500">
                                    {{ ev.event_ref }}
                                </p>
                            </td>
                            <td class="p-2.5 whitespace-nowrap">
                                <Link
                                    v-if="ev.employment_uuid"
                                    :href="`/employees/${ev.employment_uuid}`"
                                    class="font-semibold text-blue-700 hover:underline"
                                >
                                    {{ ev.first_name }} {{ ev.last_name }}
                                </Link>
                                <p class="font-mono text-[11px] text-slate-500">
                                    {{ ev.employee_number }} · {{ ev.legal_entity }}
                                </p>
                            </td>
                            <td class="p-2.5 whitespace-nowrap">
                                <Badge
                                    :variant="
                                        ev.event_type === 'Promotion With Raise'
                                            ? 'default'
                                            : ev.event_type === 'Promotion Without Raise'
                                              ? 'outline'
                                              : 'secondary'
                                    "
                                >
                                    {{ ev.event_type }}
                                </Badge>
                            </td>
                            <td class="p-2.5">
                                <span v-if="ev.previous_title !== ev.new_title">
                                    {{ ev.previous_title }} →
                                    <strong>{{ ev.new_title }}</strong>
                                </span>
                                <span v-else class="text-slate-700">
                                    {{ ev.new_title }}
                                </span>
                            </td>
                            <td class="p-2.5 text-right whitespace-nowrap font-mono">
                                {{ formatMoney(ev.previous_gross, ev.currency) }} →
                                <strong>{{ formatMoney(ev.new_gross, ev.currency) }}</strong>
                            </td>
                            <td class="p-2.5 text-right whitespace-nowrap font-mono font-bold">
                                <span
                                    :class="
                                        Number(ev.raise_pct_num ?? 0) > 0
                                            ? 'text-emerald-700'
                                            : Number(ev.raise_pct_num ?? 0) < 0
                                              ? 'text-red-600'
                                              : 'text-slate-600'
                                    "
                                >
                                    {{ ev.raise_pct }}
                                </span>
                            </td>
                            <td class="p-2.5 text-slate-600">{{ ev.reason }}</td>
                        </tr>
                    </tbody>
                </table>

                <div
                    v-if="activeList.length > 0"
                    class="flex flex-wrap items-center justify-between gap-2 pt-2 border-t border-slate-200 text-slate-600"
                >
                    <span>
                        Showing <strong>{{ rangeStart }}–{{ rangeEnd }}</strong> of
                        <strong>{{ activeList.length }}</strong> · Page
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

        <!-- VIEW 3: FX-NORMALIZED PAYROLL COST & GENDER PAY EQUITY -->
        <div v-else class="grid grid-cols-1 lg:grid-cols-2 gap-6">
            <Card>
                <CardHeader>
                    <CardTitle class="text-base">
                        FX-Normalized Cost by Country &amp; Legal Entity ({{
                            fxSummary.base_currency
                        }})
                    </CardTitle>
                </CardHeader>
                <CardContent class="overflow-x-auto">
                    <table class="w-full text-left border-collapse">
                        <thead class="border-b bg-slate-50 text-slate-600 uppercase text-[11px]">
                            <tr>
                                <th class="p-2">Entity / Country</th>
                                <th class="p-2 text-right">Staff</th>
                                <th class="p-2 text-right">Local Monthly</th>
                                <th class="p-2 text-right">
                                    {{ fxSummary.base_currency }} Monthly
                                </th>
                                <th class="p-2 text-right">Avg / Staff</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y">
                            <tr v-if="fxSummary.by_entity.length === 0">
                                <td colspan="5" class="p-4 text-center text-slate-500">
                                    No active compensation records found yet.
                                </td>
                            </tr>
                            <tr
                                v-for="e in fxSummary.by_entity"
                                :key="e.entity_code"
                                class="hover:bg-slate-50"
                            >
                                <td class="p-2">
                                    <p class="font-semibold text-slate-900">
                                        {{ e.country }} ({{ e.entity_code }})
                                    </p>
                                    <p class="text-[11px] text-slate-500">
                                        {{ e.legal_name }}
                                    </p>
                                </td>
                                <td class="p-2 text-right font-mono">
                                    {{ e.staff_count }}
                                </td>
                                <td class="p-2 text-right font-mono">
                                    {{
                                        formatMoney(
                                            e.local_monthly_total,
                                            e.local_currency,
                                        )
                                    }}
                                </td>
                                <td class="p-2 text-right font-mono font-bold text-slate-900">
                                    {{
                                        formatMoney(
                                            e.base_monthly_total,
                                            fxSummary.base_currency,
                                        )
                                    }}
                                </td>
                                <td class="p-2 text-right font-mono text-slate-600">
                                    {{
                                        formatMoney(
                                            e.avg_base_monthly,
                                            fxSummary.base_currency,
                                        )
                                    }}
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </CardContent>
            </Card>

            <Card>
                <CardHeader>
                    <CardTitle class="text-base">
                        Gender Pay Equity Summary ({{ fxSummary.base_currency }})
                    </CardTitle>
                </CardHeader>
                <CardContent class="overflow-x-auto">
                    <table class="w-full text-left border-collapse">
                        <thead class="border-b bg-slate-50 text-slate-600 uppercase text-[11px]">
                            <tr>
                                <th class="p-2">Gender</th>
                                <th class="p-2 text-right">Compensated Staff</th>
                                <th class="p-2 text-right">Avg Monthly</th>
                                <th class="p-2 text-right">Median Monthly</th>
                                <th class="p-2 text-right">Total Monthly</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y">
                            <tr v-if="fxSummary.by_gender.length === 0">
                                <td colspan="5" class="p-4 text-center text-slate-500">
                                    No active compensation records found yet.
                                </td>
                            </tr>
                            <tr
                                v-for="g in fxSummary.by_gender"
                                :key="g.gender"
                                class="hover:bg-slate-50"
                            >
                                <td class="p-2 font-semibold text-slate-900">
                                    {{ g.gender }}
                                </td>
                                <td class="p-2 text-right font-mono">
                                    {{ g.staff_count }}
                                </td>
                                <td class="p-2 text-right font-mono font-semibold">
                                    {{
                                        formatMoney(
                                            g.avg_base_monthly,
                                            fxSummary.base_currency,
                                        )
                                    }}
                                </td>
                                <td class="p-2 text-right font-mono">
                                    {{
                                        formatMoney(
                                            g.median_base_monthly,
                                            fxSummary.base_currency,
                                        )
                                    }}
                                </td>
                                <td class="p-2 text-right font-mono">
                                    {{
                                        formatMoney(
                                            g.base_monthly_total,
                                            fxSummary.base_currency,
                                        )
                                    }}
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </CardContent>
            </Card>

            <Card>
                <CardHeader>
                    <CardTitle class="text-base">
                        Department FX Payroll Cost ({{ fxSummary.base_currency }})
                    </CardTitle>
                </CardHeader>
                <CardContent class="overflow-x-auto">
                    <table class="w-full text-left border-collapse">
                        <thead class="border-b bg-slate-50 text-slate-600 uppercase text-[11px]">
                            <tr>
                                <th class="p-2">Department</th>
                                <th class="p-2 text-right">Staff</th>
                                <th class="p-2 text-right">Monthly Total</th>
                                <th class="p-2 text-right">Avg / Staff</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y">
                            <tr v-if="fxSummary.by_department.length === 0">
                                <td colspan="4" class="p-4 text-center text-slate-500">
                                    No active department compensation records found yet.
                                </td>
                            </tr>
                            <tr
                                v-for="d in fxSummary.by_department"
                                :key="d.department"
                                class="hover:bg-slate-50"
                            >
                                <td class="p-2 font-semibold text-slate-900">
                                    {{ d.department }}
                                </td>
                                <td class="p-2 text-right font-mono">
                                    {{ d.staff_count }}
                                </td>
                                <td class="p-2 text-right font-mono font-bold">
                                    {{
                                        formatMoney(
                                            d.base_monthly_total,
                                            fxSummary.base_currency,
                                        )
                                    }}
                                </td>
                                <td class="p-2 text-right font-mono text-slate-600">
                                    {{
                                        formatMoney(
                                            d.avg_base_monthly,
                                            fxSummary.base_currency,
                                        )
                                    }}
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </CardContent>
            </Card>

            <Card>
                <CardHeader>
                    <CardTitle class="text-base">
                        Job Title FX Payroll Cost ({{ fxSummary.by_title.length }})
                    </CardTitle>
                </CardHeader>
                <CardContent class="space-y-3 overflow-x-auto">
                    <table class="w-full text-left border-collapse">
                        <thead class="border-b bg-slate-50 text-slate-600 uppercase text-[11px]">
                            <tr>
                                <th class="p-2">Job Title</th>
                                <th class="p-2 text-right">Staff</th>
                                <th class="p-2 text-right">Monthly Total</th>
                                <th class="p-2 text-right">Avg / Staff</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y">
                            <tr v-if="pagedFxTitles.length === 0">
                                <td colspan="4" class="p-4 text-center text-slate-500">
                                    No active job-title compensation records found yet.
                                </td>
                            </tr>
                            <tr
                                v-for="t in pagedFxTitles"
                                :key="t.job_title"
                                class="hover:bg-slate-50"
                            >
                                <td class="p-2 font-semibold text-slate-900">
                                    {{ t.job_title }}
                                </td>
                                <td class="p-2 text-right font-mono">
                                    {{ t.staff_count }}
                                </td>
                                <td class="p-2 text-right font-mono font-bold">
                                    {{
                                        formatMoney(
                                            t.base_monthly_total,
                                            fxSummary.base_currency,
                                        )
                                    }}
                                </td>
                                <td class="p-2 text-right font-mono text-slate-600">
                                    {{
                                        formatMoney(
                                            t.avg_base_monthly,
                                            fxSummary.base_currency,
                                        )
                                    }}
                                </td>
                            </tr>
                        </tbody>
                    </table>
                    <div
                        v-if="fxTitleTotalPages > 1"
                        class="flex items-center justify-between pt-2 border-t text-slate-600"
                    >
                        <span>
                            Page {{ fxTitlePage }} of {{ fxTitleTotalPages }}
                        </span>
                        <div class="flex gap-1.5">
                            <Button
                                size="sm"
                                variant="outline"
                                class="h-7 px-2.5 text-xs"
                                :disabled="fxTitlePage <= 1"
                                @click="fxTitlePage--"
                            >
                                Prev
                            </Button>
                            <Button
                                size="sm"
                                variant="outline"
                                class="h-7 px-2.5 text-xs"
                                :disabled="fxTitlePage >= fxTitleTotalPages"
                                @click="fxTitlePage++"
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
