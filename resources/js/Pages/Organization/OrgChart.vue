<script setup lang="ts">
import { computed, ref } from 'vue';
import { Link, usePage } from '@inertiajs/vue3';
import AppLayout from '@/Layouts/AppLayout.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Badge } from '@/components/ui/badge';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';

interface OrgNode {
    id: number;
    uuid: string;
    employee_number: string;
    full_name: string;
    preferred_name: string | null;
    has_photo: boolean;
    photo_url: string | null;
    company_id: number;
    company_name: string;
    legal_entity_code: string;
    department_id: number | null;
    department_name: string;
    department_code: string;
    job_title: string;
    branch_name: string;
    primary_manager_id: number | null;
    secondary_managers: Array<{ manager_id: number; reporting_type: string }>;
}

type TemplateMode = 'executive_pill' | 'corporate_banner' | 'horizontal_pill' | 'department';

const props = defineProps<{
    nodes: OrgNode[];
    companies: Array<{ id: number; code: string; name: string; company_type: string }>;
    departments: Array<{ id: number; code: string; name: string; company_name: string }>;
    chartConfig: {
        template: TemplateMode;
        layout: 'tree' | 'department';
        headline: string;
        subtitle: string;
        canvas_bg_color: string;
        show_photo: boolean;
        show_title: boolean;
        show_department: boolean;
        show_emp_id: boolean;
        show_report_count: boolean;
        show_dotted_line: boolean;
        default_depth: number;
        card_accent_color: string;
        default_department_id: string;
    };
}>();

const page = usePage();
const siteCfg = computed(() => (page.props.siteSettings ?? {}) as Record<string, string>);

const activeTemplate = ref<TemplateMode>(
    props.chartConfig.layout === 'department'
        ? 'department'
        : (props.chartConfig.template || 'executive_pill')
);
const searchQuery = ref('');
const selectedCompanyId = ref<string>('');
const selectedDepartmentId = ref<string>(props.chartConfig.default_department_id || '');
const selectedRootManagerId = ref<string>('');
const expandedIds = ref<Record<number, boolean>>({});

const branchPalette = ['#d97706', '#15803d', '#b91c1c', '#6d28d9', '#0369a1', '#0f766e'];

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
    return filteredNodes.value.filter(
        (n) => n.primary_manager_id === null || !visibleIds.has(n.primary_manager_id)
    );
});

const departmentGroups = computed(() => {
    const groups = new Map<string, { name: string; members: OrgNode[] }>();
    for (const n of filteredNodes.value) {
        const key = n.department_name || 'Unassigned Department';
        const entry = groups.get(key) ?? { name: key, members: [] };
        entry.members.push(n);
        groups.set(key, entry);
    }
    return Array.from(groups.values()).sort((a, b) => a.name.localeCompare(b.name));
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
    expandedIds.value[nodeId] = !isExpanded(nodeId, currentDepth);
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

const initials = (name: string): string => {
    const parts = name.trim().split(/\s+/);
    return ((parts[0]?.[0] ?? '') + (parts[1]?.[0] ?? '')).toUpperCase();
};

const secondaryNames = (node: OrgNode): string[] => {
    return node.secondary_managers
        .map((s) => {
            const m = nodeMap.value.get(s.manager_id);
            return m ? `${m.full_name} (${s.reporting_type.replace('_', ' ')})` : null;
        })
        .filter((v): v is string => v !== null);
};
</script>

<template>
    <AppLayout>
        <div class="space-y-6">
            <!-- Header & Export Controls -->
            <div class="flex flex-col lg:flex-row lg:items-center lg:justify-between gap-4 bg-white p-5 rounded-lg border">
                <div>
                    <div class="flex items-center gap-2.5">
                        <span
                            class="inline-flex h-8 w-8 items-center justify-center rounded-lg text-white text-sm font-bold"
                            :style="{ backgroundColor: chartConfig.card_accent_color }"
                        >
                            &#9741;
                        </span>
                        <h1 class="text-2xl font-bold text-slate-900">{{ chartConfig.headline || 'Organization Chart & Reporting Hierarchy' }}</h1>
                    </div>
                    <p class="text-sm text-slate-500 mt-1">
                        {{ chartConfig.subtitle }} · Switch visual templates, filter by department or manager, and export to Excel or PDF.
                    </p>
                </div>

                <div class="flex flex-wrap items-center gap-2">
                    <a :href="`/organization/org-chart/export/excel${exportQueryString}`">
                        <Button size="sm" variant="outline">Export Excel (.xlsx)</Button>
                    </a>
                    <a :href="`/organization/org-chart/export/pdf${exportQueryString}`">
                        <Button size="sm" :style="{ backgroundColor: chartConfig.card_accent_color, color: '#ffffff' }">
                            Export PDF
                        </Button>
                    </a>
                    <Link href="/administration/settings?tab=org_chart">
                        <Button size="sm" variant="ghost">Customize Template</Button>
                    </Link>
                </div>
            </div>

            <!-- Filter & Template Switcher Toolbar -->
            <Card>
                <CardContent class="pt-5">
                    <div class="grid grid-cols-1 md:grid-cols-5 gap-3">
                        <div class="md:col-span-2">
                            <Input
                                v-model="searchQuery"
                                placeholder="Search employee, manager, title, or ID..."
                                class="text-sm"
                            />
                        </div>

                        <select v-model="selectedCompanyId" class="rounded-md border border-slate-300 px-3 py-2 text-sm bg-white">
                            <option value="">All Companies / Subsidiaries</option>
                            <option v-for="c in companies" :key="c.id" :value="String(c.id)">{{ c.name }}</option>
                        </select>

                        <select v-model="selectedDepartmentId" class="rounded-md border border-slate-300 px-3 py-2 text-sm bg-white">
                            <option value="">All Departments</option>
                            <option v-for="d in departments" :key="d.id" :value="String(d.id)">
                                {{ d.name }} ({{ d.company_name }})
                            </option>
                        </select>

                        <select v-model="selectedRootManagerId" class="rounded-md border border-slate-300 px-3 py-2 text-sm bg-white">
                            <option value="">All Reporting Trees</option>
                            <option v-for="m in managersList" :key="m.id" :value="String(m.id)">
                                Team of: {{ m.full_name }}
                            </option>
                        </select>
                    </div>

                    <div class="flex flex-wrap items-center justify-between gap-3 mt-4 pt-3 border-t">
                        <div class="flex items-center gap-2 text-xs text-slate-600">
                            <Badge variant="secondary">{{ filteredNodes.length }} People</Badge>
                            <Badge variant="outline">{{ managersList.length }} Managers</Badge>
                        </div>

                        <div class="flex flex-wrap items-center gap-2">
                            <div class="inline-flex flex-wrap rounded-md border bg-slate-50 p-0.5 gap-0.5">
                                <button
                                    type="button"
                                    class="px-2.5 py-1 text-xs font-medium rounded transition"
                                    :class="activeTemplate === 'executive_pill' ? 'bg-white shadow text-slate-900' : 'text-slate-600'"
                                    @click="activeTemplate = 'executive_pill'"
                                >
                                    1. Executive Pill Tree
                                </button>
                                <button
                                    type="button"
                                    class="px-2.5 py-1 text-xs font-medium rounded transition"
                                    :class="activeTemplate === 'corporate_banner' ? 'bg-white shadow text-slate-900' : 'text-slate-600'"
                                    @click="activeTemplate = 'corporate_banner'"
                                >
                                    2. Corporate Banner Tree
                                </button>
                                <button
                                    type="button"
                                    class="px-2.5 py-1 text-xs font-medium rounded transition"
                                    :class="activeTemplate === 'horizontal_pill' ? 'bg-white shadow text-slate-900' : 'text-slate-600'"
                                    @click="activeTemplate = 'horizontal_pill'"
                                >
                                    3. Color-Coded Pill Cards
                                </button>
                                <button
                                    type="button"
                                    class="px-2.5 py-1 text-xs font-medium rounded transition"
                                    :class="activeTemplate === 'department' ? 'bg-white shadow text-slate-900' : 'text-slate-600'"
                                    @click="activeTemplate = 'department'"
                                >
                                    4. Department Matrix
                                </button>
                            </div>

                            <template v-if="activeTemplate !== 'department'">
                                <Button size="sm" variant="ghost" class="text-xs" @click="expandAll">Expand All</Button>
                                <Button size="sm" variant="ghost" class="text-xs" @click="collapseAll">Collapse All</Button>
                            </template>
                        </div>
                    </div>
                </CardContent>
            </Card>

            <!-- TEMPLATE 1: Classic Executive Portrait + Pill Badge Tree (Green Culture Style) -->
            <div
                v-if="activeTemplate === 'executive_pill'"
                class="rounded-xl p-6 md:p-8 border space-y-8"
                :style="{ backgroundColor: chartConfig.canvas_bg_color === '#f8fafc' ? '#2c4d3e' : chartConfig.canvas_bg_color }"
            >
                <div class="text-center text-white space-y-1">
                    <p class="text-xs tracking-widest uppercase opacity-80">{{ chartConfig.subtitle }}</p>
                    <h2 class="text-3xl font-bold tracking-tight">{{ chartConfig.headline }}</h2>
                </div>

                <div v-if="rootNodes.length === 0" class="text-center text-white/80 py-10 text-sm">
                    No employees or managers match the selected filters.
                </div>

                <div
                    v-for="root in rootNodes"
                    :key="root.id"
                    class="rounded-2xl border border-white/20 bg-white/5 backdrop-blur-sm p-6 flex flex-col items-center"
                >
                    <!-- Centered Circular Portrait + Pill Plaque -->
                    <div class="flex flex-col items-center text-center">
                        <template v-if="chartConfig.show_photo">
                            <img
                                v-if="root.has_photo && root.photo_url"
                                :src="root.photo_url"
                                :alt="root.full_name"
                                class="h-24 w-24 rounded-full object-cover border-4 border-white shadow-lg"
                            />
                            <div
                                v-else
                                class="h-24 w-24 rounded-full border-4 border-white shadow-lg flex items-center justify-center text-white text-xl font-bold"
                                :style="{ backgroundColor: chartConfig.card_accent_color }"
                            >
                                {{ initials(root.full_name) }}
                            </div>
                        </template>

                        <div class="mt-3 px-6 py-2.5 rounded-full border border-white/40 bg-black/25 text-white shadow">
                            <Link :href="`/employees/${root.uuid}`" class="font-bold text-sm hover:underline block">
                                {{ root.full_name }}
                            </Link>
                            <p v-if="chartConfig.show_title" class="text-xs italic text-emerald-100/90">
                                {{ root.job_title }}
                            </p>
                            <p v-if="chartConfig.show_department" class="text-[10px] uppercase tracking-wider text-emerald-200/80 mt-0.5">
                                {{ root.department_name }}
                            </p>
                        </div>

                        <button
                            v-if="(childrenByManager.get(root.id)?.length ?? 0) > 0"
                            type="button"
                            class="mt-2 px-3 py-0.5 rounded-full bg-white/15 hover:bg-white/25 text-[11px] text-white transition"
                            @click="toggleExpand(root.id, 0)"
                        >
                            {{ isExpanded(root.id, 0) ? '▲ Hide' : '▼ Show' }} {{ childrenByManager.get(root.id)?.length }} Direct Reports
                        </button>
                    </div>

                    <!-- Orthogonal Connector Stem + Direct Reports Grid -->
                    <template v-if="isExpanded(root.id, 0) && (childrenByManager.get(root.id)?.length ?? 0) > 0">
                        <div class="w-0.5 h-6 bg-white/40" />
                        <div class="w-full border-t border-white/30 pt-6 grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-4 gap-5">
                            <div
                                v-for="child in childrenByManager.get(root.id)"
                                :key="child.id"
                                class="flex flex-col items-center text-center"
                            >
                                <template v-if="chartConfig.show_photo">
                                    <img
                                        v-if="child.has_photo && child.photo_url"
                                        :src="child.photo_url"
                                        :alt="child.full_name"
                                        class="h-16 w-16 rounded-full object-cover border-2 border-white shadow"
                                    />
                                    <div
                                        v-else
                                        class="h-16 w-16 rounded-full border-2 border-white shadow flex items-center justify-center text-white font-bold text-sm bg-slate-800"
                                    >
                                        {{ initials(child.full_name) }}
                                    </div>
                                </template>

                                <div class="mt-2 w-full px-4 py-2 rounded-full border border-white/35 bg-black/20 text-white">
                                    <Link :href="`/employees/${child.uuid}`" class="font-semibold text-xs hover:underline block truncate">
                                        {{ child.full_name }}
                                    </Link>
                                    <p v-if="chartConfig.show_title" class="text-[11px] italic text-emerald-100/85 truncate">
                                        {{ child.job_title }}
                                    </p>
                                    <p v-if="chartConfig.show_department" class="text-[10px] text-emerald-200/75 truncate">
                                        {{ child.department_name }}
                                    </p>
                                </div>

                                <div v-if="(childrenByManager.get(child.id)?.length ?? 0) > 0" class="mt-1.5">
                                    <button
                                        type="button"
                                        class="text-[10px] text-emerald-200 underline"
                                        @click="toggleExpand(child.id, 1)"
                                    >
                                        {{ isExpanded(child.id, 1) ? 'Hide' : 'Show' }} {{ childrenByManager.get(child.id)?.length }} Team
                                    </button>
                                    <div v-if="isExpanded(child.id, 1)" class="mt-1.5 space-y-1">
                                        <Link
                                            v-for="g in childrenByManager.get(child.id)"
                                            :key="g.id"
                                            :href="`/employees/${g.uuid}`"
                                            class="block text-[11px] px-2.5 py-1 rounded-full bg-white/15 text-white hover:bg-white/25"
                                        >
                                            {{ g.full_name }} · {{ g.job_title }}
                                        </Link>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </template>
                </div>
            </div>

            <!-- TEMPLATE 2: Corporate Banner & Portrait Plaque Tree (Evergreen Design Style) -->
            <div v-else-if="activeTemplate === 'corporate_banner'" class="rounded-xl overflow-hidden border shadow-sm bg-white">
                <!-- Deep Teal/Navy Header Banner -->
                <div
                    class="p-6 md:p-8 text-white flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4"
                    :style="{ backgroundColor: '#0c3b4e' }"
                >
                    <div>
                        <h2 class="text-2xl md:text-3xl font-serif font-bold tracking-tight">{{ chartConfig.headline }}</h2>
                        <p class="text-sky-200 text-sm italic mt-1">{{ chartConfig.subtitle }}</p>
                    </div>
                    <img
                        v-if="siteCfg.logo_url"
                        :src="siteCfg.logo_url"
                        alt="Logo"
                        class="h-10 object-contain bg-white/95 px-3 py-1 rounded"
                    />
                </div>

                <!-- Rounded Inner Canvas -->
                <div class="p-6 md:p-8 space-y-6" :style="{ backgroundColor: chartConfig.canvas_bg_color }">
                    <div
                        v-for="root in rootNodes"
                        :key="root.id"
                        class="rounded-2xl p-6 text-white shadow-md"
                        :style="{ backgroundColor: '#166580' }"
                    >
                        <div class="flex flex-col items-center text-center">
                            <template v-if="chartConfig.show_photo">
                                <img
                                    v-if="root.has_photo && root.photo_url"
                                    :src="root.photo_url"
                                    :alt="root.full_name"
                                    class="h-24 w-24 rounded-full object-cover border-4 border-white shadow-md"
                                />
                                <div
                                    v-else
                                    class="h-24 w-24 rounded-full border-4 border-white shadow-md flex items-center justify-center font-bold text-xl bg-slate-900"
                                >
                                    {{ initials(root.full_name) }}
                                </div>
                            </template>

                            <!-- White Rectangular Name Plaque -->
                            <div class="mt-2 bg-white text-slate-900 px-6 py-1.5 rounded shadow font-serif font-bold text-sm">
                                <Link :href="`/employees/${root.uuid}`" class="hover:underline">{{ root.full_name }}</Link>
                            </div>
                            <p v-if="chartConfig.show_title" class="text-xs text-sky-100 mt-1.5 font-medium">{{ root.job_title }}</p>
                            <p v-if="chartConfig.show_department" class="text-[11px] text-sky-200/90">{{ root.department_name }}</p>

                            <button
                                v-if="(childrenByManager.get(root.id)?.length ?? 0) > 0"
                                type="button"
                                class="mt-2 px-3 py-0.5 rounded bg-white/15 hover:bg-white/25 text-xs text-white"
                                @click="toggleExpand(root.id, 0)"
                            >
                                {{ isExpanded(root.id, 0) ? 'Hide' : 'Show' }} {{ childrenByManager.get(root.id)?.length }} Direct Reports
                            </button>
                        </div>

                        <template v-if="isExpanded(root.id, 0) && (childrenByManager.get(root.id)?.length ?? 0) > 0">
                            <div class="mx-auto w-0.5 h-6 bg-white/70 mt-2" />
                            <div class="border-t-2 border-white/70 pt-6 grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-4 gap-5">
                                <div
                                    v-for="child in childrenByManager.get(root.id)"
                                    :key="child.id"
                                    class="flex flex-col items-center text-center"
                                >
                                    <template v-if="chartConfig.show_photo">
                                        <img
                                            v-if="child.has_photo && child.photo_url"
                                            :src="child.photo_url"
                                            :alt="child.full_name"
                                            class="h-16 w-16 rounded-full object-cover border-3 border-white shadow"
                                        />
                                        <div
                                            v-else
                                            class="h-16 w-16 rounded-full border-2 border-white shadow flex items-center justify-center font-bold text-sm bg-slate-900"
                                        >
                                            {{ initials(child.full_name) }}
                                        </div>
                                    </template>

                                    <div class="mt-2 w-full bg-sky-200 text-slate-900 px-3 py-1.5 rounded shadow-sm font-serif font-bold text-xs truncate">
                                        <Link :href="`/employees/${child.uuid}`" class="hover:underline">{{ child.full_name }}</Link>
                                    </div>
                                    <p v-if="chartConfig.show_title" class="text-[11px] italic text-sky-100 mt-1">{{ child.job_title }}</p>
                                    <p v-if="chartConfig.show_department" class="text-[10px] text-sky-200/80">{{ child.department_name }}</p>
                                </div>
                            </div>
                        </template>
                    </div>
                </div>
            </div>

            <!-- TEMPLATE 3: Horizontal Pill & Color-Coded Vertical Branches (Table of Organization Style) -->
            <div v-else-if="activeTemplate === 'horizontal_pill'" class="rounded-xl border p-6 md:p-8 space-y-8" :style="{ backgroundColor: chartConfig.canvas_bg_color }">
                <h2 class="text-center text-2xl md:text-3xl font-extrabold text-slate-900">{{ chartConfig.headline }}</h2>

                <div v-for="(root, rIdx) in rootNodes" :key="root.id" class="bg-white rounded-2xl border p-6 shadow-sm space-y-5">
                    <!-- Top Lead Pill -->
                    <div class="flex flex-col items-center">
                        <div class="inline-flex items-center gap-3 pr-6 pl-2 py-2 rounded-full shadow-md text-white" :style="{ backgroundColor: chartConfig.card_accent_color }">
                            <template v-if="chartConfig.show_photo">
                                <img
                                    v-if="root.has_photo && root.photo_url"
                                    :src="root.photo_url"
                                    :alt="root.full_name"
                                    class="h-14 w-14 rounded-full object-cover border-2 border-white bg-white"
                                />
                                <div v-else class="h-14 w-14 rounded-full bg-white text-slate-900 flex items-center justify-center font-bold text-base">
                                    {{ initials(root.full_name) }}
                                </div>
                            </template>
                            <div>
                                <Link :href="`/employees/${root.uuid}`" class="font-bold text-base hover:underline block">
                                    {{ root.full_name }}
                                </Link>
                                <p v-if="chartConfig.show_title" class="text-xs text-white/90">{{ root.job_title }}</p>
                                <p v-if="chartConfig.show_department" class="text-[10px] uppercase tracking-wider text-white/75">{{ root.department_name }}</p>
                            </div>
                        </div>

                        <button
                            v-if="(childrenByManager.get(root.id)?.length ?? 0) > 0"
                            type="button"
                            class="mt-2 text-xs font-medium text-slate-600 hover:underline"
                            @click="toggleExpand(root.id, 0)"
                        >
                            {{ isExpanded(root.id, 0) ? 'Hide' : 'Show' }} {{ childrenByManager.get(root.id)?.length }} Direct Reports
                        </button>
                    </div>

                    <!-- Color-Coded Direct Report Cards -->
                    <div
                        v-if="isExpanded(root.id, 0) && (childrenByManager.get(root.id)?.length ?? 0) > 0"
                        class="pt-4 border-t grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4"
                    >
                        <div
                            v-for="(child, cIdx) in childrenByManager.get(root.id)"
                            :key="child.id"
                            class="rounded-xl border bg-slate-50/70 p-3.5 shadow-sm flex items-center gap-3"
                            :style="{ borderLeftWidth: '4px', borderLeftColor: branchPalette[(rIdx + cIdx) % branchPalette.length] }"
                        >
                            <template v-if="chartConfig.show_photo">
                                <img
                                    v-if="child.has_photo && child.photo_url"
                                    :src="child.photo_url"
                                    :alt="child.full_name"
                                    class="h-11 w-11 rounded-full object-cover border shrink-0"
                                />
                                <div
                                    v-else
                                    class="h-11 w-11 rounded-full text-white flex items-center justify-center font-bold text-xs shrink-0"
                                    :style="{ backgroundColor: branchPalette[(rIdx + cIdx) % branchPalette.length] }"
                                >
                                    {{ initials(child.full_name) }}
                                </div>
                            </template>
                            <div class="min-w-0">
                                <Link
                                    :href="`/employees/${child.uuid}`"
                                    class="font-bold text-sm hover:underline block truncate"
                                    :style="{ color: branchPalette[(rIdx + cIdx) % branchPalette.length] }"
                                >
                                    {{ child.full_name }}
                                </Link>
                                <p v-if="chartConfig.show_title" class="text-xs text-slate-600 truncate">{{ child.job_title }}</p>
                                <p v-if="chartConfig.show_department" class="text-[10px] text-slate-400 truncate">{{ child.department_name }}</p>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <!-- TEMPLATE 4: Department-Grouped Matrix View -->
            <div v-else class="grid grid-cols-1 lg:grid-cols-2 gap-6">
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
                                        class="h-10 w-10 rounded-full object-cover border shrink-0"
                                    />
                                    <div
                                        v-else
                                        class="h-10 w-10 rounded-full text-white flex items-center justify-center font-bold text-xs shrink-0"
                                        :style="{ backgroundColor: chartConfig.card_accent_color }"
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
                            <Badge v-if="chartConfig.show_report_count && (childrenByManager.get(m.id)?.length ?? 0) > 0" variant="outline">
                                {{ childrenByManager.get(m.id)?.length }} Reports
                            </Badge>
                        </div>
                    </CardContent>
                </Card>
            </div>
        </div>
    </AppLayout>
</template>
