<script setup lang="ts">
import { Link, router, useForm } from '@inertiajs/vue3';
import AppLayout from '@/Layouts/AppLayout.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import { Badge } from '@/components/ui/badge';

const props = defineProps<{
    legalEntities: Array<{ id: number; code: string; legal_name: string; currency_code: string }>;
    employments: Array<{ id: number; employee_number: string; first_name: string; last_name: string | null; legal_entity_code: string }>;
    periods: Array<{ id: number; code: string; name: string; legal_entity_code: string }>;
    runs: Array<{ id: number; uuid: string; run_number: string; legal_entity_code: string; period_name: string; currency_code: string; status: string; total_gross_amount: string; total_net_amount: string }>;
    adjustments: Array<{ id: number; employee_number: string; first_name: string; amount: string; description: string; currency_code: string }>;
    payslips: Array<{ uuid: string; payslip_number: string; employee_number: string; first_name: string; last_name: string | null; basic_amount: string; tax_amount: string; net_pay_amount: string; currency_code: string }>;
    paymentBatches: Array<{ id: number; batch_reference: string; run_number: string; total_amount: string; currency_code: string; status: string }>;
}>();

const compForm = useForm({
    employment_id: props.employments[0]?.id ?? '',
    basic_salary_amount: 5000,
    gross_salary_amount: 8000,
    effective_from: '2026-01-01',
});

const adjForm = useForm({
    employment_id: props.employments[0]?.id ?? '',
    payroll_period_id: props.periods[0]?.id ?? '',
    amount: 500,
    description: 'Performance Spot Bonus',
});

const runForm = useForm({
    legal_entity_id: props.legalEntities[0]?.id ?? '',
    code: '2026-12',
    name: 'December 2026 Monthly Payroll',
    period_start_date: '2026-12-01',
    period_end_date: '2026-12-31',
    pay_date: '2026-12-31',
});
</script>

<template>
    <AppLayout>
        <div class="space-y-6">
            <div>
                <h1 class="text-2xl font-bold tracking-tight text-slate-900">Multi-Country Compensation, Payroll & Payslips</h1>
                <p class="text-sm text-slate-500">Isolated local-currency payroll engines, ad-hoc adjustments, bank payment batches, and printable payslips.</p>
            </div>

            <div class="grid grid-cols-1 lg:grid-cols-3 gap-5">
                <Card>
                    <CardHeader><CardTitle class="text-base">1. Activate Salary Package</CardTitle></CardHeader>
                    <CardContent>
                        <form class="space-y-2.5" @submit.prevent="compForm.post('/payroll/compensations')">
                            <select v-model="compForm.employment_id" class="w-full rounded-md border border-slate-300 px-2 py-1.5 text-sm">
                                <option v-for="e in employments" :key="e.id" :value="e.id">{{ e.employee_number }} - {{ e.first_name }} ({{ e.legal_entity_code }})</option>
                            </select>
                            <div class="grid grid-cols-2 gap-2">
                                <div><Label>Basic</Label><Input v-model="compForm.basic_salary_amount" type="number" step="0.01" required /></div>
                                <div><Label>Gross</Label><Input v-model="compForm.gross_salary_amount" type="number" step="0.01" required /></div>
                            </div>
                            <Input v-model="compForm.effective_from" type="date" required />
                            <Button type="submit" size="sm">Save Salary</Button>
                        </form>
                    </CardContent>
                </Card>

                <Card>
                    <CardHeader><CardTitle class="text-base">2. Calculate Country Payroll Run</CardTitle></CardHeader>
                    <CardContent>
                        <form class="space-y-2.5" @submit.prevent="runForm.post('/payroll/runs')">
                            <select v-model="runForm.legal_entity_id" class="w-full rounded-md border border-slate-300 px-2 py-1.5 text-sm">
                                <option v-for="le in legalEntities" :key="le.id" :value="le.id">{{ le.code }} ({{ le.currency_code }})</option>
                            </select>
                            <div class="grid grid-cols-2 gap-2">
                                <Input v-model="runForm.code" placeholder="2026-12" required />
                                <Input v-model="runForm.name" placeholder="Period Name" required />
                            </div>
                            <Button type="submit" size="sm">Run Statutory Engine</Button>
                        </form>
                    </CardContent>
                </Card>

                <Card>
                    <CardHeader><CardTitle class="text-base">3. Ad-Hoc Bonus / Adjustment</CardTitle></CardHeader>
                    <CardContent>
                        <form class="space-y-2.5" @submit.prevent="adjForm.post('/payroll/adjustments')">
                            <select v-model="adjForm.employment_id" class="w-full rounded-md border border-slate-300 px-2 py-1.5 text-sm">
                                <option v-for="e in employments" :key="e.id" :value="e.id">{{ e.employee_number }} - {{ e.first_name }}</option>
                            </select>
                            <select v-model="adjForm.payroll_period_id" class="w-full rounded-md border border-slate-300 px-2 py-1.5 text-sm" required>
                                <option v-for="p in periods" :key="p.id" :value="p.id">{{ p.legal_entity_code }} · {{ p.name }}</option>
                            </select>
                            <div class="grid grid-cols-2 gap-2">
                                <Input v-model="adjForm.amount" type="number" step="0.01" required />
                                <Input v-model="adjForm.description" placeholder="Bonus / Arrears" required />
                            </div>
                            <Button type="submit" size="sm" :disabled="periods.length === 0">Add Adjustment</Button>
                        </form>
                    </CardContent>
                </Card>
            </div>

            <!-- Payroll Runs, Payment Batches & Published Payslips -->
            <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
                <Card>
                    <CardHeader><CardTitle class="text-base">Payroll Runs & Bank Payment Batches</CardTitle></CardHeader>
                    <CardContent class="space-y-3 text-xs">
                        <div v-for="r in runs" :key="r.uuid" class="p-3 rounded bg-slate-50 border flex items-center justify-between">
                            <div>
                                <p class="font-semibold text-sm">{{ r.run_number }} · {{ r.legal_entity_code }}</p>
                                <p class="text-slate-600">Gross: {{ r.currency_code }} {{ r.total_gross_amount }} · Net: <strong>{{ r.currency_code }} {{ r.total_net_amount }}</strong></p>
                            </div>
                            <div class="flex items-center gap-2">
                                <Badge>{{ r.status }}</Badge>
                                <Button v-if="r.status === 'calculated'" size="sm" @click="router.post(`/payroll/runs/${r.uuid}/approve`)">Finalize & Publish</Button>
                            </div>
                        </div>
                        <div v-if="paymentBatches.length > 0" class="border-t pt-2 space-y-1">
                            <p class="font-semibold text-slate-700">Bank Disbursement Batches</p>
                            <div v-for="b in paymentBatches" :key="b.id" class="p-2 rounded bg-emerald-50/60 border flex justify-between">
                                <span><strong>{{ b.batch_reference }}</strong> ({{ b.run_number }})</span>
                                <span class="font-mono">{{ b.currency_code }} {{ b.total_amount }} · {{ b.status }}</span>
                            </div>
                        </div>
                    </CardContent>
                </Card>

                <Card>
                    <CardHeader><CardTitle class="text-base">Published Employee Payslips ({{ payslips.length }})</CardTitle></CardHeader>
                    <CardContent class="space-y-2 text-xs">
                        <div v-for="ps in payslips" :key="ps.uuid" class="p-2.5 rounded bg-slate-50 border flex items-center justify-between">
                            <div>
                                <p class="font-semibold">{{ ps.payslip_number }} · {{ ps.first_name }} {{ ps.last_name }} ({{ ps.employee_number }})</p>
                                <p class="text-slate-600">Net Pay: <strong>{{ ps.currency_code }} {{ ps.net_pay_amount }}</strong> (Tax: {{ ps.tax_amount }})</p>
                            </div>
                            <Link :href="`/payroll/payslips/${ps.uuid}`">
                                <Button size="sm" variant="outline">View / Print Payslip</Button>
                            </Link>
                        </div>
                    </CardContent>
                </Card>
            </div>
        </div>
    </AppLayout>
</template>
