<script setup lang="ts">
import { computed } from 'vue';
import { router, useForm } from '@inertiajs/vue3';
import AppLayout from '@/Layouts/AppLayout.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';

const props = defineProps<{
    activeDataset: string;
    rows: Array<Record<string, unknown>>;
    savedReports: Array<{ id: number; name: string; base_dataset: string }>;
}>();

const datasets = [
    { key: 'employees', label: 'Workforce Directory' },
    { key: 'payroll_summary', label: 'Payroll Runs & Tax Summary' },
    { key: 'leave_balances', label: 'Leave Ledger & Balances' },
    { key: 'documents_expiry', label: 'Document & Visa Expiry' },
];

const headers = computed(() => (props.rows[0] ? Object.keys(props.rows[0]) : []));

const selectDataset = (key: string): void => {
    router.get('/reports', { dataset: key }, { preserveState: true, replace: true });
};

const saveForm = useForm({
    name: '',
    base_dataset: props.activeDataset,
});
</script>

<template>
    <AppLayout>
        <div class="space-y-6">
            <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
                <div>
                    <h1 class="text-2xl font-bold tracking-tight text-slate-900">Enterprise Reporting & Analytics</h1>
                    <p class="text-sm text-slate-500">Scoped cross-country analytical datasets with audited CSV exports.</p>
                </div>
                <a
                    :href="`/reports/export/${activeDataset}`"
                    class="inline-flex items-center justify-center rounded-md bg-emerald-600 px-4 py-2 text-sm font-medium text-white hover:bg-emerald-700"
                >
                    Export CSV
                </a>
            </div>

            <div class="flex flex-wrap gap-2">
                <Button
                    v-for="ds in datasets"
                    :key="ds.key"
                    :variant="activeDataset === ds.key ? 'default' : 'outline'"
                    size="sm"
                    @click="selectDataset(ds.key)"
                >
                    {{ ds.label }}
                </Button>
            </div>

            <Card>
                <CardHeader class="flex flex-row items-center justify-between">
                    <CardTitle class="text-base">Dataset Preview ({{ rows.length }} rows)</CardTitle>
                    <form class="flex gap-2" @submit.prevent="saveForm.base_dataset = activeDataset; saveForm.post('/reports/templates', { onSuccess: () => saveForm.reset('name') })">
                        <Input v-model="saveForm.name" placeholder="Save report template name..." class="w-56" required />
                        <Button type="submit" size="sm" variant="secondary">Save</Button>
                    </form>
                </CardHeader>
                <CardContent class="overflow-x-auto">
                    <table v-if="rows.length > 0" class="w-full text-xs text-left">
                        <thead class="border-b uppercase text-slate-500">
                            <tr>
                                <th v-for="h in headers" :key="h" class="py-2 px-3">{{ h }}</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y">
                            <tr v-for="(row, idx) in rows" :key="idx">
                                <td v-for="h in headers" :key="h" class="py-2 px-3">{{ row[h] ?? '—' }}</td>
                            </tr>
                        </tbody>
                    </table>
                    <p v-else class="text-sm text-slate-500 py-6 text-center">No records found in your authorized scope for this dataset.</p>
                </CardContent>
            </Card>
        </div>
    </AppLayout>
</template>
