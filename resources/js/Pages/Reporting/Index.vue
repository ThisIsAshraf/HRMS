<script setup lang="ts">
import { computed, ref } from 'vue';
import { Link, router, useForm } from '@inertiajs/vue3';
import AppLayout from '@/Layouts/AppLayout.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { Badge } from '@/components/ui/badge';

const props = defineProps<{
    activeDataset: string;
    datasetsMap: Record<string, string>;
    availableColumns: string[];
    selectedColumns: string[];
    perPage?: number;
    baseCurrency?: string;
    filters: {
        legal_entity_id: number | string;
        branch?: string;
        department?: string;
        status?: string;
        date_from?: string;
        date_to?: string;
        search: string;
    };
    legalEntities: Array<{ id: number; code: string; legal_name: string }>;
    branches?: Array<{ id: number; code: string; name: string }>;
    departments?: Array<{ id: number; code: string; name: string }>;
    paginatedRows: {
        data: Array<Record<string, unknown>>;
        current_page: number;
        last_page: number;
        total: number;
        links: Array<{ url: string | null; label: string; active: boolean }>;
    };
    savedReports: Array<{ id: number; name: string; base_dataset: string }>;
    headcountByCountry: Array<{ country_name: string; entity_code: string; legal_name?: string; headcount: number }>;
    departmentBreakdown: Array<{ department_code?: string; department_name: string; staff_count: number }>;
    demographics: Array<{ gender: string; total: number }>;
    recruitmentAnalytics: Array<{ stage_name: string; candidate_count: number }>;
    kpis?: {
        total_workforce: number;
        active_count: number;
        probation_count: number;
        separated_count: number;
        monthly_payroll_total: string;
    };
}>();

const selectedDataset = ref<string>(props.activeDataset);
const entityFilter = ref<number | string>(props.filters.legal_entity_id ?? '');
const branchFilter = ref<string>(props.filters.branch ?? '');
const deptFilter = ref<string>(props.filters.department ?? '');
const statusFilter = ref<string>(props.filters.status ?? '');
const dateFromFilter = ref<string>(props.filters.date_from ?? '');
const dateToFilter = ref<string>(props.filters.date_to ?? '');
const searchFilter = ref<string>(props.filters.search ?? '');
const rowsPerPage = ref<number>(props.perPage ?? 15);
const checkedCols = ref<string[]>([...props.selectedColumns]);

const showColumnsPanel = ref(false);
const showGranularPanel = ref(false);
const activeSubTab = ref<'register' | 'summary' | 'charts' | 'departments' | 'countries'>('register');

const activePct = computed(() => {
    const total = props.kpis?.total_workforce ?? 0;
    if (total === 0) return 0;
    return Math.round(((props.kpis?.active_count ?? 0) / total) * 100);
});

const toggleColumn = (col: string): void => {
    if (checkedCols.value.includes(col)) {
        if (checkedCols.value.length > 1) {
            checkedCols.value = checkedCols.value.filter((c) => c !== col);
        }
    } else {
        checkedCols.value.push(col);
    }
};

const selectAllColumns = (): void => {
    checkedCols.value = [...props.availableColumns];
};

const resetDefaultColumns = (): void => {
    checkedCols.value = props.availableColumns.slice(0, Math.min(8, props.availableColumns.length));
};

const queryString = computed(() => {
    const params = new URLSearchParams();
    params.set('dataset', selectedDataset.value);
    if (entityFilter.value) params.set('legal_entity_id', String(entityFilter.value));
    if (branchFilter.value) params.set('branch', branchFilter.value);
    if (deptFilter.value) params.set('department', deptFilter.value);
    if (statusFilter.value) params.set('status', statusFilter.value);
    if (dateFromFilter.value) params.set('date_from', dateFromFilter.value);
    if (dateToFilter.value) params.set('date_to', dateToFilter.value);
    if (searchFilter.value) params.set('search', searchFilter.value);
    if (rowsPerPage.value) params.set('per_page', String(rowsPerPage.value));
    if (checkedCols.value.length > 0 && selectedDataset.value === props.activeDataset) {
        params.set('columns', checkedCols.value.join(','));
    }
    return params.toString();
});

const applyFilters = (): void => {
    router.get(`/reports?${queryString.value}`, {}, { preserveState: false });
};

const resetFilters = (): void => {
    entityFilter.value = '';
    branchFilter.value = '';
    deptFilter.value = '';
    statusFilter.value = '';
    dateFromFilter.value = '';
    dateToFilter.value = '';
    searchFilter.value = '';
    router.get(`/reports?dataset=${selectedDataset.value}`);
};

const templateForm = useForm({
    name: '',
    base_dataset: props.activeDataset,
    selected_columns: checkedCols.value,
});

const saveTemplate = (): void => {
    templateForm.base_dataset = selectedDataset.value;
    templateForm.selected_columns = checkedCols.value;
    templateForm.post('/reports/templates', { onSuccess: () => templateForm.reset('name') });
};

const printReport = (): void => {
    window.print();
};

const maxCountryHeadcount = computed(() => Math.max(1, ...props.headcountByCountry.map((x) => Number(x.headcount))));
const maxDeptHeadcount = computed(() => Math.max(1, ...props.departmentBreakdown.map((x) => Number(x.staff_count))));
</script>

<template>
    <AppLayout>
        <div class="space-y-5">
            <div>
                <h1 class="text-2xl font-bold tracking-tight text-slate-900">HR Reports & Workforce Analytics</h1>
                <p class="text-sm text-slate-500">Multi-country filtered reports, dynamic column builder, management summaries, and instant Excel (.xls), CSV & PDF exports.</p>
            </div>

            <!-- 5 Color-Bordered Top KPI Cards -->
            <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-5 gap-3.5">
                <div class="rounded-xl border-2 border-slate-900 bg-white p-4 shadow-2xs">
                    <p class="text-xs font-medium text-slate-500">Total Workforce</p>
                    <p class="mt-1 text-2xl font-bold text-slate-900">{{ kpis?.total_workforce ?? 0 }}</p>
                </div>
                <div class="rounded-xl border-2 border-emerald-600 bg-white p-4 shadow-2xs">
                    <p class="text-xs font-medium text-slate-500">Active Confirmed</p>
                    <p class="mt-1 text-2xl font-bold text-emerald-700">
                        {{ kpis?.active_count ?? 0 }}
                        <span class="text-xs font-normal text-slate-500">({{ activePct }}%)</span>
                    </p>
                </div>
                <div class="rounded-xl border-2 border-blue-600 bg-white p-4 shadow-2xs">
                    <p class="text-xs font-medium text-slate-500">On Probation</p>
                    <p class="mt-1 text-2xl font-bold text-blue-700">{{ kpis?.probation_count ?? 0 }}</p>
                </div>
                <div class="rounded-xl border-2 border-amber-500 bg-white p-4 shadow-2xs">
                    <p class="text-xs font-medium text-slate-500">Separated / Exited</p>
                    <p class="mt-1 text-2xl font-bold text-amber-600">{{ kpis?.separated_count ?? 0 }}</p>
                </div>
                <div class="rounded-xl border-2 border-cyan-500 bg-white p-4 shadow-2xs">
                    <p class="text-xs font-medium text-slate-500">Active Monthly Gross</p>
                    <p class="mt-1 text-xl font-bold text-slate-900">{{ baseCurrency || 'USD' }} {{ kpis?.monthly_payroll_total ?? '0.00' }}</p>
                    <p class="text-[11px] text-slate-400">Across scoped entities</p>
                </div>
            </div>

            <!-- Enterprise Filter & Column Toolbar Card -->
            <Card>
                <CardContent class="pt-5 space-y-4 text-xs">
                    <div class="grid grid-cols-1 md:grid-cols-6 gap-2.5">
                        <div>
                            <Label class="text-[11px] text-slate-500">Report Type</Label>
                            <select v-model="selectedDataset" class="mt-1 w-full rounded-md border border-slate-300 px-2.5 py-2 text-xs font-medium" @change="applyFilters">
                                <option v-for="(label, key) in datasetsMap" :key="key" :value="key">{{ label }}</option>
                            </select>
                        </div>
                        <div>
                            <Label class="text-[11px] text-slate-500">Search Keyword</Label>
                            <Input v-model="searchFilter" placeholder="Name, ID, code, email..." class="mt-1 h-8 text-xs" />
                        </div>
                        <div>
                            <Label class="text-[11px] text-slate-500">Legal Entity / Country</Label>
                            <select v-model="entityFilter" class="mt-1 w-full rounded-md border border-slate-300 px-2.5 py-2 text-xs">
                                <option value="">All Entities</option>
                                <option v-for="le in legalEntities" :key="le.id" :value="le.id">{{ le.code }} - {{ le.legal_name }}</option>
                            </select>
                        </div>
                        <div>
                            <Label class="text-[11px] text-slate-500">Branch</Label>
                            <select v-model="branchFilter" class="mt-1 w-full rounded-md border border-slate-300 px-2.5 py-2 text-xs">
                                <option value="">All Branches</option>
                                <option v-for="b in branches ?? []" :key="b.id" :value="b.name">{{ b.code }} - {{ b.name }}</option>
                            </select>
                        </div>
                        <div>
                            <Label class="text-[11px] text-slate-500">Department</Label>
                            <select v-model="deptFilter" class="mt-1 w-full rounded-md border border-slate-300 px-2.5 py-2 text-xs">
                                <option value="">All Departments</option>
                                <option v-for="d in departments ?? []" :key="d.id" :value="d.name">{{ d.name }}</option>
                            </select>
                        </div>
                        <div>
                            <Label class="text-[11px] text-slate-500">Status</Label>
                            <select v-model="statusFilter" class="mt-1 w-full rounded-md border border-slate-300 px-2.5 py-2 text-xs">
                                <option value="">All Statuses</option>
                                <option value="active">Active</option>
                                <option value="probation">Probation</option>
                                <option value="approved">Approved</option>
                                <option value="pending">Pending</option>
                                <option value="finalized">Finalized</option>
                                <option value="terminated">Terminated</option>
                            </select>
                        </div>
                    </div>

                    <!-- Action Toggles: Columns (X/Y), Granular Filters, Apply, Reset -->
                    <div class="flex flex-wrap items-center justify-between gap-2 pt-1">
                        <div class="flex flex-wrap items-center gap-2">
                            <button
                                type="button"
                                class="inline-flex items-center gap-1.5 rounded-md border px-3 py-1.5 font-medium transition"
                                :class="showColumnsPanel ? 'bg-slate-800 text-white border-slate-800' : 'bg-white text-slate-700 hover:bg-slate-50'"
                                @click="showColumnsPanel = !showColumnsPanel"
                            >
                                Columns ({{ checkedCols.length }}/{{ availableColumns.length }})
                            </button>
                            <button
                                type="button"
                                class="inline-flex items-center gap-1.5 rounded-md border px-3 py-1.5 font-medium transition"
                                :class="showGranularPanel ? 'bg-slate-800 text-white border-slate-800' : 'bg-white text-slate-700 hover:bg-slate-50'"
                                @click="showGranularPanel = !showGranularPanel"
                            >
                                Granular Filters & Saved Templates ({{ savedReports.length }})
                            </button>
                        </div>

                        <div class="flex items-center gap-2">
                            <span class="text-slate-400 hidden sm:inline">Filters apply to table, Excel (.xls), CSV, and PDF exports.</span>
                            <Button size="sm" @click="applyFilters">Apply</Button>
                            <Button size="sm" variant="outline" @click="resetFilters">Reset</Button>
                        </div>
                    </div>

                    <!-- Collapsible Granular Date & Saved Templates Panel -->
                    <div v-if="showGranularPanel" class="rounded-lg border bg-slate-50 p-3.5 space-y-3">
                        <div class="grid grid-cols-1 md:grid-cols-4 gap-3 items-end">
                            <div>
                                <Label class="text-[11px]">Date From</Label>
                                <Input v-model="dateFromFilter" type="date" class="mt-1 h-8 text-xs bg-white" />
                            </div>
                            <div>
                                <Label class="text-[11px]">Date To</Label>
                                <Input v-model="dateToFilter" type="date" class="mt-1 h-8 text-xs bg-white" />
                            </div>
                            <form class="md:col-span-2 flex gap-2" @submit.prevent="saveTemplate">
                                <Input v-model="templateForm.name" placeholder="Save current filter & column preset..." class="h-8 text-xs bg-white" required />
                                <Button type="submit" size="sm" variant="secondary">Save Preset</Button>
                            </form>
                        </div>

                        <div v-if="savedReports.length > 0" class="flex flex-wrap gap-2 pt-1">
                            <div v-for="sr in savedReports" :key="sr.id" class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded bg-white border">
                                <Link :href="`/reports?dataset=${sr.base_dataset}`" class="font-medium text-blue-700 hover:underline">
                                    {{ sr.name }} ({{ sr.base_dataset }})
                                </Link>
                                <button type="button" class="text-red-600 font-bold ml-1" @click="router.delete(`/reports/templates/${sr.id}`)">×</button>
                            </div>
                        </div>
                    </div>

                    <!-- Collapsible Check Columns Grid -->
                    <div v-if="showColumnsPanel && availableColumns.length > 0" class="rounded-lg border bg-slate-50 p-3.5 space-y-2.5">
                        <div class="flex flex-wrap items-center justify-between gap-2">
                            <p class="font-semibold text-slate-800">Check Columns to Include:</p>
                            <div class="flex gap-1.5">
                                <Button type="button" size="sm" variant="outline" @click="selectAllColumns">Select All</Button>
                                <Button type="button" size="sm" variant="outline" @click="resetDefaultColumns">Default Columns</Button>
                                <Button type="button" size="sm" @click="applyFilters">Apply Columns</Button>
                            </div>
                        </div>
                        <div class="grid grid-cols-1 sm:grid-cols-2 md:grid-cols-4 gap-2">
                            <label
                                v-for="col in availableColumns"
                                :key="col"
                                class="flex items-center gap-2 rounded border bg-white px-2.5 py-1.5 cursor-pointer hover:bg-slate-50"
                            >
                                <input type="checkbox" :checked="checkedCols.includes(col)" @change="toggleColumn(col)" />
                                <span class="font-mono text-xs truncate">{{ col }}</span>
                            </label>
                        </div>
                    </div>
                </CardContent>
            </Card>

            <!-- Sub-View Navigation Tabs (Register, Management Summary, Charts, Dept Summary, Country Summary) -->
            <div class="flex flex-wrap gap-1.5 border-b pb-2 text-xs">
                <button
                    type="button"
                    class="rounded-md border px-3 py-2 font-semibold transition"
                    :class="activeSubTab === 'register' ? 'bg-slate-900 text-white border-slate-900' : 'bg-white text-slate-700 hover:bg-slate-50'"
                    @click="activeSubTab = 'register'"
                >
                    Report Register & Exports ({{ paginatedRows.total }})
                </button>
                <button
                    type="button"
                    class="rounded-md border px-3 py-2 font-semibold transition"
                    :class="activeSubTab === 'summary' ? 'bg-slate-900 text-white border-slate-900' : 'bg-white text-slate-700 hover:bg-slate-50'"
                    @click="activeSubTab = 'summary'"
                >
                    Management Summary (Weekly / Bi-Monthly / Monthly)
                </button>
                <button
                    type="button"
                    class="rounded-md border px-3 py-2 font-semibold transition"
                    :class="activeSubTab === 'charts' ? 'bg-slate-900 text-white border-slate-900' : 'bg-white text-slate-700 hover:bg-slate-50'"
                    @click="activeSubTab = 'charts'"
                >
                    Visual Analytics & Charts
                </button>
                <button
                    type="button"
                    class="rounded-md border px-3 py-2 font-semibold transition"
                    :class="activeSubTab === 'departments' ? 'bg-slate-900 text-white border-slate-900' : 'bg-white text-slate-700 hover:bg-slate-50'"
                    @click="activeSubTab = 'departments'"
                >
                    Department Summary ({{ departmentBreakdown.length }})
                </button>
                <button
                    type="button"
                    class="rounded-md border px-3 py-2 font-semibold transition"
                    :class="activeSubTab === 'countries' ? 'bg-slate-900 text-white border-slate-900' : 'bg-white text-slate-700 hover:bg-slate-50'"
                    @click="activeSubTab = 'countries'"
                >
                    Country & Entity Summary ({{ headcountByCountry.length }})
                </button>
            </div>

            <!-- SUB-TAB 1: REPORT REGISTER & EXPORTS -->
            <Card v-if="activeSubTab === 'register'">
                <CardHeader class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
                    <div class="flex flex-wrap items-center gap-3">
                        <CardTitle class="text-base">{{ datasetsMap[activeDataset] || 'Report Register' }}</CardTitle>
                        <Badge variant="secondary">{{ paginatedRows.total }} total</Badge>
                        <div class="flex items-center gap-1.5 text-xs text-slate-600">
                            <span>Show:</span>
                            <select v-model="rowsPerPage" class="rounded border border-slate-300 px-2 py-1 text-xs" @change="applyFilters">
                                <option :value="10">10 rows</option>
                                <option :value="15">15 rows</option>
                                <option :value="25">25 rows</option>
                                <option :value="50">50 rows</option>
                                <option :value="100">100 rows</option>
                            </select>
                        </div>
                    </div>

                    <div class="flex flex-wrap items-center gap-2">
                        <a :href="`/reports/export-excel/${activeDataset}?${queryString}`">
                            <Button size="sm" class="bg-emerald-700 hover:bg-emerald-800 text-white">Excel (.xls)</Button>
                        </a>
                        <a :href="`/reports/export/${activeDataset}?${queryString}`">
                            <Button size="sm" variant="outline">CSV Export</Button>
                        </a>
                        <Button size="sm" class="bg-blue-600 hover:bg-blue-700 text-white" @click="printReport">PDF Report</Button>
                    </div>
                </CardHeader>

                <CardContent class="space-y-4 overflow-x-auto">
                    <table v-if="paginatedRows.data.length > 0" class="w-full text-xs text-left border-collapse">
                        <thead>
                            <tr class="border-b bg-slate-50 text-slate-600">
                                <th v-for="col in Object.keys(paginatedRows.data[0])" :key="col" class="p-2.5 font-semibold uppercase whitespace-nowrap">
                                    {{ col.replace(/_/g, ' ') }}
                                </th>
                            </tr>
                        </thead>
                        <tbody class="divide-y">
                            <tr v-for="(row, idx) in paginatedRows.data" :key="idx" class="hover:bg-slate-50">
                                <td v-for="col in Object.keys(paginatedRows.data[0])" :key="col" class="p-2.5 whitespace-nowrap">
                                    <Badge v-if="col === 'status'" :variant="row[col] === 'active' || row[col] === 'approved' || row[col] === 'finalized' ? 'default' : 'secondary'">
                                        {{ row[col] }}
                                    </Badge>
                                    <span v-else class="font-mono text-slate-800">{{ row[col] ?? '—' }}</span>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                    <p v-else class="text-sm text-slate-500 py-6 text-center">No records matched your scoped entity access and filter criteria.</p>

                    <div v-if="paginatedRows.last_page > 1" class="flex flex-wrap items-center justify-between gap-2 pt-2 text-xs">
                        <span class="text-slate-500">Page {{ paginatedRows.current_page }} of {{ paginatedRows.last_page }}</span>
                        <div class="flex flex-wrap gap-1">
                            <template v-for="(lnk, i) in paginatedRows.links" :key="i">
                                <Link
                                    v-if="lnk.url"
                                    :href="lnk.url"
                                    class="px-2.5 py-1 rounded border"
                                    :class="lnk.active ? 'bg-slate-900 text-white' : 'bg-white text-slate-700 hover:bg-slate-100'"
                                    v-html="lnk.label"
                                />
                            </template>
                        </div>
                    </div>
                </CardContent>
            </Card>

            <!-- SUB-TAB 2: MANAGEMENT SUMMARY -->
            <Card v-if="activeSubTab === 'summary'">
                <CardHeader><CardTitle class="text-base">Executive Management Summary (Workforce, Retention & Payroll)</CardTitle></CardHeader>
                <CardContent class="grid grid-cols-1 md:grid-cols-3 gap-4 text-xs">
                    <div class="p-4 rounded-lg border bg-slate-50 space-y-2">
                        <p class="font-bold text-sm text-slate-900">Workforce Stability</p>
                        <p>Total Active Headcount: <strong>{{ kpis?.active_count ?? 0 }}</strong></p>
                        <p>Employees in Probation: <strong>{{ kpis?.probation_count ?? 0 }}</strong></p>
                        <p>Exited / Separated: <strong>{{ kpis?.separated_count ?? 0 }}</strong></p>
                    </div>
                    <div class="p-4 rounded-lg border bg-slate-50 space-y-2">
                        <p class="font-bold text-sm text-slate-900">Multi-Country Footprint</p>
                        <p>Operating Countries / Entities: <strong>{{ headcountByCountry.length }}</strong></p>
                        <p>Active Departments: <strong>{{ departmentBreakdown.length }}</strong></p>
                        <p>Recruitment Pipeline Stages: <strong>{{ recruitmentAnalytics.length }}</strong></p>
                    </div>
                    <div class="p-4 rounded-lg border bg-slate-50 space-y-2">
                        <p class="font-bold text-sm text-slate-900">Compensation Run-Rate</p>
                        <p>Monthly Gross Obligation: <strong>{{ baseCurrency || 'USD' }} {{ kpis?.monthly_payroll_total ?? '0.00' }}</strong></p>
                        <p>Annualized Gross Projection: <strong>12x Monthly Run</strong></p>
                    </div>
                </CardContent>
            </Card>

            <!-- SUB-TAB 3: VISUAL ANALYTICS & CHARTS -->
            <div v-if="activeSubTab === 'charts'" class="grid grid-cols-1 lg:grid-cols-2 gap-6 text-xs">
                <Card>
                    <CardHeader><CardTitle class="text-base">Headcount by Country & Entity</CardTitle></CardHeader>
                    <CardContent class="space-y-3">
                        <div v-for="hc in headcountByCountry" :key="hc.entity_code" class="space-y-1">
                            <div class="flex justify-between font-medium">
                                <span>{{ hc.country_name }} ({{ hc.entity_code }})</span>
                                <span>{{ hc.headcount }} staff</span>
                            </div>
                            <div class="h-2.5 w-full rounded-full bg-slate-100 overflow-hidden">
                                <div class="h-full bg-blue-600 rounded-full" :style="{ width: `${Math.round((Number(hc.headcount) / maxCountryHeadcount) * 100)}%` }" />
                            </div>
                        </div>
                    </CardContent>
                </Card>

                <Card>
                    <CardHeader><CardTitle class="text-base">Department Workforce Distribution</CardTitle></CardHeader>
                    <CardContent class="space-y-3">
                        <div v-for="d in departmentBreakdown" :key="d.department_name" class="space-y-1">
                            <div class="flex justify-between font-medium">
                                <span>{{ d.department_name }}</span>
                                <span>{{ d.staff_count }} staff</span>
                            </div>
                            <div class="h-2.5 w-full rounded-full bg-slate-100 overflow-hidden">
                                <div class="h-full bg-emerald-600 rounded-full" :style="{ width: `${Math.round((Number(d.staff_count) / maxDeptHeadcount) * 100)}%` }" />
                            </div>
                        </div>
                    </CardContent>
                </Card>
            </div>

            <!-- SUB-TAB 4: DEPARTMENT SUMMARY -->
            <Card v-if="activeSubTab === 'departments'">
                <CardHeader><CardTitle class="text-base">Department-Wise Employee Summary ({{ departmentBreakdown.length }})</CardTitle></CardHeader>
                <CardContent class="overflow-x-auto">
                    <table class="w-full text-xs text-left">
                        <thead class="border-b bg-slate-50 text-slate-600">
                            <tr>
                                <th class="p-2.5">Code</th>
                                <th class="p-2.5">Department Name</th>
                                <th class="p-2.5 text-right">Assigned Employees</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y">
                            <tr v-for="d in departmentBreakdown" :key="d.department_name">
                                <td class="p-2.5 font-mono">{{ d.department_code ?? 'DEPT' }}</td>
                                <td class="p-2.5 font-semibold">{{ d.department_name }}</td>
                                <td class="p-2.5 text-right font-mono">{{ d.staff_count }}</td>
                            </tr>
                        </tbody>
                    </table>
                </CardContent>
            </Card>

            <!-- SUB-TAB 5: COUNTRY & ENTITY SUMMARY -->
            <Card v-if="activeSubTab === 'countries'">
                <CardHeader><CardTitle class="text-base">Country & Legal Entity Headcount Summary ({{ headcountByCountry.length }})</CardTitle></CardHeader>
                <CardContent class="overflow-x-auto">
                    <table class="w-full text-xs text-left">
                        <thead class="border-b bg-slate-50 text-slate-600">
                            <tr>
                                <th class="p-2.5">Entity Code</th>
                                <th class="p-2.5">Country</th>
                                <th class="p-2.5">Legal Entity Name</th>
                                <th class="p-2.5 text-right">Active Headcount</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y">
                            <tr v-for="hc in headcountByCountry" :key="hc.entity_code">
                                <td class="p-2.5 font-mono font-semibold">{{ hc.entity_code }}</td>
                                <td class="p-2.5">{{ hc.country_name }}</td>
                                <td class="p-2.5">{{ hc.legal_name ?? hc.entity_code }}</td>
                                <td class="p-2.5 text-right font-mono font-bold">{{ hc.headcount }}</td>
                            </tr>
                        </tbody>
                    </table>
                </CardContent>
            </Card>
        </div>
    </AppLayout>
</template>
