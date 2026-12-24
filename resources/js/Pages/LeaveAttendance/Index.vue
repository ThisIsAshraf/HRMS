<script setup lang="ts">
import { computed, ref , watch } from "vue";
import { Link, router, useForm , usePage } from "@inertiajs/vue3";
import {
    Download,
    Upload,
    Globe,
    Building2,
    MapPin,
    Sparkles,
    UserPlus,
    Search,
} from "@lucide/vue";
import AppLayout from "@/Layouts/AppLayout.vue";
import ModuleSectionSwitcher from "@/components/ModuleSectionSwitcher.vue";
import FileDropzone from "@/components/FileDropzone.vue";
import SearchableSelect from "@/components/SearchableSelect.vue";
import { Button } from "@/components/ui/button";
import { Input } from "@/components/ui/input";
import { Label } from "@/components/ui/label";
import {
    Card,
    CardContent,
    CardDescription,
    CardHeader,
    CardTitle,
} from "@/components/ui/card";
import { Badge } from "@/components/ui/badge";

interface Paginated<T> {
    data: T[];
    current_page: number;
    last_page: number;
    total: number;
    links: Array<{ url: string | null; label: string; active: boolean }>;
}

const props = defineProps<{
    legalEntities: Array<{
        id: number;
        code: string;
        legal_name: string;
        country_name?: string;
    }>;
    branches?: Array<{
        id: number;
        code: string;
        name: string;
        legal_entity_id: number;
        legal_entity_code: string;
    }>;
    employments: Array<{
        id: number;
        employee_number: string;
        first_name: string;
        last_name: string | null;
        legal_entity_id?: number;
        legal_entity_code: string;
        work_timezone: string;
    }>;
    leaveTypes: Array<{ id: number; code: string; name: string }>;
    entitlements: Array<{
        id: number;
        employee_number: string;
        first_name: string;
        last_name?: string | null;
        leave_type_name: string;
        leave_year: number;
        entitled_days: string;
        carried_forward_days: string;
        encashed_days: string;
        used_days: string;
        available_balance_days: string;
    }>;
    encashments: Array<{
        id: number;
        employee_number: string;
        first_name: string;
        leave_type_name: string;
        encashed_days: string;
        payout_amount: string;
        currency_code: string;
    }>;
    leaveRequests: Paginated<{
        id: number;
        uuid: string;
        employee_number: string;
        first_name: string;
        leave_type_name: string;
        start_date: string;
        end_date: string;
        total_days: string;
        status: string;
    }>;
    teamAvailability: Array<{
        id: number;
        employee_number: string;
        first_name: string;
        last_name: string | null;
        leave_type_name: string;
        start_date: string;
        end_date: string;
        total_days: string;
        legal_entity_code: string;
    }>;
    attendanceRecords: Array<{
        id: number;
        employee_number: string;
        first_name: string;
        work_date: string;
        status: string;
        worked_minutes: number;
        late_minutes: number;
    }>;
    corrections: Array<{
        id: number;
        uuid: string;
        employee_number: string;
        first_name: string;
        work_date: string;
        reason: string;
        status: string;
    }>;
    timesheets: Paginated<{
        id: number;
        uuid: string;
        employee_number: string;
        first_name: string;
        period_start_date: string;
        period_end_date: string;
        total_regular_hours: string;
        total_overtime_hours: string;
        status: string;
    }>;
    holidays: Array<{
        id: number;
        holiday_date: string;
        name: string;
        holiday_type: string;
        legal_entity_code: string;
        country_name?: string;
        weekend_days: string;
        scope_level?: string;
        branch_code?: string | null;
        branch_name?: string | null;
    }>;
    shifts: Array<{
        id: number;
        code: string;
        name: string;
        start_time: string;
        end_time: string;
        legal_entity_code: string;
    }>;
    shiftAssignments: Array<{
        id: number;
        employee_number: string;
        first_name: string;
        shift_name: string;
        start_time: string;
        end_time: string;
        effective_from: string;
    }>;
    overtimeRequests: Array<{
        id: number;
        uuid: string;
        employee_number: string;
        first_name: string;
        overtime_date: string;
        requested_hours: string;
        status: string;
    }>;
}>();

const activeSection = ref("leave_requests");

const employmentOptions = computed(() =>
    props.employments.map((e) => ({
        value: e.id,
        label: `${e.employee_number} — ${e.first_name} ${e.last_name ?? ""}`.trim(),
        sublabel: `${e.legal_entity_code} · ${e.work_timezone}`,
    })),
);

const _cfgPage = usePage<{ platformSettings?: Record<string, string> }>();
const _cfg = computed(() => _cfgPage.props.platformSettings ?? {});
const _rawSections = computed(() => [
    {
        key: "leave_requests",
        label: "Leave Requests & Team Calendar",
        count: props.leaveRequests.total,
    },
    {
        key: "balances",
        label: "Leave Quotas, Bulk Upload & Policies",
        count: props.entitlements.length,
    },
    {
        key: "holidays",
        label: "Paid Holidays (Company / Country / Branch)",
        count: props.holidays.length,
    },
    {
        key: "timesheets",
        label: "Timesheets & Overtime",
        count: props.timesheets.total + props.overtimeRequests.length,
    },
    {
        key: "shifts",
        label: "Shifts, Rosters & Attendance Corrections",
        count: props.shifts.length,
    },
]);
const sections = computed(() => _rawSections.value.filter((item) => {
    const req: string[] = [];
    if (req.includes(item.key)) return true;
    return (_cfg.value['leave_tab_' + item.key] ?? '1') === '1';
}));
watch(sections, (list) => {
    if (list.length > 0 && !list.some((item) => item.key === activeSection.value)) {
        activeSection.value = list[0].key;
    }
}, { immediate: true });

// Search filters on tables
const leaveRequestSearch = ref("");
const leaveRequestStatusFilter = ref("");
const filteredLeaveRequests = computed(() => {
    const q = leaveRequestSearch.value.trim().toLowerCase();
    return props.leaveRequests.data.filter((lr) => {
        if (
            leaveRequestStatusFilter.value &&
            lr.status !== leaveRequestStatusFilter.value
        )
            return false;
        if (!q) return true;
        return (
            lr.first_name.toLowerCase().includes(q) ||
            lr.employee_number.toLowerCase().includes(q) ||
            lr.leave_type_name.toLowerCase().includes(q)
        );
    });
});

const entitlementSearch = ref("");
const filteredEntitlements = computed(() => {
    const q = entitlementSearch.value.trim().toLowerCase();
    if (!q) return props.entitlements;
    return props.entitlements.filter(
        (ent) =>
            ent.first_name.toLowerCase().includes(q) ||
            (ent.last_name ?? "").toLowerCase().includes(q) ||
            ent.employee_number.toLowerCase().includes(q) ||
            ent.leave_type_name.toLowerCase().includes(q),
    );
});

// 1. Leave Request Form
const leaveForm = useForm({
    employment_id: props.employments[0]?.id ?? "",
    leave_type_id: props.leaveTypes[0]?.id ?? "",
    start_date: "2026-12-20",
    end_date: "2026-12-21",
    day_portion: "full_day",
    reason: "",
});

// 2A. Individual / Multi-Employee Leave Quota Setup
const selectedQuotaEmployeeIds = ref<Array<string | number>>(
    props.employments[0]?.id ? [props.employments[0].id] : [],
);
const savingMultiQuota = ref(false);
const individualQuotaForm = useForm({
    employment_id: props.employments[0]?.id ?? "",
    leave_type_id: props.leaveTypes[0]?.id ?? "",
    leave_year: 2026,
    entitled_days: 20,
    carried_forward_days: 0,
});

const submitSelectedEmployeeQuotas = (): void => {
    const ids = selectedQuotaEmployeeIds.value
        .map((id) => Number(id))
        .filter((id) => id > 0);
    if (ids.length === 0) return;

    if (ids.length === 1) {
        individualQuotaForm.employment_id = ids[0];
        individualQuotaForm.post("/leave-attendance/quotas/individual");
        return;
    }

    savingMultiQuota.value = true;
    const submitNext = (idx: number): void => {
        if (idx >= ids.length) {
            savingMultiQuota.value = false;
            return;
        }
        router.post(
            "/leave-attendance/quotas/individual",
            {
                employment_id: ids[idx],
                leave_type_id: individualQuotaForm.leave_type_id,
                leave_year: individualQuotaForm.leave_year,
                entitled_days: individualQuotaForm.entitled_days,
                carried_forward_days: individualQuotaForm.carried_forward_days,
            },
            {
                preserveScroll: true,
                onFinish: () => submitNext(idx + 1),
            },
        );
    };
    submitNext(0);
};

// 2B. Bulk CSV Leave Quota Upload Form
const bulkQuotaForm = useForm<{ file: File | null }>({ file: null });
const submitBulkQuotas = (): void => {
    if (!bulkQuotaForm.file) return;
    bulkQuotaForm.post("/leave-attendance/quotas/bulk-import", {
        forceFormData: true,
        onSuccess: () => bulkQuotaForm.reset("file"),
    });
};

// 2C. Country / Entity Policy Auto-Allocate
const policyForm = useForm({
    legal_entity_id: props.legalEntities[0]?.id ?? "",
    leave_type_id: props.leaveTypes[0]?.id ?? "",
    code: "POL-AL-2026",
    name: "Annual Leave 2026",
    annual_entitlement_days: 20,
    allow_carry_forward: true,
    max_carry_forward_days: 5,
    leave_year: 2026,
});

// 3. Multi-Scope Paid Holidays (Company-Wide / Country / Branch-Only)
const holidayForm = useForm({
    scope_level: "country",
    legal_entity_id: props.legalEntities[0]?.id ?? "",
    branch_id: props.branches?.[0]?.id ?? "",
    calendar_year: 2026,
    weekend_days: "friday,saturday",
    holiday_date: "2026-12-16",
    name: "Victory Day Paid Holiday",
    holiday_type: "national",
});

const filteredHolidayBranches = computed(() =>
    (props.branches ?? []).filter(
        (b) => b.legal_entity_id === Number(holidayForm.legal_entity_id),
    ),
);

const presetPackForm = useForm({
    legal_entity_id: props.legalEntities[0]?.id ?? "",
    calendar_year: 2026,
});

const bulkHolidayForm = useForm<{ file: File | null }>({ file: null });
const submitBulkHolidays = (): void => {
    if (!bulkHolidayForm.file) return;
    bulkHolidayForm.post("/leave-attendance/holidays/bulk-import", {
        forceFormData: true,
        onSuccess: () => bulkHolidayForm.reset("file"),
    });
};

const holidayScopeFilter = ref<"all" | "company" | "country" | "branch">("all");
const holidaySearch = ref("");
const visibleHolidays = computed(() => {
    const q = holidaySearch.value.trim().toLowerCase();
    return props.holidays.filter((h) => {
        if (
            holidayScopeFilter.value !== "all" &&
            (h.scope_level ?? "country") !== holidayScopeFilter.value
        ) {
            return false;
        }
        if (!q) return true;
        return (
            h.name.toLowerCase().includes(q) ||
            h.holiday_date.includes(q) ||
            (h.legal_entity_code ?? "").toLowerCase().includes(q)
        );
    });
});

// 4. Shifts, Timesheets & Overtime
const shiftForm = useForm({
    legal_entity_id: props.legalEntities[0]?.id ?? "",
    code: "SH-DAY",
    name: "Standard Day Shift",
    start_time: "09:00:00",
    end_time: "18:00:00",
    grace_late_minutes: 15,
});

const assignShiftForm = useForm({
    employment_id: props.employments[0]?.id ?? "",
    shift_id: props.shifts[0]?.id ?? "",
    effective_from: "2026-01-01",
});

const correctionForm = useForm({
    employment_id: props.employments[0]?.id ?? "",
    work_date: "2026-12-10",
    requested_clock_in_utc: "2026-12-10 03:00:00",
    requested_clock_out_utc: "2026-12-10 12:00:00",
    reason: "Biometric terminal offline during morning entry",
});

const timesheetForm = useForm({
    employment_id: props.employments[0]?.id ?? "",
    period_start_date: "2026-12-07",
    period_end_date: "2026-12-13",
    total_regular_hours: 40,
    total_overtime_hours: 2,
});

const otForm = useForm({
    employment_id: props.employments[0]?.id ?? "",
    overtime_date: "2026-12-12",
    requested_hours: 3,
    reason: "Production release cutover window",
});

const clockPunch = (action: "clock_in" | "clock_out"): void => {
    if (!leaveForm.employment_id) return;
    router.post("/leave-attendance/clock", {
        employment_id: leaveForm.employment_id,
        action,
    });
};
</script>

<template>
    <AppLayout>
        <div class="space-y-5">
            <div class="flex flex-wrap items-center justify-between gap-3">
                <div>
                    <h1
                        class="text-2xl font-bold tracking-tight text-slate-900"
                    >
                        Leave, Attendance, Shifts & Multi-Country Holidays
                    </h1>
                    <p class="text-sm text-slate-500">
                        Configure per-employee or bulk CSV leave quotas,
                        Company/Country/Branch paid holidays, shifts, and
                        timesheets.
                    </p>
                </div>
                <div class="flex gap-2">
                    <Button size="sm" @click="clockPunch('clock_in')"
                        >Clock In (UTC + Local)</Button
                    >
                    <Button
                        size="sm"
                        variant="outline"
                        @click="clockPunch('clock_out')"
                        >Clock Out</Button
                    >
                </div>
            </div>

            <ModuleSectionSwitcher
                v-model="activeSection"
                title="Select Leave / Attendance Module"
                :sections="sections"
            />

            <!-- 1. LEAVE REQUESTS & TEAM CALENDAR -->
            <Card v-if="activeSection === 'leave_requests'">
                <CardHeader>
                    <CardTitle class="text-base"
                        >Leave Applications ({{ leaveRequests.total }}) & Team
                        Availability Calendar</CardTitle
                    >
                    <CardDescription
                        >Automatically deducts weekends and Company + Country +
                        Branch-specific paid holidays from working day
                        counts.</CardDescription
                    >
                </CardHeader>
                <CardContent class="space-y-4 text-xs">
                    <form
                        v-if="employments.length > 0"
                        class="grid grid-cols-1 md:grid-cols-12 gap-2 border-b pb-4 items-center"
                        @submit.prevent="
                            leaveForm.post('/leave-attendance/requests')
                        "
                    >
                        <div class="md:col-span-4">
                            <SearchableSelect
                                v-model="leaveForm.employment_id"
                                :options="employmentOptions"
                                placeholder="Search employee # or name..."
                                search-placeholder="Type employee # or name..."
                            />
                        </div>
                        <select
                            v-model="leaveForm.leave_type_id"
                            class="md:col-span-3 rounded-md border border-slate-300 px-2 py-2"
                        >
                            <option
                                v-for="lt in leaveTypes"
                                :key="lt.id"
                                :value="lt.id"
                            >
                                {{ lt.name }}
                            </option>
                        </select>
                        <Input
                            v-model="leaveForm.start_date"
                            type="date"
                            class="md:col-span-2"
                            required
                        />
                        <Input
                            v-model="leaveForm.end_date"
                            type="date"
                            class="md:col-span-2"
                            required
                        />
                        <Button type="submit" class="md:col-span-1"
                            >Submit</Button
                        >
                    </form>
                    <div
                        v-else
                        class="rounded-lg border border-amber-200 bg-amber-50 p-3 text-amber-900"
                    >
                        No employees found in your authorized scope yet.
                        <Link
                            href="/employees/create"
                            class="font-semibold underline"
                            >Onboard an employee</Link
                        >
                        or
                        <Link href="/employees" class="font-semibold underline"
                            >bulk import via CSV</Link
                        >
                        first.
                    </div>

                    <div class="flex flex-wrap items-center gap-2">
                        <div class="relative flex-1 min-w-52">
                            <Search
                                class="w-3.5 h-3.5 text-slate-400 absolute left-2.5 top-2"
                            />
                            <Input
                                v-model="leaveRequestSearch"
                                placeholder="Search leave requests by employee or type..."
                                class="pl-8 h-8 text-xs"
                            />
                        </div>
                        <select
                            v-model="leaveRequestStatusFilter"
                            class="h-8 rounded-md border border-slate-300 px-2 text-xs bg-white"
                        >
                            <option value="">All Statuses</option>
                            <option value="pending">Pending</option>
                            <option value="approved">Approved</option>
                            <option value="rejected">Rejected</option>
                        </select>
                    </div>

                    <div class="space-y-2">
                        <div
                            v-for="lr in filteredLeaveRequests"
                            :key="lr.uuid"
                            class="p-2.5 rounded bg-slate-50 border flex items-center justify-between"
                        >
                            <div>
                                <p class="font-semibold">
                                    {{ lr.first_name }} ({{
                                        lr.employee_number
                                    }}) · {{ lr.leave_type_name }}
                                </p>
                                <p class="text-slate-500">
                                    {{ lr.start_date }} → {{ lr.end_date }} ({{
                                        lr.total_days
                                    }}
                                    working days)
                                </p>
                            </div>
                            <div class="flex items-center gap-1.5">
                                <Badge>{{ lr.status }}</Badge>
                                <Button
                                    v-if="lr.status === 'pending'"
                                    size="sm"
                                    @click="
                                        router.post(
                                            `/leave-attendance/requests/${lr.uuid}/decide`,
                                            { decision: 'approved' },
                                        )
                                    "
                                    >Approve</Button
                                >
                            </div>
                        </div>
                    </div>

                    <div
                        v-if="leaveRequests.last_page > 1"
                        class="flex flex-wrap gap-1 pt-2"
                    >
                        <template
                            v-for="(lnk, i) in leaveRequests.links"
                            :key="i"
                        >
                            <Link
                                v-if="lnk.url"
                                :href="lnk.url"
                                class="px-2.5 py-1 rounded border"
                                :class="
                                    lnk.active
                                        ? 'bg-slate-900 text-white'
                                        : 'bg-white'
                                "
                                v-html="lnk.label"
                            />
                        </template>
                    </div>
                </CardContent>
            </Card>

            <!-- 2. PER-EMPLOYEE / MULTI-EMPLOYEE LEAVE QUOTAS, BULK CSV UPLOAD & ENTITY POLICIES -->
            <div v-if="activeSection === 'balances'" class="space-y-5">
                <div class="grid grid-cols-1 lg:grid-cols-3 gap-5 text-xs">
                    <!-- 2A. Individual or Multi-Select Employee Leave Quota Setup -->
                    <Card>
                        <CardHeader class="pb-2">
                            <CardTitle class="text-sm flex items-center gap-1.5"
                                ><UserPlus class="w-4 h-4 text-blue-600" /> 1.
                                Configure Employee Leave (Single or
                                Multi-Select)</CardTitle
                            >
                            <CardDescription
                                >Search and select one or multiple employees to
                                assign annual + carry-forward
                                days.</CardDescription
                            >
                        </CardHeader>
                        <CardContent>
                            <form
                                class="space-y-2.5"
                                @submit.prevent="submitSelectedEmployeeQuotas"
                            >
                                <div>
                                    <Label class="text-[11px]"
                                        >Select Employee(s) *</Label
                                    >
                                    <div class="mt-1">
                                        <SearchableSelect
                                            v-model="selectedQuotaEmployeeIds"
                                            :options="employmentOptions"
                                            multiple
                                            placeholder="Search & select 1 or more employees..."
                                            search-placeholder="Type employee # or name..."
                                        />
                                    </div>
                                </div>
                                <div class="grid grid-cols-1 sm:grid-cols-2 gap-2">
                                    <div>
                                        <Label class="text-[11px]"
                                            >Leave Type *</Label
                                        >
                                        <select
                                            v-model="
                                                individualQuotaForm.leave_type_id
                                            "
                                            class="mt-1 w-full rounded-md border border-slate-300 px-2 py-1.5"
                                            required
                                        >
                                            <option
                                                v-for="lt in leaveTypes"
                                                :key="lt.id"
                                                :value="lt.id"
                                            >
                                                {{ lt.name }} ({{ lt.code }})
                                            </option>
                                        </select>
                                    </div>
                                    <div>
                                        <Label class="text-[11px]"
                                            >Year *</Label
                                        >
                                        <Input
                                            v-model="
                                                individualQuotaForm.leave_year
                                            "
                                            type="number"
                                            class="mt-1 h-8 text-xs"
                                            required
                                        />
                                    </div>
                                </div>
                                <div class="grid grid-cols-1 sm:grid-cols-2 gap-2">
                                    <div>
                                        <Label class="text-[11px]"
                                            >Entitled Days *</Label
                                        >
                                        <Input
                                            v-model="
                                                individualQuotaForm.entitled_days
                                            "
                                            type="number"
                                            step="0.5"
                                            class="mt-1 h-8 text-xs"
                                            required
                                        />
                                    </div>
                                    <div>
                                        <Label class="text-[11px]"
                                            >Carried Forward</Label
                                        >
                                        <Input
                                            v-model="
                                                individualQuotaForm.carried_forward_days
                                            "
                                            type="number"
                                            step="0.5"
                                            class="mt-1 h-8 text-xs"
                                        />
                                    </div>
                                </div>
                                <Button
                                    type="submit"
                                    size="sm"
                                    class="w-full"
                                    :disabled="
                                        selectedQuotaEmployeeIds.length === 0 ||
                                        savingMultiQuota ||
                                        individualQuotaForm.processing
                                    "
                                >
                                    {{
                                        savingMultiQuota
                                            ? "Assigning Quotas..."
                                            : `Save Quota for ${selectedQuotaEmployeeIds.length} Employee(s)`
                                    }}
                                </Button>
                            </form>
                        </CardContent>
                    </Card>

                    <!-- 2B. Bulk Upload Employee Leave Balances via CSV -->
                    <Card>
                        <CardHeader class="pb-2">
                            <div
                                class="flex items-center justify-between gap-2"
                            >
                                <CardTitle
                                    class="text-sm flex items-center gap-1.5"
                                    ><Upload class="w-4 h-4 text-emerald-600" />
                                    2. Bulk Upload Leave Quotas (CSV)</CardTitle
                                >
                                <a
                                    href="/leave-attendance/quotas/template"
                                    class="text-blue-600 hover:underline font-medium inline-flex items-center gap-1"
                                >
                                    <Download class="w-3.5 h-3.5" /> CSV
                                    Template
                                </a>
                            </div>
                            <CardDescription
                                >Upload annual & carry-forward balances for
                                multiple employees across countries at
                                once.</CardDescription
                            >
                        </CardHeader>
                        <CardContent>
                            <form
                                class="space-y-3"
                                @submit.prevent="submitBulkQuotas"
                            >
                                <FileDropzone
                                    v-model="bulkQuotaForm.file"
                                    accept=".csv,text/csv"
                                    label="Drop Employee Leave Quotas CSV"
                                    hint="Columns: employee_number, leave_type_code, leave_year, entitled_days, carried_forward_days"
                                    compact
                                    required
                                />
                                <Button
                                    type="submit"
                                    size="sm"
                                    class="w-full"
                                    :disabled="
                                        bulkQuotaForm.processing ||
                                        !bulkQuotaForm.file
                                    "
                                >
                                    Upload & Apply Leave Quotas
                                </Button>
                            </form>
                        </CardContent>
                    </Card>

                    <!-- 2C. Country / Legal Entity Policy Auto-Allocation -->
                    <Card>
                        <CardHeader class="pb-2">
                            <CardTitle class="text-sm flex items-center gap-1.5"
                                ><Building2 class="w-4 h-4 text-purple-600" />
                                3. Country Policy Auto-Allocate</CardTitle
                            >
                            <CardDescription
                                >Publish a statutory policy and allocate days to
                                every employee in that country
                                entity.</CardDescription
                            >
                        </CardHeader>
                        <CardContent>
                            <form
                                class="space-y-2.5"
                                @submit.prevent="
                                    policyForm.post(
                                        '/leave-attendance/policies',
                                    )
                                "
                            >
                                <div>
                                    <Label class="text-[11px]"
                                        >Country / Legal Entity *</Label
                                    >
                                    <select
                                        v-model="policyForm.legal_entity_id"
                                        class="mt-1 w-full rounded-md border border-slate-300 px-2 py-1.5"
                                    >
                                        <option
                                            v-for="le in legalEntities"
                                            :key="le.id"
                                            :value="le.id"
                                        >
                                            {{ le.code }} - {{ le.legal_name }}
                                        </option>
                                    </select>
                                </div>
                                <div class="grid grid-cols-1 sm:grid-cols-2 gap-2">
                                    <div>
                                        <Label class="text-[11px]"
                                            >Leave Type</Label
                                        >
                                        <select
                                            v-model="policyForm.leave_type_id"
                                            class="mt-1 w-full rounded-md border border-slate-300 px-2 py-1.5"
                                        >
                                            <option
                                                v-for="lt in leaveTypes"
                                                :key="lt.id"
                                                :value="lt.id"
                                            >
                                                {{ lt.name }}
                                            </option>
                                        </select>
                                    </div>
                                    <div>
                                        <Label class="text-[11px]"
                                            >Days / Year</Label
                                        >
                                        <Input
                                            v-model="
                                                policyForm.annual_entitlement_days
                                            "
                                            type="number"
                                            step="0.5"
                                            class="mt-1 h-8 text-xs"
                                            required
                                        />
                                    </div>
                                </div>
                                <div class="grid grid-cols-1 sm:grid-cols-2 gap-2">
                                    <Input
                                        v-model="policyForm.code"
                                        placeholder="POL-AL-2026"
                                        class="h-8 text-xs"
                                        required
                                    />
                                    <Input
                                        v-model="policyForm.leave_year"
                                        type="number"
                                        class="h-8 text-xs"
                                        required
                                    />
                                </div>
                                <Button
                                    type="submit"
                                    size="sm"
                                    variant="secondary"
                                    class="w-full"
                                    >Publish & Allocate to All Entity
                                    Staff</Button
                                >
                            </form>
                        </CardContent>
                    </Card>
                </div>

                <!-- Employee Leave Ledger Table -->
                <Card>
                    <CardHeader
                        class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-2"
                    >
                        <div>
                            <CardTitle class="text-base"
                                >Employee Leave Entitlements & Balances ({{
                                    filteredEntitlements.length
                                }})</CardTitle
                            >
                            <CardDescription
                                >Double-entry leave ledger showing Entitled,
                                Carried Forward, Used, Encashed, and Available
                                days.</CardDescription
                            >
                        </div>
                        <div class="relative w-64">
                            <Search
                                class="w-3.5 h-3.5 text-slate-400 absolute left-2.5 top-2"
                            />
                            <Input
                                v-model="entitlementSearch"
                                placeholder="Search employee or leave type..."
                                class="pl-8 h-8 text-xs"
                            />
                        </div>
                    </CardHeader>
                    <CardContent class="overflow-x-auto text-xs">
                        <table
                            v-if="filteredEntitlements.length > 0"
                            class="w-full text-left"
                        >
                            <thead class="border-b bg-slate-50 text-slate-500">
                                <tr>
                                    <th class="p-2.5">Employee</th>
                                    <th class="p-2.5">Leave Type</th>
                                    <th class="p-2.5">Year</th>
                                    <th class="p-2.5 text-right">Entitled</th>
                                    <th class="p-2.5 text-right">Carry-Fwd</th>
                                    <th class="p-2.5 text-right">Used</th>
                                    <th class="p-2.5 text-right">Encashed</th>
                                    <th class="p-2.5 text-right">Available</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y">
                                <tr
                                    v-for="ent in filteredEntitlements"
                                    :key="ent.id"
                                >
                                    <td class="p-2.5 font-semibold">
                                        {{ ent.first_name }}
                                        {{ ent.last_name ?? "" }}
                                        <span
                                            class="font-mono font-normal text-slate-500"
                                            >({{ ent.employee_number }})</span
                                        >
                                    </td>
                                    <td class="p-2.5">
                                        {{ ent.leave_type_name }}
                                    </td>
                                    <td class="p-2.5 font-mono">
                                        {{ ent.leave_year }}
                                    </td>
                                    <td class="p-2.5 text-right font-mono">
                                        {{ ent.entitled_days }}d
                                    </td>
                                    <td
                                        class="p-2.5 text-right font-mono text-blue-700"
                                    >
                                        {{ ent.carried_forward_days }}d
                                    </td>
                                    <td
                                        class="p-2.5 text-right font-mono text-amber-700"
                                    >
                                        {{ ent.used_days }}d
                                    </td>
                                    <td class="p-2.5 text-right font-mono">
                                        {{ ent.encashed_days }}d
                                    </td>
                                    <td
                                        class="p-2.5 text-right font-mono font-bold text-emerald-700"
                                    >
                                        {{ ent.available_balance_days }}d
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                        <p v-else class="text-slate-500 py-4">
                            No employee leave quotas match your filter yet.
                        </p>
                    </CardContent>
                </Card>
            </div>

            <!-- 3. MULTI-SCOPE PAID HOLIDAYS (COMPANY-WIDE / COUNTRY / BRANCH-ONLY + CSV + PRESETS) -->
            <div v-if="activeSection === 'holidays'" class="space-y-5 text-xs">
                <div class="grid grid-cols-1 lg:grid-cols-3 gap-5">
                    <!-- 3A. Add Company / Country / Branch Paid Holiday -->
                    <Card class="lg:col-span-2">
                        <CardHeader class="pb-2">
                            <CardTitle class="text-base"
                                >Add Paid Holiday (Company-Wide, Country/Entity,
                                or Branch-Only)</CardTitle
                            >
                            <CardDescription
                                >Working-day calculations automatically merge
                                Company-Wide + Country + Branch holidays and
                                respect each country's weekend
                                days.</CardDescription
                            >
                        </CardHeader>
                        <CardContent>
                            <form
                                class="space-y-3"
                                @submit.prevent="
                                    holidayForm.post(
                                        '/leave-attendance/holidays',
                                    )
                                "
                            >
                                <div
                                    class="grid grid-cols-1 sm:grid-cols-3 gap-3"
                                >
                                    <div>
                                        <Label class="text-[11px]"
                                            >Applicability Scope *</Label
                                        >
                                        <select
                                            v-model="holidayForm.scope_level"
                                            class="mt-1 w-full rounded-md border border-slate-300 px-2.5 py-2 font-medium"
                                        >
                                            <option value="company">
                                                🌐 Company-Wide (All Countries &
                                                Branches)
                                            </option>
                                            <option value="country">
                                                🏳️ Country / Legal Entity Only
                                            </option>
                                            <option value="branch">
                                                📍 Specific Branch Only
                                            </option>
                                        </select>
                                    </div>
                                    <div
                                        v-if="
                                            holidayForm.scope_level !==
                                            'company'
                                        "
                                    >
                                        <Label class="text-[11px]"
                                            >Country / Legal Entity *</Label
                                        >
                                        <select
                                            v-model="
                                                holidayForm.legal_entity_id
                                            "
                                            class="mt-1 w-full rounded-md border border-slate-300 px-2.5 py-2"
                                        >
                                            <option
                                                v-for="le in legalEntities"
                                                :key="le.id"
                                                :value="le.id"
                                            >
                                                {{ le.code }} —
                                                {{
                                                    le.country_name ??
                                                    le.legal_name
                                                }}
                                            </option>
                                        </select>
                                    </div>
                                    <div
                                        v-if="
                                            holidayForm.scope_level === 'branch'
                                        "
                                    >
                                        <Label class="text-[11px]"
                                            >Target Branch *</Label
                                        >
                                        <select
                                            v-model="holidayForm.branch_id"
                                            class="mt-1 w-full rounded-md border border-slate-300 px-2.5 py-2"
                                            required
                                        >
                                            <option
                                                v-for="br in filteredHolidayBranches"
                                                :key="br.id"
                                                :value="br.id"
                                            >
                                                {{ br.code }} — {{ br.name }}
                                            </option>
                                        </select>
                                    </div>
                                </div>

                                <div
                                    class="grid grid-cols-1 sm:grid-cols-4 gap-3"
                                >
                                    <div>
                                        <Label class="text-[11px]"
                                            >Holiday Date *</Label
                                        >
                                        <Input
                                            v-model="holidayForm.holiday_date"
                                            type="date"
                                            class="mt-1 h-8 text-xs"
                                            required
                                        />
                                    </div>
                                    <div>
                                        <Label class="text-[11px]"
                                            >Holiday Name *</Label
                                        >
                                        <Input
                                            v-model="holidayForm.name"
                                            placeholder="e.g. Independence Day"
                                            class="mt-1 h-8 text-xs"
                                            required
                                        />
                                    </div>
                                    <div>
                                        <Label class="text-[11px]"
                                            >Category</Label
                                        >
                                        <select
                                            v-model="holidayForm.holiday_type"
                                            class="mt-1 w-full rounded-md border border-slate-300 px-2 py-1.5"
                                        >
                                            <option value="national">
                                                National / Statutory
                                            </option>
                                            <option value="religious">
                                                Religious / Cultural
                                            </option>
                                            <option value="company">
                                                Company Paid Holiday
                                            </option>
                                        </select>
                                    </div>
                                    <div>
                                        <Label class="text-[11px]"
                                            >Weekend Days</Label
                                        >
                                        <select
                                            v-model="holidayForm.weekend_days"
                                            class="mt-1 w-full rounded-md border border-slate-300 px-2 py-1.5"
                                        >
                                            <option value="saturday,sunday">
                                                Saturday, Sunday
                                                (US/PH/IN/LATAM)
                                            </option>
                                            <option value="friday,saturday">
                                                Friday, Saturday (Bangladesh/ME)
                                            </option>
                                            <option value="sunday">
                                                Sunday Only
                                            </option>
                                        </select>
                                    </div>
                                </div>

                                <Button type="submit" size="sm"
                                    >Save Paid Holiday</Button
                                >
                            </form>
                        </CardContent>
                    </Card>

                    <!-- 3B. 1-Click Country Holiday Pack & Bulk CSV Upload -->
                    <Card>
                        <CardHeader class="pb-2">
                            <div class="flex items-center justify-between">
                                <CardTitle
                                    class="text-sm flex items-center gap-1.5"
                                    ><Sparkles class="w-4 h-4 text-amber-500" />
                                    Quick Load & Bulk CSV</CardTitle
                                >
                                <a
                                    href="/leave-attendance/holidays/template"
                                    class="text-blue-600 hover:underline font-medium inline-flex items-center gap-1"
                                >
                                    <Download class="w-3.5 h-3.5" /> CSV
                                    Template
                                </a>
                            </div>
                        </CardHeader>
                        <CardContent class="space-y-4">
                            <form
                                class="space-y-2 border-b pb-3"
                                @submit.prevent="
                                    presetPackForm.post(
                                        '/leave-attendance/holidays/preset-pack',
                                    )
                                "
                            >
                                <Label class="text-[11px] font-semibold"
                                    >1-Click Country Statutory Holiday
                                    Pack</Label
                                >
                                <div class="flex gap-2">
                                    <select
                                        v-model="presetPackForm.legal_entity_id"
                                        class="flex-1 rounded-md border border-slate-300 px-2 py-1.5"
                                    >
                                        <option
                                            v-for="le in legalEntities"
                                            :key="le.id"
                                            :value="le.id"
                                        >
                                            {{ le.code }} ({{
                                                le.country_name ??
                                                le.legal_name
                                            }})
                                        </option>
                                    </select>
                                    <Input
                                        v-model="presetPackForm.calendar_year"
                                        type="number"
                                        class="w-20 h-8 text-xs"
                                    />
                                </div>
                                <Button
                                    type="submit"
                                    size="sm"
                                    variant="secondary"
                                    class="w-full"
                                    >Load Statutory Country Holidays</Button
                                >
                            </form>

                            <form
                                class="space-y-2"
                                @submit.prevent="submitBulkHolidays"
                            >
                                <FileDropzone
                                    v-model="bulkHolidayForm.file"
                                    accept=".csv,text/csv"
                                    label="Bulk Upload Multi-Country Holidays CSV"
                                    hint="Supports company, country, and branch-only holidays"
                                    compact
                                    required
                                />
                                <Button
                                    type="submit"
                                    size="sm"
                                    class="w-full"
                                    :disabled="
                                        bulkHolidayForm.processing ||
                                        !bulkHolidayForm.file
                                    "
                                >
                                    Import Holidays CSV
                                </Button>
                            </form>
                        </CardContent>
                    </Card>
                </div>

                <!-- Holiday Register with Scope Filter Pills & Search -->
                <Card>
                    <CardHeader
                        class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-2"
                    >
                        <CardTitle class="text-base"
                            >Configured Paid Holidays & Weekend Rules ({{
                                visibleHolidays.length
                            }})</CardTitle
                        >
                        <div class="flex flex-wrap items-center gap-1.5">
                            <div class="relative w-48">
                                <Search
                                    class="w-3.5 h-3.5 text-slate-400 absolute left-2.5 top-2"
                                />
                                <Input
                                    v-model="holidaySearch"
                                    placeholder="Search holiday..."
                                    class="pl-8 h-7 text-xs"
                                />
                            </div>
                            <button
                                type="button"
                                class="px-2.5 py-1 rounded border font-medium"
                                :class="
                                    holidayScopeFilter === 'all'
                                        ? 'bg-slate-900 text-white'
                                        : 'bg-white'
                                "
                                @click="holidayScopeFilter = 'all'"
                            >
                                All ({{ holidays.length }})
                            </button>
                            <button
                                type="button"
                                class="px-2.5 py-1 rounded border font-medium"
                                :class="
                                    holidayScopeFilter === 'company'
                                        ? 'bg-slate-900 text-white'
                                        : 'bg-white'
                                "
                                @click="holidayScopeFilter = 'company'"
                            >
                                🌐 Company-Wide
                            </button>
                            <button
                                type="button"
                                class="px-2.5 py-1 rounded border font-medium"
                                :class="
                                    holidayScopeFilter === 'country'
                                        ? 'bg-slate-900 text-white'
                                        : 'bg-white'
                                "
                                @click="holidayScopeFilter = 'country'"
                            >
                                🏳️ Country / Entity
                            </button>
                            <button
                                type="button"
                                class="px-2.5 py-1 rounded border font-medium"
                                :class="
                                    holidayScopeFilter === 'branch'
                                        ? 'bg-slate-900 text-white'
                                        : 'bg-white'
                                "
                                @click="holidayScopeFilter = 'branch'"
                            >
                                📍 Branch-Only
                            </button>
                        </div>
                    </CardHeader>
                    <CardContent class="overflow-x-auto">
                        <table
                            v-if="visibleHolidays.length > 0"
                            class="w-full text-left"
                        >
                            <thead class="border-b bg-slate-50 text-slate-500">
                                <tr>
                                    <th class="p-2.5">Date</th>
                                    <th class="p-2.5">Holiday Name</th>
                                    <th class="p-2.5">Scope / Applicability</th>
                                    <th class="p-2.5">Category</th>
                                    <th class="p-2.5">Weekend Days</th>
                                    <th class="p-2.5 text-right">Action</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y">
                                <tr v-for="h in visibleHolidays" :key="h.id">
                                    <td class="p-2.5 font-mono font-semibold">
                                        {{ h.holiday_date }}
                                    </td>
                                    <td class="p-2.5 font-medium">
                                        {{ h.name }}
                                    </td>
                                    <td class="p-2.5">
                                        <Badge
                                            v-if="
                                                (h.scope_level ?? 'country') ===
                                                'company'
                                            "
                                            class="bg-purple-700 text-white"
                                        >
                                            <Globe class="w-3 h-3 mr-1" />
                                            Company-Wide (All)
                                        </Badge>
                                        <Badge
                                            v-else-if="
                                                (h.scope_level ?? 'country') ===
                                                'branch'
                                            "
                                            class="bg-amber-600 text-white"
                                        >
                                            <MapPin class="w-3 h-3 mr-1" />
                                            Branch:
                                            {{
                                                h.branch_code ?? h.branch_name
                                            }}
                                            ({{ h.legal_entity_code }})
                                        </Badge>
                                        <Badge v-else variant="secondary">
                                            <Building2 class="w-3 h-3 mr-1" />
                                            {{
                                                h.country_name ??
                                                h.legal_entity_code
                                            }}
                                            ({{ h.legal_entity_code }})
                                        </Badge>
                                    </td>
                                    <td class="p-2.5 capitalize">
                                        {{ h.holiday_type }}
                                    </td>
                                    <td class="p-2.5 font-mono text-slate-500">
                                        {{ h.weekend_days }}
                                    </td>
                                    <td class="p-2.5 text-right">
                                        <button
                                            type="button"
                                            class="text-red-600 underline"
                                            @click="
                                                router.delete(
                                                    `/leave-attendance/holidays/${h.id}`,
                                                )
                                            "
                                        >
                                            Delete
                                        </button>
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                        <p v-else class="text-slate-500 py-4">
                            No paid holidays configured for this filter yet. Use
                            the form above or click "Load Statutory Country
                            Holidays".
                        </p>
                    </CardContent>
                </Card>
            </div>

            <!-- 4. TIMESHEETS & OVERTIME -->
            <Card v-if="activeSection === 'timesheets'">
                <CardHeader>
                    <CardTitle class="text-base"
                        >Weekly / Monthly Timesheets ({{ timesheets.total }}) &
                        Overtime Requests ({{
                            overtimeRequests.length
                        }})</CardTitle
                    >
                </CardHeader>
                <CardContent class="space-y-4 text-xs">
                    <div
                        class="grid grid-cols-1 lg:grid-cols-2 gap-4 border-b pb-4"
                    >
                        <form
                            class="space-y-2"
                            @submit.prevent="
                                timesheetForm.post(
                                    '/leave-attendance/timesheets',
                                )
                            "
                        >
                            <p class="font-semibold text-slate-700">
                                Submit Timesheet
                            </p>
                            <SearchableSelect
                                v-model="timesheetForm.employment_id"
                                :options="employmentOptions"
                                placeholder="Search employee # or name..."
                            />
                            <div class="grid grid-cols-1 sm:grid-cols-2 gap-2">
                                <Input
                                    v-model="timesheetForm.period_start_date"
                                    type="date"
                                    required
                                />
                                <Input
                                    v-model="timesheetForm.period_end_date"
                                    type="date"
                                    required
                                />
                            </div>
                            <div class="grid grid-cols-1 sm:grid-cols-2 gap-2">
                                <Input
                                    v-model="timesheetForm.total_regular_hours"
                                    type="number"
                                    step="0.5"
                                    placeholder="Regular Hrs"
                                    required
                                />
                                <Input
                                    v-model="timesheetForm.total_overtime_hours"
                                    type="number"
                                    step="0.5"
                                    placeholder="OT Hrs"
                                />
                            </div>
                            <Button type="submit" size="sm"
                                >Submit Timesheet</Button
                            >
                        </form>

                        <form
                            class="space-y-2"
                            @submit.prevent="
                                otForm.post('/leave-attendance/overtime')
                            "
                        >
                            <p class="font-semibold text-slate-700">
                                Request Overtime
                            </p>
                            <SearchableSelect
                                v-model="otForm.employment_id"
                                :options="employmentOptions"
                                placeholder="Search employee # or name..."
                            />
                            <div class="grid grid-cols-1 sm:grid-cols-2 gap-2">
                                <Input
                                    v-model="otForm.overtime_date"
                                    type="date"
                                    required
                                />
                                <Input
                                    v-model="otForm.requested_hours"
                                    type="number"
                                    step="0.5"
                                    placeholder="Hours"
                                    required
                                />
                            </div>
                            <Input
                                v-model="otForm.reason"
                                placeholder="Overtime Reason"
                            />
                            <Button type="submit" size="sm" variant="secondary"
                                >Submit Overtime</Button
                            >
                        </form>
                    </div>
                </CardContent>
            </Card>

            <!-- 5. SHIFTS & ATTENDANCE CORRECTIONS -->
            <Card v-if="activeSection === 'shifts'">
                <CardHeader
                    ><CardTitle class="text-base"
                        >Work Shifts ({{ shifts.length }}), Roster Assignments &
                        Attendance Corrections ({{
                            corrections.length
                        }})</CardTitle
                    ></CardHeader
                >
                <CardContent class="space-y-4 text-xs">
                    <div
                        class="grid grid-cols-1 lg:grid-cols-3 gap-4 border-b pb-4"
                    >
                        <form
                            class="space-y-2"
                            @submit.prevent="
                                shiftForm.post('/leave-attendance/shifts')
                            "
                        >
                            <p class="font-semibold text-slate-700">
                                1. Create Work Shift
                            </p>
                            <select
                                v-model="shiftForm.legal_entity_id"
                                class="w-full rounded-md border border-slate-300 px-2 py-1.5"
                            >
                                <option
                                    v-for="le in legalEntities"
                                    :key="le.id"
                                    :value="le.id"
                                >
                                    {{ le.code }}
                                </option>
                            </select>
                            <div class="grid grid-cols-1 sm:grid-cols-2 gap-1.5">
                                <Input
                                    v-model="shiftForm.code"
                                    placeholder="SH-DAY"
                                    required
                                />
                                <Input
                                    v-model="shiftForm.name"
                                    placeholder="Day Shift"
                                    required
                                />
                            </div>
                            <Button type="submit" size="sm"
                                >Create Shift</Button
                            >
                        </form>

                        <form
                            class="space-y-2"
                            @submit.prevent="
                                assignShiftForm.post(
                                    '/leave-attendance/shift-assignments',
                                )
                            "
                        >
                            <p class="font-semibold text-slate-700">
                                2. Assign Shift Roster
                            </p>
                            <SearchableSelect
                                v-model="assignShiftForm.employment_id"
                                :options="employmentOptions"
                                placeholder="Search employee # or name..."
                            />
                            <select
                                v-model="assignShiftForm.shift_id"
                                class="w-full rounded-md border border-slate-300 px-2 py-1.5"
                                required
                            >
                                <option
                                    v-for="s in shifts"
                                    :key="s.id"
                                    :value="s.id"
                                >
                                    {{ s.legal_entity_code }} · {{ s.name }}
                                </option>
                            </select>
                            <Button
                                type="submit"
                                size="sm"
                                variant="secondary"
                                :disabled="shifts.length === 0"
                                >Assign Shift</Button
                            >
                        </form>

                        <form
                            class="space-y-2"
                            @submit.prevent="
                                correctionForm.post(
                                    '/leave-attendance/corrections',
                                )
                            "
                        >
                            <p class="font-semibold text-slate-700">
                                3. Attendance Correction
                            </p>
                            <SearchableSelect
                                v-model="correctionForm.employment_id"
                                :options="employmentOptions"
                                placeholder="Search employee # or name..."
                            />
                            <Input
                                v-model="correctionForm.reason"
                                placeholder="Reason..."
                                required
                            />
                            <Button type="submit" size="sm"
                                >Submit Correction</Button
                            >
                        </form>
                    </div>
                </CardContent>
            </Card>
        </div>
    </AppLayout>
</template>
