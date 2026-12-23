<script setup lang="ts">
import { computed, ref, watch } from "vue";
import { Link } from "@inertiajs/vue3";
import { Inbox, Layers, Users } from "@lucide/vue";
import DepartmentDistributionView, {
    type DeptBreakdownRow,
} from "@/components/Dashboard/DepartmentDistributionView.vue";
import { Button } from "@/components/ui/button";
import { Badge } from "@/components/ui/badge";
import {
    Card,
    CardContent,
    CardDescription,
    CardHeader,
    CardTitle,
} from "@/components/ui/card";

export type { DeptBreakdownRow };

export interface StatusBreakdownRow {
    code: string;
    name: string;
    is_active_workforce: boolean;
    total: number;
    by_entity: Record<number, number>;
}

export interface HiringMonthPoint {
    month_key: string;
    label: string;
    full_label: string;
    total: number;
    by_entity: Record<number, number>;
}

const props = defineProps<{
    showVisualCharts: boolean;
    showDonutAndPulse: boolean;
    defaultChartTab: "departments" | "entities" | "hiring_trend" | string;
    defaultDeptView?: "unified" | "entity_split" | string;
    defaultTrendMonths: number;
    defaultPerPage: number;
    selectedEntityId: number | null;
    colors?: {
        chart_primary?: string;
        chart_secondary?: string;
    };
    texts?: {
        charts_title?: string;
        charts_subtitle?: string;
        donut_title?: string;
        donut_subtitle?: string;
    };
    legalEntities: Array<{
        id: number;
        uuid: string;
        code: string;
        legal_name: string;
        country_name: string;
        currency_code: string;
        timezone: string;
        employees_count: number;
        branches_count: number;
        departments_count: number;
        new_hires_90d: number;
    }>;
    departments: DeptBreakdownRow[];
    statuses: StatusBreakdownRow[];
    hiringTrend: HiringMonthPoint[];
    pulse: {
        approvals_total: number;
        ess_requests: { total: number; by_entity: Record<number, number> };
        onboarding_intakes: { total: number; by_entity: Record<number, number> };
        leave_requests: { total: number; by_entity: Record<number, number> };
        expense_claims: { total: number; by_entity: Record<number, number> };
        hr_service_requests: { total: number; by_entity: Record<number, number> };
        today_clocked_in: { total: number; by_entity: Record<number, number> };
        today_on_leave: { total: number; by_entity: Record<number, number> };
    };
}>();

const emit = defineEmits<{
    (e: "selectEntity", entityId: number | null): void;
}>();

const chartPrimary = computed(() => props.colors?.chart_primary || "#7f1d1d");
const chartSecondary = computed(
    () => props.colors?.chart_secondary || "#f43f5e",
);

const activeChartTab = ref<"departments" | "entities" | "hiring_trend">(
    props.defaultChartTab === "entities" ||
        props.defaultChartTab === "hiring_trend"
        ? props.defaultChartTab
        : "departments",
);

const trendWindow = ref<6 | 12>(props.defaultTrendMonths === 6 ? 6 : 12);

const entityPage = ref(1);
const entityPageSize = ref(Math.max(4, props.defaultPerPage || 8));

watch(
    () => props.selectedEntityId,
    () => {
        entityPage.value = 1;
    },
);

const totalEntityEmployees = computed(() =>
    Math.max(
        1,
        props.legalEntities.reduce((s, e) => s + e.employees_count, 0),
    ),
);
const entityTotalPages = computed(() =>
    Math.max(1, Math.ceil(props.legalEntities.length / entityPageSize.value)),
);
const pagedEntities = computed(() => {
    const safe = Math.min(
        Math.max(1, entityPage.value),
        entityTotalPages.value,
    );
    const start = (safe - 1) * entityPageSize.value;
    return props.legalEntities.slice(start, start + entityPageSize.value);
});

const hoveredMonthKey = ref<string | null>(null);
const visibleTrend = computed(() => {
    const slice = props.hiringTrend.slice(-trendWindow.value);
    return slice.map((pt) => {
        const count =
            props.selectedEntityId !== null
                ? Number(pt.by_entity?.[props.selectedEntityId] ?? 0)
                : pt.total;
        return {
            ...pt,
            scopedCount: count,
        };
    });
});

const maxTrendValue = computed(() =>
    Math.max(1, ...visibleTrend.value.map((p) => p.scopedCount)),
);
const totalHiresInWindow = computed(() =>
    visibleTrend.value.reduce((s, p) => s + p.scopedCount, 0),
);
const avgHiresPerMonth = computed(() =>
    (totalHiresInWindow.value / Math.max(1, visibleTrend.value.length)).toFixed(
        1,
    ),
);
const hoveredMonthObj = computed(() =>
    visibleTrend.value.find((m) => m.month_key === hoveredMonthKey.value),
);

const palette = computed(() => [
    chartPrimary.value,
    "#059669",
    "#0284c7",
    "#d97706",
    "#7c3aed",
    "#475569",
]);

const hoveredStatusCode = ref<string | null>(null);
const circumference = 2 * Math.PI * 56;

const scopedStatuses = computed(() => {
    return props.statuses
        .map((st, idx) => {
            const count =
                props.selectedEntityId !== null
                    ? Number(st.by_entity?.[props.selectedEntityId] ?? 0)
                    : st.total;
            return {
                code: st.code,
                name: st.name,
                count,
                color: palette.value[idx % palette.value.length],
            };
        })
        .filter((s) => s.count > 0);
});

const totalStatusHeadcount = computed(() =>
    scopedStatuses.value.reduce((s, x) => s + x.count, 0),
);

const donutSegments = computed(() => {
    const total = Math.max(1, totalStatusHeadcount.value);
    let cumulativeFraction = 0;
    return scopedStatuses.value.map((st) => {
        const fraction = st.count / total;
        const arcLength = fraction * circumference;
        const dashOffset = -cumulativeFraction * circumference;
        cumulativeFraction += fraction;
        return {
            ...st,
            pct: Math.round(fraction * 1000) / 10,
            dashArray: `${arcLength} ${circumference}`,
            dashOffset,
        };
    });
});

const activeDonutFocus = computed(() =>
    donutSegments.value.find((s) => s.code === hoveredStatusCode.value),
);

const countForEntity = (bucket: {
    total: number;
    by_entity?: Record<number, number>;
}): number => {
    if (props.selectedEntityId === null) return bucket?.total ?? 0;
    return Number(bucket?.by_entity?.[props.selectedEntityId] ?? 0);
};

const actionRows = computed(() => [
    {
        key: "ess",
        label: "Pending ESS Profile / Family / Reference Changes",
        count: countForEntity(props.pulse.ess_requests),
        href: "/approvals",
    },
    {
        key: "onboarding",
        label: "Onboarding Packets Ready for HR / Manager Review",
        count: props.pulse.onboarding_intakes?.total ?? 0,
        href: "/approvals",
    },
    {
        key: "leaves",
        label: "Pending Leave Approval Requests",
        count: countForEntity(props.pulse.leave_requests),
        href: "/approvals",
    },
    {
        key: "expenses",
        label: "Pending Multi-Currency Expense Claims",
        count: countForEntity(props.pulse.expense_claims),
        href: "/approvals",
    },
    {
        key: "hr_tickets",
        label: "Open HR Helpdesk & Certificate Requests",
        count: countForEntity(props.pulse.hr_service_requests),
        href: "/ess",
    },
]);
</script>

<template>
    <div
        v-if="showVisualCharts || showDonutAndPulse"
        class="grid grid-cols-1 xl:grid-cols-12 gap-6 items-start"
    >
        <!-- Left (7 cols): Interactive Department, Entity & Hiring Velocity Charts -->
        <Card
            v-if="showVisualCharts"
            :class="showDonutAndPulse ? 'xl:col-span-7' : 'xl:col-span-12'"
        >
            <CardHeader class="pb-3 space-y-3">
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <div>
                        <CardTitle class="text-base flex items-center gap-2">
                            <Layers
                                class="w-4 h-4"
                                :style="{ color: chartPrimary }"
                            />
                            {{
                                texts?.charts_title ||
                                "Workforce Distribution & Hiring Velocity"
                            }}
                        </CardTitle>
                        <CardDescription class="text-xs">
                            {{
                                texts?.charts_subtitle ||
                                "Switch views interactively or click any legal entity to isolate metrics."
                            }}
                        </CardDescription>
                    </div>

                    <div
                        class="inline-flex rounded-lg border border-slate-200 bg-slate-100 p-0.5 text-xs"
                    >
                        <button
                            type="button"
                            class="px-2.5 py-1 rounded-md font-medium transition"
                            :class="
                                activeChartTab === 'departments'
                                    ? 'bg-white text-slate-900 shadow-xs'
                                    : 'text-slate-600 hover:text-slate-900'
                            "
                            @click="activeChartTab = 'departments'"
                        >
                            By Department
                        </button>
                        <button
                            type="button"
                            class="px-2.5 py-1 rounded-md font-medium transition"
                            :class="
                                activeChartTab === 'entities'
                                    ? 'bg-white text-slate-900 shadow-xs'
                                    : 'text-slate-600 hover:text-slate-900'
                            "
                            @click="activeChartTab = 'entities'"
                        >
                            By Entity
                        </button>
                        <button
                            type="button"
                            class="px-2.5 py-1 rounded-md font-medium transition"
                            :class="
                                activeChartTab === 'hiring_trend'
                                    ? 'bg-white text-slate-900 shadow-xs'
                                    : 'text-slate-600 hover:text-slate-900'
                            "
                            @click="activeChartTab = 'hiring_trend'"
                        >
                            Hiring Trend
                        </button>
                    </div>
                </div>
            </CardHeader>

            <CardContent class="space-y-4 text-xs">
                <!-- TAB 1: Modular Grouped / Per-Entity Department Distribution -->
                <DepartmentDistributionView
                    v-if="activeChartTab === 'departments'"
                    :departments="departments"
                    :legal-entities="legalEntities"
                    :selected-entity-id="selectedEntityId"
                    :default-view-mode="defaultDeptView || 'unified'"
                    :default-per-page="defaultPerPage"
                    :chart-primary="chartPrimary"
                    :chart-secondary="chartSecondary"
                />

                <!-- TAB 2: Paginated Legal Entity & Jurisdiction Comparison -->
                <div
                    v-else-if="activeChartTab === 'entities'"
                    class="space-y-3"
                >
                    <div
                        v-for="le in pagedEntities"
                        :key="le.id"
                        class="rounded-xl border p-3.5 transition space-y-2.5"
                        :class="
                            selectedEntityId === le.id
                                ? 'border-slate-900 bg-slate-50 shadow-xs'
                                : 'border-slate-200 bg-white hover:border-slate-300'
                        "
                    >
                        <div
                            class="flex flex-wrap items-center justify-between gap-2"
                        >
                            <div>
                                <div class="flex items-center gap-2">
                                    <Badge
                                        variant="outline"
                                        class="font-mono bg-slate-50"
                                    >
                                        {{ le.code }}
                                    </Badge>
                                    <Link
                                        :href="`/organization/legal-entities/${le.uuid}`"
                                        class="font-bold text-sm text-slate-900 hover:text-blue-700 hover:underline"
                                    >
                                        {{ le.legal_name }}
                                    </Link>
                                </div>
                                <p class="text-[11px] text-slate-500 mt-1">
                                    {{ le.country_name }} ·
                                    {{ le.currency_code }} · {{ le.timezone }} ·
                                    {{ le.branches_count }} Branch(es) ·
                                    {{ le.departments_count }} Dept(s)
                                </p>
                            </div>

                            <div class="flex items-center gap-2.5">
                                <div class="text-right font-mono">
                                    <p class="text-sm font-extrabold text-slate-900">
                                        {{ le.employees_count }} emp
                                        <span class="text-[11px] font-normal text-slate-500">
                                            ({{
                                                (
                                                    Math.round(
                                                        (le.employees_count /
                                                            totalEntityEmployees) *
                                                            1000,
                                                    ) / 10
                                                ).toFixed(1)
                                            }}%)
                                        </span>
                                    </p>
                                    <p class="text-[10px] text-emerald-700">
                                        +{{ le.new_hires_90d }} hired (90d)
                                    </p>
                                </div>
                                <Button
                                    type="button"
                                    size="sm"
                                    :variant="
                                        selectedEntityId === le.id
                                            ? 'default'
                                            : 'outline'
                                    "
                                    class="h-7 text-xs"
                                    @click="
                                        emit(
                                            'selectEntity',
                                            selectedEntityId === le.id
                                                ? null
                                                : le.id,
                                        )
                                    "
                                >
                                    {{
                                        selectedEntityId === le.id
                                            ? "Active Filter"
                                            : "Filter Scope"
                                    }}
                                </Button>
                            </div>
                        </div>

                        <div
                            class="h-2.5 w-full rounded-full bg-slate-100 overflow-hidden"
                        >
                            <div
                                class="h-full rounded-full transition-all duration-500"
                                :style="{
                                    width: `${Math.max(4, Math.round((le.employees_count / totalEntityEmployees) * 100))}%`,
                                    background: `linear-gradient(90deg, ${chartPrimary}, ${chartSecondary})`,
                                }"
                            />
                        </div>
                    </div>

                    <div
                        v-if="legalEntities.length > 0"
                        class="flex flex-wrap items-center justify-between gap-2 pt-2 border-t text-slate-600"
                    >
                        <span>
                            Page <strong>{{ entityPage }}</strong> of
                            <strong>{{ entityTotalPages }}</strong> ({{
                                legalEntities.length
                            }}
                            entities)
                        </span>
                        <div class="flex items-center gap-1.5">
                            <Button
                                size="sm"
                                variant="outline"
                                class="h-7 px-2.5 text-xs"
                                :disabled="entityPage <= 1"
                                @click="entityPage--"
                            >
                                Prev
                            </Button>
                            <Button
                                size="sm"
                                variant="outline"
                                class="h-7 px-2.5 text-xs"
                                :disabled="entityPage >= entityTotalPages"
                                @click="entityPage++"
                            >
                                Next
                            </Button>
                        </div>
                    </div>
                </div>

                <!-- TAB 3: Interactive Hiring Velocity Chart -->
                <div v-else class="space-y-3">
                    <div
                        class="flex flex-wrap items-center justify-between gap-2"
                    >
                        <div class="flex flex-wrap items-center gap-2">
                            <span class="font-bold text-slate-900">
                                {{ totalHiresInWindow }} Hire(s)
                            </span>
                            <span class="text-slate-500">
                                over {{ trendWindow }}M · Avg
                                <strong class="font-mono text-slate-700">{{
                                    avgHiresPerMonth
                                }}</strong>
                                /mo
                            </span>
                            <span
                                v-if="hoveredMonthObj"
                                class="inline-flex items-center rounded-md bg-slate-900 text-white px-2 py-0.5 text-[11px] font-mono"
                            >
                                {{ hoveredMonthObj.full_label }}:
                                {{ hoveredMonthObj.scopedCount }} hire(s)
                            </span>
                        </div>

                        <div
                            class="inline-flex rounded border border-slate-200 bg-slate-50 p-0.5"
                        >
                            <button
                                type="button"
                                class="px-2 py-0.5 rounded text-[11px] font-medium"
                                :class="
                                    trendWindow === 6
                                        ? 'bg-white shadow-xs text-slate-900'
                                        : 'text-slate-500'
                                "
                                @click="trendWindow = 6"
                            >
                                6M
                            </button>
                            <button
                                type="button"
                                class="px-2 py-0.5 rounded text-[11px] font-medium"
                                :class="
                                    trendWindow === 12
                                        ? 'bg-white shadow-xs text-slate-900'
                                        : 'text-slate-500'
                                "
                                @click="trendWindow = 12"
                            >
                                12M
                            </button>
                        </div>
                    </div>

                    <div
                        class="rounded-xl border border-slate-200 bg-gradient-to-b from-slate-50/90 to-white p-4"
                    >
                        <div
                            class="grid gap-2 items-end h-52"
                            :style="{
                                gridTemplateColumns: `repeat(${Math.max(1, visibleTrend.length)}, minmax(0, 1fr))`,
                            }"
                        >
                            <div
                                v-for="pt in visibleTrend"
                                :key="pt.month_key"
                                class="flex flex-col items-center justify-end h-full gap-1.5 group cursor-pointer"
                                @mouseenter="hoveredMonthKey = pt.month_key"
                                @mouseleave="hoveredMonthKey = null"
                            >
                                <span
                                    class="font-mono text-[10px] font-semibold transition"
                                    :class="
                                        hoveredMonthKey === pt.month_key
                                            ? 'text-slate-900 scale-110'
                                            : 'text-slate-500'
                                    "
                                >
                                    {{ pt.scopedCount }}
                                </span>
                                <div
                                    class="w-full max-w-[34px] rounded-t-md transition-all duration-300"
                                    :class="
                                        hoveredMonthKey === pt.month_key
                                            ? 'ring-2 ring-slate-900/20 brightness-110'
                                            : ''
                                    "
                                    :style="{
                                        height: `${Math.max(6, Math.round((pt.scopedCount / maxTrendValue) * 145))}px`,
                                        background:
                                            pt.scopedCount > 0
                                                ? `linear-gradient(0deg, ${chartPrimary}, ${chartSecondary})`
                                                : '#e2e8f0',
                                    }"
                                />
                                <span
                                    class="text-[10px] text-slate-500 font-mono truncate"
                                >
                                    {{ pt.label }}
                                </span>
                            </div>
                        </div>
                    </div>
                </div>
            </CardContent>
        </Card>

        <!-- Right (5 cols): Interactive SVG Status Donut & Approvals Action Center -->
        <Card
            v-if="showDonutAndPulse"
            :class="showVisualCharts ? 'xl:col-span-5' : 'xl:col-span-12'"
        >
            <CardHeader class="pb-3">
                <CardTitle class="text-base flex items-center gap-2">
                    <Users
                        class="w-4 h-4"
                        :style="{ color: chartPrimary }"
                    />
                    {{
                        texts?.donut_title ||
                        "Workforce Status Mix & Action Center"
                    }}
                </CardTitle>
                <CardDescription class="text-xs">
                    {{
                        texts?.donut_subtitle ||
                        "Hover any status slice to inspect composition, or jump straight into pending approvals."
                    }}
                </CardDescription>
            </CardHeader>

            <CardContent class="space-y-4 text-xs">
                <div
                    class="flex flex-col sm:flex-row items-center gap-4 rounded-xl border border-slate-200 bg-slate-50/70 p-3.5"
                >
                    <div class="relative w-36 h-36 shrink-0">
                        <svg
                            viewBox="0 0 160 160"
                            class="w-full h-full -rotate-90"
                        >
                            <circle
                                cx="80"
                                cy="80"
                                r="56"
                                fill="none"
                                stroke="#e2e8f0"
                                stroke-width="18"
                            />
                            <circle
                                v-for="seg in donutSegments"
                                :key="seg.code"
                                cx="80"
                                cy="80"
                                r="56"
                                fill="none"
                                :stroke="seg.color"
                                :stroke-width="
                                    hoveredStatusCode === seg.code ? 22 : 18
                                "
                                :stroke-dasharray="seg.dashArray"
                                :stroke-dashoffset="seg.dashOffset"
                                class="transition-all duration-300 cursor-pointer"
                                @mouseenter="hoveredStatusCode = seg.code"
                                @mouseleave="hoveredStatusCode = null"
                            />
                        </svg>
                        <div
                            class="absolute inset-0 flex flex-col items-center justify-center text-center pointer-events-none px-2"
                        >
                            <span
                                class="text-xl font-extrabold font-mono text-slate-900 leading-none"
                            >
                                {{
                                    activeDonutFocus
                                        ? activeDonutFocus.count
                                        : totalStatusHeadcount
                                }}
                            </span>
                            <span
                                class="text-[10px] font-medium text-slate-500 mt-1 truncate max-w-[92px]"
                            >
                                {{
                                    activeDonutFocus
                                        ? `${activeDonutFocus.name} (${activeDonutFocus.pct}%)`
                                        : "In Scope"
                                }}
                            </span>
                        </div>
                    </div>

                    <div class="flex-1 w-full space-y-1.5">
                        <div
                            v-for="seg in donutSegments"
                            :key="seg.code"
                            class="flex items-center justify-between gap-2 px-2.5 py-1.5 rounded-md border bg-white cursor-pointer transition"
                            :class="
                                hoveredStatusCode === seg.code
                                    ? 'border-slate-900 shadow-xs'
                                    : 'border-slate-200/80 hover:border-slate-300'
                            "
                            @mouseenter="hoveredStatusCode = seg.code"
                            @mouseleave="hoveredStatusCode = null"
                        >
                            <span class="flex items-center gap-2 font-medium">
                                <span
                                    class="w-2.5 h-2.5 rounded-full shrink-0"
                                    :style="{ backgroundColor: seg.color }"
                                />
                                {{ seg.name }}
                            </span>
                            <span class="font-mono text-slate-700">
                                <strong>{{ seg.count }}</strong>
                                <span class="text-slate-400 ml-1"
                                    >({{ seg.pct }}%)</span
                                >
                            </span>
                        </div>
                    </div>
                </div>

                <div class="space-y-2">
                    <div class="flex items-center justify-between">
                        <span
                            class="font-semibold text-slate-800 flex items-center gap-1.5"
                        >
                            <Inbox class="w-3.5 h-3.5 text-amber-600" />
                            Operational Queues &amp; Approvals
                        </span>
                        <Link
                            href="/approvals"
                            class="text-[11px] font-semibold text-blue-700 hover:underline"
                        >
                            Open Inbox →
                        </Link>
                    </div>

                    <Link
                        v-for="act in actionRows"
                        :key="act.key"
                        :href="act.href"
                        class="flex items-center justify-between gap-2 rounded-lg border px-3 py-2 transition"
                        :class="
                            act.count > 0
                                ? 'border-amber-200 bg-amber-50/50 hover:bg-amber-50'
                                : 'border-slate-200 bg-white hover:bg-slate-50'
                        "
                    >
                        <span class="text-slate-700 font-medium">
                            {{ act.label }}
                        </span>
                        <Badge
                            :variant="act.count > 0 ? 'default' : 'outline'"
                            class="font-mono"
                        >
                            {{ act.count }}
                        </Badge>
                    </Link>
                </div>
            </CardContent>
        </Card>
    </div>
</template>
