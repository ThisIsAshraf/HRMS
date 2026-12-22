<script setup lang="ts">
import { onMounted, ref } from "vue";
import { Link, router } from "@inertiajs/vue3";
import { Card, CardContent, CardHeader, CardTitle } from "@/components/ui/card";
import { Input } from "@/components/ui/input";
import { Button } from "@/components/ui/button";

export interface IntakeFileItem {
    uuid: string;
    file_category: string;
    original_name: string;
    mime_type: string;
    size_bytes: number;
    preview_url: string;
    download_url: string;
}

export interface IntakeRow {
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
    phone?: string;
    address?: string;
    id_type: string;
    id_number?: string;
    bank_name: string;
    account_holder_name?: string;
    account_number?: string;
    routing_swift?: string;
    file_count: number;
    files?: IntakeFileItem[];
    emergency_contacts?: Array<{
        full_name: string;
        relationship: string;
        phone: string;
        address: string;
        identifier_type_label: string;
        identifier_number: string;
        photo_file?: IntakeFileItem | null;
    }>;
    references?: Array<{
        full_name: string;
        relationship_label: string;
        company_organization: string;
        job_title: string;
        email: string;
        phone: string;
        known_duration: string;
        notes: string;
    }>;
    employment_id: number | null;
}

const props = defineProps<{
    onboardingIntakes?: {
        total?: number;
        data?: IntakeRow[];
        links?: Array<{ url: string | null; label: string; active: boolean }>;
    };
}>();

const params = new URLSearchParams(window.location.search);
const searchQuery = ref(params.get("intake_search") || "");
const statusFilter = ref(params.get("intake_status") || "");
const activeRow = ref<IntakeRow | null>(null);
const previewFile = ref<IntakeFileItem | null>(null);
const remarksText = ref("");
const processing = ref(false);

const applyFilters = (): void => {
    router.get(
        "/recruitment",
        {
            intake_search: searchQuery.value.trim() || undefined,
            intake_status: statusFilter.value || undefined,
        },
        { preserveState: true, preserveScroll: true, replace: true },
    );
};

const openReview = (row: IntakeRow): void => {
    activeRow.value = row;
    remarksText.value = row.hr_remarks || "";
    previewFile.value = row.files?.[0] ?? null;
};

const approveRow = (row: IntakeRow): void => {
    processing.value = true;
    router.post(
        `/recruitment/onboarding-intakes/${row.uuid}/approve`,
        {},
        {
            preserveScroll: true,
            onFinish: () => {
                processing.value = false;
                activeRow.value = null;
            },
        },
    );
};

const requestChanges = (row: IntakeRow): void => {
    const remarks = remarksText.value.trim();
    if (remarks.length < 3) return;
    processing.value = true;
    router.post(
        `/recruitment/onboarding-intakes/${row.uuid}/request-changes`,
        { hr_remarks: remarks },
        {
            preserveScroll: true,
            onFinish: () => {
                processing.value = false;
                activeRow.value = null;
            },
        },
    );
};

onMounted(() => {
    const targetUuid = params.get("intake");
    if (targetUuid && props.onboardingIntakes?.data?.length) {
        const match = props.onboardingIntakes.data.find(
            (r) => r.uuid === targetUuid,
        );
        if (match) openReview(match);
    }
});
</script>

<template>
    <Card class="mt-4">
        <CardHeader
            class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-2"
        >
            <CardTitle class="text-base">
                Onboarding Intake Submissions &amp; HR Review ({{
                    onboardingIntakes?.total ?? 0
                }})
            </CardTitle>
            <div class="flex flex-wrap items-center gap-2">
                <Input
                    v-model="searchQuery"
                    placeholder="Search name, email, bank, ID..."
                    class="h-8 w-56 text-xs"
                    @keydown.enter="applyFilters"
                />
                <select
                    v-model="statusFilter"
                    class="h-8 rounded-md border border-slate-300 px-2 text-xs"
                    @change="applyFilters"
                >
                    <option value="">All Statuses</option>
                    <option value="submitted_for_review">
                        Submitted for Review
                    </option>
                    <option value="changes_requested">Changes Requested</option>
                    <option value="approved">Approved</option>
                    <option value="pending_candidate">Pending Candidate</option>
                </select>
                <Button
                    type="button"
                    size="sm"
                    variant="outline"
                    class="h-8 text-xs"
                    @click="applyFilters"
                >
                    Filter
                </Button>
            </div>
        </CardHeader>

        <CardContent class="space-y-3 text-xs">
            <div
                v-if="!onboardingIntakes?.data?.length"
                class="text-slate-500 py-4 text-center"
            >
                No onboarding intake submissions found.
            </div>

            <div
                v-for="row in onboardingIntakes?.data ?? []"
                :key="row.uuid"
                class="border rounded-lg p-3 flex flex-wrap items-center justify-between gap-3"
            >
                <div>
                    <p class="font-semibold text-sm flex items-center gap-2">
                        <span>{{
                            row.full_legal_name || "Pending Candidate"
                        }}</span>
                        <span
                            class="px-2 py-0.5 rounded text-[10px] uppercase font-medium"
                            :class="{
                                'bg-emerald-100 text-emerald-800':
                                    row.status === 'approved',
                                'bg-sky-100 text-sky-800':
                                    row.status === 'submitted_for_review',
                                'bg-amber-100 text-amber-800':
                                    row.status === 'changes_requested',
                                'bg-slate-100 text-slate-700':
                                    row.status === 'pending_candidate',
                            }"
                        >
                            {{ row.status.replaceAll("_", " ") }}
                        </span>
                    </p>
                    <p class="text-slate-500 mt-0.5">
                        {{ row.personal_email }} · ID: {{ row.id_type }} · Bank:
                        {{ row.bank_name || "—" }} · EC:
                        {{ row.emergency_contacts?.length ?? 0 }} · Refs:
                        {{ row.references?.length ?? 0 }} · Files:
                        {{ row.file_count }}
                    </p>
                    <p v-if="row.hr_remarks" class="text-amber-700 mt-1">
                        Remarks: {{ row.hr_remarks }}
                    </p>
                </div>

                <div class="flex flex-wrap items-center gap-2">
                    <Button
                        type="button"
                        size="sm"
                        variant="outline"
                        class="h-7 text-xs"
                        @click="openReview(row)"
                    >
                        Review &amp; Preview Files
                    </Button>
                    <Link
                        v-if="row.status === 'approved' && row.employment_id"
                        :href="`/employees/${row.employment_id}`"
                        class="px-2.5 py-1 rounded bg-slate-900 text-white text-xs"
                    >
                        View Employee Profile
                    </Link>
                    <a
                        :href="row.intake_url"
                        target="_blank"
                        class="underline text-sky-700"
                    >
                        Public Form
                    </a>
                </div>
            </div>

            <div
                v-if="(onboardingIntakes?.links?.length ?? 0) > 3"
                class="flex flex-wrap items-center justify-end gap-1 pt-2"
            >
                <template
                    v-for="(link, idx) in onboardingIntakes?.links ?? []"
                    :key="idx"
                >
                    <Link
                        v-if="link.url"
                        :href="link.url"
                        preserve-scroll
                        class="px-2.5 py-1 rounded border text-xs"
                        :class="
                            link.active
                                ? 'bg-slate-900 text-white border-slate-900'
                                : 'bg-white text-slate-700'
                        "
                        v-html="link.label"
                    />
                    <span
                        v-else
                        class="px-2.5 py-1 text-slate-400 text-xs"
                        v-html="link.label"
                    />
                </template>
            </div>
        </CardContent>
    </Card>

    <!-- HR Review & Attachment Preview Modal -->
    <div
        v-if="activeRow"
        class="fixed inset-0 z-50 bg-black/60 flex items-center justify-center p-4"
        @click.self="activeRow = null"
    >
        <div
            class="bg-white rounded-xl shadow-2xl w-full max-w-6xl max-h-[92vh] overflow-y-auto p-5 space-y-4 text-xs"
        >
            <div class="flex items-center justify-between border-b pb-3">
                <div>
                    <h3 class="text-base font-semibold">
                        HR Onboarding Review — {{ activeRow.full_legal_name }}
                    </h3>
                    <p class="text-slate-500">
                        Status:
                        {{
                            activeRow.status.replaceAll("_", " ").toUpperCase()
                        }}
                        <span v-if="activeRow.submitted_at">
                            · Submitted: {{ activeRow.submitted_at }}</span
                        >
                    </p>
                </div>
                <Button
                    type="button"
                    size="sm"
                    variant="outline"
                    @click="activeRow = null"
                    >Close</Button
                >
            </div>

            <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                <div class="space-y-3">
                    <div class="border rounded-lg p-3 space-y-1">
                        <p class="font-semibold text-slate-900">
                            Personal &amp; Identity
                        </p>
                        <p>
                            <strong>Email:</strong>
                            {{ activeRow.personal_email }}
                        </p>
                        <p>
                            <strong>Phone:</strong>
                            {{ activeRow.phone || "—" }}
                        </p>
                        <p>
                            <strong>Address:</strong>
                            {{ activeRow.address || "—" }}
                        </p>
                        <p>
                            <strong>ID Type:</strong> {{ activeRow.id_type }} ·
                            <strong>Number:</strong>
                            {{ activeRow.id_number || "—" }}
                        </p>
                    </div>

                    <div
                        v-if="activeRow.emergency_contacts?.length"
                        class="border rounded-lg p-3 space-y-2"
                    >
                        <p class="font-semibold text-slate-900">
                            Emergency Contacts ({{
                                activeRow.emergency_contacts.length
                            }})
                        </p>
                        <div
                            v-for="(ec, i) in activeRow.emergency_contacts"
                            :key="i"
                            class="rounded border bg-slate-50 p-2 space-y-0.5"
                        >
                            <div
                                class="flex items-center justify-between gap-2"
                            >
                                <span class="font-semibold text-slate-900">
                                    #{{ i + 1 }} {{ ec.full_name }} ({{
                                        ec.relationship
                                    }})
                                </span>
                                <button
                                    v-if="ec.photo_file"
                                    type="button"
                                    class="text-sky-700 underline"
                                    @click="previewFile = ec.photo_file"
                                >
                                    Preview Photo
                                </button>
                            </div>
                            <p>
                                <strong>Phone:</strong> {{ ec.phone }}
                                <span v-if="ec.identifier_number">
                                    ·
                                    <strong>{{
                                        ec.identifier_type_label || "ID"
                                    }}:</strong>
                                    <span class="font-mono">{{
                                        ec.identifier_number
                                    }}</span>
                                </span>
                            </p>
                            <p v-if="ec.address">
                                <strong>Address:</strong> {{ ec.address }}
                            </p>
                        </div>
                    </div>

                    <div
                        v-if="activeRow.references?.length"
                        class="border rounded-lg p-3 space-y-2"
                    >
                        <p class="font-semibold text-slate-900">
                            Employee References ({{
                                activeRow.references.length
                            }})
                        </p>
                        <div
                            v-for="(rf, i) in activeRow.references"
                            :key="i"
                            class="rounded border bg-slate-50 p-2 space-y-0.5"
                        >
                            <p class="font-semibold text-slate-900">
                                #{{ i + 1 }} {{ rf.full_name }} ({{
                                    rf.relationship_label
                                }})
                            </p>
                            <p v-if="rf.job_title || rf.company_organization">
                                {{ rf.job_title }}
                                <span v-if="rf.company_organization"
                                    >@ {{ rf.company_organization }}</span
                                >
                                <span v-if="rf.known_duration">
                                    · Known {{ rf.known_duration }}</span
                                >
                            </p>
                            <p>
                                {{
                                    [rf.email, rf.phone]
                                        .filter(Boolean)
                                        .join(" · ")
                                }}
                            </p>
                            <p v-if="rf.notes" class="text-slate-600">
                                {{ rf.notes }}
                            </p>
                        </div>
                    </div>

                    <div class="border rounded-lg p-3 space-y-1">
                        <p class="font-semibold text-slate-900">
                            Salary Banking Details
                        </p>
                        <p>
                            <strong>Bank:</strong>
                            {{ activeRow.bank_name || "—" }}
                        </p>
                        <p>
                            <strong>Account Holder:</strong>
                            {{ activeRow.account_holder_name || "—" }}
                        </p>
                        <p>
                            <strong>Account Number:</strong>
                            {{ activeRow.account_number || "—" }}
                        </p>
                        <p>
                            <strong>Routing / SWIFT:</strong>
                            {{ activeRow.routing_swift || "—" }}
                        </p>
                    </div>

                    <div class="border rounded-lg p-3 space-y-2">
                        <p class="font-semibold text-slate-900">
                            Uploaded Attachments ({{
                                activeRow.files?.length ?? 0
                            }})
                        </p>
                        <div
                            v-for="f in activeRow.files ?? []"
                            :key="f.uuid"
                            class="flex items-center justify-between gap-2 p-2 rounded border"
                            :class="
                                previewFile?.uuid === f.uuid
                                    ? 'border-sky-500 bg-sky-50'
                                    : 'border-slate-200'
                            "
                        >
                            <div class="truncate">
                                <span class="font-medium uppercase"
                                    >{{ f.file_category }}:</span
                                >
                                {{ f.original_name }}
                            </div>
                            <div class="flex items-center gap-2 shrink-0">
                                <button
                                    type="button"
                                    class="text-sky-700 underline"
                                    @click="previewFile = f"
                                >
                                    Preview
                                </button>
                                <a
                                    :href="f.download_url"
                                    class="text-slate-700 underline"
                                    >Download</a
                                >
                            </div>
                        </div>
                    </div>

                    <div
                        v-if="activeRow.status !== 'approved'"
                        class="border rounded-lg p-3 space-y-2"
                    >
                        <label class="font-semibold block"
                            >HR Remarks (Required to Request Changes)</label
                        >
                        <textarea
                            v-model="remarksText"
                            rows="2"
                            placeholder="Explain what needs correction..."
                            class="w-full rounded-md border border-slate-300 p-2 text-xs"
                        />
                        <div class="flex flex-wrap items-center gap-2 pt-1">
                            <Button
                                type="button"
                                size="sm"
                                class="bg-emerald-600 hover:bg-emerald-700 text-white"
                                :disabled="processing"
                                @click="approveRow(activeRow)"
                            >
                                Approve &amp; Notify Employee
                            </Button>
                            <Button
                                type="button"
                                size="sm"
                                class="bg-amber-600 hover:bg-amber-700 text-white"
                                :disabled="
                                    processing || remarksText.trim().length < 3
                                "
                                @click="requestChanges(activeRow)"
                            >
                                Request Changes
                            </Button>
                        </div>
                    </div>

                    <div
                        v-else
                        class="border border-emerald-200 bg-emerald-50 rounded-lg p-3 flex items-center justify-between"
                    >
                        <span class="text-emerald-800 font-medium"
                            >Approved &amp; committed to HRMS.</span
                        >
                        <Link
                            v-if="activeRow.employment_id"
                            :href="`/employees/${activeRow.employment_id}`"
                            class="px-3 py-1 rounded bg-slate-900 text-white"
                        >
                            View Employee Profile
                        </Link>
                    </div>
                </div>

                <!-- Inline Attachment Preview Pane -->
                <div
                    class="border rounded-lg p-3 bg-slate-50 flex flex-col min-h-[380px]"
                >
                    <div class="flex items-center justify-between mb-2">
                        <p class="font-semibold text-slate-900">
                            Attachment Preview
                            <span
                                v-if="previewFile"
                                class="font-normal text-slate-500"
                                >({{ previewFile.original_name }})</span
                            >
                        </p>
                        <a
                            v-if="previewFile"
                            :href="previewFile.preview_url"
                            target="_blank"
                            class="text-sky-700 underline"
                        >
                            Open Full Tab
                        </a>
                    </div>
                    <div
                        v-if="!previewFile"
                        class="flex-1 flex items-center justify-center text-slate-400"
                    >
                        Select a file on the left to preview.
                    </div>
                    <img
                        v-else-if="previewFile.mime_type.startsWith('image/')"
                        :src="previewFile.preview_url"
                        :alt="previewFile.original_name"
                        class="max-h-[460px] w-full object-contain rounded border bg-white"
                    />
                    <iframe
                        v-else
                        :src="previewFile.preview_url"
                        class="w-full flex-1 min-h-[420px] rounded border bg-white"
                    />
                </div>
            </div>
        </div>
    </div>
</template>
