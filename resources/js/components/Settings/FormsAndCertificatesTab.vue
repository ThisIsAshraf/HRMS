<script setup lang="ts">
import { computed, ref } from "vue";
import { useForm } from "@inertiajs/vue3";
import OfferLetterTemplateForm from "@/components/Settings/templates/OfferLetterTemplateForm.vue";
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

const props = defineProps<{
    settings: Record<string, string>;
}>();

interface FormTemplateOption {
    key: string;
    label: string;
    shortLabel: string;
}

const templateOptions: FormTemplateOption[] = [
    {
        key: "monthly_payslip",
        label: "1. Monthly Payslip / Consulting Fee Statement (PDF + Email)",
        shortLabel: "Monthly Payslip",
    },
    {
        key: "offer_letter",
        label: "2. Employment Offer Letter & Remote IT Policy (4-Page PDF + E-Sign + CC/BCC)",
        shortLabel: "Offer Letter (4-Page)",
    },
    {
        key: "experience_cert",
        label: "3. Experience & No-Objection Certificate (NOC) (Coming Soon)",
        shortLabel: "NOC / Experience",
    },
    {
        key: "clearance_cert",
        label: "4. Offboarding Clearance & Final Settlement Sheet (Coming Soon)",
        shortLabel: "Offboarding",
    },
];

const selectedTemplate = ref<string>("monthly_payslip");

const form = useForm({
    payslip_show_logo: props.settings.payslip_show_logo ?? "1",
    payslip_heading_color: props.settings.payslip_heading_color ?? "#7d1c2f",
    payslip_table_header_bg:
        props.settings.payslip_table_header_bg ?? "#f1f5f9",
    payslip_logo_height: props.settings.payslip_logo_height ?? "52",
    payslip_logo_width: props.settings.payslip_logo_width ?? "180",
    payslip_company_address:
        props.settings.payslip_company_address ??
        "622 Third Avenue, 7th Floor\nNew York, NY 10017",
    payslip_statement_title:
        props.settings.payslip_statement_title ??
        "Consulting Fee Statement - Please keep for your records",
    payslip_rate_label: props.settings.payslip_rate_label ?? "Per Month",
    payslip_disclaimer_code: props.settings.payslip_disclaimer_code ?? "[E&OE]",
    payslip_footer_note:
        props.settings.payslip_footer_note ??
        "This is an auto generated slip and does not require any signature",
    payslip_email_subject:
        props.settings.payslip_email_subject ??
        "Monthly Salary / Consulting Fee Statement ({{month}}) - {{employee_name}}",
    payslip_email_body:
        props.settings.payslip_email_body ??
        "Dear {{employee_name}},\n\nPlease find attached your {{month}} statement ({{payslip_number}}) for Net Payment of {{net_pay}} (Check Date: {{check_date}}).\n\nPlease keep this statement for your records.",
    payslip_auto_email_on_publish:
        props.settings.payslip_auto_email_on_publish ?? "0",
});

const orgPrefix = computed(() =>
    (props.settings.org_prefix || "NSG").toUpperCase(),
);
const sampleDocNumber = computed(
    () => `${orgPrefix.value}-PAY-${new Date().getFullYear()}-0001`,
);
const payslipPlaceholderHint =
    "Placeholders: {{employee_name}}, {{employee_id}}, {{month}}, {{payslip_number}}, {{net_pay}}, {{check_date}}, {{company_name}}";
</script>

<template>
    <div class="space-y-5">
        <Card>
            <CardContent class="pt-4 space-y-3">
                <div
                    class="flex flex-col lg:flex-row lg:items-end justify-between gap-3"
                >
                    <div class="flex-1">
                        <Label
                            class="text-[11px] font-bold uppercase tracking-wider text-slate-500"
                            >Select Form / Document Template</Label
                        >
                        <select
                            v-model="selectedTemplate"
                            class="mt-1 w-full rounded-md border border-slate-300 bg-white px-3 py-2 text-sm font-medium text-slate-900 shadow-sm"
                        >
                            <option
                                v-for="opt in templateOptions"
                                :key="opt.key"
                                :value="opt.key"
                            >
                                {{ opt.label }}
                            </option>
                        </select>
                    </div>

                    <div class="flex flex-wrap gap-1.5">
                        <button
                            v-for="opt in templateOptions"
                            :key="opt.key"
                            type="button"
                            class="px-3 py-1.5 rounded-md border text-xs font-medium transition"
                            :class="
                                selectedTemplate === opt.key
                                    ? 'bg-sky-600 text-white border-sky-600'
                                    : 'bg-white text-slate-700 hover:bg-slate-50'
                            "
                            @click="selectedTemplate = opt.key"
                        >
                            {{ opt.shortLabel }}
                        </button>
                    </div>
                </div>
            </CardContent>
        </Card>

        <!-- Template 1: Monthly Payslip / Consulting Fee Statement -->
        <div
            v-if="selectedTemplate === 'monthly_payslip'"
            class="grid grid-cols-1 xl:grid-cols-12 gap-6 items-start"
        >
            <form
                class="xl:col-span-7 space-y-5"
                @submit.prevent="
                    form.post('/administration/settings/forms/payslip')
                "
            >
                <Card>
                    <CardHeader
                        class="flex flex-row items-center justify-between border-b pb-4"
                    >
                        <div>
                            <CardTitle class="text-base"
                                >Monthly Payslip / Consulting Fee Statement
                                Designer</CardTitle
                            >
                            <CardDescription>
                                Prefix follows Global Org Prefix:
                                <span
                                    class="font-mono font-semibold text-rose-700"
                                    >{{ sampleDocNumber }}</span
                                >
                            </CardDescription>
                        </div>
                        <Button type="submit" :disabled="form.processing"
                            >Save Payslip Template</Button
                        >
                    </CardHeader>

                    <CardContent class="pt-5 space-y-4 text-xs">
                        <div
                            class="flex flex-wrap items-center justify-between gap-3 p-3 rounded-lg border bg-slate-50"
                        >
                            <label
                                class="flex items-center gap-2 font-semibold text-slate-800 cursor-pointer"
                            >
                                <input
                                    type="checkbox"
                                    :checked="form.payslip_show_logo === '1'"
                                    @change="
                                        form.payslip_show_logo = (
                                            $event.target as HTMLInputElement
                                        ).checked
                                            ? '1'
                                            : '0'
                                    "
                                />
                                Show Company Logo on Payslip PDF
                            </label>

                            <label
                                class="flex items-center gap-2 font-semibold text-slate-800 cursor-pointer"
                            >
                                <input
                                    type="checkbox"
                                    :checked="
                                        form.payslip_auto_email_on_publish ===
                                        '1'
                                    "
                                    @change="
                                        form.payslip_auto_email_on_publish = (
                                            $event.target as HTMLInputElement
                                        ).checked
                                            ? '1'
                                            : '0'
                                    "
                                />
                                Auto-Email PDF When Payroll Run is Finalized
                            </label>
                        </div>

                        <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                            <div>
                                <Label>Heading & Border Color</Label>
                                <div class="mt-1 flex items-center gap-2">
                                    <input
                                        v-model="form.payslip_heading_color"
                                        type="color"
                                        class="h-9 w-16 rounded border cursor-pointer"
                                    />
                                    <Input
                                        v-model="form.payslip_heading_color"
                                        class="font-mono text-xs"
                                    />
                                </div>
                            </div>
                            <div>
                                <Label>Table Header Background</Label>
                                <div class="mt-1 flex items-center gap-2">
                                    <input
                                        v-model="form.payslip_table_header_bg"
                                        type="color"
                                        class="h-9 w-16 rounded border cursor-pointer"
                                    />
                                    <Input
                                        v-model="form.payslip_table_header_bg"
                                        class="font-mono text-xs"
                                    />
                                </div>
                            </div>
                        </div>

                        <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
                            <div>
                                <Label>Logo Max Height (px)</Label
                                ><Input
                                    v-model="form.payslip_logo_height"
                                    type="number"
                                    min="20"
                                    max="160"
                                    class="mt-1"
                                />
                            </div>
                            <div>
                                <Label>Logo Max Width (px)</Label
                                ><Input
                                    v-model="form.payslip_logo_width"
                                    type="number"
                                    min="40"
                                    max="400"
                                    class="mt-1"
                                />
                            </div>
                            <div>
                                <Label>Default Rate Column Label</Label
                                ><Input
                                    v-model="form.payslip_rate_label"
                                    placeholder="Per Month"
                                    class="mt-1"
                                />
                            </div>
                        </div>

                        <div>
                            <Label>Corporate Header Address (Top Left)</Label>
                            <textarea
                                v-model="form.payslip_company_address"
                                rows="2"
                                class="mt-1 w-full rounded-md border border-slate-300 px-3 py-2 text-xs"
                            ></textarea>
                        </div>

                        <div>
                            <Label>Statement Banner Title</Label
                            ><Input
                                v-model="form.payslip_statement_title"
                                class="mt-1"
                                required
                            />
                        </div>

                        <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
                            <div>
                                <Label>Accounting Disclaimer Badge</Label
                                ><Input
                                    v-model="form.payslip_disclaimer_code"
                                    placeholder="[E&OE]"
                                    class="mt-1 font-mono"
                                />
                            </div>
                            <div class="md:col-span-2">
                                <Label
                                    >Bottom Auto-Generated Slip Footer
                                    Note</Label
                                ><Input
                                    v-model="form.payslip_footer_note"
                                    class="mt-1"
                                    required
                                />
                            </div>
                        </div>

                        <div class="border-t pt-4 space-y-3">
                            <p
                                class="font-bold uppercase tracking-wider text-[11px] text-slate-600"
                            >
                                Monthly Payslip Email Template (Sent to Employee
                                with PDF Attachment)
                            </p>
                            <div>
                                <Label>Email Subject</Label
                                ><Input
                                    v-model="form.payslip_email_subject"
                                    class="mt-1"
                                    required
                                />
                            </div>
                            <div>
                                <Label>Email Body</Label>
                                <textarea
                                    v-model="form.payslip_email_body"
                                    rows="4"
                                    class="mt-1 w-full rounded-md border border-slate-300 px-3 py-2 text-xs font-mono"
                                ></textarea>
                                <p
                                    class="mt-1 text-[11px] text-rose-700 font-mono"
                                >
                                    {{ payslipPlaceholderHint }}
                                </p>
                            </div>
                        </div>
                    </CardContent>
                </Card>
            </form>

            <!-- Compliance-Safe Live A4 Preview -->
            <div
                class="xl:col-span-5 rounded-xl border border-slate-300 bg-slate-200/70 p-4 space-y-3"
            >
                <div class="flex items-center justify-between text-xs">
                    <Badge class="bg-slate-900 text-white"
                        >A4 Live Preview - Monthly Payslip</Badge
                    >
                    <span class="font-mono text-slate-600">210mm × 297mm</span>
                </div>

                <div
                    class="bg-white shadow-md rounded border border-slate-300 p-6 text-[11px] text-slate-900 space-y-4"
                >
                    <div class="flex justify-between items-start gap-4">
                        <div class="leading-relaxed">
                            <p
                                class="font-bold text-xs"
                                :style="{ color: form.payslip_heading_color }"
                            >
                                {{
                                    settings.site_title || "Noor Staffing Group"
                                }}
                            </p>
                            <p
                                class="whitespace-pre-line text-[10px] text-slate-700"
                            >
                                {{ form.payslip_company_address }}
                            </p>
                        </div>
                        <div class="text-right shrink-0">
                            <img
                                v-if="
                                    settings.logo_url &&
                                    form.payslip_show_logo === '1'
                                "
                                :src="settings.logo_url"
                                alt="Logo"
                                :style="{
                                    maxHeight: `${form.payslip_logo_height}px`,
                                    maxWidth: `${form.payslip_logo_width}px`,
                                }"
                                class="object-contain"
                            />
                            <p
                                v-else
                                class="font-bold text-sm tracking-wide"
                                :style="{ color: form.payslip_heading_color }"
                            >
                                {{
                                    (
                                        settings.site_title ||
                                        "NOOR STAFFING GROUP"
                                    ).toUpperCase()
                                }}
                            </p>
                        </div>
                    </div>

                    <div
                        class="text-center font-bold py-1.5 px-2 text-[11px]"
                        :style="{
                            borderTop: `1.5px solid ${form.payslip_heading_color}`,
                            borderBottom: `1.5px solid ${form.payslip_heading_color}`,
                            color: form.payslip_heading_color,
                        }"
                    >
                        {{ form.payslip_statement_title }}
                    </div>

                    <div class="w-full overflow-x-auto print:overflow-visible">
                    <table
                        class="w-full border-collapse border border-slate-700 text-[10px] min-w-[480px] print:min-w-0"
                    >
                        <thead>
                            <tr>
                                <th
                                    colspan="2"
                                    class="border border-slate-700 px-2 py-1 text-left"
                                    :style="{
                                        backgroundColor:
                                            form.payslip_table_header_bg,
                                        color: form.payslip_heading_color,
                                    }"
                                >
                                    Employee Details
                                </th>
                                <th
                                    colspan="2"
                                    class="border border-slate-700 px-2 py-1 text-left"
                                    :style="{
                                        backgroundColor:
                                            form.payslip_table_header_bg,
                                        color: form.payslip_heading_color,
                                    }"
                                >
                                    Payment Details
                                </th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr>
                                <td
                                    class="border border-slate-700 px-2 py-1 font-bold"
                                >
                                    Name
                                </td>
                                <td
                                    class="border border-slate-700 px-2 py-1 font-mono"
                                >
                                    : &#123;&#123;EMP_NAME&#125;&#125;
                                </td>
                                <td
                                    class="border border-slate-700 px-2 py-1 font-bold"
                                >
                                    Payment Month
                                </td>
                                <td
                                    class="border border-slate-700 px-2 py-1 font-mono"
                                >
                                    : &#123;&#123;PAY_MONTH&#125;&#125;
                                </td>
                            </tr>
                            <tr>
                                <td
                                    class="border border-slate-700 px-2 py-1 font-bold"
                                >
                                    Employee ID
                                </td>
                                <td
                                    class="border border-slate-700 px-2 py-1 font-mono"
                                >
                                    : {{ orgPrefix }}-EMP-10001
                                </td>
                                <td
                                    class="border border-slate-700 px-2 py-1 font-bold"
                                >
                                    Check Date
                                </td>
                                <td
                                    class="border border-slate-700 px-2 py-1 font-mono"
                                >
                                    : &#123;&#123;CHECK_DATE&#125;&#125;
                                </td>
                            </tr>
                            <tr>
                                <td
                                    class="border border-slate-700 px-2 py-1 font-bold"
                                >
                                    Email
                                </td>
                                <td
                                    class="border border-slate-700 px-2 py-1 font-mono"
                                >
                                    : &#123;&#123;EMP_EMAIL&#125;&#125;
                                </td>
                                <td
                                    class="border border-slate-700 px-2 py-1 font-bold"
                                >
                                    Check No#
                                </td>
                                <td
                                    class="border border-slate-700 px-2 py-1 font-mono"
                                >
                                    : &#123;&#123;CHECK_NO&#125;&#125;
                                </td>
                            </tr>
                        </tbody>
                    </table>
                    </div>

                    <div class="w-full overflow-x-auto print:overflow-visible">
                    <table
                        class="w-full border-collapse border border-slate-700 text-[10px] min-w-[480px] print:min-w-0"
                    >
                        <thead>
                            <tr
                                :style="{
                                    backgroundColor:
                                        form.payslip_table_header_bg,
                                }"
                            >
                                <th class="border border-slate-700 px-1.5 py-1">
                                    S. No.
                                </th>
                                <th class="border border-slate-700 px-1.5 py-1">
                                    Month Worked
                                </th>
                                <th class="border border-slate-700 px-1.5 py-1">
                                    Hours
                                </th>
                                <th class="border border-slate-700 px-1.5 py-1">
                                    Consulting Rate
                                </th>
                                <th class="border border-slate-700 px-1.5 py-1">
                                    Total Pay
                                </th>
                                <th class="border border-slate-700 px-1.5 py-1">
                                    YTD Pay
                                </th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr>
                                <td
                                    class="border border-slate-700 px-1.5 py-1 text-center"
                                >
                                    01
                                </td>
                                <td
                                    class="border border-slate-700 px-1.5 py-1 text-center font-mono"
                                >
                                    &#123;&#123;PAY_MONTH&#125;&#125;
                                </td>
                                <td
                                    class="border border-slate-700 px-1.5 py-1 text-center font-mono"
                                >
                                    &#123;&#123;HOURS&#125;&#125;
                                </td>
                                <td
                                    class="border border-slate-700 px-1.5 py-1 text-center"
                                >
                                    {{ form.payslip_rate_label }}
                                </td>
                                <td
                                    class="border border-slate-700 px-1.5 py-1 text-right font-mono font-semibold"
                                >
                                    &#123;&#123;GROSS_PAY&#125;&#125;
                                </td>
                                <td
                                    class="border border-slate-700 px-1.5 py-1 text-right font-mono"
                                >
                                    &#123;&#123;YTD_PAY&#125;&#125;
                                </td>
                            </tr>
                            <tr>
                                <td
                                    colspan="4"
                                    class="border border-slate-700 px-2 py-1 text-right font-bold"
                                >
                                    Total Amount for the Month :
                                </td>
                                <td
                                    class="border border-slate-700 px-1.5 py-1 text-right font-mono font-bold"
                                >
                                    &#123;&#123;GROSS_PAY&#125;&#125;
                                </td>
                                <td
                                    class="border border-slate-700 px-1.5 py-1"
                                ></td>
                            </tr>
                            <tr>
                                <td
                                    colspan="4"
                                    class="border border-slate-700 px-2 py-1 text-right font-bold"
                                >
                                    Less: Deductions for the Month :
                                </td>
                                <td
                                    class="border border-slate-700 px-1.5 py-1 text-right font-mono"
                                >
                                    &#123;&#123;DEDUCTIONS&#125;&#125;
                                </td>
                                <td
                                    class="border border-slate-700 px-1.5 py-1"
                                ></td>
                            </tr>
                            <tr>
                                <td
                                    colspan="4"
                                    class="border border-slate-700 px-2 py-1 text-right font-bold"
                                >
                                    Net Payment for the Month :
                                </td>
                                <td
                                    class="border border-slate-700 px-1.5 py-1 text-right font-mono font-bold"
                                    :style="{
                                        color: form.payslip_heading_color,
                                    }"
                                >
                                    &#123;&#123;NET_PAY&#125;&#125;
                                </td>
                                <td
                                    class="border border-slate-700 px-1.5 py-1"
                                ></td>
                            </tr>
                            <tr>
                                <td
                                    colspan="4"
                                    class="border border-slate-700 px-2 py-1 text-right font-bold"
                                >
                                    Total YTD Payments :
                                </td>
                                <td
                                    class="border border-slate-700 px-1.5 py-1 text-right font-mono font-bold"
                                >
                                    &#123;&#123;YTD_PAY&#125;&#125;
                                </td>
                                <td
                                    class="border border-slate-700 px-1.5 py-1"
                                ></td>
                            </tr>
                            <tr v-if="form.payslip_disclaimer_code">
                                <td
                                    colspan="6"
                                    class="border border-slate-700 px-2 py-1 text-right font-bold text-[9px]"
                                >
                                    {{ form.payslip_disclaimer_code }}
                                </td>
                            </tr>
                        </tbody>
                    </table>
                    </div>

                    <div class="pt-2 text-center space-y-1">
                        <p class="text-[10px] text-slate-700">
                            {{ form.payslip_footer_note }}
                        </p>
                        <p class="text-[9px] font-mono text-slate-400">
                            Ref: {{ sampleDocNumber }}
                        </p>
                    </div>
                </div>
            </div>
        </div>

        <OfferLetterTemplateForm
            v-else-if="selectedTemplate === 'offer_letter'"
            :settings="settings"
        />

        <Card v-else>
            <CardContent class="py-10 text-center text-sm text-slate-500">
                This template slot is reserved for your upcoming document form.
                Select <strong>1. Monthly Payslip</strong> or
                <strong>2. Employment Offer Letter</strong> above.
            </CardContent>
        </Card>
    </div>
</template>
