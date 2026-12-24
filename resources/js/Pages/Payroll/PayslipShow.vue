<script setup lang="ts">
import { computed } from "vue";
import { Link, router, usePage } from "@inertiajs/vue3";
import AppLayout from "@/Layouts/AppLayout.vue";
import { Button } from "@/components/ui/button";

defineProps<{
    payslip: {
        uuid: string;
        payslip_number: string;
        published_at: string | null;
        employee_number: string;
        first_name: string;
        last_name: string | null;
        legal_name: string;
        legal_entity_code: string;
        basic_amount: string;
        total_earnings_amount: string;
        total_deductions_amount: string;
        tax_amount: string;
        statutory_employee_amount: string;
        net_pay_amount: string;
        currency_code: string;
        currency_symbol: string;
        recipient_email?: string;
    };
    template: {
        site_title: string;
        heading_color: string;
        table_header_bg: string;
        logo_height: string;
        logo_width: string;
        company_address: string;
        statement_title: string;
        rate_label: string;
        disclaimer_code: string;
        footer_note: string;
        month_label: string;
        check_date: string;
        check_number: string;
        hours_worked: string;
        ytd_pay_amount: string;
    };
}>();

const page = usePage();
const canManagePayroll = computed(() => {
    const authUser = (
        page.props.auth as {
            user?: { has_global_scope?: boolean; permissions?: string[] };
        }
    )?.user;
    if (!authUser) return false;
    if (authUser.has_global_scope) return true;
    const perms = authUser.permissions ?? [];
    return (
        perms.includes("compensation.view") || perms.includes("payroll.process")
    );
});

const printPage = (): void => {
    window.print();
};
</script>

<template>
    <AppLayout>
        <div class="max-w-3xl mx-auto space-y-4">
            <div
                class="flex flex-wrap justify-between items-center gap-2 print:hidden"
            >
                <Link :href="canManagePayroll ? '/payroll' : '/ess'">
                    <Button size="sm" variant="outline">
                        {{
                            canManagePayroll
                                ? "← Back to Payroll"
                                : "← Back to My ESS"
                        }}
                    </Button>
                </Link>
                <div class="flex flex-wrap gap-2">
                    <a :href="`/payroll/payslips/${payslip.uuid}/pdf`">
                        <Button size="sm" variant="outline"
                            >Download A4 PDF</Button
                        >
                    </a>
                    <Button
                        v-if="payslip.recipient_email"
                        size="sm"
                        variant="secondary"
                        @click="
                            router.post(
                                `/payroll/payslips/${payslip.uuid}/email`,
                            )
                        "
                    >
                        Email PDF to {{ payslip.recipient_email }}
                    </Button>
                    <Button size="sm" @click="printPage"
                        >Print Statement</Button
                    >
                </div>
            </div>

            <div
                class="bg-white shadow-md rounded-lg border border-slate-300 p-8 text-xs text-slate-900 space-y-5"
            >
                <div class="flex justify-between items-start gap-4">
                    <div class="leading-relaxed">
                        <p
                            class="font-bold text-sm"
                            :style="{ color: template.heading_color }"
                        >
                            {{ template.site_title }}
                        </p>
                        <p class="whitespace-pre-line text-slate-700">
                            {{ template.company_address }}
                        </p>
                    </div>
                    <div class="text-right">
                        <p
                            class="font-bold text-lg tracking-wide"
                            :style="{ color: template.heading_color }"
                        >
                            {{ template.site_title.toUpperCase() }}
                        </p>
                    </div>
                </div>

                <div
                    class="text-center font-bold py-2 px-3 text-sm"
                    :style="{
                        borderTop: `1.5px solid ${template.heading_color}`,
                        borderBottom: `1.5px solid ${template.heading_color}`,
                        color: template.heading_color,
                    }"
                >
                    {{ template.statement_title }}
                </div>

                <div class="w-full overflow-x-auto print:overflow-visible">
                <table
                    class="w-full border-collapse border border-slate-700 text-xs min-w-[560px] print:min-w-0"
                >
                    <thead>
                        <tr>
                            <th
                                colspan="2"
                                class="border border-slate-700 px-3 py-1.5 text-left"
                                :style="{
                                    backgroundColor: template.table_header_bg,
                                    color: template.heading_color,
                                }"
                            >
                                Employee Details
                            </th>
                            <th
                                colspan="2"
                                class="border border-slate-700 px-3 py-1.5 text-left"
                                :style="{
                                    backgroundColor: template.table_header_bg,
                                    color: template.heading_color,
                                }"
                            >
                                Payment Details
                            </th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr>
                            <td
                                class="border border-slate-700 px-3 py-1.5 font-bold w-1/4"
                            >
                                Name
                            </td>
                            <td
                                class="border border-slate-700 px-3 py-1.5 w-1/4"
                            >
                                : {{ payslip.first_name }}
                                {{ payslip.last_name }}
                            </td>
                            <td
                                class="border border-slate-700 px-3 py-1.5 font-bold w-1/4"
                            >
                                Payment Month
                            </td>
                            <td
                                class="border border-slate-700 px-3 py-1.5 w-1/4"
                            >
                                : {{ template.month_label }}
                            </td>
                        </tr>
                        <tr>
                            <td
                                class="border border-slate-700 px-3 py-1.5 font-bold"
                            >
                                Employee ID
                            </td>
                            <td
                                class="border border-slate-700 px-3 py-1.5 font-mono"
                            >
                                : {{ payslip.employee_number }}
                            </td>
                            <td
                                class="border border-slate-700 px-3 py-1.5 font-bold"
                            >
                                Check Date
                            </td>
                            <td class="border border-slate-700 px-3 py-1.5">
                                : {{ template.check_date }}
                            </td>
                        </tr>
                        <tr>
                            <td
                                class="border border-slate-700 px-3 py-1.5 font-bold"
                            >
                                Email
                            </td>
                            <td class="border border-slate-700 px-3 py-1.5">
                                : {{ payslip.recipient_email || "—" }}
                            </td>
                            <td
                                class="border border-slate-700 px-3 py-1.5 font-bold"
                            >
                                Check No#
                            </td>
                            <td class="border border-slate-700 px-3 py-1.5">
                                : {{ template.check_number }}
                            </td>
                        </tr>
                    </tbody>
                </table>
                </div>

                <div class="w-full overflow-x-auto print:overflow-visible">
                <table
                    class="w-full border-collapse border border-slate-700 text-xs min-w-[560px] print:min-w-0"
                >
                    <thead>
                        <tr
                            :style="{
                                backgroundColor: template.table_header_bg,
                            }"
                        >
                            <th class="border border-slate-700 px-2 py-2">
                                S. No.
                            </th>
                            <th class="border border-slate-700 px-2 py-2">
                                Month Worked
                            </th>
                            <th class="border border-slate-700 px-2 py-2">
                                Hours
                            </th>
                            <th class="border border-slate-700 px-2 py-2">
                                Consulting Rate
                            </th>
                            <th class="border border-slate-700 px-2 py-2">
                                Total Pay
                            </th>
                            <th class="border border-slate-700 px-2 py-2">
                                YTD Pay
                            </th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr>
                            <td
                                class="border border-slate-700 px-2 py-2 text-center"
                            >
                                01
                            </td>
                            <td
                                class="border border-slate-700 px-2 py-2 text-center"
                            >
                                {{ template.month_label }}
                            </td>
                            <td
                                class="border border-slate-700 px-2 py-2 text-center"
                            >
                                {{ template.hours_worked }}
                            </td>
                            <td
                                class="border border-slate-700 px-2 py-2 text-center"
                            >
                                {{ template.rate_label }}
                            </td>
                            <td
                                class="border border-slate-700 px-2 py-2 text-right font-semibold"
                            >
                                {{ payslip.currency_symbol }}
                                {{
                                    Number(
                                        payslip.total_earnings_amount,
                                    ).toFixed(2)
                                }}
                            </td>
                            <td
                                class="border border-slate-700 px-2 py-2 text-right"
                            >
                                {{ payslip.currency_symbol }}
                                {{ Number(template.ytd_pay_amount).toFixed(2) }}
                            </td>
                        </tr>
                        <tr>
                            <td
                                colspan="4"
                                class="border border-slate-700 px-3 py-1.5 text-right font-bold"
                            >
                                Total Amount for the Month :
                            </td>
                            <td
                                class="border border-slate-700 px-2 py-1.5 text-right font-bold"
                            >
                                {{ payslip.currency_symbol }}
                                {{
                                    Number(
                                        payslip.total_earnings_amount,
                                    ).toFixed(2)
                                }}
                            </td>
                            <td
                                class="border border-slate-700 px-2 py-1.5"
                            ></td>
                        </tr>
                        <tr>
                            <td
                                colspan="4"
                                class="border border-slate-700 px-3 py-1.5 text-right font-bold"
                            >
                                Less: Deductions for the Month :
                            </td>
                            <td
                                class="border border-slate-700 px-2 py-1.5 text-right"
                            >
                                {{
                                    Number(payslip.total_deductions_amount) > 0
                                        ? `${payslip.currency_symbol} ${Number(payslip.total_deductions_amount).toFixed(2)}`
                                        : ""
                                }}
                            </td>
                            <td
                                class="border border-slate-700 px-2 py-1.5"
                            ></td>
                        </tr>
                        <tr>
                            <td
                                colspan="4"
                                class="border border-slate-700 px-3 py-1.5 text-right font-bold"
                            >
                                Net Payment for the Month :
                            </td>
                            <td
                                class="border border-slate-700 px-2 py-1.5 text-right font-bold"
                                :style="{ color: template.heading_color }"
                            >
                                {{ payslip.currency_symbol }}
                                {{ Number(payslip.net_pay_amount).toFixed(2) }}
                            </td>
                            <td
                                class="border border-slate-700 px-2 py-1.5"
                            ></td>
                        </tr>
                        <tr>
                            <td
                                colspan="4"
                                class="border border-slate-700 px-3 py-1.5 text-right font-bold"
                            >
                                Total YTD Payments :
                            </td>
                            <td
                                class="border border-slate-700 px-2 py-1.5 text-right font-bold"
                            >
                                {{ payslip.currency_symbol }}
                                {{ Number(template.ytd_pay_amount).toFixed(2) }}
                            </td>
                            <td
                                class="border border-slate-700 px-2 py-1.5"
                            ></td>
                        </tr>
                        <tr v-if="template.disclaimer_code">
                            <td
                                colspan="6"
                                class="border border-slate-700 px-3 py-1.5 text-right font-bold text-[11px]"
                            >
                                {{ template.disclaimer_code }}
                            </td>
                        </tr>
                    </tbody>
                </table>
                </div>

                <div class="pt-4 text-center space-y-1">
                    <p class="text-xs text-slate-700">
                        {{ template.footer_note }}
                    </p>
                    <p class="text-[10px] font-mono text-slate-400">
                        Document Reference: {{ payslip.payslip_number }}
                    </p>
                </div>
            </div>
        </div>
    </AppLayout>
</template>
