<script setup lang="ts">
import { router, useForm } from '@inertiajs/vue3';
import AppLayout from '@/Layouts/AppLayout.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { Badge } from '@/components/ui/badge';

const props = defineProps<{
    employments: Array<{ id: number; employee_number: string; first_name: string; last_name: string | null }>;
    expenseCategories: Array<{ id: number; code: string; name: string }>;
    goals: Array<{ id: number; employee_number: string; first_name: string; last_name: string | null; title: string; weight_percentage: string; progress_percentage: number; status: string }>;
    claims: Array<{ id: number; uuid: string; claim_number: string; title: string; total_claimed_amount: string; status: string; currency_code: string; first_name: string; last_name: string | null }>;
}>();

const goalForm = useForm({
    employment_id: props.employments[0]?.id ?? '',
    title: '',
    weight_percentage: '25',
    due_date: '',
});

const claimForm = useForm({
    employment_id: props.employments[0]?.id ?? '',
    title: '',
    expense_category_id: props.expenseCategories[0]?.id ?? '',
    expense_date: new Date().toISOString().slice(0, 10),
    description: '',
    claimed_amount: '',
});

const approveClaim = (uuid: string): void => {
    router.post(`/talent-expenses/claims/${uuid}/approve`);
};
</script>

<template>
    <AppLayout>
        <div class="space-y-6">
            <div>
                <h1 class="text-2xl font-bold tracking-tight text-slate-900">Performance, Training & Expenses</h1>
                <p class="text-sm text-slate-500">Weighted KPIs, employee certifications, and policy-checked expense reimbursements.</p>
            </div>

            <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
                <Card>
                    <CardHeader><CardTitle class="text-base">Assign Performance KPI / Goal</CardTitle></CardHeader>
                    <CardContent class="space-y-4">
                        <form class="space-y-3" @submit.prevent="goalForm.post('/talent-expenses/goals', { onSuccess: () => goalForm.reset('title') })">
                            <div>
                                <Label>Employee</Label>
                                <select v-model="goalForm.employment_id" class="mt-1 w-full rounded-md border border-slate-300 px-3 py-2 text-sm">
                                    <option v-for="e in employments" :key="e.id" :value="e.id">{{ e.employee_number }} - {{ e.first_name }} {{ e.last_name }}</option>
                                </select>
                            </div>
                            <div class="grid grid-cols-2 gap-2">
                                <div>
                                    <Label>KPI Title</Label>
                                    <Input v-model="goalForm.title" placeholder="99.9% SLA Uptime" required />
                                </div>
                                <div>
                                    <Label>Weight (%)</Label>
                                    <Input v-model="goalForm.weight_percentage" type="number" min="1" max="100" required />
                                </div>
                            </div>
                            <Button type="submit" size="sm" :disabled="goalForm.processing">Assign KPI</Button>
                        </form>

                        <div class="border-t pt-3 space-y-2 text-xs">
                            <div v-for="g in goals" :key="g.id" class="p-2 rounded border bg-slate-50 flex items-center justify-between">
                                <span><strong>{{ g.title }}</strong> ({{ g.first_name }} {{ g.last_name }})</span>
                                <Badge variant="outline">{{ g.weight_percentage }}% · {{ g.progress_percentage }}%</Badge>
                            </div>
                        </div>
                    </CardContent>
                </Card>

                <Card>
                    <CardHeader><CardTitle class="text-base">Submit Expense Claim</CardTitle></CardHeader>
                    <CardContent class="space-y-4">
                        <form class="space-y-3" @submit.prevent="claimForm.post('/talent-expenses/claims', { onSuccess: () => claimForm.reset('title', 'description', 'claimed_amount') })">
                            <div>
                                <Label>Employee</Label>
                                <select v-model="claimForm.employment_id" class="mt-1 w-full rounded-md border border-slate-300 px-3 py-2 text-sm">
                                    <option v-for="e in employments" :key="e.id" :value="e.id">{{ e.employee_number }} - {{ e.first_name }} {{ e.last_name }}</option>
                                </select>
                            </div>
                            <div class="grid grid-cols-2 gap-2">
                                <div>
                                    <Label>Claim Title</Label>
                                    <Input v-model="claimForm.title" placeholder="Client Summit Travel" required />
                                </div>
                                <div>
                                    <Label>Amount</Label>
                                    <Input v-model="claimForm.claimed_amount" type="number" step="0.01" required />
                                </div>
                            </div>
                            <div>
                                <Label>Description</Label>
                                <Input v-model="claimForm.description" required />
                            </div>
                            <Button type="submit" size="sm" :disabled="claimForm.processing">Submit Claim</Button>
                        </form>

                        <div class="border-t pt-3 space-y-2 text-xs">
                            <div v-for="c in claims" :key="c.uuid" class="p-2 rounded border bg-slate-50 flex items-center justify-between">
                                <div>
                                    <p class="font-semibold">{{ c.claim_number }} — {{ c.title }}</p>
                                    <p class="text-slate-500">{{ c.first_name }} {{ c.last_name }} · {{ c.currency_code }} {{ c.total_claimed_amount }}</p>
                                </div>
                                <div class="flex items-center gap-2">
                                    <Badge>{{ c.status }}</Badge>
                                    <button v-if="c.status === 'submitted'" type="button" class="text-emerald-700 underline" @click="approveClaim(c.uuid)">Approve</button>
                                </div>
                            </div>
                        </div>
                    </CardContent>
                </Card>
            </div>
        </div>
    </AppLayout>
</template>
