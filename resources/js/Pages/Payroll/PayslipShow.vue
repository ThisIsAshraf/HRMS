<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import AppLayout from '@/Layouts/AppLayout.vue';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';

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
        statutory_employer_amount: string;
        net_pay_amount: string;
        currency_code: string;
    };
}>();

const printPage = (): void => {
    window.print();
};
</script>

<template>
    <AppLayout>
        <div class="max-w-3xl mx-auto space-y-4">
            <div class="flex justify-between items-center">
                <Link href="/payroll"><Button size="sm" variant="outline">← Back to Payroll</Button></Link>
                <Button size="sm" @click="printPage">Print / Save PDF</Button>
            </div>

            <Card>
                <CardHeader class="border-b">
                    <div class="flex justify-between items-start">
                        <div>
                            <CardTitle class="text-xl">{{ payslip.legal_name }}</CardTitle>
                            <p class="text-xs text-slate-500 mt-1">Official Itemized Salary Statement · {{ payslip.payslip_number }}</p>
                        </div>
                        <span class="font-mono text-xs bg-slate-100 px-2.5 py-1 rounded">{{ payslip.currency_code }}</span>
                    </div>
                </CardHeader>
                <CardContent class="pt-5 space-y-4 text-sm">
                    <div class="grid grid-cols-2 gap-4 border-b pb-4 text-xs">
                        <div>
                            <p class="text-slate-500">Employee Name</p>
                            <p class="font-semibold text-slate-900">{{ payslip.first_name }} {{ payslip.last_name }}</p>
                        </div>
                        <div>
                            <p class="text-slate-500">Employee ID</p>
                            <p class="font-mono font-semibold text-slate-900">{{ payslip.employee_number }}</p>
                        </div>
                    </div>

                    <div class="space-y-2">
                        <div class="flex justify-between"><span>Basic Salary</span><span class="font-mono">{{ payslip.currency_code }} {{ payslip.basic_amount }}</span></div>
                        <div class="flex justify-between font-medium"><span>Total Gross Earnings</span><span class="font-mono">{{ payslip.currency_code }} {{ payslip.total_earnings_amount }}</span></div>
                        <div class="flex justify-between text-red-700"><span>Income Tax Withholding</span><span class="font-mono">- {{ payslip.currency_code }} {{ payslip.tax_amount }}</span></div>
                        <div class="flex justify-between text-red-700"><span>Statutory Employee Deductions (PF / FICA / SSS / AFP)</span><span class="font-mono">- {{ payslip.currency_code }} {{ payslip.statutory_employee_amount }}</span></div>
                        <div class="flex justify-between border-t pt-3 text-base font-bold text-emerald-800">
                            <span>Net Take-Home Pay</span>
                            <span class="font-mono">{{ payslip.currency_code }} {{ payslip.net_pay_amount }}</span>
                        </div>
                    </div>
                </CardContent>
            </Card>
        </div>
    </AppLayout>
</template>
