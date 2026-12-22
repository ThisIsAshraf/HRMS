<script setup lang="ts">
import { ref, computed } from "vue";
import { Link, router, useForm } from "@inertiajs/vue3";
import {
    Plus,
    Download,
    Upload,
    FileText,
    Eye,
    Trash2,
    Users,
    User as UserIcon,
    X,
} from "@lucide/vue";
import AppLayout from "@/Layouts/AppLayout.vue";
import { useDateTimeFormat } from "@/composables/useDateTimeFormat";
import FileDropzone from "@/components/FileDropzone.vue";
import EmployeeLiveSearchBar from "@/components/Employees/EmployeeLiveSearchBar.vue";
import { Button } from "@/components/ui/button";
import {
    Card,
    CardContent,
    CardDescription,
    CardHeader,
    CardTitle,
} from "@/components/ui/card";
import { Badge } from "@/components/ui/badge";

const props = defineProps<{
    employments: {
        data: Array<{
            id: number;
            uuid: string;
            employee_number: string;
            hire_date: string;
            first_name: string;
            middle_name?: string | null;
            last_name: string | null;
            preferred_name?: string | null;
            work_email?: string | null;
            personal_email?: string | null;
            has_photo?: number | boolean;
            documents_count?: number;
            direct_reports_count?: number;
            is_manager?: number | boolean;
            company_name?: string;
            legal_entity_code: string;
            legal_entity_name: string;
            country_name: string;
            status_code: string;
            status_name: string;
            branch_name: string | null;
            department_name: string | null;
            position_title: string | null;
            manager_employee_number?: string | null;
            manager_first_name?: string | null;
            manager_last_name?: string | null;
        }>;
        current_page: number;
        last_page: number;
        total: number;
        links: Array<{ url: string | null; label: string; active: boolean }>;
    };
    perPage?: number;
    isManagerView?: boolean;
    filterOptions?: {
        departments: Array<{ id: number; name: string }>;
        entities: Array<{ id: number; code: string; legal_name: string }>;
        statuses: Array<{ code: string; name: string }>;
    };
    filters: {
        search: string;
        role?: string;
        department_id?: string;
        legal_entity_id?: string;
        status?: string;
    };
}>();

const { formatDate } = useDateTimeFormat();
const search = ref(props.filters.search ?? "");
const roleFilter = ref(props.filters.role ?? "");
const departmentId = ref(props.filters.department_id ?? "");
const entityId = ref(props.filters.legal_entity_id ?? "");
const statusFilter = ref(props.filters.status ?? "");
const rowsPerPage = ref<number>(props.perPage ?? 15);

const hasActiveFilters = computed(
    () =>
        search.value.trim() !== "" ||
        roleFilter.value !== "" ||
        departmentId.value !== "" ||
        entityId.value !== "" ||
        statusFilter.value !== "",
);

const bulkForm = useForm<{ file: File | null }>({
    file: null,
});

const runSearch = (): void => {
    router.get(
        "/employees",
        {
            search: search.value,
            role: roleFilter.value,
            department_id: departmentId.value,
            legal_entity_id: entityId.value,
            status: statusFilter.value,
            per_page: rowsPerPage.value,
        },
        { preserveState: true, preserveScroll: true, replace: true },
    );
};

const onLiveSearch = (query: string): void => {
    search.value = query;
    runSearch();
};

const clearFilters = (): void => {
    search.value = "";
    roleFilter.value = "";
    departmentId.value = "";
    entityId.value = "";
    statusFilter.value = "";
    runSearch();
};

const submitBulk = (): void => {
    if (!bulkForm.file) return;
    bulkForm.post("/employees/bulk-import", {
        forceFormData: true,
        onSuccess: () => bulkForm.reset("file"),
    });
};

const deleteEmployee = (uuid: string, empNum: string): void => {
    if (confirm(`Archive / delete employee ${empNum}?`)) {
        router.delete(`/employees/${uuid}`);
    }
};
</script>

<template>
    <AppLayout>
        <div class="space-y-6">
            <div class="flex flex-wrap items-center justify-between gap-3">
                <div>
                    <h1
                        class="text-2xl font-bold tracking-tight text-slate-900"
                    >
                        {{
                            isManagerView
                                ? "My Direct & Reporting Team Directory"
                                : "Employee Directory & Bulk Onboarding"
                        }}
                    </h1>
                    <p class="text-sm text-slate-500">
                        Scoped HQ/Subsidiary employments, auto dashboard login
                        provisioning (123456 / 654321 for managers), photo &amp;
                        document vault, and bulk CSV import.
                    </p>
                </div>
                <div
                    v-if="!isManagerView"
                    class="flex flex-wrap items-center gap-2"
                >
                    <a href="/employees/export">
                        <Button variant="outline" size="sm"
                            >Export Employees CSV</Button
                        >
                    </a>
                    <a href="/employees/bulk-template">
                        <Button variant="outline" size="sm">
                            <Download class="w-4 h-4 mr-1.5" />
                            Download CSV Template
                        </Button>
                    </a>
                    <Link href="/employees/create">
                        <Button size="sm">
                            <Plus class="w-4 h-4 mr-1.5" />
                            Onboard Employee / Manager
                        </Button>
                    </Link>
                </div>
            </div>

            <!-- Bulk Employee Import Card with Styled Dropzone -->
            <Card v-if="!isManagerView">
                <CardHeader class="pb-3">
                    <CardTitle class="text-base"
                        >Bulk Employee &amp; Manager Import (CSV)</CardTitle
                    >
                    <CardDescription>
                        Download the updated CSV template (`company_code`,
                        `country_iso2`, `department_name`, `is_manager`,
                        `work_email`, `reporting_manager_emp_no`, etc.).
                        Employee IDs auto-generate by Subsidiary sequence if
                        left blank, and dashboard logins are created
                        automatically (`123456` for staff, `654321` when
                        `is_manager=yes`).
                    </CardDescription>
                </CardHeader>
                <CardContent>
                    <form
                        class="flex flex-col sm:flex-row sm:items-center gap-4"
                        @submit.prevent="submitBulk"
                    >
                        <div class="flex-1 max-w-xl">
                            <FileDropzone
                                v-model="bulkForm.file"
                                accept=".csv,.xlsx,.xls"
                                compact
                                label="Upload Employee Spreadsheet (.xlsx, .xls, .csv)"
                                hint="Supports Excel (.xlsx, .xls) and CSV (.csv)"
                            />
                        </div>
                        <Button
                            type="submit"
                            :disabled="bulkForm.processing || !bulkForm.file"
                        >
                            <Upload class="w-4 h-4 mr-2" />
                            {{
                                bulkForm.processing
                                    ? "Importing..."
                                    : "Import Employees in Bulk"
                            }}
                        </Button>
                    </form>
                </CardContent>
            </Card>

            <!-- Paginated Employee Directory with Live Search, Filters, Manager Badges & Full CRUD -->
            <Card>
                <CardHeader class="space-y-4">
                    <div
                        class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3"
                    >
                        <div class="flex flex-wrap items-center gap-3">
                            <div>
                                <CardTitle class="text-base"
                                    >Employments ({{
                                        employments.total
                                    }}
                                    total)</CardTitle
                                >
                                <p class="text-xs text-slate-500">
                                    Page {{ employments.current_page }} of
                                    {{ employments.last_page }}
                                </p>
                            </div>
                            <div
                                class="flex items-center gap-1.5 text-xs text-slate-600"
                            >
                                <span>Show:</span>
                                <select
                                    v-model="rowsPerPage"
                                    class="rounded border border-slate-300 px-2 py-1 text-xs"
                                    @change="runSearch"
                                >
                                    <option :value="10">10 rows</option>
                                    <option :value="15">15 rows</option>
                                    <option :value="25">25 rows</option>
                                    <option :value="50">50 rows</option>
                                    <option :value="100">100 rows</option>
                                </select>
                            </div>
                        </div>

                        <EmployeeLiveSearchBar
                            v-model="search"
                            :role="roleFilter"
                            :department-id="departmentId"
                            :legal-entity-id="entityId"
                            :status="statusFilter"
                            @search="onLiveSearch"
                        />
                    </div>

                    <!-- Filter Bar: Manager/Employee Role, Department, Entity, Status -->
                    <div
                        class="flex flex-wrap items-center gap-2 pt-2 border-t border-slate-100"
                    >
                        <select
                            v-model="roleFilter"
                            class="rounded-md border border-slate-300 bg-white px-2.5 py-1.5 text-xs font-medium text-slate-700"
                            @change="runSearch"
                        >
                            <option value="">All Roles (Managers &amp; Staff)</option>
                            <option value="manager">Managers Only</option>
                            <option value="employee">Employees Only</option>
                        </select>

                        <select
                            v-model="departmentId"
                            class="rounded-md border border-slate-300 bg-white px-2.5 py-1.5 text-xs text-slate-700"
                            @change="runSearch"
                        >
                            <option value="">All Departments</option>
                            <option
                                v-for="dept in filterOptions?.departments ?? []"
                                :key="dept.id"
                                :value="String(dept.id)"
                            >
                                {{ dept.name }}
                            </option>
                        </select>

                        <select
                            v-model="entityId"
                            class="rounded-md border border-slate-300 bg-white px-2.5 py-1.5 text-xs text-slate-700"
                            @change="runSearch"
                        >
                            <option value="">All Companies / Entities</option>
                            <option
                                v-for="ent in filterOptions?.entities ?? []"
                                :key="ent.id"
                                :value="String(ent.id)"
                            >
                                {{ ent.legal_name }} ({{ ent.code }})
                            </option>
                        </select>

                        <select
                            v-model="statusFilter"
                            class="rounded-md border border-slate-300 bg-white px-2.5 py-1.5 text-xs text-slate-700"
                            @change="runSearch"
                        >
                            <option value="">All Statuses</option>
                            <option
                                v-for="st in filterOptions?.statuses ?? []"
                                :key="st.code"
                                :value="st.code"
                            >
                                {{ st.name }}
                            </option>
                        </select>

                        <Button
                            v-if="hasActiveFilters"
                            type="button"
                            variant="ghost"
                            size="sm"
                            class="text-xs text-slate-500 hover:text-slate-900"
                            @click="clearFilters"
                        >
                            <X class="w-3.5 h-3.5 mr-1" />
                            Clear Filters
                        </Button>
                    </div>
                </CardHeader>

                <CardContent class="space-y-4">
                    <div class="overflow-x-auto">
                        <table class="w-full text-sm text-left">
                            <thead
                                class="border-b text-xs uppercase text-slate-500 bg-slate-50"
                            >
                                <tr>
                                    <th class="py-3 px-3">
                                        Employee &amp; Photo
                                    </th>
                                    <th class="py-3 px-3">Emp #</th>
                                    <th class="py-3 px-3">Type</th>
                                    <th class="py-3 px-3">
                                        Company &amp; Country Entity
                                    </th>
                                    <th class="py-3 px-3">
                                        Branch, Dept &amp; Role
                                    </th>
                                    <th class="py-3 px-3">Reports To</th>
                                    <th class="py-3 px-3">Documents</th>
                                    <th class="py-3 px-3">Status</th>
                                    <th class="py-3 px-3 text-right">
                                        Actions
                                    </th>
                                </tr>
                            </thead>
                            <tbody class="divide-y">
                                <tr
                                    v-for="emp in employments.data"
                                    :key="emp.id"
                                    class="hover:bg-slate-50"
                                >
                                    <td class="py-3 px-3">
                                        <Link
                                            :href="`/employees/${emp.uuid}`"
                                            class="flex items-center gap-3 group"
                                        >
                                            <img
                                                v-if="emp.has_photo"
                                                :src="`/employees/${emp.uuid}/photo`"
                                                :alt="emp.first_name"
                                                class="h-10 w-10 rounded-full object-cover border border-slate-200 shrink-0"
                                            />
                                            <div
                                                v-else
                                                class="h-10 w-10 rounded-full bg-slate-900 text-white flex items-center justify-center text-xs font-bold shrink-0"
                                            >
                                                {{ emp.first_name[0]
                                                }}{{ emp.last_name?.[0] ?? "" }}
                                            </div>
                                            <div class="min-w-0">
                                                <p
                                                    class="font-semibold text-slate-900 group-hover:text-blue-700 group-hover:underline"
                                                >
                                                    {{ emp.first_name }}
                                                    <template v-if="emp.middle_name">
                                                        {{ emp.middle_name }}
                                                    </template>
                                                    {{ emp.last_name }}
                                                </p>
                                                <p
                                                    class="text-[11px] text-slate-500"
                                                >
                                                    Hired: {{ formatDate(emp.hire_date) }}
                                                </p>
                                                <p
                                                    v-if="emp.work_email"
                                                    class="text-[11px] text-slate-500 truncate max-w-[230px]"
                                                    :title="emp.work_email"
                                                >
                                                    {{ emp.work_email }}
                                                </p>
                                                <p
                                                    v-if="
                                                        emp.personal_email &&
                                                        emp.personal_email !==
                                                            emp.work_email
                                                    "
                                                    class="text-[10px] text-emerald-700 truncate max-w-[230px]"
                                                    :title="emp.personal_email"
                                                >
                                                    Personal: {{ emp.personal_email }}
                                                </p>
                                            </div>
                                        </Link>
                                    </td>
                                    <td
                                        class="py-3 px-3 font-mono text-xs font-semibold"
                                    >
                                        {{ emp.employee_number }}
                                    </td>
                                    <td class="py-3 px-3 whitespace-nowrap">
                                        <span
                                            v-if="
                                                Number(
                                                    emp.direct_reports_count ??
                                                        0,
                                                ) > 0
                                            "
                                            class="inline-flex items-center gap-1 rounded-full bg-indigo-50 border border-indigo-200 px-2.5 py-0.5 text-[11px] font-semibold text-indigo-700"
                                        >
                                            <Users class="w-3 h-3" />
                                            Manager ({{
                                                emp.direct_reports_count
                                            }})
                                        </span>
                                        <span
                                            v-else
                                            class="inline-flex items-center gap-1 rounded-full bg-slate-100 border border-slate-200 px-2.5 py-0.5 text-[11px] font-medium text-slate-600"
                                        >
                                            <UserIcon class="w-3 h-3" />
                                            Employee
                                        </span>
                                    </td>
                                    <td class="py-3 px-3 text-xs">
                                        <div
                                            class="font-semibold text-slate-900"
                                        >
                                            {{
                                                emp.company_name ??
                                                emp.legal_entity_name
                                            }}
                                        </div>
                                        <div class="text-slate-500">
                                            {{ emp.country_name }} ({{
                                                emp.legal_entity_code
                                            }})
                                        </div>
                                    </td>
                                    <td class="py-3 px-3 text-xs">
                                        <div class="font-medium text-slate-800">
                                            {{ emp.position_title ?? "—" }}
                                        </div>
                                        <div class="text-slate-500">
                                            {{ emp.branch_name ?? "—" }} ·
                                            {{ emp.department_name ?? "—" }}
                                        </div>
                                    </td>
                                    <td class="py-3 px-3 text-xs">
                                        <template
                                            v-if="emp.manager_first_name"
                                        >
                                            <div
                                                class="font-medium text-slate-800"
                                            >
                                                {{ emp.manager_first_name }}
                                                {{ emp.manager_last_name }}
                                            </div>
                                            <div
                                                class="font-mono text-[11px] text-slate-500"
                                            >
                                                {{ emp.manager_employee_number }}
                                            </div>
                                        </template>
                                        <span v-else class="text-slate-400"
                                            >—</span
                                        >
                                    </td>
                                    <td class="py-3 px-3">
                                        <Link
                                            :href="`/employees/${emp.uuid}?tab=documents`"
                                            class="inline-flex items-center gap-1 rounded-full border border-slate-200 bg-white px-2.5 py-1 text-xs font-medium text-slate-700 hover:bg-slate-100"
                                        >
                                            <FileText
                                                class="w-3.5 h-3.5 text-emerald-600"
                                            />
                                            {{ emp.documents_count ?? 0 }} Docs
                                        </Link>
                                    </td>
                                    <td class="py-3 px-3">
                                        <Badge
                                            :variant="
                                                emp.status_code === 'active'
                                                    ? 'default'
                                                    : 'secondary'
                                            "
                                        >
                                            {{ emp.status_name }}
                                        </Badge>
                                    </td>
                                    <td
                                        class="py-3 px-3 text-right whitespace-nowrap"
                                    >
                                        <div
                                            class="inline-flex items-center gap-1.5"
                                        >
                                            <Link
                                                :href="`/employees/${emp.uuid}`"
                                            >
                                                <Button
                                                    size="sm"
                                                    variant="outline"
                                                >
                                                    <Eye
                                                        class="w-3.5 h-3.5 mr-1"
                                                    />
                                                    360° View / Edit
                                                </Button>
                                            </Link>
                                            <Button
                                                size="sm"
                                                variant="ghost"
                                                class="text-red-600 hover:text-red-700 hover:bg-red-50"
                                                @click="
                                                    deleteEmployee(
                                                        emp.uuid,
                                                        emp.employee_number,
                                                    )
                                                "
                                            >
                                                <Trash2 class="w-3.5 h-3.5" />
                                            </Button>
                                        </div>
                                    </td>
                                </tr>
                                <tr v-if="employments.data.length === 0">
                                    <td
                                        colspan="9"
                                        class="py-8 text-center text-slate-500"
                                    >
                                        No employments found matching your
                                        filters.
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                    </div>

                    <div
                        v-if="employments.last_page > 1"
                        class="flex flex-wrap items-center justify-between gap-2 pt-2 text-xs"
                    >
                        <span class="text-slate-500"
                            >Showing page {{ employments.current_page }} of
                            {{ employments.last_page }} ({{
                                employments.total
                            }}
                            total employees)</span
                        >
                        <div class="flex flex-wrap gap-1">
                            <template
                                v-for="(lnk, idx) in employments.links"
                                :key="idx"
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
        </div>
    </AppLayout>
</template>
