<script setup lang="ts">
import { Link, useForm } from '@inertiajs/vue3';
import AppLayout from '@/Layouts/AppLayout.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import { Badge } from '@/components/ui/badge';

const props = defineProps<{
    activeDataset: string;
    rows: Array<Record<string, unknown>>;
    savedReports: Array<{ id: number; name: string; base_dataset: string }>;
    headcountByCountry: Array<{ country_name: string; entity_code: string; headcount: number }>;
    departmentBreakdown: Array<{ department_name: string; staff_count: number }>;
    demographics: Array<{ gender: string; total: number }>;
    recruitmentAnalytics: Array<{ stage_name: string; candidate_count: number }>;
    turnoverSummary: { active_count: number; separated_count: number };
}>();

const datasets = [
    { key: 'employees', label: 'Employee Master' },
    { key: 'payroll_summary', label: 'Payroll Expenses' },
    { key: 'leave_balances', label: 'Leave & Absence' },
    { key: 'documents_expiry', label: 'Document Expiry' },
];

const form = useForm({
    name: '',
    base_dataset: props.activeDataset,
});

const printReport = (): void => {
    window.print();
};
</script>

<template>
    <AppLayout>
        <div class="space-y-6">
            <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
                <div>
                    <h1 class="text-2xl font-bold tracking-tight text-slate-900">HR Analytics, Executive Insights & Custom Report Builder</h1>
                    <p class="text-sm text-slate-500">Headcount by country, turnover, demographics, recruitment funnel, and CSV/Excel/PDF exports.</p>
                </div>
                <div class="flex gap-2">
                    <a :href="`/reports/export/${activeDataset}`">
                        <Button size="sm">Export CSV / Excel</Button>
                    </a>
                    <Button size="sm" variant="outline" @click="printReport">Print / Save PDF</Button>
                </div>
            </div>

            <!-- Executive Analytics Cards -->
            <div class="grid grid-cols-1 md:grid-cols-4 gap-4 text-xs">
                <Card>
                    <CardHeader class="pb-2"><CardTitle class="text-sm">Headcount by Country</CardTitle></CardHeader>
                    <CardContent class="space-y-1">
                        <div v-for="hc in headcountByCountry" :key="hc.entity_code" class="flex justify-between">
                            <span>{{ hc.country_name }} ({{ hc.entity_code }})</span>
                            <Badge variant="secondary">{{ hc.headcount }}</Badge>
                        </div>
                    </CardContent>
                </Card>

                <Card>
                    <CardHeader class="pb-2"><CardTitle class="text-sm">Turnover & Retention</CardTitle></CardHeader>
                    <CardContent class="space-y-1">
                        <div class="flex justify-between"><span>Active / Probation</span><Badge>{{ turnoverSummary.active_count }}</Badge></div>
                        <div class="flex justify-between"><span>Separated / Resigned</span><Badge variant="outline">{{ turnoverSummary.separated_count }}</Badge></div>
                    </CardContent>
                </Card>

                <Card>
                    <CardHeader class="pb-2"><CardTitle class="text-sm">Department Distribution</CardTitle></CardHeader>
                    <CardContent class="space-y-1">
                        <div v-for="d in departmentBreakdown" :key="d.department_name" class="flex justify-between">
                            <span>{{ d.department_name }}</span>
                            <span class="font-mono font-semibold">{{ d.staff_count }}</span>
                        </div>
                    </CardContent>
                </Card>

                <Card>
                    <CardHeader class="pb-2"><CardTitle class="text-sm">Demographics & Funnel</CardTitle></CardHeader>
                    <CardContent class="space-y-1">
                        <div v-for="g in demographics" :key="g.gender" class="flex justify-between">
                            <span class="capitalize">Gender ({{ g.gender }})</span><span>{{ g.total }}</span>
                        </div>
                        <div v-for="r in recruitmentAnalytics" :key="r.stage_name" class="flex justify-between text-emerald-700">
                            <span>ATS: {{ r.stage_name }}</span><span>{{ r.candidate_count }}</span>
                        </div>
                    </CardContent>
                </Card>
            </div>

            <!-- Dataset Switcher & Custom Report Builder -->
            <div class="flex flex-wrap gap-2">
                <Link v-for="d in datasets" :key="d.key" :href="`/reports?dataset=${d.key}`">
                    <Button size="sm" :variant="activeDataset === d.key ? 'default' : 'outline'">{{ d.label }}</Button>
                </Link>
            </div>

            <Card>
                <CardHeader>
                    <CardTitle class="text-base">Custom Report Builder</CardTitle>
                    <CardDescription>Save reusable entity-scoped report definitions for scheduled executive exports.</CardDescription>
                </CardHeader>
                <CardContent class="space-y-3">
                    <form class="flex flex-wrap gap-2" @submit.prevent="form.post('/reports/templates', { onSuccess: () => form.reset('name') })">
                        <Input v-model="form.name" placeholder="Report Title (e.g. Monthly Global Payroll & Headcount)" class="max-w-sm" required />
                        <select v-model="form.base_dataset" class="rounded-md border border-slate-300 px-3 py-1.5 text-sm">
                            <option v-for="d in datasets" :key="d.key" :value="d.key">{{ d.label }}</option>
                        </select>
                        <Button type="submit" size="sm">Save Report Definition</Button>
                    </form>
                    <div class="flex flex-wrap gap-1.5">
                        <Badge v-for="sr in savedReports" :key="sr.id" variant="secondary">{{ sr.name }} ({{ sr.base_dataset }})</Badge>
                    </div>
                </CardContent>
            </Card>

            <Card>
                <CardHeader><CardTitle class="text-base">Live Report Results ({{ rows.length }} rows)</CardTitle></CardHeader>
                <CardContent class="overflow-x-auto">
                    <table v-if="rows.length > 0" class="w-full text-xs text-left border-collapse">
                        <thead>
                            <tr class="border-b bg-slate-100">
                                <th v-for="col in Object.keys(rows[0])" :key="col" class="p-2 font-semibold uppercase text-slate-600">{{ col }}</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr v-for="(row, idx) in rows" :key="idx" class="border-b">
                                <td v-for="col in Object.keys(rows[0])" :key="col" class="p-2 font-mono">{{ row[col] }}</td>
                            </tr>
                        </tbody>
                    </table>
                    <p v-else class="text-sm text-slate-500">No records matched your scoped entity access for this dataset.</p>
                </CardContent>
            </Card>
        </div>
    </AppLayout>
</template>
