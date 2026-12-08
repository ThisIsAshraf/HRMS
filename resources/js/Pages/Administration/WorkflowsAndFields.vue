<script setup lang="ts">
import { useForm } from '@inertiajs/vue3';
import AppLayout from '@/Layouts/AppLayout.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import { Badge } from '@/components/ui/badge';

defineProps<{
    workflows: Array<{ id: number; code: string; name: string; module: string; is_active: boolean }>;
    customFields: Array<{ id: number; target_entity_type: string; field_key: string; label: string; data_type: string; is_required: boolean }>;
    countries: Array<{ id: number; iso2: string; name: string }>;
    legalEntities: Array<{ id: number; code: string; legal_name: string }>;
    roles: Array<{ id: number; code: string; name: string }>;
}>();

const wfForm = useForm({
    code: '',
    name: '',
    module: 'leave',
    legal_entity_id: '',
    step_name: 'Reporting Manager Approval',
    assignee_type: 'reporting_manager',
    role_id: '',
    condition_field: '',
    condition_operator: '>',
    condition_value: '',
});

const fieldForm = useForm({
    target_entity_type: 'employment',
    field_key: '',
    label: '',
    data_type: 'text',
    country_id: '',
    legal_entity_id: '',
    is_required: false,
    is_confidential: false,
    options_csv: '',
});
</script>

<template>
    <AppLayout>
        <div class="space-y-6">
            <div>
                <h1 class="text-2xl font-bold tracking-tight text-slate-900">Dynamic Workflows & Custom Fields</h1>
                <p class="text-sm text-slate-500">Configure multi-step approval routing and country/entity custom fields without code changes.</p>
            </div>

            <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
                <!-- Workflow Builder -->
                <Card>
                    <CardHeader>
                        <CardTitle class="text-base">Publish Approval Workflow</CardTitle>
                        <CardDescription>Define module workflows with conditional thresholds.</CardDescription>
                    </CardHeader>
                    <CardContent class="space-y-4">
                        <form class="space-y-3" @submit.prevent="wfForm.post('/administration/workflows', { onSuccess: () => wfForm.reset('code', 'name') })">
                            <div class="grid grid-cols-2 gap-2">
                                <div>
                                    <Label>Workflow Code</Label>
                                    <Input v-model="wfForm.code" placeholder="WF-LEAVE-STD" required />
                                </div>
                                <div>
                                    <Label>Module</Label>
                                    <select v-model="wfForm.module" class="mt-1 w-full rounded-md border border-slate-300 px-3 py-2 text-sm">
                                        <option value="leave">Leave Management</option>
                                        <option value="expense">Expense Claims</option>
                                        <option value="bank_change">Bank Account Change</option>
                                        <option value="salary_revision">Salary Revision</option>
                                        <option value="termination">Termination</option>
                                    </select>
                                </div>
                            </div>
                            <div>
                                <Label>Workflow Name</Label>
                                <Input v-model="wfForm.name" placeholder="Standard Leave Approval" required />
                            </div>
                            <div class="grid grid-cols-2 gap-2">
                                <div>
                                    <Label>Step 1 Name</Label>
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
                            <Button type="submit" size="sm" :disabled="wfForm.processing">Publish Workflow</Button>
                        </form>

                        <div class="border-t pt-3 space-y-2 text-xs">
                            <div v-for="wf in workflows" :key="wf.id" class="flex items-center justify-between p-2 rounded bg-slate-50 border">
                                <span><strong>{{ wf.name }}</strong> ({{ wf.code }})</span>
                                <Badge>{{ wf.module }}</Badge>
                            </div>
                        </div>
                    </CardContent>
                </Card>

                <!-- Custom Field Builder -->
                <Card>
                    <CardHeader>
                        <CardTitle class="text-base">Add Dynamic Custom Field</CardTitle>
                        <CardDescription>Attach country-specific or global attributes to persons or employments.</CardDescription>
                    </CardHeader>
                    <CardContent class="space-y-4">
                        <form class="space-y-3" @submit.prevent="fieldForm.post('/administration/custom-fields', { onSuccess: () => fieldForm.reset('field_key', 'label', 'options_csv') })">
                            <div class="grid grid-cols-2 gap-2">
                                <div>
                                    <Label>Target Entity</Label>
                                    <select v-model="fieldForm.target_entity_type" class="mt-1 w-full rounded-md border border-slate-300 px-3 py-2 text-sm">
                                        <option value="person">Person Profile</option>
                                        <option value="employment">Employment Record</option>
                                        <option value="job_position">Job Position</option>
                                        <option value="expense_claim">Expense Claim</option>
                                    </select>
                                </div>
                                <div>
                                    <Label>Data Type</Label>
                                    <select v-model="fieldForm.data_type" class="mt-1 w-full rounded-md border border-slate-300 px-3 py-2 text-sm">
                                        <option value="text">Text</option>
                                        <option value="number">Number</option>
                                        <option value="date">Date</option>
                                        <option value="select">Dropdown Select</option>
                                        <option value="boolean">Yes / No</option>
                                    </select>
                                </div>
                            </div>
                            <div class="grid grid-cols-2 gap-2">
                                <div>
                                    <Label>Field Key (snake_case)</Label>
                                    <Input v-model="fieldForm.field_key" placeholder="t_shirt_size" required />
                                </div>
                                <div>
                                    <Label>Display Label</Label>
                                    <Input v-model="fieldForm.label" placeholder="Uniform / T-Shirt Size" required />
                                </div>
                            </div>
                            <div v-if="fieldForm.data_type === 'select'">
                                <Label>Dropdown Options (comma-separated)</Label>
                                <Input v-model="fieldForm.options_csv" placeholder="Small, Medium, Large, XL" />
                            </div>
                            <Button type="submit" size="sm" :disabled="fieldForm.processing">Save Custom Field</Button>
                        </form>

                        <div class="border-t pt-3 space-y-2 text-xs">
                            <div v-for="cf in customFields" :key="cf.id" class="flex items-center justify-between p-2 rounded bg-slate-50 border">
                                <span><strong>{{ cf.label }}</strong> (<code>{{ cf.field_key }}</code>)</span>
                                <Badge variant="outline">{{ cf.target_entity_type }} · {{ cf.data_type }}</Badge>
                            </div>
                        </div>
                    </CardContent>
                </Card>
            </div>
        </div>
    </AppLayout>
</template>
