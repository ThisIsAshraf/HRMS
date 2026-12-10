<script setup lang="ts">
import { computed, ref } from 'vue';
import { Link, router, useForm } from '@inertiajs/vue3';
import AppLayout from '@/Layouts/AppLayout.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import { Badge } from '@/components/ui/badge';

const props = defineProps<{
    activeDataset: string;
    datasetsMap: Record<string, string>;
    availableColumns: string[];
    selectedColumns: string[];
    filters: { legal_entity_id: number | string; search: string };
    legalEntities: Array<{ id: number; code: string; legal_name: string }>;
    paginatedRows: {
        data: Array<Record<string, unknown>>;
        current_page: number;
        last_page: number;
        total: number;
        links: Array<{ url: string | null; label: string; active: boolean }>;
    };
    savedReports: Array<{ id: number; name: string; base_dataset: string }>;
    headcountByCountry: Array<{ country_name: string; entity_code: string; headcount: number }>;
    departmentBreakdown: Array<{ department_name: string; staff_count: number }>;
    demographics: Array<{ gender: string; total: number }>;
    recruitmentAnalytics: Array<{ stage_name: string; candidate_count: number }>;
    turnoverSummary: { active_count: number; separated_count: number };
}>();

const entityFilter = ref<number | string>(props.filters.legal_entity_id ?? '');
const searchFilter = ref<string>(props.filters.search ?? '');
const checkedCols = ref<string[]>([...props.selectedColumns]);

const toggleColumn = (col: string): void => {
    if (checkedCols.value.includes(col)) {
        if (checkedCols.value.length > 1) {
            checkedCols.value = checkedCols.value.filter((c) => c !== col);
        }
    } else {
        checkedCols.value.push(col);
    }
};

const queryString = computed(() => {
    const params = new URLSearchParams();
    params.set('dataset', props.activeDataset);
    if (entityFilter.value) params.set('legal_entity_id', String(entityFilter.value));
    if (searchFilter.value) params.set('search', searchFilter.value);
    if (checkedCols.value.length > 0) params.set('columns', checkedCols.value.join(','));
    return params.toString();
});

const applyFilters = (): void => {
    router.get(`/reports?${queryString.value}`, {}, { preserveState: true });
};

const templateForm = useForm({
    name: '',
    base_dataset: props.activeDataset,
    selected_columns: checkedCols.value,
});

const saveTemplate = (): void => {
    templateForm.base_dataset = props.activeDataset;
    templateForm.selected_columns = checkedCols.value;
    templateForm.post('/reports/templates', { onSuccess: () => templateForm.reset('name') });
};

const printReport = (): void => {
    window.print();
};
</script>

<template>
    <AppLayout>
        <div class="space-y-6">
            <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
                <div>
                    <h1 class="text-2xl font-bold tracking-tight text-slate-900">HR Analytics, Filtered Custom-Column Reports & Excel/CSV/PDF Exports</h1>
                    <p class="text-sm text-slate-500">10 multi-country report datasets with custom column selection, entity/keyword filters, and native Excel (.xls), CSV, and PDF exports.</p>
                </div>
                <div class="flex flex-wrap gap-2">
                    <a :href="`/reports/export-excel/${activeDataset}?${queryString}`">
                        <Button size="sm">Export Excel (.xls)</Button>
                    </a>
                    <a :href="`/reports/export/${activeDataset}?${queryString}`">
                        <Button size="sm" variant="secondary">Export CSV</Button>
                    </a>
                    <Button size="sm" variant="outline" @click="printReport">Print / Save PDF</Button>
                </div>
            </div>

            <!-- Executive Analytics Cards -->
            <div class="grid grid-cols-1 md:grid-cols-4 gap-4 text-xs">
                <Card>
                    <CardHeader class="pb-2"><CardTitle class="text-sm">Headcount by Country</CardTitle></CardHeader>
                    <CardContent class="space-y-1">
                        <div v-for="hc in headcountByCountry" :key="hc.entity_code" class="flex justify-between">
                            <span>{{ hc.country_name }} ({{ hc.entity_code }})</span>
                            <Badge variant="secondary">{{ hc.headcount }}</Badge>
                        </div>
                    </CardContent>
                </Card>

                <Card>
                    <CardHeader class="pb-2"><CardTitle class="text-sm">Turnover & Retention</CardTitle></CardHeader>
                    <CardContent class="space-y-1">
                        <div class="flex justify-between"><span>Active / Probation</span><Badge>{{ turnoverSummary.active_count }}</Badge></div>
                        <div class="flex justify-between"><span>Separated / Resigned</span><Badge variant="outline">{{ turnoverSummary.separated_count }}</Badge></div>
                    </CardContent>
                </Card>

                <Card>
                    <CardHeader class="pb-2"><CardTitle class="text-sm">Department Distribution</CardTitle></CardHeader>
                    <CardContent class="space-y-1">
                        <div v-for="d in departmentBreakdown" :key="d.department_name" class="flex justify-between">
                            <span>{{ d.department_name }}</span>
                            <span class="font-mono font-semibold">{{ d.staff_count }}</span>
                        </div>
                    </CardContent>
                </Card>

                <Card>
                    <CardHeader class="pb-2"><CardTitle class="text-sm">Demographics & Funnel</CardTitle></CardHeader>
                    <CardContent class="space-y-1">
                        <div v-for="g in demographics" :key="g.gender" class="flex justify-between">
                            <span class="capitalize">Gender ({{ g.gender }})</span><span>{{ g.total }}</span>
                        </div>
                        <div v-for="r in recruitmentAnalytics" :key="r.stage_name" class="flex justify-between text-emerald-700">
                            <span>ATS: {{ r.stage_name }}</span><span>{{ r.candidate_count }}</span>
                        </div>
                    </CardContent>
                </Card>
            </div>

            <!-- 10 Dataset Switcher -->
            <div class="flex flex-wrap gap-1.5">
                <Link v-for="(label, key) in datasetsMap" :key="key" :href="`/reports?dataset=${key}`">
                    <Button size="sm" :variant="activeDataset === key ? 'default' : 'outline'">{{ label }}</Button>
                </Link>
            </div>

            <!-- Filter Bar & Custom Column Picker -->
            <Card>
                <CardHeader>
                    <CardTitle class="text-base">Filter & Custom Column Builder</CardTitle>
                    <CardDescription>Filter by Legal Entity or keyword, pick exact columns to include, and export directly to Excel or CSV.</CardDescription>
                </CardHeader>
                <CardContent class="space-y-4 text-xs">
                    <div class="flex flex-wrap gap-2">
                        <select v-model="entityFilter" class="rounded-md border border-slate-300 px-3 py-1.5 text-sm">
                            <option value="">All Authorized Legal Entities</option>
                            <option v-for="le in legalEntities" :key="le.id" :value="le.id">{{ le.code }} - {{ le.legal_name }}</option>
                        </select>
                        <Input v-model="searchFilter" placeholder="Filter by keyword, name, code..." class="max-w-xs" />
                        <Button size="sm" @click="applyFilters">Apply Filters & Columns</Button>
                    </div>

                    <div v-if="availableColumns.length > 0" class="space-y-1.5">
                        <p class="font-semibold text-slate-700">Select Columns for Report & Excel Export:</p>
                        <div class="flex flex-wrap gap-2">
                            <label
                                v-for="col in availableColumns"
                                :key="col"
                                class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded border bg-slate-50 cursor-pointer"
                            >
                                <input type="checkbox" :checked="checkedCols.includes(col)" @change="toggleColumn(col)" />
                                <span class="font-mono">{{ col }}</span>
                            </label>
                        </div>
                    </div>

                    <form class="flex flex-wrap gap-2 border-t pt-3" @submit.prevent="saveTemplate">
                        <Input v-model="templateForm.name" placeholder="Save Custom Report Template Name..." class="max-w-sm" required />
                        <Button type="submit" size="sm" variant="secondary">Save Custom Report</Button>
                    </form>

                    <div v-if="savedReports.length > 0" class="flex flex-wrap gap-2">
                        <div v-for="sr in savedReports" :key="sr.id" class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded bg-emerald-50 border">
                            <Link :href="`/reports?dataset=${sr.base_dataset}`" class="font-medium text-emerald-800 hover:underline">
                                {{ sr.name }} ({{ sr.base_dataset }})
                            </Link>
                            <button type="button" class="text-red-600 font-bold ml-1" @click="router.delete(`/reports/templates/${sr.id}`)">×</button>
                        </div>
                    </div>
                </CardContent>
            </Card>

            <!-- Paginated Report Table -->
            <Card>
                <CardHeader class="flex flex-row items-center justify-between">
                    <CardTitle class="text-base">Report Output ({{ paginatedRows.total }} total records)</CardTitle>
                    <span class="text-xs text-slate-500">Page {{ paginatedRows.current_page }} of {{ paginatedRows.last_page }}</span>
                </CardHeader>
                <CardContent class="space-y-4 overflow-x-auto">
                    <table v-if="paginatedRows.data.length > 0" class="w-full text-xs text-left border-collapse">
                        <thead>
                            <tr class="border-b bg-slate-100">
                                <th v-for="col in Object.keys(paginatedRows.data[0])" :key="col" class="p-2 font-semibold uppercase text-slate-600">{{ col }}</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr v-for="(row, idx) in paginatedRows.data" :key="idx" class="border-b hover:bg-slate-50">
                                <td v-for="col in Object.keys(paginatedRows.data[0])" :key="col" class="p-2 font-mono">{{ row[col] }}</td>
                            </tr>
                        </tbody>
                    </table>
                    <p v-else class="text-sm text-slate-500">No records matched your scoped entity access and filter criteria.</p>

                    <div v-if="paginatedRows.last_page > 1" class="flex flex-wrap gap-1 pt-2">
                        <template v-for="(lnk, i) in paginatedRows.links" :key="i">
                            <Link
                                v-if="lnk.url"
                                :href="lnk.url"
                                class="px-2.5 py-1 rounded border text-xs"
                                :class="lnk.active ? 'bg-slate-900 text-white' : 'bg-white text-slate-700 hover:bg-slate-100'"
                                v-html="lnk.label"
                            />
                        </template>
                    </div>
                </CardContent>
            </Card>
        </div>
    </AppLayout>
</template>
