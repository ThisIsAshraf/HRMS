<script setup lang="ts">
import { computed } from "vue";
import { Card, CardContent, CardHeader, CardTitle } from "@/components/ui/card";

interface CountryItem {
    country_name: string;
    entity_id?: number;
    entity_code: string;
    legal_name?: string;
    headcount: number;
}

interface DeptItem {
    department_code?: string;
    department_name: string;
    staff_count: number;
}

interface TitleItem {
    job_title: string;
    staff_count: number;
}

interface DemoItem {
    gender_code?: string;
    gender: string;
    total: number;
}

interface TenureBandItem {
    band: string;
    count: number;
}

interface FunnelItem {
    stage_name: string;
    candidate_count: number;
}

const props = defineProps<{
    headcountByCountry: CountryItem[];
    departmentBreakdown: DeptItem[];
    jobTitleBreakdown?: TitleItem[];
    demographics: DemoItem[];
    tenureBands?: TenureBandItem[];
    recruitmentAnalytics: FunnelItem[];
    kpis?: {
        total_workforce: number;
        active_count: number;
        probation_count: number;
        separated_count: number;
        monthly_payroll_total: string;
    };
}>();

const emit = defineEmits<{
    (
        e: "drillDown",
        payload: {
            legal_entity_id?: number | string;
            department?: string;
            job_title?: string;
            gender?: string;
            search?: string;
            dataset?: string;
        },
    ): void;
}>();

const maxCountry = computed(() =>
    Math.max(1, ...props.headcountByCountry.map((x) => Number(x.headcount))),
);
const maxDept = computed(() =>
    Math.max(1, ...props.departmentBreakdown.map((x) => Number(x.staff_count))),
);
const topTitles = computed(() => (props.jobTitleBreakdown ?? []).slice(0, 10));
const maxTitle = computed(() =>
    Math.max(1, ...topTitles.value.map((x) => Number(x.staff_count))),
);
const maxTenure = computed(() =>
    Math.max(1, ...(props.tenureBands ?? []).map((x) => Number(x.count))),
);
const maxFunnel = computed(() =>
    Math.max(
        1,
        ...props.recruitmentAnalytics.map((x) => Number(x.candidate_count)),
    ),
);

const demoTotal = computed(() =>
    props.demographics.reduce((acc, d) => acc + Number(d.total || 0), 0),
);
const countryTotal = computed(() =>
    props.headcountByCountry.reduce(
        (acc, d) => acc + Number(d.headcount || 0),
        0,
    ),
);

const palette = [
    "#0f766e",
    "#2563eb",
    "#d97706",
    "#dc2626",
    "#7c3aed",
    "#64748b",
];

const donutSegments = computed(() => {
    const total = demoTotal.value;
    if (total <= 0) return [];
    const radius = 44;
    const circumference = 2 * Math.PI * radius;
    let offset = 0;

    return props.demographics.map((item, idx) => {
        const count = Number(item.total || 0);
        const pct = (count / total) * 100;
        const length = (count / total) * circumference;
        const seg = {
            gender: item.gender || "Unspecified",
            count,
            pct: Math.round(pct * 10) / 10,
            color: palette[idx % palette.length],
            dasharray: `${length} ${circumference}`,
            dashoffset: -offset,
        };
        offset += length;
        return seg;
    });
});

const trendPoints = computed(() => {
    const items = props.departmentBreakdown.slice(0, 6);
    if (items.length === 0) return "";
    const maxVal = Math.max(1, ...items.map((i) => Number(i.staff_count || 0)));
    return items
        .map((item, idx) => {
            const x =
                items.length === 1 ? 150 : (idx / (items.length - 1)) * 280 + 10;
            const y = 95 - (Number(item.staff_count || 0) / maxVal) * 75;
            return `${x},${y}`;
        })
        .join(" ");
});
</script>

<template>
    <div class="space-y-5 text-xs">
        <!-- Executive Metric Strip -->
        <div class="grid grid-cols-2 lg:grid-cols-4 gap-3">
            <div class="rounded-xl border border-slate-200 bg-white p-3.5 shadow-2xs">
                <p class="text-[11px] uppercase tracking-wider text-slate-400 font-semibold">
                    Scoped Headcount
                </p>
                <p class="mt-1 text-xl font-bold text-slate-900">
                    {{ countryTotal }}
                </p>
                <p class="text-[11px] text-emerald-700 mt-0.5">
                    Across {{ headcountByCountry.length }} entities
                </p>
            </div>
            <div class="rounded-xl border border-slate-200 bg-white p-3.5 shadow-2xs">
                <p class="text-[11px] uppercase tracking-wider text-slate-400 font-semibold">
                    Active Ratio
                </p>
                <p class="mt-1 text-xl font-bold text-emerald-700">
                    {{
                        kpis?.total_workforce
                            ? Math.round(
                                  ((kpis.active_count || 0) /
                                      kpis.total_workforce) *
                                      100,
                              )
                            : 0
                    }}%
                </p>
                <p class="text-[11px] text-slate-500 mt-0.5">
                    {{ kpis?.active_count ?? 0 }} active staff
                </p>
            </div>
            <div class="rounded-xl border border-slate-200 bg-white p-3.5 shadow-2xs">
                <p class="text-[11px] uppercase tracking-wider text-slate-400 font-semibold">
                    Departments / Titles
                </p>
                <p class="mt-1 text-xl font-bold text-blue-700">
                    {{ departmentBreakdown.length }} /
                    {{ (jobTitleBreakdown ?? []).length }}
                </p>
                <p class="text-[11px] text-slate-500 mt-0.5">
                    Click any bar to filter
                </p>
            </div>
            <div class="rounded-xl border border-slate-200 bg-white p-3.5 shadow-2xs">
                <p class="text-[11px] uppercase tracking-wider text-slate-400 font-semibold">
                    Pipeline Candidates
                </p>
                <p class="mt-1 text-xl font-bold text-indigo-700">
                    {{
                        recruitmentAnalytics.reduce(
                            (a, b) => a + Number(b.candidate_count || 0),
                            0,
                        )
                    }}
                </p>
                <p class="text-[11px] text-slate-500 mt-0.5">
                    {{ recruitmentAnalytics.length }} active stages
                </p>
            </div>
        </div>

        <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
            <Card>
                <CardHeader class="flex flex-row items-center justify-between">
                    <CardTitle class="text-base">
                        Headcount by Country &amp; Entity
                    </CardTitle>
                    <span class="text-[11px] text-slate-400">
                        Click to drill down
                    </span>
                </CardHeader>
                <CardContent class="space-y-3">
                    <button
                        v-for="hc in headcountByCountry"
                        :key="hc.entity_code"
                        type="button"
                        class="w-full text-left space-y-1 rounded-md p-1.5 -mx-1.5 hover:bg-slate-50 transition"
                        @click="
                            emit('drillDown', {
                                dataset: 'employees',
                                legal_entity_id: hc.entity_id ?? '',
                                search: hc.entity_id ? '' : hc.entity_code,
                            })
                        "
                    >
                        <div class="flex justify-between font-medium">
                            <span class="text-slate-800">
                                {{ hc.country_name }} ({{ hc.entity_code }})
                            </span>
                            <span class="font-mono text-slate-600">
                                {{ hc.headcount }} staff
                            </span>
                        </div>
                        <div class="h-2.5 w-full rounded-full bg-slate-100 overflow-hidden">
                            <div
                                class="h-full bg-blue-600 rounded-full transition-all"
                                :style="{
                                    width: `${Math.round((Number(hc.headcount) / maxCountry) * 100)}%`,
                                }"
                            />
                        </div>
                    </button>
                </CardContent>
            </Card>

            <Card>
                <CardHeader class="flex flex-row items-center justify-between">
                    <CardTitle class="text-base">
                        Department Workforce Trend &amp; Bars
                    </CardTitle>
                    <span class="text-[11px] text-slate-400">
                        Click to drill down
                    </span>
                </CardHeader>
                <CardContent class="space-y-3">
                    <svg
                        v-if="trendPoints"
                        viewBox="0 0 300 105"
                        class="w-full h-24 rounded-lg bg-slate-50 border border-slate-100 p-2"
                    >
                        <polyline
                            fill="none"
                            stroke="#059669"
                            stroke-width="3"
                            stroke-linecap="round"
                            stroke-linejoin="round"
                            :points="trendPoints"
                        />
                    </svg>
                    <button
                        v-for="d in departmentBreakdown.slice(0, 10)"
                        :key="d.department_name"
                        type="button"
                        class="w-full text-left space-y-1 rounded-md p-1.5 -mx-1.5 hover:bg-slate-50 transition"
                        @click="
                            emit('drillDown', {
                                dataset: 'employees',
                                department: d.department_name,
                            })
                        "
                    >
                        <div class="flex justify-between font-medium">
                            <span class="text-slate-800">
                                {{ d.department_name }}
                            </span>
                            <span class="font-mono text-slate-600">
                                {{ d.staff_count }} staff
                            </span>
                        </div>
                        <div class="h-2.5 w-full rounded-full bg-slate-100 overflow-hidden">
                            <div
                                class="h-full bg-emerald-600 rounded-full transition-all"
                                :style="{
                                    width: `${Math.round((Number(d.staff_count) / maxDept) * 100)}%`,
                                }"
                            />
                        </div>
                    </button>
                </CardContent>
            </Card>

            <Card>
                <CardHeader class="flex flex-row items-center justify-between">
                    <CardTitle class="text-base">
                        Top Job Titles / Roles
                    </CardTitle>
                    <span class="text-[11px] text-slate-400">
                        Click to drill down
                    </span>
                </CardHeader>
                <CardContent class="space-y-2.5">
                    <button
                        v-for="t in topTitles"
                        :key="t.job_title"
                        type="button"
                        class="w-full text-left space-y-1 rounded-md p-1.5 -mx-1.5 hover:bg-slate-50 transition"
                        @click="
                            emit('drillDown', {
                                dataset: 'employees',
                                job_title: t.job_title,
                            })
                        "
                    >
                        <div class="flex justify-between font-medium">
                            <span class="text-slate-800">{{ t.job_title }}</span>
                            <span class="font-mono text-slate-600">
                                {{ t.staff_count }} staff
                            </span>
                        </div>
                        <div class="h-2.5 w-full rounded-full bg-slate-100 overflow-hidden">
                            <div
                                class="h-full bg-cyan-600 rounded-full transition-all"
                                :style="{
                                    width: `${Math.round((Number(t.staff_count) / maxTitle) * 100)}%`,
                                }"
                            />
                        </div>
                    </button>
                    <p v-if="topTitles.length === 0" class="text-slate-500">
                        No job title records available.
                    </p>
                </CardContent>
            </Card>

            <Card>
                <CardHeader class="flex flex-row items-center justify-between">
                    <CardTitle class="text-base">
                        Gender &amp; Demographic Split
                    </CardTitle>
                    <span class="text-[11px] text-slate-400">
                        Click row to filter
                    </span>
                </CardHeader>
                <CardContent class="flex flex-col sm:flex-row items-center gap-6">
                    <div class="relative w-32 h-32 shrink-0">
                        <svg viewBox="0 0 120 120" class="w-full h-full -rotate-90">
                            <circle
                                cx="60"
                                cy="60"
                                r="44"
                                fill="none"
                                stroke="#e2e8f0"
                                stroke-width="14"
                            />
                            <circle
                                v-for="seg in donutSegments"
                                :key="seg.gender"
                                cx="60"
                                cy="60"
                                r="44"
                                fill="none"
                                :stroke="seg.color"
                                stroke-width="14"
                                :stroke-dasharray="seg.dasharray"
                                :stroke-dashoffset="seg.dashoffset"
                            />
                        </svg>
                        <div
                            class="absolute inset-0 flex flex-col items-center justify-center text-center"
                        >
                            <span class="text-base font-bold text-slate-900">
                                {{ demoTotal }}
                            </span>
                            <span class="text-[10px] text-slate-500">
                                Profiles
                            </span>
                        </div>
                    </div>

                    <div class="flex-1 w-full space-y-1.5">
                        <button
                            v-for="seg in donutSegments"
                            :key="seg.gender"
                            type="button"
                            class="w-full flex items-center justify-between border-b border-slate-100 pb-1.5 pt-1 hover:bg-slate-50 rounded px-1 transition"
                            @click="
                                emit('drillDown', {
                                    dataset: 'employees',
                                    gender: seg.gender,
                                })
                            "
                        >
                            <div class="flex items-center gap-2">
                                <span
                                    class="w-2.5 h-2.5 rounded-full"
                                    :style="{ backgroundColor: seg.color }"
                                />
                                <span class="font-medium text-slate-800">
                                    {{ seg.gender }}
                                </span>
                            </div>
                            <span class="font-mono text-slate-600">
                                {{ seg.count }} ({{ seg.pct }}%)
                            </span>
                        </button>
                        <p
                            v-if="donutSegments.length === 0"
                            class="text-slate-500"
                        >
                            No demographic records available.
                        </p>
                    </div>
                </CardContent>
            </Card>

            <Card>
                <CardHeader>
                    <CardTitle class="text-base">
                        Workforce Tenure Distribution
                    </CardTitle>
                </CardHeader>
                <CardContent class="space-y-3">
                    <div
                        v-for="tb in tenureBands ?? []"
                        :key="tb.band"
                        class="space-y-1"
                    >
                        <div class="flex justify-between font-medium">
                            <span class="text-slate-800">{{ tb.band }}</span>
                            <span class="font-mono text-slate-600">
                                {{ tb.count }} staff
                            </span>
                        </div>
                        <div class="h-2.5 w-full rounded-full bg-slate-100 overflow-hidden">
                            <div
                                class="h-full bg-amber-500 rounded-full transition-all"
                                :style="{
                                    width: `${Math.round((Number(tb.count) / maxTenure) * 100)}%`,
                                }"
                            />
                        </div>
                    </div>
                    <p
                        v-if="(tenureBands ?? []).length === 0"
                        class="text-slate-500"
                    >
                        No tenure records available.
                    </p>
                </CardContent>
            </Card>

            <Card>
                <CardHeader>
                    <CardTitle class="text-base">
                        Recruitment Pipeline Funnel
                    </CardTitle>
                </CardHeader>
                <CardContent class="space-y-3">
                    <div
                        v-for="stage in recruitmentAnalytics"
                        :key="stage.stage_name"
                        class="space-y-1"
                    >
                        <div class="flex justify-between font-medium">
                            <span class="text-slate-800">
                                {{ stage.stage_name }}
                            </span>
                            <span class="font-mono text-slate-600">
                                {{ stage.candidate_count }} candidates
                            </span>
                        </div>
                        <div class="h-2.5 w-full rounded-full bg-slate-100 overflow-hidden">
                            <div
                                class="h-full bg-indigo-600 rounded-full transition-all"
                                :style="{
                                    width: `${Math.round((Number(stage.candidate_count) / maxFunnel) * 100)}%`,
                                }"
                            />
                        </div>
                    </div>
                    <p
                        v-if="recruitmentAnalytics.length === 0"
                        class="text-slate-500"
                    >
                        No active recruitment funnel records.
                    </p>
                </CardContent>
            </Card>
        </div>
    </div>
</template>
