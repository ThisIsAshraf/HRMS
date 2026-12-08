<script setup lang="ts">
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
        employment_end_date: string | null;
        work_timezone: string;
        person: { first_name: string; last_name: string | null };
        legal_entity: { code: string; legal_name: string; base_currency_id: number };
        assignments: Array<{
            id: number;
            effective_from: string;
            effective_to: string | null;
            is_primary: boolean;
            change_reason: string | null;
            branch: { name: string } | null;
            department: { name: string } | null;
            job_position: { title: string } | null;
        }>;
    };
    statusName: string;
    statusCode: string;
    identifiers: Array<{ id: number; type_name: string; display_value: string }>;
    bankAccounts: Array<{
        id: number;
        uuid: string;
        bank_name: string;
        branch_name: string | null;
        account_holder_name: string;
        display_account_number: string;
        swift_bic: string | null;
        is_primary: boolean;
        verification_status: string;
    }>;
    documents: Array<{
        id: number;
        uuid: string;
        title: string;
        masked_document_number: string | null;
        expiry_date: string | null;
        current_version_number: number;
        status_code: string;
        versions: Array<{ uuid: string; version_number: number; original_filename: string; uploaded_at: string }>;
    }>;
    documentTypes: Array<{ id: number; code: string; name: string; has_expiry: boolean }>;
    banks: Array<{ id: number; code: string; name: string }>;
    bankAccountTypes: Array<{ id: number; code: string; name: string }>;
    currencies: Array<{ id: number; code: string; symbol: string }>;
    personEmployments: Array<{ uuid: string; employee_number: string; legal_entity_code: string; legal_entity_name: string; status_name: string }>;
    branches: Array<{ id: number; name: string }>;
    departments: Array<{ id: number; name: string }>;
    jobPositions: Array<{ id: number; title: string }>;
    terminationReasons: Array<{ id: number; name: string }>;
}>();

const assignForm = useForm({
    branch_id: props.branches[0]?.id ?? '',
    department_id: props.departments[0]?.id ?? '',
    job_position_id: props.jobPositions[0]?.id ?? '',
    effective_from: new Date().toISOString().slice(0, 10),
    change_reason: 'promotion',
    justification: '',
});

const probationForm = useForm({
    confirmed_date: new Date().toISOString().slice(0, 10),
    notes: '',
});

const termForm = useForm({
    termination_reason_id: props.terminationReasons[0]?.id ?? '',
    last_working_date: new Date().toISOString().slice(0, 10),
    termination_effective_date: new Date().toISOString().slice(0, 10),
    is_eligible_for_rehire: true,
    remarks: '',
});

const docForm = useForm({
    document_type_id: props.documentTypes[0]?.id ?? '',
    title: '',
    document_number: '',
    expiry_date: '',
    file: null as File | null,
});

const bankForm = useForm({
    bank_id: props.banks[0]?.id ?? '',
    bank_account_type_id: props.bankAccountTypes[0]?.id ?? '',
    currency_id: props.employment.legal_entity.base_currency_id,
    account_holder_name: `${props.employment.person.first_name} ${props.employment.person.last_name ?? ''}`.trim(),
    account_number: '',
    swift_bic: '',
    country_routing_details: { aba_routing_number: '', ifsc_code: '', routing_number: '' },
    is_primary: true,
});

const submitDoc = (): void => {
    docForm.post(`/employees/${props.employment.uuid}/documents`, {
        forceFormData: true,
        onSuccess: () => docForm.reset('title', 'document_number', 'expiry_date', 'file'),
    });
};

const verifyDoc = (uuid: string, status: 'verified' | 'rejected'): void => {
    router.post(`/documents/${uuid}/verify`, { status });
};

const verifyBank = (uuid: string, status: 'verified' | 'rejected'): void => {
    router.post(`/bank-accounts/${uuid}/verify`, { status });
};
</script>

<template>
    <AppLayout>
        <div class="space-y-6">
            <div class="flex items-center justify-between">
                <div>
                    <h1 class="text-2xl font-bold text-slate-900">
                        {{ employment.person.first_name }} {{ employment.person.last_name }}
                    </h1>
                    <p class="text-sm text-slate-500">
                        {{ employment.employee_number }} · {{ employment.legal_entity.legal_name }} ({{ employment.work_timezone }})
                    </p>
                </div>
                <Badge :variant="statusCode === 'active' ? 'default' : 'secondary'" class="text-sm px-3 py-1">
                    {{ statusName }}
                </Badge>
            </div>

            <!-- Cross-Entity Employments -->
            <Card v-if="personEmployments.length > 1">
                <CardHeader><CardTitle class="text-base">Global Person Multi-Entity Employments</CardTitle></CardHeader>
                <CardContent class="flex flex-wrap gap-3 text-xs">
                    <div v-for="pe in personEmployments" :key="pe.uuid" class="rounded border px-3 py-2 bg-slate-50">
                        <strong>{{ pe.employee_number }}</strong> — {{ pe.legal_entity_name }} ({{ pe.status_name }})
                    </div>
                </CardContent>
            </Card>

            <!-- Documents & Banking Grid -->
            <div class="grid grid-cols-1 lg:grid-cols-2 gap-4">
                <!-- Document Vault -->
                <Card>
                    <CardHeader>
                        <CardTitle class="text-base">Personal Documents & Version Vault</CardTitle>
                        <CardDescription>Encrypted private storage with temporary signed download URLs & audit logging.</CardDescription>
                    </CardHeader>
                    <CardContent class="space-y-4">
                        <form class="space-y-2 border-b pb-4" @submit.prevent="submitDoc">
                            <div class="grid grid-cols-2 gap-2">
                                <div>
                                    <Label>Document Type</Label>
                                    <select v-model="docForm.document_type_id" class="mt-1 w-full rounded-md border border-slate-300 px-2 py-1.5 text-sm">
                                        <option v-for="dt in documentTypes" :key="dt.id" :value="dt.id">{{ dt.name }}</option>
                                    </select>
                                </div>
                                <div>
                                    <Label>Title</Label>
                                    <Input v-model="docForm.title" placeholder="Passport / Contract" required />
                                </div>
                            </div>
                            <div class="grid grid-cols-2 gap-2">
                                <div>
                                    <Label>Document # (Optional)</Label>
                                    <Input v-model="docForm.document_number" />
                                </div>
                                <div>
                                    <Label>Expiry Date</Label>
                                    <Input v-model="docForm.expiry_date" type="date" />
                                </div>
                            </div>
                            <div>
                                <Label>File (PDF, JPG, PNG, DOCX)</Label>
                                <input type="file" class="mt-1 block w-full text-xs" required @change="(e: Event) => docForm.file = (e.target as HTMLInputElement).files?.[0] ?? null" />
                            </div>
                            <Button type="submit" size="sm" :disabled="docForm.processing">Upload Document</Button>
                        </form>

                        <div class="space-y-2 text-xs">
                            <div v-for="doc in documents" :key="doc.uuid" class="p-3 rounded border bg-slate-50 space-y-1.5">
                                <div class="flex items-center justify-between">
                                    <span class="font-semibold text-sm">{{ doc.title }} (v{{ doc.current_version_number }})</span>
                                    <Badge :variant="doc.status_code === 'verified' ? 'default' : 'secondary'">{{ doc.status_code }}</Badge>
                                </div>
                                <p v-if="doc.expiry_date" class="text-slate-500">Expires: {{ doc.expiry_date }}</p>
                                <div class="flex flex-wrap gap-2 pt-1">
                                    <a
                                        v-if="doc.versions[0]"
                                        :href="`/documents/versions/${doc.versions[0].uuid}/signed-url`"
                                        target="_blank"
                                        class="text-emerald-700 font-medium underline"
                                    >
                                        Signed Download ({{ doc.versions[0].original_filename }})
                                    </a>
                                    <button
                                        v-if="doc.status_code === 'pending'"
                                        type="button"
                                        class="text-blue-700 underline"
                                        @click="verifyDoc(doc.uuid, 'verified')"
                                    >
                                        Approve & Verify
                                    </button>
                                </div>
                            </div>
                            <p v-if="documents.length === 0" class="text-slate-400">No documents uploaded yet.</p>
                        </div>
                    </CardContent>
                </Card>

                <!-- International Banking -->
                <Card>
                    <CardHeader>
                        <CardTitle class="text-base">Bank & Payment Accounts</CardTitle>
                        <CardDescription>AES-256 encrypted account numbers with masked display and country routing checks.</CardDescription>
                    </CardHeader>
                    <CardContent class="space-y-4">
                        <form v-if="banks.length > 0" class="space-y-2 border-b pb-4" @submit.prevent="bankForm.post(`/employees/${employment.uuid}/bank-accounts`, { onSuccess: () => bankForm.reset('account_number', 'swift_bic') })">
                            <div class="grid grid-cols-2 gap-2">
                                <div>
                                    <Label>Bank</Label>
                                    <select v-model="bankForm.bank_id" class="mt-1 w-full rounded-md border border-slate-300 px-2 py-1.5 text-sm">
                                        <option v-for="b in banks" :key="b.id" :value="b.id">{{ b.name }}</option>
                                    </select>
                                </div>
                                <div>
                                    <Label>Account Holder</Label>
                                    <Input v-model="bankForm.account_holder_name" required />
                                </div>
                            </div>
                            <div class="grid grid-cols-2 gap-2">
                                <div>
                                    <Label>Account Number (Encrypted)</Label>
                                    <Input v-model="bankForm.account_number" required />
                                </div>
                                <div>
                                    <Label>Routing / IFSC / Branch Code</Label>
                                    <Input v-model="bankForm.country_routing_details.routing_number" placeholder="Optional routing code" />
                                </div>
                            </div>
                            <Button type="submit" size="sm" :disabled="bankForm.processing">Add Bank Account</Button>
                        </form>

                        <div class="space-y-2 text-xs">
                            <div v-for="acct in bankAccounts" :key="acct.uuid" class="p-3 rounded border bg-slate-50 flex items-center justify-between">
                                <div>
                                    <p class="font-semibold text-sm">{{ acct.bank_name }} — <span class="font-mono">{{ acct.display_account_number }}</span></p>
                                    <p class="text-slate-500">{{ acct.account_holder_name }} {{ acct.is_primary ? '· Primary' : '' }}</p>
                                </div>
                                <div class="flex items-center gap-2">
                                    <Badge :variant="acct.verification_status === 'verified' ? 'default' : 'secondary'">
                                        {{ acct.verification_status }}
                                    </Badge>
                                    <button
                                        v-if="acct.verification_status === 'pending'"
                                        type="button"
                                        class="text-blue-700 underline"
                                        @click="verifyBank(acct.uuid, 'verified')"
                                    >
                                        Verify
                                    </button>
                                </div>
                            </div>
                            <p v-if="bankAccounts.length === 0" class="text-slate-400">No bank accounts configured yet.</p>
                        </div>
                    </CardContent>
                </Card>
            </div>

            <!-- Assignment History & Lifecycle -->
            <Card>
                <CardHeader>
                    <CardTitle class="text-base">Effective-Dated Organizational Assignment History</CardTitle>
                </CardHeader>
                <CardContent class="space-y-3 text-sm">
                    <div v-for="a in employment.assignments" :key="a.id" class="flex items-center justify-between border-b pb-2">
                        <div>
                            <p class="font-medium">{{ a.job_position?.title }} · {{ a.department?.name }}</p>
                            <p class="text-xs text-slate-500">{{ a.branch?.name }} ({{ a.change_reason ?? 'assignment' }})</p>
                        </div>
                        <div class="text-right font-mono text-xs">{{ a.effective_from }} → {{ a.effective_to ?? 'Present' }}</div>
                    </div>
                </CardContent>
            </Card>

            <div class="grid grid-cols-1 lg:grid-cols-2 gap-4">
                <Card>
                    <CardHeader><CardTitle class="text-base">Transfer / Promotion (Effective-Dated)</CardTitle></CardHeader>
                    <CardContent>
                        <form class="space-y-3" @submit.prevent="assignForm.post(`/employees/${employment.uuid}/assignments`)">
                            <div>
                                <Label>New Branch</Label>
                                <select v-model="assignForm.branch_id" class="mt-1 w-full rounded-md border border-slate-300 px-3 py-2 text-sm">
                                    <option v-for="b in branches" :key="b.id" :value="b.id">{{ b.name }}</option>
                                </select>
                            </div>
                            <div>
                                <Label>New Department</Label>
                                <select v-model="assignForm.department_id" class="mt-1 w-full rounded-md border border-slate-300 px-3 py-2 text-sm">
                                    <option v-for="d in departments" :key="d.id" :value="d.id">{{ d.name }}</option>
                                </select>
                            </div>
                            <div>
                                <Label>New Position</Label>
                                <select v-model="assignForm.job_position_id" class="mt-1 w-full rounded-md border border-slate-300 px-3 py-2 text-sm">
                                    <option v-for="p in jobPositions" :key="p.id" :value="p.id">{{ p.title }}</option>
                                </select>
                            </div>
                            <div class="grid grid-cols-2 gap-2">
                                <div>
                                    <Label>Effective Date</Label>
                                    <Input v-model="assignForm.effective_from" type="date" required />
                                </div>
                                <div>
                                    <Label>Reason</Label>
                                    <select v-model="assignForm.change_reason" class="mt-1 w-full rounded-md border border-slate-300 px-3 py-2 text-sm">
                                        <option value="promotion">Promotion</option>
                                        <option value="transfer">Department / Branch Transfer</option>
                                    </select>
                                </div>
                            </div>
                            <Button type="submit" size="sm" :disabled="assignForm.processing">Apply Effective-Dated Change</Button>
                        </form>
                    </CardContent>
                </Card>

                <div class="space-y-4">
                    <Card v-if="statusCode === 'probation'">
                        <CardHeader><CardTitle class="text-base">Confirm Probation</CardTitle></CardHeader>
                        <CardContent>
                            <form class="space-y-3" @submit.prevent="probationForm.post(`/employees/${employment.uuid}/probation/confirm`)">
                                <div>
                                    <Label>Confirmation Date</Label>
                                    <Input v-model="probationForm.confirmed_date" type="date" required />
                                </div>
                                <Button type="submit" size="sm">Confirm & Activate Employee</Button>
                            </form>
                        </CardContent>
                    </Card>

                    <Card v-if="statusCode === 'active' || statusCode === 'probation'">
                        <CardHeader><CardTitle class="text-base text-red-700">Process Separation / Termination</CardTitle></CardHeader>
                        <CardContent>
                            <form class="space-y-3" @submit.prevent="termForm.post(`/employees/${employment.uuid}/terminate`)">
                                <div>
                                    <Label>Reason</Label>
                                    <select v-model="termForm.termination_reason_id" class="mt-1 w-full rounded-md border border-slate-300 px-3 py-2 text-sm">
                                        <option v-for="tr in terminationReasons" :key="tr.id" :value="tr.id">{{ tr.name }}</option>
                                    </select>
                                </div>
                                <div class="grid grid-cols-2 gap-2">
                                    <div>
                                        <Label>Last Working Date</Label>
                                        <Input v-model="termForm.last_working_date" type="date" required />
                                    </div>
                                    <div>
                                        <Label>Effective Date</Label>
                                        <Input v-model="termForm.termination_effective_date" type="date" required />
                                    </div>
                                </div>
                                <Button type="submit" variant="destructive" size="sm">Finalize Termination</Button>
                            </form>
                        </CardContent>
                    </Card>
                </div>
            </div>
        </div>
    </AppLayout>
</template>
