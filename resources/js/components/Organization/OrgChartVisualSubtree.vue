<script setup lang="ts">
import { computed } from 'vue';
import { Link } from '@inertiajs/vue3';
import {
    type OrgNode,
    type OrgChartConfig,
    getOrgInitials,
} from '@/components/Organization/orgChartTypes';

defineOptions({ name: 'OrgChartVisualSubtree' });

const props = defineProps<{
    parent: OrgNode;
    depth: number;
    visitedIds: number[];
    childrenByManager: Map<number, OrgNode[]>;
    chartConfig: OrgChartConfig;
    primaryTone: string;
    deepTone: string;
    softCanvas: string;
    branchPalette: string[];
    parentColor?: string;
}>();

const subChildren = computed(() =>
    (props.childrenByManager.get(props.parent.id) ?? []).filter(
        (c) => !props.visitedIds.includes(c.id),
    ),
);

const childAccent = (idx: number): string => {
    if (props.chartConfig.template === 'horizontal_pill') {
        return props.branchPalette[(props.depth + idx) % props.branchPalette.length];
    }
    return props.primaryTone;
};

const childCount = (nodeId: number): number =>
    (props.childrenByManager.get(nodeId) ?? []).filter(
        (gc) => !props.visitedIds.includes(gc.id) && gc.id !== nodeId,
    ).length;
</script>

<template>
    <div
        v-if="subChildren.length > 0 && depth <= 8"
        class="w-full rounded-xl p-3 sm:p-4 space-y-3 text-left"
        :class="
            chartConfig.template === 'corporate_banner'
                ? 'border border-white/40'
                : 'border border-slate-200 bg-slate-50/80'
        "
        :style="{
            backgroundColor:
                chartConfig.template === 'corporate_banner' ? `${deepTone}cc` : undefined,
            borderLeftWidth: '4px',
            borderLeftColor:
                chartConfig.template === 'corporate_banner'
                    ? '#ffffff'
                    : parentColor || primaryTone,
        }"
    >
        <p
            class="text-[11px] font-semibold"
            :class="chartConfig.template === 'corporate_banner' ? 'text-white/95' : 'text-slate-700'"
        >
            &#8627; {{ parent.full_name }} — {{ subChildren.length }} Direct
            {{ subChildren.length === 1 ? 'Report' : 'Reports' }}
        </p>

        <div class="flex flex-wrap justify-start gap-3">
            <div
                v-for="(sub, sIdx) in subChildren"
                :key="sub.id"
                class="w-full sm:w-64 rounded-xl border p-3 flex items-center gap-3 shadow-2xs"
                :class="
                    chartConfig.template === 'corporate_banner'
                        ? 'text-white border-white/50'
                        : 'bg-white border-slate-200'
                "
                :style="{
                    backgroundColor:
                        chartConfig.template === 'corporate_banner' ? primaryTone : undefined,
                    borderLeftWidth: chartConfig.template === 'horizontal_pill' ? '4px' : undefined,
                    borderLeftColor:
                        chartConfig.template === 'horizontal_pill' ? childAccent(sIdx) : undefined,
                }"
            >
                <template v-if="chartConfig.show_photo">
                    <img
                        v-if="sub.has_photo && sub.photo_url"
                        :src="sub.photo_url"
                        :alt="sub.full_name"
                        class="h-10 w-10 rounded-full object-cover border shrink-0 bg-white"
                        :style="{
                            borderColor:
                                chartConfig.template === 'corporate_banner'
                                    ? '#ffffff'
                                    : childAccent(sIdx),
                        }"
                    />
                    <div
                        v-else
                        class="h-10 w-10 rounded-full text-white flex items-center justify-center font-bold text-xs shrink-0"
                        :style="{
                            backgroundColor:
                                chartConfig.template === 'corporate_banner'
                                    ? deepTone
                                    : childAccent(sIdx),
                        }"
                    >
                        {{ getOrgInitials(sub.full_name) }}
                    </div>
                </template>

                <div class="min-w-0 flex-1">
                    <Link
                        :href="`/employees/${sub.uuid}`"
                        class="font-bold text-xs hover:underline block truncate"
                        :class="chartConfig.template === 'corporate_banner' ? 'text-white' : ''"
                        :style="
                            chartConfig.template === 'horizontal_pill'
                                ? { color: childAccent(sIdx) }
                                : chartConfig.template === 'executive_pill'
                                  ? { color: '#0f172a' }
                                  : undefined
                        "
                    >
                        {{ sub.full_name }}
                        <span
                            v-if="chartConfig.show_emp_id"
                            class="text-[10px] font-mono font-normal opacity-75"
                        >
                            #{{ sub.employee_number }}
                        </span>
                    </Link>
                    <p
                        v-if="chartConfig.show_title"
                        class="text-[11px] truncate"
                        :class="
                            chartConfig.template === 'corporate_banner'
                                ? 'text-white/90'
                                : 'text-slate-600'
                        "
                    >
                        {{ sub.job_title }}
                    </p>
                    <p
                        v-if="chartConfig.show_department"
                        class="text-[10px] truncate"
                        :class="
                            chartConfig.template === 'corporate_banner'
                                ? 'text-white/80'
                                : 'text-slate-400'
                        "
                    >
                        {{ sub.department_name }}
                    </p>
                    <p
                        v-if="chartConfig.show_report_count && childCount(sub.id) > 0"
                        class="text-[10px] font-semibold mt-0.5"
                        :class="chartConfig.template === 'corporate_banner' ? 'text-white' : 'text-slate-700'"
                    >
                        +{{ childCount(sub.id) }} Team
                    </p>
                </div>
            </div>
        </div>

        <template v-for="(sub, sIdx) in subChildren" :key="`sub-${sub.id}`">
            <OrgChartVisualSubtree
                v-if="childCount(sub.id) > 0"
                :parent="sub"
                :depth="depth + 1"
                :visited-ids="[...visitedIds, sub.id]"
                :children-by-manager="childrenByManager"
                :chart-config="chartConfig"
                :primary-tone="primaryTone"
                :deep-tone="deepTone"
                :soft-canvas="softCanvas"
                :branch-palette="branchPalette"
                :parent-color="childAccent(sIdx)"
            />
        </template>
    </div>
</template>
