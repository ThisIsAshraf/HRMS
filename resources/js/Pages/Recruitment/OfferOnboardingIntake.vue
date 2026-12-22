<script setup lang="ts">
import { computed, ref } from "vue";
import { useForm, usePage } from "@inertiajs/vue3";
import OnboardingIntakeContactsReferencesFields, {
    type EmergencyContactDraft,
    type ReferenceDraft,
} from "@/components/Recruitment/OnboardingIntakeContactsReferencesFields.vue";
import { Button } from "@/components/ui/button";
import { Input } from "@/components/ui/input";
import { Label } from "@/components/ui/label";
import { Badge } from "@/components/ui/badge";

interface CustomFieldDef {
    key: string;
    label: string;
    type: "text" | "textarea" | "file";
    required?: boolean;
}

const props = defineProps<{
    intake: {
        uuid: string;
        intake_token: string;
        status: string;
        payload: Record<string, any>;
        hr_remarks?: string | null;
        revision_count: number;
    };
    offer: Record<string, string>;
    files: Array<{
        uuid: string;
        file_category: string;
        original_name: string;
        size_bytes: number;
    }>;
    policy: {
        enabled: boolean;
        max_upload_kb: number;
        require_checkbook: boolean;
        custom_fields: CustomFieldDef[];
        emergency_contacts_enabled?: boolean;
        emergency_contacts_required?: boolean;
        emergency_contacts_count?: number;
        require_ec_nid?: boolean;
        require_ec_photo?: boolean;
        references_enabled?: boolean;
        references_required?: boolean;
        references_count?: number;
        require_reference_contact?: boolean;
        family_relationships?: Array<{ id: number; code: string; name: string }>;
        family_identifier_types?: Array<{ code: string; name: string }>;
        reference_types?: Array<{ code: string; name: string }>;
    };
}>();

const page = usePage();
const clientError = ref<string | null>(null);

const isUnderReview = computed(
    () => props.intake.status === "submitted_for_review",
);
const isApproved = computed(() => props.intake.status === "approved");
const isLocked = computed(() => isUnderReview.value || isApproved.value);

const buildInitialEmergencyContacts = (): EmergencyContactDraft[] => {
    const targetCount = Math.max(
        1,
        Number(props.policy.emergency_contacts_count ?? 2),
    );
    const defaultRel =
        props.policy.family_relationships?.[0]?.name ?? "Spouse";
    const defaultIdType =
        props.policy.family_identifier_types?.[0]?.code ?? "nid";

    const existing = Array.isArray(props.intake.payload?.emergency_contacts)
        ? props.intake.payload.emergency_contacts.map((item: any) => ({
              full_name: String(item?.full_name ?? ""),
              relationship: String(item?.relationship || defaultRel),
              phone: String(item?.phone ?? ""),
              address: String(item?.address ?? ""),
              identifier_type: String(item?.identifier_type || defaultIdType),
              identifier_number: String(item?.identifier_number ?? ""),
          }))
        : [];

    while (existing.length < targetCount) {
        existing.push({
            full_name: "",
            relationship:
                existing.length === 0
                    ? defaultRel
                    : (props.policy.family_relationships?.[1]?.name ??
                      defaultRel),
            phone: "",
            address: "",
            identifier_type: defaultIdType,
            identifier_number: "",
        });
    }
    return existing;
};

const buildInitialReferences = (): ReferenceDraft[] => {
    const targetCount = Math.max(1, Number(props.policy.references_count ?? 2));
    const defaultType =
        props.policy.reference_types?.[0]?.code ?? "former_manager";

    const existing = Array.isArray(props.intake.payload?.references)
        ? props.intake.payload.references.map((item: any) => ({
              full_name: String(item?.full_name ?? ""),
              relationship_type: String(
                  item?.relationship_type || defaultType,
              ),
              company_organization: String(item?.company_organization ?? ""),
              job_title: String(item?.job_title ?? ""),
              email: String(item?.email ?? ""),
              phone: String(item?.phone ?? ""),
              known_duration: String(item?.known_duration ?? ""),
              notes: String(item?.notes ?? ""),
          }))
        : [];

    while (existing.length < targetCount) {
        existing.push({
            full_name: "",
            relationship_type:
                existing.length === 0
                    ? defaultType
                    : (props.policy.reference_types?.[1]?.code ?? defaultType),
            company_organization: "",
            job_title: "",
            email: "",
            phone: "",
            known_duration: "",
            notes: "",
        });
    }
    return existing;
};

const form = useForm({
    full_legal_name:
        props.intake.payload?.full_legal_name ||
        props.offer.candidate_name ||
        "",
    address:
        props.intake.payload?.address || props.offer.candidate_address || "",
    phone: props.intake.payload?.phone || props.offer.candidate_phone || "",
    personal_email:
        props.intake.payload?.personal_email ||
        props.offer.candidate_email ||
        "",
    id_type: String(props.intake.payload?.id_type || "nid"),
    id_number: props.intake.payload?.id_number || "",
    bank_name: props.intake.payload?.bank_name || "",
    account_holder_name:
        props.intake.payload?.account_holder_name ||
        props.offer.candidate_name ||
        "",
    account_number: props.intake.payload?.account_number || "",
    routing_swift: props.intake.payload?.routing_swift || "",
    custom_values: (props.intake.payload?.custom_values || {}) as Record<
        string,
        string
    >,
    emergency_contacts: buildInitialEmergencyContacts(),
    references: buildInitialReferences(),
    ec_photos: {} as Record<string, File>,
    photo: null as File | null,
    gov_id: null as File | null,
    checkbook_page: null as File | null,
});

const maxBytes = computed(() => (props.policy.max_upload_kb || 2048) * 1024);

const validateDocFile = (
    file: File | undefined,
    label: string,
): File | null => {
    clientError.value = null;
    if (!file) return null;
    const ext = (file.name.split(".").pop() || "").toLowerCase();
    const okType =
        ["application/pdf", "image/png"].includes(file.type) ||
        ["pdf", "png"].includes(ext);
    if (!okType) {
        clientError.value = `${label} must be a PDF or PNG file.`;
        return null;
    }
    if (file.size > maxBytes.value) {
        clientError.value = `${label} exceeds the ${props.policy.max_upload_kb || 2048} KB (2 MB) limit.`;
        return null;
    }
    return file;
};

const onPhotoChange = (e: Event): void => {
    const f = (e.target as HTMLInputElement).files?.[0];
    clientError.value = null;
    if (!f) return;
    if (f.size > maxBytes.value) {
        clientError.value = `Recent photo exceeds ${props.policy.max_upload_kb || 2048} KB.`;
        return;
    }
    form.photo = f;
};

const onGovIdChange = (e: Event): void => {
    form.gov_id = validateDocFile(
        (e.target as HTMLInputElement).files?.[0],
        "Government ID",
    );
};

const onCheckbookChange = (e: Event): void => {
    form.checkbook_page = validateDocFile(
        (e.target as HTMLInputElement).files?.[0],
        "Blank checkbook page",
    );
};

const submit = (): void => {
    if (isLocked.value || clientError.value) return;
    form.post(`/offer/intake/${props.intake.intake_token}`, {
        forceFormData: true,
        preserveScroll: true,
    });
};
</script>

<template>
    <div class="min-h-screen bg-slate-100 py-8 px-4">
        <div class="max-w-4xl mx-auto space-y-5">
            <div
                class="bg-white rounded-xl border p-5 flex flex-wrap items-center justify-between gap-3"
            >
                <div>
                    <p class="text-xs font-mono text-slate-500">
                        Offer Ref: {{ offer.offer_number }}
                    </p>
                    <h1 class="text-lg font-bold text-slate-900">
                        Pre-Employment Onboarding, Emergency Contacts,
                        References &amp; Banking Verification
                    </h1>
                </div>
                <Badge :variant="isApproved ? 'default' : 'secondary'">
                    {{ intake.status.replaceAll("_", " ") }}
                </Badge>
            </div>

            <div
                v-if="(page.props.flash as any)?.success"
                class="rounded-lg bg-emerald-50 border border-emerald-300 px-4 py-3 text-sm text-emerald-900"
            >
                {{ (page.props.flash as any).success }}
            </div>
            <div
                v-if="(page.props.flash as any)?.error || clientError"
                class="rounded-lg bg-red-50 border border-red-300 px-4 py-3 text-sm text-red-900"
            >
                {{ clientError || (page.props.flash as any)?.error }}
            </div>
            <div
                v-if="
                    intake.status === 'changes_requested' && intake.hr_remarks
                "
                class="rounded-lg bg-amber-50 border border-amber-300 px-4 py-3 text-sm text-amber-950"
            >
                <p class="font-semibold">HR / Admin Correction Remarks:</p>
                <p class="whitespace-pre-line mt-1">{{ intake.hr_remarks }}</p>
            </div>

            <!-- Editable Form (only when pending_candidate or changes_requested) -->
            <form
                v-if="!isLocked"
                class="bg-white rounded-xl border p-6 space-y-5"
                @submit.prevent="submit"
            >
                <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                    <div>
                        <Label>Full Legal Name (as per Govt ID) *</Label>
                        <Input
                            v-model="form.full_legal_name"
                            class="mt-1"
                            required
                        />
                    </div>
                    <div>
                        <Label>Phone Number *</Label>
                        <Input v-model="form.phone" class="mt-1" required />
                    </div>
                    <div>
                        <Label>Personal Email *</Label>
                        <Input
                            v-model="form.personal_email"
                            type="email"
                            class="mt-1"
                            required
                        />
                    </div>
                    <div>
                        <Label>Identification Type *</Label>
                        <select
                            v-model="form.id_type"
                            class="mt-1 w-full h-9 rounded-md border px-3 text-sm bg-white"
                        >
                            <option value="nid">National ID (NID)</option>
                            <option value="birth_certificate">
                                Birth Certificate
                            </option>
                            <option value="passport">Passport</option>
                        </select>
                    </div>
                    <div class="md:col-span-2">
                        <Label
                            >NID / Birth Certificate / Passport Number *</Label
                        >
                        <Input v-model="form.id_number" class="mt-1" required />
                    </div>
                    <div class="md:col-span-2">
                        <Label>Residential Address *</Label>
                        <textarea
                            v-model="form.address"
                            rows="2"
                            class="mt-1 w-full rounded-md border p-2.5 text-sm"
                            required
                        />
                    </div>
                </div>

                <!-- 2 Emergency Contacts + 2 Employee References -->
                <OnboardingIntakeContactsReferencesFields
                    mode="edit"
                    :emergency-contacts="form.emergency_contacts"
                    :references="form.references"
                    :ec-photos="form.ec_photos"
                    :existing-files="files"
                    :policy="policy"
                    @client-error="(msg) => (clientError = msg)"
                />

                <div class="border-t pt-4 space-y-3">
                    <h2 class="text-sm font-bold text-slate-900">
                        Salary Banking Details
                    </h2>
                    <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                        <div>
                            <Label>Bank Name *</Label>
                            <Input
                                v-model="form.bank_name"
                                class="mt-1"
                                required
                            />
                        </div>
                        <div>
                            <Label>Account Holder Name *</Label>
                            <Input
                                v-model="form.account_holder_name"
                                class="mt-1"
                                required
                            />
                        </div>
                        <div>
                            <Label>Account Number *</Label>
                            <Input
                                v-model="form.account_number"
                                class="mt-1"
                                required
                            />
                        </div>
                        <div>
                            <Label>Routing / SWIFT / BIC</Label>
                            <Input v-model="form.routing_swift" class="mt-1" />
                        </div>
                    </div>
                </div>

                <div class="border-t pt-4 space-y-3">
                    <h2 class="text-sm font-bold text-slate-900">
                        Required Uploads (Max
                        {{ policy.max_upload_kb || 2048 }} KB / 2 MB)
                    </h2>
                    <div class="grid grid-cols-1 md:grid-cols-3 gap-4 text-xs">
                        <div>
                            <Label>Recent Photo (JPG/PNG/WEBP) *</Label>
                            <input
                                type="file"
                                accept="image/jpeg,image/png,image/webp"
                                class="mt-1 block w-full"
                                @change="onPhotoChange"
                            />
                        </div>
                        <div>
                            <Label
                                >NID / Birth Cert / Passport (PDF/PNG) *</Label
                            >
                            <input
                                type="file"
                                accept="application/pdf,image/png"
                                class="mt-1 block w-full"
                                @change="onGovIdChange"
                            />
                        </div>
                        <div>
                            <Label
                                >Blank Checkbook Page Copy (PDF/PNG)
                                {{ policy.require_checkbook ? "*" : "" }}</Label
                            >
                            <input
                                type="file"
                                accept="application/pdf,image/png"
                                class="mt-1 block w-full"
                                @change="onCheckbookChange"
                            />
                        </div>
                    </div>
                    <ul
                        v-if="files.length"
                        class="text-xs text-slate-600 list-disc pl-5"
                    >
                        <li v-for="f in files" :key="f.uuid">
                            {{ f.file_category }}: {{ f.original_name }} ({{
                                Math.ceil(f.size_bytes / 1024)
                            }}
                            KB)
                        </li>
                    </ul>
                </div>

                <div
                    v-if="policy.custom_fields?.length"
                    class="border-t pt-4 space-y-3"
                >
                    <h2 class="text-sm font-bold text-slate-900">
                        Additional Admin-Configured Fields
                    </h2>
                    <div v-for="cf in policy.custom_fields" :key="cf.key">
                        <Label
                            >{{ cf.label }} {{ cf.required ? "*" : "" }}</Label
                        >
                        <textarea
                            v-if="cf.type === 'textarea'"
                            v-model="form.custom_values[cf.key]"
                            rows="2"
                            class="mt-1 w-full rounded-md border p-2 text-sm"
                            :required="cf.required"
                        />
                        <Input
                            v-else
                            v-model="form.custom_values[cf.key]"
                            class="mt-1"
                            :required="cf.required"
                        />
                    </div>
                </div>

                <Button
                    type="submit"
                    class="w-full"
                    :disabled="form.processing || Boolean(clientError)"
                >
                    Submit Onboarding Information for HR Review
                </Button>
            </form>

            <!-- Locked Under HR Review View -->
            <div
                v-else-if="isUnderReview"
                class="bg-white rounded-xl border p-6 space-y-4 text-sm text-slate-700"
            >
                <div
                    class="rounded-lg bg-sky-50 border border-sky-200 px-4 py-3 text-sky-950"
                >
                    <p class="font-semibold">
                        Submission Locked — Pending HR Review
                    </p>
                    <p class="mt-1 text-xs">
                        Your onboarding details, emergency contacts, references,
                        and uploaded documents have been received and locked for
                        HR verification. If any corrections are needed, HR will
                        reopen this link and notify you by email.
                    </p>
                </div>

                <div class="grid grid-cols-1 md:grid-cols-2 gap-3 text-xs">
                    <div>
                        <span class="text-slate-500">Full Legal Name:</span>
                        <p class="font-medium text-slate-900">
                            {{ form.full_legal_name }}
                        </p>
                    </div>
                    <div>
                        <span class="text-slate-500">Phone:</span>
                        <p class="font-medium text-slate-900">
                            {{ form.phone }}
                        </p>
                    </div>
                    <div>
                        <span class="text-slate-500">Personal Email:</span>
                        <p class="font-medium text-slate-900">
                            {{ form.personal_email }}
                        </p>
                    </div>
                    <div>
                        <span class="text-slate-500">Identification:</span>
                        <p class="font-medium text-slate-900 uppercase">
                            {{ form.id_type }} · {{ form.id_number }}
                        </p>
                    </div>
                    <div>
                        <span class="text-slate-500">Bank:</span>
                        <p class="font-medium text-slate-900">
                            {{ form.bank_name }} ({{ form.account_holder_name }})
                        </p>
                    </div>
                    <div>
                        <span class="text-slate-500">Address:</span>
                        <p class="font-medium text-slate-900">
                            {{ form.address }}
                        </p>
                    </div>
                </div>

                <OnboardingIntakeContactsReferencesFields
                    mode="readonly"
                    :emergency-contacts="form.emergency_contacts"
                    :references="form.references"
                    :ec-photos="form.ec_photos"
                    :existing-files="files"
                    :policy="policy"
                />

                <div v-if="files.length" class="border-t pt-3">
                    <p class="text-xs font-semibold text-slate-900 mb-1">
                        Uploaded Documents ({{ files.length }})
                    </p>
                    <ul class="text-xs text-slate-600 list-disc pl-5">
                        <li v-for="f in files" :key="f.uuid">
                            {{ f.file_category }}: {{ f.original_name }} ({{
                                Math.ceil(f.size_bytes / 1024)
                            }}
                            KB)
                        </li>
                    </ul>
                </div>
            </div>

            <!-- Approved View -->
            <div
                v-else
                class="bg-emerald-50 border border-emerald-300 rounded-xl p-5 text-sm text-emerald-950"
            >
                Your onboarding details, emergency contacts, references, and
                documents have been approved and committed to the HRMS employee
                directory.
            </div>
        </div>
    </div>
</template>
