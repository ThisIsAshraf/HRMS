<script setup lang="ts">
import { ref } from 'vue';
import { router, useForm } from '@inertiajs/vue3';
import AppLayout from '@/Layouts/AppLayout.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import { Badge } from '@/components/ui/badge';

const props = defineProps<{
    employment: {
        id: number;
        uuid: string;
        employee_number: string;
        hire_date: string;
        work_timezone: string;
        legal_entity: { id: number; code: string; legal_name: string };
        status: { code: string; name: string };
        type: { name: string };
        assignments: Array<{
            id: number;
            effective_from: string;
            effective_to: string | null;
            is_current: boolean;
            change_reason: string | null;
            branch?: { name: string };
            department?: { name: string };
            job_position?: { title: string };
        }>;
    };
    person: {
        first_name: string;
        last_name: string | null;
        preferred_name: string | null;
        date_of_birth: string | null;
        primary_email_masked: string;
        primary_email_unmasked: string | null;
        primary_phone_masked: string;
    };
    canViewUnmasked: boolean;
    documents: Array<{ id: number; uuid: string; title: string; document_type_name: string; current_version: number; verification_status: string; expiry_date: string | null }>;
    bankAccounts: Array<{ id: number; uuid: string; bank_name: string; account_holder_name: string; account_number_masked: string; routing_code: string | null; currency_code: string; is_primary: boolean; verification_status: string }>;
    splitInstructions: Array<{ id: number; bank_name: string; account_number_masked: string; split_type: string; split_value: string; priority_order: number }>;
    managers: Array<{ id: number; manager_type: string; employee_number: string; first_name: string; last_name: string | null }>;
    emergencyContacts: Array<{ id: number; full_name: string; relationship: string; phone_masked: string }>;
    dependents: Array<{ id: number; full_name: string; relationship: string; date_of_birth: string | null; is_beneficiary: boolean }>;
    contracts: Array<{ id: number; contract_number: string; contract_type: string; start_date: string; end_date: string | null; notice_period_days: number; status: string }>;
    customFields: Array<{ id: number; field_key: string; label: string; data_type: string; value: unknown }>;
    availableManagers: Array<{ id: number; employee_number: string; first_name: string; last_name: string | null }>;
    documentTypes: Array<{ id: number; name: string }>;
    currencies: Array<{ id: number; code: string }>;
    countries: Array<{ id: number; iso2: string; name: string }>;
    branches: Array<{ id: number; name: string }>;
    departments: Array<{ id: number; name: string }>;
    jobPositions: Array<{ id: number; title: string }>;
    terminationReasons: Array<{ id: number; name: string }>;
}>();

const activeTab = ref<'overview' | 'personal' | 'contracts' | 'banking' | 'custom'>('overview');
const showUnmasked = ref(false);

const transferForm = useForm({
    effective_from: new Date().toISOString().slice(0, 10),
    branch_id: props.branches[0]?.id ?? '',
    department_id: props.departments[0]?.id ?? '',
    job_position_id: props.jobPositions[0]?.id ?? '',
    change_reason: '',
});

const ecForm = useForm({ full_name: '', relationship: 'Spouse', phone: '', is_primary: true });
const depForm = useForm({ full_name: '', relationship: 'Child', date_of_birth: '', is_beneficiary: true });
const contractForm = useForm({
    contract_number: `CTR-${props.employment.employee_number}-01`,
    contract_type: 'permanent',
    start_date: props.employment.hire_date,
    end_date: '',
    notice_period_days: 30,
});
const mgrForm = useForm({ manager_employment_id: props.availableManagers[0]?.id ?? '', manager_type: 'primary' });

const bankForm = useForm({
    country_id: props.countries[0]?.id ?? '',
    currency_id: props.currencies[0]?.id ?? '',
    bank_name: '',
    account_holder_name: `${props.person.first_name} ${props.person.last_name ?? ''}`.trim(),
    account_number: '',
    routing_code_type: 'ABA',
    routing_code: '',
    is_primary: true,
});

const splitForm = useForm({
    employee_bank_account_id: props.bankAccounts[0]?.id ?? '',
    split_type: 'percentage',
    split_value: '100',
    priority_order: 1,
});

const cfValues = ref<Record<string, unknown>>(
    Object.fromEntries(props.customFields.map((f) => [f.field_key, f.value ?? '']))
);

const saveCustomFields = (): void => {
    router.post(`/employees/${props.employment.uuid}/custom-fields`, { values: cfValues.value as Record<string, string> });
};
</script>

<template>
    <AppLayout>
        <div class="space-y-6">
            <!-- Header -->
            <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4 bg-white p-5 rounded-lg border">
                <div>
                    <div class="flex items-center gap-2">
                        <h1 class="text-2xl font-bold text-slate-900">{{ person.first_name }} {{ person.last_name }}</h1>
                        <Badge>{{ employment.status.name }}</Badge>
                    </div>
                    <p class="text-sm text-slate-500 mt-1">
                        ID: <span class="font-mono font-semibold text-slate-800">{{ employment.employee_number }}</span> ·
                        {{ employment.legal_entity.legal_name }} ({{ employment.legal_entity.code }}) ·
                        TZ: {{ employment.work_timezone }}
                    </p>
                </div>
                <div v-if="canViewUnmasked" class="flex items-center gap-2">
                    <Button size="sm" variant="outline" @click="showUnmasked = !showUnmasked">
                        {{ showUnmasked ? 'Mask PII' : 'Reveal Unmasked PII' }}
                    </Button>
                </div>
            </div>

            <!-- 360° Tabs -->
            <div class="flex flex-wrap gap-2 border-b pb-2">
                <Button size="sm" :variant="activeTab === 'overview' ? 'default' : 'ghost'" @click="activeTab = 'overview'">Mobility & Assignments</Button>
                <Button size="sm" :variant="activeTab === 'personal' ? 'default' : 'ghost'" @click="activeTab = 'personal'">Personal, Emergency & Dependents</Button>
                <Button size="sm" :variant="activeTab === 'contracts' ? 'default' : 'ghost'" @click="activeTab = 'contracts'">Contracts & Matrix Managers</Button>
                <Button size="sm" :variant="activeTab === 'banking' ? 'default' : 'ghost'" @click="activeTab = 'banking'">Banking & Split Payments</Button>
                <Button size="sm" :variant="activeTab === 'custom' ? 'default' : 'ghost'" @click="activeTab = 'custom'">Custom Fields ({{ customFields.length }})</Button>
            </div>

            <!-- Tab 1: Overview & Mobility -->
            <div v-if="activeTab === 'overview'" class="grid grid-cols-1 lg:grid-cols-2 gap-6">
                <Card>
                    <CardHeader><CardTitle class="text-base">Effective-Dated Transfer / Promotion</CardTitle></CardHeader>
                    <CardContent>
                        <form class="space-y-3" @submit.prevent="transferForm.post(`/employees/${employment.uuid}/assignments`, { onSuccess: () => transferForm.reset('change_reason') })">
                            <div>
                                <Label>Effective Date</Label>
                                <Input v-model="transferForm.effective_from" type="date" required />
                            </div>
                            <div class="grid grid-cols-3 gap-2">
                                <select v-model="transferForm.branch_id" class="rounded-md border border-slate-300 px-2 py-1.5 text-xs">
                                    <option v-for="b in branches" :key="b.id" :value="b.id">{{ b.name }}</option>
                                </select>
                                <select v-model="transferForm.department_id" class="rounded-md border border-slate-300 px-2 py-1.5 text-xs">
                                    <option v-for="d in departments" :key="d.id" :value="d.id">{{ d.name }}</option>
                                </select>
                                <select v-model="transferForm.job_position_id" class="rounded-md border border-slate-300 px-2 py-1.5 text-xs">
                                    <option v-for="p in jobPositions" :key="p.id" :value="p.id">{{ p.title }}</option>
                                </select>
                            </div>
                            <Input v-model="transferForm.change_reason" placeholder="Annual promotion / transfer reason" required />
                            <Button type="submit" size="sm">Record Assignment</Button>
                        </form>
                    </CardContent>
                </Card>

                <Card>
                    <CardHeader><CardTitle class="text-base">Assignment Timeline</CardTitle></CardHeader>
                    <CardContent class="space-y-2 text-xs">
                        <div v-for="a in employment.assignments" :key="a.id" class="p-2.5 rounded border bg-slate-50 flex justify-between">
                            <div>
                                <p class="font-semibold">{{ a.job_position?.title }} · {{ a.department?.name }}</p>
                                <p class="text-slate-500">{{ a.branch?.name }} · {{ a.effective_from }} → {{ a.effective_to ?? 'Present' }}</p>
                            </div>
                            <Badge v-if="a.is_current">Current</Badge>
                        </div>
                    </CardContent>
                </Card>
            </div>

            <!-- Tab 2: Personal, Emergency Contacts & Dependents -->
            <div v-if="activeTab === 'personal'" class="grid grid-cols-1 lg:grid-cols-2 gap-6">
                <Card>
                    <CardHeader>
                        <CardTitle class="text-base">Encrypted PII & Emergency Contacts</CardTitle>
                        <CardDescription>Email: {{ showUnmasked && person.primary_email_unmasked ? person.primary_email_unmasked : person.primary_email_masked }}</CardDescription>
                    </CardHeader>
                    <CardContent class="space-y-3">
                        <form class="space-y-2" @submit.prevent="ecForm.post(`/employees/${employment.uuid}/emergency-contacts`, { onSuccess: () => ecForm.reset('full_name', 'phone') })">
                            <div class="grid grid-cols-3 gap-2">
                                <Input v-model="ecForm.full_name" placeholder="Contact Name" required />
                                <Input v-model="ecForm.relationship" placeholder="Relationship" required />
                                <Input v-model="ecForm.phone" placeholder="+88017..." required />
                            </div>
                            <Button type="submit" size="sm">Add Emergency Contact</Button>
                        </form>
                        <div class="border-t pt-2 space-y-1.5 text-xs">
                            <div v-for="ec in emergencyContacts" :key="ec.id" class="p-2 rounded bg-slate-50 border flex justify-between">
                                <span><strong>{{ ec.full_name }}</strong> ({{ ec.relationship }})</span>
                                <span class="font-mono">{{ ec.phone_masked }}</span>
                            </div>
                        </div>
                    </CardContent>
                </Card>

                <Card>
                    <CardHeader><CardTitle class="text-base">Dependents & Insurance Beneficiaries</CardTitle></CardHeader>
                    <CardContent class="space-y-3">
                        <form class="space-y-2" @submit.prevent="depForm.post(`/employees/${employment.uuid}/dependents`, { onSuccess: () => depForm.reset('full_name', 'date_of_birth') })">
                            <div class="grid grid-cols-3 gap-2">
                                <Input v-model="depForm.full_name" placeholder="Dependent Name" required />
                                <Input v-model="depForm.relationship" placeholder="Child / Spouse" required />
                                <Input v-model="depForm.date_of_birth" type="date" />
                            </div>
                            <Button type="submit" size="sm">Add Dependent</Button>
                        </form>
                        <div class="border-t pt-2 space-y-1.5 text-xs">
                            <div v-for="d in dependents" :key="d.id" class="p-2 rounded bg-slate-50 border flex justify-between">
                                <span><strong>{{ d.full_name }}</strong> ({{ d.relationship }})</span>
                                <Badge v-if="d.is_beneficiary" variant="secondary">Beneficiary</Badge>
                            </div>
                        </div>
                    </CardContent>
                </Card>
            </div>

            <!-- Tab 3: Contracts & Matrix Reporting Managers -->
            <div v-if="activeTab === 'contracts'" class="grid grid-cols-1 lg:grid-cols-2 gap-6">
                <Card>
                    <CardHeader><CardTitle class="text-base">Employment Contracts</CardTitle></CardHeader>
                    <CardContent class="space-y-3">
                        <form class="space-y-2" @submit.prevent="contractForm.post(`/employees/${employment.uuid}/contracts`)">
                            <div class="grid grid-cols-2 gap-2">
                                <Input v-model="contractForm.contract_number" placeholder="CTR-001" required />
                                <select v-model="contractForm.contract_type" class="rounded-md border border-slate-300 px-2 py-1.5 text-sm">
                                    <option value="permanent">Permanent</option>
                                    <option value="fixed_term">Fixed Term</option>
                                    <option value="probationary">Probationary</option>
                                    <option value="consultancy">Consultancy</option>
                                </select>
                            </div>
                            <div class="grid grid-cols-2 gap-2">
                                <Input v-model="contractForm.start_date" type="date" required />
                                <Input v-model="contractForm.notice_period_days" type="number" placeholder="Notice Days" required />
                            </div>
                            <Button type="submit" size="sm">Issue Contract</Button>
                        </form>
                        <div class="border-t pt-2 space-y-1.5 text-xs">
                            <div v-for="c in contracts" :key="c.id" class="p-2 rounded bg-slate-50 border flex justify-between">
                                <span><strong>{{ c.contract_number }}</strong> ({{ c.contract_type }} · {{ c.notice_period_days }}d notice)</span>
                                <Badge>{{ c.status }}</Badge>
                            </div>
                        </div>
                    </CardContent>
                </Card>

                <Card>
                    <CardHeader><CardTitle class="text-base">Reporting Line & Dotted-Line Managers</CardTitle></CardHeader>
                    <CardContent class="space-y-3">
                        <form class="space-y-2" @submit.prevent="mgrForm.post(`/employees/${employment.uuid}/managers`)">
                            <div class="grid grid-cols-2 gap-2">
                                <select v-model="mgrForm.manager_employment_id" class="rounded-md border border-slate-300 px-2 py-1.5 text-sm" required>
                                    <option v-for="m in availableManagers" :key="m.id" :value="m.id">{{ m.employee_number }} - {{ m.first_name }} {{ m.last_name }}</option>
                                </select>
                                <select v-model="mgrForm.manager_type" class="rounded-md border border-slate-300 px-2 py-1.5 text-sm">
                                    <option value="primary">Primary Line Manager</option>
                                    <option value="dotted_line">Dotted-Line / Matrix</option>
                                    <option value="functional">Functional Lead</option>
                                </select>
                            </div>
                            <Button type="submit" size="sm" :disabled="availableManagers.length === 0">Assign Manager</Button>
                        </form>
                        <div class="border-t pt-2 space-y-1.5 text-xs">
                            <div v-for="m in managers" :key="m.id" class="p-2 rounded bg-slate-50 border flex justify-between">
                                <span><strong>{{ m.first_name }} {{ m.last_name }}</strong> ({{ m.employee_number }})</span>
                                <Badge variant="outline">{{ m.manager_type }}</Badge>
                            </div>
                        </div>
                    </CardContent>
                </Card>
            </div>

            <!-- Tab 4: Banking & Split Payment Instructions -->
            <div v-if="activeTab === 'banking'" class="grid grid-cols-1 lg:grid-cols-2 gap-6">
                <Card>
                    <CardHeader><CardTitle class="text-base">Add AES-256 Encrypted Bank Account</CardTitle></CardHeader>
                    <CardContent class="space-y-3">
                        <form class="space-y-2" @submit.prevent="bankForm.post(`/employees/${employment.uuid}/bank-accounts`, { onSuccess: () => bankForm.reset('bank_name', 'account_number', 'routing_code') })">
                            <div class="grid grid-cols-2 gap-2">
                                <select v-model="bankForm.country_id" class="rounded-md border border-slate-300 px-2 py-1.5 text-sm">
                                    <option v-for="c in countries" :key="c.id" :value="c.id">{{ c.name }}</option>
                                </select>
                                <select v-model="bankForm.currency_id" class="rounded-md border border-slate-300 px-2 py-1.5 text-sm">
                                    <option v-for="cur in currencies" :key="cur.id" :value="cur.id">{{ cur.code }}</option>
                                </select>
                            </div>
                            <Input v-model="bankForm.bank_name" placeholder="Bank Name (e.g. Chase / BRAC Bank)" required />
                            <div class="grid grid-cols-2 gap-2">
                                <Input v-model="bankForm.account_number" placeholder="Account Number" required />
                                <Input v-model="bankForm.routing_code" placeholder="Routing / IFSC / SWIFT" />
                            </div>
                            <Button type="submit" size="sm">Save Encrypted Account</Button>
                        </form>
                        <div class="border-t pt-2 space-y-1.5 text-xs">
                            <div v-for="b in bankAccounts" :key="b.uuid" class="p-2 rounded bg-slate-50 border flex justify-between">
                                <span><strong>{{ b.bank_name }}</strong> · {{ b.account_number_masked }} ({{ b.currency_code }})</span>
                                <Badge>{{ b.verification_status }}</Badge>
                            </div>
                        </div>
                    </CardContent>
                </Card>

                <Card>
                    <CardHeader><CardTitle class="text-base">Split Payroll Payment Instructions</CardTitle></CardHeader>
                    <CardContent class="space-y-3">
                        <form class="space-y-2" @submit.prevent="splitForm.post(`/employees/${employment.uuid}/split-payments`)">
                            <select v-model="splitForm.employee_bank_account_id" class="w-full rounded-md border border-slate-300 px-2 py-1.5 text-sm" required>
                                <option v-for="b in bankAccounts" :key="b.id" :value="b.id">{{ b.bank_name }} ({{ b.account_number_masked }})</option>
                            </select>
                            <div class="grid grid-cols-2 gap-2">
                                <select v-model="splitForm.split_type" class="rounded-md border border-slate-300 px-2 py-1.5 text-sm">
                                    <option value="percentage">Percentage (%)</option>
                                    <option value="fixed_amount">Fixed Amount</option>
                                    <option value="remainder">Remainder (100% Balance)</option>
                                </select>
                                <Input v-model="splitForm.split_value" type="number" step="0.01" required />
                            </div>
                            <Button type="submit" size="sm" :disabled="bankAccounts.length === 0">Add Split Rule</Button>
                        </form>
                        <div class="border-t pt-2 space-y-1.5 text-xs">
                            <div v-for="sp in splitInstructions" :key="sp.id" class="p-2 rounded bg-slate-50 border flex justify-between">
                                <span>{{ sp.bank_name }} ({{ sp.account_number_masked }})</span>
                                <Badge variant="secondary">{{ sp.split_type }}: {{ sp.split_value }}</Badge>
                            </div>
                        </div>
                    </CardContent>
                </Card>
            </div>

            <!-- Tab 5: Dynamic Custom Fields -->
            <div v-if="activeTab === 'custom'">
                <Card>
                    <CardHeader><CardTitle class="text-base">Country & Entity Custom Fields</CardTitle></CardHeader>
                    <CardContent class="space-y-3">
                        <div v-for="cf in customFields" :key="cf.id" class="max-w-md">
                            <Label>{{ cf.label }}</Label>
                            <Input v-model="cfValues[cf.field_key] as string" class="mt-1" />
                        </div>
                        <Button v-if="customFields.length > 0" size="sm" @click="saveCustomFields">Save Custom Attributes</Button>
                        <p v-else class="text-sm text-slate-500">No custom fields configured for employment records yet. Add them under Workflows, Delegations & Fields.</p>
                    </CardContent>
                </Card>
            </div>
        </div>
    </AppLayout>
</template>
