<script setup lang="ts">
import { computed, ref } from 'vue';
import { Link, usePage } from '@inertiajs/vue3';
import AppLayout from '@/Layouts/AppLayout.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Badge } from '@/components/ui/badge';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import OrgChartTreeNode from '@/components/Organization/OrgChartTreeNode.vue';
import OrgChartVisualSubtree from '@/components/Organization/OrgChartVisualSubtree.vue';
import {
    type OrgNode,
    type OrgChartConfig,
    getOrgInitials,
    getSecondaryManagerNames,
} from '@/components/Organization/orgChartTypes';

const props = defineProps<{
    nodes: OrgNode[];
    companies: Array<{ id: number; code: string; name: string; company_type: string }>;
    departments: Array<{ id: number; code: string; name: string; company_name: string }>;
    chartConfig: OrgChartConfig;
}>();

const page = usePage();
const siteCfg = computed(() => (page.props.siteSettings ?? {}) as Record<string, string>);
const perPage = computed(() => {
    const raw = Number(siteCfg.value.per_page ?? 15);
    return Number.isFinite(raw) && raw >= 5 ? Math.min(100, raw) : 15;
});

const viewMode = ref<'tree' | 'department'>('tree');
const visualChartGenerated = ref(false);
const searchQuery = ref('');
const selectedCompanyId = ref<string>('');
const selectedDepartmentId = ref<string>(props.chartConfig.default_department_id || '');
const selectedRootManagerId = ref<string>('');
const expandedIds = ref<Record<number, boolean>>({});
const currentPage = ref(1);

const branchPalette = ['#d97706', '#15803d', '#b91c1c', '#6d28d9', '#0369a1', '#0f766e'];

const primaryTone = computed(() => props.chartConfig.card_accent_color || '#9f1239');
const deepTone = computed(() => props.chartConfig.secondary_color || '#4c0519');
const softCanvas = computed(() => props.chartConfig.canvas_bg_color || '#fdf2f4');

const templateLabels: Record<string, string> = {
    executive_pill: '1. Executive Portrait & Pill Tree',
    corporate_banner: '2. Corporate Banner & Portrait Plaques',
    horizontal_pill: '3. Horizontal Pill & Color-Coded Branches',
    department: '4. Department Matrix Columns',
};

const nodeMap = computed(() => {
    const map = new Map<number, OrgNode>();
    for (const n of props.nodes) {
        map.set(n.id, n);
    }
    return map;
});

const filteredNodes = computed(() => {
    const q = searchQuery.value.trim().toLowerCase();
    return props.nodes.filter((n) => {
        if (selectedCompanyId.value && String(n.company_id) !== selectedCompanyId.value) {
            return false;
        }
        if (selectedDepartmentId.value && String(n.department_id ?? '') !== selectedDepartmentId.value) {
            return false;
        }
        if (q !== '') {
            const hay = `${n.full_name} ${n.job_title} ${n.department_name} ${n.employee_number}`.toLowerCase();
            if (!hay.includes(q)) {
                return false;
            }
        }
        return true;
    });
});

const childrenByManager = computed(() => {
    const map = new Map<number, OrgNode[]>();
    const visibleIds = new Set(filteredNodes.value.map((n) => n.id));
    for (const n of filteredNodes.value) {
        const mgrId = n.primary_manager_id;
        if (mgrId !== null && visibleIds.has(mgrId)) {
            const list = map.get(mgrId) ?? [];
            list.push(n);
            map.set(mgrId, list);
        }
    }
    return map;
});

const managersList = computed(() => {
    const mgrIds = new Set<number>();
    for (const n of props.nodes) {
        if (n.primary_manager_id !== null) {
            mgrIds.add(n.primary_manager_id);
        }
    }
    return props.nodes
        .filter((n) => mgrIds.has(n.id))
        .sort((a, b) => a.full_name.localeCompare(b.full_name));
});

const rootNodes = computed(() => {
    if (selectedRootManagerId.value) {
        const root = nodeMap.value.get(Number(selectedRootManagerId.value));
        return root ? [root] : [];
    }
    const visibleIds = new Set(filteredNodes.value.map((n) => n.id));
    return filteredNodes.value.filter((n) => {
        const isTopOfVisible = n.primary_manager_id === null || !visibleIds.has(n.primary_manager_id);
        const hasReports = (childrenByManager.value.get(n.id)?.length ?? 0) > 0;
        return isTopOfVisible && (hasReports || searchQuery.value.trim() !== '');
    });
});

const unassignedEmployees = computed(() => {
    const visibleIds = new Set(filteredNodes.value.map((n) => n.id));
    return filteredNodes.value.filter((n) => {
        const hasNoMgr = n.primary_manager_id === null || !visibleIds.has(n.primary_manager_id);
        const hasNoReports = (childrenByManager.value.get(n.id)?.length ?? 0) === 0;
        return hasNoMgr && hasNoReports;
    });
});

const totalPages = computed(() => Math.max(1, Math.ceil(rootNodes.value.length / perPage.value)));
const paginatedRootNodes = computed(() => {
    const start = (currentPage.value - 1) * perPage.value;
    return rootNodes.value.slice(start, start + perPage.value);
});

const departmentGroups = computed(() => {
    const orderIds = props.chartConfig.department_order ?? [];
    const rankById = new Map<number, number>();
    orderIds.forEach((id, idx) => rankById.set(Number(id), idx));

    const groups = new Map<string, { deptId: number | null; name: string; members: OrgNode[] }>();
    for (const n of filteredNodes.value) {
        const key = n.department_name || 'Unassigned Department';
        const entry = groups.get(key) ?? { deptId: n.department_id, name: key, members: [] };
        entry.members.push(n);
        groups.set(key, entry);
    }
    return Array.from(groups.values()).sort((a, b) => {
        const ra = a.deptId !== null && rankById.has(a.deptId) ? (rankById.get(a.deptId) as number) : 9999;
        const rb = b.deptId !== null && rankById.has(b.deptId) ? (rankById.get(b.deptId) as number) : 9999;
        if (ra !== rb) return ra - rb;
        return a.name.localeCompare(b.name);
    });
});

const exportQueryString = computed(() => {
    const params = new URLSearchParams();
    if (selectedCompanyId.value) params.set('company_id', selectedCompanyId.value);
    if (selectedDepartmentId.value) params.set('department_id', selectedDepartmentId.value);
    if (selectedRootManagerId.value) params.set('manager_id', selectedRootManagerId.value);
    if (searchQuery.value.trim()) params.set('search', searchQuery.value.trim());
    const qs = params.toString();
    return qs ? `?${qs}` : '';
});

const isExpanded = (nodeId: number, depth: number): boolean => {
    if (Object.prototype.hasOwnProperty.call(expandedIds.value, nodeId)) {
        return expandedIds.value[nodeId];
    }
    return depth < props.chartConfig.default_depth;
};

const toggleExpand = (nodeId: number, currentDepth: number): void => {
    const next = !isExpanded(nodeId, currentDepth);
    expandedIds.value = { ...expandedIds.value, [nodeId]: next };
};

const expandAll = (): void => {
    const next: Record<number, boolean> = {};
    for (const n of props.nodes) {
        next[n.id] = true;
    }
    expandedIds.value = next;
};

const collapseAll = (): void => {
    const next: Record<number, boolean> = {};
    for (const n of props.nodes) {
        next[n.id] = false;
    }
    expandedIds.value = next;
};

const initials = getOrgInitials;
const secondaryNames = (node: OrgNode): string[] => getSecondaryManagerNames(node, nodeMap.value);

const canManageSiteSettings = computed(() => {
    const u = (page.props as any)?.auth?.user ?? null;
    if (!u) return false;
    const roles: string[] = Array.isArray(u.roles) ? u.roles : [];
    const perms: string[] = Array.isArray(u.permissions) ? u.permissions : [];
    return roles.includes('global_super_admin') || perms.includes('settings.manage');
});
</script>

<template>
    <AppLayout>
        <div class="space-y-6 min-w-0">
            <!-- Header & Action Buttons -->
            <div class="flex flex-col lg:flex-row lg:items-center lg:justify-between gap-4 bg-white p-5 rounded-lg border min-w-0">
                <div class="min-w-0">
                    <div class="flex items-center gap-2.5">
                        <span
                            class="inline-flex h-8 w-8 items-center justify-center rounded-lg text-white text-sm font-bold shrink-0"
                            :style="{ backgroundColor: primaryTone }"
                        >
                            &#9741;
                        </span>
                        <h1 class="text-2xl font-bold text-slate-900">Organization Chart & Reporting Hierarchy</h1>
                    </div>
                    <p class="text-sm text-slate-500 mt-1">
                        Interactive reporting hierarchy by department, manager, and team with profile photos, job titles, and one-click visual chart generation.
                    </p>
                </div>

                <div class="flex flex-wrap items-center gap-2 shrink-0">
                    <Button
                        size="sm"
                        :style="{ backgroundColor: primaryTone, color: '#ffffff' }"
                        @click="visualChartGenerated = !visualChartGenerated"
                    >
                        {{ visualChartGenerated ? 'Close Visual Org Chart' : 'Generate Org Chart' }}
                    </Button>
                    <a :href="`/organization/org-chart/export/excel${exportQueryString}`">
                        <Button size="sm" variant="outline">Export Excel (.xlsx)</Button>
                    </a>
                    <a :href="`/organization/org-chart/export/pdf${exportQueryString}`">
                        <Button size="sm" variant="outline">Export PDF</Button>
                    </a>
                    <Link v-if="canManageSiteSettings" href="/administration/settings?tab=org_chart">
                        <Button size="sm" variant="ghost">Customize Template</Button>
                    </Link>
                </div>
            </div>

            <!-- Filter Toolbar -->
            <Card class="min-w-0">
                <CardContent class="pt-5">
                    <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-5 gap-3">
                        <div class="md:col-span-2">
                            <Input
                                v-model="searchQuery"
                                placeholder="Search employee, manager, title, or ID..."
                                class="text-sm"
                                @input="currentPage = 1"
                            />
                        </div>

                        <select v-model="selectedCompanyId" class="rounded-md border border-slate-300 px-3 py-2 text-sm bg-white" @change="currentPage = 1">
                            <option value="">All Companies / Subsidiaries</option>
                            <option v-for="c in companies" :key="c.id" :value="String(c.id)">{{ c.name }}</option>
                        </select>

                        <select v-model="selectedDepartmentId" class="rounded-md border border-slate-300 px-3 py-2 text-sm bg-white" @change="currentPage = 1">
                            <option value="">All Departments</option>
                            <option v-for="d in departments" :key="d.id" :value="String(d.id)">
                                {{ d.name }} ({{ d.company_name }})
                            </option>
                        </select>

                        <select v-model="selectedRootManagerId" class="rounded-md border border-slate-300 px-3 py-2 text-sm bg-white" @change="currentPage = 1">
                            <option value="">All Reporting Trees</option>
                            <option v-for="m in managersList" :key="m.id" :value="String(m.id)">
                                Team of: {{ m.full_name }}
                            </option>
                        </select>
                    </div>

                    <div class="flex flex-wrap items-center justify-between gap-3 mt-4 pt-3 border-t">
                        <div class="flex flex-wrap items-center gap-2 text-xs text-slate-600">
                            <Badge variant="secondary">{{ filteredNodes.length }} People</Badge>
                            <Badge variant="outline">{{ managersList.length }} Managers</Badge>
                            <span class="text-slate-500">
                                Active Template: <strong>{{ templateLabels[chartConfig.template] || '1. Executive Portrait & Pill Tree' }}</strong>
                            </span>
                        </div>

                        <div v-if="!visualChartGenerated" class="flex flex-wrap items-center gap-2">
                            <div class="inline-flex rounded-md border bg-slate-50 p-0.5">
                                <button
                                    type="button"
                                    class="px-3 py-1 text-xs font-medium rounded transition"
                                    :class="viewMode === 'tree' ? 'bg-white shadow text-slate-900' : 'text-slate-600'"
                                    @click="viewMode = 'tree'"
                                >
                                    Hierarchy Tree
                                </button>
                                <button
                                    type="button"
                                    class="px-3 py-1 text-xs font-medium rounded transition"
                                    :class="viewMode === 'department' ? 'bg-white shadow text-slate-900' : 'text-slate-600'"
                                    @click="viewMode = 'department'"
                                >
                                    By Department
                                </button>
                            </div>

                            <template v-if="viewMode === 'tree'">
                                <Button size="sm" variant="ghost" class="text-xs" @click="expandAll">Expand All</Button>
                                <Button size="sm" variant="ghost" class="text-xs" @click="collapseAll">Collapse All</Button>
                            </template>
                        </div>
                    </div>
                </CardContent>
            </Card>

            <!-- GENERATED VISUAL ORG CHART -->
            <div v-if="visualChartGenerated" class="space-y-4 min-w-0">
                <div
                    class="flex flex-wrap items-center justify-between gap-2 text-white px-4 py-2.5 rounded-lg text-xs shadow-xs min-w-0"
                    :style="{ backgroundColor: deepTone }"
                >
                    <span class="min-w-0">
                        Generated Visual Org Chart — Template: <strong>{{ templateLabels[chartConfig.template] }}</strong>
                    </span>
                    <div class="flex flex-wrap items-center gap-x-3 gap-y-1 shrink-0">
                        <a :href="`/organization/org-chart/export/pdf${exportQueryString}`" class="underline font-medium whitespace-nowrap">Download PDF</a>
                        <span>·</span>
                        <a :href="`/organization/org-chart/export/excel${exportQueryString}`" class="underline font-medium whitespace-nowrap">Download Excel</a>
                        <span>·</span>
                        <button type="button" class="underline font-medium whitespace-nowrap cursor-pointer" @click="visualChartGenerated = false">Back to Default View</button>
                    </div>
                </div>

                <!-- Template 1: Executive Portrait & Pill Tree -->
                <div
                    v-if="chartConfig.template === 'executive_pill'"
                    class="rounded-2xl p-6 md:p-10 border shadow-sm space-y-8 min-w-0"
                    :style="{ backgroundColor: deepTone }"
                >
                    <div class="text-center text-white space-y-1.5">
                        <p class="text-xs tracking-[0.22em] uppercase text-white/75">{{ chartConfig.subtitle }}</p>
                        <h2 class="text-3xl md:text-4xl font-bold tracking-tight">{{ chartConfig.headline }}</h2>
                        <div class="mx-auto w-20 h-1 rounded-full mt-2" :style="{ backgroundColor: primaryTone }" />
                    </div>

                    <div
                        v-for="root in paginatedRootNodes"
                        :key="root.id"
                        class="rounded-2xl bg-white/95 text-slate-900 p-6 md:p-8 shadow-xl flex flex-col items-center"
                    >
                        <div class="flex flex-col items-center text-center">
                            <template v-if="chartConfig.show_photo">
                                <img
                                    v-if="root.has_photo && root.photo_url"
                                    :src="root.photo_url"
                                    :alt="root.full_name"
                                    class="h-24 w-24 rounded-full object-cover shadow-md bg-white"
                                    :style="{ border: `4px solid ${primaryTone}` }"
                                />
                                <div
                                    v-else
                                    class="h-24 w-24 rounded-full shadow-md flex items-center justify-center text-white text-xl font-bold"
                                    :style="{ backgroundColor: deepTone, border: `4px solid ${primaryTone}` }"
                                >
                                    {{ initials(root.full_name) }}
                                </div>
                            </template>

                            <div class="-mt-3 px-7 py-2.5 rounded-full text-white shadow-md" :style="{ backgroundColor: primaryTone }">
                                <Link :href="`/employees/${root.uuid}`" class="font-bold text-sm hover:underline block">
                                    {{ root.full_name }}
                                    <span v-if="chartConfig.show_emp_id" class="text-[11px] opacity-80 font-mono">#{{ root.employee_number }}</span>
                                </Link>
                                <p v-if="chartConfig.show_title" class="text-xs italic text-white/90">{{ root.job_title }}</p>
                            </div>
                            <span
                                v-if="chartConfig.show_department"
                                class="mt-1.5 px-3 py-0.5 rounded-full text-[11px] font-semibold"
                                :style="{ backgroundColor: softCanvas, color: deepTone }"
                            >
                                {{ root.department_name }}
                            </span>
                        </div>

                        <template v-if="(childrenByManager.get(root.id)?.length ?? 0) > 0">
                            <div class="w-0.5 h-7 mt-2" :style="{ backgroundColor: primaryTone }" />
                            <div
                                class="w-full pt-6 flex flex-wrap justify-center gap-5"
                                :style="{ borderTop: `2px solid ${primaryTone}33` }"
                            >
                                <div
                                    v-for="child in childrenByManager.get(root.id)"
                                    :key="child.id"
                                    class="w-full sm:w-64 flex flex-col items-center text-center p-3.5 rounded-xl border border-slate-200/80 transition hover:shadow-md"
                                    :style="{ backgroundColor: softCanvas }"
                                >
                                    <template v-if="chartConfig.show_photo">
                                        <img
                                            v-if="child.has_photo && child.photo_url"
                                            :src="child.photo_url"
                                            :alt="child.full_name"
                                            class="h-16 w-16 rounded-full object-cover bg-white shadow-xs"
                                            :style="{ border: `3px solid ${primaryTone}` }"
                                        />
                                        <div
                                            v-else
                                            class="h-16 w-16 rounded-full shadow-xs flex items-center justify-center text-white font-bold text-sm"
                                            :style="{ backgroundColor: deepTone, border: `3px solid ${primaryTone}` }"
                                        >
                                            {{ initials(child.full_name) }}
                                        </div>
                                    </template>

                                    <div class="mt-2.5 w-full px-3.5 py-2 rounded-full bg-white border border-slate-200 shadow-2xs">
                                        <Link :href="`/employees/${child.uuid}`" class="font-bold text-xs text-slate-900 hover:underline block truncate">
                                            {{ child.full_name }}
                                            <span v-if="chartConfig.show_emp_id" class="text-[10px] font-mono font-normal text-slate-400">#{{ child.employee_number }}</span>
                                        </Link>
                                        <p v-if="chartConfig.show_title" class="text-[11px] italic text-slate-600 truncate">{{ child.job_title }}</p>
                                    </div>
                                    <p v-if="chartConfig.show_department" class="text-[10px] font-medium mt-1.5 truncate" :style="{ color: primaryTone }">
                                        {{ child.department_name }}
                                    </p>
                                    <p v-if="chartConfig.show_report_count && (childrenByManager.get(child.id)?.length ?? 0) > 0" class="text-[10px] font-semibold mt-0.5 text-slate-700">
                                        +{{ childrenByManager.get(child.id)?.length }} Team
                                    </p>
                                </div>
                            </div>

                            <div class="w-full space-y-3 mt-4">
                                <template v-for="child in childrenByManager.get(root.id)" :key="`sub-exec-${child.id}`">
                                    <OrgChartVisualSubtree
                                        v-if="(childrenByManager.get(child.id)?.length ?? 0) > 0"
                                        :parent="child"
                                        :depth="2"
                                        :visited-ids="[root.id, child.id]"
                                        :children-by-manager="childrenByManager"
                                        :chart-config="chartConfig"
                                        :primary-tone="primaryTone"
                                        :deep-tone="deepTone"
                                        :soft-canvas="softCanvas"
                                        :branch-palette="branchPalette"
                                        :parent-color="primaryTone"
                                    />
                                </template>
                            </div>
                        </template>
                    </div>
                </div>

                <!-- Template 2: Corporate Banner & Portrait Plaques -->
                <div v-else-if="chartConfig.template === 'corporate_banner'" class="rounded-2xl overflow-hidden border shadow-md bg-white min-w-0">
                    <div
                        class="p-6 md:p-8 text-white flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4"
                        :style="{ backgroundColor: deepTone }"
                    >
                        <div>
                            <h2 class="text-2xl md:text-3xl font-serif font-bold tracking-tight">{{ chartConfig.headline }}</h2>
                            <p class="text-white/80 text-sm italic mt-1">{{ chartConfig.subtitle }}</p>
                        </div>
                        <img v-if="siteCfg.logo_url" :src="siteCfg.logo_url" alt="Logo" class="h-10 object-contain bg-white px-3 py-1 rounded shadow-xs" />
                    </div>

                    <div class="p-6 md:p-8 space-y-6" :style="{ backgroundColor: softCanvas }">
                        <div
                            v-for="root in paginatedRootNodes"
                            :key="root.id"
                            class="rounded-2xl p-6 md:p-8 text-white shadow-lg"
                            :style="{ backgroundColor: primaryTone }"
                        >
                            <div class="flex flex-col items-center text-center">
                                <template v-if="chartConfig.show_photo">
                                    <img v-if="root.has_photo && root.photo_url" :src="root.photo_url" :alt="root.full_name" class="h-24 w-24 rounded-full object-cover border-4 border-white shadow-md bg-white" />
                                    <div v-else class="h-24 w-24 rounded-full border-4 border-white shadow-md flex items-center justify-center font-bold text-xl" :style="{ backgroundColor: deepTone }">
                                        {{ initials(root.full_name) }}
                                    </div>
                                </template>
                                <div class="mt-2 bg-white text-slate-900 px-6 py-1.5 rounded shadow font-serif font-bold text-sm">
                                    <Link :href="`/employees/${root.uuid}`" class="hover:underline">
                                        {{ root.full_name }}
                                        <span v-if="chartConfig.show_emp_id" class="text-xs font-mono text-slate-500">#{{ root.employee_number }}</span>
                                    </Link>
                                </div>
                                <p v-if="chartConfig.show_title" class="text-xs text-white/95 mt-1.5 font-medium">{{ root.job_title }}</p>
                                <p v-if="chartConfig.show_department" class="text-[11px] text-white/80">{{ root.department_name }}</p>
                                <span v-if="chartConfig.show_report_count && (childrenByManager.get(root.id)?.length ?? 0) > 0" class="mt-1.5 inline-block px-3 py-0.5 rounded-full text-[11px] font-semibold" :style="{ backgroundColor: deepTone }">
                                    {{ childrenByManager.get(root.id)?.length }} Direct Reports
                                </span>
                            </div>

                            <template v-if="(childrenByManager.get(root.id)?.length ?? 0) > 0">
                                <div class="mx-auto w-0.5 h-6 bg-white/80 mt-2" />
                                <div class="border-t-2 border-white/80 pt-6 flex flex-wrap justify-center gap-5">
                                    <div v-for="child in childrenByManager.get(root.id)" :key="child.id" class="w-full sm:w-60 flex flex-col items-center text-center">
                                        <template v-if="chartConfig.show_photo">
                                            <img v-if="child.has_photo && child.photo_url" :src="child.photo_url" :alt="child.full_name" class="h-16 w-16 rounded-full object-cover border-2 border-white shadow bg-white" />
                                            <div v-else class="h-16 w-16 rounded-full border-2 border-white shadow flex items-center justify-center font-bold text-sm" :style="{ backgroundColor: deepTone }">
                                                {{ initials(child.full_name) }}
                                            </div>
                                        </template>
                                        <div class="mt-2 w-full bg-white text-slate-900 px-3 py-1.5 rounded shadow-sm font-serif font-bold text-xs truncate">
                                            <Link :href="`/employees/${child.uuid}`" class="hover:underline">
                                                {{ child.full_name }}
                                                <span v-if="chartConfig.show_emp_id" class="text-[10px] font-mono font-normal text-slate-500">#{{ child.employee_number }}</span>
                                            </Link>
                                        </div>
                                        <p v-if="chartConfig.show_title" class="text-[11px] italic text-white/95 mt-1">{{ child.job_title }}</p>
                                        <p v-if="chartConfig.show_department" class="text-[10px] text-white/80">{{ child.department_name }}</p>
                                        <p v-if="chartConfig.show_report_count && (childrenByManager.get(child.id)?.length ?? 0) > 0" class="text-[10px] font-semibold mt-0.5 text-white">
                                            +{{ childrenByManager.get(child.id)?.length }} Team
                                        </p>
                                    </div>
                                </div>

                                <div class="w-full space-y-3 mt-5">
                                    <template v-for="child in childrenByManager.get(root.id)" :key="`sub-corp-${child.id}`">
                                        <OrgChartVisualSubtree
                                            v-if="(childrenByManager.get(child.id)?.length ?? 0) > 0"
                                            :parent="child"
                                            :depth="2"
                                            :visited-ids="[root.id, child.id]"
                                            :children-by-manager="childrenByManager"
                                            :chart-config="chartConfig"
                                            :primary-tone="primaryTone"
                                            :deep-tone="deepTone"
                                            :soft-canvas="softCanvas"
                                            :branch-palette="branchPalette"
                                            parent-color="#ffffff"
                                        />
                                    </template>
                                </div>
                            </template>
                        </div>
                    </div>
                </div>

                <!-- Template 3: Horizontal Pill & Color-Coded Branches -->
                <div v-else-if="chartConfig.template === 'horizontal_pill'" class="rounded-2xl border p-6 md:p-8 space-y-8 min-w-0" :style="{ backgroundColor: softCanvas }">
                    <div class="text-center">
                        <h2 class="text-2xl md:text-3xl font-extrabold" :style="{ color: deepTone }">{{ chartConfig.headline }}</h2>
                        <p class="text-xs text-slate-500 mt-1">{{ chartConfig.subtitle }}</p>
                    </div>
                    <div v-for="(root, rIdx) in paginatedRootNodes" :key="root.id" class="bg-white rounded-2xl border p-6 shadow-sm space-y-5">
                        <div class="flex flex-col items-center">
                            <div class="inline-flex items-center gap-3 pr-6 pl-2 py-2 rounded-full shadow-md text-white" :style="{ backgroundColor: deepTone }">
                                <template v-if="chartConfig.show_photo">
                                    <img v-if="root.has_photo && root.photo_url" :src="root.photo_url" :alt="root.full_name" class="h-14 w-14 rounded-full object-cover border-2 border-white bg-white" />
                                    <div v-else class="h-14 w-14 rounded-full text-white flex items-center justify-center font-bold text-base" :style="{ backgroundColor: primaryTone }">
                                        {{ initials(root.full_name) }}
                                    </div>
                                </template>
                                <div>
                                    <Link :href="`/employees/${root.uuid}`" class="font-bold text-base hover:underline block">
                                        {{ root.full_name }}
                                        <span v-if="chartConfig.show_emp_id" class="text-xs font-mono font-normal opacity-80">#{{ root.employee_number }}</span>
                                    </Link>
                                    <p v-if="chartConfig.show_title" class="text-xs text-white/90">{{ root.job_title }}</p>
                                    <p v-if="chartConfig.show_department" class="text-[10px] uppercase tracking-wider text-white/75">{{ root.department_name }}</p>
                                </div>
                            </div>
                        </div>

                        <div v-if="(childrenByManager.get(root.id)?.length ?? 0) > 0" class="pt-4 border-t space-y-4">
                            <div class="flex flex-wrap justify-center gap-4">
                                <div
                                    v-for="(child, cIdx) in childrenByManager.get(root.id)"
                                    :key="child.id"
                                    class="w-full sm:w-64 rounded-xl border bg-slate-50/80 p-3.5 shadow-2xs flex items-center gap-3"
                                    :style="{ borderLeftWidth: '4px', borderLeftColor: branchPalette[(rIdx + cIdx) % branchPalette.length] }"
                                >
                                    <template v-if="chartConfig.show_photo">
                                        <img v-if="child.has_photo && child.photo_url" :src="child.photo_url" :alt="child.full_name" class="h-11 w-11 rounded-full object-cover border shrink-0 bg-white" />
                                        <div v-else class="h-11 w-11 rounded-full text-white flex items-center justify-center font-bold text-xs shrink-0" :style="{ backgroundColor: branchPalette[(rIdx + cIdx) % branchPalette.length] }">
                                            {{ initials(child.full_name) }}
                                        </div>
                                    </template>
                                    <div class="min-w-0">
                                        <Link :href="`/employees/${child.uuid}`" class="font-bold text-sm hover:underline block truncate" :style="{ color: branchPalette[(rIdx + cIdx) % branchPalette.length] }">
                                            {{ child.full_name }}
                                            <span v-if="chartConfig.show_emp_id" class="text-[10px] font-mono font-normal text-slate-400">#{{ child.employee_number }}</span>
                                        </Link>
                                        <p v-if="chartConfig.show_title" class="text-xs text-slate-600 truncate">{{ child.job_title }}</p>
                                        <p v-if="chartConfig.show_department" class="text-[10px] text-slate-400 truncate">{{ child.department_name }}</p>
                                        <p v-if="chartConfig.show_report_count && (childrenByManager.get(child.id)?.length ?? 0) > 0" class="text-[10px] font-semibold mt-0.5 text-slate-700">
                                            +{{ childrenByManager.get(child.id)?.length }} Team
                                        </p>
                                    </div>
                                </div>
                            </div>

                            <div class="space-y-3">
                                <template v-for="(child, cIdx) in childrenByManager.get(root.id)" :key="`sub-horiz-${child.id}`">
                                    <OrgChartVisualSubtree
                                        v-if="(childrenByManager.get(child.id)?.length ?? 0) > 0"
                                        :parent="child"
                                        :depth="2"
                                        :visited-ids="[root.id, child.id]"
                                        :children-by-manager="childrenByManager"
                                        :chart-config="chartConfig"
                                        :primary-tone="primaryTone"
                                        :deep-tone="deepTone"
                                        :soft-canvas="softCanvas"
                                        :branch-palette="branchPalette"
                                        :parent-color="branchPalette[(rIdx + cIdx) % branchPalette.length]"
                                    />
                                </template>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Template 4: Department Matrix -->
                <div v-else class="grid grid-cols-1 lg:grid-cols-2 gap-6 p-6 rounded-2xl border min-w-0" :style="{ backgroundColor: softCanvas }">
                    <Card v-for="grp in departmentGroups" :key="grp.name" class="overflow-hidden">
                        <CardHeader class="pb-3 border-b text-white" :style="{ backgroundColor: deepTone }">
                            <div class="flex items-center justify-between">
                                <CardTitle class="text-base">{{ grp.name }}</CardTitle>
                                <span class="px-2.5 py-0.5 rounded-full text-xs font-semibold" :style="{ backgroundColor: primaryTone }">
                                    {{ grp.members.length }} Members
                                </span>
                            </div>
                        </CardHeader>
                        <CardContent class="pt-4 space-y-2.5 max-h-[520px] overflow-y-auto bg-white">
                            <div v-for="m in grp.members" :key="m.id" class="p-2.5 rounded-lg border bg-slate-50/70 flex items-center justify-between gap-3">
                                <div class="flex items-center gap-3 min-w-0">
                                    <template v-if="chartConfig.show_photo">
                                        <img v-if="m.has_photo && m.photo_url" :src="m.photo_url" :alt="m.full_name" class="h-10 w-10 rounded-full object-cover border shrink-0 bg-white" />
                                        <div v-else class="h-10 w-10 rounded-full text-white flex items-center justify-center font-bold text-xs shrink-0" :style="{ backgroundColor: primaryTone }">
                                            {{ initials(m.full_name) }}
                                        </div>
                                    </template>
                                    <div class="min-w-0">
                                        <Link :href="`/employees/${m.uuid}`" class="font-semibold text-sm text-slate-900 hover:underline block truncate">
                                            {{ m.full_name }}
                                            <span v-if="chartConfig.show_emp_id" class="text-[11px] font-mono font-normal text-slate-400">#{{ m.employee_number }}</span>
                                        </Link>
                                        <p v-if="chartConfig.show_title" class="text-xs text-slate-600 truncate">{{ m.job_title }}</p>
                                    </div>
                                </div>
                                <Badge v-if="chartConfig.show_report_count && (childrenByManager.get(m.id)?.length ?? 0) > 0" variant="outline" class="shrink-0">
                                    {{ childrenByManager.get(m.id)?.length }} Reports
                                </Badge>
                            </div>
                        </CardContent>
                    </Card>
                </div>

                <div v-if="chartConfig.template !== 'department' && totalPages > 1" class="flex flex-wrap items-center justify-between gap-2 bg-white px-4 py-3 rounded-lg border text-xs">
                    <span>Page {{ currentPage }} of {{ totalPages }} ({{ rootNodes.length }} Top-Level Managers)</span>
                    <div class="flex items-center gap-2">
                        <Button size="sm" variant="outline" :disabled="currentPage <= 1" @click="currentPage--">Previous</Button>
                        <Button size="sm" variant="outline" :disabled="currentPage >= totalPages" @click="currentPage++">Next</Button>
                    </div>
                </div>
            </div>

            <!-- DEFAULT VIEW: Recursive Interactive Reporting Hierarchy Tree -->
            <div v-else-if="viewMode === 'tree'" class="space-y-4 min-w-0">
                <div v-if="paginatedRootNodes.length === 0" class="bg-white rounded-lg border p-10 text-center text-sm text-slate-500">
                    No reporting trees match the selected filters.
                </div>

                <div
                    v-for="root in paginatedRootNodes"
                    :key="root.id"
                    class="bg-white rounded-lg border p-4 shadow-sm min-w-0"
                    :style="{ borderLeftWidth: '4px', borderLeftColor: primaryTone }"
                >
                    <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3">
                        <div class="flex items-center gap-3.5 min-w-0">
                            <button
                                v-if="(childrenByManager.get(root.id)?.length ?? 0) > 0"
                                type="button"
                                class="w-8 h-8 inline-flex items-center justify-center rounded-md border border-slate-200 bg-slate-50 hover:bg-slate-200 text-slate-700 text-xs font-bold cursor-pointer shrink-0"
                                @click="toggleExpand(root.id, 0)"
                            >
                                {{ isExpanded(root.id, 0) ? '▼' : '▶' }}
                            </button>
                            <span v-else class="w-6 shrink-0" />

                            <template v-if="chartConfig.show_photo">
                                <img
                                    v-if="root.has_photo && root.photo_url"
                                    :src="root.photo_url"
                                    :alt="root.full_name"
                                    class="h-12 w-12 rounded-full object-cover border shrink-0 bg-white"
                                />
                                <div
                                    v-else
                                    class="h-12 w-12 rounded-full text-white flex items-center justify-center font-bold text-sm shrink-0"
                                    :style="{ backgroundColor: primaryTone }"
                                >
                                    {{ initials(root.full_name) }}
                                </div>
                            </template>

                            <div class="min-w-0">
                                <div class="flex flex-wrap items-center gap-2">
                                    <Link :href="`/employees/${root.uuid}`" class="font-bold text-slate-900 hover:underline">
                                        {{ root.full_name }}
                                    </Link>
                                    <span v-if="chartConfig.show_emp_id" class="text-xs font-mono text-slate-400">
                                        #{{ root.employee_number }}
                                    </span>
                                    <Badge v-if="chartConfig.show_department" variant="secondary" class="text-[11px]">
                                        {{ root.department_name }}
                                    </Badge>
                                </div>
                                <p v-if="chartConfig.show_title" class="text-xs font-medium text-slate-600 mt-0.5">
                                    {{ root.job_title }} · <span class="text-slate-400">{{ root.company_name }}</span>
                                </p>
                                <p
                                    v-if="chartConfig.show_dotted_line && secondaryNames(root).length > 0"
                                    class="text-[11px] text-amber-700 mt-0.5"
                                >
                                    Co-Manager / Dotted Line: {{ secondaryNames(root).join(', ') }}
                                </p>
                            </div>
                        </div>

                        <div class="flex items-center gap-2 self-end sm:self-center shrink-0">
                            <Badge v-if="chartConfig.show_report_count && (childrenByManager.get(root.id)?.length ?? 0) > 0">
                                {{ childrenByManager.get(root.id)?.length }} Direct Reports
                            </Badge>
                            <Link :href="`/employees/${root.uuid}`">
                                <Button size="sm" variant="ghost" class="text-xs">360° Profile</Button>
                            </Link>
                        </div>
                    </div>

                    <div
                        v-if="isExpanded(root.id, 0) && (childrenByManager.get(root.id)?.length ?? 0) > 0"
                        class="mt-4 ml-3 sm:ml-9 pl-3 sm:pl-4 border-l-2 border-slate-200 grid grid-cols-1 md:grid-cols-2 xl:grid-cols-3 gap-3"
                    >
                        <OrgChartTreeNode
                            v-for="child in childrenByManager.get(root.id)"
                            :key="child.id"
                            :node="child"
                            :depth="1"
                            :visited-ids="[root.id, child.id]"
                            :children-by-manager="childrenByManager"
                            :node-map="nodeMap"
                            :chart-config="chartConfig"
                            :primary-tone="primaryTone"
                            :deep-tone="deepTone"
                            :expanded-ids="expandedIds"
                            :per-page="perPage"
                            @toggle="toggleExpand"
                        />
                    </div>
                </div>

                <div v-if="totalPages > 1" class="flex flex-wrap items-center justify-between gap-2 bg-white px-4 py-3 rounded-lg border text-xs">
                    <span>Page {{ currentPage }} of {{ totalPages }} ({{ rootNodes.length }} Reporting Trees)</span>
                    <div class="flex items-center gap-2">
                        <Button size="sm" variant="outline" :disabled="currentPage <= 1" @click="currentPage--">Previous</Button>
                        <Button size="sm" variant="outline" :disabled="currentPage >= totalPages" @click="currentPage++">Next</Button>
                    </div>
                </div>

                <div v-if="unassignedEmployees.length > 0 && !selectedRootManagerId" class="bg-amber-50/70 border border-amber-200 rounded-lg p-3.5 text-xs text-amber-900 flex flex-wrap items-center justify-between gap-2">
                    <div>
                        <strong>Unassigned Staff (No Manager Linked Yet):</strong>
                        <span v-for="(u, idx) in unassignedEmployees" :key="u.id">
                            <Link :href="`/employees/${u.uuid}`" class="underline font-medium hover:text-amber-950">{{ u.full_name }}</Link><span v-if="idx < unassignedEmployees.length - 1">, </span>
                        </span>
                    </div>
                    <span class="text-[11px] text-amber-700">Click any name to assign their Primary Manager</span>
                </div>
            </div>

            <!-- DEFAULT VIEW: By Department -->
            <div v-else class="grid grid-cols-1 lg:grid-cols-2 gap-6 min-w-0">
                <Card v-for="grp in departmentGroups" :key="grp.name">
                    <CardHeader class="pb-3 border-b">
                        <div class="flex items-center justify-between">
                            <CardTitle class="text-base">{{ grp.name }}</CardTitle>
                            <Badge variant="secondary">{{ grp.members.length }} Members</Badge>
                        </div>
                    </CardHeader>
                    <CardContent class="pt-4 space-y-2.5 max-h-[520px] overflow-y-auto">
                        <div
                            v-for="m in grp.members"
                            :key="m.id"
                            class="p-2.5 rounded-lg border bg-slate-50/70 flex items-center justify-between gap-3"
                        >
                            <div class="flex items-center gap-3 min-w-0">
                                <template v-if="chartConfig.show_photo">
                                    <img
                                        v-if="m.has_photo && m.photo_url"
                                        :src="m.photo_url"
                                        :alt="m.full_name"
                                        class="h-10 w-10 rounded-full object-cover border shrink-0 bg-white"
                                    />
                                    <div
                                        v-else
                                        class="h-10 w-10 rounded-full text-white flex items-center justify-center font-bold text-xs shrink-0"
                                        :style="{ backgroundColor: primaryTone }"
                                    >
                                        {{ initials(m.full_name) }}
                                    </div>
                                </template>
                                <div class="min-w-0">
                                    <Link :href="`/employees/${m.uuid}`" class="font-semibold text-sm text-slate-900 hover:underline block truncate">
                                        {{ m.full_name }}
                                        <span v-if="chartConfig.show_emp_id" class="text-xs font-mono text-slate-400">#{{ m.employee_number }}</span>
                                    </Link>
                                    <p v-if="chartConfig.show_title" class="text-xs text-slate-600 truncate">{{ m.job_title }}</p>
                                    <p v-if="m.primary_manager_id && nodeMap.get(m.primary_manager_id)" class="text-[11px] text-slate-500">
                                        Reports to: <strong>{{ nodeMap.get(m.primary_manager_id)?.full_name }}</strong>
                                    </p>
                                </div>
                            </div>
                            <Badge v-if="chartConfig.show_report_count && (childrenByManager.get(m.id)?.length ?? 0) > 0" variant="outline" class="shrink-0">
                                {{ childrenByManager.get(m.id)?.length }} Reports
                            </Badge>
                        </div>
                    </CardContent>
                </Card>
            </div>
        </div>
    </AppLayout>
</template>
