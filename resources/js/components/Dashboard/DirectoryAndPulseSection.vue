<script setup lang="ts">
import { computed, ref, watch } from "vue";
import { Link } from "@inertiajs/vue3";
import { Building2, Search, Users } from "@lucide/vue";
import { useDateTimeFormat } from "@/composables/useDateTimeFormat";
import { Button } from "@/components/ui/button";
import { Input } from "@/components/ui/input";
import { Badge } from "@/components/ui/badge";
import {
    Card,
    CardContent,
    CardDescription,
    CardHeader,
    CardTitle,
} from "@/components/ui/card";

export interface RecentHireItem {
    id: number;
    uuid: string;
    employee_number: string;
    full_name: string;
    hire_date: string | null;
    legal_entity_id: number;
    legal_entity_code: string;
    country_name: string;
    department_name: string;
    position_title: string;
    status_name: string;
}

export interface AnnouncementItem {
    id: number;
    uuid: string;
    legal_entity_id: number | null;
    legal_entity_code: string;
    title: string;
    body: string;
    priority: string;
    published_at: string | null;
}

const props = defineProps<{
    showRecentHires: boolean;
    showEntitiesAndBulletins: boolean;
    defaultPerPage: number;
    selectedEntityId: number | null;
    texts?: {
        recent_hires_title?: string;
        entities_card_title?: string;
    };
    recentHires: RecentHireItem[];
    announcements: AnnouncementItem[];
    legalEntities: Array<{
        id: number;
        uuid: string;
        code: string;
        legal_name: string;
        timezone: string;
        status: string;
        country_name: string;
        country_iso2: string;
        currency_code: string;
        currency_symbol: string;
        employees_count?: number;
        branches_count?: number;
        departments_count?: number;
    }>;
}>();

const emit = defineEmits<{
    (e: "selectEntity", entityId: number | null): void;
}>();

const { formatDate } = useDateTimeFormat();

const initialsFor = (name: string): string => {
    const parts = String(name || "")
        .trim()
        .split(/\s+/)
        .filter(Boolean);
    if (parts.length === 0) return "E";
    if (parts.length === 1) return parts[0].slice(0, 2).toUpperCase();
    return (parts[0][0] + parts[parts.length - 1][0]).toUpperCase();
};

const hireSearch = ref("");
const hirePage = ref(1);
const hirePageSize = ref(Math.max(4, props.defaultPerPage || 6));

const filteredHires = computed(() => {
    const scoped =
        props.selectedEntityId !== null
            ? props.recentHires.filter(
                  (h) => h.legal_entity_id === props.selectedEntityId,
              )
            : props.recentHires;
    const q = hireSearch.value.trim().toLowerCase();
    return q
        ? scoped.filter((h) =>
              `${h.full_name} ${h.employee_number} ${h.department_name} ${h.position_title} ${h.legal_entity_code}`
                  .toLowerCase()
                  .includes(q),
          )
        : scoped;
});

const hireTotalPages = computed(() =>
    Math.max(1, Math.ceil(filteredHires.value.length / hirePageSize.value)),
);
const pagedHires = computed(() => {
    const safe = Math.min(Math.max(1, hirePage.value), hireTotalPages.value);
    const start = (safe - 1) * hirePageSize.value;
    return filteredHires.value.slice(start, start + hirePageSize.value);
});
const hireRangeStart = computed(() =>
    filteredHires.value.length === 0
        ? 0
        : (hirePage.value - 1) * hirePageSize.value + 1,
);
const hireRangeEnd = computed(() =>
    Math.min(filteredHires.value.length, hirePage.value * hirePageSize.value),
);

const rightTab = ref<"entities" | "announcements">("entities");
const entitySearch = ref("");
const entityPage = ref(1);
const entityPageSize = ref(Math.max(4, props.defaultPerPage || 6));

const filteredEntities = computed(() => {
    const q = entitySearch.value.trim().toLowerCase();
    return q
        ? props.legalEntities.filter((e) =>
              `${e.code} ${e.legal_name} ${e.country_name} ${e.currency_code} ${e.timezone}`
                  .toLowerCase()
                  .includes(q),
          )
        : props.legalEntities;
});
const entityTotalPages = computed(() =>
    Math.max(
        1,
        Math.ceil(filteredEntities.value.length / entityPageSize.value),
    ),
);
const pagedEntities = computed(() => {
    const safe = Math.min(
        Math.max(1, entityPage.value),
        entityTotalPages.value,
    );
    const start = (safe - 1) * entityPageSize.value;
    return filteredEntities.value.slice(start, start + entityPageSize.value);
});

const bulletinPage = ref(1);
const bulletinPageSize = ref(Math.max(4, props.defaultPerPage || 6));
const filteredBulletins = computed(() => {
    return props.selectedEntityId !== null
        ? props.announcements.filter(
              (a) =>
                  a.legal_entity_id === null ||
                  a.legal_entity_id === props.selectedEntityId,
          )
        : props.announcements;
});
const bulletinTotalPages = computed(() =>
    Math.max(
        1,
        Math.ceil(filteredBulletins.value.length / bulletinPageSize.value),
    ),
);
const pagedBulletins = computed(() => {
    const safe = Math.min(
        Math.max(1, bulletinPage.value),
        bulletinTotalPages.value,
    );
    const start = (safe - 1) * bulletinPageSize.value;
    return filteredBulletins.value.slice(start, start + bulletinPageSize.value);
});

watch(
    () => props.selectedEntityId,
    () => {
        hirePage.value = 1;
        bulletinPage.value = 1;
    },
);
</script>

<template>
    <div
        v-if="showRecentHires || showEntitiesAndBulletins"
        class="grid grid-cols-1 xl:grid-cols-12 gap-6 items-start"
    >
        <!-- Left: Paginated Recent Hires & Workforce Additions -->
        <Card
            v-if="showRecentHires"
            :class="
                showEntitiesAndBulletins ? 'xl:col-span-6' : 'xl:col-span-12'
            "
        >
            <CardHeader class="pb-3">
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <div>
                        <CardTitle class="text-base flex items-center gap-2">
                            <Users class="w-4 h-4 text-blue-700" />
                            {{
                                texts?.recent_hires_title ||
                                "Recent Hires & Workforce Directory"
                            }}
                            ({{ filteredHires.length }})
                        </CardTitle>
                        <CardDescription class="text-xs">
                            Click any employee to open their full 360° profile.
                        </CardDescription>
                    </div>
                    <div class="relative w-52">
                        <Search
                            class="w-3.5 h-3.5 text-slate-400 absolute left-2.5 top-2.5"
                        />
                        <Input
                            v-model="hireSearch"
                            placeholder="Search name, ID, dept..."
                            class="h-8 pl-8 text-xs"
                            @input="hirePage = 1"
                        />
                    </div>
                </div>
            </CardHeader>

            <CardContent class="space-y-2.5 text-xs">
                <div
                    v-if="pagedHires.length === 0"
                    class="p-5 text-center text-slate-500 border rounded-lg bg-slate-50"
                >
                    No employee records match this filter.
                </div>

                <div
                    v-for="emp in pagedHires"
                    :key="emp.id"
                    class="flex items-center justify-between gap-3 rounded-lg border border-slate-200 bg-slate-50/70 px-3 py-2 hover:bg-white hover:border-slate-300 transition"
                >
                    <div class="flex items-center gap-2.5 min-w-0">
                        <div
                            class="w-9 h-9 rounded-full bg-slate-900 text-white font-bold text-[11px] flex items-center justify-center shrink-0"
                        >
                            {{ initialsFor(emp.full_name) }}
                        </div>
                        <div class="min-w-0">
                            <div class="flex items-center gap-1.5">
                                <Link
                                    :href="`/employees/${emp.uuid}`"
                                    class="font-semibold text-slate-900 hover:text-blue-700 hover:underline truncate"
                                >
                                    {{ emp.full_name }}
                                </Link>
                                <span
                                    class="font-mono text-[10px] text-slate-500 shrink-0"
                                >
                                    ({{ emp.employee_number }})
                                </span>
                            </div>
                            <p class="text-[11px] text-slate-500 truncate">
                                {{ emp.position_title }} ·
                                {{ emp.department_name }}
                            </p>
                        </div>
                    </div>

                    <div class="text-right shrink-0 space-y-0.5">
                        <Badge
                            variant="outline"
                            class="font-mono text-[10px] bg-white"
                        >
                            {{ emp.legal_entity_code }}
                        </Badge>
                        <p
                            v-if="emp.hire_date"
                            class="text-[10px] font-mono text-slate-500"
                        >
                            {{ formatDate(emp.hire_date) }}
                        </p>
                    </div>
                </div>

                <div
                    v-if="filteredHires.length > 0"
                    class="flex flex-wrap items-center justify-between gap-2 pt-2 border-t text-slate-600"
                >
                    <span>
                        Showing
                        <strong>{{ hireRangeStart }}–{{ hireRangeEnd }}</strong>
                        of <strong>{{ filteredHires.length }}</strong> · Page
                        <strong>{{ hirePage }}</strong> of
                        <strong>{{ hireTotalPages }}</strong>
                    </span>
                    <div class="flex items-center gap-1.5">
                        <select
                            v-model.number="hirePageSize"
                            class="h-7 rounded border border-slate-300 px-1.5 text-xs bg-white"
                            @change="hirePage = 1"
                        >
                            <option :value="5">5 / page</option>
                            <option :value="6">6 / page</option>
                            <option :value="10">10 / page</option>
                            <option :value="15">15 / page</option>
                        </select>
                        <Button
                            size="sm"
                            variant="outline"
                            class="h-7 px-2.5 text-xs"
                            :disabled="hirePage <= 1"
                            @click="hirePage--"
                        >
                            Prev
                        </Button>
                        <Button
                            size="sm"
                            variant="outline"
                            class="h-7 px-2.5 text-xs"
                            :disabled="hirePage >= hireTotalPages"
                            @click="hirePage++"
                        >
                            Next
                        </Button>
                    </div>
                </div>
            </CardContent>
        </Card>

        <!-- Right: Paginated Legal Entities in Scope & Corporate Bulletins -->
        <Card
            v-if="showEntitiesAndBulletins"
            :class="showRecentHires ? 'xl:col-span-6' : 'xl:col-span-12'"
        >
            <CardHeader class="pb-3 space-y-2.5">
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <div>
                        <CardTitle class="text-base flex items-center gap-2">
                            <Building2 class="w-4 h-4 text-emerald-700" />
                            {{
                                texts?.entities_card_title ||
                                "Registered Legal Entities & Bulletins"
                            }}
                        </CardTitle>
                        <CardDescription class="text-xs">
                            Isolated payroll, currency, timezone, and statutory
                            jurisdictions.
                        </CardDescription>
                    </div>

                    <div
                        class="inline-flex rounded-lg border border-slate-200 bg-slate-100 p-0.5 text-xs"
                    >
                        <button
                            type="button"
                            class="px-2.5 py-1 rounded-md font-medium transition"
                            :class="
                                rightTab === 'entities'
                                    ? 'bg-white text-slate-900 shadow-xs'
                                    : 'text-slate-600'
                            "
                            @click="rightTab = 'entities'"
                        >
                            Legal Entities ({{ legalEntities.length }})
                        </button>
                        <button
                            type="button"
                            class="px-2.5 py-1 rounded-md font-medium transition"
                            :class="
                                rightTab === 'announcements'
                                    ? 'bg-white text-slate-900 shadow-xs'
                                    : 'text-slate-600'
                            "
                            @click="rightTab = 'announcements'"
                        >
                            Announcements ({{ filteredBulletins.length }})
                        </button>
                    </div>
                </div>
            </CardHeader>

            <CardContent class="space-y-3 text-xs">
                <div v-if="rightTab === 'entities'" class="space-y-3">
                    <div v-if="legalEntities.length > 3" class="flex justify-end">
                        <Input
                            v-model="entitySearch"
                            placeholder="Filter legal entities..."
                            class="h-8 w-52 text-xs"
                            @input="entityPage = 1"
                        />
                    </div>

                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                        <div
                            v-for="entity in pagedEntities"
                            :key="entity.id"
                            class="p-3.5 rounded-xl border bg-white hover:border-emerald-500 transition flex flex-col justify-between gap-2.5"
                            :class="
                                selectedEntityId === entity.id
                                    ? 'border-rose-600 ring-1 ring-rose-600/20'
                                    : 'border-slate-200'
                            "
                        >
                            <div>
                                <div
                                    class="flex items-center justify-between mb-2"
                                >
                                    <Badge
                                        variant="outline"
                                        class="font-mono text-[10px]"
                                    >
                                        {{ entity.code }}
                                    </Badge>
                                    <Badge class="text-[10px]">
                                        {{ entity.currency_code }} ({{
                                            entity.currency_symbol
                                        }})
                                    </Badge>
                                </div>
                                <Link
                                    :href="`/organization/legal-entities/${entity.uuid}`"
                                    class="font-bold text-sm text-slate-900 hover:text-emerald-700 hover:underline block"
                                >
                                    {{ entity.legal_name }}
                                </Link>
                                <p class="text-[11px] text-slate-500 mt-0.5">
                                    {{ entity.country_name }} ·
                                    {{ entity.timezone }}
                                </p>
                            </div>

                            <div
                                class="flex items-center justify-between pt-2 border-t text-[11px] text-slate-600"
                            >
                                <span>
                                    <strong>{{
                                        entity.employees_count ?? 0
                                    }}</strong>
                                    Emp ·
                                    <strong>{{
                                        entity.branches_count ?? 0
                                    }}</strong>
                                    Br
                                </span>
                                <div class="flex items-center gap-2">
                                    <button
                                        type="button"
                                        class="text-rose-800 font-semibold hover:underline"
                                        @click="
                                            emit(
                                                'selectEntity',
                                                selectedEntityId === entity.id
                                                    ? null
                                                    : entity.id,
                                            )
                                        "
                                    >
                                        {{
                                            selectedEntityId === entity.id
                                                ? "Clear Filter"
                                                : "Filter"
                                        }}
                                    </button>
                                    <Link
                                        :href="`/organization/legal-entities/${entity.uuid}`"
                                        class="text-blue-700 font-semibold hover:underline"
                                    >
                                        Open →
                                    </Link>
                                </div>
                            </div>
                        </div>
                    </div>

                    <div
                        v-if="filteredEntities.length > 0"
                        class="flex items-center justify-between pt-2 border-t text-slate-600"
                    >
                        <span>
                            Page <strong>{{ entityPage }}</strong> of
                            <strong>{{ entityTotalPages }}</strong> ({{
                                filteredEntities.length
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

                <div v-else class="space-y-2.5">
                    <div
                        v-if="pagedBulletins.length === 0"
                        class="p-5 text-center text-slate-500 border rounded-lg bg-slate-50"
                    >
                        No corporate announcements published yet.
                    </div>

                    <div
                        v-for="b in pagedBulletins"
                        :key="b.uuid"
                        class="p-3 rounded-lg border bg-slate-50/70 space-y-1"
                    >
                        <div class="flex items-center justify-between gap-2">
                            <span class="font-semibold text-slate-900">
                                {{ b.title }}
                            </span>
                            <Badge
                                :variant="
                                    b.priority === 'urgent'
                                        ? 'destructive'
                                        : 'secondary'
                                "
                                class="text-[10px]"
                            >
                                {{ b.legal_entity_code }} · {{ b.priority }}
                            </Badge>
                        </div>
                        <p class="text-slate-600 line-clamp-2">{{ b.body }}</p>
                    </div>

                    <div
                        v-if="filteredBulletins.length > 0"
                        class="flex items-center justify-between pt-2 border-t text-slate-600"
                    >
                        <span>
                            Page <strong>{{ bulletinPage }}</strong> of
                            <strong>{{ bulletinTotalPages }}</strong> ({{
                                filteredBulletins.length
                            }}
                            bulletins)
                        </span>
                        <div class="flex items-center gap-1.5">
                            <Button
                                size="sm"
                                variant="outline"
                                class="h-7 px-2.5 text-xs"
                                :disabled="bulletinPage <= 1"
                                @click="bulletinPage--"
                            >
                                Prev
                            </Button>
                            <Button
                                size="sm"
                                variant="outline"
                                class="h-7 px-2.5 text-xs"
                                :disabled="bulletinPage >= bulletinTotalPages"
                                @click="bulletinPage++"
                            >
                                Next
                            </Button>
                        </div>
                    </div>
                </div>
            </CardContent>
        </Card>
    </div>
</template>
