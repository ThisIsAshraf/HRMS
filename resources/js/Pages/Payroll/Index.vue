<script setup lang="ts">
import { computed, ref } from 'vue';
import { Link, router, useForm } from '@inertiajs/vue3';
import AppLayout from '@/Layouts/AppLayout.vue';
import ModuleSectionSwitcher from '@/components/ModuleSectionSwitcher.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import { Badge } from '@/components/ui/badge';

interface Paginated<T> {
    data: T[];
    current_page: number;
    last_page: number;
    total: number;
    links: Array<{ url: string | null; label: string; active: boolean }>;
}

const props = defineProps<{
    legalEntities: Array<{ id: number; code: string; legal_name: string; currency_code: string }>;
    employments: Array<{ id: number; employee_number: string; first_name: string; last_name: string | null; legal_entity_code: string }>;
    compensations: Paginated<{ id: number; employee_number: string; first_name: string; last_name: string | null; basic_salary_amount: string; gross_salary_amount: string; effective_from: string; effective_to: string | null; status: string; currency_code: string }>;
    compensationComponents?: Array<{ id: number; employee_number: string; first_name: string; component_code: string; component_name: string; category_code: string; amount: string }>;
    periods: Array<{ id: number; code: string; name: string; legal_entity_code: string }>;
    runs: Array<{ id: number; uuid: string; run_number: string; legal_entity_code: string; period_name: string; currency_code: string; status: string; total_gross_amount: string; total_net_amount: string }>;
    adjustments: Array<{ id: number; employee_number: string; first_name: string; amount: string; description: string; currency_code: string }>;
    payslips: Paginated<{ uuid: string; payslip_number: string; employee_number: string; first_name: string; last_name: string | null; basic_amount: string; tax_amount: string; net_pay_amount: string; currency_code: string }>;
    paymentBatches: Array<{ id: number; batch_reference: string; run_number: string; total_amount: string; currency_code: string; status: string }>;
}>();

const activeSection = ref('runs');

const sections = computed(() => [
    { key: 'runs', label: 'Payroll Runs, CSV Exports & Payment Batches', count: props.runs.length },
    { key: 'payslips', label: 'Published Employee Payslips', count: props.payslips.total },
    { key: 'compensations', label: 'Salary Packages & Revision History', count: props.compensations.total },
    { key: 'components_adj', label: 'Recurring Allowances, Deductions & Bonuses', count: (props.compensationComponents?.length ?? 0) + props.adjustments.length },
]);

const compForm = useForm({
    employment_id: props.employments[0]?.id ?? '',
    basic_salary_amount: 5000,
    gross_salary_amount: 8000,
    effective_from: '2026-01-01',
});

const itemComponentForm = useForm({
    employment_id: props.employments[0]?.id ?? '',
    category: 'allowance',
    code: 'HRA',
    name: 'House Rent Allowance',
    amount: 1500,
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
        <div class="space-y-5">
            <div>
                <h1 class="text-2xl font-bold tracking-tight text-slate-900">Compensation, Payroll Runs & Payslips</h1>
                <p class="text-sm text-slate-500">Select a compensation or payroll module from the dropdown to process runs, view payslips, or revise salaries.</p>
            </div>

            <ModuleSectionSwitcher v-model="activeSection" title="Select Payroll / Compensation Module" :sections="sections" />

            <!-- 1. PAYROLL RUNS & BATCHES -->
            <Card v-if="activeSection === 'runs'">
                <CardHeader><CardTitle class="text-base">Country Payroll Runs ({{ runs.length }}), CSV Exports & Bank Payment Batches</CardTitle></CardHeader>
                <CardContent class="space-y-4 text-xs">
                    <form class="grid grid-cols-1 md:grid-cols-4 gap-2 border-b pb-4" @submit.prevent="runForm.post('/payroll/runs')">
                        <select v-model="runForm.legal_entity_id" class="rounded-md border border-slate-300 px-2 py-2">
                            <option v-for="le in legalEntities" :key="le.id" :value="le.id">{{ le.code }} ({{ le.currency_code }})</option>
                        </select>
                        <Input v-model="runForm.code" placeholder="2026-12" required />
                        <Input v-model="runForm.name" placeholder="Period Name" required />
                        <Button type="submit">Calculate Statutory Payroll</Button>
                    </form>

                    <div class="space-y-2">
                        <div v-for="r in runs" :key="r.uuid" class="p-3 rounded bg-slate-50 border flex items-center justify-between">
                            <div>
                                <p class="font-semibold text-sm">{{ r.run_number }} · {{ r.legal_entity_code }}</p>
                                <p class="text-slate-600">Gross: {{ r.currency_code }} {{ r.total_gross_amount }} · Net: <strong>{{ r.currency_code }} {{ r.total_net_amount }}</strong></p>
                            </div>
                            <div class="flex items-center gap-2">
                                <Badge>{{ r.status }}</Badge>
                                <a :href="`/payroll/runs/${r.uuid}/export`" class="text-emerald-700 underline font-medium">Export CSV</a>
                                <Button v-if="r.status === 'calculated'" size="sm" @click="router.post(`/payroll/runs/${r.uuid}/approve`)">Finalize & Publish</Button>
                            </div>
                        </div>
                    </div>

                    <div v-if="paymentBatches.length > 0" class="border-t pt-3 space-y-1.5">
                        <p class="font-semibold text-slate-800">Bank Disbursement Batches</p>
                        <div v-for="b in paymentBatches" :key="b.id" class="p-2 rounded bg-emerald-50/60 border flex justify-between">
                            <span><strong>{{ b.batch_reference }}</strong> ({{ b.run_number }})</span>
                            <span class="font-mono">{{ b.currency_code }} {{ b.total_amount }} · {{ b.status }}</span>
                        </div>
                    </div>
                </CardContent>
            </Card>

            <!-- 2. PUBLISHED PAYSLIPS -->
            <Card v-if="activeSection === 'payslips'">
                <CardHeader>
                    <CardTitle class="text-base">Published Employee Payslips ({{ payslips.total }})</CardTitle>
                    <CardDescription>Page {{ payslips.current_page }} of {{ payslips.last_page }}</CardDescription>
                </CardHeader>
                <CardContent class="space-y-3 text-xs">
                    <div v-for="ps in payslips.data" :key="ps.uuid" class="p-2.5 rounded bg-slate-50 border flex items-center justify-between">
                        <div>
                            <p class="font-semibold">{{ ps.payslip_number }} · {{ ps.first_name }} {{ ps.last_name }} ({{ ps.employee_number }})</p>
                            <p class="text-slate-600">Net Pay: <strong>{{ ps.currency_code }} {{ ps.net_pay_amount }}</strong> (Tax: {{ ps.tax_amount }})</p>
                        </div>
                        <Link :href="`/payroll/payslips/${ps.uuid}`">
                            <Button size="sm" variant="outline">View / Print Payslip</Button>
                        </Link>
                    </div>

                    <div v-if="payslips.last_page > 1" class="flex flex-wrap gap-1 pt-2">
                        <template v-for="(lnk, i) in payslips.links" :key="i">
                            <Link v-if="lnk.url" :href="lnk.url" class="px-2.5 py-1 rounded border" :class="lnk.active ? 'bg-slate-900 text-white' : 'bg-white'" v-html="lnk.label" />
                        </template>
                    </div>
                </CardContent>
            </Card>

            <!-- 3. SALARY PACKAGES & REVISION HISTORY -->
            <Card v-if="activeSection === 'compensations'">
                <CardHeader>
                    <CardTitle class="text-base">Salary Revisions & Compensation History ({{ compensations.total }})</CardTitle>
                    <CardDescription>Page {{ compensations.current_page }} of {{ compensations.last_page }}</CardDescription>
                </CardHeader>
                <CardContent class="space-y-4 text-xs">
                    <form class="grid grid-cols-1 md:grid-cols-5 gap-2 border-b pb-4" @submit.prevent="compForm.post('/payroll/compensations')">
                        <select v-model="compForm.employment_id" class="rounded-md border border-slate-300 px-2 py-2">
                            <option v-for="e in employments" :key="e.id" :value="e.id">{{ e.employee_number }} - {{ e.first_name }} ({{ e.legal_entity_code }})</option>
                        </select>
                        <Input v-model="compForm.basic_salary_amount" type="number" step="0.01" placeholder="Basic" required />
                        <Input v-model="compForm.gross_salary_amount" type="number" step="0.01" placeholder="Gross" required />
                        <Input v-model="compForm.effective_from" type="date" required />
                        <Button type="submit">Save Salary Revision</Button>
                    </form>

                    <div class="space-y-2">
                        <div v-for="comp in compensations.data" :key="comp.id" class="p-2.5 rounded bg-slate-50 border flex justify-between items-center">
                            <span><strong>{{ comp.first_name }} {{ comp.last_name }}</strong> ({{ comp.employee_number }}) · Basic {{ comp.currency_code }} {{ comp.basic_salary_amount }} / Gross {{ comp.gross_salary_amount }} ({{ comp.effective_from }} → {{ comp.effective_to ?? 'Present' }})</span>
                            <Badge :variant="comp.status === 'active' ? 'default' : 'secondary'">{{ comp.status }}</Badge>
                        </div>
                    </div>

                    <div v-if="compensations.last_page > 1" class="flex flex-wrap gap-1 pt-2">
                        <template v-for="(lnk, i) in compensations.links" :key="i">
                            <Link v-if="lnk.url" :href="lnk.url" class="px-2.5 py-1 rounded border" :class="lnk.active ? 'bg-slate-900 text-white' : 'bg-white'" v-html="lnk.label" />
                        </template>
                    </div>
                </CardContent>
            </Card>

            <!-- 4. RECURRING COMPONENTS & BONUSES -->
            <Card v-if="activeSection === 'components_adj'">
                <CardHeader><CardTitle class="text-base">Recurring Allowances/Deductions & Ad-Hoc Payroll Adjustments</CardTitle></CardHeader>
                <CardContent class="space-y-4 text-xs">
                    <div class="grid grid-cols-1 lg:grid-cols-2 gap-4 border-b pb-4">
                        <form class="space-y-2" @submit.prevent="itemComponentForm.post('/payroll/components')">
                            <p class="font-semibold text-slate-700">1. Attach Recurring Allowance / Deduction</p>
                            <select v-model="itemComponentForm.employment_id" class="w-full rounded-md border border-slate-300 px-2 py-1.5">
                                <option v-for="e in employments" :key="e.id" :value="e.id">{{ e.employee_number }} - {{ e.first_name }}</option>
                            </select>
                            <div class="grid grid-cols-3 gap-1.5">
                                <select v-model="itemComponentForm.category" class="rounded-md border border-slate-300 px-2 py-1.5">
                                    <option value="allowance">Allowance (+)</option>
                                    <option value="deduction">Deduction (-)</option>
                                </select>
                                <Input v-model="itemComponentForm.code" placeholder="HRA" required />
                                <Input v-model="itemComponentForm.amount" type="number" step="0.01" required />
                            </div>
                            <Input v-model="itemComponentForm.name" placeholder="Component Name" required />
                            <Button type="submit" size="sm">Attach Component</Button>
                        </form>

                        <form class="space-y-2" @submit.prevent="adjForm.post('/payroll/adjustments')">
                            <p class="font-semibold text-slate-700">2. Add Ad-Hoc Bonus / Incentive</p>
                            <select v-model="adjForm.employment_id" class="w-full rounded-md border border-slate-300 px-2 py-1.5">
                                <option v-for="e in employments" :key="e.id" :value="e.id">{{ e.employee_number }} - {{ e.first_name }}</option>
                            </select>
                            <select v-model="adjForm.payroll_period_id" class="w-full rounded-md border border-slate-300 px-2 py-1.5" required>
                                <option v-for="p in periods" :key="p.id" :value="p.id">{{ p.legal_entity_code }} · {{ p.name }}</option>
                            </select>
                            <div class="grid grid-cols-2 gap-1.5">
                                <Input v-model="adjForm.amount" type="number" step="0.01" required />
                                <Input v-model="adjForm.description" placeholder="Bonus / Arrears" required />
                            </div>
                            <Button type="submit" size="sm" variant="secondary" :disabled="periods.length === 0">Add Adjustment</Button>
                        </form>
                    </div>

                    <div class="grid grid-cols-1 md:grid-cols-2 gap-3">
                        <div class="space-y-1.5">
                            <p class="font-semibold text-slate-800">Active Recurring Components</p>
                            <div v-for="cc in compensationComponents ?? []" :key="cc.id" class="p-2 rounded bg-slate-50 border flex justify-between">
                                <span><strong>{{ cc.first_name }}</strong> · {{ cc.component_name }} ({{ cc.component_code }})</span>
                                <Badge :variant="cc.category_code === 'allowance' ? 'default' : 'destructive'">{{ cc.amount }}</Badge>
                            </div>
                        </div>
                        <div class="space-y-1.5">
                            <p class="font-semibold text-slate-800">Period Adjustments</p>
                            <div v-for="adj in adjustments" :key="adj.id" class="p-2 rounded bg-slate-50 border flex justify-between">
                                <span><strong>{{ adj.first_name }}</strong> · {{ adj.description }}</span>
                                <span class="font-mono">{{ adj.currency_code }} {{ adj.amount }}</span>
                            </div>
                        </div>
                    </div>
                </CardContent>
            </Card>
        </div>
    </AppLayout>
</template>
