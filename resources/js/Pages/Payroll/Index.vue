<script setup lang="ts">
import { computed, ref, watch } from "vue";
import { Link, router, useForm, usePage } from "@inertiajs/vue3";
import { CheckSquare, Mail, Search, Square, Trash2, Users } from "@lucide/vue";
import AppLayout from "@/Layouts/AppLayout.vue";
import ModuleSectionSwitcher from "@/components/ModuleSectionSwitcher.vue";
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
    filters?: {
        payslip_q?: string;
        comp_q?: string;
    };
    recentPayslipUuids?: string[];
    legalEntities: Array<{
        id: number;
        code: string;
        legal_name: string;
        currency_code: string;
    }>;
    employments: Array<{
        id: number;
        employee_number: string;
        first_name: string;
        last_name: string | null;
        legal_entity_code: string;
        work_email?: string;
    }>;
    compensations: Paginated<{
        id: number;
        employee_number: string;
        first_name: string;
        last_name: string | null;
        basic_salary_amount: string;
        gross_salary_amount: string;
        effective_from: string;
        effective_to: string | null;
        status: string;
        currency_code: string;
    }>;
    compensationComponents?: Array<{
        id: number;
        employee_number: string;
        first_name: string;
        component_code: string;
        component_name: string;
        category_code: string;
        amount: string;
    }>;
    periods: Array<{
        id: number;
        code: string;
        name: string;
        legal_entity_code: string;
    }>;
    runs: Array<{
        id: number;
        uuid: string;
        run_number: string;
        legal_entity_code: string;
        period_name: string;
        currency_code: string;
        status: string;
        total_gross_amount: string;
        total_net_amount: string;
    }>;
    adjustments: Array<{
        id: number;
        employee_number: string;
        first_name: string;
        amount: string;
        description: string;
        currency_code: string;
    }>;
    payslips: Paginated<{
        uuid: string;
        payslip_number: string;
        employee_number: string;
        first_name: string;
        last_name: string | null;
        basic_amount: string;
        total_earnings_amount: string;
        total_deductions_amount: string;
        tax_amount: string;
        net_pay_amount: string;
        currency_code: string;
        currency_symbol?: string;
        work_email?: string;
        calculation_trace?: string | null;
    }>;
    paymentBatches: Array<{
        id: number;
        batch_reference: string;
        run_number: string;
        total_amount: string;
        currency_code: string;
        status: string;
    }>;
}>();

const activeSection = ref("payslips");

const employmentOptions = computed(() =>
    props.employments.map((e) => ({
        value: e.id,
        label: `${e.employee_number} — ${e.first_name} ${e.last_name ?? ""}`.trim(),
        sublabel: `${e.legal_entity_code}${e.work_email ? ` · ${e.work_email}` : ""}`,
    })),
);

const page = usePage<{ platformSettings?: Record<string, string> }>();
const cfg = computed(() => page.props.platformSettings ?? {});

const sections = computed(() => {
    const s = cfg.value;
    const all = [
        {
            key: "payslips",
            label: "Monthly Payslips (Generate, PDF & Email Dispatch)",
            count: props.payslips.total,
            enabled: (s.payroll_tab_payslips ?? "1") === "1",
        },
        {
            key: "runs",
            label: "Payroll Runs, CSV Exports & Payment Batches",
            count: props.runs.length,
            enabled: (s.payroll_tab_runs ?? "1") === "1",
        },
        {
            key: "compensations",
            label: "Salary Packages & Revision History",
            count: props.compensations.total,
            enabled: (s.payroll_tab_compensations ?? "1") === "1",
        },
        {
            key: "components_adj",
            label: "Recurring Allowances, Deductions & Bonuses",
            count:
                (props.compensationComponents?.length ?? 0) +
                props.adjustments.length,
            enabled: (s.payroll_tab_components_adj ?? "1") === "1",
        },
    ];
    return all.filter((item) => item.enabled);
});

watch(
    sections,
    (list) => {
        if (list.length > 0 && !list.some((item) => item.key === activeSection.value)) {
            activeSection.value = list[0].key;
        }
    },
    { immediate: true },
);

// Server-side paginated search for Payslips
const payslipSearch = ref(props.filters?.payslip_q ?? "");
let payslipSearchTimer: ReturnType<typeof setTimeout> | null = null;
watch(payslipSearch, (val) => {
    if (payslipSearchTimer) clearTimeout(payslipSearchTimer);
    payslipSearchTimer = setTimeout(() => {
        router.get(
            "/payroll",
            {
                payslip_q: val.trim() || undefined,
                comp_q: compSearch.value.trim() || undefined,
            },
            { preserveState: true, preserveScroll: true, replace: true },
        );
    }, 300);
});

// Server-side paginated search for Compensations
const compSearch = ref(props.filters?.comp_q ?? "");
let compSearchTimer: ReturnType<typeof setTimeout> | null = null;
watch(compSearch, (val) => {
    if (compSearchTimer) clearTimeout(compSearchTimer);
    compSearchTimer = setTimeout(() => {
        router.get(
            "/payroll",
            {
                payslip_q: payslipSearch.value.trim() || undefined,
                comp_q: val.trim() || undefined,
            },
            { preserveState: true, preserveScroll: true, replace: true },
        );
    }, 300);
});

const defaultMonthLabel = new Intl.DateTimeFormat("en-US", {
    month: "short",
    year: "2-digit",
})
    .format(new Date())
    .replace(" ", "-");

const slipGenForm = useForm({
    target_mode: "all" as "single" | "selected" | "all",
    employment_id: props.employments[0]?.id ?? "",
    employment_ids: [] as Array<string | number>,
    month_label: defaultMonthLabel,
    check_date: new Date().toISOString().slice(0, 10),
    check_number: "",
    hours_worked: "",
    rate_label: "Per Month",
    gross_amount: "" as string | number,
    deductions_amount: "" as string | number,
    send_email_immediately: false,
});

const generateSubmitLabel = computed(() => {
    if (slipGenForm.target_mode === "single") {
        return "Generate Individual Employee Payslip";
    }
    if (slipGenForm.target_mode === "selected") {
        const cnt = slipGenForm.employment_ids.length;
        return `Generate for ${cnt} Selected Employee${cnt === 1 ? "" : "s"}`;
    }
    return `Generate for All ${props.employments.length} Employees`;
});

// Multi-select payslips for batch email or batch destroy
const selectedPayslipUuids = ref<string[]>([]);
const processingBatchAction = ref(false);

watch(
    () => props.recentPayslipUuids,
    (uuids) => {
        if (uuids && uuids.length > 0) {
            selectedPayslipUuids.value = [...uuids];
        }
    },
    { immediate: true },
);

const currentPageUuids = computed(() =>
    props.payslips.data.map((ps) => ps.uuid),
);

const allPageSelected = computed(
    () =>
        currentPageUuids.value.length > 0 &&
        currentPageUuids.value.every((u) =>
            selectedPayslipUuids.value.includes(u),
        ),
);

const toggleSelectAllOnPage = (): void => {
    if (allPageSelected.value) {
        selectedPayslipUuids.value = selectedPayslipUuids.value.filter(
            (u) => !currentPageUuids.value.includes(u),
        );
    } else {
        const merged = new Set([
            ...selectedPayslipUuids.value,
            ...currentPageUuids.value,
        ]);
        selectedPayslipUuids.value = Array.from(merged);
    }
};

const togglePayslipUuid = (uuid: string): void => {
    if (selectedPayslipUuids.value.includes(uuid)) {
        selectedPayslipUuids.value = selectedPayslipUuids.value.filter(
            (u) => u !== uuid,
        );
    } else {
        selectedPayslipUuids.value = [...selectedPayslipUuids.value, uuid];
    }
};

const sendRecentPayslipEmails = (): void => {
    const uuids = props.recentPayslipUuids ?? [];
    if (uuids.length === 0) return;
    processingBatchAction.value = true;
    router.post(
        "/payroll/payslips/bulk-email",
        {
            scope: "selected",
            payslip_uuids: uuids,
        },
        {
            preserveScroll: true,
            onFinish: () => {
                processingBatchAction.value = false;
            },
        },
    );
};

const sendSelectedPayslipEmails = (): void => {
    if (selectedPayslipUuids.value.length === 0) return;
    processingBatchAction.value = true;
    router.post(
        "/payroll/payslips/bulk-email",
        {
            scope: "selected",
            payslip_uuids: selectedPayslipUuids.value,
        },
        {
            preserveScroll: true,
            onSuccess: () => {
                selectedPayslipUuids.value = [];
            },
            onFinish: () => {
                processingBatchAction.value = false;
            },
        },
    );
};

const sendAllEmployeesEmails = (): void => {
    processingBatchAction.value = true;
    router.post(
        "/payroll/payslips/bulk-email",
        {
            scope: "all",
        },
        {
            preserveScroll: true,
            onFinish: () => {
                processingBatchAction.value = false;
            },
        },
    );
};

const destroySelectedPayslips = (): void => {
    if (selectedPayslipUuids.value.length === 0) return;
    if (
        !confirm(
            `Delete ${selectedPayslipUuids.value.length} selected payslip(s)? You can regenerate them anytime.`,
        )
    ) {
        return;
    }
    processingBatchAction.value = true;
    router.post(
        "/payroll/payslips/bulk-destroy",
        {
            scope: "selected",
            payslip_uuids: selectedPayslipUuids.value,
        },
        {
            preserveScroll: true,
            onSuccess: () => {
                selectedPayslipUuids.value = [];
            },
            onFinish: () => {
                processingBatchAction.value = false;
            },
        },
    );
};

const destroyMonthPayslips = (): void => {
    const month = bulkEmailForm.month_label.trim();
    if (!month) return;
    if (
        !confirm(
            `Destroy all generated payslips for month '${month}' to save storage? You can regenerate anytime.`,
        )
    ) {
        return;
    }
    processingBatchAction.value = true;
    router.post(
        "/payroll/payslips/bulk-destroy",
        {
            scope: "month",
            month_label: month,
        },
        {
            preserveScroll: true,
            onSuccess: () => {
                selectedPayslipUuids.value = [];
            },
            onFinish: () => {
                processingBatchAction.value = false;
            },
        },
    );
};

const destroyAllPayslips = (): void => {
    if (props.payslips.total === 0) return;
    if (
        !confirm(
            `Destroy ALL ${props.payslips.total} generated payslips from the database to free space? You can regenerate anytime.`,
        )
    ) {
        return;
    }
    processingBatchAction.value = true;
    router.post(
        "/payroll/payslips/bulk-destroy",
        {
            scope: "all",
        },
        {
            preserveScroll: true,
            onSuccess: () => {
                selectedPayslipUuids.value = [];
            },
            onFinish: () => {
                processingBatchAction.value = false;
            },
        },
    );
};

const bulkEmailForm = useForm({
    scope: "month",
    month_label: defaultMonthLabel,
});

const parseMonthBadge = (raw?: string | null): string => {
    if (!raw) return "";
    try {
        const parsed = JSON.parse(raw) as {
            month_label?: string;
            check_number?: string;
        };
        return parsed.month_label
            ? `${parsed.month_label}${parsed.check_number ? " · Check #" + parsed.check_number : ""}`
            : "";
    } catch {
        return "";
    }
};

const compForm = useForm({
    employment_id: props.employments[0]?.id ?? "",
    basic_salary_amount: 5000,
    gross_salary_amount: 8000,
    effective_from: "2026-01-01",
});

// Multi-select employees for Recurring Component
const selectedComponentEmployeeIds = ref<Array<string | number>>(
    props.employments[0]?.id ? [props.employments[0].id] : [],
);
const savingMultiComponent = ref(false);
const itemComponentForm = useForm({
    employment_id: props.employments[0]?.id ?? "",
    category: "allowance",
    code: "HRA",
    name: "House Rent Allowance",
    amount: 1500,
});

const submitSelectedComponents = (): void => {
    const ids = selectedComponentEmployeeIds.value
        .map(Number)
        .filter((id) => id > 0);
    if (ids.length === 0) return;
    if (ids.length === 1) {
        itemComponentForm.employment_id = ids[0];
        itemComponentForm.post("/payroll/components");
        return;
    }
    savingMultiComponent.value = true;
    const next = (idx: number): void => {
        if (idx >= ids.length) {
            savingMultiComponent.value = false;
            return;
        }
        router.post(
            "/payroll/components",
            {
                employment_id: ids[idx],
                category: itemComponentForm.category,
                code: itemComponentForm.code,
                name: itemComponentForm.name,
                amount: itemComponentForm.amount,
            },
            { preserveScroll: true, onFinish: () => next(idx + 1) },
        );
    };
    next(0);
};

// Multi-select employees for Ad-Hoc Bonus / Adjustment
const selectedAdjEmployeeIds = ref<Array<string | number>>(
    props.employments[0]?.id ? [props.employments[0].id] : [],
);
const savingMultiAdj = ref(false);
const adjForm = useForm({
    employment_id: props.employments[0]?.id ?? "",
    payroll_period_id: props.periods[0]?.id ?? "",
    amount: 500,
    description: "Performance Spot Bonus",
});

const submitSelectedAdjustments = (): void => {
    const ids = selectedAdjEmployeeIds.value.map(Number).filter((id) => id > 0);
    if (ids.length === 0) return;
    if (ids.length === 1) {
        adjForm.employment_id = ids[0];
        adjForm.post("/payroll/adjustments");
        return;
    }
    savingMultiAdj.value = true;
    const next = (idx: number): void => {
        if (idx >= ids.length) {
            savingMultiAdj.value = false;
            return;
        }
        router.post(
            "/payroll/adjustments",
            {
                employment_id: ids[idx],
                payroll_period_id: adjForm.payroll_period_id,
                amount: adjForm.amount,
                description: adjForm.description,
            },
            { preserveScroll: true, onFinish: () => next(idx + 1) },
        );
    };
    next(0);
};

const runForm = useForm({
    legal_entity_id: props.legalEntities[0]?.id ?? "",
    code: "2026-12",
    name: "December 2026 Monthly Payroll",
    period_start_date: "2026-12-01",
    period_end_date: "2026-12-31",
    pay_date: "2026-12-31",
});

const _authForSettings = computed(() => (usePage().props as any)?.auth?.user ?? null);
const canManageSiteSettings = computed(() => {
    const u = _authForSettings.value;
    if (!u) return false;
    const roles: string[] = Array.isArray(u.roles) ? u.roles : [];
    const perms: string[] = Array.isArray(u.permissions) ? u.permissions : [];
    return roles.includes('global_super_admin') || perms.includes('settings.manage');
});
</script>

<template>
    <AppLayout>
        <div class="space-y-5">
            <div
                class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-2"
            >
                <div>
                    <h1
                        class="text-2xl font-bold tracking-tight text-slate-900"
                    >
                        Compensation, Payroll Runs & Payslips
                    </h1>
                    <p class="text-sm text-slate-500">
                        Generate monthly payslips for individual, selected, or
                        all registered employees, download formatted A4 PDFs, or
                        email statements directly.
                    </p>
                </div>
                <Link v-if="canManageSiteSettings" href="/administration/settings?tab=forms">
                    <Button size="sm" variant="outline"
                        >Customize Payslip PDF & Email Template</Button
                    >
                </Link>
            </div>

            <ModuleSectionSwitcher
                v-model="activeSection"
                title="Select Payroll / Compensation Module"
                :sections="sections"
            />

            <!-- 1. MONTHLY PAYSLIPS (GENERATE FOR SINGLE, MULTI-SELECT, OR ALL EMPLOYEES + PDF + EMAIL + DESTROY) -->
            <div v-if="activeSection === 'payslips'" class="space-y-5">
                <!-- Instant Action Bar right after generating 1 or more payslips -->
                <div
                    v-if="recentPayslipUuids && recentPayslipUuids.length > 0"
                    class="rounded-xl border border-emerald-300 bg-emerald-50 px-4 py-3 flex flex-col sm:flex-row sm:items-center justify-between gap-3"
                >
                    <div class="text-xs text-emerald-950">
                        <p class="font-semibold text-sm">
                            Ready to Dispatch:
                            {{ recentPayslipUuids.length }} Just-Generated
                            Payslip(s) Pinned at Top of List
                        </p>
                        <p class="text-emerald-800">
                            Click the button on the right to email these
                            {{ recentPayslipUuids.length }} generated PDF
                            statement(s) immediately, or review them below.
                        </p>
                    </div>
                    <Button
                        type="button"
                        size="sm"
                        :disabled="processingBatchAction"
                        @click="sendRecentPayslipEmails"
                    >
                        <Mail class="w-3.5 h-3.5 mr-1.5" />
                        {{
                            processingBatchAction
                                ? "Sending Emails..."
                                : `Send Email to These ${recentPayslipUuids.length} Employee(s)`
                        }}
                    </Button>
                </div>

                <Card>
                    <CardHeader
                        class="flex flex-col lg:flex-row lg:items-center lg:justify-between gap-3"
                    >
                        <div>
                            <CardTitle class="text-base"
                                >Generate Monthly Payslip / Consulting Fee
                                Statement</CardTitle
                            >
                            <CardDescription>
                                Generate statements for an individual employee,
                                multiple selected employees, or all
                                {{ employments.length }} registered employees
                                using your Admin-configured Payslip template.
                            </CardDescription>
                        </div>

                        <!-- Quick Mode Switcher Buttons -->
                        <div class="flex flex-wrap items-center gap-1.5">
                            <Button
                                type="button"
                                size="sm"
                                :variant="
                                    slipGenForm.target_mode === 'single'
                                        ? 'default'
                                        : 'outline'
                                "
                                @click="slipGenForm.target_mode = 'single'"
                            >
                                Single Employee
                            </Button>
                            <Button
                                type="button"
                                size="sm"
                                :variant="
                                    slipGenForm.target_mode === 'selected'
                                        ? 'default'
                                        : 'outline'
                                "
                                @click="slipGenForm.target_mode = 'selected'"
                            >
                                Multi-Select Employees
                            </Button>
                            <Button
                                type="button"
                                size="sm"
                                :variant="
                                    slipGenForm.target_mode === 'all'
                                        ? 'default'
                                        : 'outline'
                                "
                                @click="slipGenForm.target_mode = 'all'"
                            >
                                All Employees ({{ employments.length }})
                            </Button>
                        </div>
                    </CardHeader>
                    <CardContent class="space-y-4 text-xs">
                        <form
                            class="space-y-3"
                            @submit.prevent="
                                slipGenForm.post('/payroll/payslips/generate')
                            "
                        >
                            <div class="grid grid-cols-1 md:grid-cols-4 gap-3">
                                <div>
                                    <Label>Generation Scope *</Label>
                                    <select
                                        v-model="slipGenForm.target_mode"
                                        class="mt-1 w-full rounded-md border border-slate-300 px-2.5 py-2"
                                    >
                                        <option value="single">
                                            Individual Employee (1)
                                        </option>
                                        <option value="selected">
                                            Multi-Select Employees ({{
                                                slipGenForm.employment_ids
                                                    .length
                                            }})
                                        </option>
                                        <option value="all">
                                            All Registered Employees ({{
                                                employments.length
                                            }})
                                        </option>
                                    </select>
                                </div>

                                <div
                                    v-if="slipGenForm.target_mode === 'single'"
                                    class="md:col-span-2"
                                >
                                    <Label>Select Individual Employee *</Label>
                                    <div class="mt-1">
                                        <SearchableSelect
                                            v-model="slipGenForm.employment_id"
                                            :options="employmentOptions"
                                            placeholder="Search employee # or name..."
                                        />
                                    </div>
                                </div>

                                <div
                                    v-if="
                                        slipGenForm.target_mode === 'selected'
                                    "
                                    class="md:col-span-2"
                                >
                                    <Label
                                        >Select Multiple Employees ({{
                                            slipGenForm.employment_ids.length
                                        }}
                                        selected) *</Label
                                    >
                                    <div class="mt-1">
                                        <SearchableSelect
                                            v-model="slipGenForm.employment_ids"
                                            :options="employmentOptions"
                                            multiple
                                            placeholder="Search & pick multiple employees..."
                                        />
                                    </div>
                                </div>

                                <div>
                                    <Label>Payment Month Label *</Label>
                                    <Input
                                        v-model="slipGenForm.month_label"
                                        placeholder="e.g. Oct-24 or Dec-26"
                                        class="mt-1"
                                        required
                                    />
                                </div>

                                <div>
                                    <Label>Check / Pay Date *</Label>
                                    <Input
                                        v-model="slipGenForm.check_date"
                                        type="date"
                                        class="mt-1"
                                        required
                                    />
                                </div>
                            </div>

                            <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-5 gap-3">
                                <div>
                                    <Label>Rate Label</Label>
                                    <Input
                                        v-model="slipGenForm.rate_label"
                                        placeholder="Per Month"
                                        class="mt-1"
                                    />
                                </div>
                                <div>
                                    <Label>Hours Worked (Optional)</Label>
                                    <Input
                                        v-model="slipGenForm.hours_worked"
                                        placeholder="Blank or 160"
                                        class="mt-1"
                                    />
                                </div>
                                <div
                                    v-if="slipGenForm.target_mode === 'single'"
                                >
                                    <Label>Check No# (Auto if blank)</Label>
                                    <Input
                                        v-model="slipGenForm.check_number"
                                        placeholder="100913"
                                        class="mt-1"
                                    />
                                </div>
                                <div v-if="slipGenForm.target_mode !== 'all'">
                                    <Label>Total Pay Override (Optional)</Label>
                                    <Input
                                        v-model="slipGenForm.gross_amount"
                                        type="number"
                                        step="0.01"
                                        placeholder="Uses active salary if blank"
                                        class="mt-1"
                                    />
                                </div>
                                <div v-if="slipGenForm.target_mode !== 'all'">
                                    <Label>Deductions (Optional)</Label>
                                    <Input
                                        v-model="slipGenForm.deductions_amount"
                                        type="number"
                                        step="0.01"
                                        placeholder="0.00"
                                        class="mt-1"
                                    />
                                </div>
                            </div>

                            <div
                                class="flex flex-wrap items-center justify-between gap-3 pt-1"
                            >
                                <label
                                    class="flex items-center gap-2 font-medium text-slate-800 cursor-pointer"
                                >
                                    <input
                                        v-model="
                                            slipGenForm.send_email_immediately
                                        "
                                        type="checkbox"
                                    />
                                    Also email PDF statement immediately to each
                                    employee's registered email
                                </label>
                                <div class="flex flex-wrap items-center gap-2">
                                    <Button
                                        type="submit"
                                        :disabled="
                                            slipGenForm.processing ||
                                            (slipGenForm.target_mode ===
                                                'selected' &&
                                                slipGenForm.employment_ids
                                                    .length === 0)
                                        "
                                    >
                                        {{
                                            slipGenForm.processing
                                                ? "Generating..."
                                                : generateSubmitLabel
                                        }}
                                    </Button>
                                </div>
                            </div>
                        </form>

                        <!-- Bulk Email & Storage Cleanup Bar -->
                        <div
                            class="border-t pt-3 flex flex-col lg:flex-row lg:items-center justify-between gap-3 bg-slate-50 p-3 rounded-lg"
                        >
                            <div>
                                <p class="font-semibold text-slate-900">
                                    Bulk Email Dispatch & Storage Cleanup
                                </p>
                                <p class="text-slate-500">
                                    Email statements by month or all employees,
                                    or destroy old payslips to free space and
                                    regenerate anytime.
                                </p>
                            </div>
                            <div class="flex flex-wrap items-center gap-2">
                                <form
                                    class="flex items-center gap-1.5"
                                    @submit.prevent="
                                        bulkEmailForm.post(
                                            '/payroll/payslips/bulk-email',
                                        )
                                    "
                                >
                                    <Input
                                        v-model="bulkEmailForm.month_label"
                                        placeholder="Dec-26"
                                        class="w-24 h-8 text-xs"
                                        required
                                    />
                                    <Button
                                        type="submit"
                                        size="sm"
                                        variant="secondary"
                                        :disabled="bulkEmailForm.processing"
                                        >Email Month</Button
                                    >
                                    <Button
                                        type="button"
                                        size="sm"
                                        variant="outline"
                                        class="text-rose-700 border-rose-200 hover:bg-rose-50"
                                        :disabled="
                                            processingBatchAction ||
                                            payslips.total === 0
                                        "
                                        @click="destroyMonthPayslips"
                                    >
                                        <Trash2 class="w-3.5 h-3.5 mr-1" />
                                        Delete Month
                                    </Button>
                                </form>

                                <Button
                                    type="button"
                                    size="sm"
                                    :disabled="
                                        processingBatchAction ||
                                        payslips.total === 0
                                    "
                                    @click="sendAllEmployeesEmails"
                                >
                                    <Users class="w-3.5 h-3.5 mr-1.5" />
                                    Email All ({{ payslips.total }})
                                </Button>

                                <Button
                                    type="button"
                                    size="sm"
                                    variant="destructive"
                                    :disabled="
                                        processingBatchAction ||
                                        payslips.total === 0
                                    "
                                    @click="destroyAllPayslips"
                                >
                                    <Trash2 class="w-3.5 h-3.5 mr-1.5" />
                                    Destroy All ({{ payslips.total }})
                                </Button>
                            </div>
                        </div>
                    </CardContent>
                </Card>

                <Card>
                    <CardHeader
                        class="flex flex-col lg:flex-row lg:items-center lg:justify-between gap-3"
                    >
                        <div>
                            <CardTitle class="text-base"
                                >Generated & Published Employee Payslips ({{
                                    payslips.total
                                }})</CardTitle
                            >
                            <CardDescription
                                >Page {{ payslips.current_page }} of
                                {{ payslips.last_page }}</CardDescription
                            >
                        </div>

                        <div class="flex flex-wrap items-center gap-2">
                            <Button
                                type="button"
                                size="sm"
                                variant="outline"
                                :disabled="currentPageUuids.length === 0"
                                @click="toggleSelectAllOnPage"
                            >
                                <CheckSquare
                                    v-if="allPageSelected"
                                    class="w-3.5 h-3.5 mr-1.5 text-slate-900"
                                />
                                <Square
                                    v-else
                                    class="w-3.5 h-3.5 mr-1.5 text-slate-500"
                                />
                                {{
                                    allPageSelected
                                        ? "Deselect Page"
                                        : "Select All on Page"
                                }}
                            </Button>

                            <Button
                                type="button"
                                size="sm"
                                :disabled="
                                    selectedPayslipUuids.length === 0 ||
                                    processingBatchAction
                                "
                                @click="sendSelectedPayslipEmails"
                            >
                                <Mail class="w-3.5 h-3.5 mr-1.5" />
                                {{
                                    processingBatchAction
                                        ? "Working..."
                                        : `Send Email to Selected (${selectedPayslipUuids.length})`
                                }}
                            </Button>

                            <Button
                                type="button"
                                size="sm"
                                variant="destructive"
                                :disabled="
                                    selectedPayslipUuids.length === 0 ||
                                    processingBatchAction
                                "
                                @click="destroySelectedPayslips"
                            >
                                <Trash2 class="w-3.5 h-3.5 mr-1.5" />
                                Delete Selected ({{
                                    selectedPayslipUuids.length
                                }})
                            </Button>

                            <div class="relative w-60">
                                <Search
                                    class="w-3.5 h-3.5 text-slate-400 absolute left-2.5 top-2"
                                />
                                <Input
                                    v-model="payslipSearch"
                                    placeholder="Search payslip #, employee, month..."
                                    class="pl-8 h-8 text-xs"
                                />
                            </div>
                        </div>
                    </CardHeader>
                    <CardContent class="space-y-2.5 text-xs">
                        <div
                            v-for="ps in payslips.data"
                            :key="ps.uuid"
                            class="p-3 rounded border flex flex-col md:flex-row md:items-center justify-between gap-2 transition-colors"
                            :class="
                                selectedPayslipUuids.includes(ps.uuid)
                                    ? 'bg-emerald-50/60 border-emerald-300'
                                    : 'bg-slate-50'
                            "
                        >
                            <div class="flex items-start gap-3">
                                <input
                                    type="checkbox"
                                    class="mt-1 rounded border-slate-300"
                                    :checked="
                                        selectedPayslipUuids.includes(ps.uuid)
                                    "
                                    @change="togglePayslipUuid(ps.uuid)"
                                />
                                <div>
                                    <p class="font-semibold text-slate-900">
                                        {{ ps.payslip_number }} ·
                                        {{ ps.first_name }}
                                        {{ ps.last_name }} ({{
                                            ps.employee_number
                                        }})
                                        <Badge
                                            v-if="
                                                recentPayslipUuids?.includes(
                                                    ps.uuid,
                                                )
                                            "
                                            class="ml-1.5 text-[10px] bg-emerald-700"
                                        >
                                            Just Generated
                                        </Badge>
                                        <Badge
                                            v-if="
                                                parseMonthBadge(
                                                    ps.calculation_trace,
                                                )
                                            "
                                            variant="secondary"
                                            class="ml-1.5 text-[10px]"
                                        >
                                            {{
                                                parseMonthBadge(
                                                    ps.calculation_trace,
                                                )
                                            }}
                                        </Badge>
                                    </p>
                                    <p class="text-slate-600">
                                        Net Payment:
                                        <strong
                                            >{{
                                                ps.currency_symbol ||
                                                ps.currency_code
                                            }}
                                            {{
                                                Number(
                                                    ps.net_pay_amount,
                                                ).toFixed(2)
                                            }}</strong
                                        >
                                        · Email:
                                        <span class="font-mono">{{
                                            ps.work_email || "No email on file"
                                        }}</span>
                                    </p>
                                </div>
                            </div>
                            <div
                                class="flex flex-wrap items-center gap-2 shrink-0"
                            >
                                <Link :href="`/payroll/payslips/${ps.uuid}`">
                                    <Button size="sm" variant="outline"
                                        >Preview</Button
                                    >
                                </Link>
                                <a :href="`/payroll/payslips/${ps.uuid}/pdf`">
                                    <Button size="sm" variant="outline"
                                        >Download PDF</Button
                                    >
                                </a>
                                <Button
                                    size="sm"
                                    :disabled="!ps.work_email"
                                    @click="
                                        router.post(
                                            `/payroll/payslips/${ps.uuid}/email`,
                                        )
                                    "
                                >
                                    Send Email
                                </Button>
                                <Button
                                    size="sm"
                                    variant="ghost"
                                    class="text-rose-700 hover:bg-rose-50 hover:text-rose-800 px-2"
                                    title="Delete Payslip"
                                    @click="
                                        router.delete(
                                            `/payroll/payslips/${ps.uuid}`,
                                            { preserveScroll: true },
                                        )
                                    "
                                >
                                    <Trash2 class="w-4 h-4" />
                                </Button>
                            </div>
                        </div>

                        <div
                            v-if="payslips.data.length === 0"
                            class="text-center py-6 text-slate-500"
                        >
                            No generated payslips stored. Use the form above to
                            generate for 1, selected, or all employees.
                        </div>

                        <div
                            v-if="payslips.last_page > 1"
                            class="flex flex-wrap gap-1 pt-2"
                        >
                            <template
                                v-for="(lnk, i) in payslips.links"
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
            </div>

            <!-- 2. PAYROLL RUNS & BATCHES -->
            <Card v-if="activeSection === 'runs'">
                <CardHeader
                    ><CardTitle class="text-base"
                        >Country Payroll Runs ({{ runs.length }}), CSV Exports &
                        Bank Payment Batches</CardTitle
                    ></CardHeader
                >
                <CardContent class="space-y-4 text-xs">
                    <form
                        class="grid grid-cols-1 md:grid-cols-4 gap-2 border-b pb-4"
                        @submit.prevent="runForm.post('/payroll/runs')"
                    >
                        <select
                            v-model="runForm.legal_entity_id"
                            class="rounded-md border border-slate-300 px-2 py-2"
                        >
                            <option
                                v-for="le in legalEntities"
                                :key="le.id"
                                :value="le.id"
                            >
                                {{ le.code }} ({{ le.currency_code }})
                            </option>
                        </select>
                        <Input
                            v-model="runForm.code"
                            placeholder="2026-12"
                            required
                        />
                        <Input
                            v-model="runForm.name"
                            placeholder="Period Name"
                            required
                        />
                        <Button type="submit"
                            >Calculate Statutory Payroll</Button
                        >
                    </form>

                    <div class="space-y-2">
                        <div
                            v-for="r in runs"
                            :key="r.uuid"
                            class="p-3 rounded bg-slate-50 border flex items-center justify-between"
                        >
                            <div>
                                <p class="font-semibold text-sm">
                                    {{ r.run_number }} ·
                                    {{ r.legal_entity_code }}
                                </p>
                                <p class="text-slate-600">
                                    Gross: {{ r.currency_code }}
                                    {{ r.total_gross_amount }} · Net:
                                    <strong
                                        >{{ r.currency_code }}
                                        {{ r.total_net_amount }}</strong
                                    >
                                </p>
                            </div>
                            <div class="flex items-center gap-2">
                                <Badge>{{ r.status }}</Badge>
                                <a
                                    :href="`/payroll/runs/${r.uuid}/export`"
                                    class="text-emerald-700 underline font-medium"
                                    >Export CSV</a
                                >
                                <Button
                                    v-if="r.status === 'calculated'"
                                    size="sm"
                                    @click="
                                        router.post(
                                            `/payroll/runs/${r.uuid}/approve`,
                                        )
                                    "
                                    >Finalize & Publish</Button
                                >
                            </div>
                        </div>
                    </div>

                    <div
                        v-if="paymentBatches.length > 0"
                        class="border-t pt-3 space-y-1.5"
                    >
                        <p class="font-semibold text-slate-800">
                            Bank Disbursement Batches
                        </p>
                        <div
                            v-for="b in paymentBatches"
                            :key="b.id"
                            class="p-2 rounded bg-emerald-50/60 border flex justify-between"
                        >
                            <span
                                ><strong>{{ b.batch_reference }}</strong> ({{
                                    b.run_number
                                }})</span
                            >
                            <span class="font-mono"
                                >{{ b.currency_code }} {{ b.total_amount }} ·
                                {{ b.status }}</span
                            >
                        </div>
                    </div>
                </CardContent>
            </Card>

            <!-- 3. SALARY PACKAGES & REVISION HISTORY -->
            <Card v-if="activeSection === 'compensations'">
                <CardHeader
                    class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-2"
                >
                    <div>
                        <CardTitle class="text-base"
                            >Salary Revisions & Compensation History ({{
                                compensations.total
                            }})</CardTitle
                        >
                        <CardDescription
                            >Page {{ compensations.current_page }} of
                            {{ compensations.last_page }}</CardDescription
                        >
                    </div>
                    <div class="relative w-64">
                        <Search
                            class="w-3.5 h-3.5 text-slate-400 absolute left-2.5 top-2"
                        />
                        <Input
                            v-model="compSearch"
                            placeholder="Search employee..."
                            class="pl-8 h-8 text-xs"
                        />
                    </div>
                </CardHeader>
                <CardContent class="space-y-4 text-xs">
                    <form
                        class="grid grid-cols-1 md:grid-cols-12 gap-2 border-b pb-4 items-center"
                        @submit.prevent="
                            compForm.post('/payroll/compensations')
                        "
                    >
                        <div class="md:col-span-4">
                            <SearchableSelect
                                v-model="compForm.employment_id"
                                :options="employmentOptions"
                                placeholder="Search employee # or name..."
                            />
                        </div>
                        <Input
                            v-model="compForm.basic_salary_amount"
                            type="number"
                            step="0.01"
                            placeholder="Basic"
                            class="md:col-span-2"
                            required
                        />
                        <Input
                            v-model="compForm.gross_salary_amount"
                            type="number"
                            step="0.01"
                            placeholder="Gross"
                            class="md:col-span-2"
                            required
                        />
                        <Input
                            v-model="compForm.effective_from"
                            type="date"
                            class="md:col-span-2"
                            required
                        />
                        <Button type="submit" class="md:col-span-2"
                            >Save Revision</Button
                        >
                    </form>

                    <div class="space-y-2">
                        <div
                            v-for="comp in compensations.data"
                            :key="comp.id"
                            class="p-2.5 rounded bg-slate-50 border flex justify-between items-center"
                        >
                            <span
                                ><strong
                                    >{{ comp.first_name }}
                                    {{ comp.last_name }}</strong
                                >
                                ({{ comp.employee_number }}) · Basic
                                {{ comp.currency_code }}
                                {{ comp.basic_salary_amount }} / Gross
                                {{ comp.gross_salary_amount }} ({{
                                    comp.effective_from
                                }}
                                → {{ comp.effective_to ?? "Present" }})</span
                            >
                            <Badge
                                :variant="
                                    comp.status === 'active'
                                        ? 'default'
                                        : 'secondary'
                                "
                                >{{ comp.status }}</Badge
                            >
                        </div>
                    </div>

                    <div
                        v-if="compensations.last_page > 1"
                        class="flex flex-wrap gap-1 pt-2"
                    >
                        <template
                            v-for="(lnk, i) in compensations.links"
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

            <!-- 4. RECURRING COMPONENTS & BONUSES (MULTI-SELECT EMPLOYEES) -->
            <Card v-if="activeSection === 'components_adj'">
                <CardHeader
                    ><CardTitle class="text-base"
                        >Recurring Allowances/Deductions & Ad-Hoc Payroll
                        Adjustments</CardTitle
                    ></CardHeader
                >
                <CardContent class="space-y-4 text-xs">
                    <div
                        class="grid grid-cols-1 lg:grid-cols-2 gap-4 border-b pb-4"
                    >
                        <form
                            class="space-y-2"
                            @submit.prevent="submitSelectedComponents"
                        >
                            <p class="font-semibold text-slate-700">
                                1. Attach Recurring Allowance / Deduction
                                (Single or Multi-Select)
                            </p>
                            <SearchableSelect
                                v-model="selectedComponentEmployeeIds"
                                :options="employmentOptions"
                                multiple
                                placeholder="Search & select 1 or more employees..."
                            />
                            <div class="grid grid-cols-1 sm:grid-cols-3 gap-1.5">
                                <select
                                    v-model="itemComponentForm.category"
                                    class="rounded-md border border-slate-300 px-2 py-1.5"
                                >
                                    <option value="allowance">
                                        Allowance (+)
                                    </option>
                                    <option value="deduction">
                                        Deduction (-)
                                    </option>
                                </select>
                                <Input
                                    v-model="itemComponentForm.code"
                                    placeholder="HRA"
                                    required
                                />
                                <Input
                                    v-model="itemComponentForm.amount"
                                    type="number"
                                    step="0.01"
                                    required
                                />
                            </div>
                            <Input
                                v-model="itemComponentForm.name"
                                placeholder="Component Name"
                                required
                            />
                            <Button
                                type="submit"
                                size="sm"
                                :disabled="
                                    selectedComponentEmployeeIds.length === 0 ||
                                    savingMultiComponent
                                "
                                >{{
                                    savingMultiComponent
                                        ? "Attaching..."
                                        : `Attach to ${selectedComponentEmployeeIds.length} Employee(s)`
                                }}</Button
                            >
                        </form>

                        <form
                            class="space-y-2"
                            @submit.prevent="submitSelectedAdjustments"
                        >
                            <p class="font-semibold text-slate-700">
                                2. Add Ad-Hoc Bonus / Incentive (Single or
                                Multi-Select)
                            </p>
                            <SearchableSelect
                                v-model="selectedAdjEmployeeIds"
                                :options="employmentOptions"
                                multiple
                                placeholder="Search & select 1 or more employees..."
                            />
                            <select
                                v-model="adjForm.payroll_period_id"
                                class="w-full rounded-md border border-slate-300 px-2 py-1.5"
                                required
                            >
                                <option
                                    v-for="p in periods"
                                    :key="p.id"
                                    :value="p.id"
                                >
                                    {{ p.legal_entity_code }} · {{ p.name }}
                                </option>
                            </select>
                            <div class="grid grid-cols-1 sm:grid-cols-2 gap-1.5">
                                <Input
                                    v-model="adjForm.amount"
                                    type="number"
                                    step="0.01"
                                    required
                                />
                                <Input
                                    v-model="adjForm.description"
                                    placeholder="Bonus / Arrears"
                                    required
                                />
                            </div>
                            <Button
                                type="submit"
                                size="sm"
                                variant="secondary"
                                :disabled="
                                    periods.length === 0 ||
                                    selectedAdjEmployeeIds.length === 0 ||
                                    savingMultiAdj
                                "
                                >{{
                                    savingMultiAdj
                                        ? "Adding..."
                                        : `Add Adjustment to ${selectedAdjEmployeeIds.length} Employee(s)`
                                }}</Button
                            >
                        </form>
                    </div>

                    <div class="grid grid-cols-1 md:grid-cols-2 gap-3">
                        <div class="space-y-1.5">
                            <p class="font-semibold text-slate-800">
                                Active Recurring Components
                            </p>
                            <div
                                v-for="cc in compensationComponents ?? []"
                                :key="cc.id"
                                class="p-2 rounded bg-slate-50 border flex justify-between"
                            >
                                <span
                                    ><strong>{{ cc.first_name }}</strong> ·
                                    {{ cc.component_name }} ({{
                                        cc.component_code
                                    }})</span
                                >
                                <Badge
                                    :variant="
                                        cc.category_code === 'allowance'
                                            ? 'default'
                                            : 'destructive'
                                    "
                                    >{{ cc.amount }}</Badge
                                >
                            </div>
                        </div>
                        <div class="space-y-1.5">
                            <p class="font-semibold text-slate-800">
                                Period Adjustments
                            </p>
                            <div
                                v-for="adj in adjustments"
                                :key="adj.id"
                                class="p-2 rounded bg-slate-50 border flex justify-between"
                            >
                                <span
                                    ><strong>{{ adj.first_name }}</strong> ·
                                    {{ adj.description }}</span
                                >
                                <span class="font-mono"
                                    >{{ adj.currency_code }}
                                    {{ adj.amount }}</span
                                >
                            </div>
                        </div>
                    </div>
                </CardContent>
            </Card>
        </div>
    </AppLayout>
</template>
