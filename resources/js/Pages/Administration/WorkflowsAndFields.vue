<script setup lang="ts">
import { Link, router, useForm } from '@inertiajs/vue3';
import AppLayout from '@/Layouts/AppLayout.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import { Badge } from '@/components/ui/badge';

const props = defineProps<{
    workflows: {
        data: Array<{
            id: number;
            code: string;
            name: string;
            module: string;
            is_active: boolean;
            versions: Array<{
                id: number;
                version_number: number;
                steps: Array<{
                    id: number;
                    step_order: number;
                    name: string;
                    conditions: Array<{ field_path: string; operator: string; comparison_value: string }>;
                }>;
            }>;
        }>;
        current_page: number;
        last_page: number;
        total: number;
        links: Array<{ url: string | null; label: string; active: boolean }>;
    };
    customFields: Array<{ id: number; target_entity_type: string; field_key: string; label: string; data_type: string; is_required: boolean }>;
    users: Array<{ id: number; name: string; email: string }>;
    delegations: Array<{ id: number; delegator_name: string; delegatee_name: string; module: string | null; start_date: string; end_date: string; is_active: boolean }>;
}>();

const wfForm = useForm({
    code: '',
    name: '',
    module: 'leave',
    step_name: 'Reporting Manager Approval',
    assignee_type: 'reporting_manager',
    condition_field: '',
    condition_operator: '>',
    condition_value: '',
});

const stepForm = useForm({
    version_id: props.workflows.data[0]?.versions[0]?.id ?? '',
    name: 'HR Director Escalation',
    assignee_type: 'role',
    condition_field: 'total_days',
    condition_operator: '>',
    condition_value: '3',
});

const delegationForm = useForm({
    delegator_user_id: '',
    delegatee_user_id: props.users[0]?.id ?? '',
    module: '',
    start_date: new Date().toISOString().slice(0, 10),
    end_date: new Date().toISOString().slice(0, 10),
});

const fieldForm = useForm({
    target_entity_type: 'employment',
    field_key: '',
    label: '',
    data_type: 'text',
    is_required: false,
    options_csv: '',
});

const submitStep = (): void => {
    if (!stepForm.version_id) return;
    stepForm.post(`/administration/workflows/versions/${stepForm.version_id}/steps`, {
        onSuccess: () => stepForm.reset('name', 'condition_value'),
    });
};
</script>

<template>
    <AppLayout>
        <div class="space-y-6">
            <div>
                <h1 class="text-2xl font-bold tracking-tight text-slate-900">Dynamic Workflows, Delegations & Custom Fields (CRUD & Pagination)</h1>
                <p class="text-sm text-slate-500">Build, toggle, and delete multi-step conditional approval chains, out-of-office delegations, and custom schema fields.</p>
            </div>

            <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
                <!-- Multi-Step Workflow Builder -->
                <Card>
                    <CardHeader>
                        <CardTitle class="text-base">1. Multi-Step Approval Workflows ({{ workflows.total }})</CardTitle>
                        <CardDescription>Page {{ workflows.current_page }} of {{ workflows.last_page }}</CardDescription>
                    </CardHeader>
                    <CardContent class="space-y-4">
                        <form class="space-y-3 border-b pb-4" @submit.prevent="wfForm.post('/administration/workflows', { onSuccess: () => wfForm.reset('code', 'name') })">
                            <div class="grid grid-cols-2 gap-2">
                                <div>
                                    <Label>Workflow Code</Label>
                                    <Input v-model="wfForm.code" placeholder="WF-LEAVE-01" required />
                                </div>
                                <div>
                                    <Label>Module</Label>
                                    <select v-model="wfForm.module" class="mt-1 w-full rounded-md border border-slate-300 px-3 py-2 text-sm">
                                        <option value="leave">Leave Management</option>
                                        <option value="expense">Expense Claims</option>
                                        <option value="bank_change">Bank Account Change</option>
                                        <option value="salary_revision">Salary Revision</option>
                                    </select>
                                </div>
                            </div>
                            <div>
                                <Label>Workflow Name</Label>
                                <Input v-model="wfForm.name" placeholder="Multi-Tier Leave Approval" required />
                            </div>
                            <div class="grid grid-cols-2 gap-2">
                                <div>
                                    <Label>Initial Step Name</Label>
                                    <Input v-model="wfForm.step_name" required />
                                </div>
                                <div>
                                    <Label>Approver Type</Label>
                                    <select v-model="wfForm.assignee_type" class="mt-1 w-full rounded-md border border-slate-300 px-3 py-2 text-sm">
                                        <option value="reporting_manager">Reporting Manager</option>
                                        <option value="department_manager">Department Manager</option>
                                        <option value="role">System Role</option>
                                    </select>
                                </div>
                            </div>
                            <Button type="submit" size="sm" :disabled="wfForm.processing">Create Workflow</Button>
                        </form>

                        <!-- Append Step Form -->
                        <form v-if="workflows.data.length > 0" class="space-y-2 border-b pb-4" @submit.prevent="submitStep">
                            <p class="text-xs font-semibold text-slate-700">Append Conditional Step to Existing Workflow</p>
                            <div class="grid grid-cols-2 gap-2">
                                <select v-model="stepForm.version_id" class="rounded-md border border-slate-300 px-2 py-1.5 text-xs">
                                    <option v-for="wf in workflows.data" :key="wf.id" :value="wf.versions[0]?.id">{{ wf.name }} ({{ wf.code }})</option>
                                </select>
                                <Input v-model="stepForm.name" placeholder="Step Name" class="text-xs" required />
                            </div>
                            <div class="grid grid-cols-3 gap-2">
                                <Input v-model="stepForm.condition_field" placeholder="Field (e.g. total_days)" class="text-xs" />
                                <select v-model="stepForm.condition_operator" class="rounded-md border border-slate-300 px-2 py-1.5 text-xs">
                                    <option value=">">&gt;</option>
                                    <option value=">=">&gt;=</option>
                                    <option value="==">==</option>
                                </select>
                                <Input v-model="stepForm.condition_value" placeholder="Threshold (e.g. 3)" class="text-xs" />
                            </div>
                            <Button type="submit" size="sm" variant="secondary">Add Step</Button>
                        </form>

                        <div class="space-y-2 text-xs">
                            <div v-for="wf in workflows.data" :key="wf.id" class="p-2.5 rounded bg-slate-50 border space-y-1">
                                <div class="flex items-center justify-between">
                                    <strong>{{ wf.name }} ({{ wf.code }})</strong>
                                    <div class="flex items-center gap-2">
                                        <Badge :variant="wf.is_active ? 'default' : 'secondary'">{{ wf.module }}</Badge>
                                        <button type="button" class="text-emerald-700 underline" @click="router.patch(`/administration/workflows/${wf.id}`, { name: wf.name, is_active: !wf.is_active })">
                                            {{ wf.is_active ? 'Disable' : 'Enable' }}
                                        </button>
                                        <button type="button" class="text-red-600 underline" @click="router.delete(`/administration/workflows/${wf.id}`)">Delete</button>
                                    </div>
                                </div>
                                <div v-for="st in wf.versions[0]?.steps ?? []" :key="st.id" class="text-slate-600 pl-2">
                                    Step {{ st.step_order }}: {{ st.name }}
                                    <span v-if="st.conditions[0]" class="font-mono text-[11px] text-emerald-700">
                                        [if {{ st.conditions[0].field_path }} {{ st.conditions[0].operator }} {{ st.conditions[0].comparison_value }}]
                                    </span>
                                </div>
                            </div>
                        </div>

                        <div v-if="workflows.last_page > 1" class="flex flex-wrap gap-1 pt-2 text-xs">
                            <template v-for="(lnk, i) in workflows.links" :key="i">
                                <Link v-if="lnk.url" :href="lnk.url" class="px-2 py-0.5 rounded border" :class="lnk.active ? 'bg-slate-900 text-white' : ''" v-html="lnk.label" />
                            </template>
                        </div>
                    </CardContent>
                </Card>

                <!-- Approval Delegations & Custom Fields -->
                <div class="space-y-6">
                    <Card>
                        <CardHeader>
                            <CardTitle class="text-base">2. Out-of-Office Approval Delegations</CardTitle>
                            <CardDescription>Delegate approval authority temporarily with full audit attribution.</CardDescription>
                        </CardHeader>
                        <CardContent class="space-y-3">
                            <form class="space-y-2" @submit.prevent="delegationForm.post('/administration/delegations')">
                                <div class="grid grid-cols-2 gap-2">
                                    <div>
                                        <Label>Delegatee (Acting Approver)</Label>
                                        <select v-model="delegationForm.delegatee_user_id" class="mt-1 w-full rounded-md border border-slate-300 px-2 py-1.5 text-sm">
                                            <option v-for="u in users" :key="u.id" :value="u.id">{{ u.name }}</option>
                                        </select>
                                    </div>
                                    <div>
                                        <Label>Module Scope (Optional)</Label>
                                        <select v-model="delegationForm.module" class="mt-1 w-full rounded-md border border-slate-300 px-2 py-1.5 text-sm">
                                            <option value="">All Modules</option>
                                            <option value="leave">Leave</option>
                                            <option value="expense">Expense</option>
                                        </select>
                                    </div>
                                </div>
                                <div class="grid grid-cols-2 gap-2">
                                    <div>
                                        <Label>Start Date</Label>
                                        <Input v-model="delegationForm.start_date" type="date" required />
                                    </div>
                                    <div>
                                        <Label>End Date</Label>
                                        <Input v-model="delegationForm.end_date" type="date" required />
                                    </div>
                                </div>
                                <Button type="submit" size="sm">Activate Delegation</Button>
                            </form>

                            <div class="border-t pt-2 space-y-1.5 text-xs">
                                <div v-for="d in delegations" :key="d.id" class="p-2 rounded bg-slate-50 border flex justify-between items-center">
                                    <span>{{ d.delegator_name }} → <strong>{{ d.delegatee_name }}</strong> ({{ d.module ?? 'All' }}) · {{ d.start_date }}..{{ d.end_date }}</span>
                                    <button type="button" class="text-red-600 underline" @click="router.delete(`/administration/delegations/${d.id}`)">Delete</button>
                                </div>
                            </div>
                        </CardContent>
                    </Card>

                    <Card>
                        <CardHeader>
                            <CardTitle class="text-base">3. Dynamic Custom Field Builder</CardTitle>
                        </CardHeader>
                        <CardContent class="space-y-3">
                            <form class="space-y-2" @submit.prevent="fieldForm.post('/administration/custom-fields', { onSuccess: () => fieldForm.reset('field_key', 'label', 'options_csv') })">
                                <div class="grid grid-cols-2 gap-2">
                                    <select v-model="fieldForm.target_entity_type" class="rounded-md border border-slate-300 px-2 py-1.5 text-sm">
                                        <option value="person">Person Profile</option>
                                        <option value="employment">Employment Record</option>
                                        <option value="job_position">Job Position</option>
                                        <option value="expense_claim">Expense Claim</option>
                                    </select>
                                    <select v-model="fieldForm.data_type" class="rounded-md border border-slate-300 px-2 py-1.5 text-sm">
                                        <option value="text">Text</option>
                                        <option value="number">Number</option>
                                        <option value="date">Date</option>
                                        <option value="select">Dropdown Select</option>
                                    </select>
                                </div>
                                <div class="grid grid-cols-2 gap-2">
                                    <Input v-model="fieldForm.field_key" placeholder="field_key" required />
                                    <Input v-model="fieldForm.label" placeholder="Display Label" required />
                                </div>
                                <Button type="submit" size="sm">Save Custom Field</Button>
                            </form>
                            <div class="border-t pt-2 space-y-1 text-xs">
                                <div v-for="cf in customFields" :key="cf.id" class="flex justify-between items-center p-1.5 bg-slate-50 rounded border">
                                    <span><strong>{{ cf.label }}</strong> (<code>{{ cf.field_key }}</code>) · {{ cf.target_entity_type }}</span>
                                    <button type="button" class="text-red-600 underline" @click="router.delete(`/administration/custom-fields/${cf.id}`)">Delete</button>
                                </div>
                            </div>
                        </CardContent>
                    </Card>
                </div>
            </div>
        </div>
    </AppLayout>
</template>
