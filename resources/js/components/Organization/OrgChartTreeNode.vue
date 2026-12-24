<script setup lang="ts">
import { computed, ref, watch } from 'vue';
import { Link } from '@inertiajs/vue3';
import { Button } from '@/components/ui/button';
import { Badge } from '@/components/ui/badge';
import {
    type OrgNode,
    type OrgChartConfig,
    getOrgInitials,
    getSecondaryManagerNames,
} from '@/components/Organization/orgChartTypes';

defineOptions({ name: 'OrgChartTreeNode' });

const props = defineProps<{
    node: OrgNode;
    depth: number;
    visitedIds: number[];
    childrenByManager: Map<number, OrgNode[]>;
    nodeMap: Map<number, OrgNode>;
    chartConfig: OrgChartConfig;
    primaryTone: string;
    deepTone: string;
    expandedIds: Record<number, boolean>;
    perPage: number;
}>();

const emit = defineEmits<{
    toggle: [nodeId: number, currentDepth: number];
}>();

const childPage = ref(1);

const directReports = computed(() =>
    (props.childrenByManager.get(props.node.id) ?? []).filter(
        (c) => !props.visitedIds.includes(c.id),
    ),
);

const hasReports = computed(() => directReports.value.length > 0);

const isExpanded = computed(() => {
    if (Object.prototype.hasOwnProperty.call(props.expandedIds, props.node.id)) {
        return props.expandedIds[props.node.id];
    }
    return props.depth < props.chartConfig.default_depth;
});

const secondaryList = computed(() =>
    getSecondaryManagerNames(props.node, props.nodeMap),
);

const effectivePerPage = computed(() => Math.max(5, props.perPage || 15));
const totalChildPages = computed(() =>
    Math.max(1, Math.ceil(directReports.value.length / effectivePerPage.value)),
);
const paginatedChildren = computed(() => {
    const start = (childPage.value - 1) * effectivePerPage.value;
    return directReports.value.slice(start, start + effectivePerPage.value);
});

watch(
    () => directReports.value.length,
    () => {
        if (childPage.value > totalChildPages.value) {
            childPage.value = totalChildPages.value;
        }
    },
);

const handleToggle = (): void => {
    emit('toggle', props.node.id, props.depth);
};
</script>

<template>
    <!-- EXPANDED MANAGER VIEW (Full-width row card matching the hierarchy above) -->
    <div
        v-if="hasReports && isExpanded"
        class="md:col-span-2 xl:col-span-3 min-w-0 rounded-lg border border-slate-200 bg-white p-3.5 sm:p-4 shadow-xs"
        :style="{ borderLeftWidth: '3px', borderLeftColor: primaryTone }"
    >
        <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3">
            <div class="flex items-center gap-3 min-w-0">
                <button
                    type="button"
                    class="w-7 h-7 inline-flex items-center justify-center rounded-md border border-slate-200 bg-slate-50 hover:bg-slate-200 text-slate-700 text-[11px] font-bold cursor-pointer shrink-0"
                    :title="`Collapse ${node.full_name}`"
                    @click="handleToggle"
                >
                    &#9660;
                </button>

                <template v-if="chartConfig.show_photo">
                    <img
                        v-if="node.has_photo && node.photo_url"
                        :src="node.photo_url"
                        :alt="node.full_name"
                        class="h-11 w-11 rounded-full object-cover border shrink-0 bg-white"
                    />
                    <div
                        v-else
                        class="h-11 w-11 rounded-full text-white flex items-center justify-center font-semibold text-xs shrink-0"
                        :style="{ backgroundColor: deepTone }"
                    >
                        {{ getOrgInitials(node.full_name) }}
                    </div>
                </template>

                <div class="min-w-0">
                    <div class="flex flex-wrap items-center gap-1.5 sm:gap-2">
                        <Link
                            :href="`/employees/${node.uuid}`"
                            class="font-bold text-sm text-slate-900 hover:underline break-words"
                        >
                            {{ node.full_name }}
                        </Link>
                        <span
                            v-if="chartConfig.show_emp_id"
                            class="text-xs font-mono text-slate-400"
                        >
                            #{{ node.employee_number }}
                        </span>
                        <Badge
                            v-if="chartConfig.show_department"
                            variant="secondary"
                            class="text-[11px]"
                        >
                            {{ node.department_name }}
                        </Badge>
                    </div>
                    <p v-if="chartConfig.show_title" class="text-xs font-medium text-slate-600 mt-0.5">
                        {{ node.job_title }} · <span class="text-slate-400">{{ node.company_name }}</span>
                    </p>
                    <p
                        v-if="chartConfig.show_dotted_line && secondaryList.length > 0"
                        class="text-[11px] text-amber-700 mt-0.5"
                    >
                        Co-Manager / Dotted Line: {{ secondaryList.join(', ') }}
                    </p>
                </div>
            </div>

            <div class="flex flex-wrap items-center gap-2 self-end sm:self-center shrink-0">
                <Badge v-if="chartConfig.show_report_count">
                    {{ directReports.length }} Direct {{ directReports.length === 1 ? 'Report' : 'Reports' }}
                </Badge>
                <Link :href="`/employees/${node.uuid}`">
                    <Button size="sm" variant="ghost" class="text-xs h-8">360° Profile</Button>
                </Link>
            </div>
        </div>

        <!-- Recursive Child Grid -->
        <div
            class="mt-3.5 ml-3 sm:ml-7 pl-3 sm:pl-4 border-l-2 border-slate-200 grid grid-cols-1 md:grid-cols-2 xl:grid-cols-3 gap-3"
        >
            <OrgChartTreeNode
                v-for="child in paginatedChildren"
                :key="child.id"
                :node="child"
                :depth="depth + 1"
                :visited-ids="[...visitedIds, child.id]"
                :children-by-manager="childrenByManager"
                :node-map="nodeMap"
                :chart-config="chartConfig"
                :primary-tone="primaryTone"
                :deep-tone="deepTone"
                :expanded-ids="expandedIds"
                :per-page="perPage"
                @toggle="(id, d) => emit('toggle', id, d)"
            />
        </div>

        <!-- Per-node pagination for very large teams -->
        <div
            v-if="totalChildPages > 1"
            class="mt-3 ml-3 sm:ml-7 pl-3 sm:pl-4 flex flex-wrap items-center justify-between gap-2 text-[11px] text-slate-500"
        >
            <span>
                Page {{ childPage }} of {{ totalChildPages }} ({{ directReports.length }} Direct Reports)
            </span>
            <div class="flex items-center gap-1.5">
                <Button
                    type="button"
                    size="sm"
                    variant="outline"
                    class="h-7 px-2 text-[11px]"
                    :disabled="childPage <= 1"
                    @click="childPage--"
                >
                    Previous
                </Button>
                <Button
                    type="button"
                    size="sm"
                    variant="outline"
                    class="h-7 px-2 text-[11px]"
                    :disabled="childPage >= totalChildPages"
                    @click="childPage++"
                >
                    Next
                </Button>
            </div>
        </div>
    </div>

    <!-- COMPACT CARD VIEW (Collapsed manager or leaf employee at any depth) -->
    <div
        v-else
        class="p-3 rounded-lg border border-slate-200 bg-slate-50/70 hover:bg-white transition flex flex-col justify-between gap-2 min-w-0"
    >
        <div class="flex items-start gap-3 min-w-0">
            <template v-if="chartConfig.show_photo">
                <img
                    v-if="node.has_photo && node.photo_url"
                    :src="node.photo_url"
                    :alt="node.full_name"
                    class="h-10 w-10 rounded-full object-cover border shrink-0 bg-white"
                />
                <div
                    v-else
                    class="h-10 w-10 rounded-full text-white flex items-center justify-center font-semibold text-xs shrink-0"
                    :style="{ backgroundColor: deepTone }"
                >
                    {{ getOrgInitials(node.full_name) }}
                </div>
            </template>

            <div class="min-w-0 flex-1">
                <div class="flex flex-wrap items-center gap-x-1.5 gap-y-0.5">
                    <Link
                        :href="`/employees/${node.uuid}`"
                        class="font-semibold text-sm text-slate-900 hover:underline break-words"
                    >
                        {{ node.full_name }}
                    </Link>
                    <span
                        v-if="chartConfig.show_emp_id"
                        class="text-[11px] font-mono text-slate-400"
                    >
                        #{{ node.employee_number }}
                    </span>
                </div>
                <p v-if="chartConfig.show_title" class="text-xs text-slate-600 truncate">
                    {{ node.job_title }}
                </p>
                <div class="flex flex-wrap items-center gap-1.5 mt-1">
                    <Badge
                        v-if="chartConfig.show_department"
                        variant="outline"
                        class="text-[10px]"
                    >
                        {{ node.department_name }}
                    </Badge>
                    <Badge
                        v-if="chartConfig.show_report_count && hasReports"
                        class="text-[10px]"
                    >
                        +{{ directReports.length }} Team
                    </Badge>
                </div>
                <p
                    v-if="chartConfig.show_dotted_line && secondaryList.length > 0"
                    class="text-[10px] text-amber-700 mt-1 truncate"
                    :title="secondaryList.join(', ')"
                >
                    Dotted: {{ secondaryList.join(', ') }}
                </p>
            </div>
        </div>

        <div class="pt-2 border-t border-slate-200/80 flex items-center justify-between gap-2">
            <button
                v-if="hasReports"
                type="button"
                class="text-[11px] font-medium text-sky-700 hover:underline inline-flex items-center gap-1 py-0.5 px-1.5 rounded hover:bg-sky-50 cursor-pointer"
                @click="handleToggle"
            >
                <span>&#9654;</span>
                <span>Show {{ directReports.length }} Direct {{ directReports.length === 1 ? 'Report' : 'Reports' }}</span>
            </button>
            <span v-else class="text-[10px] text-slate-400 truncate">{{ node.company_name }}</span>

            <Link
                :href="`/employees/${node.uuid}`"
                class="text-[11px] font-medium text-slate-600 hover:text-slate-900 hover:underline shrink-0"
            >
                360° Profile
            </Link>
        </div>
    </div>
</template>
