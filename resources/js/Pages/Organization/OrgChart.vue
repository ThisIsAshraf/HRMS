<script setup lang="ts">
import { computed, ref } from 'vue';
import { Link } from '@inertiajs/vue3';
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

const props = defineProps<{
    nodes: OrgNode[];
    companies: Array<{ id: number; code: string; name: string; company_type: string }>;
    departments: Array<{ id: number; code: string; name: string; company_name: string }>;
    chartConfig: {
        layout: 'tree' | 'department';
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

const viewMode = ref<'tree' | 'department'>(props.chartConfig.layout || 'tree');
const searchQuery = ref('');
const selectedCompanyId = ref<string>('');
const selectedDepartmentId = ref<string>(props.chartConfig.default_department_id || '');
const selectedRootManagerId = ref<string>('');
const expandedIds = ref<Record<number, boolean>>({});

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
            <!-- Header -->
            <div class="flex flex-col md:flex-row md:items-center md:justify-between gap-4 bg-white p-5 rounded-lg border">
                <div>
                    <div class="flex items-center gap-2.5">
                        <span
                            class="inline-flex h-8 w-8 items-center justify-center rounded-lg text-white text-sm font-bold"
                            :style="{ backgroundColor: chartConfig.card_accent_color }"
                        >
                            &#9741;
                        </span>
                        <h1 class="text-2xl font-bold text-slate-900">Organization Chart & Reporting Hierarchy</h1>
                    </div>
                    <p class="text-sm text-slate-500 mt-1">
                        Interactive reporting hierarchy by department, manager, and team with profile photos, job titles, and dotted-line co-managers.
                    </p>
                </div>

                <div class="flex flex-wrap items-center gap-2">
                    <Link href="/organization">
                        <Button size="sm" variant="outline">Entities & Depts</Button>
                    </Link>
                    <Link href="/administration/settings?tab=org_chart">
                        <Button size="sm" variant="outline">Customize Chart</Button>
                    </Link>
                </div>
            </div>

            <!-- Filter & Layout Toolbar -->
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

                        <div class="flex items-center gap-2">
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

            <!-- Mode A: Interactive Reporting Hierarchy Tree -->
            <div v-if="viewMode === 'tree'" class="space-y-4">
                <div v-if="rootNodes.length === 0" class="bg-white rounded-lg border p-10 text-center text-sm text-slate-500">
                    No employees or managers match the selected filters.
                </div>

                <div
                    v-for="root in rootNodes"
                    :key="root.id"
                    class="bg-white rounded-lg border p-4 shadow-sm"
                    :style="{ borderLeftWidth: '4px', borderLeftColor: chartConfig.card_accent_color }"
                >
                    <!-- Root Manager / Lead Card -->
                    <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3">
                        <div class="flex items-center gap-3.5">
                            <button
                                v-if="(childrenByManager.get(root.id)?.length ?? 0) > 0"
                                type="button"
                                class="w-6 h-6 inline-flex items-center justify-center rounded hover:bg-slate-100 text-slate-600 text-xs font-bold"
                                @click="toggleExpand(root.id, 0)"
                            >
                                {{ isExpanded(root.id, 0) ? '▼' : '▶' }}
                            </button>
                            <span v-else class="w-6" />

                            <template v-if="chartConfig.show_photo">
                                <img
                                    v-if="root.has_photo && root.photo_url"
                                    :src="root.photo_url"
                                    :alt="root.full_name"
                                    class="h-12 w-12 rounded-full object-cover border shrink-0"
                                />
                                <div
                                    v-else
                                    class="h-12 w-12 rounded-full text-white flex items-center justify-center font-bold text-sm shrink-0"
                                    :style="{ backgroundColor: chartConfig.card_accent_color }"
                                >
                                    {{ initials(root.full_name) }}
                                </div>
                            </template>

                            <div>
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

                        <div class="flex items-center gap-2 self-end sm:self-center">
                            <Badge v-if="chartConfig.show_report_count && (childrenByManager.get(root.id)?.length ?? 0) > 0">
                                {{ childrenByManager.get(root.id)?.length }} Direct Reports
                            </Badge>
                            <Link :href="`/employees/${root.uuid}`">
                                <Button size="sm" variant="ghost" class="text-xs">360° Profile</Button>
                            </Link>
                        </div>
                    </div>

                    <!-- Direct Reports Level 1 -->
                    <div
                        v-if="isExpanded(root.id, 0) && (childrenByManager.get(root.id)?.length ?? 0) > 0"
                        class="mt-4 ml-4 sm:ml-9 pl-4 border-l-2 border-slate-200 grid grid-cols-1 md:grid-cols-2 xl:grid-cols-3 gap-3"
                    >
                        <div
                            v-for="child in childrenByManager.get(root.id)"
                            :key="child.id"
                            class="p-3 rounded-lg border bg-slate-50/70 hover:bg-white transition flex flex-col justify-between gap-2"
                        >
                            <div class="flex items-start gap-3">
                                <template v-if="chartConfig.show_photo">
                                    <img
                                        v-if="child.has_photo && child.photo_url"
                                        :src="child.photo_url"
                                        :alt="child.full_name"
                                        class="h-10 w-10 rounded-full object-cover border shrink-0"
                                    />
                                    <div
                                        v-else
                                        class="h-10 w-10 rounded-full bg-slate-800 text-white flex items-center justify-center font-semibold text-xs shrink-0"
                                    >
                                        {{ initials(child.full_name) }}
                                    </div>
                                </template>

                                <div class="min-w-0 flex-1">
                                    <div class="flex items-center gap-1.5">
                                        <Link :href="`/employees/${child.uuid}`" class="font-semibold text-sm text-slate-900 hover:underline truncate">
                                            {{ child.full_name }}
                                        </Link>
                                        <span v-if="chartConfig.show_emp_id" class="text-[11px] font-mono text-slate-400">
                                            #{{ child.employee_number }}
                                        </span>
                                    </div>
                                    <p v-if="chartConfig.show_title" class="text-xs text-slate-600 truncate">
                                        {{ child.job_title }}
                                    </p>
                                    <div class="flex flex-wrap items-center gap-1.5 mt-1">
                                        <Badge v-if="chartConfig.show_department" variant="outline" class="text-[10px]">
                                            {{ child.department_name }}
                                        </Badge>
                                        <Badge
                                            v-if="chartConfig.show_report_count && (childrenByManager.get(child.id)?.length ?? 0) > 0"
                                            class="text-[10px]"
                                        >
                                            +{{ childrenByManager.get(child.id)?.length }} Team
                                        </Badge>
                                    </div>
                                    <p
                                        v-if="chartConfig.show_dotted_line && secondaryNames(child).length > 0"
                                        class="text-[11px] text-amber-700 mt-1"
                                    >
                                        Co-Mgr: {{ secondaryNames(child).join(', ') }}
                                    </p>
                                </div>
                            </div>

                            <!-- Nested Level 2 Sub-team if child is also a manager -->
                            <div
                                v-if="(childrenByManager.get(child.id)?.length ?? 0) > 0"
                                class="pt-2 border-t border-slate-200/80"
                            >
                                <button
                                    type="button"
                                    class="text-[11px] font-medium text-sky-700 hover:underline flex items-center gap-1"
                                    @click="toggleExpand(child.id, 1)"
                                >
                                    <span>{{ isExpanded(child.id, 1) ? '▼' : '▶' }}</span>
                                    <span>{{ isExpanded(child.id, 1) ? 'Hide' : 'Show' }} {{ childrenByManager.get(child.id)?.length }} Direct Reports</span>
                                </button>
                                <div v-if="isExpanded(child.id, 1)" class="mt-2 space-y-1.5 pl-2 border-l border-slate-300">
                                    <div
                                        v-for="grand in childrenByManager.get(child.id)"
                                        :key="grand.id"
                                        class="flex items-center justify-between text-xs bg-white p-1.5 rounded border"
                                    >
                                        <Link :href="`/employees/${grand.uuid}`" class="font-medium text-slate-800 hover:underline truncate">
                                            {{ grand.full_name }}
                                        </Link>
                                        <span class="text-[10px] text-slate-500 truncate ml-2">{{ grand.job_title }}</span>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Mode B: Department-Grouped Matrix View -->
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
