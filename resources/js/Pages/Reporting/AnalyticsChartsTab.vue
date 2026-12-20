<script setup lang="ts">
import { computed } from 'vue';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';

interface CountryItem {
    country_name: string;
    entity_code: string;
    legal_name?: string;
    headcount: number;
}

interface DeptItem {
    department_code?: string;
    department_name: string;
    staff_count: number;
}

interface DemoItem {
    gender: string;
    total: number;
}

interface FunnelItem {
    stage_name: string;
    candidate_count: number;
}

const props = defineProps<{
    headcountByCountry: CountryItem[];
    departmentBreakdown: DeptItem[];
    demographics: DemoItem[];
    recruitmentAnalytics: FunnelItem[];
}>();

const emit = defineEmits<{
    (e: 'drillDown', payload: { department?: string; search?: string }): void;
}>();

const maxCountry = computed(() => Math.max(1, ...props.headcountByCountry.map((x) => Number(x.headcount))));
const maxDept = computed(() => Math.max(1, ...props.departmentBreakdown.map((x) => Number(x.staff_count))));
const maxFunnel = computed(() => Math.max(1, ...props.recruitmentAnalytics.map((x) => Number(x.candidate_count))));

const demoTotal = computed(() => props.demographics.reduce((acc, d) => acc + Number(d.total || 0), 0));

const palette = ['#0f766e', '#2563eb', '#d97706', '#dc2626', '#7c3aed', '#64748b'];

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
            gender: item.gender || 'unspecified',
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
</script>

<template>
    <div class="grid grid-cols-1 lg:grid-cols-2 gap-6 text-xs">
        <Card>
            <CardHeader class="flex flex-row items-center justify-between">
                <CardTitle class="text-base">Headcount by Country &amp; Entity</CardTitle>
                <span class="text-[11px] text-slate-400">Click bar to drill down</span>
            </CardHeader>
            <CardContent class="space-y-3">
                <button
                    v-for="hc in headcountByCountry"
                    :key="hc.entity_code"
                    type="button"
                    class="w-full text-left space-y-1 rounded-md p-1.5 -mx-1.5 hover:bg-slate-50 transition"
                    @click="emit('drillDown', { search: hc.entity_code })"
                >
                    <div class="flex justify-between font-medium">
                        <span class="text-slate-800">{{ hc.country_name }} ({{ hc.entity_code }})</span>
                        <span class="font-mono text-slate-600">{{ hc.headcount }} staff</span>
                    </div>
                    <div class="h-2.5 w-full rounded-full bg-slate-100 overflow-hidden">
                        <div
                            class="h-full bg-blue-600 rounded-full transition-all"
                            :style="{ width: `${Math.round((Number(hc.headcount) / maxCountry) * 100)}%` }"
                        />
                    </div>
                </button>
            </CardContent>
        </Card>

        <Card>
            <CardHeader class="flex flex-row items-center justify-between">
                <CardTitle class="text-base">Department Workforce Distribution</CardTitle>
                <span class="text-[11px] text-slate-400">Click bar to drill down</span>
            </CardHeader>
            <CardContent class="space-y-3">
                <button
                    v-for="d in departmentBreakdown"
                    :key="d.department_name"
                    type="button"
                    class="w-full text-left space-y-1 rounded-md p-1.5 -mx-1.5 hover:bg-slate-50 transition"
                    @click="emit('drillDown', { department: d.department_name })"
                >
                    <div class="flex justify-between font-medium">
                        <span class="text-slate-800">{{ d.department_name }}</span>
                        <span class="font-mono text-slate-600">{{ d.staff_count }} staff</span>
                    </div>
                    <div class="h-2.5 w-full rounded-full bg-slate-100 overflow-hidden">
                        <div
                            class="h-full bg-emerald-600 rounded-full transition-all"
                            :style="{ width: `${Math.round((Number(d.staff_count) / maxDept) * 100)}%` }"
                        />
                    </div>
                </button>
            </CardContent>
        </Card>

        <Card>
            <CardHeader>
                <CardTitle class="text-base">Gender &amp; Demographic Split</CardTitle>
            </CardHeader>
            <CardContent class="flex flex-col sm:flex-row items-center gap-6">
                <div class="relative w-32 h-32 shrink-0">
                    <svg viewBox="0 0 120 120" class="w-full h-full -rotate-90">
                        <circle cx="60" cy="60" r="44" fill="none" stroke="#e2e8f0" stroke-width="14" />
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
                    <div class="absolute inset-0 flex flex-col items-center justify-center text-center">
                        <span class="text-base font-bold text-slate-900">{{ demoTotal }}</span>
                        <span class="text-[10px] text-slate-500">Profiles</span>
                    </div>
                </div>

                <div class="flex-1 w-full space-y-2">
                    <div
                        v-for="seg in donutSegments"
                        :key="seg.gender"
                        class="flex items-center justify-between border-b border-slate-100 pb-1.5"
                    >
                        <div class="flex items-center gap-2">
                            <span class="w-2.5 h-2.5 rounded-full" :style="{ backgroundColor: seg.color }" />
                            <span class="font-medium capitalize text-slate-800">{{ seg.gender }}</span>
                        </div>
                        <span class="font-mono text-slate-600">{{ seg.count }} ({{ seg.pct }}%)</span>
                    </div>
                    <p v-if="donutSegments.length === 0" class="text-slate-500">No demographic records available.</p>
                </div>
            </CardContent>
        </Card>

        <Card>
            <CardHeader>
                <CardTitle class="text-base">Recruitment Pipeline Funnel</CardTitle>
            </CardHeader>
            <CardContent class="space-y-3">
                <div v-for="stage in recruitmentAnalytics" :key="stage.stage_name" class="space-y-1">
                    <div class="flex justify-between font-medium">
                        <span class="text-slate-800">{{ stage.stage_name }}</span>
                        <span class="font-mono text-slate-600">{{ stage.candidate_count }} candidates</span>
                    </div>
                    <div class="h-2.5 w-full rounded-full bg-slate-100 overflow-hidden">
                        <div
                            class="h-full bg-indigo-600 rounded-full"
                            :style="{ width: `${Math.round((Number(stage.candidate_count) / maxFunnel) * 100)}%` }"
                        />
                    </div>
                </div>
                <p v-if="recruitmentAnalytics.length === 0" class="text-slate-500">No active recruitment funnel records.</p>
            </CardContent>
        </Card>
    </div>
</template>
