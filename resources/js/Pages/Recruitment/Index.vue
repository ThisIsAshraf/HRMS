<script setup lang="ts">
import { computed, ref } from "vue";
import { Link, router, useForm } from "@inertiajs/vue3";
import AppLayout from "@/Layouts/AppLayout.vue";
import ModuleSectionSwitcher from "@/components/ModuleSectionSwitcher.vue";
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

interface Paginated<T> {
    data: T[];
    current_page: number;
    last_page: number;
    total: number;
    links: Array<{ url: string | null; label: string; active: boolean }>;
}

const props = defineProps<{
    legalEntities: Array<{ id: number; code: string; legal_name: string }>;
    branches: Array<{ id: number; legal_entity_id: number; name: string }>;
    departments: Array<{ id: number; legal_entity_id: number; name: string }>;
    jobPositions: Array<{ id: number; legal_entity_id: number; title: string }>;
    openings: Paginated<{
        id: number;
        title: string;
        requisition_code: string;
        legal_entity_code: string;
        status: string;
    }>;
    applications: Paginated<{
        id: number;
        uuid: string;
        first_name: string;
        last_name: string | null;
        primary_email: string;
        opening_title: string;
        stage_code: string;
        stage_name: string;
    }>;
    interviews: Array<{
        id: number;
        first_name: string;
        last_name: string | null;
        opening_title: string;
        round_name: string;
        interview_mode: string;
        scheduled_start_utc: string;
        status: string;
    }>;
    offers: Array<{
        id: number;
        uuid: string;
        first_name: string;
        last_name: string | null;
        opening_title: string;
        offered_gross_salary: string;
        currency_code: string;
        proposed_joining_date: string;
        status: string;
    }>;
    offerLetters?: Paginated<{
        id: number;
        uuid: string;
        new_values: string;
        occurred_at: string;
    }>;
    employments: Array<{
        id: number;
        employee_number: string;
        first_name: string;
        last_name: string | null;
    }>;
    candidates: Array<{
        id: number;
        first_name: string;
        last_name: string | null;
        primary_email: string;
        cv_filename: string | null;
    }>;
    equipmentAssignments: Array<{
        id: number;
        employee_number: string;
        first_name: string;
        item_type: string;
        asset_tag_or_identifier: string;
        status: string;
    }>;
    resignations: Array<{
        id: number;
        uuid: string;
        employee_number: string;
        first_name: string;
        proposed_last_working_date: string;
        reason: string;
        status: string;
    }>;
    offboardings: Array<{
        id: number;
        uuid: string;
        employee_number: string;
        first_name: string;
        status: string;
    }>;
    onboardingTasks: Array<{
        id: number;
        task_title: string;
        employee_number: string;
        first_name: string;
        status: string;
        due_date: string | null;
    }>;
    exitClearances: Array<{
        id: number;
        offboarding_uuid: string;
        department_or_area: string;
        clearance_item: string;
        employee_number: string;
        first_name: string;
        status: string;
    }>;
    finalSettlements: Array<{
        id: number;
        employee_number: string;
        first_name: string;
        net_settlement_amount: string;
        currency_code: string;
        status: string;
    }>;
}>();

const activeSection = ref("interviews_offers");

const sections = computed(() => [
    {
        key: "openings",
        label: "Job Requisitions & Openings",
        count: props.openings.total,
    },
    {
        key: "candidates",
        label: "Candidate Pipeline & CV Vault",
        count: props.applications.total,
    },
    {
        key: "interviews_offers",
        label: "Offer Letters (4-Page PDF + E-Sign), Interviews & Offers",
        count:
            (props.offerLetters?.total ?? 0) +
            props.interviews.length +
            props.offers.length,
    },
    {
        key: "onboarding",
        label: "Onboarding Checklists & IT Assets",
        count: props.onboardingTasks.length + props.equipmentAssignments.length,
    },
    {
        key: "separation",
        label: "Resignations, Terminations & Settlements",
        count: props.resignations.length + props.offboardings.length,
    },
]);

const openingForm = useForm({
    legal_entity_id: props.legalEntities[0]?.id ?? "",
    branch_id: props.branches[0]?.id ?? "",
    department_id: props.departments[0]?.id ?? "",
    job_position_id: props.jobPositions[0]?.id ?? "",
    requisition_code: "REQ-2026-01",
    title: "",
    headcount_requested: 1,
    description:
        "Enterprise HRMS & multi-country payroll platform engineering.",
});

const appForm = useForm({
    job_opening_id: props.openings.data[0]?.id ?? "",
    first_name: "",
    last_name: "",
    primary_email: "",
    source: "LinkedIn",
});

const interviewForm = useForm({
    application_id: props.applications.data[0]?.id ?? "",
    round_name: "Technical Architecture Round",
    interview_mode: "video",
    scheduled_start_utc: "2026-12-20 10:00:00",
    scheduled_end_utc: "2026-12-20 11:00:00",
    timezone: "UTC",
    meeting_link_or_location: "https://meet.noorstaffing.com/panel-1",
});

const offerForm = useForm({
    application_id: props.applications.data[0]?.id ?? "",
    offered_gross_salary: 95000,
    proposed_joining_date: "2027-01-01",
    offer_expiry_date: "2026-12-25",
});

const offerDocForm = useForm<{
    candidate_name: string;
    candidate_address: string;
    candidate_email: string;
    candidate_phone: string;
    position: string;
    start_date: string;
    reporting_to: string;
    monthly_rate: string;
    offer_date: string;
    cc_emails: string;
    bcc_emails: string;
    send_email_immediately: boolean;
    extra_attachments: File[];
}>({
    candidate_name: "",
    candidate_address: "",
    candidate_email: "",
    candidate_phone: "",
    position: "Credentialer",
    start_date: "Monday, November 10, 2025 at 9:00 am EST (New York)",
    reporting_to: "Project Lead, Min Filban and Yeiner Atehortua",
    monthly_rate: "USD 350/month",
    offer_date: new Date().toISOString().slice(0, 10),
    cc_emails: "",
    bcc_emails: "",
    send_email_immediately: false,
    extra_attachments: [],
});

const handleCreateExtraFiles = (e: Event): void => {
    const files = (e.target as HTMLInputElement).files;
    offerDocForm.extra_attachments = files ? Array.from(files) : [];
};

const prefillFromCandidate = (candId: string): void => {
    const found = props.candidates.find((c) => String(c.id) === candId);
    if (!found) return;
    offerDocForm.candidate_name =
        `${found.first_name} ${found.last_name ?? ""}`.trim();
    offerDocForm.candidate_email = found.primary_email;
};

interface OfferDocSnapshot {
    uuid: string;
    sign_token?: string;
    offer_number: string;
    candidate_name: string;
    candidate_email: string;
    position: string;
    start_date: string;
    monthly_rate: string;
    offer_date: string;
    signed_status?: string;
    signed_at?: string;
    cc_emails?: string;
    bcc_emails?: string;
}

const parseOfferDoc = (raw: string): OfferDocSnapshot | null => {
    try {
        return JSON.parse(raw) as OfferDocSnapshot;
    } catch {
        return null;
    }
};

const copiedSignUuid = ref<string>("");
const copySignLink = async (snap: OfferDocSnapshot): Promise<void> => {
    const token = snap.sign_token || snap.uuid;
    const url = `${window.location.origin}/offer/sign/${token}`;
    await navigator.clipboard?.writeText(url);
    copiedSignUuid.value = snap.uuid;
    setTimeout(() => {
        copiedSignUuid.value = "";
    }, 2500);
};

const emailModalSnap = ref<OfferDocSnapshot | null>(null);
const emailDispatchForm = useForm<{
    to_email: string;
    cc_emails: string;
    bcc_emails: string;
    subject: string;
    body: string;
    extra_attachments: File[];
}>({
    to_email: "",
    cc_emails: "",
    bcc_emails: "",
    subject: "",
    body: "",
    extra_attachments: [],
});

const openEmailDrawer = (snap: OfferDocSnapshot): void => {
    emailModalSnap.value = snap;
    emailDispatchForm.to_email = snap.candidate_email;
    emailDispatchForm.cc_emails = snap.cc_emails || "";
    emailDispatchForm.bcc_emails = snap.bcc_emails || "";
    emailDispatchForm.subject = "";
    emailDispatchForm.body = "";
    emailDispatchForm.extra_attachments = [];
};

const handleDispatchExtraFiles = (e: Event): void => {
    const files = (e.target as HTMLInputElement).files;
    emailDispatchForm.extra_attachments = files ? Array.from(files) : [];
};

const submitEmailDrawer = (): void => {
    if (!emailModalSnap.value) return;
    emailDispatchForm.post(
        `/recruitment/offer-letters/${emailModalSnap.value.uuid}/email`,
        {
            forceFormData: true,
            onSuccess: () => {
                emailModalSnap.value = null;
            },
        },
    );
};

const equipForm = useForm({
    employment_id: props.employments[0]?.id ?? "",
    item_type: "laptop",
    asset_tag_or_identifier: "MBP-2026-001",
    assigned_date: new Date().toISOString().slice(0, 10),
});

const resignForm = useForm({
    employment_id: props.employments[0]?.id ?? "",
    resignation_date: new Date().toISOString().slice(0, 10),
    proposed_last_working_date: "2027-01-31",
    reason: "",
});

const terminationForm = useForm({
    employment_id: props.employments[0]?.id ?? "",
    last_working_date: new Date().toISOString().slice(0, 10),
    remarks: "End of contract / separation processed by HR",
});

const settlementForm = useForm({
    offboarding_uuid: props.offboardings[0]?.uuid ?? "",
    unpaid_salary_amount: 4500,
    leave_encashment_amount: 1200,
    severance_or_gratuity_amount: 3000,
    deductions_amount: 250,
});

const uploadCv = (candidateId: number, e: Event): void => {
    const file = (e.target as HTMLInputElement).files?.[0];
    if (!file) return;
    router.post(
        `/recruitment/candidates/${candidateId}/cv`,
        { cv: file },
        { forceFormData: true },
    );
};

const hireOffer = (offerUuid: string): void => {
    const branchId = props.branches[0]?.id;
    if (!branchId) return;
    router.post(`/recruitment/offers/${offerUuid}/hire`, {
        employee_number: `EMP-${Math.floor(1000 + Math.random() * 9000)}`,
        branch_id: branchId,
    });
};
</script>

<template>
    <AppLayout>
        <div class="space-y-5">
            <div
                class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-2"
            >
                <div>
                    <h1
                        class="text-2xl font-bold tracking-tight text-slate-900"
                    >
                        Recruitment, Onboarding & Employee Separation
                    </h1>
                    <p class="text-sm text-slate-500">
                        Generate 4-page Offer Letters with live candidate
                        E-Signature links, CC/BCC & attachments, and manage ATS
                        pipelines.
                    </p>
                </div>
                <Link href="/administration/settings?tab=forms">
                    <Button size="sm" variant="outline"
                        >Customize 4-Page Offer Letter Template</Button
                    >
                </Link>
            </div>

            <ModuleSectionSwitcher
                v-model="activeSection"
                title="Select Recruitment / Lifecycle Module"
                :sections="sections"
            />

            <!-- 1. JOB REQUISITIONS & OPENINGS -->
            <Card v-if="activeSection === 'openings'">
                <CardHeader>
                    <CardTitle class="text-base"
                        >Job Requisitions & Active Openings ({{
                            openings.total
                        }})</CardTitle
                    >
                    <CardDescription
                        >Page {{ openings.current_page }} of
                        {{ openings.last_page }}</CardDescription
                    >
                </CardHeader>
                <CardContent class="space-y-4">
                    <form
                        class="grid grid-cols-1 md:grid-cols-5 gap-2 text-xs border-b pb-4"
                        @submit.prevent="
                            openingForm.post('/recruitment/openings', {
                                onSuccess: () => openingForm.reset('title'),
                            })
                        "
                    >
                        <select
                            v-model="openingForm.legal_entity_id"
                            class="rounded-md border border-slate-300 px-2 py-2"
                        >
                            <option
                                v-for="le in legalEntities"
                                :key="le.id"
                                :value="le.id"
                            >
                                {{ le.code }} - {{ le.legal_name }}
                            </option>
                        </select>
                        <select
                            v-model="openingForm.department_id"
                            class="rounded-md border border-slate-300 px-2 py-2"
                        >
                            <option
                                v-for="d in departments"
                                :key="d.id"
                                :value="d.id"
                            >
                                {{ d.name }}
                            </option>
                        </select>
                        <select
                            v-model="openingForm.job_position_id"
                            class="rounded-md border border-slate-300 px-2 py-2"
                        >
                            <option
                                v-for="p in jobPositions"
                                :key="p.id"
                                :value="p.id"
                            >
                                {{ p.title }}
                            </option>
                        </select>
                        <Input
                            v-model="openingForm.title"
                            placeholder="Job Opening Title"
                            required
                        />
                        <Button type="submit">Publish Opening</Button>
                    </form>

                    <div class="overflow-x-auto">
                        <table class="w-full text-left text-xs">
                            <thead class="border-b bg-slate-50 text-slate-600">
                                <tr>
                                    <th class="p-2.5">Requisition</th>
                                    <th class="p-2.5">Job Title</th>
                                    <th class="p-2.5">Entity</th>
                                    <th class="p-2.5">Status</th>
                                    <th class="p-2.5 text-right">Actions</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y">
                                <tr v-for="o in openings.data" :key="o.id">
                                    <td class="p-2.5 font-mono font-semibold">
                                        {{ o.requisition_code }}
                                    </td>
                                    <td class="p-2.5">{{ o.title }}</td>
                                    <td class="p-2.5">
                                        <Badge variant="outline">{{
                                            o.legal_entity_code
                                        }}</Badge>
                                    </td>
                                    <td class="p-2.5">
                                        <Badge>{{ o.status }}</Badge>
                                    </td>
                                    <td class="p-2.5 text-right">
                                        <button
                                            type="button"
                                            class="text-red-600 font-medium underline"
                                            @click="
                                                router.delete(
                                                    `/recruitment/openings/${o.id}`,
                                                )
                                            "
                                        >
                                            Delete
                                        </button>
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                    </div>

                    <div
                        v-if="openings.last_page > 1"
                        class="flex flex-wrap gap-1 pt-2 text-xs"
                    >
                        <template v-for="(lnk, i) in openings.links" :key="i">
                            <Link
                                v-if="lnk.url"
                                :href="lnk.url"
                                class="px-2.5 py-1 rounded border"
                                :class="
                                    lnk.active
                                        ? 'bg-slate-900 text-white'
                                        : 'bg-white'
                                "
                                v-html="lnk.label"
                            />
                        </template>
                    </div>
                </CardContent>
            </Card>

            <!-- 2. CANDIDATES & CV VAULT -->
            <Card v-if="activeSection === 'candidates'">
                <CardHeader>
                    <CardTitle class="text-base"
                        >Candidate Pipeline ({{ applications.total }}) & CV
                        Vault ({{ candidates.length }})</CardTitle
                    >
                    <CardDescription
                        >Page {{ applications.current_page }} of
                        {{ applications.last_page }}</CardDescription
                    >
                </CardHeader>
                <CardContent class="space-y-4 text-xs">
                    <form
                        class="grid grid-cols-1 md:grid-cols-5 gap-2 border-b pb-4"
                        @submit.prevent="
                            appForm.post('/recruitment/applications', {
                                onSuccess: () =>
                                    appForm.reset(
                                        'first_name',
                                        'last_name',
                                        'primary_email',
                                    ),
                            })
                        "
                    >
                        <select
                            v-model="appForm.job_opening_id"
                            class="rounded-md border border-slate-300 px-2 py-2"
                            required
                        >
                            <option
                                v-for="o in openings.data"
                                :key="o.id"
                                :value="o.id"
                            >
                                {{ o.title }} ({{ o.legal_entity_code }})
                            </option>
                        </select>
                        <Input
                            v-model="appForm.first_name"
                            placeholder="First Name"
                            required
                        />
                        <Input
                            v-model="appForm.last_name"
                            placeholder="Last Name"
                        />
                        <Input
                            v-model="appForm.primary_email"
                            type="email"
                            placeholder="candidate@example.com"
                            required
                        />
                        <Button
                            type="submit"
                            :disabled="openings.data.length === 0"
                            >Add Candidate</Button
                        >
                    </form>

                    <div class="grid grid-cols-1 lg:grid-cols-2 gap-4">
                        <div class="space-y-2">
                            <p class="font-semibold text-slate-800">
                                Active Pipeline Applications
                            </p>
                            <div
                                v-for="a in applications.data"
                                :key="a.uuid"
                                class="p-2.5 rounded bg-slate-50 border flex items-center justify-between"
                            >
                                <div>
                                    <p class="font-semibold">
                                        {{ a.first_name }} {{ a.last_name }} ·
                                        {{ a.opening_title }}
                                    </p>
                                    <p class="text-slate-500">
                                        {{ a.primary_email }}
                                    </p>
                                </div>
                                <div class="flex items-center gap-1.5">
                                    <Badge variant="outline">{{
                                        a.stage_name
                                    }}</Badge>
                                    <Button
                                        size="sm"
                                        variant="secondary"
                                        @click="
                                            router.post(
                                                `/recruitment/applications/${a.uuid}/stage`,
                                                { stage_code: 'interview' },
                                            )
                                        "
                                        >Move to Interview</Button
                                    >
                                </div>
                            </div>
                            <div
                                v-if="applications.last_page > 1"
                                class="flex flex-wrap gap-1 pt-2"
                            >
                                <template
                                    v-for="(lnk, i) in applications.links"
                                    :key="i"
                                >
                                    <Link
                                        v-if="lnk.url"
                                        :href="lnk.url"
                                        class="px-2.5 py-1 rounded border"
                                        :class="
                                            lnk.active
                                                ? 'bg-slate-900 text-white'
                                                : 'bg-white'
                                        "
                                        v-html="lnk.label"
                                    />
                                </template>
                            </div>
                        </div>

                        <div class="space-y-2">
                            <p class="font-semibold text-slate-800">
                                Candidate CV & Resume Vault
                            </p>
                            <div
                                v-for="cand in candidates"
                                :key="cand.id"
                                class="p-2.5 rounded bg-slate-50 border flex items-center justify-between"
                            >
                                <span
                                    ><strong
                                        >{{ cand.first_name }}
                                        {{ cand.last_name }}</strong
                                    >
                                    ({{
                                        cand.cv_filename ?? "No CV uploaded"
                                    }})</span
                                >
                                <div class="flex items-center gap-2">
                                    <a
                                        v-if="cand.cv_filename"
                                        :href="`/recruitment/candidates/${cand.id}/cv`"
                                        class="text-blue-700 underline font-medium"
                                        >Download CV</a
                                    >
                                    <label
                                        class="text-emerald-700 underline cursor-pointer font-medium"
                                    >
                                        Upload CV
                                        <input
                                            type="file"
                                            class="hidden"
                                            @change="
                                                (e) => uploadCv(cand.id, e)
                                            "
                                        />
                                    </label>
                                </div>
                            </div>
                        </div>
                    </div>
                </CardContent>
            </Card>

            <!-- 3. 4-PAGE OFFER LETTER PDF + E-SIGN + CC/BCC/ATTACHMENTS, INTERVIEWS & JOB OFFERS -->
            <div v-if="activeSection === 'interviews_offers'" class="space-y-5">
                <Card>
                    <CardHeader>
                        <CardTitle class="text-base"
                            >Generate 4-Page Offer Letter & Remote IT Policy
                            (PDF + E-Signature Link + Email)</CardTitle
                        >
                        <CardDescription>
                            Generates the exact 4-page serif Offer Letter &
                            Remote IT Policy configured in Site Settings → Forms
                            & Certificates, with an automatic E-Sign URL.
                        </CardDescription>
                    </CardHeader>
                    <CardContent class="space-y-4 text-xs">
                        <form
                            class="space-y-3"
                            @submit.prevent="
                                offerDocForm.post(
                                    '/recruitment/offer-letters',
                                    { forceFormData: true },
                                )
                            "
                        >
                            <div class="grid grid-cols-1 md:grid-cols-4 gap-3">
                                <div>
                                    <Label
                                        >Quick-Fill from Candidate
                                        (Optional)</Label
                                    >
                                    <select
                                        class="mt-1 w-full rounded-md border border-slate-300 px-2.5 py-2"
                                        @change="
                                            prefillFromCandidate(
                                                (
                                                    $event.target as HTMLSelectElement
                                                ).value,
                                            )
                                        "
                                    >
                                        <option value="">
                                            -- Enter Manually or Select --
                                        </option>
                                        <option
                                            v-for="c in candidates"
                                            :key="c.id"
                                            :value="c.id"
                                        >
                                            {{ c.first_name }}
                                            {{ c.last_name }} ({{
                                                c.primary_email
                                            }})
                                        </option>
                                    </select>
                                </div>
                                <div>
                                    <Label>Candidate Full Name *</Label>
                                    <Input
                                        v-model="offerDocForm.candidate_name"
                                        placeholder="e.g., Aiatul Al-Amin Ador"
                                        class="mt-1"
                                        required
                                    />
                                </div>
                                <div>
                                    <Label>Candidate Email *</Label>
                                    <Input
                                        v-model="offerDocForm.candidate_email"
                                        type="email"
                                        placeholder="candidate@gmail.com"
                                        class="mt-1"
                                        required
                                    />
                                </div>
                                <div>
                                    <Label>Candidate Phone *</Label>
                                    <Input
                                        v-model="offerDocForm.candidate_phone"
                                        placeholder="+88 01799589913"
                                        class="mt-1"
                                        required
                                    />
                                </div>
                            </div>

                            <div class="grid grid-cols-1 md:grid-cols-4 gap-3">
                                <div class="md:col-span-2">
                                    <Label
                                        >Candidate Residential Address *</Label
                                    >
                                    <Input
                                        v-model="offerDocForm.candidate_address"
                                        placeholder="60 Agasadek Road, Bangshal, Dhaka 1100"
                                        class="mt-1"
                                        required
                                    />
                                </div>
                                <div>
                                    <Label>Position / Role Title *</Label>
                                    <Input
                                        v-model="offerDocForm.position"
                                        placeholder="Credentialer"
                                        class="mt-1"
                                        required
                                    />
                                </div>
                                <div>
                                    <Label>Monthly Rate *</Label>
                                    <Input
                                        v-model="offerDocForm.monthly_rate"
                                        placeholder="USD 350/month"
                                        class="mt-1"
                                        required
                                    />
                                </div>
                            </div>

                            <div class="grid grid-cols-1 md:grid-cols-3 gap-3">
                                <div>
                                    <Label>Start Date & Timezone *</Label>
                                    <Input
                                        v-model="offerDocForm.start_date"
                                        placeholder="Monday, November 10, 2025 at 9:00 am EST (New York)"
                                        class="mt-1"
                                        required
                                    />
                                </div>
                                <div>
                                    <Label
                                        >Reporting To (Project Lead / Managers)
                                        *</Label
                                    >
                                    <Input
                                        v-model="offerDocForm.reporting_to"
                                        placeholder="Project Lead, Min Filban and Yeiner Atehortua"
                                        class="mt-1"
                                        required
                                    />
                                </div>
                                <div>
                                    <Label>Offer Letter Issue Date *</Label>
                                    <Input
                                        v-model="offerDocForm.offer_date"
                                        type="date"
                                        class="mt-1"
                                        required
                                    />
                                </div>
                            </div>

                            <div
                                class="grid grid-cols-1 md:grid-cols-3 gap-3 bg-slate-50 p-3 rounded-lg border"
                            >
                                <div>
                                    <Label>CC Recipients (Optional)</Label>
                                    <Input
                                        v-model="offerDocForm.cc_emails"
                                        placeholder="hr@noorstaffing.com, lead@noorstaffing.com"
                                        class="mt-1"
                                    />
                                </div>
                                <div>
                                    <Label>BCC Recipients (Optional)</Label>
                                    <Input
                                        v-model="offerDocForm.bcc_emails"
                                        placeholder="legal@noorstaffing.com"
                                        class="mt-1"
                                    />
                                </div>
                                <div>
                                    <Label
                                        >Additional Attachments (Optional,
                                        Multiple)</Label
                                    >
                                    <input
                                        type="file"
                                        multiple
                                        class="mt-1 block w-full text-xs text-slate-600"
                                        @change="handleCreateExtraFiles"
                                    />
                                </div>
                            </div>

                            <div
                                class="flex flex-wrap items-center justify-between gap-3 pt-1"
                            >
                                <label
                                    class="flex items-center gap-2 font-medium text-slate-800 cursor-pointer"
                                >
                                    <input
                                        v-model="
                                            offerDocForm.send_email_immediately
                                        "
                                        type="checkbox"
                                    />
                                    Email Offer Letter PDF + E-Sign Link
                                    immediately to candidate (with CC/BCC &
                                    attachments)
                                </label>
                                <Button
                                    type="submit"
                                    :disabled="offerDocForm.processing"
                                    >Generate 4-Page Offer Letter & E-Sign
                                    Link</Button
                                >
                            </div>
                        </form>

                        <!-- Email / CC / BCC / Extra Attachments Composer Drawer -->
                        <div
                            v-if="emailModalSnap"
                            class="rounded-xl border-2 border-sky-600 bg-sky-50/40 p-4 space-y-3"
                        >
                            <div class="flex items-center justify-between">
                                <p class="font-bold text-sm text-slate-900">
                                    Send Offer Letter Email ({{
                                        emailModalSnap.offer_number
                                    }}
                                    · {{ emailModalSnap.candidate_name }})
                                </p>
                                <button
                                    type="button"
                                    class="text-xs text-slate-500 underline"
                                    @click="emailModalSnap = null"
                                >
                                    Close
                                </button>
                            </div>
                            <form
                                class="space-y-3"
                                @submit.prevent="submitEmailDrawer"
                            >
                                <div
                                    class="grid grid-cols-1 md:grid-cols-3 gap-3"
                                >
                                    <div>
                                        <Label>To *</Label>
                                        <Input
                                            v-model="emailDispatchForm.to_email"
                                            type="email"
                                            class="mt-1 bg-white"
                                            required
                                        />
                                    </div>
                                    <div>
                                        <Label>CC (Comma-separated)</Label>
                                        <Input
                                            v-model="
                                                emailDispatchForm.cc_emails
                                            "
                                            placeholder="hr@noorstaffing.com"
                                            class="mt-1 bg-white"
                                        />
                                    </div>
                                    <div>
                                        <Label>BCC (Comma-separated)</Label>
                                        <Input
                                            v-model="
                                                emailDispatchForm.bcc_emails
                                            "
                                            placeholder="legal@noorstaffing.com"
                                            class="mt-1 bg-white"
                                        />
                                    </div>
                                </div>
                                <div
                                    class="grid grid-cols-1 md:grid-cols-2 gap-3"
                                >
                                    <div>
                                        <Label
                                            >Subject Override (Leave blank to
                                            use Admin Template)</Label
                                        >
                                        <Input
                                            v-model="emailDispatchForm.subject"
                                            placeholder="Uses Admin Panel subject template if blank"
                                            class="mt-1 bg-white"
                                        />
                                    </div>
                                    <div>
                                        <Label
                                            >Additional Attachments (Optional,
                                            Multiple)</Label
                                        >
                                        <input
                                            type="file"
                                            multiple
                                            class="mt-1 block w-full text-xs text-slate-700 bg-white border rounded p-1.5"
                                            @change="handleDispatchExtraFiles"
                                        />
                                    </div>
                                </div>
                                <div>
                                    <Label
                                        >Body Override (Leave blank to use Admin
                                        Template with E-Sign Link)</Label
                                    >
                                    <textarea
                                        v-model="emailDispatchForm.body"
                                        rows="2"
                                        placeholder="Uses Admin Panel email body template (with {{sign_url}}) if blank"
                                        class="mt-1 w-full rounded-md border border-slate-300 bg-white px-3 py-1.5 text-xs"
                                    ></textarea>
                                </div>
                                <div class="flex justify-end gap-2">
                                    <Button
                                        type="button"
                                        size="sm"
                                        variant="outline"
                                        @click="emailModalSnap = null"
                                        >Cancel</Button
                                    >
                                    <Button
                                        type="submit"
                                        size="sm"
                                        :disabled="emailDispatchForm.processing"
                                        >Send Offer Letter + Attachments</Button
                                    >
                                </div>
                            </form>
                        </div>

                        <div
                            v-if="(offerLetters?.data?.length ?? 0) > 0"
                            class="border-t pt-3 space-y-2"
                        >
                            <p class="font-semibold text-slate-800">
                                Generated 4-Page Offer Letters ({{
                                    offerLetters?.total ?? 0
                                }})
                            </p>
                            <template
                                v-for="ol in offerLetters?.data ?? []"
                                :key="ol.uuid"
                            >
                                <div
                                    v-if="parseOfferDoc(ol.new_values)"
                                    class="p-3 rounded bg-slate-50 border flex flex-col lg:flex-row lg:items-center justify-between gap-2"
                                >
                                    <div>
                                        <p class="font-semibold text-slate-900">
                                            {{
                                                parseOfferDoc(ol.new_values)
                                                    ?.offer_number
                                            }}
                                            ·
                                            {{
                                                parseOfferDoc(ol.new_values)
                                                    ?.candidate_name
                                            }}
                                            —
                                            {{
                                                parseOfferDoc(ol.new_values)
                                                    ?.position
                                            }}
                                            <Badge
                                                :variant="
                                                    parseOfferDoc(ol.new_values)
                                                        ?.signed_status ===
                                                    'signed'
                                                        ? 'default'
                                                        : 'secondary'
                                                "
                                                class="ml-1.5 text-[10px]"
                                            >
                                                {{
                                                    parseOfferDoc(ol.new_values)
                                                        ?.signed_status ===
                                                    "signed"
                                                        ? `Signed (${parseOfferDoc(ol.new_values)?.signed_at})`
                                                        : "Pending E-Sign"
                                                }}
                                            </Badge>
                                        </p>
                                        <p class="text-slate-600">
                                            Rate:
                                            <strong>{{
                                                parseOfferDoc(ol.new_values)
                                                    ?.monthly_rate
                                            }}</strong>
                                            · Start:
                                            {{
                                                parseOfferDoc(ol.new_values)
                                                    ?.start_date
                                            }}
                                            · Email:
                                            <span class="font-mono">{{
                                                parseOfferDoc(ol.new_values)
                                                    ?.candidate_email
                                            }}</span>
                                        </p>
                                    </div>
                                    <div
                                        class="flex flex-wrap items-center gap-1.5 shrink-0"
                                    >
                                        <Button
                                            size="sm"
                                            variant="outline"
                                            @click="
                                                copySignLink(
                                                    parseOfferDoc(
                                                        ol.new_values,
                                                    )!,
                                                )
                                            "
                                        >
                                            {{
                                                copiedSignUuid === ol.uuid
                                                    ? "Copied Sign Link!"
                                                    : "Copy E-Sign Link"
                                            }}
                                        </Button>
                                        <a
                                            :href="`/offer/sign/${parseOfferDoc(ol.new_values)?.sign_token || ol.uuid}`"
                                            target="_blank"
                                        >
                                            <Button size="sm" variant="outline"
                                                >Open Sign Page</Button
                                            >
                                        </a>
                                        <a
                                            :href="`/recruitment/offer-letters/${ol.uuid}/pdf`"
                                        >
                                            <Button size="sm" variant="outline"
                                                >Download 4-Page PDF</Button
                                            >
                                        </a>
                                        <Button
                                            size="sm"
                                            @click="
                                                openEmailDrawer(
                                                    parseOfferDoc(
                                                        ol.new_values,
                                                    )!,
                                                )
                                            "
                                            >Email (CC/BCC/Attach)</Button
                                        >
                                    </div>
                                </div>
                            </template>

                            <div
                                v-if="(offerLetters?.last_page ?? 1) > 1"
                                class="flex flex-wrap gap-1 pt-2"
                            >
                                <template
                                    v-for="(lnk, i) in offerLetters?.links ??
                                    []"
                                    :key="i"
                                >
                                    <Link
                                        v-if="lnk.url"
                                        :href="lnk.url"
                                        class="px-2.5 py-1 rounded border"
                                        :class="
                                            lnk.active
                                                ? 'bg-slate-900 text-white'
                                                : 'bg-white'
                                        "
                                        v-html="lnk.label"
                                    />
                                </template>
                            </div>
                        </div>
                    </CardContent>
                </Card>

                <!-- Existing ATS Interviews & Pipeline Offer Records -->
                <Card>
                    <CardHeader
                        ><CardTitle class="text-base"
                            >Interview Scheduling ({{ interviews.length }}) &
                            Pipeline Job Offers ({{ offers.length }})</CardTitle
                        ></CardHeader
                    >
                    <CardContent class="space-y-4 text-xs">
                        <div
                            class="grid grid-cols-1 lg:grid-cols-2 gap-4 border-b pb-4"
                        >
                            <form
                                class="space-y-2"
                                @submit.prevent="
                                    interviewForm.post(
                                        '/recruitment/interviews',
                                    )
                                "
                            >
                                <p class="font-semibold text-slate-700">
                                    Schedule Interview Round
                                </p>
                                <select
                                    v-model="interviewForm.application_id"
                                    class="w-full rounded-md border border-slate-300 px-2 py-1.5"
                                    required
                                >
                                    <option
                                        v-for="a in applications.data"
                                        :key="a.id"
                                        :value="a.id"
                                    >
                                        {{ a.first_name }} {{ a.last_name }} ({{
                                            a.opening_title
                                        }})
                                    </option>
                                </select>
                                <div class="grid grid-cols-2 gap-2">
                                    <Input
                                        v-model="interviewForm.round_name"
                                        placeholder="Round Name"
                                        required
                                    />
                                    <select
                                        v-model="interviewForm.interview_mode"
                                        class="rounded-md border border-slate-300 px-2 py-1.5"
                                    >
                                        <option value="video">
                                            Video Call
                                        </option>
                                        <option value="in_person">
                                            In-Person
                                        </option>
                                        <option value="technical_test">
                                            Technical Assessment
                                        </option>
                                    </select>
                                </div>
                                <Button
                                    type="submit"
                                    size="sm"
                                    :disabled="applications.data.length === 0"
                                    >Schedule Interview</Button
                                >
                            </form>

                            <form
                                class="space-y-2"
                                @submit.prevent="
                                    offerForm.post('/recruitment/offers')
                                "
                            >
                                <p class="font-semibold text-slate-700">
                                    Record ATS Pipeline Offer
                                </p>
                                <select
                                    v-model="offerForm.application_id"
                                    class="w-full rounded-md border border-slate-300 px-2 py-1.5"
                                    required
                                >
                                    <option
                                        v-for="a in applications.data"
                                        :key="a.id"
                                        :value="a.id"
                                    >
                                        {{ a.first_name }} {{ a.last_name }} ({{
                                            a.opening_title
                                        }})
                                    </option>
                                </select>
                                <div class="grid grid-cols-2 gap-2">
                                    <Input
                                        v-model="offerForm.offered_gross_salary"
                                        type="number"
                                        placeholder="Gross Salary"
                                        required
                                    />
                                    <Input
                                        v-model="
                                            offerForm.proposed_joining_date
                                        "
                                        type="date"
                                        required
                                    />
                                </div>
                                <Button
                                    type="submit"
                                    size="sm"
                                    variant="secondary"
                                    :disabled="applications.data.length === 0"
                                    >Extend Pipeline Offer</Button
                                >
                            </form>
                        </div>

                        <div class="grid grid-cols-1 md:grid-cols-2 gap-3">
                            <div class="space-y-1.5">
                                <p class="font-semibold text-slate-800">
                                    Scheduled Interviews
                                </p>
                                <div
                                    v-for="iv in interviews"
                                    :key="iv.id"
                                    class="p-2 rounded bg-blue-50/60 border flex justify-between"
                                >
                                    <span
                                        ><strong>{{ iv.first_name }}</strong> ·
                                        {{ iv.round_name }} ({{
                                            iv.interview_mode
                                        }})</span
                                    >
                                    <Badge variant="secondary">{{
                                        iv.status
                                    }}</Badge>
                                </div>
                            </div>
                            <div class="space-y-1.5">
                                <p class="font-semibold text-slate-800">
                                    Pipeline Job Offers
                                </p>
                                <div
                                    v-for="of in offers"
                                    :key="of.uuid"
                                    class="p-2.5 rounded bg-emerald-50/60 border flex items-center justify-between"
                                >
                                    <span
                                        ><strong
                                            >{{ of.first_name }}
                                            {{ of.last_name }}</strong
                                        >
                                        · {{ of.currency_code }}
                                        {{ of.offered_gross_salary }}</span
                                    >
                                    <Button
                                        v-if="of.status !== 'accepted'"
                                        size="sm"
                                        @click="hireOffer(of.uuid)"
                                        >Accept & Hire</Button
                                    >
                                    <Badge v-else>Hired</Badge>
                                </div>
                            </div>
                        </div>
                    </CardContent>
                </Card>
            </div>

            <!-- 4. ONBOARDING & IT EQUIPMENT -->
            <Card v-if="activeSection === 'onboarding'">
                <CardHeader
                    ><CardTitle class="text-base"
                        >Onboarding Checklists ({{ onboardingTasks.length }}) &
                        IT Equipment Assignment ({{
                            equipmentAssignments.length
                        }})</CardTitle
                    ></CardHeader
                >
                <CardContent class="space-y-4 text-xs">
                    <form
                        class="grid grid-cols-1 md:grid-cols-4 gap-2 border-b pb-4"
                        @submit.prevent="
                            equipForm.post('/recruitment/equipment')
                        "
                    >
                        <select
                            v-model="equipForm.employment_id"
                            class="rounded-md border border-slate-300 px-2 py-1.5"
                            required
                        >
                            <option
                                v-for="e in employments"
                                :key="e.id"
                                :value="e.id"
                            >
                                {{ e.employee_number }} - {{ e.first_name }}
                            </option>
                        </select>
                        <select
                            v-model="equipForm.item_type"
                            class="rounded-md border border-slate-300 px-2 py-1.5"
                        >
                            <option value="laptop">Laptop / MacBook</option>
                            <option value="sso_account">
                                Corporate SSO / Email
                            </option>
                            <option value="access_card">
                                Office Access Badge
                            </option>
                        </select>
                        <Input
                            v-model="equipForm.asset_tag_or_identifier"
                            placeholder="Asset Tag / Account ID"
                            required
                        />
                        <Button type="submit">Assign Equipment</Button>
                    </form>

                    <div class="grid grid-cols-1 md:grid-cols-2 gap-3">
                        <div class="space-y-1.5">
                            <p class="font-semibold text-slate-800">
                                Onboarding Tasks
                            </p>
                            <div
                                v-for="t in onboardingTasks"
                                :key="t.id"
                                class="p-2 rounded bg-slate-50 border flex justify-between items-center"
                            >
                                <span
                                    >{{ t.first_name }} ({{
                                        t.employee_number
                                    }}):
                                    <strong>{{ t.task_title }}</strong></span
                                >
                                <Button
                                    v-if="t.status !== 'completed'"
                                    size="sm"
                                    variant="outline"
                                    @click="
                                        router.post(
                                            `/recruitment/onboarding-tasks/${t.id}/complete`,
                                        )
                                    "
                                    >Complete</Button
                                >
                                <Badge v-else>Done</Badge>
                            </div>
                        </div>
                        <div class="space-y-1.5">
                            <p class="font-semibold text-slate-800">
                                Assigned Equipment & Accounts
                            </p>
                            <div
                                v-for="eq in equipmentAssignments"
                                :key="eq.id"
                                class="p-2 rounded bg-slate-50 border flex justify-between"
                            >
                                <span
                                    ><strong>{{ eq.first_name }}</strong
                                    >: {{ eq.item_type }} ({{
                                        eq.asset_tag_or_identifier
                                    }})</span
                                >
                                <Badge variant="outline">{{ eq.status }}</Badge>
                            </div>
                        </div>
                    </div>
                </CardContent>
            </Card>

            <!-- 5. RESIGNATIONS, TERMINATIONS, EXIT INTERVIEWS & SETTLEMENTS -->
            <Card v-if="activeSection === 'separation'">
                <CardHeader
                    ><CardTitle class="text-base"
                        >Resignations, Terminations, Exit Clearances & Final
                        Settlements</CardTitle
                    ></CardHeader
                >
                <CardContent class="space-y-4 text-xs">
                    <div
                        class="grid grid-cols-1 lg:grid-cols-3 gap-4 border-b pb-4"
                    >
                        <form
                            class="space-y-2"
                            @submit.prevent="
                                resignForm.post('/recruitment/resignations', {
                                    onSuccess: () => resignForm.reset('reason'),
                                })
                            "
                        >
                            <p class="font-semibold text-slate-700">
                                1. Resignation Request
                            </p>
                            <select
                                v-model="resignForm.employment_id"
                                class="w-full rounded-md border border-slate-300 px-2 py-1.5"
                                required
                            >
                                <option
                                    v-for="e in employments"
                                    :key="e.id"
                                    :value="e.id"
                                >
                                    {{ e.employee_number }} - {{ e.first_name }}
                                </option>
                            </select>
                            <Input
                                v-model="resignForm.proposed_last_working_date"
                                type="date"
                                required
                            />
                            <Input
                                v-model="resignForm.reason"
                                placeholder="Reason..."
                                required
                            />
                            <Button type="submit" size="sm" variant="outline"
                                >Submit Resignation</Button
                            >
                        </form>

                        <form
                            class="space-y-2"
                            @submit.prevent="
                                terminationForm.post(
                                    '/recruitment/terminations',
                                )
                            "
                        >
                            <p class="font-semibold text-slate-700">
                                2. Process Termination
                            </p>
                            <select
                                v-model="terminationForm.employment_id"
                                class="w-full rounded-md border border-slate-300 px-2 py-1.5"
                                required
                            >
                                <option
                                    v-for="e in employments"
                                    :key="e.id"
                                    :value="e.id"
                                >
                                    {{ e.employee_number }} - {{ e.first_name }}
                                </option>
                            </select>
                            <Input
                                v-model="terminationForm.last_working_date"
                                type="date"
                                required
                            />
                            <Input
                                v-model="terminationForm.remarks"
                                placeholder="Termination remarks"
                            />
                            <Button
                                type="submit"
                                size="sm"
                                variant="destructive"
                                >Initiate Termination</Button
                            >
                        </form>

                        <form
                            v-if="offboardings.length > 0"
                            class="space-y-2"
                            @submit.prevent="
                                router.post(
                                    `/recruitment/offboardings/${settlementForm.offboarding_uuid}/settlement`,
                                    {
                                        unpaid_salary_amount:
                                            settlementForm.unpaid_salary_amount,
                                        leave_encashment_amount:
                                            settlementForm.leave_encashment_amount,
                                        severance_or_gratuity_amount:
                                            settlementForm.severance_or_gratuity_amount,
                                        deductions_amount:
                                            settlementForm.deductions_amount,
                                    },
                                )
                            "
                        >
                            <p class="font-semibold text-slate-700">
                                3. Final Settlement & Exit Interview
                            </p>
                            <select
                                v-model="settlementForm.offboarding_uuid"
                                class="w-full rounded-md border border-slate-300 px-2 py-1.5"
                            >
                                <option
                                    v-for="ob in offboardings"
                                    :key="ob.uuid"
                                    :value="ob.uuid"
                                >
                                    {{ ob.employee_number }} -
                                    {{ ob.first_name }}
                                </option>
                            </select>
                            <div class="grid grid-cols-2 gap-1.5">
                                <Input
                                    v-model="
                                        settlementForm.unpaid_salary_amount
                                    "
                                    type="number"
                                    placeholder="Unpaid Salary"
                                    required
                                />
                                <Input
                                    v-model="
                                        settlementForm.leave_encashment_amount
                                    "
                                    type="number"
                                    placeholder="Leave Encash"
                                    required
                                />
                            </div>
                            <Button type="submit" size="sm"
                                >Calculate Settlement</Button
                            >
                        </form>
                    </div>

                    <div class="grid grid-cols-1 md:grid-cols-2 gap-3">
                        <div class="space-y-1.5">
                            <p class="font-semibold text-slate-800">
                                Resignations & Final Settlements
                            </p>
                            <div
                                v-for="res in resignations"
                                :key="res.uuid"
                                class="p-2 rounded bg-slate-50 border flex justify-between items-center"
                            >
                                <span
                                    ><strong>{{ res.first_name }}</strong> (LWD:
                                    {{ res.proposed_last_working_date }})</span
                                >
                                <Button
                                    v-if="res.status === 'submitted'"
                                    size="sm"
                                    @click="
                                        router.post(
                                            `/recruitment/resignations/${res.uuid}/accept`,
                                        )
                                    "
                                    >Accept</Button
                                >
                                <Badge v-else>{{ res.status }}</Badge>
                            </div>
                            <div
                                v-for="fs in finalSettlements"
                                :key="fs.id"
                                class="p-2 rounded bg-emerald-50 border flex justify-between"
                            >
                                <span
                                    >Settlement:
                                    <strong>{{ fs.first_name }}</strong></span
                                >
                                <span class="font-mono font-bold"
                                    >{{ fs.currency_code }}
                                    {{ fs.net_settlement_amount }}</span
                                >
                            </div>
                        </div>

                        <div class="space-y-1.5">
                            <p class="font-semibold text-slate-800">
                                Department Exit Clearances
                            </p>
                            <div
                                v-for="ec in exitClearances"
                                :key="ec.id"
                                class="p-2 rounded bg-amber-50/50 border flex justify-between items-center"
                            >
                                <span
                                    >{{ ec.first_name }} ·
                                    {{ ec.department_or_area }}:
                                    {{ ec.clearance_item }}</span
                                >
                                <Button
                                    v-if="ec.status !== 'cleared'"
                                    size="sm"
                                    variant="outline"
                                    @click="
                                        router.post(
                                            `/recruitment/exit-clearances/${ec.id}/clear`,
                                        )
                                    "
                                    >Sign Off</Button
                                >
                                <Badge v-else>Cleared</Badge>
                            </div>
                        </div>
                    </div>
                </CardContent>
            </Card>
        </div>
    </AppLayout>
</template>
