<script setup lang="ts">
import { ref } from "vue";
import { Link, router } from "@inertiajs/vue3";
import { Eye } from "@lucide/vue";
import { useDateTimeFormat } from "@/composables/useDateTimeFormat";
import IntakeDocumentPreviewPane, {
    type PreviewableIntakeFile,
} from "@/components/Approvals/IntakeDocumentPreviewPane.vue";
import { Button } from "@/components/ui/button";
import { Input } from "@/components/ui/input";
import { Badge } from "@/components/ui/badge";
import {
    Card,
    CardContent,
    CardDescription,
    CardHeader,
    CardTitle,
} from "@/components/ui/card";

export interface OnboardingIntakeApprovalRow {
    id: number;
    uuid: string;
    intake_number: string;
    offer_uuid: string;
    status: string;
    revision_count: number;
    hr_remarks: string | null;
    submitted_at: string | null;
    reviewed_at: string | null;
    full_legal_name: string;
    personal_email: string;
    phone: string;
    address: string;
    id_type: string;
    id_number: string;
    bank_name: string;
    account_holder_name: string;
    masked_account_number: string;
    routing_swift: string;
    file_count: number;
    files: PreviewableIntakeFile[];
    emergency_contacts?: Array<{
        full_name: string;
        relationship: string;
        phone: string;
        address: string;
        identifier_type_label: string;
        identifier_number: string;
        photo_file?: PreviewableIntakeFile | null;
        photo_preview_url?: string | null;
    }>;
    references?: Array<{
        full_name: string;
        relationship_label: string;
        company_organization: string;
        job_title: string;
        email: string;
        phone: string;
        known_duration: string;
    }>;
    employment_id: number | null;
}

interface Paginated<T> {
    data: T[];
    current_page: number;
    last_page: number;
    total: number;
    links: Array<{ url: string | null; label: string; active: boolean }>;
}

const props = defineProps<{
    pendingOnboardingIntakes: Paginated<OnboardingIntakeApprovalRow>;
    intakeFilters?: { intake_status?: string; intake_q?: string };
}>();

const { formatDateTime } = useDateTimeFormat();

const statusFilter = ref(
    props.intakeFilters?.intake_status ?? "submitted_for_review",
);
const searchQuery = ref(props.intakeFilters?.intake_q ?? "");
const remarksByUuid = ref<Record<string, string>>({});
const activePreviewFileByIntake = ref<Record<string, string | null>>({});

const togglePreviewFile = (intakeUuid: string, fileUuid: string): void => {
    if (activePreviewFileByIntake.value[intakeUuid] === fileUuid) {
        activePreviewFileByIntake.value[intakeUuid] = null;
    } else {
        activePreviewFileByIntake.value[intakeUuid] = fileUuid;
    }
};

const openFirstPreview = (row: OnboardingIntakeApprovalRow): void => {
    const first = row.files?.[0];
    if (!first) return;
    if (activePreviewFileByIntake.value[row.uuid]) {
        activePreviewFileByIntake.value[row.uuid] = null;
    } else {
        activePreviewFileByIntake.value[row.uuid] = first.uuid;
    }
};

const applyFilter = (): void => {
    router.get(
        "/approvals",
        {
            intake_status: statusFilter.value,
            intake_q: searchQuery.value,
        },
        { preserveState: true, preserveScroll: true, replace: true },
    );
};

const approveIntake = (row: OnboardingIntakeApprovalRow): void => {
    if (
        !confirm(
            `Approve onboarding packet ${row.intake_number} for ${row.full_legal_name} and commit emergency contacts, references, banking & documents to HRMS?`,
        )
    ) {
        return;
    }
    router.post(
        `/recruitment/onboarding-intakes/${row.uuid}/approve`,
        {},
        { preserveScroll: true },
    );
};

const requestChanges = (row: OnboardingIntakeApprovalRow): void => {
    const remarks = (remarksByUuid.value[row.uuid] || "").trim();
    if (remarks.length < 3) {
        alert(
            "Please enter correction remarks (at least 3 characters) before sending back to the candidate.",
        );
        return;
    }
    router.post(
        `/recruitment/onboarding-intakes/${row.uuid}/request-changes`,
        { hr_remarks: remarks },
        { preserveScroll: true },
    );
};

const labelCategory = (cat: string): string =>
    cat
        .replace(/^ec_photo_(\d+)$/, (_, n) => `EC #${Number(n) + 1} Photo`)
        .replaceAll("_", " ");
</script>

<template>
    <Card class="border-slate-300 min-w-0 overflow-hidden">
        <CardHeader class="pb-3 space-y-3">
            <div
                class="flex flex-col lg:flex-row lg:items-center justify-between gap-3"
            >
                <div class="min-w-0">
                    <CardTitle class="text-base">
                        Onboarding Packet Submissions ({{
                            pendingOnboardingIntakes.total
                        }})
                    </CardTitle>
                    <CardDescription class="text-xs">
                        Review uploaded ID, checkbook, photo, emergency
                        contacts, and employee references inline before
                        approving.
                    </CardDescription>
                </div>
                <div
                    class="flex flex-col sm:flex-row sm:items-center gap-2 text-xs w-full lg:w-auto"
                >
                    <select
                        v-model="statusFilter"
                        class="h-9 sm:h-8 w-full sm:w-auto rounded-md border border-slate-300 px-2 bg-white"
                        @change="applyFilter"
                    >
                        <option value="submitted_for_review">
                            Ready for Review
                        </option>
                        <option value="changes_requested">
                            Changes Requested
                        </option>
                        <option value="pending_candidate">
                            Pending Candidate
                        </option>
                        <option value="approved">Approved</option>
                        <option value="all">All Statuses</option>
                    </select>
                    <form
                        class="flex gap-1.5 w-full sm:w-auto"
                        @submit.prevent="applyFilter"
                    >
                        <Input
                            v-model="searchQuery"
                            placeholder="Search candidate or email..."
                            class="h-9 sm:h-8 flex-1 sm:w-52 min-w-0 text-xs"
                        />
                        <Button
                            type="submit"
                            size="sm"
                            variant="outline"
                            class="h-9 sm:h-8 shrink-0"
                        >
                            Filter
                        </Button>
                    </form>
                </div>
            </div>
        </CardHeader>

        <CardContent class="space-y-3 text-xs min-w-0">
            <div
                v-if="pendingOnboardingIntakes.data.length === 0"
                class="p-5 text-center text-slate-500 rounded-lg border bg-slate-50"
            >
                No onboarding packet submissions match this filter.
            </div>

            <div
                v-for="row in pendingOnboardingIntakes.data"
                :key="row.uuid"
                class="p-3 sm:p-3.5 rounded-lg border space-y-2.5 min-w-0 overflow-hidden"
                :class="
                    row.status === 'submitted_for_review'
                        ? 'bg-emerald-50/40 border-emerald-200'
                        : 'bg-slate-50 border-slate-200'
                "
            >
                <div
                    class="flex flex-col sm:flex-row sm:items-start justify-between gap-2"
                >
                    <div class="space-y-0.5 min-w-0">
                        <div class="flex flex-wrap items-center gap-1.5">
                            <Badge
                                variant="outline"
                                class="font-mono text-[10px] bg-white"
                            >
                                {{ row.intake_number }}
                            </Badge>
                            <span
                                class="font-semibold text-sm text-slate-900 break-words"
                            >
                                {{ row.full_legal_name || "Unnamed Candidate" }}
                            </span>
                            <span
                                v-if="row.personal_email"
                                class="text-slate-500 break-all"
                            >
                                · {{ row.personal_email }}
                            </span>
                        </div>
                        <p class="text-slate-600 break-words">
                            <span v-if="row.phone">Phone: {{ row.phone }}</span>
                            <span
                                v-if="row.submitted_at"
                                class="block sm:inline sm:ml-2 text-slate-400"
                            >
                                Submitted {{ formatDateTime(row.submitted_at) }}
                            </span>
                        </p>
                    </div>

                    <div class="flex flex-wrap items-center gap-1.5 shrink-0">
                        <Button
                            v-if="row.files && row.files.length > 0"
                            type="button"
                            size="sm"
                            :variant="
                                activePreviewFileByIntake[row.uuid]
                                    ? 'default'
                                    : 'outline'
                            "
                            class="h-8 sm:h-7 px-2.5 text-[11px]"
                            @click="openFirstPreview(row)"
                        >
                            <Eye class="w-3.5 h-3.5 mr-1" />
                            {{
                                activePreviewFileByIntake[row.uuid]
                                    ? "Hide Preview"
                                    : `Preview Docs (${row.files.length})`
                            }}
                        </Button>
                        <Badge
                            :variant="
                                row.status === 'approved'
                                    ? 'default'
                                    : row.status === 'changes_requested'
                                      ? 'destructive'
                                      : 'secondary'
                            "
                        >
                            {{ row.status.replace(/_/g, " ") }}
                        </Badge>
                    </div>
                </div>

                <!-- Identity, Banking & Clickable Inline-Preview Attachment Chips -->
                <div
                    class="rounded-md border bg-white p-2.5 grid grid-cols-1 md:grid-cols-2 gap-2 text-[11px]"
                >
                    <div v-if="row.address" class="break-words">
                        <span class="font-semibold text-slate-700"
                            >Address:</span
                        >
                        {{ row.address }}
                    </div>
                    <div v-if="row.id_number" class="break-words">
                        <span class="font-semibold text-slate-700">
                            Govt ID ({{ (row.id_type || "ID").toUpperCase() }}):
                        </span>
                        <span class="font-mono break-all">{{
                            row.id_number
                        }}</span>
                    </div>
                    <div v-if="row.bank_name" class="break-words">
                        <span class="font-semibold text-slate-700">Bank:</span>
                        {{ row.bank_name }} ·
                        <span class="font-mono break-all">{{
                            row.masked_account_number
                        }}</span>
                        <span v-if="row.routing_swift">
                            ({{ row.routing_swift }})
                        </span>
                    </div>
                    <div
                        v-if="row.files && row.files.length > 0"
                        class="flex flex-wrap items-center gap-1.5"
                    >
                        <span class="font-semibold text-slate-700">
                            Attachments ({{ row.files.length }}):
                        </span>
                        <span
                            v-for="f in row.files"
                            :key="f.uuid"
                            class="inline-flex items-center rounded border overflow-hidden"
                            :class="
                                activePreviewFileByIntake[row.uuid] === f.uuid
                                    ? 'border-slate-900 bg-slate-900 text-white'
                                    : 'border-slate-200 bg-slate-50'
                            "
                        >
                            <button
                                type="button"
                                class="px-2 py-1 sm:py-0.5 font-medium hover:underline cursor-pointer"
                                :class="
                                    activePreviewFileByIntake[row.uuid] ===
                                    f.uuid
                                        ? 'text-white'
                                        : 'text-blue-700'
                                "
                                @click="togglePreviewFile(row.uuid, f.uuid)"
                            >
                                {{ labelCategory(f.file_category) }}
                            </button>
                            <a
                                :href="f.download_url"
                                class="px-2 sm:px-1.5 py-1 sm:py-0.5 border-l text-[10px]"
                                :class="
                                    activePreviewFileByIntake[row.uuid] ===
                                    f.uuid
                                        ? 'border-slate-700 text-slate-200 hover:text-white'
                                        : 'border-slate-200 text-slate-500 hover:text-slate-800'
                                "
                                title="Download file"
                            >
                                dl
                            </a>
                        </span>
                    </div>
                </div>

                <!-- Submitted Emergency Contacts & References -->
                <div
                    v-if="
                        row.emergency_contacts?.length || row.references?.length
                    "
                    class="grid grid-cols-1 md:grid-cols-2 gap-2 text-[11px]"
                >
                    <div
                        v-if="row.emergency_contacts?.length"
                        class="rounded-md border bg-white p-2.5 space-y-1 min-w-0"
                    >
                        <p class="font-semibold text-slate-800">
                            Emergency Contacts ({{
                                row.emergency_contacts.length
                            }})
                        </p>
                        <div
                            v-for="(ec, i) in row.emergency_contacts"
                            :key="i"
                            class="border-t pt-1 first:border-t-0 first:pt-0 break-words"
                        >
                            <span class="font-medium text-slate-900">
                                #{{ i + 1 }} {{ ec.full_name }}
                            </span>
                            ({{ ec.relationship }}) ·
                            <span class="font-mono">{{ ec.phone }}</span>
                            <span
                                v-if="ec.identifier_number"
                                class="font-mono text-slate-600 break-all"
                            >
                                · {{ ec.identifier_type_label || "ID" }}:
                                {{ ec.identifier_number }}
                            </span>
                            <button
                                v-if="ec.photo_file"
                                type="button"
                                class="ml-1.5 text-blue-700 font-medium hover:underline cursor-pointer"
                                @click="
                                    togglePreviewFile(
                                        row.uuid,
                                        ec.photo_file.uuid,
                                    )
                                "
                            >
                                [Preview Photo]
                            </button>
                            <a
                                v-else-if="ec.photo_preview_url"
                                :href="ec.photo_preview_url"
                                target="_blank"
                                rel="noopener"
                                class="ml-1.5 text-blue-700 hover:underline"
                            >
                                [Photo]
                            </a>
                            <p v-if="ec.address" class="text-slate-500">
                                {{ ec.address }}
                            </p>
                        </div>
                    </div>

                    <div
                        v-if="row.references?.length"
                        class="rounded-md border bg-white p-2.5 space-y-1 min-w-0"
                    >
                        <p class="font-semibold text-slate-800">
                            Employee References ({{ row.references.length }})
                        </p>
                        <div
                            v-for="(rf, i) in row.references"
                            :key="i"
                            class="border-t pt-1 first:border-t-0 first:pt-0 break-words"
                        >
                            <span class="font-medium text-slate-900">
                                #{{ i + 1 }} {{ rf.full_name }}
                            </span>
                            ({{ rf.relationship_label }})
                            <span
                                v-if="rf.job_title || rf.company_organization"
                                class="text-slate-600"
                            >
                                · {{ rf.job_title }}
                                <template v-if="rf.company_organization"
                                    >@ {{ rf.company_organization }}</template
                                >
                            </span>
                            <p class="text-slate-500 break-all">
                                {{
                                    [rf.email, rf.phone, rf.known_duration]
                                        .filter(Boolean)
                                        .join(" · ")
                                }}
                            </p>
                        </div>
                    </div>
                </div>

                <!-- Dedicated Inline Document Preview Pane (Images & PDFs) -->
                <IntakeDocumentPreviewPane
                    v-if="
                        activePreviewFileByIntake[row.uuid] &&
                        row.files &&
                        row.files.length > 0
                    "
                    :candidate-name="row.full_legal_name || row.intake_number"
                    :files="row.files"
                    :active-file-uuid="activePreviewFileByIntake[row.uuid]"
                    @select="
                        (fileUuid) =>
                            (activePreviewFileByIntake[row.uuid] = fileUuid)
                    "
                    @close="activePreviewFileByIntake[row.uuid] = null"
                />

                <!-- Action Bar (Clean Wrap, Full Touch Targets on Mobile) -->
                <div
                    v-if="row.status !== 'approved'"
                    class="flex flex-col md:flex-row items-stretch md:items-center gap-2 pt-1 min-w-0"
                >
                    <Input
                        v-model="remarksByUuid[row.uuid]"
                        placeholder="Correction remarks if requesting candidate changes..."
                        class="h-9 sm:h-8 text-xs bg-white flex-1 min-w-0"
                    />
                    <div
                        class="grid grid-cols-2 sm:flex sm:flex-wrap sm:items-center gap-2 shrink-0"
                    >
                        <Button
                            size="sm"
                            class="w-full sm:w-auto"
                            @click="approveIntake(row)"
                        >
                            Approve &amp; Commit
                        </Button>
                        <Button
                            size="sm"
                            variant="outline"
                            class="w-full sm:w-auto"
                            @click="requestChanges(row)"
                        >
                            Request Changes
                        </Button>
                    </div>
                </div>

                <p
                    v-if="row.hr_remarks"
                    class="text-[11px] text-amber-800 bg-amber-50 border border-amber-200 rounded px-2.5 py-1.5 break-words"
                >
                    Last Remarks: {{ row.hr_remarks }}
                </p>
            </div>

            <div
                v-if="pendingOnboardingIntakes.last_page > 1"
                class="flex flex-wrap items-center justify-between gap-2 pt-2 border-t text-slate-600"
            >
                <span>
                    Page {{ pendingOnboardingIntakes.current_page }} of
                    {{ pendingOnboardingIntakes.last_page }} ({{
                        pendingOnboardingIntakes.total
                    }}
                    total)
                </span>
                <div class="flex flex-wrap gap-1">
                    <template
                        v-for="(lnk, i) in pendingOnboardingIntakes.links"
                        :key="i"
                    >
                        <Link
                            v-if="lnk.url"
                            :href="lnk.url"
                            class="px-2.5 py-1.5 sm:py-1 rounded border"
                            :class="
                                lnk.active
                                    ? 'bg-slate-900 text-white'
                                    : 'bg-white text-slate-700 hover:bg-slate-100'
                            "
                            v-html="lnk.label"
                        />
                    </template>
                </div>
            </div>
        </CardContent>
    </Card>
</template>
