<script setup lang="ts">
import { computed, ref } from "vue";
import { router } from "@inertiajs/vue3";
import FileDropzone from "@/components/FileDropzone.vue";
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

const search = ref("");
const page = ref(1);
const pageSize = computed(() => props.perPage ?? 15);
const previewDoc = ref<{ title: string; url: string; filename: string } | null>(null);

const filtered = computed(() => {
    const q = search.value.trim().toLowerCase();
    if (!q) return props.documents ?? [];
    return (props.documents ?? []).filter((d) =>
        `${d.title} ${d.document_type_name} ${d.masked_document_number ?? ""} ${d.verification_status}`
            .toLowerCase()
            .includes(q),
    );
});

const totalPages = computed(() => Math.max(1, Math.ceil(filtered.value.length / pageSize.value)));
const paged = computed(() => {
    const start = (Math.min(page.value, totalPages.value) - 1) * pageSize.value;
    return filtered.value.slice(start, start + pageSize.value);
});

const openPreview = (doc: any, version: any) => {
    previewDoc.value = {
        title: `${doc.title} (v${version.version_number})`,
        url: `/documents/versions/${version.uuid}/signed-url`,
        filename: version.original_filename ?? "",
    };
};

const isImage = (name: string) => /\.(png|jpe?g|gif|webp)$/i.test(name);

const deleteDoc = (uuid: string) => {
    if (!confirm("Delete this document permanently?")) return;
    if (previewDoc.value?.url?.includes(uuid)) previewDoc.value = null;
    router.delete(`/documents/${uuid}`, { preserveScroll: true });
};
</script>

<template>
    <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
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
                            onSuccess: () => docForm.reset('title', 'document_number', 'expiry_date', 'file'),
                        })
                    "
                >
                    <select
                        v-model="docForm.document_type_id"
                        class="w-full rounded-md border border-slate-300 px-2.5 py-2 text-sm"
                        required
                    >
                        <option v-for="dt in docTypes" :key="dt.id" :value="dt.id">{{ dt.name }}</option>
                    </select>
                    <Input v-model="docForm.title" placeholder="Document Title (e.g. UK Work Visa 2026)" required />
                    <div class="grid grid-cols-2 gap-2">
                        <Input v-model="docForm.document_number" placeholder="Document / Passport Number" />
                        <Input v-model="docForm.expiry_date" type="date" />
                    </div>
                    <FileDropzone
                        v-model="docForm.file"
                        accept=".pdf,.png,.jpg,.jpeg,.doc,.docx"
                        label="Upload Encrypted Document Attachment"
                        hint="Passport, NID, Visa, Contract, Offer Letter, Degree (Max 10 MB)"
                        compact
                        required
                    />
                    <Button type="submit" size="sm">Upload Encrypted Document</Button>
                </form>
            </CardContent>
        </Card>

        <Card>
            <CardHeader class="pb-3">
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <CardTitle class="text-base">Versioned Document Vault ({{ filtered.length }})</CardTitle>
                    <Input
                        v-model="search"
                        placeholder="Search documents..."
                        class="w-48 h-8 text-xs"
                        @input="page = 1"
                    />
                </div>
            </CardHeader>
            <CardContent class="space-y-3 text-xs">
                <div v-if="paged.length === 0" class="p-4 text-center text-slate-500 border rounded-lg bg-slate-50">
                    No documents found.
                </div>

                <div
                    v-for="doc in paged"
                    :key="doc.uuid"
                    class="p-3 rounded-lg bg-slate-50/80 border border-slate-200 space-y-2 hover:bg-slate-50 transition-colors"
                >
                    <div class="flex items-start justify-between gap-2">
                        <div>
                            <p class="font-semibold text-sm text-slate-900">
                                {{ doc.title }}
                                <span class="text-slate-500 font-normal">({{ doc.document_type_name }})</span>
                            </p>
                            <p class="text-slate-500 mt-0.5">
                                v{{ doc.current_version }} · No: {{ doc.masked_document_number ?? "N/A" }} · Expiry:
                                {{ doc.expiry_date ?? "No Expiry" }}
                            </p>
                        </div>
                        <div class="flex items-center gap-1.5 shrink-0">
                            <Badge v-if="doc.is_expiring_soon" variant="destructive">
                                Expiring ({{ doc.days_until_expiry }}d)
                            </Badge>
                            <Badge>{{ doc.verification_status }}</Badge>
                        </div>
                    </div>

                    <div class="flex flex-wrap items-center gap-1.5 pt-1 border-t border-slate-200/70">
                        <template v-for="v in doc.versions" :key="v.uuid">
                            <button
                                type="button"
                                class="px-2.5 py-1 text-xs font-medium rounded-md border border-slate-300 bg-white text-slate-700 hover:bg-slate-100"
                                @click="openPreview(doc, v)"
                            >
                                Preview v{{ v.version_number }}
                            </button>
                            <a
                                :href="`/documents/versions/${v.uuid}/signed-url`"
                                target="_blank"
                                class="px-2.5 py-1 text-xs font-medium rounded-md border border-emerald-200 bg-emerald-50 text-emerald-700 hover:bg-emerald-100"
                            >
                                Download
                            </a>
                        </template>
                        <button
                            v-if="doc.verification_status !== 'verified'"
                            type="button"
                            class="px-2.5 py-1 text-xs font-medium rounded-md border border-blue-200 bg-blue-50 text-blue-700 hover:bg-blue-100"
                            @click="router.post(`/documents/${doc.uuid}/verify`, { status: 'verified' })"
                        >
                            Verify
                        </button>
                        <button
                            type="button"
                            class="ml-auto px-2.5 py-1 text-xs font-medium rounded-md border border-red-200 bg-white text-red-600 hover:bg-red-50"
                            @click="deleteDoc(doc.uuid)"
                        >
                            Delete
                        </button>
                    </div>
                </div>

                <!-- Pagination -->
                <div v-if="totalPages > 1" class="flex items-center justify-between pt-2 border-t text-xs text-slate-600">
                    <span>Page {{ page }} of {{ totalPages }}</span>
                    <div class="flex gap-1.5">
                        <Button size="sm" variant="outline" :disabled="page <= 1" @click="page--">Prev</Button>
                        <Button size="sm" variant="outline" :disabled="page >= totalPages" @click="page++">Next</Button>
                    </div>
                </div>

                <!-- Inline Document Preview Pane -->
                <div v-if="previewDoc" class="mt-3 rounded-lg border border-slate-300 bg-white overflow-hidden">
                    <div class="flex items-center justify-between px-3 py-2 bg-slate-100 border-b">
                        <span class="font-semibold text-slate-800 truncate">Preview: {{ previewDoc.title }}</span>
                        <div class="flex items-center gap-2 shrink-0">
                            <a :href="previewDoc.url" target="_blank" class="text-blue-600 underline">Open Tab</a>
                            <button type="button" class="text-slate-600 hover:text-slate-900 font-bold" @click="previewDoc = null">
                                ✕
                            </button>
                        </div>
                    </div>
                    <div class="p-2 bg-slate-50">
                        <img
                            v-if="isImage(previewDoc.filename)"
                            :src="previewDoc.url"
                            :alt="previewDoc.title"
                            class="max-h-96 mx-auto rounded border bg-white"
                        />
                        <iframe
                            v-else
                            :src="previewDoc.url"
                            class="w-full h-96 rounded border bg-white"
                            title="Document Preview"
                        />
                    </div>
                </div>
            </CardContent>
        </Card>
    </div>
</template>
