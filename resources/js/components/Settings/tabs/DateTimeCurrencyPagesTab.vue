<script setup lang="ts">
import { computed, ref } from "vue";
import { useForm } from "@inertiajs/vue3";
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

const livePreviewTime = computed(() => {
    try {
        return (
            new Intl.DateTimeFormat("en-CA", {
                timeZone: dtForm.default_timezone || "UTC",
                year: "numeric",
                month: "2-digit",
                day: "2-digit",
                hour: "2-digit",
                minute: "2-digit",
                second: "2-digit",
                hour12: dtForm.time_format.includes("A"),
            }).format(new Date()) + ` (${dtForm.default_timezone})`
        );
    } catch {
        return new Date().toISOString();
    }
});

const parsedRates = (): Record<string, string> => {
    try {
        const obj = JSON.parse(props.settings.exchange_rates || "{}") as Record<
            string,
            number | string
        >;
        return Object.fromEntries(
            Object.entries(obj).map(([k, v]) => [k, String(v)]),
        );
    } catch {
        return {
            USD: "1",
            BDT: "119.5",
            PHP: "58.2",
            INR: "84.1",
            PEN: "3.75",
            COP: "4250",
        };
    }
};

const currencyForm = useForm({
    base_reporting_currency: props.settings.base_reporting_currency ?? "USD",
    exchange_rates: parsedRates(),
});

const modulesForm = useForm({
    per_page: Number(props.settings.per_page ?? 15),
    module_organization: props.settings.module_organization ?? "1",
    module_employees: props.settings.module_employees ?? "1",
    module_leave_attendance: props.settings.module_leave_attendance ?? "1",
    module_payroll: props.settings.module_payroll ?? "1",
    module_recruitment: props.settings.module_recruitment ?? "1",
    module_talent_expenses: props.settings.module_talent_expenses ?? "1",
    module_reports: props.settings.module_reports ?? "1",
    module_ess: props.settings.module_ess ?? "1",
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
                <div class="grid grid-cols-1 md:grid-cols-3 gap-3 text-xs">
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

    <Card v-else>
        <CardHeader
            ><CardTitle class="text-base"
                >Page Visibility, Navigation Labels & Global
                Pagination</CardTitle
            ></CardHeader
        >
        <CardContent>
            <form
                class="space-y-4"
                @submit.prevent="
                    modulesForm.post('/administration/settings/modules')
                "
            >
                <div class="max-w-xs">
                    <Label>Global Rows Per Page</Label
                    ><Input
                        class="mt-1"
                        max="100"
                        min="5"
                        required
                        type="number"
                        v-model="modulesForm.per_page"
                    />
                </div>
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
                            Leave & Attendance</label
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
                            Talent & Expenses</label
                        ><Input
                            class="w-56 h-8 text-xs"
                            v-model="modulesForm.label_talent_expenses"
                        />
                    </div>
                </div>
                <Button type="submit">Save Page & Pagination Settings</Button>
            </form>
        </CardContent>
    </Card>
</template>
