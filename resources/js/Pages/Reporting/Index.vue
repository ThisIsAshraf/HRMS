<script setup lang="ts">
import { computed, ref } from "vue";
import { Link, router, useForm } from "@inertiajs/vue3";
import AppLayout from "@/Layouts/AppLayout.vue";
import AnalyticsChartsTab from "@/Pages/Reporting/AnalyticsChartsTab.vue";
import WorkforceBreakdownsTab from "@/Pages/Reporting/WorkforceBreakdownsTab.vue";
import TenureAndAuditTab from "@/Pages/Reporting/TenureAndAuditTab.vue";
import CompensationProgressionTab from "@/Pages/Reporting/CompensationProgressionTab.vue";
import ReportingGuideDrawer from "@/Pages/Reporting/ReportingGuideDrawer.vue";
import { useDateTimeFormat } from "@/composables/useDateTimeFormat";
import { Button } from "@/components/ui/button";
import { Input } from "@/components/ui/input";
import { Label } from "@/components/ui/label";
import { Card, CardContent, CardHeader, CardTitle } from "@/components/ui/card";
import { Badge } from "@/components/ui/badge";

const props = defineProps<{
    activeDataset: string;
    datasetsMap: Record<string, string>;
    availableColumns: string[];
    selectedColumns: string[];
    perPage?: number;
    baseCurrency?: string;
    compensationNote?: string;
    filters: {
        legal_entity_id: number | string;
        branch?: string;
        department?: string;
        job_title?: string;
        gender?: string;
        status?: string;
        date_from?: string;
        date_to?: string;
        search: string;
    };
    legalEntities: Array<{ id: number; code: string; legal_name: string }>;
    branches?: Array<{ id: number; code: string; name: string }>;
    departments?: Array<{ id: number; code: string; name: string }>;
    jobPositions?: string[];
    genderLabels?: string[];
    paginatedRows: {
        data: Array<Record<string, unknown>>;
        current_page: number;
        last_page: number;
        total: number;
        links: Array<{ url: string | null; label: string; active: boolean }>;
    };
    savedReports: Array<{ id: number; name: string; base_dataset: string }>;
    countrySummary?: Array<{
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
    jobTitleBreakdown?: Array<{ job_title: string; staff_count: number }>;
    demographics: Array<{ gender_code?: string; gender: string; total: number }>;
    tenureBands?: Array<{ band: string; count: number }>;
    tenureRows?: any[];
    completenessSummary?: any;
    expiryRadar?: any;
    progressionRows?: Array<Record<string, any>>;
    promotionRaiseEvents?: Array<Record<string, any>>;
    fxSummary?: any;
    compensationStats?: any;
    recruitmentAnalytics: Array<{ stage_name: string; candidate_count: number }>;
    kpis?: {
        total_workforce: number;
        active_count: number;
        probation_count: number;
        separated_count: number;
        monthly_payroll_total: string;
    };
}>();

const { formatDate } = useDateTimeFormat();

const selectedDataset = ref<string>(props.activeDataset);
const entityFilter = ref<number | string>(props.filters.legal_entity_id ?? "");
const branchFilter = ref<string>(props.filters.branch ?? "");
const deptFilter = ref<string>(props.filters.department ?? "");
const jobTitleFilter = ref<string>(props.filters.job_title ?? "");
const genderFilter = ref<string>(props.filters.gender ?? "");
const statusFilter = ref<string>(props.filters.status ?? "");
const dateFromFilter = ref<string>(props.filters.date_from ?? "");
const dateToFilter = ref<string>(props.filters.date_to ?? "");
const searchFilter = ref<string>(props.filters.search ?? "");
const rowsPerPage = ref<number>(props.perPage ?? 15);
const checkedCols = ref<string[]>([...props.selectedColumns]);

const showColumnsPanel = ref(false);
const showGranularPanel = ref(false);
const showGuideDrawer = ref(false);
const pinChartsAbove = ref(false);
const activeSubTab = ref<
    | "register"
    | "tenure"
    | "compensation"
    | "charts"
    | "countries"
    | "departments"
    | "titles"
    | "gender"
    | "summary"
>("register");

const activePct = computed(() => {
    const total = props.kpis?.total_workforce ?? 0;
    if (total === 0) return 0;
    return Math.round(((props.kpis?.active_count ?? 0) / total) * 100);
});

const formatCellValue = (val: unknown): string => {
    if (val === null || val === undefined || val === "") return "—";
    const s = String(val);
    if (/^\d{4}-\d{2}-\d{2}$/.test(s)) {
        return formatDate(s);
    }
    return s;
};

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
    checkedCols.value = props.availableColumns.slice(
        0,
        Math.min(10, props.availableColumns.length),
    );
};

const queryString = computed(() => {
    const params = new URLSearchParams();
    params.set("dataset", selectedDataset.value);
    if (entityFilter.value)
        params.set("legal_entity_id", String(entityFilter.value));
    if (branchFilter.value) params.set("branch", branchFilter.value);
    if (deptFilter.value) params.set("department", deptFilter.value);
    if (jobTitleFilter.value) params.set("job_title", jobTitleFilter.value);
    if (genderFilter.value) params.set("gender", genderFilter.value);
    if (statusFilter.value) params.set("status", statusFilter.value);
    if (dateFromFilter.value) params.set("date_from", dateFromFilter.value);
    if (dateToFilter.value) params.set("date_to", dateToFilter.value);
    if (searchFilter.value) params.set("search", searchFilter.value);
    if (rowsPerPage.value) params.set("per_page", String(rowsPerPage.value));
    if (
        checkedCols.value.length > 0 &&
        selectedDataset.value === props.activeDataset
    ) {
        params.set("columns", checkedCols.value.join(","));
    }
    return params.toString();
});

const applyFilters = (): void => {
    router.get(`/reports?${queryString.value}`, {}, { preserveState: false });
};

const resetFilters = (): void => {
    entityFilter.value = "";
    branchFilter.value = "";
    deptFilter.value = "";
    jobTitleFilter.value = "";
    genderFilter.value = "";
    statusFilter.value = "";
    dateFromFilter.value = "";
    dateToFilter.value = "";
    searchFilter.value = "";
    router.get(`/reports?dataset=${selectedDataset.value}`);
};

const handleDrillDown = (payload: {
    legal_entity_id?: number | string;
    department?: string;
    job_title?: string;
    gender?: string;
    search?: string;
    dataset?: string;
}): void => {
    if (payload.dataset) selectedDataset.value = payload.dataset;
    if (payload.legal_entity_id !== undefined)
        entityFilter.value = payload.legal_entity_id;
    if (payload.department !== undefined) deptFilter.value = payload.department;
    if (payload.job_title !== undefined)
        jobTitleFilter.value = payload.job_title;
    if (payload.gender !== undefined) genderFilter.value = payload.gender;
    if (payload.search !== undefined) searchFilter.value = payload.search;
    activeSubTab.value = "register";
    applyFilters();
};

const openDatasetInRegister = (datasetKey: string): void => {
    selectedDataset.value = datasetKey;
    activeSubTab.value = "register";
    router.get(`/reports?dataset=${datasetKey}`, {}, { preserveState: false });
};

const templateForm = useForm({
    name: "",
    base_dataset: props.activeDataset,
    selected_columns: checkedCols.value,
    legal_entity_id: entityFilter.value || null,
    filters: {} as Record<string, string>,
});

const saveTemplate = (): void => {
    templateForm.base_dataset = selectedDataset.value;
    templateForm.selected_columns = checkedCols.value;
    templateForm.legal_entity_id = entityFilter.value
        ? Number(entityFilter.value)
        : null;
    templateForm.filters = {
        branch: branchFilter.value,
        department: deptFilter.value,
        job_title: jobTitleFilter.value,
        gender: genderFilter.value,
        status: statusFilter.value,
        date_from: dateFromFilter.value,
        date_to: dateToFilter.value,
        search: searchFilter.value,
    };
    templateForm.post("/reports/templates", {
        onSuccess: () => templateForm.reset("name"),
    });
};

const printReport = (): void => {
    window.print();
};
</script>

<template>
    <AppLayout>
        <div class="space-y-5">
            <div class="flex flex-wrap items-center justify-between gap-3">
                <div>
                    <h1 class="text-2xl font-bold tracking-tight text-slate-900">
                        HR Reports &amp; Workforce Analytics
                    </h1>
                    <p class="text-sm text-slate-500">
                        Multi-country headcount (Country, Entity, Dept, Title, Gender), tenure &amp; milestones, salary progression &amp; promotions, compliance audits, and instant Excel (.xls), CSV &amp; PDF exports.
                    </p>
                </div>
                <div class="flex flex-wrap items-center gap-2">
                    <Button
                        type="button"
                        size="sm"
                        variant="outline"
                        @click="showGuideDrawer = !showGuideDrawer"
                    >
                        {{ showGuideDrawer ? "Hide Admin Guide" : "Admin Guide" }}
                    </Button>
                    <Button
                        type="button"
                        size="sm"
                        variant="outline"
                        @click="pinChartsAbove = !pinChartsAbove"
                    >
                        {{
                            pinChartsAbove
                                ? "Hide Pinned Charts"
                                : "Pin Charts Above Table"
                        }}
                    </Button>
                </div>
            </div>

            <ReportingGuideDrawer v-if="showGuideDrawer" />

            <!-- 5 Top KPI Cards -->
            <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-5 gap-3.5">
                <div class="rounded-xl border-2 border-slate-900 bg-white p-4 shadow-2xs">
                    <p class="text-xs font-medium text-slate-500">Total Workforce</p>
                    <p class="mt-1 text-2xl font-bold text-slate-900">
                        {{ kpis?.total_workforce ?? 0 }}
                    </p>
                </div>
                <div class="rounded-xl border-2 border-emerald-600 bg-white p-4 shadow-2xs">
                    <p class="text-xs font-medium text-slate-500">Active Confirmed</p>
                    <p class="mt-1 text-2xl font-bold text-emerald-700">
                        {{ kpis?.active_count ?? 0 }}
                        <span class="text-xs font-normal text-slate-500">
                            ({{ activePct }}%)
                        </span>
                    </p>
                </div>
                <div class="rounded-xl border-2 border-blue-600 bg-white p-4 shadow-2xs">
                    <p class="text-xs font-medium text-slate-500">On Probation</p>
                    <p class="mt-1 text-2xl font-bold text-blue-700">
                        {{ kpis?.probation_count ?? 0 }}
                    </p>
                </div>
                <div class="rounded-xl border-2 border-amber-500 bg-white p-4 shadow-2xs">
                    <p class="text-xs font-medium text-slate-500">
                        Separated / Exited
                    </p>
                    <p class="mt-1 text-2xl font-bold text-amber-600">
                        {{ kpis?.separated_count ?? 0 }}
                    </p>
                </div>
                <div class="rounded-xl border-2 border-cyan-500 bg-white p-4 shadow-2xs">
                    <p class="text-xs font-medium text-slate-500">
                        Active Monthly Gross
                    </p>
                    <p class="mt-1 text-xl font-bold text-slate-900">
                        {{ baseCurrency || "USD" }}
                        {{ kpis?.monthly_payroll_total ?? "0.00" }}
                    </p>
                    <p class="text-[11px] text-slate-400">
                        {{ compensationNote || "Across scoped entities" }}
                    </p>
                </div>
            </div>

            <!-- Enterprise Filter & Column Toolbar Card -->
            <Card>
                <CardContent class="pt-5 space-y-4 text-xs">
                    <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-2.5">
                        <div>
                            <Label class="text-[11px] text-slate-500">Report Type</Label>
                            <select
                                v-model="selectedDataset"
                                class="mt-1 w-full rounded-md border border-slate-300 px-2.5 py-2 text-xs font-medium bg-white"
                                @change="applyFilters"
                            >
                                <option
                                    v-for="(label, key) in datasetsMap"
                                    :key="key"
                                    :value="key"
                                >
                                    {{ label }}
                                </option>
                            </select>
                        </div>
                        <div>
                            <Label class="text-[11px] text-slate-500">Search Keyword</Label>
                            <Input
                                v-model="searchFilter"
                                placeholder="Name, ID, country, project..."
                                class="mt-1 h-8 text-xs"
                            />
                        </div>
                        <div>
                            <Label class="text-[11px] text-slate-500">
                                Legal Entity / Country
                            </Label>
                            <select
                                v-model="entityFilter"
                                class="mt-1 w-full rounded-md border border-slate-300 px-2.5 py-2 text-xs bg-white"
                            >
                                <option value="">All Entities</option>
                                <option
                                    v-for="le in legalEntities"
                                    :key="le.id"
                                    :value="le.id"
                                >
                                    {{ le.code }} - {{ le.legal_name }}
                                </option>
                            </select>
                        </div>
                        <div>
                            <Label class="text-[11px] text-slate-500">Department</Label>
                            <select
                                v-model="deptFilter"
                                class="mt-1 w-full rounded-md border border-slate-300 px-2.5 py-2 text-xs bg-white"
                            >
                                <option value="">All Departments</option>
                                <option
                                    v-for="d in departments ?? []"
                                    :key="d.id"
                                    :value="d.name"
                                >
                                    {{ d.name }}
                                </option>
                            </select>
                        </div>
                        <div>
                            <Label class="text-[11px] text-slate-500">
                                Job Title / Role
                            </Label>
                            <select
                                v-model="jobTitleFilter"
                                class="mt-1 w-full rounded-md border border-slate-300 px-2.5 py-2 text-xs bg-white"
                            >
                                <option value="">All Job Titles</option>
                                <option
                                    v-for="jt in jobPositions ?? []"
                                    :key="jt"
                                    :value="jt"
                                >
                                    {{ jt }}
                                </option>
                            </select>
                        </div>
                        <div>
                            <Label class="text-[11px] text-slate-500">Gender</Label>
                            <select
                                v-model="genderFilter"
                                class="mt-1 w-full rounded-md border border-slate-300 px-2.5 py-2 text-xs bg-white"
                            >
                                <option value="">All Genders</option>
                                <option
                                    v-for="g in genderLabels ?? []"
                                    :key="g"
                                    :value="g"
                                >
                                    {{ g }}
                                </option>
                            </select>
                        </div>
                        <div>
                            <Label class="text-[11px] text-slate-500">Branch</Label>
                            <select
                                v-model="branchFilter"
                                class="mt-1 w-full rounded-md border border-slate-300 px-2.5 py-2 text-xs bg-white"
                            >
                                <option value="">All Branches</option>
                                <option
                                    v-for="b in branches ?? []"
                                    :key="b.id"
                                    :value="b.name"
                                >
                                    {{ b.code }} - {{ b.name }}
                                </option>
                            </select>
                        </div>
                        <div>
                            <Label class="text-[11px] text-slate-500">Status</Label>
                            <select
                                v-model="statusFilter"
                                class="mt-1 w-full rounded-md border border-slate-300 px-2.5 py-2 text-xs bg-white"
                            >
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

                    <div class="flex flex-wrap items-center justify-between gap-2 pt-1">
                        <div class="flex flex-wrap items-center gap-2">
                            <button
                                type="button"
                                class="inline-flex items-center gap-1.5 rounded-md border px-3 py-1.5 font-medium transition"
                                :class="
                                    showColumnsPanel
                                        ? 'bg-slate-800 text-white border-slate-800'
                                        : 'bg-white text-slate-700 hover:bg-slate-50'
                                "
                                @click="showColumnsPanel = !showColumnsPanel"
                            >
                                Columns ({{ checkedCols.length }}/{{
                                    availableColumns.length
                                }})
                            </button>
                            <button
                                type="button"
                                class="inline-flex items-center gap-1.5 rounded-md border px-3 py-1.5 font-medium transition"
                                :class="
                                    showGranularPanel
                                        ? 'bg-slate-800 text-white border-slate-800'
                                        : 'bg-white text-slate-700 hover:bg-slate-50'
                                "
                                @click="showGranularPanel = !showGranularPanel"
                            >
                                Date Range &amp; Saved Templates ({{
                                    savedReports.length
                                }})
                            </button>
                        </div>

                        <div class="flex items-center gap-2">
                            <span class="text-slate-400 hidden sm:inline">
                                Filters apply to table, Excel (.xls), CSV, and PDF exports.
                            </span>
                            <Button size="sm" @click="applyFilters">Apply</Button>
                            <Button size="sm" variant="outline" @click="resetFilters">
                                Reset
                            </Button>
                        </div>
                    </div>

                    <div
                        v-if="showGranularPanel"
                        class="rounded-lg border bg-slate-50 p-3.5 space-y-3"
                    >
                        <div class="grid grid-cols-1 md:grid-cols-4 gap-3 items-end">
                            <div>
                                <Label class="text-[11px]">Date From</Label>
                                <Input
                                    v-model="dateFromFilter"
                                    type="date"
                                    class="mt-1 h-8 text-xs bg-white"
                                />
                            </div>
                            <div>
                                <Label class="text-[11px]">Date To</Label>
                                <Input
                                    v-model="dateToFilter"
                                    type="date"
                                    class="mt-1 h-8 text-xs bg-white"
                                />
                            </div>
                            <form
                                class="md:col-span-2 flex gap-2"
                                @submit.prevent="saveTemplate"
                            >
                                <Input
                                    v-model="templateForm.name"
                                    placeholder="Save current filter & column preset..."
                                    class="h-8 text-xs bg-white"
                                    required
                                />
                                <Button type="submit" size="sm" variant="secondary">
                                    Save Preset
                                </Button>
                            </form>
                        </div>

                        <div
                            v-if="savedReports.length > 0"
                            class="flex flex-wrap gap-2 pt-1"
                        >
                            <div
                                v-for="sr in savedReports"
                                :key="sr.id"
                                class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded bg-white border"
                            >
                                <Link
                                    :href="`/reports?dataset=${sr.base_dataset}`"
                                    class="font-medium text-blue-700 hover:underline"
                                >
                                    {{ sr.name }} ({{ sr.base_dataset }})
                                </Link>
                                <button
                                    type="button"
                                    class="text-red-600 font-bold ml-1"
                                    @click="
                                        router.delete(`/reports/templates/${sr.id}`)
                                    "
                                >
                                    ×
                                </button>
                            </div>
                        </div>
                    </div>

                    <div
                        v-if="showColumnsPanel"
                        class="rounded-lg border bg-slate-50 p-3.5 space-y-2.5"
                    >
                        <div class="flex flex-wrap items-center justify-between gap-2">
                            <p class="font-semibold text-slate-800">
                                Check Columns to Include:
                            </p>
                            <div class="flex gap-1.5">
                                <Button
                                    type="button"
                                    size="sm"
                                    variant="outline"
                                    @click="selectAllColumns"
                                >
                                    Select All
                                </Button>
                                <Button
                                    type="button"
                                    size="sm"
                                    variant="outline"
                                    @click="resetDefaultColumns"
                                >
                                    Default Columns
                                </Button>
                                <Button
                                    type="button"
                                    size="sm"
                                    @click="applyFilters"
                                >
                                    Apply Columns
                                </Button>
                            </div>
                        </div>
                        <div
                            class="grid grid-cols-1 sm:grid-cols-2 md:grid-cols-4 gap-2"
                        >
                            <label
                                v-for="col in availableColumns"
                                :key="col"
                                class="flex items-center gap-2 rounded border bg-white px-2.5 py-1.5 cursor-pointer hover:bg-slate-50"
                            >
                                <input
                                    type="checkbox"
                                    :checked="checkedCols.includes(col)"
                                    @change="toggleColumn(col)"
                                />
                                <span class="font-mono text-xs truncate">
                                    {{ col }}
                                </span>
                            </label>
                        </div>
                    </div>
                </CardContent>
            </Card>

            <!-- Optional Pinned Charts Above Table -->
            <AnalyticsChartsTab
                v-if="pinChartsAbove && activeSubTab !== 'charts'"
                :headcount-by-country="headcountByCountry"
                :department-breakdown="departmentBreakdown"
                :job-title-breakdown="jobTitleBreakdown"
                :demographics="demographics"
                :tenure-bands="tenureBands"
                :recruitment-analytics="recruitmentAnalytics"
                :kpis="kpis"
                @drill-down="handleDrillDown"
            />

            <!-- Sub-View Navigation Tabs -->
            <div class="flex flex-wrap gap-1.5 border-b pb-2 text-xs">
                <button
                    type="button"
                    class="rounded-md border px-3 py-2 font-semibold transition"
                    :class="
                        activeSubTab === 'register'
                            ? 'bg-slate-900 text-white border-slate-900'
                            : 'bg-white text-slate-700 hover:bg-slate-50'
                    "
                    @click="activeSubTab = 'register'"
                >
                    Report Register &amp; Exports ({{ paginatedRows.total }})
                </button>
                <button
                    type="button"
                    class="rounded-md border px-3 py-2 font-semibold transition"
                    :class="
                        activeSubTab === 'tenure'
                            ? 'bg-slate-900 text-white border-slate-900'
                            : 'bg-white text-slate-700 hover:bg-slate-50'
                    "
                    @click="activeSubTab = 'tenure'"
                >
                    Tenure, Milestones &amp; Audit ({{ (tenureRows ?? []).length }})
                </button>
                <button
                    type="button"
                    class="rounded-md border px-3 py-2 font-semibold transition"
                    :class="
                        activeSubTab === 'compensation'
                            ? 'bg-slate-900 text-white border-slate-900'
                            : 'bg-white text-slate-700 hover:bg-slate-50'
                    "
                    @click="activeSubTab = 'compensation'"
                >
                    Salary, Promotions &amp; FX Cost ({{ (promotionRaiseEvents ?? []).length }})
                </button>
                <button
                    type="button"
                    class="rounded-md border px-3 py-2 font-semibold transition"
                    :class="
                        activeSubTab === 'charts'
                            ? 'bg-slate-900 text-white border-slate-900'
                            : 'bg-white text-slate-700 hover:bg-slate-50'
                    "
                    @click="activeSubTab = 'charts'"
                >
                    Visual Analytics &amp; Charts
                </button>
                <button
                    type="button"
                    class="rounded-md border px-3 py-2 font-semibold transition"
                    :class="
                        activeSubTab === 'countries'
                            ? 'bg-slate-900 text-white border-slate-900'
                            : 'bg-white text-slate-700 hover:bg-slate-50'
                    "
                    @click="activeSubTab = 'countries'"
                >
                    Country &amp; Entity ({{ (countrySummary ?? []).length }})
                </button>
                <button
                    type="button"
                    class="rounded-md border px-3 py-2 font-semibold transition"
                    :class="
                        activeSubTab === 'departments'
                            ? 'bg-slate-900 text-white border-slate-900'
                            : 'bg-white text-slate-700 hover:bg-slate-50'
                    "
                    @click="activeSubTab = 'departments'"
                >
                    Departments ({{ departmentBreakdown.length }})
                </button>
                <button
                    type="button"
                    class="rounded-md border px-3 py-2 font-semibold transition"
                    :class="
                        activeSubTab === 'titles'
                            ? 'bg-slate-900 text-white border-slate-900'
                            : 'bg-white text-slate-700 hover:bg-slate-50'
                    "
                    @click="activeSubTab = 'titles'"
                >
                    Job Titles / Roles ({{ (jobTitleBreakdown ?? []).length }})
                </button>
                <button
                    type="button"
                    class="rounded-md border px-3 py-2 font-semibold transition"
                    :class="
                        activeSubTab === 'gender'
                            ? 'bg-slate-900 text-white border-slate-900'
                            : 'bg-white text-slate-700 hover:bg-slate-50'
                    "
                    @click="activeSubTab = 'gender'"
                >
                    Gender Wise ({{ demographics.length }})
                </button>
                <button
                    type="button"
                    class="rounded-md border px-3 py-2 font-semibold transition"
                    :class="
                        activeSubTab === 'summary'
                            ? 'bg-slate-900 text-white border-slate-900'
                            : 'bg-white text-slate-700 hover:bg-slate-50'
                    "
                    @click="activeSubTab = 'summary'"
                >
                    Management Summary
                </button>
            </div>

            <!-- SUB-TAB 1: REPORT REGISTER & EXPORTS -->
            <Card v-if="activeSubTab === 'register'">
                <CardHeader
                    class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3"
                >
                    <div class="flex flex-wrap items-center gap-3">
                        <CardTitle class="text-base">
                            {{ datasetsMap[activeDataset] || "Report Register" }}
                        </CardTitle>
                        <Badge variant="secondary">
                            {{ paginatedRows.total }} total
                        </Badge>
                        <div class="flex items-center gap-1.5 text-xs text-slate-600">
                            <span>Show:</span>
                            <select
                                v-model="rowsPerPage"
                                class="rounded border border-slate-300 px-2 py-1 text-xs bg-white"
                                @change="applyFilters"
                            >
                                <option :value="10">10 rows</option>
                                <option :value="15">15 rows</option>
                                <option :value="25">25 rows</option>
                                <option :value="50">50 rows</option>
                                <option :value="100">100 rows</option>
                            </select>
                        </div>
                    </div>

                    <div class="flex flex-wrap items-center gap-2">
                        <a
                            :href="`/reports/export-excel/${activeDataset}?${queryString}`"
                        >
                            <Button
                                size="sm"
                                class="bg-emerald-700 hover:bg-emerald-800 text-white"
                            >
                                Excel (.xls)
                            </Button>
                        </a>
                        <a :href="`/reports/export/${activeDataset}?${queryString}`">
                            <Button size="sm" variant="outline">CSV Export</Button>
                        </a>
                        <Button
                            size="sm"
                            class="bg-blue-600 hover:bg-blue-700 text-white"
                            @click="printReport"
                        >
                            PDF Report
                        </Button>
                    </div>
                </CardHeader>

                <CardContent class="space-y-4 overflow-x-auto">
                    <table
                        v-if="paginatedRows.data.length > 0"
                        class="w-full text-xs text-left border-collapse"
                    >
                        <thead>
                            <tr class="border-b bg-slate-50 text-slate-600">
                                <th
                                    v-for="col in Object.keys(paginatedRows.data[0])"
                                    :key="col"
                                    class="p-2.5 font-semibold uppercase whitespace-nowrap"
                                >
                                    {{ col.replace(/_/g, " ") }}
                                </th>
                            </tr>
                        </thead>
                        <tbody class="divide-y">
                            <tr
                                v-for="(row, idx) in paginatedRows.data"
                                :key="idx"
                                class="hover:bg-slate-50"
                            >
                                <td
                                    v-for="col in Object.keys(paginatedRows.data[0])"
                                    :key="col"
                                    class="p-2.5 whitespace-nowrap"
                                >
                                    <Badge
                                        v-if="col === 'status'"
                                        :variant="
                                            String(row[col]).toLowerCase() === 'active' ||
                                            String(row[col]).toLowerCase() === 'approved' ||
                                            String(row[col]).toLowerCase() === 'finalized'
                                                ? 'default'
                                                : 'secondary'
                                        "
                                    >
                                        {{ row[col] }}
                                    </Badge>
                                    <span v-else class="font-mono text-slate-800">
                                        {{ formatCellValue(row[col]) }}
                                    </span>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                    <p
                        v-else
                        class="text-sm text-slate-500 py-6 text-center"
                    >
                        No records matched your scoped entity access and filter criteria.
                    </p>

                    <div
                        v-if="paginatedRows.last_page > 1"
                        class="flex flex-wrap items-center justify-between gap-2 pt-2 text-xs"
                    >
                        <span class="text-slate-500">
                            Page {{ paginatedRows.current_page }} of
                            {{ paginatedRows.last_page }}
                        </span>
                        <div class="flex flex-wrap gap-1">
                            <template
                                v-for="(lnk, i) in paginatedRows.links"
                                :key="i"
                            >
                                <Link
                                    v-if="lnk.url"
                                    :href="lnk.url"
                                    class="px-2.5 py-1 rounded border"
                                    :class="
                                        lnk.active
                                            ? 'bg-slate-900 text-white'
                                            : 'bg-white text-slate-700 hover:bg-slate-100'
                                    "
                                    v-html="lnk.label"
                                />
                            </template>
                        </div>
                    </div>
                </CardContent>
            </Card>

            <!-- SUB-TAB 2: TENURE, ANNIVERSARIES, BIRTHDAYS & DATA COMPLETENESS AUDIT -->
            <TenureAndAuditTab
                v-if="activeSubTab === 'tenure'"
                :tenure-rows="tenureRows ?? []"
                :tenure-bands="tenureBands ?? []"
                :completeness-summary="completenessSummary"
                :expiry-radar="expiryRadar"
                :per-page="rowsPerPage"
                @open-dataset="openDatasetInRegister"
            />

            <!-- SUB-TAB 2B: INITIAL SALARY, PROMOTIONS (WITH/WITHOUT RAISE) & FX COST -->
            <CompensationProgressionTab
                v-if="activeSubTab === 'compensation' && fxSummary && compensationStats"
                :progression-rows="progressionRows ?? []"
                :event-rows="promotionRaiseEvents ?? []"
                :fx-summary="fxSummary"
                :stats="compensationStats"
                :per-page="rowsPerPage"
                @open-dataset="openDatasetInRegister"
            />

            <!-- SUB-TAB 3: VISUAL ANALYTICS & CHARTS -->
            <AnalyticsChartsTab
                v-if="activeSubTab === 'charts'"
                :headcount-by-country="headcountByCountry"
                :department-breakdown="departmentBreakdown"
                :job-title-breakdown="jobTitleBreakdown"
                :demographics="demographics"
                :tenure-bands="tenureBands"
                :recruitment-analytics="recruitmentAnalytics"
                :kpis="kpis"
                @drill-down="handleDrillDown"
            />

            <!-- SUB-TABS 4–7: PAGINATED COUNTRY/ENTITY, DEPARTMENT, JOB TITLE & GENDER BREAKDOWNS -->
            <WorkforceBreakdownsTab
                v-if="
                    activeSubTab === 'countries' ||
                    activeSubTab === 'departments' ||
                    activeSubTab === 'titles' ||
                    activeSubTab === 'gender'
                "
                :mode="activeSubTab"
                :country-summary="countrySummary ?? []"
                :headcount-by-country="headcountByCountry"
                :department-breakdown="departmentBreakdown"
                :job-title-breakdown="jobTitleBreakdown ?? []"
                :demographics="demographics"
                :per-page="rowsPerPage"
                @drill-down="handleDrillDown"
            />

            <!-- SUB-TAB 8: MANAGEMENT SUMMARY -->
            <Card v-if="activeSubTab === 'summary'">
                <CardHeader>
                    <CardTitle class="text-base">
                        Executive Management Summary (Workforce, Retention &amp; Payroll)
                    </CardTitle>
                </CardHeader>
                <CardContent class="grid grid-cols-1 md:grid-cols-3 gap-4 text-xs">
                    <div class="p-4 rounded-lg border bg-slate-50 space-y-2">
                        <p class="font-bold text-sm text-slate-900">
                            Workforce Stability
                        </p>
                        <p>
                            Total Workforce:
                            <strong>{{ kpis?.total_workforce ?? 0 }}</strong>
                        </p>
                        <p>
                            Active Confirmed:
                            <strong>{{ kpis?.active_count ?? 0 }}</strong>
                        </p>
                        <p>
                            On Probation:
                            <strong>{{ kpis?.probation_count ?? 0 }}</strong>
                        </p>
                        <p>
                            Exited / Separated:
                            <strong>{{ kpis?.separated_count ?? 0 }}</strong>
                        </p>
                    </div>
                    <div class="p-4 rounded-lg border bg-slate-50 space-y-2">
                        <p class="font-bold text-sm text-slate-900">
                            Multi-Country Footprint
                        </p>
                        <p>
                            Operating Countries:
                            <strong>{{ (countrySummary ?? []).length }}</strong>
                        </p>
                        <p>
                            Legal Entities:
                            <strong>{{ headcountByCountry.length }}</strong>
                        </p>
                        <p>
                            Departments / Job Titles:
                            <strong
                                >{{ departmentBreakdown.length }} /
                                {{ (jobTitleBreakdown ?? []).length }}</strong
                            >
                        </p>
                    </div>
                    <div class="p-4 rounded-lg border bg-slate-50 space-y-2">
                        <p class="font-bold text-sm text-slate-900">
                            Compensation &amp; Compliance
                        </p>
                        <p>
                            Monthly Gross Obligation:
                            <strong
                                >{{ baseCurrency || "USD" }}
                                {{ kpis?.monthly_payroll_total ?? "0.00" }}</strong
                            >
                        </p>
                        <p>
                            Promotions (With / Without Raise):
                            <strong
                                >{{ compensationStats?.promotions_with_raise ?? 0 }} /
                                {{ compensationStats?.promotions_without_raise ?? 0 }}</strong
                            >
                        </p>
                        <p>
                            Expired / Expiring Docs (60d):
                            <strong
                                >{{ expiryRadar?.documents_expired ?? 0 }} /
                                {{ expiryRadar?.documents_expiring_60d ?? 0 }}</strong
                            >
                        </p>
                    </div>
                </CardContent>
            </Card>
        </div>
    </AppLayout>
</template>
