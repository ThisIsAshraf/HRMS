<script setup lang="ts">
import { computed, ref, watch } from "vue";
import { Link, router, useForm } from "@inertiajs/vue3";
import { Download, Eye, FileText, X } from "@lucide/vue";
import FileDropzone from "@/components/FileDropzone.vue";
import { useDateTimeFormat } from "@/composables/useDateTimeFormat";
import { Button } from "@/components/ui/button";
import { Input } from "@/components/ui/input";
import { Label } from "@/components/ui/label";
import { Badge } from "@/components/ui/badge";

export interface EssDocumentItem {
    uuid: string;
    document_type_id?: number;
    type_name: string;
    title: string;
    document_number?: string | null;
    expiry_date: string | null;
    notes?: string | null;
    verification_status?: string;
    verification_label?: string;
    current_version_number?: number;
    original_filename?: string | null;
    mime_type?: string | null;
    file_size_bytes?: number;
    uploaded_at?: string | null;
    has_file?: boolean;
    can_preview_inline?: boolean;
    preview_url?: string | null;
    download_url?: string | null;
}

export interface PaginatedDocuments {
    data: EssDocumentItem[];
    current_page: number;
    last_page: number;
    per_page?: number;
    from?: number | null;
    to?: number | null;
    total: number;
    links: Array<{ url: string | null; label: string; active: boolean }>;
}

const props = defineProps<{
    myEmployment: { id: number; uuid: string } | null;
    documentTypes: Array<{ id: number; code: string; name: string }>;
    myDocuments?: PaginatedDocuments | null;
    docFilters?: {
        doc_q?: string;
        doc_type_id?: string;
        doc_status?: string;
    };
}>();

const { formatDate, formatDateTime } = useDateTimeFormat();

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

const searchQuery = ref(props.docFilters?.doc_q ?? "");
const typeFilter = ref(props.docFilters?.doc_type_id ?? "");
const statusFilter = ref(props.docFilters?.doc_status ?? "");
const activePreviewUuid = ref<string | null>(null);

watch(
    () => props.docFilters,
    (next) => {
        if (!next) return;
        searchQuery.value = next.doc_q ?? "";
        typeFilter.value = next.doc_type_id ?? "";
        statusFilter.value = next.doc_status ?? "";
    },
);

const activePreviewDoc = computed<EssDocumentItem | null>(() => {
    if (!activePreviewUuid.value || !props.myDocuments?.data) {
        return null;
    }
    return (
        props.myDocuments.data.find((d) => d.uuid === activePreviewUuid.value) ??
        null
    );
});

const applyFilters = (): void => {
    activePreviewUuid.value = null;
    router.get(
        "/ess",
        {
            doc_q: searchQuery.value.trim() || undefined,
            doc_type_id: typeFilter.value || undefined,
            doc_status: statusFilter.value || undefined,
        },
        { preserveState: true, preserveScroll: true, replace: true },
    );
};

const clearFilters = (): void => {
    searchQuery.value = "";
    typeFilter.value = "";
    statusFilter.value = "";
    applyFilters();
};

const hasActiveFilters = computed(
    () =>
        searchQuery.value.trim() !== "" ||
        typeFilter.value !== "" ||
        statusFilter.value !== "",
);

const togglePreview = (doc: EssDocumentItem): void => {
    if (!doc.has_file) return;
    if (!doc.can_preview_inline && doc.download_url) {
        window.open(doc.download_url, "_blank", "noopener");
        return;
    }
    activePreviewUuid.value =
        activePreviewUuid.value === doc.uuid ? null : doc.uuid;
};

const isImageDoc = (doc: EssDocumentItem): boolean => {
    const mime = (doc.mime_type ?? "").toLowerCase();
    return mime.startsWith("image/");
};

const isPdfDoc = (doc: EssDocumentItem): boolean => {
    const mime = (doc.mime_type ?? "").toLowerCase();
    const name = (doc.original_filename ?? "").toLowerCase();
    return mime === "application/pdf" || name.endsWith(".pdf");
};

const formatFileSize = (bytes?: number): string => {
    const n = Number(bytes ?? 0);
    if (n <= 0) return "";
    if (n < 1024) return `${n} B`;
    if (n < 1024 * 1024) return `${(n / 1024).toFixed(1)} KB`;
    return `${(n / (1024 * 1024)).toFixed(2)} MB`;
};

const statusBadgeClasses = (status?: string): string => {
    const s = (status ?? "pending").toLowerCase();
    if (s === "verified" || s === "approved") {
        return "bg-emerald-600 text-white border-emerald-700 hover:bg-emerald-600";
    }
    if (s === "rejected" || s === "expired") {
        return "bg-rose-600 text-white border-rose-700 hover:bg-rose-600";
    }
    return "bg-amber-50 text-amber-800 border-amber-300";
};

const submitUpload = (): void => {
    docForm.post("/ess/profile/documents", {
        forceFormData: true,
        preserveScroll: true,
        preserveState: true,
        onSuccess: () => {
            docForm.reset("title", "expiry_date", "file");
        },
    });
};
</script>

<template>
    <div class="grid grid-cols-1 lg:grid-cols-12 gap-5 min-w-0">
        <!-- Left: Upload New Personal Document -->
        <div
            class="lg:col-span-5 rounded-lg border border-slate-200 bg-slate-50/40 p-3.5 space-y-3 min-w-0 h-fit"
        >
            <div class="space-y-0.5">
                <p class="font-semibold text-sm text-slate-900">
                    Upload Personal Document
                </p>
                <p class="text-[11px] text-slate-500">
                    Upload passports, NID, certificates, or supporting records
                    directly to your encrypted vault.
                </p>
            </div>

            <form class="space-y-3" @submit.prevent="submitUpload">
                <div class="min-w-0">
                    <Label>Document Category *</Label>
                    <select
                        v-model="docForm.document_type_id"
                        class="mt-1 w-full min-w-0 rounded-md border border-slate-300 px-2.5 py-2 bg-white text-xs"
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

                <div class="min-w-0">
                    <Label>Document Title *</Label>
                    <Input
                        v-model="docForm.title"
                        placeholder="e.g. Passport / NID"
                        required
                        class="mt-1 bg-white"
                    />
                </div>

                <div class="min-w-0">
                    <Label>Expiry Date (Optional)</Label>
                    <Input
                        v-model="docForm.expiry_date"
                        type="date"
                        class="mt-1 bg-white"
                    />
                </div>

                <div class="min-w-0">
                    <FileDropzone
                        v-model="docForm.file"
                        accept=".pdf,.jpg,.jpeg,.png,.doc,.docx"
                        compact
                        label="Attach File *"
                        required
                    />
                </div>

                <Button
                    type="submit"
                    class="w-full"
                    :disabled="
                        docForm.processing || !docForm.file || !myEmployment
                    "
                >
                    Upload Document
                </Button>
            </form>
        </div>

        <!-- Right: My Submitted & Approved Documents Vault -->
        <div
            class="lg:col-span-7 rounded-lg border border-slate-200 bg-white p-3.5 space-y-3 min-w-0"
        >
            <div class="flex flex-wrap items-center justify-between gap-2">
                <div class="min-w-0">
                    <p class="font-semibold text-sm text-slate-900">
                        My Submitted &amp; Approved Documents ({{
                            myDocuments?.total ?? 0
                        }})
                    </p>
                    <p class="text-[11px] text-slate-500">
                        View, preview, and download onboarding documents
                        approved by HR / Global Admin and files you uploaded.
                    </p>
                </div>
                <button
                    v-if="hasActiveFilters"
                    type="button"
                    class="text-[11px] font-medium text-blue-700 hover:underline cursor-pointer"
                    @click="clearFilters"
                >
                    Clear filters
                </button>
            </div>

            <!-- Filter Bar -->
            <form
                class="grid grid-cols-1 sm:grid-cols-3 gap-2"
                @submit.prevent="applyFilters"
            >
                <select
                    v-model="typeFilter"
                    class="h-9 sm:h-8 w-full min-w-0 rounded-md border border-slate-300 px-2 bg-white text-xs"
                    @change="applyFilters"
                >
                    <option value="">All Document Types</option>
                    <option
                        v-for="dt in documentTypes"
                        :key="dt.id"
                        :value="String(dt.id)"
                    >
                        {{ dt.name }}
                    </option>
                </select>
                <select
                    v-model="statusFilter"
                    class="h-9 sm:h-8 w-full min-w-0 rounded-md border border-slate-300 px-2 bg-white text-xs"
                    @change="applyFilters"
                >
                    <option value="">All Statuses</option>
                    <option value="verified">Verified</option>
                    <option value="pending">Pending</option>
                    <option value="rejected">Rejected</option>
                </select>
                <div class="flex gap-1.5 min-w-0">
                    <Input
                        v-model="searchQuery"
                        placeholder="Search title or type..."
                        class="h-9 sm:h-8 flex-1 min-w-0 text-xs"
                    />
                    <Button
                        type="submit"
                        size="sm"
                        variant="outline"
                        class="h-9 sm:h-8 shrink-0"
                    >
                        Filter
                    </Button>
                </div>
            </form>

            <!-- Empty State -->
            <div
                v-if="!myDocuments || myDocuments.data.length === 0"
                class="rounded-lg border border-dashed border-slate-300 bg-slate-50 p-6 text-center space-y-1.5 text-xs text-slate-500"
            >
                <FileText class="w-6 h-6 mx-auto text-slate-400" />
                <p class="font-medium text-slate-700">
                    {{
                        hasActiveFilters
                            ? "No documents match your filter."
                            : "No submitted or approved documents in your vault yet."
                    }}
                </p>
                <p v-if="!hasActiveFilters" class="text-[11px]">
                    Documents approved from your onboarding packet or uploaded
                    on the left will appear here automatically.
                </p>
            </div>

            <!-- Documents List -->
            <div v-else class="space-y-2.5 min-w-0">
                <div
                    v-for="doc in myDocuments.data"
                    :key="doc.uuid"
                    class="rounded-lg border p-3 space-y-2 min-w-0 transition-colors"
                    :class="
                        activePreviewUuid === doc.uuid
                            ? 'bg-slate-50 border-slate-400'
                            : 'bg-white border-slate-200 hover:bg-slate-50/60'
                    "
                >
                    <div
                        class="flex flex-col sm:flex-row sm:items-start justify-between gap-2 min-w-0"
                    >
                        <div class="space-y-0.5 min-w-0">
                            <p
                                class="font-semibold text-xs sm:text-sm text-slate-900 break-words"
                            >
                                {{ doc.title }}
                                <span
                                    class="font-normal text-slate-500 text-xs"
                                >
                                    ({{ doc.type_name }})
                                </span>
                            </p>
                            <p class="text-[11px] text-slate-500 break-words">
                                <span class="font-mono font-medium"
                                    >v{{ doc.current_version_number ?? 1 }}</span
                                >
                                <span v-if="doc.document_number">
                                    · No: {{ doc.document_number }}
                                </span>
                                <span>
                                    · Expiry:
                                    {{
                                        doc.expiry_date
                                            ? formatDate(doc.expiry_date)
                                            : "No Expiry"
                                    }}
                                </span>
                                <span v-if="doc.original_filename">
                                    · {{ doc.original_filename }}
                                </span>
                                <span v-if="formatFileSize(doc.file_size_bytes)">
                                    ({{ formatFileSize(doc.file_size_bytes) }})
                                </span>
                            </p>
                            <p
                                v-if="doc.uploaded_at"
                                class="text-[10px] text-slate-400"
                            >
                                Stored {{ formatDateTime(doc.uploaded_at) }}
                            </p>
                        </div>

                        <Badge
                            variant="outline"
                            class="w-fit shrink-0 capitalize text-[10px]"
                            :class="statusBadgeClasses(doc.verification_status)"
                        >
                            {{ doc.verification_label ?? doc.verification_status ?? "pending" }}
                        </Badge>
                    </div>

                    <div
                        v-if="doc.has_file"
                        class="flex flex-wrap items-center gap-1.5 pt-0.5"
                    >
                        <Button
                            v-if="doc.can_preview_inline"
                            type="button"
                            size="sm"
                            :variant="
                                activePreviewUuid === doc.uuid
                                    ? 'default'
                                    : 'outline'
                            "
                            class="h-8 sm:h-7 px-2.5 text-[11px]"
                            @click="togglePreview(doc)"
                        >
                            <Eye class="w-3.5 h-3.5 mr-1" />
                            {{
                                activePreviewUuid === doc.uuid
                                    ? "Hide Preview"
                                    : `Preview v${doc.current_version_number ?? 1}`
                            }}
                        </Button>

                        <a
                            v-if="doc.download_url"
                            :href="doc.download_url"
                            class="inline-flex items-center justify-center rounded-md border border-emerald-300 bg-emerald-50 text-emerald-800 hover:bg-emerald-100 font-medium h-8 sm:h-7 px-2.5 text-[11px]"
                        >
                            <Download class="w-3.5 h-3.5 mr-1" />
                            Download v{{ doc.current_version_number ?? 1 }}
                        </a>

                        <a
                            v-if="doc.can_preview_inline && doc.preview_url"
                            :href="doc.preview_url"
                            target="_blank"
                            rel="noopener"
                            class="text-[11px] font-medium text-blue-700 hover:underline px-1.5"
                        >
                            Open in New Tab →
                        </a>
                    </div>

                    <p
                        v-else
                        class="text-[11px] text-amber-700 bg-amber-50 border border-amber-200 rounded px-2 py-1"
                    >
                        File attachment unavailable — please ask HR to re-attach
                        or upload a new copy.
                    </p>
                </div>
            </div>

            <!-- Inline Document Preview Pane (Images & PDFs) -->
            <div
                v-if="activePreviewDoc && activePreviewDoc.preview_url"
                class="rounded-lg border border-slate-300 bg-slate-50 p-3 space-y-2.5 min-w-0 overflow-hidden"
            >
                <div
                    class="flex flex-wrap items-center justify-between gap-2 pb-2 border-b border-slate-200"
                >
                    <div class="min-w-0">
                        <p class="font-semibold text-xs text-slate-900 truncate">
                            Preview: {{ activePreviewDoc.title }}
                            <span
                                v-if="activePreviewDoc.original_filename"
                                class="font-normal text-slate-500"
                            >
                                — {{ activePreviewDoc.original_filename }}
                            </span>
                        </p>
                    </div>
                    <div class="flex flex-wrap items-center gap-1.5 shrink-0">
                        <a
                            :href="activePreviewDoc.preview_url"
                            target="_blank"
                            rel="noopener"
                            class="px-2 py-1 rounded border border-slate-300 bg-white text-[11px] font-medium text-blue-700 hover:bg-slate-100"
                        >
                            Open Full Size
                        </a>
                        <a
                            v-if="activePreviewDoc.download_url"
                            :href="activePreviewDoc.download_url"
                            class="px-2 py-1 rounded border border-emerald-300 bg-emerald-50 text-[11px] font-medium text-emerald-800 hover:bg-emerald-100"
                        >
                            Download
                        </a>
                        <button
                            type="button"
                            class="p-1 rounded border border-slate-300 bg-white text-slate-600 hover:text-slate-900 cursor-pointer"
                            title="Close preview"
                            @click="activePreviewUuid = null"
                        >
                            <X class="w-3.5 h-3.5" />
                        </button>
                    </div>
                </div>

                <img
                    v-if="isImageDoc(activePreviewDoc)"
                    :src="activePreviewDoc.preview_url"
                    :alt="activePreviewDoc.title"
                    class="max-h-[480px] max-w-full mx-auto rounded border bg-white object-contain"
                />
                <iframe
                    v-else-if="isPdfDoc(activePreviewDoc)"
                    :src="activePreviewDoc.preview_url"
                    class="w-full h-[520px] rounded border bg-white"
                    :title="activePreviewDoc.title"
                />
                <div
                    v-else
                    class="p-5 text-center text-xs text-slate-600 bg-white rounded border space-y-2"
                >
                    <p>Inline preview is not supported for this file type.</p>
                    <a
                        v-if="activePreviewDoc.download_url"
                        :href="activePreviewDoc.download_url"
                        class="inline-block px-3 py-1.5 rounded bg-slate-900 text-white font-medium"
                    >
                        Download File
                    </a>
                </div>
            </div>

            <!-- Pagination Footer -->
            <div
                v-if="myDocuments && myDocuments.last_page > 1"
                class="flex flex-wrap items-center justify-between gap-2 pt-2 border-t text-[11px] text-slate-600"
            >
                <span>
                    Showing {{ myDocuments.from ?? 1 }}–{{
                        myDocuments.to ?? myDocuments.data.length
                    }}
                    of {{ myDocuments.total }} · Page
                    {{ myDocuments.current_page }} of
                    {{ myDocuments.last_page }}
                </span>
                <div class="flex flex-wrap gap-1">
                    <template v-for="(lnk, i) in myDocuments.links" :key="i">
                        <Link
                            v-if="lnk.url"
                            :href="lnk.url"
                            preserve-state
                            preserve-scroll
                            class="px-2.5 py-1 rounded border"
                            :class="
                                lnk.active
                                    ? 'bg-slate-900 text-white border-slate-900'
                                    : 'bg-white text-slate-700 hover:bg-slate-100'
                            "
                            v-html="lnk.label"
                        />
                    </template>
                </div>
            </div>
        </div>
    </div>
</template>
