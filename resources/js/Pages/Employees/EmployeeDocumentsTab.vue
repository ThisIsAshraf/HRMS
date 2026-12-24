<script setup lang="ts">
import { computed, nextTick, onBeforeUnmount, ref, watch } from "vue";
import { router, useForm, usePage } from "@inertiajs/vue3";
import FileDropzone from "@/components/FileDropzone.vue";
import { useDateTimeFormat } from "@/composables/useDateTimeFormat";
import { Button } from "@/components/ui/button";
import { Input } from "@/components/ui/input";
import { Badge } from "@/components/ui/badge";
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from "@/components/ui/card";

const props = defineProps<{
    employmentUuid: string;
    documents: any[];
    docTypes: any[];
    docForm: any;
    perPage?: number;
}>();

const inertiaPage = usePage();
const { formatDate } = useDateTimeFormat();
const configuredPerPage = computed(() => {
    const shared = Number(((inertiaPage.props as any)?.siteSettings?.pagination_per_page ?? (inertiaPage.props as any)?.systemSettings?.pagination_per_page) || 0);
    return props.perPage || (shared > 0 ? shared : 15);
});

const search = ref("");
const typeFilter = ref<string>("all");
const statusFilter = ref("all");
const page = ref(1);
const pageSize = ref<number>(configuredPerPage.value);

watch(configuredPerPage, (val) => {
    if (val > 0) pageSize.value = val;
});

const hasActiveFilters = computed(
    () => typeFilter.value !== "all" || statusFilter.value !== "all" || search.value.trim() !== "",
);

// Resolve document's type id reliably (supports either document_type_id or document_type_name from backend)
const resolveDocTypeId = (doc: any): number | null => {
    if (doc?.document_type_id !== undefined && doc?.document_type_id !== null && doc?.document_type_id !== "") {
        return Number(doc.document_type_id);
    }
    const match = (props.docTypes ?? []).find((dt) => dt.name === doc?.document_type_name);
    return match ? Number(match.id) : null;
};

const selectedUploadType = computed(() => {
    const id = Number(props.docForm?.document_type_id);
    if (!id) return null;
    return (props.docTypes ?? []).find((dt) => Number(dt.id) === id) ?? null;
});

const matchingVaultDocs = computed(() => {
    const selectedId = Number(props.docForm?.document_type_id);
    if (!selectedId) return [];
    return (props.documents ?? []).filter((d) => resolveDocTypeId(d) === selectedId);
});

const isMatchingUploadType = (doc: any): boolean => {
    const selectedId = Number(props.docForm?.document_type_id);
    if (!selectedId) return false;
    return resolveDocTypeId(doc) === selectedId;
};

// Preview state (authenticated fetch -> Blob Object URL so it never triggers auto-download)
const previewLoading = ref(false);
const previewError = ref<string | null>(null);
const previewFrameRef = ref<HTMLIFrameElement | null>(null);
const previewDoc = ref<{
    docUuid: string;
    title: string;
    versionUuid: string;
    previewApiUrl: string;
    downloadUrl: string;
    blobUrl: string;
    mimeType: string;
    filename: string;
} | null>(null);

// Inline Edit metadata state
const editingDocUuid = ref<string | null>(null);
const editForm = useForm({
    document_type_id: "" as number | string,
    title: "",
    expiry_date: "",
});

// New Version upload state
const versionUploadUuid = ref<string | null>(null);
const versionForm = useForm({
    expiry_date: "",
    file: null as File | null,
});

const revokeCurrentBlob = () => {
    if (previewDoc.value?.blobUrl) {
        URL.revokeObjectURL(previewDoc.value.blobUrl);
    }
};

const closePreview = () => {
    revokeCurrentBlob();
    previewDoc.value = null;
    previewError.value = null;
};

onBeforeUnmount(() => {
    revokeCurrentBlob();
});

const filtered = computed(() => {
    const q = search.value.trim().toLowerCase();
    return (props.documents ?? []).filter((d) => {
        if (typeFilter.value !== "all" && resolveDocTypeId(d) !== Number(typeFilter.value)) {
            return false;
        }
        if (statusFilter.value !== "all" && d.verification_status !== statusFilter.value) {
            return false;
        }
        if (!q) return true;
        return `${d.title} ${d.document_type_name} ${d.masked_document_number ?? ""} ${d.verification_status}`
            .toLowerCase()
            .includes(q);
    });
});

// Automatically close preview if the previewed document is filtered out of the vault
watch(filtered, (list) => {
    if (previewDoc.value && !list.some((d) => d.uuid === previewDoc.value?.docUuid)) {
        closePreview();
    }
});

const totalPages = computed(() => Math.max(1, Math.ceil(filtered.value.length / pageSize.value)));
const paged = computed(() => {
    const safePage = Math.min(Math.max(1, page.value), totalPages.value);
    const start = (safePage - 1) * pageSize.value;
    return filtered.value.slice(start, start + pageSize.value);
});

const rangeStart = computed(() => (filtered.value.length === 0 ? 0 : (page.value - 1) * pageSize.value + 1));
const rangeEnd = computed(() => Math.min(filtered.value.length, page.value * pageSize.value));

const jumpToExistingVersionUpload = async (targetDoc: any) => {
    if (!targetDoc) return;
    const idxInFiltered = filtered.value.findIndex((d) => d.uuid === targetDoc.uuid);
    if (idxInFiltered === -1) {
        typeFilter.value = "all";
        statusFilter.value = "all";
        search.value = "";
    }
    await nextTick();
    const updatedIdx = filtered.value.findIndex((d) => d.uuid === targetDoc.uuid);
    if (updatedIdx >= 0) {
        page.value = Math.floor(updatedIdx / pageSize.value) + 1;
    }
    versionUploadUuid.value = targetDoc.uuid;
    await nextTick();
    const el = document.getElementById(`doc-card-${targetDoc.uuid}`);
    el?.scrollIntoView({ behavior: "smooth", block: "center" });
};

const filterVaultToSelectedUploadType = () => {
    if (!selectedUploadType.value) return;
    typeFilter.value = String(selectedUploadType.value.id);
    page.value = 1;
};

const clearAllFilters = () => {
    typeFilter.value = "all";
    statusFilter.value = "all";
    search.value = "";
    page.value = 1;
};

const inferKind = (mime: string, filename: string): "pdf" | "image" | "text" | "other" => {
    const m = (mime || "").toLowerCase();
    const f = (filename || "").toLowerCase();
    if (m.includes("pdf") || f.endsWith(".pdf")) return "pdf";
    if (m.startsWith("image/") || /\.(png|jpe?g|gif|webp|svg|bmp)$/i.test(f)) return "image";
    if (m.startsWith("text/") || /\.(txt|csv|log)$/i.test(f)) return "text";
    return "other";
};

const previewKind = computed(() =>
    previewDoc.value ? inferKind(previewDoc.value.mimeType, previewDoc.value.filename) : "other",
);

const openPreview = async (doc: any, version: any) => {
    previewError.value = null;
    previewLoading.value = true;
    revokeCurrentBlob();

    const previewApiUrl = `/documents/versions/${version.uuid}/preview`;
    const downloadUrl = `/documents/versions/${version.uuid}/signed-url`;
    const filename = version.original_filename ?? `${doc.title}.pdf`;

    try {
        const res = await fetch(previewApiUrl, {
            method: "GET",
            credentials: "same-origin",
            headers: { Accept: "*/*" },
        });
        if (!res.ok) {
            throw new Error(`Unable to load preview (HTTP ${res.status})`);
        }
        const rawBlob = await res.blob();
        const headerMime = res.headers.get("Content-Type") || rawBlob.type || "";
        const kind = inferKind(headerMime, filename);
        const normalizedMime =
            kind === "pdf"
                ? "application/pdf"
                : headerMime || "application/octet-stream";

        const typedBlob = new Blob([rawBlob], { type: normalizedMime });
        const blobUrl = URL.createObjectURL(typedBlob);

        previewDoc.value = {
            docUuid: doc.uuid,
            title: `${doc.title} (v${version.version_number})`,
            versionUuid: version.uuid,
            previewApiUrl,
            downloadUrl,
            blobUrl,
            mimeType: normalizedMime,
            filename,
        };
    } catch (err: any) {
        previewDoc.value = null;
        previewError.value = err?.message ?? "Failed to load document preview.";
    } finally {
        previewLoading.value = false;
    }
};

const downloadFile = (downloadUrl: string, filename?: string) => {
    const a = document.createElement("a");
    a.href = downloadUrl;
    if (filename) a.setAttribute("download", filename);
    a.target = "_blank";
    a.rel = "noopener";
    document.body.appendChild(a);
    a.click();
    document.body.removeChild(a);
};

const printPreview = () => {
    if (!previewDoc.value) return;

    if (previewKind.value === "pdf" && previewFrameRef.value?.contentWindow) {
        try {
            previewFrameRef.value.contentWindow.focus();
            previewFrameRef.value.contentWindow.print();
            return;
        } catch {
            // Fallback to dedicated print window below
        }
    }

    if (previewKind.value === "image") {
        const win = window.open("", "_blank", "width=900,height=700");
        if (!win) return;
        win.document.write(`
            <!DOCTYPE html>
            <html>
            <head><title>${previewDoc.value.title}</title>
            <style>body{margin:0;display:flex;justify-content:center;align-items:center;}img{max-width:100%;max-height:100vh;}</style>
            </head>
            <body><img src="${previewDoc.value.blobUrl}" onload="window.focus();window.print();" /></body>
            </html>
        `);
        win.document.close();
        return;
    }

    const win = window.open(previewDoc.value.blobUrl, "_blank");
    win?.addEventListener("load", () => {
        win.focus();
        win.print();
    });
};

const startEdit = (doc: any) => {
    editingDocUuid.value = doc.uuid;
    editForm.document_type_id = resolveDocTypeId(doc) ?? props.docTypes?.[0]?.id ?? "";
    editForm.title = doc.title ?? "";
    editForm.expiry_date = doc.expiry_date ?? "";
};

const submitEdit = (uuid: string) => {
    editForm.patch(`/documents/${uuid}`, {
        preserveScroll: true,
        onSuccess: () => {
            editingDocUuid.value = null;
        },
    });
};

const submitNewVersion = (uuid: string) => {
    versionForm.post(`/documents/${uuid}/versions`, {
        forceFormData: true,
        preserveScroll: true,
        onSuccess: () => {
            versionUploadUuid.value = null;
            versionForm.reset();
        },
    });
};

const deleteDoc = (uuid: string) => {
    if (!confirm("Delete this document and all encrypted versions permanently?")) return;
    if (previewDoc.value?.docUuid === uuid) closePreview();
    router.delete(`/documents/${uuid}`, { preserveScroll: true });
};
</script>

<template>
    <div class="grid grid-cols-1 lg:grid-cols-2 gap-6 items-start">
        <!-- Left Column: Upload Form + Smart Duplicate Warning -->
        <Card>
            <CardHeader>
                <CardTitle class="text-base">Upload Encrypted Employee Document</CardTitle>
                <CardDescription>
                    Passport, NID, Driving Licence, CV, Degree, Contract, Offer Letter, Visa, Tax, or Reference Letter.
                </CardDescription>
            </CardHeader>
            <CardContent>
                <form
                    class="space-y-3"
                    @submit.prevent="
                        docForm.post(`/employees/${employmentUuid}/documents`, {
                            forceFormData: true,
                            preserveScroll: true,
                            onSuccess: () => docForm.reset('title', 'document_number', 'expiry_date', 'file'),
                        })
                    "
                >
                    <select
                        v-model="docForm.document_type_id"
                        class="w-full rounded-md border border-slate-300 px-2.5 py-2 text-sm bg-white"
                        required
                    >
                        <option v-for="dt in docTypes" :key="dt.id" :value="dt.id">{{ dt.name }}</option>
                    </select>

                    <!-- Smart Duplicate Notice when selected upload type already exists in vault -->
                    <div
                        v-if="matchingVaultDocs.length > 0 && selectedUploadType"
                        class="p-2.5 rounded-lg border border-amber-300 bg-amber-50/90 text-amber-950 text-xs space-y-1.5"
                    >
                        <p class="font-medium">
                            <strong>{{ selectedUploadType.name }}</strong> already has
                            <strong>{{ matchingVaultDocs.length }}</strong>
                            {{ matchingVaultDocs.length === 1 ? "record" : "records" }} in the vault (highlighted on the right).
                        </p>
                        <p class="text-amber-800 text-[11px]">
                            To update an existing document without creating a duplicate row, upload a new version instead.
                        </p>
                        <div class="flex flex-wrap items-center gap-1.5 pt-0.5">
                            <button
                                type="button"
                                class="px-2.5 py-1 text-xs font-medium rounded-md border border-amber-400 bg-white text-amber-900 hover:bg-amber-100 transition-colors"
                                @click="jumpToExistingVersionUpload(matchingVaultDocs[0])"
                            >
                                Use + Version on "{{ matchingVaultDocs[0].title }}"
                            </button>
                            <button
                                v-if="typeFilter !== String(selectedUploadType.id)"
                                type="button"
                                class="px-2.5 py-1 text-xs font-medium rounded-md border border-amber-300 bg-amber-100/70 text-amber-900 hover:bg-amber-100 transition-colors"
                                @click="filterVaultToSelectedUploadType"
                            >
                                Filter Vault to {{ selectedUploadType.name }}
                            </button>
                            <button
                                v-else
                                type="button"
                                class="px-2.5 py-1 text-xs font-medium rounded-md border border-slate-300 bg-white text-slate-700 hover:bg-slate-50 transition-colors"
                                @click="typeFilter = 'all'"
                            >
                                Show All Types
                            </button>
                        </div>
                    </div>

                    <Input v-model="docForm.title" placeholder="Document Title (e.g. UK Work Visa 2026)" required />
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-2">
                        <Input v-model="docForm.document_number" placeholder="Document / Passport Number" />
                        <Input v-model="docForm.expiry_date" type="date" />
                    </div>
                    <FileDropzone
                        v-model="docForm.file"
                        accept=".pdf,.png,.jpg,.jpeg,.webp,.gif,.doc,.docx"
                        label="Upload Encrypted Document Attachment"
                        hint="PDF, PNG, JPG, JPEG, WEBP, DOC, DOCX (Max 10 MB)"
                        compact
                        required
                    />
                    <Button type="submit" size="sm" :disabled="docForm.processing">
                        Upload Encrypted Document
                    </Button>
                </form>
            </CardContent>
        </Card>

        <!-- Right Column: Paginated Document Vault & Dedicated Inline Preview Pane -->
        <Card>
            <CardHeader class="pb-3 space-y-2.5">
                <div class="flex items-center justify-between gap-2">
                    <CardTitle class="text-base">
                        Versioned Document Vault ({{ filtered.length }}<span
                            v-if="hasActiveFilters"
                            class="text-slate-400 font-normal"
                        >
                            of {{ documents?.length ?? 0 }}</span
                        >)
                    </CardTitle>
                    <button
                        v-if="hasActiveFilters && paged.length > 0"
                        type="button"
                        class="text-xs font-medium text-blue-600 hover:text-blue-800 hover:underline"
                        @click="clearAllFilters"
                    >
                        Reset filters
                    </button>
                </div>

                <!-- Clean Full-Width 12-Column Filter Toolbar -->
                <div class="grid grid-cols-1 sm:grid-cols-12 gap-2">
                    <select
                        v-model="typeFilter"
                        class="sm:col-span-5 h-8 w-full rounded-md border border-slate-300 px-2 text-xs bg-white truncate"
                        title="Filter by Document Type"
                        @change="page = 1"
                    >
                        <option value="all">All Document Types</option>
                        <option v-for="dt in docTypes" :key="dt.id" :value="String(dt.id)">
                            {{ dt.name }}
                        </option>
                    </select>
                    <select
                        v-model="statusFilter"
                        class="sm:col-span-3 h-8 w-full rounded-md border border-slate-300 px-2 text-xs bg-white"
                        title="Filter by Verification Status"
                        @change="page = 1"
                    >
                        <option value="all">All Status</option>
                        <option value="verified">Verified</option>
                        <option value="pending">Pending</option>
                        <option value="rejected">Rejected</option>
                    </select>
                    <Input
                        v-model="search"
                        placeholder="Search title, type, #..."
                        class="sm:col-span-4 h-8 w-full text-xs"
                        @input="page = 1"
                    />
                </div>
            </CardHeader>

            <CardContent class="space-y-3 text-xs">
                <!-- Clean Empty State (Single Reset CTA when filters active) -->
                <div v-if="paged.length === 0" class="py-6 px-4 text-center text-slate-500 border rounded-lg bg-slate-50/70 space-y-2">
                    <p class="font-medium text-slate-600">
                        {{ hasActiveFilters ? "No documents match your active filters." : "No documents uploaded yet." }}
                    </p>
                    <button
                        v-if="hasActiveFilters"
                        type="button"
                        class="px-3 py-1 text-xs font-medium rounded-md border border-slate-300 bg-white text-slate-700 hover:bg-slate-100 transition-colors"
                        @click="clearAllFilters"
                    >
                        Reset Filters
                    </button>
                </div>

                <div
                    v-for="doc in paged"
                    :id="`doc-card-${doc.uuid}`"
                    :key="doc.uuid"
                    :class="[
                        'p-3 rounded-lg border space-y-2 transition-colors',
                        isMatchingUploadType(doc)
                            ? 'bg-amber-50/50 border-amber-300 ring-1 ring-amber-200'
                            : 'bg-slate-50/80 border-slate-200 hover:bg-slate-50',
                    ]"
                >
                    <div class="flex items-start justify-between gap-2">
                        <div>
                            <div class="flex flex-wrap items-center gap-1.5">
                                <p class="font-semibold text-sm text-slate-900">
                                    {{ doc.title }}
                                    <span class="text-slate-500 font-normal">({{ doc.document_type_name }})</span>
                                </p>
                                <span
                                    v-if="isMatchingUploadType(doc)"
                                    class="px-1.5 py-0.5 text-[10px] font-semibold rounded bg-amber-100 text-amber-900 border border-amber-300"
                                >
                                    Matches selected upload type
                                </span>
                            </div>
                            <p class="text-slate-500 mt-0.5">
                                v{{ doc.current_version }} · No: {{ doc.masked_document_number ?? "N/A" }} · Expiry:
                                {{ doc.expiry_date ? formatDate(doc.expiry_date) : "No Expiry" }}
                            </p>
                        </div>
                        <div class="flex items-center gap-1.5 shrink-0">
                            <Badge v-if="doc.is_expiring_soon" variant="destructive">
                                Expiring ({{ doc.days_until_expiry }}d)
                            </Badge>
                            <Badge
                                variant="outline"
                                class="capitalize"
                                :class="
                                    doc.verification_status === 'verified' ||
                                    doc.verification_status === 'approved'
                                        ? 'bg-emerald-600 text-white border-emerald-700 hover:bg-emerald-600'
                                        : doc.verification_status === 'rejected' ||
                                            doc.verification_status === 'expired'
                                          ? 'bg-rose-600 text-white border-rose-700 hover:bg-rose-600'
                                          : 'bg-amber-50 text-amber-800 border-amber-300'
                                "
                            >
                                {{ doc.verification_status }}
                            </Badge>
                        </div>
                    </div>

                    <!-- Inline Edit Form -->
                    <form
                        v-if="editingDocUuid === doc.uuid"
                        class="p-2.5 rounded-md bg-white border border-slate-200 space-y-2"
                        @submit.prevent="submitEdit(doc.uuid)"
                    >
                        <div class="grid grid-cols-1 sm:grid-cols-3 gap-2">
                            <select
                                v-model="editForm.document_type_id"
                                class="rounded-md border border-slate-300 px-2 py-1.5 text-xs bg-white"
                                required
                            >
                                <option v-for="dt in docTypes" :key="dt.id" :value="dt.id">{{ dt.name }}</option>
                            </select>
                            <Input v-model="editForm.title" placeholder="Document Title" class="h-8 text-xs" required />
                            <Input v-model="editForm.expiry_date" type="date" class="h-8 text-xs" />
                        </div>
                        <div class="flex items-center gap-2">
                            <Button type="submit" size="sm" :disabled="editForm.processing">Save</Button>
                            <Button type="button" size="sm" variant="outline" @click="editingDocUuid = null">
                                Cancel
                            </Button>
                        </div>
                    </form>

                    <!-- Upload New Version Form -->
                    <form
                        v-if="versionUploadUuid === doc.uuid"
                        class="p-2.5 rounded-md bg-white border border-slate-200 space-y-2"
                        @submit.prevent="submitNewVersion(doc.uuid)"
                    >
                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-2 items-center">
                            <input
                                type="file"
                                accept=".pdf,.png,.jpg,.jpeg,.webp,.gif,.doc,.docx"
                                class="text-xs"
                                required
                                @change="(e: any) => (versionForm.file = e.target.files?.[0] ?? null)"
                            />
                            <Input v-model="versionForm.expiry_date" type="date" class="h-8 text-xs" />
                        </div>
                        <div class="flex items-center gap-2">
                            <Button type="submit" size="sm" :disabled="versionForm.processing">Upload New Version</Button>
                            <Button type="button" size="sm" variant="outline" @click="versionUploadUuid = null">
                                Cancel
                            </Button>
                        </div>
                    </form>

                    <!-- Action Bar -->
                    <div class="flex flex-wrap items-center gap-1.5 pt-1.5 border-t border-slate-200/70">
                        <template v-for="v in doc.versions" :key="v.uuid">
                            <button
                                type="button"
                                :class="[
                                    'px-2.5 py-1 text-xs font-medium rounded-md border transition-colors',
                                    previewDoc?.versionUuid === v.uuid
                                        ? 'border-slate-900 bg-slate-900 text-white'
                                        : 'border-slate-300 bg-white text-slate-700 hover:bg-slate-100',
                                ]"
                                @click="
                                    previewDoc?.versionUuid === v.uuid ? closePreview() : openPreview(doc, v)
                                "
                            >
                                {{ previewDoc?.versionUuid === v.uuid ? `Hide v${v.version_number}` : `Preview v${v.version_number}` }}
                            </button>
                            <button
                                type="button"
                                class="px-2.5 py-1 text-xs font-medium rounded-md border border-emerald-200 bg-emerald-50 text-emerald-700 hover:bg-emerald-100 transition-colors"
                                @click="downloadFile(`/documents/versions/${v.uuid}/signed-url`, v.original_filename)"
                            >
                                Download v{{ v.version_number }}
                            </button>
                        </template>

                        <button
                            v-if="doc.verification_status !== 'verified'"
                            type="button"
                            class="px-2.5 py-1 text-xs font-medium rounded-md border border-blue-200 bg-blue-50 text-blue-700 hover:bg-blue-100 transition-colors"
                            @click="router.post(`/documents/${doc.uuid}/verify`, { status: 'verified' }, { preserveScroll: true })"
                        >
                            Verify
                        </button>

                        <div class="ml-auto flex items-center gap-1.5">
                            <button
                                type="button"
                                class="px-2.5 py-1 text-xs font-medium rounded-md border border-slate-300 bg-white text-slate-700 hover:bg-slate-100 transition-colors"
                                @click="versionUploadUuid = versionUploadUuid === doc.uuid ? null : doc.uuid"
                            >
                                + Version
                            </button>
                            <button
                                type="button"
                                class="px-2.5 py-1 text-xs font-medium rounded-md border border-slate-300 bg-white text-slate-700 hover:bg-slate-100 transition-colors"
                                @click="startEdit(doc)"
                            >
                                Edit
                            </button>
                            <button
                                type="button"
                                class="px-2.5 py-1 text-xs font-medium rounded-md border border-red-200 bg-white text-red-600 hover:bg-red-50 transition-colors"
                                @click="deleteDoc(doc.uuid)"
                            >
                                Delete
                            </button>
                        </div>
                    </div>
                </div>

                <!-- Pagination Footer (Only rendered when there are matching documents) -->
                <div
                    v-if="filtered.length > 0"
                    class="flex flex-wrap items-center justify-between gap-2 pt-2.5 border-t border-slate-200 text-xs text-slate-600"
                >
                    <span>
                        Showing <strong>{{ rangeStart }}–{{ rangeEnd }}</strong> of
                        <strong>{{ filtered.length }}</strong> · Page <strong>{{ page }}</strong> of
                        <strong>{{ totalPages }}</strong>
                    </span>
                    <div class="flex items-center gap-1.5">
                        <select
                            v-model.number="pageSize"
                            class="h-7 rounded border border-slate-300 px-1.5 text-xs bg-white"
                            @change="page = 1"
                        >
                            <option :value="5">5 / page</option>
                            <option :value="10">10 / page</option>
                            <option :value="15">15 / page</option>
                            <option :value="25">25 / page</option>
                            <option :value="50">50 / page</option>
                        </select>
                        <Button size="sm" variant="outline" class="h-7 px-2.5 text-xs" :disabled="page <= 1" @click="page--">
                            Prev
                        </Button>
                        <Button
                            size="sm"
                            variant="outline"
                            class="h-7 px-2.5 text-xs"
                            :disabled="page >= totalPages"
                            @click="page++"
                        >
                            Next
                        </Button>
                    </div>
                </div>

                <!-- Loading / Error Banner for Preview -->
                <div v-if="previewLoading" class="p-4 rounded-lg border border-slate-200 bg-slate-50 text-center text-slate-600">
                    Loading encrypted document preview...
                </div>
                <div v-if="previewError" class="p-3 rounded-lg border border-red-200 bg-red-50 text-red-700 flex justify-between items-center">
                    <span>{{ previewError }}</span>
                    <button type="button" class="font-bold" @click="previewError = null">✕</button>
                </div>

                <!-- Dedicated Inline Document Preview Pane -->
                <div v-if="previewDoc && !previewLoading" class="mt-3 rounded-lg border border-slate-300 bg-white overflow-hidden shadow-sm">
                    <div class="flex flex-wrap items-center justify-between gap-2 px-3 py-2 bg-slate-100 border-b border-slate-200">
                        <div class="min-w-0">
                            <p class="font-semibold text-slate-800 truncate">Preview: {{ previewDoc.title }}</p>
                            <p class="text-[11px] text-slate-500 truncate">{{ previewDoc.filename }}</p>
                        </div>
                        <div class="flex items-center gap-1.5 shrink-0">
                            <button
                                type="button"
                                class="px-2.5 py-1 text-xs font-medium rounded-md border border-slate-300 bg-white text-slate-700 hover:bg-slate-50"
                                @click="printPreview"
                            >
                                Print
                            </button>
                            <button
                                type="button"
                                class="px-2.5 py-1 text-xs font-medium rounded-md border border-emerald-200 bg-emerald-50 text-emerald-700 hover:bg-emerald-100"
                                @click="downloadFile(previewDoc.downloadUrl, previewDoc.filename)"
                            >
                                Download
                            </button>
                            <a
                                :href="previewDoc.blobUrl"
                                target="_blank"
                                rel="noopener"
                                class="px-2.5 py-1 text-xs font-medium rounded-md border border-blue-200 bg-blue-50 text-blue-700 hover:bg-blue-100"
                            >
                                Open Tab
                            </a>
                            <button
                                type="button"
                                class="px-2 py-1 text-xs font-bold rounded-md text-slate-600 hover:bg-slate-200 hover:text-slate-900"
                                title="Close preview"
                                @click="closePreview"
                            >
                                ✕
                            </button>
                        </div>
                    </div>

                    <div class="p-2 bg-slate-50">
                        <img
                            v-if="previewKind === 'image'"
                            :src="previewDoc.blobUrl"
                            :alt="previewDoc.title"
                            class="max-h-[32rem] mx-auto rounded border bg-white object-contain"
                        />
                        <iframe
                            v-else-if="previewKind === 'pdf' || previewKind === 'text'"
                            ref="previewFrameRef"
                            :src="previewDoc.blobUrl"
                            class="w-full h-[32rem] rounded border bg-white"
                            title="Document Preview"
                        />
                        <div
                            v-else
                            class="p-6 text-center space-y-2 rounded border bg-white text-slate-600"
                        >
                            <p class="font-medium text-slate-800">
                                Inline browser preview is not supported for "{{ previewDoc.filename }}".
                            </p>
                            <p class="text-xs text-slate-500">
                                Use the dedicated Download button above to open it in Word / Office.
                            </p>
                        </div>
                    </div>
                </div>
            </CardContent>
        </Card>
    </div>
</template>
