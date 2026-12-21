<script setup lang="ts">
import { ref, watch } from "vue";
import { router, useForm } from "@inertiajs/vue3";
import FileDropzone from "@/components/FileDropzone.vue";
import { Button } from "@/components/ui/button";
import { Input } from "@/components/ui/input";
import { Label } from "@/components/ui/label";
import {
    Card,
    CardContent,
    CardDescription,
    CardHeader,
    CardTitle,
} from "@/components/ui/card";
import { Badge } from "@/components/ui/badge";

interface BankAccountRow {
    id: number;
    account_holder_name: string;
    bank_name: string;
    masked_account_number: string;
    swift_bic: string | null;
    country_routing_details: string | null;
    verification_status: string;
    is_primary: boolean;
    currency_code: string | null;
}

const props = defineProps<{
    avatarUrl: string | null;
    myEmployment: {
        id: number;
        uuid: string;
        employee_number: string;
        first_name: string;
        middle_name?: string | null;
        last_name: string | null;
        preferred_name?: string | null;
        marital_status?: string | null;
        blood_group?: string | null;
        legal_name: string;
        department_name?: string | null;
        branch_name?: string | null;
        position_title?: string | null;
    } | null;
    contacts: Record<string, string>;
    addresses: Array<{
        id: number;
        type_code: string;
        type_name: string;
        country_id: number;
        country_name: string | null;
        address_line_1: string;
        address_line_2: string | null;
        postal_code: string | null;
    }>;
    emergencyContacts: Array<{
        id: number;
        name: string;
        phone: string;
        relationship_name: string | null;
    }>;
    dependents: Array<{
        id: number;
        full_name: string;
        date_of_birth: string | null;
        relationship_name: string | null;
    }>;
    bankAccounts: BankAccountRow[];
    countries: Array<{ id: number; iso2: string; name: string }>;
    documentTypes: Array<{ id: number; code: string; name: string }>;
    relationships: Array<{ id: number; code: string; name: string }>;
}>();

const profileTab = ref<
    "personal" | "bank" | "documents" | "family" | "security"
>("personal");

const presentAddr = props.addresses.find((a) => a.type_code === "present");
const permanentAddr = props.addresses.find((a) => a.type_code === "permanent");

const avatarForm = useForm<{ avatar: File | null }>({ avatar: null });
const passwordForm = useForm({
    current_password: "",
    password: "",
    password_confirmation: "",
});

const nameForm = useForm({
    first_name: props.myEmployment?.first_name ?? "",
    middle_name: props.myEmployment?.middle_name ?? "",
    last_name: props.myEmployment?.last_name ?? "",
    preferred_name: props.myEmployment?.preferred_name ?? "",
});

watch(
    () => props.myEmployment,
    (emp) => {
        if (!emp) return;
        nameForm.first_name = emp.first_name ?? "";
        nameForm.middle_name = emp.middle_name ?? "";
        nameForm.last_name = emp.last_name ?? "";
        nameForm.preferred_name = emp.preferred_name ?? "";
    },
);

const profileForm = useForm({
    marital_status: props.myEmployment?.marital_status ?? "",
    blood_group: props.myEmployment?.blood_group ?? "",
    personal_email: props.contacts.personal_email ?? "",
    phone: props.contacts.mobile ?? props.contacts.mobile_phone ?? "",
    present_country_id: presentAddr?.country_id ?? props.countries[0]?.id ?? "",
    present_address: presentAddr?.address_line_1 ?? "",
    present_city: presentAddr?.address_line_2 ?? "",
    present_postal_code: presentAddr?.postal_code ?? "",
    permanent_country_id:
        permanentAddr?.country_id ?? props.countries[0]?.id ?? "",
    permanent_address: permanentAddr?.address_line_1 ?? "",
    permanent_city: permanentAddr?.address_line_2 ?? "",
    permanent_postal_code: permanentAddr?.postal_code ?? "",
});

const editingBankId = ref<number | null>(null);
const defaultHolder = props.myEmployment
    ? `${props.myEmployment.first_name} ${props.myEmployment.last_name ?? ""}`.trim()
    : "";

const bankForm = useForm({
    account_holder_name: defaultHolder,
    bank_name: "",
    account_number: "",
    swift_bic: "",
    routing_code: "",
    branch_address: "",
});

const startEditBank = (acct: BankAccountRow): void => {
    editingBankId.value = acct.id;
    bankForm.account_holder_name = acct.account_holder_name;
    bankForm.bank_name = acct.bank_name;
    bankForm.account_number = "";
    bankForm.swift_bic = acct.swift_bic ?? "";
    bankForm.routing_code = "";
    bankForm.branch_address = "";
};

const cancelEditBank = (): void => {
    editingBankId.value = null;
    bankForm.reset(
        "bank_name",
        "account_number",
        "swift_bic",
        "routing_code",
        "branch_address",
    );
    bankForm.account_holder_name = defaultHolder;
};

const submitBankForm = (): void => {
    if (editingBankId.value !== null) {
        bankForm.patch(`/ess/profile/bank/${editingBankId.value}`, {
            preserveScroll: true,
            onSuccess: () => cancelEditBank(),
        });
    } else {
        bankForm.post("/ess/profile/bank", {
            preserveScroll: true,
            onSuccess: () => cancelEditBank(),
        });
    }
};

const removeMyAvatar = (): void => {
    if (!confirm("Remove your profile photo?")) return;
    router.delete("/ess/profile/avatar", { preserveScroll: true });
};

const removeBankAccount = (acct: BankAccountRow): void => {
    if (
        !confirm(
            `Submit removal request for ${acct.bank_name} (${acct.masked_account_number})?`,
        )
    ) {
        return;
    }
    router.delete(`/ess/profile/bank/${acct.id}`, {
        preserveScroll: true,
        onSuccess: () => {
            if (editingBankId.value === acct.id) {
                cancelEditBank();
            }
        },
    });
};

const docForm = useForm<{
    document_type_id: number | string;
    title: string;
    expiry_date: string;
    file: File | null;
}>({
    document_type_id: props.documentTypes[0]?.id ?? "",
    title: "",
    expiry_date: "",
    file: null,
});

const familyForm = useForm({
    type: "emergency" as "emergency" | "dependent",
    name: "",
    relationship_id: props.relationships[0]?.id ?? "",
    phone: "",
    date_of_birth: "",
});
</script>

<template>
    <Card>
        <CardHeader class="pb-3">
            <div
                class="flex flex-col md:flex-row md:items-center justify-between gap-4"
            >
                <div class="flex items-center gap-3.5">
                    <img
                        v-if="avatarUrl"
                        :src="avatarUrl"
                        alt="Profile Photo"
                        class="w-14 h-14 rounded-full object-cover border-2 border-slate-200"
                    />
                    <div
                        v-else
                        class="w-14 h-14 rounded-full bg-slate-200 text-slate-700 font-bold flex items-center justify-center text-lg"
                    >
                        {{ (myEmployment?.first_name ?? "U").slice(0, 1) }}
                    </div>
                    <div>
                        <CardTitle class="text-base">
                            My Complete Employee Profile &amp; Self-Service
                            Vault
                        </CardTitle>
                        <CardDescription>
                            Name and Profile Photo update immediately. Contact, address, banking, and family changes require Global HR or Manager approval.
                        </CardDescription>
                    </div>
                </div>
                <div class="flex flex-wrap gap-1.5 text-xs">
                    <Button
                        size="sm"
                        :variant="
                            profileTab === 'personal' ? 'default' : 'outline'
                        "
                        @click="profileTab = 'personal'"
                        >Personal &amp; Address</Button
                    >
                    <Button
                        size="sm"
                        :variant="profileTab === 'bank' ? 'default' : 'outline'"
                        @click="profileTab = 'bank'"
                        >Bank Details ({{ bankAccounts.length }})</Button
                    >
                    <Button
                        size="sm"
                        :variant="
                            profileTab === 'documents' ? 'default' : 'outline'
                        "
                        @click="profileTab = 'documents'"
                        >My Documents</Button
                    >
                    <Button
                        size="sm"
                        :variant="
                            profileTab === 'family' ? 'default' : 'outline'
                        "
                        @click="profileTab = 'family'"
                        >Emergency &amp; Family</Button
                    >
                    <Button
                        size="sm"
                        :variant="
                            profileTab === 'security' ? 'default' : 'outline'
                        "
                        @click="profileTab = 'security'"
                        >Photo &amp; Password</Button
                    >
                </div>
            </div>
        </CardHeader>

        <CardContent class="text-xs space-y-5">
            <!-- 1. NAME (IMMEDIATE) + PERSONAL DETAILS & ADDRESSES (APPROVAL REQUIRED) -->
            <div v-if="profileTab === 'personal'" class="space-y-5">
                <!-- Immediate Name Update Form (No Approval Required) -->
                <form
                    class="rounded-lg border border-emerald-200 bg-emerald-50/40 p-3.5 space-y-3"
                    @submit.prevent="
                        nameForm.post('/ess/profile', { preserveScroll: true })
                    "
                >
                    <div class="flex flex-wrap items-center justify-between gap-2">
                        <p class="font-semibold text-slate-900">
                            My Name (Updates Immediately — No Approval Required)
                        </p>
                        <Badge variant="outline" class="bg-white text-emerald-700 border-emerald-300">
                            Direct Update
                        </Badge>
                    </div>
                    <div class="grid grid-cols-1 sm:grid-cols-2 md:grid-cols-4 gap-2.5">
                        <div>
                            <Label>First Name *</Label>
                            <Input
                                v-model="nameForm.first_name"
                                class="mt-1 bg-white"
                                required
                            />
                        </div>
                        <div>
                            <Label>Middle Name</Label>
                            <Input
                                v-model="nameForm.middle_name"
                                placeholder="Optional"
                                class="mt-1 bg-white"
                            />
                        </div>
                        <div>
                            <Label>Last Name</Label>
                            <Input
                                v-model="nameForm.last_name"
                                placeholder="Optional"
                                class="mt-1 bg-white"
                            />
                        </div>
                        <div>
                            <Label>Preferred Display Name</Label>
                            <Input
                                v-model="nameForm.preferred_name"
                                placeholder="Optional"
                                class="mt-1 bg-white"
                            />
                        </div>
                    </div>
                    <Button
                        type="submit"
                        size="sm"
                        :disabled="nameForm.processing || !myEmployment"
                    >
                        Save Name Immediately
                    </Button>
                </form>

                <!-- Approval-Governed Personal Details, Contacts & Addresses -->
                <form
                    class="space-y-4 rounded-lg border p-3.5"
                    @submit.prevent="
                        profileForm.post('/ess/profile', {
                            preserveScroll: true,
                        })
                    "
                >
                    <div class="flex flex-wrap items-center justify-between gap-2">
                        <p class="font-semibold text-slate-900">
                            Personal Bio, Contact &amp; Addresses
                        </p>
                        <Badge variant="secondary">
                            Requires Global HR / Manager Approval
                        </Badge>
                    </div>

                    <div class="grid grid-cols-1 md:grid-cols-4 gap-3">
                        <div>
                            <Label>Marital Status</Label>
                            <select
                                v-model="profileForm.marital_status"
                                class="mt-1 w-full rounded-md border border-slate-300 px-2.5 py-2 bg-white"
                            >
                                <option value="">Select</option>
                                <option value="single">Single</option>
                                <option value="married">Married</option>
                                <option value="divorced">Divorced</option>
                                <option value="widowed">Widowed</option>
                            </select>
                        </div>
                        <div>
                            <Label>Blood Group</Label>
                            <select
                                v-model="profileForm.blood_group"
                                class="mt-1 w-full rounded-md border border-slate-300 px-2.5 py-2 bg-white"
                            >
                                <option value="">Select</option>
                                <option
                                    v-for="bg in [
                                        'A+',
                                        'A-',
                                        'B+',
                                        'B-',
                                        'O+',
                                        'O-',
                                        'AB+',
                                        'AB-',
                                    ]"
                                    :key="bg"
                                    :value="bg"
                                >
                                    {{ bg }}
                                </option>
                            </select>
                        </div>
                        <div>
                            <Label>Personal Email</Label>
                            <Input
                                v-model="profileForm.personal_email"
                                type="email"
                                placeholder="you@gmail.com"
                                class="mt-1"
                            />
                        </div>
                        <div>
                            <Label>Personal Mobile</Label>
                            <Input
                                v-model="profileForm.phone"
                                placeholder="+88017..."
                                class="mt-1"
                            />
                        </div>
                    </div>

                    <div
                        class="grid grid-cols-1 lg:grid-cols-2 gap-4 pt-2 border-t"
                    >
                        <div class="space-y-2">
                            <p class="font-semibold text-slate-800">
                                Present Address
                            </p>
                            <div class="grid grid-cols-1 sm:grid-cols-3 gap-2">
                                <select
                                    v-model="profileForm.present_country_id"
                                    class="rounded-md border border-slate-300 px-2 py-2 bg-white"
                                >
                                    <option
                                        v-for="c in countries"
                                        :key="c.id"
                                        :value="c.id"
                                    >
                                        {{ c.name }}
                                    </option>
                                </select>
                                <Input
                                    v-model="profileForm.present_city"
                                    placeholder="City / Area"
                                />
                                <Input
                                    v-model="profileForm.present_postal_code"
                                    placeholder="Postal Code"
                                />
                            </div>
                            <Input
                                v-model="profileForm.present_address"
                                placeholder="Street Address / Apartment"
                            />
                        </div>

                        <div class="space-y-2">
                            <p class="font-semibold text-slate-800">
                                Permanent Address
                            </p>
                            <div class="grid grid-cols-1 sm:grid-cols-3 gap-2">
                                <select
                                    v-model="profileForm.permanent_country_id"
                                    class="rounded-md border border-slate-300 px-2 py-2 bg-white"
                                >
                                    <option
                                        v-for="c in countries"
                                        :key="c.id"
                                        :value="c.id"
                                    >
                                        {{ c.name }}
                                    </option>
                                </select>
                                <Input
                                    v-model="profileForm.permanent_city"
                                    placeholder="City / Area"
                                />
                                <Input
                                    v-model="profileForm.permanent_postal_code"
                                    placeholder="Postal Code"
                                />
                            </div>
                            <Input
                                v-model="profileForm.permanent_address"
                                placeholder="Permanent Street Address"
                            />
                        </div>
                    </div>

                    <Button
                        type="submit"
                        :disabled="profileForm.processing || !myEmployment"
                    >
                        Submit Contact &amp; Address Update for Approval
                    </Button>
                </form>
            </div>

            <!-- 2. BANK DETAILS (APPROVAL REQUIRED) -->
            <div
                v-else-if="profileTab === 'bank'"
                class="grid grid-cols-1 lg:grid-cols-2 gap-6"
            >
                <form class="space-y-3" @submit.prevent="submitBankForm">
                    <div class="flex items-center justify-between">
                        <p class="font-semibold text-slate-800">
                            {{
                                editingBankId !== null
                                    ? "Request Bank Account Update"
                                    : "Request New Primary Payroll Bank Account"
                            }}
                        </p>
                        <button
                            v-if="editingBankId !== null"
                            type="button"
                            class="text-slate-600 underline"
                            @click="cancelEditBank"
                        >
                            Cancel Edit
                        </button>
                    </div>
                    <div class="grid grid-cols-2 gap-2.5">
                        <div>
                            <Label>Account Holder Name *</Label>
                            <Input
                                v-model="bankForm.account_holder_name"
                                required
                                class="mt-1"
                            />
                        </div>
                        <div>
                            <Label>Bank Name *</Label>
                            <Input
                                v-model="bankForm.bank_name"
                                placeholder="e.g. BRAC Bank / Chase"
                                required
                                class="mt-1"
                            />
                        </div>
                        <div>
                            <Label
                                >Account Number / IBAN
                                {{
                                    editingBankId !== null
                                        ? "(Leave blank to keep existing)"
                                        : "*"
                                }}</Label
                            >
                            <Input
                                v-model="bankForm.account_number"
                                :required="editingBankId === null"
                                :placeholder="
                                    editingBankId !== null
                                        ? '•••••••• (unchanged if blank)'
                                        : ''
                                "
                                class="mt-1"
                            />
                        </div>
                        <div>
                            <Label>SWIFT / BIC Code</Label>
                            <Input v-model="bankForm.swift_bic" class="mt-1" />
                        </div>
                        <div>
                            <Label>Routing / Sort Code</Label>
                            <Input
                                v-model="bankForm.routing_code"
                                class="mt-1"
                            />
                        </div>
                        <div>
                            <Label>Bank Branch Address</Label>
                            <Input
                                v-model="bankForm.branch_address"
                                class="mt-1"
                            />
                        </div>
                    </div>
                    <div class="flex items-center gap-2">
                        <Button
                            type="submit"
                            :disabled="bankForm.processing || !myEmployment"
                        >
                            {{
                                editingBankId !== null
                                    ? "Submit Bank Update for Approval"
                                    : "Submit New Bank Account for Approval"
                            }}
                        </Button>
                    </div>
                </form>

                <div class="space-y-2">
                    <p class="font-semibold text-slate-800">
                        Registered Bank Accounts
                    </p>
                    <div
                        v-for="b in bankAccounts"
                        :key="b.id"
                        class="p-3 rounded border flex flex-col sm:flex-row sm:items-center justify-between gap-2"
                        :class="
                            editingBankId === b.id
                                ? 'bg-amber-50/70 border-amber-300'
                                : 'bg-slate-50'
                        "
                    >
                        <div>
                            <p class="font-bold text-slate-900">
                                {{ b.bank_name }} ·
                                <span class="font-mono">{{
                                    b.masked_account_number
                                }}</span>
                            </p>
                            <p class="text-slate-500">
                                {{ b.account_holder_name }}
                                {{
                                    b.swift_bic ? `· SWIFT: ${b.swift_bic}` : ""
                                }}
                            </p>
                        </div>
                        <div class="flex flex-wrap items-center gap-1.5">
                            <Badge v-if="b.is_primary">Primary</Badge>
                            <Badge variant="outline">{{
                                b.verification_status
                            }}</Badge>
                            <Button
                                v-if="!b.is_primary"
                                type="button"
                                size="sm"
                                variant="outline"
                                class="h-7 px-2 text-[11px]"
                                @click="
                                    router.post(
                                        `/ess/profile/bank/${b.id}/primary`,
                                        {},
                                        { preserveScroll: true },
                                    )
                                "
                            >
                                Set Primary
                            </Button>
                            <Button
                                type="button"
                                size="sm"
                                variant="outline"
                                class="h-7 px-2 text-[11px]"
                                @click="startEditBank(b)"
                            >
                                Edit
                            </Button>
                            <Button
                                type="button"
                                size="sm"
                                variant="ghost"
                                class="h-7 px-2 text-[11px] text-rose-700 hover:bg-rose-50"
                                @click="removeBankAccount(b)"
                            >
                                Remove
                            </Button>
                        </div>
                    </div>
                    <p v-if="bankAccounts.length === 0" class="text-slate-500">
                        No bank account added yet.
                    </p>
                </div>
            </div>

            <!-- 3. PERSONAL DOCUMENTS -->
            <div v-else-if="profileTab === 'documents'" class="space-y-3">
                <form
                    class="grid grid-cols-1 md:grid-cols-4 gap-2.5 items-end"
                    @submit.prevent="
                        docForm.post('/ess/profile/documents', {
                            forceFormData: true,
                            onSuccess: () =>
                                docForm.reset('title', 'expiry_date', 'file'),
                        })
                    "
                >
                    <div>
                        <Label>Document Category *</Label>
                        <select
                            v-model="docForm.document_type_id"
                            class="mt-1 w-full rounded-md border border-slate-300 px-2.5 py-2 bg-white"
                            required
                        >
                            <option
                                v-for="dt in documentTypes"
                                :key="dt.id"
                                :value="dt.id"
                            >
                                {{ dt.name }}
                            </option>
                        </select>
                    </div>
                    <div>
                        <Label>Document Title *</Label>
                        <Input
                            v-model="docForm.title"
                            placeholder="e.g. Passport / NID"
                            required
                            class="mt-1"
                        />
                    </div>
                    <div>
                        <Label>Expiry Date (Optional)</Label>
                        <Input
                            v-model="docForm.expiry_date"
                            type="date"
                            class="mt-1"
                        />
                    </div>
                    <div class="space-y-2">
                        <FileDropzone
                            v-model="docForm.file"
                            accept=".pdf,.jpg,.jpeg,.png,.doc,.docx"
                            compact
                            label="Attach File *"
                            required
                        />
                        <Button
                            type="submit"
                            class="w-full"
                            :disabled="
                                docForm.processing ||
                                !docForm.file ||
                                !myEmployment
                            "
                            >Upload Document</Button
                        >
                    </div>
                </form>
            </div>

            <!-- 4. EMERGENCY CONTACTS & DEPENDENTS (APPROVAL REQUIRED) -->
            <div
                v-else-if="profileTab === 'family'"
                class="grid grid-cols-1 lg:grid-cols-2 gap-6"
            >
                <form
                    class="space-y-2.5"
                    @submit.prevent="
                        familyForm.post('/ess/profile/family', {
                            onSuccess: () =>
                                familyForm.reset(
                                    'name',
                                    'phone',
                                    'date_of_birth',
                                ),
                        })
                    "
                >
                    <p class="font-semibold text-slate-800">
                        Request Emergency Contact or Dependent Addition
                    </p>
                    <div class="grid grid-cols-2 gap-2">
                        <select
                            v-model="familyForm.type"
                            class="rounded-md border border-slate-300 px-2.5 py-2 bg-white"
                        >
                            <option value="emergency">Emergency Contact</option>
                            <option value="dependent">
                                Dependent / Beneficiary
                            </option>
                        </select>
                        <select
                            v-model="familyForm.relationship_id"
                            class="rounded-md border border-slate-300 px-2.5 py-2 bg-white"
                        >
                            <option
                                v-for="r in relationships"
                                :key="r.id"
                                :value="r.id"
                            >
                                {{ r.name }}
                            </option>
                        </select>
                        <Input
                            v-model="familyForm.name"
                            placeholder="Full Name *"
                            required
                        />
                        <Input
                            v-if="familyForm.type === 'emergency'"
                            v-model="familyForm.phone"
                            placeholder="Phone Number *"
                            required
                        />
                        <Input
                            v-else
                            v-model="familyForm.date_of_birth"
                            type="date"
                        />
                    </div>
                    <Button
                        type="submit"
                        :disabled="familyForm.processing || !myEmployment"
                        >Submit for Approval</Button
                    >
                </form>

                <div class="space-y-2">
                    <p class="font-semibold text-slate-800">
                        Saved Emergency Contacts &amp; Dependents
                    </p>
                    <div
                        v-for="ec in emergencyContacts"
                        :key="`ec-${ec.id}`"
                        class="p-2.5 rounded border bg-slate-50 flex justify-between items-center"
                    >
                        <span
                            ><strong>Emergency:</strong> {{ ec.name }} ({{
                                ec.relationship_name
                            }}) · {{ ec.phone }}</span
                        >
                        <button
                            type="button"
                            class="text-red-600 underline"
                            @click="
                                router.delete(
                                    `/ess/profile/family/emergency/${ec.id}`,
                                )
                            "
                        >
                            Remove
                        </button>
                    </div>
                    <div
                        v-for="dep in dependents"
                        :key="`dep-${dep.id}`"
                        class="p-2.5 rounded border bg-slate-50 flex justify-between items-center"
                    >
                        <span
                            ><strong>Dependent:</strong> {{ dep.full_name }} ({{
                                dep.relationship_name
                            }})</span
                        >
                        <button
                            type="button"
                            class="text-red-600 underline"
                            @click="
                                router.delete(
                                    `/ess/profile/family/dependent/${dep.id}`,
                                )
                            "
                        >
                            Remove
                        </button>
                    </div>
                </div>
            </div>

            <!-- 5. PROFILE PHOTO (IMMEDIATE) & PASSWORD -->
            <div v-else class="grid grid-cols-1 lg:grid-cols-2 gap-6">
                <form
                    class="space-y-3"
                    @submit.prevent="
                        avatarForm.post('/ess/profile/avatar', {
                            forceFormData: true,
                            onSuccess: () => avatarForm.reset('avatar'),
                        })
                    "
                >
                    <div class="flex items-center justify-between">
                        <p class="font-semibold text-slate-800">
                            Upload Profile Photo / Avatar
                        </p>
                        <Badge variant="outline" class="text-emerald-700 border-emerald-300">
                            Direct Update
                        </Badge>
                    </div>
                    <FileDropzone
                        v-model="avatarForm.avatar"
                        accept=".jpg,.jpeg,.png,.webp"
                        compact
                        label="Choose Photo (JPG/PNG/WebP)"
                        required
                    />
                    <div class="flex flex-wrap items-center gap-2">
                        <Button
                            type="submit"
                            :disabled="avatarForm.processing || !avatarForm.avatar"
                            >Update Profile Photo</Button
                        >
                        <Button
                            v-if="avatarUrl"
                            type="button"
                            variant="outline"
                            class="text-red-600 border-red-200 hover:bg-red-50"
                            @click="removeMyAvatar"
                            >Remove Photo</Button
                        >
                    </div>
                </form>

                <form
                    class="space-y-2.5"
                    @submit.prevent="
                        passwordForm.post('/ess/profile/password', {
                            onSuccess: () => passwordForm.reset(),
                        })
                    "
                >
                    <p class="font-semibold text-slate-800">
                        Change Login Password
                    </p>
                    <Input
                        v-model="passwordForm.current_password"
                        type="password"
                        placeholder="Current Password *"
                        required
                    />
                    <Input
                        v-model="passwordForm.password"
                        type="password"
                        placeholder="New Password (min 6 chars) *"
                        required
                    />
                    <Input
                        v-model="passwordForm.password_confirmation"
                        type="password"
                        placeholder="Confirm New Password *"
                        required
                    />
                    <Button type="submit" :disabled="passwordForm.processing"
                        >Change Password</Button
                    >
                </form>
            </div>
        </CardContent>
    </Card>
</template>
