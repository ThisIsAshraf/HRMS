<script setup lang="ts">
import { computed, ref, watch } from "vue";
import { usePage } from "@inertiajs/vue3";
import { Button } from "@/components/ui/button";
import { Input } from "@/components/ui/input";
import { Badge } from "@/components/ui/badge";
import { Card, CardContent, CardHeader, CardTitle } from "@/components/ui/card";

const props = defineProps<{
    mode: "departments" | "countries" | "titles" | "gender";
    countrySummary: Array<{
        country_iso2: string;
        country_name: string;
        headcount: number;
        entity_count: number;
    }>;
    headcountByCountry: Array<{
        country_name: string;
        entity_id?: number;
        entity_code: string;
        legal_name?: string;
        headcount: number;
    }>;
    departmentBreakdown: Array<{
        department_code?: string;
        department_name: string;
        staff_count: number;
    }>;
    jobTitleBreakdown: Array<{
        job_title: string;
        staff_count: number;
    }>;
    demographics: Array<{
        gender_code?: string;
        gender: string;
        total: number;
    }>;
    perPage?: number;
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

const page = usePage();
const defaultPerPage = computed(() => {
    const shared = Number(
        (page.props as Record<string, any>)?.siteSettings?.pagination_per_page ||
            0,
    );
    return props.perPage || (shared > 0 ? shared : 15);
});

const search = ref("");
const currentPage = ref(1);
const pageSize = ref<number>(defaultPerPage.value);
const countryView = ref<"country" | "entity">("country");

watch(
    () => props.mode,
    () => {
        search.value = "";
        currentPage.value = 1;
    },
);

watch(defaultPerPage, (val) => {
    if (val > 0) pageSize.value = val;
});

const activeRows = computed<Array<Record<string, any>>>(() => {
    const q = search.value.trim().toLowerCase();
    let base: Array<Record<string, any>> = [];

    if (props.mode === "departments") {
        base = props.departmentBreakdown ?? [];
    } else if (props.mode === "countries") {
        base =
            countryView.value === "country"
                ? (props.countrySummary ?? [])
                : (props.headcountByCountry ?? []);
    } else if (props.mode === "titles") {
        base = props.jobTitleBreakdown ?? [];
    } else {
        base = props.demographics ?? [];
    }

    if (!q) return base;
    return base.filter((row) =>
        Object.values(row)
            .map((v) => String(v ?? "").toLowerCase())
            .join(" ")
            .includes(q),
    );
});

const grandTotal = computed(() =>
    activeRows.value.reduce(
        (sum, r) =>
            sum +
            Number(r.staff_count ?? r.headcount ?? r.total ?? 0),
        0,
    ),
);

const totalPages = computed(() =>
    Math.max(1, Math.ceil(activeRows.value.length / pageSize.value)),
);

const pagedRows = computed(() => {
    const safe = Math.min(Math.max(1, currentPage.value), totalPages.value);
    const start = (safe - 1) * pageSize.value;
    return activeRows.value.slice(start, start + pageSize.value);
});

const rangeStart = computed(() =>
    activeRows.value.length === 0
        ? 0
        : (currentPage.value - 1) * pageSize.value + 1,
);
const rangeEnd = computed(() =>
    Math.min(activeRows.value.length, currentPage.value * pageSize.value),
);

const pctOfTotal = (count: number): string => {
    if (grandTotal.value <= 0) return "0%";
    return `${Math.round((count / grandTotal.value) * 1000) / 10}%`;
};
</script>

<template>
    <Card>
        <CardHeader class="pb-3">
            <div class="flex flex-wrap items-center justify-between gap-3">
                <div class="flex flex-wrap items-center gap-2">
                    <CardTitle class="text-base">
                        <template v-if="mode === 'departments'">
                            Department-Wise Headcount ({{ activeRows.length }})
                        </template>
                        <template v-else-if="mode === 'countries'">
                            {{
                                countryView === "country"
                                    ? `Country-Wise Headcount (${activeRows.length})`
                                    : `Legal Entity Headcount (${activeRows.length})`
                            }}
                        </template>
                        <template v-else-if="mode === 'titles'">
                            Job Title / Role-Wise Headcount ({{ activeRows.length }})
                        </template>
                        <template v-else>
                            Gender-Wise Headcount ({{ activeRows.length }})
                        </template>
                    </CardTitle>
                    <Badge variant="secondary">{{ grandTotal }} employees</Badge>
                </div>

                <div class="flex flex-wrap items-center gap-2">
                    <div
                        v-if="mode === 'countries'"
                        class="inline-flex rounded-md border border-slate-300 bg-slate-50 p-0.5 text-xs"
                    >
                        <button
                            type="button"
                            class="px-2.5 py-1 rounded font-medium transition"
                            :class="
                                countryView === 'country'
                                    ? 'bg-slate-900 text-white'
                                    : 'text-slate-700 hover:bg-white'
                            "
                            @click="
                                countryView = 'country';
                                currentPage = 1;
                            "
                        >
                            By Country ({{ countrySummary.length }})
                        </button>
                        <button
                            type="button"
                            class="px-2.5 py-1 rounded font-medium transition"
                            :class="
                                countryView === 'entity'
                                    ? 'bg-slate-900 text-white'
                                    : 'text-slate-700 hover:bg-white'
                            "
                            @click="
                                countryView = 'entity';
                                currentPage = 1;
                            "
                        >
                            By Legal Entity ({{ headcountByCountry.length }})
                        </button>
                    </div>

                    <Input
                        v-model="search"
                        placeholder="Search breakdown..."
                        class="w-48 h-8 text-xs"
                        @input="currentPage = 1"
                    />
                </div>
            </div>
        </CardHeader>

        <CardContent class="space-y-3 overflow-x-auto text-xs">
            <table class="w-full text-left border-collapse">
                <thead class="border-b bg-slate-50 text-slate-600 uppercase text-[11px]">
                    <tr v-if="mode === 'departments'">
                        <th class="p-2.5">Code</th>
                        <th class="p-2.5">Department</th>
                        <th class="p-2.5 text-right">Employees</th>
                        <th class="p-2.5 text-right">Share</th>
                        <th class="p-2.5 text-right">Action</th>
                    </tr>
                    <tr v-else-if="mode === 'countries' && countryView === 'country'">
                        <th class="p-2.5">ISO</th>
                        <th class="p-2.5">Country</th>
                        <th class="p-2.5 text-right">Legal Entities</th>
                        <th class="p-2.5 text-right">Total Employees</th>
                        <th class="p-2.5 text-right">Share</th>
                        <th class="p-2.5 text-right">Action</th>
                    </tr>
                    <tr v-else-if="mode === 'countries'">
                        <th class="p-2.5">Entity Code</th>
                        <th class="p-2.5">Country</th>
                        <th class="p-2.5">Legal Entity Name</th>
                        <th class="p-2.5 text-right">Employees</th>
                        <th class="p-2.5 text-right">Share</th>
                        <th class="p-2.5 text-right">Action</th>
                    </tr>
                    <tr v-else-if="mode === 'titles'">
                        <th class="p-2.5">Job Title / Role</th>
                        <th class="p-2.5 text-right">Employees</th>
                        <th class="p-2.5 text-right">Share</th>
                        <th class="p-2.5 text-right">Action</th>
                    </tr>
                    <tr v-else>
                        <th class="p-2.5">Gender</th>
                        <th class="p-2.5 text-right">Employees</th>
                        <th class="p-2.5 text-right">Share</th>
                        <th class="p-2.5 text-right">Action</th>
                    </tr>
                </thead>
                <tbody class="divide-y">
                    <tr v-if="pagedRows.length === 0">
                        <td colspan="6" class="p-6 text-center text-slate-500">
                            No matching records found.
                        </td>
                    </tr>

                    <template v-if="mode === 'departments'">
                        <tr
                            v-for="d in pagedRows"
                            :key="d.department_name"
                            class="hover:bg-slate-50"
                        >
                            <td class="p-2.5 font-mono text-slate-600">
                                {{ d.department_code ?? "DEPT" }}
                            </td>
                            <td class="p-2.5 font-semibold text-slate-900">
                                {{ d.department_name }}
                            </td>
                            <td class="p-2.5 text-right font-mono font-bold">
                                {{ d.staff_count }}
                            </td>
                            <td class="p-2.5 text-right font-mono text-slate-500">
                                {{ pctOfTotal(Number(d.staff_count)) }}
                            </td>
                            <td class="p-2.5 text-right">
                                <button
                                    type="button"
                                    class="px-2.5 py-1 rounded border border-slate-300 bg-white text-slate-700 hover:bg-slate-100"
                                    @click="
                                        emit('drillDown', {
                                            dataset: 'employees',
                                            department: d.department_name,
                                        })
                                    "
                                >
                                    View Staff
                                </button>
                            </td>
                        </tr>
                    </template>

                    <template v-else-if="mode === 'countries' && countryView === 'country'">
                        <tr
                            v-for="c in pagedRows"
                            :key="c.country_name"
                            class="hover:bg-slate-50"
                        >
                            <td class="p-2.5 font-mono font-semibold">
                                {{ c.country_iso2 }}
                            </td>
                            <td class="p-2.5 font-semibold text-slate-900">
                                {{ c.country_name }}
                            </td>
                            <td class="p-2.5 text-right font-mono">
                                {{ c.entity_count }}
                            </td>
                            <td class="p-2.5 text-right font-mono font-bold">
                                {{ c.headcount }}
                            </td>
                            <td class="p-2.5 text-right font-mono text-slate-500">
                                {{ pctOfTotal(Number(c.headcount)) }}
                            </td>
                            <td class="p-2.5 text-right">
                                <button
                                    type="button"
                                    class="px-2.5 py-1 rounded border border-slate-300 bg-white text-slate-700 hover:bg-slate-100"
                                    @click="
                                        emit('drillDown', {
                                            dataset: 'employees',
                                            search: c.country_name,
                                        })
                                    "
                                >
                                    View Staff
                                </button>
                            </td>
                        </tr>
                    </template>

                    <template v-else-if="mode === 'countries'">
                        <tr
                            v-for="hc in pagedRows"
                            :key="hc.entity_code"
                            class="hover:bg-slate-50"
                        >
                            <td class="p-2.5 font-mono font-semibold">
                                {{ hc.entity_code }}
                            </td>
                            <td class="p-2.5">{{ hc.country_name }}</td>
                            <td class="p-2.5 font-semibold text-slate-900">
                                {{ hc.legal_name ?? hc.entity_code }}
                            </td>
                            <td class="p-2.5 text-right font-mono font-bold">
                                {{ hc.headcount }}
                            </td>
                            <td class="p-2.5 text-right font-mono text-slate-500">
                                {{ pctOfTotal(Number(hc.headcount)) }}
                            </td>
                            <td class="p-2.5 text-right">
                                <button
                                    type="button"
                                    class="px-2.5 py-1 rounded border border-slate-300 bg-white text-slate-700 hover:bg-slate-100"
                                    @click="
                                        emit('drillDown', {
                                            dataset: 'employees',
                                            legal_entity_id: hc.entity_id ?? '',
                                            search: hc.entity_id ? '' : hc.entity_code,
                                        })
                                    "
                                >
                                    View Staff
                                </button>
                            </td>
                        </tr>
                    </template>

                    <template v-else-if="mode === 'titles'">
                        <tr
                            v-for="t in pagedRows"
                            :key="t.job_title"
                            class="hover:bg-slate-50"
                        >
                            <td class="p-2.5 font-semibold text-slate-900">
                                {{ t.job_title }}
                            </td>
                            <td class="p-2.5 text-right font-mono font-bold">
                                {{ t.staff_count }}
                            </td>
                            <td class="p-2.5 text-right font-mono text-slate-500">
                                {{ pctOfTotal(Number(t.staff_count)) }}
                            </td>
                            <td class="p-2.5 text-right">
                                <button
                                    type="button"
                                    class="px-2.5 py-1 rounded border border-slate-300 bg-white text-slate-700 hover:bg-slate-100"
                                    @click="
                                        emit('drillDown', {
                                            dataset: 'employees',
                                            job_title: t.job_title,
                                        })
                                    "
                                >
                                    View Staff
                                </button>
                            </td>
                        </tr>
                    </template>

                    <template v-else>
                        <tr
                            v-for="g in pagedRows"
                            :key="g.gender"
                            class="hover:bg-slate-50"
                        >
                            <td class="p-2.5 font-semibold text-slate-900">
                                {{ g.gender }}
                            </td>
                            <td class="p-2.5 text-right font-mono font-bold">
                                {{ g.total }}
                            </td>
                            <td class="p-2.5 text-right font-mono text-slate-500">
                                {{ pctOfTotal(Number(g.total)) }}
                            </td>
                            <td class="p-2.5 text-right">
                                <button
                                    type="button"
                                    class="px-2.5 py-1 rounded border border-slate-300 bg-white text-slate-700 hover:bg-slate-100"
                                    @click="
                                        emit('drillDown', {
                                            dataset: 'employees',
                                            gender: g.gender,
                                        })
                                    "
                                >
                                    View Staff
                                </button>
                            </td>
                        </tr>
                    </template>
                </tbody>
            </table>

            <!-- Pagination Footer -->
            <div
                v-if="activeRows.length > 0"
                class="flex flex-wrap items-center justify-between gap-2 pt-2 border-t border-slate-200 text-slate-600"
            >
                <span>
                    Showing <strong>{{ rangeStart }}–{{ rangeEnd }}</strong> of
                    <strong>{{ activeRows.length }}</strong> · Page
                    <strong>{{ currentPage }}</strong> of
                    <strong>{{ totalPages }}</strong>
                </span>
                <div class="flex items-center gap-1.5">
                    <select
                        v-model.number="pageSize"
                        class="h-7 rounded border border-slate-300 px-1.5 text-xs bg-white"
                        @change="currentPage = 1"
                    >
                        <option :value="5">5 / page</option>
                        <option :value="10">10 / page</option>
                        <option :value="15">15 / page</option>
                        <option :value="25">25 / page</option>
                        <option :value="50">50 / page</option>
                    </select>
                    <Button
                        size="sm"
                        variant="outline"
                        class="h-7 px-2.5 text-xs"
                        :disabled="currentPage <= 1"
                        @click="currentPage--"
                    >
                        Prev
                    </Button>
                    <Button
                        size="sm"
                        variant="outline"
                        class="h-7 px-2.5 text-xs"
                        :disabled="currentPage >= totalPages"
                        @click="currentPage++"
                    >
                        Next
                    </Button>
                </div>
            </div>
        </CardContent>
    </Card>
</template>
