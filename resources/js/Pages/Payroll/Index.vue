<script setup lang="ts">
import { computed, ref } from "vue";
import { Link, router, useForm } from "@inertiajs/vue3";
import { Search } from "@lucide/vue";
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

const sections = computed(() => [
    {
        key: "payslips",
        label: "Monthly Payslips (Generate, PDF & Email Dispatch)",
        count: props.payslips.total,
    },
    {
        key: "runs",
        label: "Payroll Runs, CSV Exports & Payment Batches",
        count: props.runs.length,
    },
    {
        key: "compensations",
        label: "Salary Packages & Revision History",
        count: props.compensations.total,
    },
    {
        key: "components_adj",
        label: "Recurring Allowances, Deductions & Bonuses",
        count:
            (props.compensationComponents?.length ?? 0) +
            props.adjustments.length,
    },
]);

// Search filters
const payslipSearch = ref("");
const filteredPayslips = computed(() => {
    const q = payslipSearch.value.trim().toLowerCase();
    if (!q) return props.payslips.data;
    return props.payslips.data.filter(
        (ps) =>
            ps.payslip_number.toLowerCase().includes(q) ||
            ps.first_name.toLowerCase().includes(q) ||
            (ps.last_name ?? "").toLowerCase().includes(q) ||
            ps.employee_number.toLowerCase().includes(q),
    );
});

const compSearch = ref("");
const filteredCompensations = computed(() => {
    const q = compSearch.value.trim().toLowerCase();
    if (!q) return props.compensations.data;
    return props.compensations.data.filter(
        (c) =>
            c.first_name.toLowerCase().includes(q) ||
            (c.last_name ?? "").toLowerCase().includes(q) ||
            c.employee_number.toLowerCase().includes(q),
    );
});

const defaultMonthLabel = new Intl.DateTimeFormat("en-US", {
    month: "short",
    year: "2-digit",
})
    .format(new Date())
    .replace(" ", "-");

const slipGenForm = useForm({
    target_mode: "all" as "single" | "all",
    employment_id: props.employments[0]?.id ?? "",
    month_label: defaultMonthLabel,
    check_date: new Date().toISOString().slice(0, 10),
    check_number: "",
    hours_worked: "",
    rate_label: "Per Month",
    gross_amount: "" as string | number,
    deductions_amount: "" as string | number,
    send_email_immediately: false,
});

const bulkEmailForm = useForm({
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
                        Generate monthly payslips for every registered employee,
                        download formatted A4 PDFs, or email statements
                        directly.
                    </p>
                </div>
                <Link href="/administration/settings?tab=forms">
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

            <!-- 1. MONTHLY PAYSLIPS (GENERATE FOR SINGLE OR ALL EMPLOYEES + PDF + EMAIL) -->
            <div v-if="activeSection === 'payslips'" class="space-y-5">
                <Card>
                    <CardHeader>
                        <CardTitle class="text-base"
                            >Generate Monthly Payslip / Consulting Fee
                            Statement</CardTitle
                        >
                        <CardDescription>
                            Generate statements for a single employee or all
                            {{ employments.length }} registered employees using
                            your Admin-configured Payslip template.
                        </CardDescription>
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
                                        <option value="all">
                                            All Registered Employees ({{
                                                employments.length
                                            }})
                                        </option>
                                        <option value="single">
                                            Single Selected Employee
                                        </option>
                                    </select>
                                </div>

                                <div
                                    v-if="slipGenForm.target_mode === 'single'"
                                    class="md:col-span-2"
                                >
                                    <Label>Select Employee *</Label>
                                    <div class="mt-1">
                                        <SearchableSelect
                                            v-model="slipGenForm.employment_id"
                                            :options="employmentOptions"
                                            placeholder="Search employee # or name..."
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

                            <div class="grid grid-cols-1 md:grid-cols-5 gap-3">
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
                                <div
                                    v-if="slipGenForm.target_mode === 'single'"
                                >
                                    <Label>Total Pay Override (Optional)</Label>
                                    <Input
                                        v-model="slipGenForm.gross_amount"
                                        type="number"
                                        step="0.01"
                                        placeholder="Uses active salary if blank"
                                        class="mt-1"
                                    />
                                </div>
                                <div
                                    v-if="slipGenForm.target_mode === 'single'"
                                >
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
                                <Button
                                    type="submit"
                                    :disabled="slipGenForm.processing"
                                >
                                    {{
                                        slipGenForm.target_mode === "all"
                                            ? `Generate for All ${employments.length} Employees`
                                            : "Generate Employee Payslip"
                                    }}
                                </Button>
                            </div>
                        </form>

                        <!-- Bulk Monthly Email Dispatch Bar -->
                        <div
                            class="border-t pt-3 flex flex-col sm:flex-row sm:items-center justify-between gap-2 bg-slate-50 p-3 rounded-lg"
                        >
                            <div>
                                <p class="font-semibold text-slate-900">
                                    Bulk Monthly Payslip Email Dispatch
                                </p>
                                <p class="text-slate-500">
                                    Send already-generated PDF statements for a
                                    specific month to all employees via SMTP.
                                </p>
                            </div>
                            <form
                                class="flex items-center gap-2"
                                @submit.prevent="
                                    bulkEmailForm.post(
                                        '/payroll/payslips/bulk-email',
                                    )
                                "
                            >
                                <Input
                                    v-model="bulkEmailForm.month_label"
                                    placeholder="Dec-26"
                                    class="w-32 h-8 text-xs"
                                    required
                                />
                                <Button
                                    type="submit"
                                    size="sm"
                                    variant="secondary"
                                    :disabled="bulkEmailForm.processing"
                                    >Email All for Month</Button
                                >
                            </form>
                        </div>
                    </CardContent>
                </Card>

                <Card>
                    <CardHeader
                        class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-2"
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
                        <div class="relative w-64">
                            <Search
                                class="w-3.5 h-3.5 text-slate-400 absolute left-2.5 top-2"
                            />
                            <Input
                                v-model="payslipSearch"
                                placeholder="Search payslip #, employee..."
                                class="pl-8 h-8 text-xs"
                            />
                        </div>
                    </CardHeader>
                    <CardContent class="space-y-2.5 text-xs">
                        <div
                            v-for="ps in filteredPayslips"
                            :key="ps.uuid"
                            class="p-3 rounded bg-slate-50 border flex flex-col md:flex-row md:items-center justify-between gap-2"
                        >
                            <div>
                                <p class="font-semibold text-slate-900">
                                    {{ ps.payslip_number }} ·
                                    {{ ps.first_name }} {{ ps.last_name }} ({{
                                        ps.employee_number
                                    }})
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
                                            Number(ps.net_pay_amount).toFixed(2)
                                        }}</strong
                                    >
                                    · Email:
                                    <span class="font-mono">{{
                                        ps.work_email || "No email on file"
                                    }}</span>
                                </p>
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
                            </div>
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
                            v-for="comp in filteredCompensations"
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
                            <div class="grid grid-cols-3 gap-1.5">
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
                            <div class="grid grid-cols-2 gap-1.5">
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
