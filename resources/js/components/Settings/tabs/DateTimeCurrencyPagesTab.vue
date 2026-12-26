<script setup lang="ts">
import { computed, ref } from "vue";
import { useForm } from "@inertiajs/vue3";
import { formatDateTimeWithConfig } from "@/composables/useDateTimeFormat";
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

const props = defineProps<{
    mode: "datetime" | "currency" | "pages";
    settings: Record<string, string>;
    companies?: Array<{
        id: number;
        code: string;
        name: string;
        company_type: string;
    }>;
    legalEntities?: Array<{
        id: number;
        code: string;
        legal_name: string;
        timezone: string;
        country_name: string;
        currency_code: string;
    }>;
    branches?: Array<{
        id: number;
        code: string;
        name: string;
        timezone: string;
        legal_entity_code: string;
    }>;
    departments?: Array<{
        id: number;
        code: string;
        name: string;
        legal_entity_code: string;
        company_name?: string;
    }>;
    currencies?: Array<{
        id: number;
        code: string;
        name: string;
        symbol: string;
    }>;
}>();

const entityTzMap = ref<Record<string, string>>(
    Object.fromEntries(
        (props.legalEntities ?? []).map((le) => [String(le.id), le.timezone]),
    ),
);
const branchTzMap = ref<Record<string, string>>(
    Object.fromEntries(
        (props.branches ?? []).map((b) => [String(b.id), b.timezone]),
    ),
);

const dtForm = useForm({
    default_timezone: props.settings.default_timezone ?? "UTC",
    date_format: props.settings.date_format ?? "Y-m-d",
    time_format: props.settings.time_format ?? "h:i:s A",
    entity_timezones: entityTzMap.value,
    branch_timezones: branchTzMap.value,
});

const livePreviewTime = computed(() =>
    formatDateTimeWithConfig(
        new Date(),
        dtForm.date_format || "Y-m-d",
        dtForm.time_format || "h:i:s A",
        dtForm.default_timezone || "UTC",
    ),
);

const parsedRates = (): Record<string, string> => {
    const activeCodes = (props.currencies ?? []).map((c) => c.code.toUpperCase());
    if (activeCodes.length === 0) {
        return {};
    }

    let saved: Record<string, number | string> = {};
    try {
        const parsed = JSON.parse(props.settings.exchange_rates || "{}");
        if (parsed && typeof parsed === "object" && !Array.isArray(parsed)) {
            saved = parsed as Record<string, number | string>;
        }
    } catch {
        saved = {};
    }

    const out: Record<string, string> = {};
    for (const code of activeCodes) {
        out[code] = saved[code] !== undefined ? String(saved[code]) : "1";
    }
    return out;
};

const currencyForm = useForm({
    base_reporting_currency:
        (props.currencies ?? []).length > 0
            ? (props.settings.base_reporting_currency ||
              props.currencies?.[0]?.code ||
              "")
            : "",
    exchange_rates: parsedRates(),
});

const initialCompanyRules = (): Record<
    string,
    { prefix: string; start: number }
> => {
    let saved: Record<string, { prefix?: string; start?: number }> = {};
    try {
        saved = JSON.parse(props.settings.emp_seq_company_rules || "{}");
    } catch {
        saved = {};
    }
    const out: Record<string, { prefix: string; start: number }> = {};
    let subIdx = 1;
    (props.companies ?? []).forEach((c) => {
        const key = String(c.id);
        const suggestedStart =
            c.company_type === "parent" ? 900001 : subIdx++ * 100000 + 1;
        out[key] = {
            prefix: saved[key]?.prefix ?? "",
            start: Number(saved[key]?.start ?? suggestedStart),
        };
    });
    return out;
};

const initialDeptRules = (): Record<
    string,
    { prefix: string; start: number }
> => {
    let saved: Record<string, { prefix?: string; start?: number }> = {};
    try {
        saved = JSON.parse(props.settings.emp_seq_department_rules || "{}");
    } catch {
        saved = {};
    }
    const out: Record<string, { prefix: string; start: number }> = {};
    (props.departments ?? []).forEach((d) => {
        const key = String(d.id);
        out[key] = {
            prefix: saved[key]?.prefix ?? "",
            start: Number(saved[key]?.start ?? 0),
        };
    });
    return out;
};

const initialTypeRules = () => {
    let saved: { temporary_start?: number;
        contract_start?: number; dept_starts?: Record<string, Record<string, number>> } = {};
    try { saved = JSON.parse(props.settings.emp_seq_type_rules || "{}"); } catch { saved = {}; }
    const mapDept = (bucket: string): Record<string, number> => {
        const out: Record<string, number> = {};
        const raw = saved.dept_starts?.[bucket] ?? {};
        (props.departments ?? []).forEach((d) => { out[String(d.id)] = Number(raw[String(d.id)] ?? 0); });
        return out;
    };
    return { contract_start: Number(saved.contract_start ?? 55000),
        temporary_start: Number(saved.temporary_start ?? 77000), dept_starts: { full_time: mapDept("full_time"), part_time: mapDept("part_time"), temporary: mapDept("temporary") } };
};

const modulesForm = useForm({
    per_page: Number(props.settings.per_page ?? 15),
    emp_seq_use_prefix: props.settings.emp_seq_use_prefix ?? "1",
    emp_seq_default_prefix: props.settings.emp_seq_default_prefix ?? "",
    emp_seq_default_start: Number(
        props.settings.emp_seq_default_start ?? 100001,
    ),
    emp_seq_company_rules: initialCompanyRules(),
    emp_seq_department_rules: initialDeptRules(),
    emp_seq_type_rules: initialTypeRules(),
    module_organization: props.settings.module_organization ?? "1",
    module_employees: props.settings.module_employees ?? "1",
    module_leave_attendance: props.settings.module_leave_attendance ?? "1",
    module_payroll: props.settings.module_payroll ?? "1",
    module_recruitment: props.settings.module_recruitment ?? "1",
    module_talent_expenses: props.settings.module_talent_expenses ?? "1",
    module_reports: props.settings.module_reports ?? "1",
    module_ess: props.settings.module_ess ?? "1",
    module_workflows: props.settings.module_workflows ?? "1",
    org_tab_teams: props.settings.org_tab_teams ?? "1",
    org_tab_positions: props.settings.org_tab_positions ?? "1",
    org_tab_projects: props.settings.org_tab_projects ?? "1",
    leave_tab_leave_requests: props.settings.leave_tab_leave_requests ?? "1",
    leave_tab_balances: props.settings.leave_tab_balances ?? "1",
    leave_tab_holidays: props.settings.leave_tab_holidays ?? "1",
    leave_tab_timesheets: props.settings.leave_tab_timesheets ?? "1",
    leave_tab_shifts: props.settings.leave_tab_shifts ?? "1",
    recruit_tab_openings: props.settings.recruit_tab_openings ?? "1",
    recruit_tab_candidates: props.settings.recruit_tab_candidates ?? "1",
    recruit_tab_offer_letters: props.settings.recruit_tab_offer_letters ?? "1",
    recruit_tab_interviews_offers: props.settings.recruit_tab_interviews_offers ?? "1",
    recruit_tab_onboarding: props.settings.recruit_tab_onboarding ?? "1",
    recruit_tab_separation: props.settings.recruit_tab_separation ?? "1",
    talent_tab_training: props.settings.talent_tab_training ?? "1",
    talent_tab_certifications: props.settings.talent_tab_certifications ?? "1",
    talent_tab_appraisals: props.settings.talent_tab_appraisals ?? "1",
    talent_tab_kpis_pips: props.settings.talent_tab_kpis_pips ?? "1",
    talent_tab_expenses: props.settings.talent_tab_expenses ?? "1",
    wf_tab_workflows: props.settings.wf_tab_workflows ?? "1",
    wf_tab_delegations: props.settings.wf_tab_delegations ?? "1",
    wf_tab_custom_fields: props.settings.wf_tab_custom_fields ?? "1",
    audit_tab_audit_trail: props.settings.audit_tab_audit_trail ?? "1",
    audit_tab_login_security: props.settings.audit_tab_login_security ?? "1",
    audit_tab_privacy_retention: props.settings.audit_tab_privacy_retention ?? "1",
    audit_tab_notifications_backups: props.settings.audit_tab_notifications_backups ?? "1",
    payroll_tab_payslips: props.settings.payroll_tab_payslips ?? "1",
    payroll_tab_runs: props.settings.payroll_tab_runs ?? "1",
    payroll_tab_compensations: props.settings.payroll_tab_compensations ?? "1",
    payroll_tab_components_adj: props.settings.payroll_tab_components_adj ?? "1",
    label_organization:
        props.settings.label_organization ?? "Organization & Entities",
    label_employees:
        props.settings.label_employees ?? "Employees, Docs & Banking",
    label_leave_attendance:
        props.settings.label_leave_attendance ?? "Leave & Attendance",
    label_payroll: props.settings.label_payroll ?? "Compensation & Payroll",
    label_recruitment:
        props.settings.label_recruitment ?? "Recruitment & Lifecycle",
    label_talent_expenses:
        props.settings.label_talent_expenses ??
        "Performance, Training & Expenses",
    label_reports: props.settings.label_reports ?? "Reports & Analytics",
    label_workflows:
        props.settings.label_workflows ?? "Workflows, Delegations & Fields",
});
</script>

<template>
    <form
        v-if="mode === 'datetime'"
        class="space-y-5"
        @submit.prevent="dtForm.post('/administration/settings/datetime')"
    >
        <Card>
            <CardHeader class="flex flex-row items-center justify-between">
                <div>
                    <CardTitle class="text-base"
                        >Global Date, Time & Multi-Country / Branch
                        Timezones</CardTitle
                    ><CardDescription
                        >Configure system default timezone and display
                        formats.</CardDescription
                    >
                </div>
                <Button type="submit">Save Date & Timezone</Button>
            </CardHeader>
            <CardContent class="space-y-5">
                <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
                    <div>
                        <Label>System Default Timezone</Label>
                        <select
                            v-model="dtForm.default_timezone"
                            class="mt-1 w-full rounded-md border border-slate-300 px-3 py-2 text-sm"
                        >
                            <option value="UTC">UTC</option>
                            <option value="Asia/Dhaka">
                                Asia/Dhaka (UTC+06:00)
                            </option>
                            <option value="America/New_York">
                                America/New_York (EST/EDT)
                            </option>
                            <option value="Asia/Manila">
                                Asia/Manila (UTC+08:00)
                            </option>
                            <option value="Asia/Kolkata">
                                Asia/Kolkata (UTC+05:30)
                            </option>
                            <option value="America/Lima">America/Lima</option>
                            <option value="America/Bogota">
                                America/Bogota
                            </option>
                            <option value="Europe/London">Europe/London</option>
                        </select>
                    </div>
                    <div>
                        <Label>Date Format</Label>
                        <select
                            v-model="dtForm.date_format"
                            class="mt-1 w-full rounded-md border border-slate-300 px-3 py-2 text-sm"
                        >
                            <option value="Y-m-d">YYYY-MM-DD</option>
                            <option value="d/m/Y">DD/MM/YYYY</option>
                            <option value="m/d/Y">MM/DD/YYYY</option>
                            <option value="d M Y">DD MMM YYYY</option>
                        </select>
                    </div>
                    <div>
                        <Label>Time Format</Label>
                        <select
                            v-model="dtForm.time_format"
                            class="mt-1 w-full rounded-md border border-slate-300 px-3 py-2 text-sm"
                        >
                            <option value="h:i:s A">
                                12-Hour AM/PM with Seconds
                            </option>
                            <option value="h:i A">12-Hour AM/PM</option>
                            <option value="H:i:s">24-Hour with Seconds</option>
                            <option value="H:i">24-Hour</option>
                        </select>
                    </div>
                </div>
                <div
                    class="rounded-lg border bg-slate-50 px-4 py-2.5 text-xs text-slate-700"
                >
                    <strong>Preview:</strong>
                    <span class="font-mono">{{ livePreviewTime }}</span>
                </div>
                <div class="grid grid-cols-1 lg:grid-cols-2 gap-6 pt-2">
                    <div class="space-y-2">
                        <p
                            class="text-xs font-bold uppercase tracking-wider text-slate-600"
                        >
                            Country Legal Entity Timezones
                        </p>
                        <div
                            v-for="le in legalEntities ?? []"
                            :key="le.id"
                            class="flex items-center justify-between gap-2 p-2.5 rounded border bg-white text-xs"
                        >
                            <span
                                ><strong>{{ le.code }}</strong> ·
                                {{ le.legal_name }}</span
                            >
                            <Input
                                class="w-48 h-7 text-xs font-mono"
                                v-model="dtForm.entity_timezones[String(le.id)]"
                            />
                        </div>
                    </div>
                    <div class="space-y-2">
                        <p
                            class="text-xs font-bold uppercase tracking-wider text-slate-600"
                        >
                            Branch Office Timezones
                        </p>
                        <div
                            v-for="br in branches ?? []"
                            :key="br.id"
                            class="flex items-center justify-between gap-2 p-2.5 rounded border bg-white text-xs"
                        >
                            <span
                                ><strong>{{ br.code }}</strong> ·
                                {{ br.name }}</span
                            >
                            <Input
                                class="w-48 h-7 text-xs font-mono"
                                v-model="dtForm.branch_timezones[String(br.id)]"
                            />
                        </div>
                    </div>
                </div>
            </CardContent>
        </Card>
    </form>

    <form
        v-else-if="mode === 'currency'"
        class="space-y-5"
        @submit.prevent="currencyForm.post('/administration/settings/currency')"
    >
        <Card>
            <CardHeader class="flex flex-row items-center justify-between">
                <div>
                    <CardTitle class="text-base"
                        >Base Reporting Currency & FX Rates</CardTitle
                    >
                </div>
                <Button type="submit">Save Currency & Rates</Button>
            </CardHeader>
            <CardContent class="space-y-4">
                <div class="max-w-xs">
                    <Label>Base Consolidated Reporting Currency</Label>
                    <select
                        v-model="currencyForm.base_reporting_currency"
                        class="mt-1 w-full rounded-md border border-slate-300 px-3 py-2 text-sm"
                    >
                        <option
                            v-for="c in currencies ?? []"
                            :key="c.id"
                            :value="c.code"
                        >
                            {{ c.code }} — {{ c.name }}
                        </option>
                    </select>
                </div>
                <div
                    v-if="(currencies ?? []).length === 0"
                    class="rounded-lg border border-dashed border-slate-300 bg-slate-50 p-4 text-xs text-slate-600"
                >
                    No currencies configured yet. Create your currencies first in
                    <strong>Organization &amp; Entities</strong>, then return here
                    to set your base reporting currency and exchange rates.
                </div>
                <div
                    v-else
                    class="grid grid-cols-1 md:grid-cols-3 gap-3 text-xs"
                >
                    <div
                        v-for="(rate, code) in currencyForm.exchange_rates"
                        :key="code"
                        class="p-3 rounded border bg-slate-50 flex items-center justify-between"
                    >
                        <span class="font-bold"
                            >1 {{ currencyForm.base_reporting_currency }} =
                            {{ code }}</span
                        >
                        <Input
                            class="w-32 h-8 text-xs font-mono"
                            step="0.0001"
                            type="number"
                            v-model="currencyForm.exchange_rates[code]"
                        />
                    </div>
                </div>
            </CardContent>
        </Card>
    </form>

    <form
        v-else
        class="space-y-6"
        @submit.prevent="modulesForm.post('/administration/settings/modules')"
    >
        <!-- AUTO EMPLOYEE ID & CODE SEQUENCE MANAGER -->
        <Card>
            <CardHeader class="flex flex-row items-center justify-between">
                <div>
                    <CardTitle class="text-base"
                        >Automated Employee Number Sequences (HQ, Subsidiaries
                        &amp; Departments)</CardTitle
                    >
                    <CardDescription
                        >Set starting Employee ID ranges per Company /
                        Subsidiary (e.g. Choice Staffing starts at 100001,
                        Global Health Care at 200001, HQ at 900001) and
                        optionally override specific
                        departments.</CardDescription
                    >
                </div>
                <Button type="submit">Save Sequences &amp; Settings</Button>
            </CardHeader>
            <CardContent class="space-y-5 text-xs">
                <div
                    class="grid grid-cols-1 md:grid-cols-3 gap-4 border-b pb-4"
                >
                    <div>
                        <Label>Global Rows Per Page</Label>
                        <Input
                            class="mt-1"
                            max="100"
                            min="5"
                            required
                            type="number"
                            v-model="modulesForm.per_page"
                        />
                    </div>
                    <div class="flex items-center gap-2 pt-5">
                        <input
                            id="emp_seq_use_prefix"
                            type="checkbox"
                            class="h-4 w-4 rounded border-slate-300"
                            :checked="modulesForm.emp_seq_use_prefix === '1'"
                            @change="modulesForm.emp_seq_use_prefix = ($event.target as HTMLInputElement).checked ? '1' : '0'"
                        />
                        <Label for="emp_seq_use_prefix" class="cursor-pointer">Enable Employee ID Prefixes</Label>
                    </div>
                    <div>
                        <Label>Default Employee ID Prefix (Optional)</Label>
                        <Input
                            class="mt-1 font-mono"
                            placeholder="Leave blank for pure numeric (100001)"
                            v-model="modulesForm.emp_seq_default_prefix"
                        />
                    </div>
                    <div>
                        <Label>Default Fallback Starting Number</Label>
                        <Input
                            class="mt-1 font-mono"
                            type="number"
                            min="1"
                            required
                            v-model="modulesForm.emp_seq_default_start"
                        />
                    </div>
                </div>

                <!-- COMPANY / SUBSIDIARY RANGES -->
                <div v-if="(companies ?? []).length > 0" class="space-y-2">
                    <p
                        class="font-bold uppercase tracking-wider text-slate-700"
                    >
                        1. Head Office &amp; Subsidiary Company Employee ID
                        Ranges
                    </p>
                    <div class="grid grid-cols-1 md:grid-cols-2 gap-2.5">
                        <div
                            v-for="comp in companies"
                            :key="comp.id"
                            class="p-2.5 rounded border bg-slate-50 flex items-center justify-between gap-2"
                        >
                            <div class="min-w-0">
                                <p
                                    class="font-semibold text-slate-900 truncate"
                                >
                                    {{ comp.name }}
                                </p>
                                <p class="text-slate-500 font-mono">
                                    {{
                                        comp.company_type === "parent"
                                            ? "HQ"
                                            : "Subsidiary"
                                    }}
                                    · {{ comp.code }}
                                </p>
                            </div>
                            <div
                                v-if="
                                    modulesForm.emp_seq_company_rules[
                                        String(comp.id)
                                    ]
                                "
                                class="flex items-center gap-1.5 shrink-0"
                            >
                                <Input
                                    v-model="
                                        modulesForm.emp_seq_company_rules[
                                            String(comp.id)
                                        ].prefix
                                    "
                                    placeholder="Prefix"
                                    class="w-20 h-8 text-xs font-mono bg-white"
                                />
                                <Input
                                    v-model="
                                        modulesForm.emp_seq_company_rules[
                                            String(comp.id)
                                        ].start
                                    "
                                    type="number"
                                    min="1"
                                    placeholder="100001"
                                    class="w-28 h-8 text-xs font-mono bg-white"
                                />
                            </div>
                        </div>
                    </div>
                </div>

                <!-- DEPARTMENT-SPECIFIC OVERRIDES -->
                <div
                    v-if="(departments ?? []).length > 0"
                    class="space-y-2 border-t pt-4"
                >
                    <p
                        class="font-bold uppercase tracking-wider text-slate-600"
                    >
                        2. Department-Specific Overrides (Leave 0 to Inherit
                        Company Sequence)
                    </p>
                    <div class="grid grid-cols-1 md:grid-cols-2 gap-2.5">
                        <div
                            v-for="d in departments"
                            :key="d.id"
                            class="p-2.5 rounded border bg-white flex items-center justify-between gap-2"
                        >
                            <div class="min-w-0">
                                <p
                                    class="font-semibold text-slate-900 truncate"
                                >
                                    {{
                                        d.company_name
                                            ? `${d.company_name} — `
                                            : ""
                                    }}{{ d.name }}
                                </p>
                                <p class="text-slate-500 font-mono">
                                    {{ d.legal_entity_code }} · {{ d.code }}
                                </p>
                            </div>
                            <div
                                v-if="
                                    modulesForm.emp_seq_department_rules[
                                        String(d.id)
                                    ]
                                "
                                class="flex items-center gap-1.5 shrink-0"
                            >
                                <Input
                                    v-model="
                                        modulesForm.emp_seq_department_rules[
                                            String(d.id)
                                        ].prefix
                                    "
                                    placeholder="Prefix"
                                    class="w-20 h-8 text-xs font-mono"
                                />
                                <Input
                                    v-model="
                                        modulesForm.emp_seq_department_rules[
                                            String(d.id)
                                        ].start
                                    "
                                    type="number"
                                    min="0"
                                    placeholder="0 (Inherit)"
                                    class="w-28 h-8 text-xs font-mono"
                                />
                            </div>
                        </div>
                    </div>
                </div>

                <div class="border-t pt-4 space-y-3">
                    <div class="flex flex-wrap items-end justify-between gap-4">
                        <div>
                            <p class="font-semibold text-slate-800">
                                3. Employment Type &amp; Department Starting Numbers
                            </p>
                            <p class="text-slate-500">
                                Contractual defaults to 550000; Full-Time, Part-Time, and Temporary can override starting numbers per department (0 inherits).
                            </p>
                        </div>
                        <div class="w-56">
                            <Label>Generation Mode</Label>
                            <select
                                class="mt-1 h-8 w-full rounded border bg-white px-2 text-xs"
                                v-model="modulesForm.emp_seq_type_rules.mode"
                            >
                                <option value="sequential">Sequential (Band Start)</option>
                                <option value="random_meaningful">Random Meaningful (Band-Scoped)</option>
                            </select>
                        </div>
                        <div class="w-48">
                            <Label>Contractual Start #</Label>
                            <Input
                                class="mt-1 h-8 text-xs font-mono"
                                type="number"
                                min="1"
                                v-model="modulesForm.emp_seq_type_rules.contract_start"
                            />
                        </div>
                        <div class="w-48">
                            <Label>Temporary Start #</Label>
                            <Input
                                class="mt-1 h-8 text-xs font-mono"
                                type="number"
                                min="1"
                                v-model="modulesForm.emp_seq_type_rules.temporary_start"
                            />
                        </div>
                        </div>
<div class="grid grid-cols-1 md:grid-cols-2 gap-2.5">
                        <div
                            v-for="d in departments"
                            :key="`type-${d.id}`"
                            class="p-2.5 rounded border bg-white space-y-2"
                        >
                            <div class="min-w-0">
                                <p class="font-semibold text-slate-900 truncate">
                                    {{ d.company_name ? `${d.company_name} — ` : "" }}{{ d.name }}
                                </p>
                                <p class="text-slate-500 font-mono">
                                    {{ d.legal_entity_code }} · {{ d.code }}
                                </p>
                            </div>
                            <div class="grid grid-cols-3 gap-1.5">
                                <div>
                                    <Label class="text-[11px] text-slate-500">Full-Time</Label>
                                    <Input
                                        type="number"
                                        min="0"
                                        placeholder="0"
                                        class="h-8 text-xs font-mono"
                                        v-model="modulesForm.emp_seq_type_rules.dept_starts.full_time[String(d.id)]"
                                    />
                                </div>
                                <div>
                                    <Label class="text-[11px] text-slate-500">Part-Time</Label>
                                    <Input
                                        type="number"
                                        min="0"
                                        placeholder="0"
                                        class="h-8 text-xs font-mono"
                                        v-model="modulesForm.emp_seq_type_rules.dept_starts.part_time[String(d.id)]"
                                    />
                                </div>
                                <div>
                                    <Label class="text-[11px] text-slate-500">Temporary</Label>
                                    <Input
                                        type="number"
                                        min="0"
                                        placeholder="0"
                                        class="h-8 text-xs font-mono"
                                        v-model="modulesForm.emp_seq_type_rules.dept_starts.temporary[String(d.id)]"
                                    />
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                <p
                    v-if="
                        (companies ?? []).length === 0 &&
                        (departments ?? []).length === 0
                    "
                    class="text-slate-500"
                >
                    Create your Head Office &amp; Subsidiary Companies in
                    <strong>Organization &amp; Entities</strong> first, then
                    configure each company's starting Employee ID range right
                    here.
                </p>
            </CardContent>
        </Card>

        <!-- PAGE VISIBILITY & LABELS -->
        <Card>
            <CardHeader>
                <CardTitle class="text-base"
                    >Page Visibility &amp; Navigation Labels</CardTitle
                >
            </CardHeader>
            <CardContent class="space-y-4">
                <div class="grid grid-cols-1 md:grid-cols-2 gap-3 text-xs">
                    <div
                        class="p-3 rounded border bg-slate-50 flex items-center justify-between gap-2"
                    >
                        <label class="flex items-center gap-2 font-semibold"
                            ><input
                                type="checkbox"
                                :checked="
                                    modulesForm.module_organization === '1'
                                "
                                @change="
                                    modulesForm.module_organization = (
                                        $event.target as HTMLInputElement
                                    ).checked
                                        ? '1'
                                        : '0'
                                "
                            />
                            Organization</label
                        ><Input
                            class="w-56 h-8 text-xs"
                            v-model="modulesForm.label_organization"
                        />
                    </div>
                    <div
                        class="p-3 rounded border bg-slate-50 flex items-center justify-between gap-2"
                    >
                        <label class="flex items-center gap-2 font-semibold"
                            ><input
                                type="checkbox"
                                :checked="modulesForm.module_employees === '1'"
                                @change="
                                    modulesForm.module_employees = (
                                        $event.target as HTMLInputElement
                                    ).checked
                                        ? '1'
                                        : '0'
                                "
                            />
                            Employees</label
                        ><Input
                            class="w-56 h-8 text-xs"
                            v-model="modulesForm.label_employees"
                        />
                    </div>
                    <div
                        class="p-3 rounded border bg-slate-50 flex items-center justify-between gap-2"
                    >
                        <label class="flex items-center gap-2 font-semibold"
                            ><input
                                type="checkbox"
                                :checked="
                                    modulesForm.module_leave_attendance === '1'
                                "
                                @change="
                                    modulesForm.module_leave_attendance = (
                                        $event.target as HTMLInputElement
                                    ).checked
                                        ? '1'
                                        : '0'
                                "
                            />
                            Leave &amp; Attendance</label
                        ><Input
                            class="w-56 h-8 text-xs"
                            v-model="modulesForm.label_leave_attendance"
                        />
                    </div>
                    <div
                        class="p-3 rounded border bg-slate-50 flex items-center justify-between gap-2"
                    >
                        <label class="flex items-center gap-2 font-semibold"
                            ><input
                                type="checkbox"
                                :checked="modulesForm.module_payroll === '1'"
                                @change="
                                    modulesForm.module_payroll = (
                                        $event.target as HTMLInputElement
                                    ).checked
                                        ? '1'
                                        : '0'
                                "
                            />
                            Payroll</label
                        ><Input
                            class="w-56 h-8 text-xs"
                            v-model="modulesForm.label_payroll"
                        />
                    </div>
                    <div
                        class="p-3 rounded border bg-slate-50 flex items-center justify-between gap-2"
                    >
                        <label class="flex items-center gap-2 font-semibold"
                            ><input
                                type="checkbox"
                                :checked="
                                    modulesForm.module_recruitment === '1'
                                "
                                @change="
                                    modulesForm.module_recruitment = (
                                        $event.target as HTMLInputElement
                                    ).checked
                                        ? '1'
                                        : '0'
                                "
                            />
                            Recruitment</label
                        ><Input
                            class="w-56 h-8 text-xs"
                            v-model="modulesForm.label_recruitment"
                        />
                    </div>
                    <div
                        class="p-3 rounded border bg-slate-50 flex items-center justify-between gap-2"
                    >
                        <label class="flex items-center gap-2 font-semibold"
                            ><input
                                type="checkbox"
                                :checked="
                                    modulesForm.module_talent_expenses === '1'
                                "
                                @change="
                                    modulesForm.module_talent_expenses = (
                                        $event.target as HTMLInputElement
                                    ).checked
                                        ? '1'
                                        : '0'
                                "
                            />
                            Talent &amp; Expenses</label
                        ><Input
                            class="w-56 h-8 text-xs"
                            v-model="modulesForm.label_talent_expenses"
                        />
                    </div>
                    <div
                        class="p-3 rounded border bg-slate-50 flex items-center justify-between gap-2"
                    >
                        <label class="flex items-center gap-2 font-semibold"
                            ><input
                                type="checkbox"
                                :checked="modulesForm.module_reports === '1'"
                                @change="
                                    modulesForm.module_reports = (
                                        $event.target as HTMLInputElement
                                    ).checked
                                        ? '1'
                                        : '0'
                                "
                            />
                            Reports &amp; Analytics</label
                        ><Input
                            class="w-56 h-8 text-xs"
                            v-model="modulesForm.label_reports"
                        />
                    </div>
                    <div
                        class="p-3 rounded border bg-slate-50 flex items-center justify-between gap-2"
                    >
                        <label class="flex items-center gap-2 font-semibold"
                            ><input
                                type="checkbox"
                                :checked="modulesForm.module_workflows === '1'"
                                @change="
                                    modulesForm.module_workflows = (
                                        $event.target as HTMLInputElement
                                    ).checked
                                        ? '1'
                                        : '0'
                                "
                            />
                            Workflows &amp; Fields</label
                        ><Input
                            class="w-56 h-8 text-xs"
                            v-model="modulesForm.label_workflows"
                        />
                    </div>
                    <div
                        class="p-3 rounded border bg-slate-50 flex items-center justify-between gap-2"
                    >
                        <label class="flex items-center gap-2 font-semibold"
                            ><input
                                type="checkbox"
                                :checked="modulesForm.module_ess === '1'"
                                @change="
                                    modulesForm.module_ess = (
                                        $event.target as HTMLInputElement
                                    ).checked
                                        ? '1'
                                        : '0'
                                "
                            />
                            Employee Self-Service (ESS)</label
                        ><span class="text-slate-400">Portal module</span>
                    </div>
                </div>
                                <!-- Granular Sub-Tab Visibility for ALL Modules -->
                <div class="border-t pt-5 space-y-5">
                    <div>
                        <p class="text-xs font-bold uppercase tracking-wider text-slate-900">
                            Granular Sub-Tab Visibility (Demo Control for Every Module)
                        </p>
                        <p class="text-[11px] text-slate-500">
                            Keep a main module visible in the sidebar while hiding individual sub-tabs you aren't demoing yet. For <strong>Organization &amp; Entities</strong>, the 5 core setup tiers are required and only the 3 optional tiers can be toggled.
                        </p>
                    </div>

                    <!-- Organization & Entities (3 Optional Only) -->
                    <div class="rounded-lg border bg-slate-50/70 p-3 space-y-2">
                        <p class="text-[11px] font-bold uppercase tracking-wider text-slate-700">
                            Organization &amp; Entities — 5 Core Required, 3 Optional
                        </p>
                        <div class="grid grid-cols-1 md:grid-cols-3 gap-2 text-xs">
                            <label class="p-2 rounded border bg-white flex items-center gap-2 font-medium cursor-pointer">
                                <input type="checkbox" :checked="modulesForm.org_tab_teams === '1'" @change="modulesForm.org_tab_teams = ($event.target as HTMLInputElement).checked ? '1' : '0'" />
                                Teams &amp; Squads <span class="text-slate-400">(Optional)</span>
                            </label>
                            <label class="p-2 rounded border bg-white flex items-center gap-2 font-medium cursor-pointer">
                                <input type="checkbox" :checked="modulesForm.org_tab_positions === '1'" @change="modulesForm.org_tab_positions = ($event.target as HTMLInputElement).checked ? '1' : '0'" />
                                Job Positions &amp; Grades <span class="text-slate-400">(Optional)</span>
                            </label>
                            <label class="p-2 rounded border bg-white flex items-center gap-2 font-medium cursor-pointer">
                                <input type="checkbox" :checked="modulesForm.org_tab_projects === '1'" @change="modulesForm.org_tab_projects = ($event.target as HTMLInputElement).checked ? '1' : '0'" />
                                Cost Centres &amp; Projects <span class="text-slate-400">(Optional)</span>
                            </label>
                        </div>
                    </div>

                    <!-- Compensation & Payroll -->
                    <div class="rounded-lg border bg-slate-50/70 p-3 space-y-2">
                        <p class="text-[11px] font-bold uppercase tracking-wider text-slate-700">
                            Compensation &amp; Payroll
                        </p>
                        <div class="grid grid-cols-1 md:grid-cols-2 gap-2 text-xs">
                            <label class="p-2 rounded border bg-white flex items-center gap-2 font-medium cursor-pointer">
                                <input type="checkbox" :checked="modulesForm.payroll_tab_payslips === '1'" @change="modulesForm.payroll_tab_payslips = ($event.target as HTMLInputElement).checked ? '1' : '0'" />
                                1. Monthly Payslips (Generate, PDF &amp; Email)
                            </label>
                            <label class="p-2 rounded border bg-white flex items-center gap-2 font-medium cursor-pointer">
                                <input type="checkbox" :checked="modulesForm.payroll_tab_runs === '1'" @change="modulesForm.payroll_tab_runs = ($event.target as HTMLInputElement).checked ? '1' : '0'" />
                                2. Payroll Runs, CSV Exports &amp; Payment Batches
                            </label>
                            <label class="p-2 rounded border bg-white flex items-center gap-2 font-medium cursor-pointer">
                                <input type="checkbox" :checked="modulesForm.payroll_tab_compensations === '1'" @change="modulesForm.payroll_tab_compensations = ($event.target as HTMLInputElement).checked ? '1' : '0'" />
                                3. Salary Packages &amp; Revision History
                            </label>
                            <label class="p-2 rounded border bg-white flex items-center gap-2 font-medium cursor-pointer">
                                <input type="checkbox" :checked="modulesForm.payroll_tab_components_adj === '1'" @change="modulesForm.payroll_tab_components_adj = ($event.target as HTMLInputElement).checked ? '1' : '0'" />
                                4. Recurring Allowances, Deductions &amp; Bonuses
                            </label>
                        </div>
                    </div>

                    <!-- Leave & Attendance -->
                    <div class="rounded-lg border bg-slate-50/70 p-3 space-y-2">
                        <p class="text-[11px] font-bold uppercase tracking-wider text-slate-700">
                            Leave &amp; Attendance
                        </p>
                        <div class="grid grid-cols-1 md:grid-cols-2 gap-2 text-xs">
                            <label class="p-2 rounded border bg-white flex items-center gap-2 font-medium cursor-pointer">
                                <input type="checkbox" :checked="modulesForm.leave_tab_leave_requests === '1'" @change="modulesForm.leave_tab_leave_requests = ($event.target as HTMLInputElement).checked ? '1' : '0'" />
                                1. Leave Requests &amp; Team Calendar
                            </label>
                            <label class="p-2 rounded border bg-white flex items-center gap-2 font-medium cursor-pointer">
                                <input type="checkbox" :checked="modulesForm.leave_tab_balances === '1'" @change="modulesForm.leave_tab_balances = ($event.target as HTMLInputElement).checked ? '1' : '0'" />
                                2. Leave Quotas, Bulk Upload &amp; Policies
                            </label>
                            <label class="p-2 rounded border bg-white flex items-center gap-2 font-medium cursor-pointer">
                                <input type="checkbox" :checked="modulesForm.leave_tab_holidays === '1'" @change="modulesForm.leave_tab_holidays = ($event.target as HTMLInputElement).checked ? '1' : '0'" />
                                3. Paid Holidays (Company / Country / Branch)
                            </label>
                            <label class="p-2 rounded border bg-white flex items-center gap-2 font-medium cursor-pointer">
                                <input type="checkbox" :checked="modulesForm.leave_tab_timesheets === '1'" @change="modulesForm.leave_tab_timesheets = ($event.target as HTMLInputElement).checked ? '1' : '0'" />
                                4. Timesheets &amp; Overtime
                            </label>
                            <label class="p-2 rounded border bg-white flex items-center gap-2 font-medium cursor-pointer">
                                <input type="checkbox" :checked="modulesForm.leave_tab_shifts === '1'" @change="modulesForm.leave_tab_shifts = ($event.target as HTMLInputElement).checked ? '1' : '0'" />
                                5. Shifts, Rosters &amp; Attendance Corrections
                            </label>
                        </div>
                    </div>

                    <!-- Recruitment & Lifecycle -->
                    <div class="rounded-lg border bg-slate-50/70 p-3 space-y-2">
                        <p class="text-[11px] font-bold uppercase tracking-wider text-slate-700">
                            Recruitment &amp; Lifecycle
                        </p>
                        <div class="grid grid-cols-1 md:grid-cols-2 gap-2 text-xs">
                            <label class="p-2 rounded border bg-white flex items-center gap-2 font-medium cursor-pointer">
                                <input type="checkbox" :checked="modulesForm.recruit_tab_openings === '1'" @change="modulesForm.recruit_tab_openings = ($event.target as HTMLInputElement).checked ? '1' : '0'" />
                                1. Job Requisitions &amp; Openings
                            </label>
                            <label class="p-2 rounded border bg-white flex items-center gap-2 font-medium cursor-pointer">
                                <input type="checkbox" :checked="modulesForm.recruit_tab_candidates === '1'" @change="modulesForm.recruit_tab_candidates = ($event.target as HTMLInputElement).checked ? '1' : '0'" />
                                2. Candidate Pipeline &amp; CV Vault
                            </label>
                            <label class="p-2 rounded border bg-white flex items-center gap-2 font-medium cursor-pointer">
                                <input type="checkbox" :checked="modulesForm.recruit_tab_offer_letters === '1'" @change="modulesForm.recruit_tab_offer_letters = ($event.target as HTMLInputElement).checked ? '1' : '0'" />
                                3. Offer Letters (4-Page PDF + E-Sign)
                            </label>
                            <label class="p-2 rounded border bg-white flex items-center gap-2 font-medium cursor-pointer">
                                <input type="checkbox" :checked="modulesForm.recruit_tab_interviews_offers === '1'" @change="modulesForm.recruit_tab_interviews_offers = ($event.target as HTMLInputElement).checked ? '1' : '0'" />
                                4. Interview Scheduling &amp; Pipeline Job Offers
                            </label>
                            <label class="p-2 rounded border bg-white flex items-center gap-2 font-medium cursor-pointer">
                                <input type="checkbox" :checked="modulesForm.recruit_tab_onboarding === '1'" @change="modulesForm.recruit_tab_onboarding = ($event.target as HTMLInputElement).checked ? '1' : '0'" />
                                4. Onboarding Checklists &amp; IT Assets
                            </label>
                            <label class="p-2 rounded border bg-white flex items-center gap-2 font-medium cursor-pointer">
                                <input type="checkbox" :checked="modulesForm.recruit_tab_separation === '1'" @change="modulesForm.recruit_tab_separation = ($event.target as HTMLInputElement).checked ? '1' : '0'" />
                                5. Resignations, Terminations &amp; Settlements
                            </label>
                        </div>
                    </div>

                    <!-- Performance, Training & Expenses -->
                    <div class="rounded-lg border bg-slate-50/70 p-3 space-y-2">
                        <p class="text-[11px] font-bold uppercase tracking-wider text-slate-700">
                            Performance, Training &amp; Expenses
                        </p>
                        <div class="grid grid-cols-1 md:grid-cols-2 gap-2 text-xs">
                            <label class="p-2 rounded border bg-white flex items-center gap-2 font-medium cursor-pointer">
                                <input type="checkbox" :checked="modulesForm.talent_tab_training === '1'" @change="modulesForm.talent_tab_training = ($event.target as HTMLInputElement).checked ? '1' : '0'" />
                                1. Training Courses &amp; Enrolments
                            </label>
                            <label class="p-2 rounded border bg-white flex items-center gap-2 font-medium cursor-pointer">
                                <input type="checkbox" :checked="modulesForm.talent_tab_certifications === '1'" @change="modulesForm.talent_tab_certifications = ($event.target as HTMLInputElement).checked ? '1' : '0'" />
                                2. Certifications &amp; Skills Matrix
                            </label>
                            <label class="p-2 rounded border bg-white flex items-center gap-2 font-medium cursor-pointer">
                                <input type="checkbox" :checked="modulesForm.talent_tab_appraisals === '1'" @change="modulesForm.talent_tab_appraisals = ($event.target as HTMLInputElement).checked ? '1' : '0'" />
                                3. Appraisal Cycles &amp; Ratings
                            </label>
                            <label class="p-2 rounded border bg-white flex items-center gap-2 font-medium cursor-pointer">
                                <input type="checkbox" :checked="modulesForm.talent_tab_kpis_pips === '1'" @change="modulesForm.talent_tab_kpis_pips = ($event.target as HTMLInputElement).checked ? '1' : '0'" />
                                4. KPIs, PIPs &amp; Development Plans
                            </label>
                            <label class="p-2 rounded border bg-white flex items-center gap-2 font-medium cursor-pointer">
                                <input type="checkbox" :checked="modulesForm.talent_tab_expenses === '1'" @change="modulesForm.talent_tab_expenses = ($event.target as HTMLInputElement).checked ? '1' : '0'" />
                                5. Expense Claims &amp; Reimbursements
                            </label>
                        </div>
                    </div>

                    <!-- Workflows, Delegations & Fields -->
                    <div class="rounded-lg border bg-slate-50/70 p-3 space-y-2">
                        <p class="text-[11px] font-bold uppercase tracking-wider text-slate-700">
                            Workflows, Delegations &amp; Fields
                        </p>
                        <div class="grid grid-cols-1 md:grid-cols-3 gap-2 text-xs">
                            <label class="p-2 rounded border bg-white flex items-center gap-2 font-medium cursor-pointer">
                                <input type="checkbox" :checked="modulesForm.wf_tab_workflows === '1'" @change="modulesForm.wf_tab_workflows = ($event.target as HTMLInputElement).checked ? '1' : '0'" />
                                1. Approval Workflows &amp; Steps
                            </label>
                            <label class="p-2 rounded border bg-white flex items-center gap-2 font-medium cursor-pointer">
                                <input type="checkbox" :checked="modulesForm.wf_tab_delegations === '1'" @change="modulesForm.wf_tab_delegations = ($event.target as HTMLInputElement).checked ? '1' : '0'" />
                                2. Out-of-Office Delegations
                            </label>
                            <label class="p-2 rounded border bg-white flex items-center gap-2 font-medium cursor-pointer">
                                <input type="checkbox" :checked="modulesForm.wf_tab_custom_fields === '1'" @change="modulesForm.wf_tab_custom_fields = ($event.target as HTMLInputElement).checked ? '1' : '0'" />
                                3. Dynamic Custom Fields
                            </label>
                        </div>
                    </div>

                    <!-- Security Governance & Audit Logs -->
                    <div class="rounded-lg border bg-slate-50/70 p-3 space-y-2">
                        <p class="text-[11px] font-bold uppercase tracking-wider text-slate-700">
                            Security Governance &amp; Audit Logs
                        </p>
                        <div class="grid grid-cols-1 md:grid-cols-2 gap-2 text-xs">
                            <label class="p-2 rounded border bg-white flex items-center gap-2 font-medium cursor-pointer">
                                <input type="checkbox" :checked="modulesForm.audit_tab_audit_trail === '1'" @change="modulesForm.audit_tab_audit_trail = ($event.target as HTMLInputElement).checked ? '1' : '0'" />
                                1. Immutable Audit &amp; PII Access Logs
                            </label>
                            <label class="p-2 rounded border bg-white flex items-center gap-2 font-medium cursor-pointer">
                                <input type="checkbox" :checked="modulesForm.audit_tab_login_security === '1'" @change="modulesForm.audit_tab_login_security = ($event.target as HTMLInputElement).checked ? '1' : '0'" />
                                2. Login History &amp; Security Events
                            </label>
                            <label class="p-2 rounded border bg-white flex items-center gap-2 font-medium cursor-pointer">
                                <input type="checkbox" :checked="modulesForm.audit_tab_privacy_retention === '1'" @change="modulesForm.audit_tab_privacy_retention = ($event.target as HTMLInputElement).checked ? '1' : '0'" />
                                3. Data Retention &amp; Country Privacy
                            </label>
                            <label class="p-2 rounded border bg-white flex items-center gap-2 font-medium cursor-pointer">
                                <input type="checkbox" :checked="modulesForm.audit_tab_notifications_backups === '1'" @change="modulesForm.audit_tab_notifications_backups = ($event.target as HTMLInputElement).checked ? '1' : '0'" />
                                4. Notification Rules &amp; Snapshots
                            </label>
                        </div>
                    </div>
                </div>

                <Button type="submit"
                    >Save Page &amp; Pagination Settings</Button
                >
            </CardContent>
        </Card>
    </form>
</template>
