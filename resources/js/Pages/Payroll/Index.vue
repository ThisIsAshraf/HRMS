<script setup lang="ts">
import { router, useForm } from '@inertiajs/vue3';
import AppLayout from '@/Layouts/AppLayout.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import { Badge } from '@/components/ui/badge';

const props = defineProps<{
    legalEntities: Array<{ id: number; code: string; legal_name: string; currency_code: string; currency_symbol: string }>;
    employments: Array<{ id: number; employee_number: string; legal_entity_id: number; first_name: string; last_name: string | null; legal_entity_code: string }>;
    runs: Array<{ id: number; uuid: string; run_number: string; status: string; total_gross_amount: string; total_deductions_amount: string; total_net_amount: string; legal_entity_code: string; period_name: string; currency_code: string }>;
}>();

const compForm = useForm({
    employment_id: props.employments[0]?.id ?? '',
    basic_salary_amount: '50000',
    gross_salary_amount: '80000',
    effective_from: new Date().toISOString().slice(0, 10),
});

const runForm = useForm({
    legal_entity_id: props.legalEntities[0]?.id ?? '',
    code: '2026-12-M',
    name: 'December 2026 Regular Payroll',
    period_start_date: '2026-12-01',
    period_end_date: '2026-12-31',
    pay_date: '2026-12-31',
});

const approveRun = (uuid: string): void => {
    router.post(`/payroll/runs/${uuid}/approve`);
};
</script>

<template>
    <AppLayout>
        <div class="space-y-6">
            <div>
                <h1 class="text-2xl font-bold tracking-tight text-slate-900">Compensation & Multi-Country Payroll</h1>
                <p class="text-sm text-slate-500">BCMath DECIMAL(19,4) engine with USA, Bangladesh, Philippines, India, Peru & Colombia statutory rules.</p>
            </div>

            <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
                <Card>
                    <CardHeader>
                        <CardTitle class="text-base">Assign Employee Compensation</CardTitle>
                        <CardDescription>Configure basic and gross salary in the employee's legal entity currency.</CardDescription>
                    </CardHeader>
                    <CardContent>
                        <form class="space-y-3" @submit.prevent="compForm.post('/payroll/compensations')">
                            <div>
                                <Label>Employee</Label>
                                <select v-model="compForm.employment_id" class="mt-1 w-full rounded-md border border-slate-300 px-3 py-2 text-sm" required>
                                    <option v-for="e in employments" :key="e.id" :value="e.id">{{ e.employee_number }} - {{ e.first_name }} {{ e.last_name }} ({{ e.legal_entity_code }})</option>
                                </select>
                            </div>
                            <div class="grid grid-cols-2 gap-2">
                                <div>
                                    <Label>Basic Salary</Label>
                                    <Input v-model="compForm.basic_salary_amount" type="number" step="0.01" required />
                                </div>
                                <div>
                                    <Label>Gross Salary</Label>
                                    <Input v-model="compForm.gross_salary_amount" type="number" step="0.01" required />
                                </div>
                            </div>
                            <div>
                                <Label>Effective From</Label>
                                <Input v-model="compForm.effective_from" type="date" required />
                            </div>
                            <Button type="submit" size="sm" :disabled="compForm.processing">Save Compensation</Button>
                        </form>
                    </CardContent>
                </Card>

                <Card>
                    <CardHeader>
                        <CardTitle class="text-base">Execute Country Payroll Run</CardTitle>
                        <CardDescription>Calculates tax, social security/PF, deductions, and net pay per legal entity.</CardDescription>
                    </CardHeader>
                    <CardContent>
                        <form class="space-y-3" @submit.prevent="runForm.post('/payroll/runs')">
                            <div>
                                <Label>Legal Entity</Label>
                                <select v-model="runForm.legal_entity_id" class="mt-1 w-full rounded-md border border-slate-300 px-3 py-2 text-sm" required>
                                    <option v-for="le in legalEntities" :key="le.id" :value="le.id">{{ le.code }} - {{ le.legal_name }} ({{ le.currency_code }})</option>
                                </select>
                            </div>
                            <div class="grid grid-cols-2 gap-2">
                                <div>
                                    <Label>Period Code</Label>
                                    <Input v-model="runForm.code" required />
                                </div>
                                <div>
                                    <Label>Period Name</Label>
                                    <Input v-model="runForm.name" required />
                                </div>
                            </div>
                            <Button type="submit" size="sm" :disabled="runForm.processing">Calculate Payroll Run</Button>
                        </form>
                    </CardContent>
                </Card>
            </div>

            <Card>
                <CardHeader><CardTitle class="text-base">Payroll Runs & Finalization</CardTitle></CardHeader>
                <CardContent class="space-y-2 text-xs">
                    <div v-for="run in runs" :key="run.uuid" class="p-3 rounded border bg-slate-50 flex items-center justify-between">
                        <div>
                            <p class="font-semibold text-sm">{{ run.run_number }} · {{ run.period_name }} ({{ run.legal_entity_code }})</p>
                            <p class="text-slate-600 font-mono">
                                Gross: {{ run.currency_code }} {{ run.total_gross_amount }} | Deductions: {{ run.total_deductions_amount }} | Net: {{ run.total_net_amount }}
                            </p>
                        </div>
                        <div class="flex items-center gap-2">
                            <Badge>{{ run.status }}</Badge>
                            <button v-if="run.status === 'calculated'" type="button" class="text-emerald-700 font-medium underline" @click="approveRun(run.uuid)">
                                Approve & Publish Payslips
                            </button>
                        </div>
                    </div>
                </CardContent>
            </Card>
        </div>
    </AppLayout>
</template>
