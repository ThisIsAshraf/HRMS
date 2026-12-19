<script setup lang="ts">
import { computed, ref , watch } from "vue";
import { Link, router, useForm , usePage } from "@inertiajs/vue3";
import { Search } from "@lucide/vue";
import AppLayout from "@/Layouts/AppLayout.vue";
import ModuleSectionSwitcher from "@/components/ModuleSectionSwitcher.vue";
import OfferLetterGeneratorSection from "@/components/Recruitment/OfferLetterGeneratorSection.vue";
import SearchableSelect from "@/components/SearchableSelect.vue";
import { Button } from "@/components/ui/button";
import { Input } from "@/components/ui/input";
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
    preselectedEmploymentId?: number;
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
    onboardingIntakes?: Paginated<{
        id: number;
        uuid: string;
        offer_uuid: string;
        intake_token: string;
        intake_url: string;
        status: string;
        revision_count: number;
        hr_remarks: string | null;
        submitted_at: string | null;
        reviewed_at: string | null;
        full_legal_name: string;
        personal_email: string;
        id_type: string;
        bank_name: string;
        file_count: number;
        employment_id: number | null;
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

const employmentOptions = computed(() =>
    props.employments.map((e) => ({
        value: e.id,
        label: `${e.employee_number} — ${e.first_name} ${e.last_name ?? ""}`.trim(),
    })),
);

const applicationOptions = computed(() =>
    props.applications.data.map((a) => ({
        value: a.id,
        label: `${a.first_name} ${a.last_name ?? ""}`.trim(),
        sublabel: `${a.opening_title} · ${a.primary_email}`,
    })),
);

const openingOptions = computed(() =>
    props.openings.data.map((o) => ({
        value: o.id,
        label: `${o.title} (${o.requisition_code})`,
        sublabel: o.legal_entity_code,
    })),
);

const positionOptions = computed(() =>
    props.jobPositions.map((p) => ({
        value: p.id,
        label: p.title,
    })),
);

const _cfgPage = usePage<{ platformSettings?: Record<string, string> }>();
const _cfg = computed(() => _cfgPage.props.platformSettings ?? {});
const _rawSections = computed(() => [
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
        key: "offer_letters",
        label: "Offer Letters (4-Page PDF + E-Sign)",
        count: props.offerLetters?.total ?? 0,
    },
    {
        key: "interviews_offers",
        label: "Interview Scheduling & Pipeline Job Offers",
        count: props.interviews.length + props.offers.length,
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
const sections = computed(() => _rawSections.value.filter((item) => {
    const req: string[] = [];
    if (req.includes(item.key)) return true;
    return (_cfg.value['recruit_tab_' + item.key] ?? '1') === '1';
}));
watch(sections, (list) => {
    if (list.length > 0 && !list.some((item) => item.key === activeSection.value)) {
        activeSection.value = list[0].key;
    }
}, { immediate: true });

// Search filters
const openingSearch = ref("");
const filteredOpenings = computed(() => {
    const q = openingSearch.value.trim().toLowerCase();
    if (!q) return props.openings.data;
    return props.openings.data.filter(
        (o) =>
            o.title.toLowerCase().includes(q) ||
            o.requisition_code.toLowerCase().includes(q) ||
            o.legal_entity_code.toLowerCase().includes(q),
    );
});

const candidateSearch = ref("");
const filteredApplications = computed(() => {
    const q = candidateSearch.value.trim().toLowerCase();
    if (!q) return props.applications.data;
    return props.applications.data.filter(
        (a) =>
            a.first_name.toLowerCase().includes(q) ||
            (a.last_name ?? "").toLowerCase().includes(q) ||
            a.primary_email.toLowerCase().includes(q) ||
            a.opening_title.toLowerCase().includes(q),
    );
});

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
                <CardHeader
                    class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-2"
                >
                    <div>
                        <CardTitle class="text-base"
                            >Job Requisitions & Active Openings ({{
                                openings.total
                            }})</CardTitle
                        >
                        <CardDescription
                            >Page {{ openings.current_page }} of
                            {{ openings.last_page }}</CardDescription
                        >
                    </div>
                    <div class="relative w-64">
                        <Search
                            class="w-3.5 h-3.5 text-slate-400 absolute left-2.5 top-2"
                        />
                        <Input
                            v-model="openingSearch"
                            placeholder="Search requisitions..."
                            class="pl-8 h-8 text-xs"
                        />
                    </div>
                </CardHeader>
                <CardContent class="space-y-4">
                    <form
                        class="grid grid-cols-1 md:grid-cols-12 gap-2 text-xs border-b pb-4 items-center"
                        @submit.prevent="
                            openingForm.post('/recruitment/openings', {
                                onSuccess: () => openingForm.reset('title'),
                            })
                        "
                    >
                        <select
                            v-model="openingForm.legal_entity_id"
                            class="md:col-span-2 rounded-md border border-slate-300 px-2 py-2"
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
                            class="md:col-span-2 rounded-md border border-slate-300 px-2 py-2"
                        >
                            <option
                                v-for="d in departments"
                                :key="d.id"
                                :value="d.id"
                            >
                                {{ d.name }}
                            </option>
                        </select>
                        <div class="md:col-span-3">
                            <SearchableSelect
                                v-model="openingForm.job_position_id"
                                :options="positionOptions"
                                placeholder="Search job position..."
                            />
                        </div>
                        <Input
                            v-model="openingForm.title"
                            placeholder="Job Opening Title"
                            class="md:col-span-3"
                            required
                        />
                        <Button type="submit" class="md:col-span-2"
                            >Publish Opening</Button
                        >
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
                                <tr v-for="o in filteredOpenings" :key="o.id">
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
                <CardHeader
                    class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-2"
                >
                    <div>
                        <CardTitle class="text-base"
                            >Candidate Pipeline ({{ applications.total }}) & CV
                            Vault ({{ candidates.length }})</CardTitle
                        >
                        <CardDescription
                            >Page {{ applications.current_page }} of
                            {{ applications.last_page }}</CardDescription
                        >
                    </div>
                    <div class="relative w-64">
                        <Search
                            class="w-3.5 h-3.5 text-slate-400 absolute left-2.5 top-2"
                        />
                        <Input
                            v-model="candidateSearch"
                            placeholder="Search candidate or job..."
                            class="pl-8 h-8 text-xs"
                        />
                    </div>
                </CardHeader>
                <CardContent class="space-y-4 text-xs">
                    <form
                        class="grid grid-cols-1 md:grid-cols-12 gap-2 border-b pb-4 items-center"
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
                        <div class="md:col-span-4">
                            <SearchableSelect
                                v-model="appForm.job_opening_id"
                                :options="openingOptions"
                                placeholder="Search job opening..."
                            />
                        </div>
                        <Input
                            v-model="appForm.first_name"
                            placeholder="First Name"
                            class="md:col-span-2"
                            required
                        />
                        <Input
                            v-model="appForm.last_name"
                            placeholder="Last Name"
                            class="md:col-span-2"
                        />
                        <Input
                            v-model="appForm.primary_email"
                            type="email"
                            placeholder="candidate@example.com"
                            class="md:col-span-2"
                            required
                        />
                        <Button
                            type="submit"
                            class="md:col-span-2"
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
                                v-for="a in filteredApplications"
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
            <div v-if="activeSection === 'offer_letters'" class="space-y-5">
                <OfferLetterGeneratorSection
                    :candidates="candidates"
                    :employments="employments"
                    :preselected-employment-id="preselectedEmploymentId"
                    :offer-letters="offerLetters" :onboarding-intakes="onboardingIntakes"
                />
<Card class="mt-4">
  <CardHeader><CardTitle class="text-base">Onboarding Intake Submissions & HR Review ({{ onboardingIntakes?.total ?? 0 }})</CardTitle></CardHeader>
  <CardContent class="space-y-3 text-xs">
    <div v-for="row in (onboardingIntakes?.data ?? [])" :key="row.uuid" class="border rounded-lg p-3 flex flex-wrap items-center justify-between gap-3">
      <div>
        <p class="font-semibold text-sm">{{ row.full_legal_name || 'Pending Candidate' }} — <span class="uppercase">{{ row.status }}</span></p>
        <p class="text-slate-500">{{ row.personal_email }} · ID: {{ row.id_type }} · Bank: {{ row.bank_name || '—' }} · Files: {{ row.file_count }}</p>
        <p v-if="row.hr_remarks" class="text-amber-700 mt-1">Remarks: {{ row.hr_remarks }}</p>
      </div>
      <div class="flex flex-wrap items-center gap-2">
        <a :href="row.intake_url" target="_blank" class="underline text-sky-700">Open Intake</a>
        <button type="button" class="px-2.5 py-1 rounded bg-emerald-600 text-white" @click="router.post(`/recruitment/onboarding-intakes/${row.uuid}/approve`, {}, { preserveScroll: true })">Approve</button>
        <button type="button" class="px-2.5 py-1 rounded bg-amber-600 text-white" @click="(() => { const r = window.prompt('Correction remarks for candidate:'); if (r && r.trim()) router.post(`/recruitment/onboarding-intakes/${row.uuid}/request-changes`, { hr_remarks: r.trim() }, { preserveScroll: true }); })()">Request Changes</button>
      </div>
    </div>
  </CardContent>
</Card>

            </div>

            <div v-if="activeSection === 'interviews_offers'" class="space-y-5">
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
                                <SearchableSelect
                                    v-model="interviewForm.application_id"
                                    :options="applicationOptions"
                                    placeholder="Search candidate..."
                                />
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
                                <SearchableSelect
                                    v-model="offerForm.application_id"
                                    :options="applicationOptions"
                                    placeholder="Search candidate..."
                                />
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
                        class="grid grid-cols-1 md:grid-cols-12 gap-2 border-b pb-4 items-center"
                        @submit.prevent="
                            equipForm.post('/recruitment/equipment')
                        "
                    >
                        <div class="md:col-span-4">
                            <SearchableSelect
                                v-model="equipForm.employment_id"
                                :options="employmentOptions"
                                placeholder="Search employee # or name..."
                            />
                        </div>
                        <select
                            v-model="equipForm.item_type"
                            class="md:col-span-3 rounded-md border border-slate-300 px-2 py-2"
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
                            class="md:col-span-3"
                            required
                        />
                        <Button type="submit" class="md:col-span-2"
                            >Assign Equipment</Button
                        >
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
                            <SearchableSelect
                                v-model="resignForm.employment_id"
                                :options="employmentOptions"
                                placeholder="Search employee..."
                            />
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
                            <SearchableSelect
                                v-model="terminationForm.employment_id"
                                :options="employmentOptions"
                                placeholder="Search employee..."
                            />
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
