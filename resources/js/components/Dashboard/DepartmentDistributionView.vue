<script setup lang="ts">
import { computed, ref, watch } from "vue";
import { Link } from "@inertiajs/vue3";
import { Search } from "@lucide/vue";
import { Button } from "@/components/ui/button";
import { Input } from "@/components/ui/input";
import { Badge } from "@/components/ui/badge";

export interface DeptBreakdownRow {
    key: string;
    department_id?: number | null;
    legal_entity_id: number;
    legal_entity_code: string;
    department_name: string;
    department_code: string;
    employees_count: number;
}

interface UnifiedDepartmentGroup {
    key: string;
    department_code: string;
    department_name: string;
    total_employees: number;
    entities: Array<{
        legal_entity_id: number;
        legal_entity_code: string;
        department_id: number | null;
        employees_count: number;
        color: string;
        share_of_dept: number;
    }>;
}

const props = defineProps<{
    departments: DeptBreakdownRow[];
    legalEntities: Array<{ id: number; code: string; country_name: string }>;
    selectedEntityId: number | null;
    defaultViewMode: "unified" | "entity_split" | string;
    defaultPerPage: number;
    chartPrimary: string;
    chartSecondary: string;
}>();

const viewMode = ref<"unified" | "entity_split">(
    props.defaultViewMode === "entity_split" ? "entity_split" : "unified",
);
const search = ref("");
const page = ref(1);
const pageSize = ref(Math.max(4, props.defaultPerPage || 8));

watch(
    () => props.defaultViewMode,
    (val) => {
        if (val === "unified" || val === "entity_split") {
            viewMode.value = val;
            page.value = 1;
        }
    },
);

watch(
    () => props.selectedEntityId,
    () => {
        page.value = 1;
    },
);

// Distinct harmonious color per legal entity for stacked bar segments & legend
const entityColorMap = computed<Record<number, string>>(() => {
    const swatches = [
        props.chartPrimary || "#7f1d1d",
        "#0284c7", // sky-600
        "#059669", // emerald-600
        "#d97706", // amber-600
        "#7c3aed", // violet-600
        "#0d9488", // teal-600
    ];
    const map: Record<number, string> = {};
    props.legalEntities.forEach((le, idx) => {
        map[le.id] = swatches[idx % swatches.length];
    });
    return map;
});

const entityColor = (entityId: number): string =>
    entityColorMap.value[entityId] || props.chartPrimary || "#7f1d1d";

const scopedRawRows = computed(() =>
    props.selectedEntityId !== null
        ? props.departments.filter(
              (d) => d.legal_entity_id === props.selectedEntityId,
          )
        : props.departments,
);

const totalHeadcount = computed(() =>
    scopedRawRows.value.reduce((sum, d) => sum + d.employees_count, 0),
);

// Grouped by functional department (always reflects true distinct active departments, e.g., 7)
const allUnifiedGroups = computed<UnifiedDepartmentGroup[]>(() => {
    const grouped = new Map<string, UnifiedDepartmentGroup>();
    for (const row of scopedRawRows.value) {
        const codeKey = (
            row.department_code ||
            row.department_name ||
            "UNASSIGNED"
        ).toUpperCase();
        let entry = grouped.get(codeKey);
        if (!entry) {
            entry = {
                key: codeKey,
                department_code: codeKey,
                department_name: row.department_name,
                total_employees: 0,
                entities: [],
            };
            grouped.set(codeKey, entry);
        }
        entry.total_employees += row.employees_count;
        entry.entities.push({
            legal_entity_id: row.legal_entity_id,
            legal_entity_code: row.legal_entity_code,
            department_id: row.department_id ?? null,
            employees_count: row.employees_count,
            color: entityColor(row.legal_entity_id),
            share_of_dept: 0,
        });
    }

    const list = Array.from(grouped.values()).map((g) => {
        g.entities.sort((a, b) => b.employees_count - a.employees_count);
        const denom = Math.max(1, g.total_employees);
        g.entities.forEach((e) => {
            e.share_of_dept = Math.round((e.employees_count / denom) * 100);
        });
        return g;
    });

    list.sort(
        (a, b) =>
            b.total_employees - a.total_employees ||
            a.department_name.localeCompare(b.department_name),
    );
    return list;
});

const filteredUnified = computed(() => {
    const q = search.value.trim().toLowerCase();
    if (!q) return allUnifiedGroups.value;
    return allUnifiedGroups.value.filter((g) => {
        const entityCodes = g.entities.map((e) => e.legal_entity_code).join(" ");
        return `${g.department_name} ${g.department_code} ${entityCodes}`
            .toLowerCase()
            .includes(q);
    });
});

const filteredSplit = computed(() => {
    const q = search.value.trim().toLowerCase();
    if (!q) return scopedRawRows.value;
    return scopedRawRows.value.filter((d) =>
        `${d.department_name} ${d.department_code} ${d.legal_entity_code}`
            .toLowerCase()
            .includes(q),
    );
});

const effectiveMode = computed<"unified" | "entity_split">(() =>
    props.selectedEntityId !== null ? "entity_split" : viewMode.value,
);

const activeTotalItems = computed(() =>
    effectiveMode.value === "unified"
        ? filteredUnified.value.length
        : filteredSplit.value.length,
);

const maxUnifiedHeadcount = computed(() =>
    Math.max(1, ...filteredUnified.value.map((g) => g.total_employees)),
);

const maxSplitHeadcount = computed(() =>
    Math.max(1, ...filteredSplit.value.map((d) => d.employees_count)),
);

const totalPages = computed(() =>
    Math.max(1, Math.ceil(activeTotalItems.value / pageSize.value)),
);

const pagedUnified = computed(() => {
    const safe = Math.min(Math.max(1, page.value), totalPages.value);
    const start = (safe - 1) * pageSize.value;
    return filteredUnified.value.slice(start, start + pageSize.value);
});

const pagedSplit = computed(() => {
    const safe = Math.min(Math.max(1, page.value), totalPages.value);
    const start = (safe - 1) * pageSize.value;
    return filteredSplit.value.slice(start, start + pageSize.value);
});

const rangeStart = computed(() =>
    activeTotalItems.value === 0 ? 0 : (page.value - 1) * pageSize.value + 1,
);
const rangeEnd = computed(() =>
    Math.min(activeTotalItems.value, page.value * pageSize.value),
);

const topUnit = computed(() => {
    if (effectiveMode.value === "unified") {
        const first = allUnifiedGroups.value[0];
        if (!first) return null;
        return {
            name: first.department_name,
            count: first.total_employees,
            pct:
                Math.round(
                    (first.total_employees / Math.max(1, totalHeadcount.value)) *
                        1000,
                ) / 10,
        };
    }
    const first = scopedRawRows.value[0];
    if (!first) return null;
    return {
        name: `${first.department_name} (${first.legal_entity_code})`,
        count: first.employees_count,
        pct:
            Math.round(
                (first.employees_count / Math.max(1, totalHeadcount.value)) *
                    1000,
            ) / 10,
    };
});

const pctOfTotal = (count: number): string =>
    (Math.round((count / Math.max(1, totalHeadcount.value)) * 1000) / 10).toFixed(
        1,
    );

const buildDirectoryHref = (
    deptId: number | null | undefined,
    entityId: number,
): string => {
    const params = new URLSearchParams();
    if (deptId) params.set("department_id", String(deptId));
    if (entityId) params.set("legal_entity_id", String(entityId));
    const qs = params.toString();
    return qs ? `/employees?${qs}` : "/employees";
};
</script>

<template>
    <div class="space-y-3.5 text-xs">
        <!-- Compact Executive Summary Strip (Always displays true distinct active department count) -->
        <div class="grid grid-cols-1 sm:grid-cols-3 gap-2.5">
            <div
                class="rounded-xl border border-slate-200/90 bg-gradient-to-br from-slate-50 to-white px-3 py-2.5"
            >
                <p
                    class="text-[10px] font-semibold uppercase tracking-wider text-slate-500"
                >
                    Active Departments
                </p>
                <div class="flex items-baseline gap-1.5 mt-0.5">
                    <span
                        class="text-lg font-extrabold font-mono text-slate-900"
                    >
                        {{ allUnifiedGroups.length }}
                    </span>
                    <span class="text-[11px] text-slate-500">
                        {{
                            selectedEntityId !== null
                                ? "active in entity"
                                : effectiveMode === "entity_split"
                                  ? `shared (${scopedRawRows.length} entity teams)`
                                  : `shared across ${legalEntities.length} entities`
                        }}
                    </span>
                </div>
            </div>

            <div
                class="rounded-xl border border-slate-200/90 bg-gradient-to-br from-slate-50 to-white px-3 py-2.5"
            >
                <p
                    class="text-[10px] font-semibold uppercase tracking-wider text-slate-500"
                >
                    Allocated Workforce
                </p>
                <div class="flex items-baseline gap-1.5 mt-0.5">
                    <span
                        class="text-lg font-extrabold font-mono text-slate-900"
                    >
                        {{ totalHeadcount }}
                    </span>
                    <span class="text-[11px] text-slate-500">
                        across {{ selectedEntityId ? 1 : legalEntities.length }}
                        {{
                            (selectedEntityId ? 1 : legalEntities.length) === 1
                                ? "entity"
                                : "entities"
                        }}
                    </span>
                </div>
            </div>

            <div
                class="rounded-xl border border-slate-200/90 bg-gradient-to-br from-slate-50 to-white px-3 py-2.5 min-w-0"
            >
                <p
                    class="text-[10px] font-semibold uppercase tracking-wider text-slate-500"
                >
                    Largest Unit
                </p>
                <p
                    v-if="topUnit"
                    class="text-xs font-bold text-slate-900 truncate mt-1"
                    :title="topUnit.name"
                >
                    {{ topUnit.name }}
                </p>
                <p v-if="topUnit" class="text-[11px] font-mono text-slate-500">
                    {{ topUnit.count }} emp · {{ topUnit.pct }}%
                </p>
                <p v-else class="text-xs text-slate-400 mt-1">—</p>
            </div>
        </div>

        <!-- View Mode Toggle, Entity Color Legend & Search -->
        <div class="flex flex-wrap items-center justify-between gap-2">
            <div class="flex flex-wrap items-center gap-2">
                <div
                    v-if="selectedEntityId === null"
                    class="inline-flex rounded-lg border border-slate-200 bg-slate-100 p-0.5 text-[11px]"
                >
                    <button
                        type="button"
                        class="px-2.5 py-1 rounded-md font-semibold transition"
                        :class="
                            viewMode === 'unified'
                                ? 'bg-white text-slate-900 shadow-xs'
                                : 'text-slate-600 hover:text-slate-900'
                        "
                        @click="
                            viewMode = 'unified';
                            page = 1;
                        "
                    >
                        Departments ({{ allUnifiedGroups.length }})
                    </button>
                    <button
                        type="button"
                        class="px-2.5 py-1 rounded-md font-semibold transition"
                        :class="
                            viewMode === 'entity_split'
                                ? 'bg-white text-slate-900 shadow-xs'
                                : 'text-slate-600 hover:text-slate-900'
                        "
                        @click="
                            viewMode = 'entity_split';
                            page = 1;
                        "
                    >
                        Entity Teams ({{ scopedRawRows.length }})
                    </button>
                </div>

                <!-- Color Key for Entities when in Unified Stacked Mode -->
                <div
                    v-if="
                        effectiveMode === 'unified' && legalEntities.length > 1
                    "
                    class="flex flex-wrap items-center gap-2 text-[11px] text-slate-600"
                >
                    <span
                        v-for="le in legalEntities"
                        :key="le.id"
                        class="inline-flex items-center gap-1 font-mono"
                    >
                        <span
                            class="w-2.5 h-2.5 rounded-full shrink-0"
                            :style="{ backgroundColor: entityColor(le.id) }"
                        />
                        {{ le.code }}
                    </span>
                </div>
            </div>

            <div class="relative w-52">
                <Search
                    class="w-3.5 h-3.5 text-slate-400 absolute left-2.5 top-2.5"
                />
                <Input
                    v-model="search"
                    placeholder="Filter department or entity..."
                    class="h-8 pl-8 text-xs"
                    @input="page = 1"
                />
            </div>
        </div>

        <!-- Empty State -->
        <div
            v-if="activeTotalItems === 0"
            class="p-6 text-center text-slate-500 border rounded-xl bg-slate-50"
        >
            No departments match the current filter.
        </div>

        <!-- VIEW A: Unified Shared Departments with Stacked Multi-Entity Progress Bars -->
        <div v-else-if="effectiveMode === 'unified'" class="space-y-2.5">
            <div
                v-for="(grp, idx) in pagedUnified"
                :key="grp.key"
                class="rounded-xl border border-slate-200/90 bg-white p-3 hover:border-slate-300 hover:shadow-xs transition space-y-2"
            >
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <div class="flex items-center gap-2 min-w-0">
                        <span
                            class="w-6 h-6 rounded-md bg-slate-100 border border-slate-200 text-[10px] font-mono font-bold text-slate-600 flex items-center justify-center shrink-0"
                        >
                            #{{ (page - 1) * pageSize + idx + 1 }}
                        </span>
                        <div class="min-w-0">
                            <div class="flex items-center gap-1.5">
                                <span
                                    class="font-bold text-sm text-slate-900 truncate"
                                >
                                    {{ grp.department_name }}
                                </span>
                                <Badge
                                    variant="outline"
                                    class="font-mono text-[10px] bg-slate-50 shrink-0"
                                >
                                    {{ grp.department_code }}
                                </Badge>
                            </div>
                        </div>
                    </div>

                    <div class="flex items-center gap-2 shrink-0 font-mono">
                        <span class="text-sm font-extrabold text-slate-900">
                            {{ grp.total_employees }}
                        </span>
                        <span
                            class="rounded-full bg-slate-100 px-2 py-0.5 text-[10px] font-semibold text-slate-700"
                        >
                            {{ pctOfTotal(grp.total_employees) }}%
                        </span>
                    </div>
                </div>

                <!-- Stacked Proportional Entity Bar -->
                <div
                    class="h-2.5 w-full rounded-full bg-slate-100 overflow-hidden flex"
                >
                    <div
                        class="h-full flex overflow-hidden rounded-full transition-all duration-500"
                        :style="{
                            width: `${Math.max(6, Math.round((grp.total_employees / maxUnifiedHeadcount) * 100))}%`,
                        }"
                    >
                        <div
                            v-for="seg in grp.entities"
                            :key="seg.legal_entity_id"
                            class="h-full first:rounded-l-full last:rounded-r-full border-r border-white/40 last:border-r-0 transition-all"
                            :style="{
                                width: `${Math.max(8, seg.share_of_dept)}%`,
                                backgroundColor: seg.color,
                            }"
                            :title="`${seg.legal_entity_code}: ${seg.employees_count} emp (${seg.share_of_dept}% of ${grp.department_name})`"
                        />
                    </div>
                </div>

                <!-- Clickable Per-Entity Drill-Down Pills -->
                <div class="flex flex-wrap items-center justify-between gap-1.5">
                    <div class="flex flex-wrap items-center gap-1.5">
                        <Link
                            v-for="seg in grp.entities"
                            :key="seg.legal_entity_id"
                            :href="
                                buildDirectoryHref(
                                    seg.department_id,
                                    seg.legal_entity_id,
                                )
                            "
                            class="inline-flex items-center gap-1.5 rounded-md border border-slate-200 bg-slate-50/80 hover:bg-slate-100 hover:border-slate-300 px-2 py-0.5 text-[11px] transition"
                            :title="`View ${seg.legal_entity_code} ${grp.department_name} team`"
                        >
                            <span
                                class="w-2 h-2 rounded-full shrink-0"
                                :style="{ backgroundColor: seg.color }"
                            />
                            <span class="font-mono font-semibold text-slate-700">
                                {{ seg.legal_entity_code }}
                            </span>
                            <span class="font-mono font-bold text-slate-900">
                                {{ seg.employees_count }}
                            </span>
                            <span class="text-[10px] text-slate-400">
                                ({{ seg.share_of_dept }}%)
                            </span>
                        </Link>
                    </div>
                    <span class="text-[10px] text-slate-400">
                        Click entity chip to view team →
                    </span>
                </div>
            </div>
        </div>

        <!-- VIEW B: Clean 2-Column Entity Team Breakdown Grid -->
        <div v-else class="grid grid-cols-1 md:grid-cols-2 gap-2.5">
            <Link
                v-for="dept in pagedSplit"
                :key="dept.key"
                :href="
                    buildDirectoryHref(dept.department_id, dept.legal_entity_id)
                "
                class="group rounded-xl border border-slate-200/90 bg-white p-3 hover:border-slate-400 hover:shadow-xs transition flex flex-col justify-between gap-2"
            >
                <div class="flex items-start justify-between gap-2">
                    <div class="min-w-0">
                        <div class="flex items-center gap-1.5">
                            <span
                                class="w-2.5 h-2.5 rounded-full shrink-0"
                                :style="{
                                    backgroundColor: entityColor(
                                        dept.legal_entity_id,
                                    ),
                                }"
                            />
                            <span
                                class="font-bold text-xs text-slate-900 group-hover:text-blue-700 truncate"
                            >
                                {{ dept.department_name }}
                            </span>
                        </div>
                        <div class="flex items-center gap-1.5 mt-1">
                            <Badge
                                variant="outline"
                                class="font-mono text-[10px] bg-slate-50"
                            >
                                {{ dept.legal_entity_code }}
                            </Badge>
                            <span class="font-mono text-[10px] text-slate-400">
                                {{ dept.department_code }}
                            </span>
                        </div>
                    </div>

                    <div class="text-right font-mono shrink-0">
                        <p
                            class="text-base font-extrabold text-slate-900 leading-none"
                        >
                            {{ dept.employees_count }}
                        </p>
                        <p class="text-[10px] text-slate-500 mt-0.5">
                            {{ pctOfTotal(dept.employees_count) }}%
                        </p>
                    </div>
                </div>

                <div
                    class="h-2 w-full rounded-full bg-slate-100 overflow-hidden"
                >
                    <div
                        class="h-full rounded-full transition-all duration-500"
                        :style="{
                            width: `${Math.max(5, Math.round((dept.employees_count / maxSplitHeadcount) * 100))}%`,
                            background: `linear-gradient(90deg, ${entityColor(dept.legal_entity_id)}, ${chartSecondary})`,
                        }"
                    />
                </div>
            </Link>
        </div>

        <!-- Pagination Footer -->
        <div
            v-if="activeTotalItems > 0"
            class="flex flex-wrap items-center justify-between gap-2 pt-2 border-t text-slate-600"
        >
            <span>
                Showing <strong>{{ rangeStart }}–{{ rangeEnd }}</strong> of
                <strong>{{ activeTotalItems }}</strong>
                {{
                    effectiveMode === "unified" || selectedEntityId !== null
                        ? "departments"
                        : "entity teams"
                }}
                · Page <strong>{{ page }}</strong> of
                <strong>{{ totalPages }}</strong>
            </span>
            <div class="flex items-center gap-1.5">
                <select
                    v-model.number="pageSize"
                    class="h-7 rounded border border-slate-300 px-1.5 text-xs bg-white"
                    @change="page = 1"
                >
                    <option :value="5">5 / page</option>
                    <option :value="6">6 / page</option>
                    <option :value="8">8 / page</option>
                    <option :value="10">10 / page</option>
                    <option :value="15">15 / page</option>
                    <option :value="25">25 / page</option>
                </select>
                <Button
                    size="sm"
                    variant="outline"
                    class="h-7 px-2.5 text-xs"
                    :disabled="page <= 1"
                    @click="page--"
                >
                    Prev
                </Button>
                <Button
                    size="sm"
                    variant="outline"
                    class="h-7 px-2.5 text-xs"
                    :disabled="page >= totalPages"
                    @click="page++"
                >
                    Next
                </Button>
            </div>
        </div>
    </div>
</template>
