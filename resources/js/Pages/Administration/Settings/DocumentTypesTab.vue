<script setup lang="ts">
import { computed, ref } from "vue";
import { router, useForm } from "@inertiajs/vue3";
import { Button } from "@/components/ui/button";
import { Input } from "@/components/ui/input";
import { Badge } from "@/components/ui/badge";
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from "@/components/ui/card";

interface DocumentTypeRow {
    id: number;
    document_category_id: number;
    country_id: number | null;
    code: string;
    name: string;
    has_expiry: boolean | number;
    is_mandatory: boolean | number;
    is_confidential: boolean | number;
}

const props = defineProps<{
    documentTypes: DocumentTypeRow[];
    perPage?: number;
}>();

const search = ref("");
const page = ref(1);
const pageSize = computed(() => props.perPage ?? 15);
const editingId = ref<number | null>(null);

const form = useForm({
    document_category_id: 2,
    country_id: null as number | null,
    code: "",
    name: "",
    has_expiry: false,
    is_mandatory: false,
    is_confidential: false,
});

const filtered = computed(() => {
    const q = search.value.trim().toLowerCase();
    if (!q) return props.documentTypes ?? [];
    return (props.documentTypes ?? []).filter((d) =>
        `${d.name} ${d.code}`.toLowerCase().includes(q),
    );
});

const totalPages = computed(() => Math.max(1, Math.ceil(filtered.value.length / pageSize.value)));
const paged = computed(() => {
    const start = (Math.min(page.value, totalPages.value) - 1) * pageSize.value;
    return filtered.value.slice(start, start + pageSize.value);
});

const startEdit = (row: DocumentTypeRow) => {
    editingId.value = row.id;
    form.document_category_id = row.document_category_id;
    form.country_id = row.country_id;
    form.code = row.code;
    form.name = row.name;
    form.has_expiry = Boolean(row.has_expiry);
    form.is_mandatory = Boolean(row.is_mandatory);
    form.is_confidential = Boolean(row.is_confidential);
};

const resetForm = () => {
    editingId.value = null;
    form.reset();
    form.document_category_id = 2;
};

const submit = () => {
    if (editingId.value !== null) {
        form.patch(`/administration/settings/document-types/${editingId.value}`, {
            preserveScroll: true,
            onSuccess: resetForm,
        });
    } else {
        form.post("/administration/settings/document-types", {
            preserveScroll: true,
            onSuccess: resetForm,
        });
    }
};

const remove = (id: number) => {
    if (!confirm("Delete this document type? (Only works if unused by employee documents)")) return;
    router.delete(`/administration/settings/document-types/${id}`, { preserveScroll: true });
};
</script>

<template>
    <div class="grid grid-cols-1 lg:grid-cols-3 gap-6">
        <Card>
            <CardHeader>
                <CardTitle class="text-base">{{ editingId ? "Edit Document Type" : "Add Document Type" }}</CardTitle>
                <CardDescription>Configure options shown in the Employee Personal Documents dropdown.</CardDescription>
            </CardHeader>
            <CardContent>
                <form class="space-y-3 text-xs" @submit.prevent="submit">
                    <div>
                        <label class="block font-medium text-slate-700 mb-1">Display Name</label>
                        <Input v-model="form.name" placeholder="e.g. Passport" required />
                    </div>
                    <div>
                        <label class="block font-medium text-slate-700 mb-1">Code (optional for new)</label>
                        <Input v-model="form.code" placeholder="e.g. passport" :required="editingId !== null" />
                    </div>
                    <div>
                        <label class="block font-medium text-slate-700 mb-1">Category ID</label>
                        <Input v-model.number="form.document_category_id" type="number" required />
                    </div>
                    <div class="flex flex-wrap gap-3 pt-1">
                        <label class="inline-flex items-center gap-1.5">
                            <input v-model="form.has_expiry" type="checkbox" class="rounded border-slate-300" />
                            Has Expiry
                        </label>
                        <label class="inline-flex items-center gap-1.5">
                            <input v-model="form.is_mandatory" type="checkbox" class="rounded border-slate-300" />
                            Mandatory
                        </label>
                        <label class="inline-flex items-center gap-1.5">
                            <input v-model="form.is_confidential" type="checkbox" class="rounded border-slate-300" />
                            Confidential
                        </label>
                    </div>
                    <div class="flex items-center gap-2 pt-2">
                        <Button type="submit" size="sm" :disabled="form.processing">
                            {{ editingId ? "Save Changes" : "Add Document Type" }}
                        </Button>
                        <Button v-if="editingId" type="button" size="sm" variant="outline" @click="resetForm">
                            Cancel
                        </Button>
                    </div>
                </form>
            </CardContent>
        </Card>

        <Card class="lg:col-span-2">
            <CardHeader class="pb-3">
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <CardTitle class="text-base">Document Types ({{ filtered.length }})</CardTitle>
                    <Input
                        v-model="search"
                        placeholder="Search name or code..."
                        class="w-56 h-8 text-xs"
                        @input="page = 1"
                    />
                </div>
            </CardHeader>
            <CardContent class="space-y-2 text-xs">
                <div v-if="paged.length === 0" class="p-4 text-center text-slate-500 border rounded-lg bg-slate-50">
                    No document types found.
                </div>
                <div
                    v-for="dt in paged"
                    :key="dt.id"
                    class="px-3 py-2.5 rounded-lg bg-slate-50/80 border border-slate-200 flex flex-wrap items-center justify-between gap-2"
                >
                    <div>
                        <p class="font-semibold text-sm text-slate-900">
                            {{ dt.name }}
                            <span class="font-mono text-xs text-slate-500 ml-1">({{ dt.code }})</span>
                        </p>
                        <div class="flex flex-wrap gap-1.5 mt-1">
                            <Badge v-if="dt.has_expiry" variant="outline">Expiry</Badge>
                            <Badge v-if="dt.is_mandatory" variant="secondary">Mandatory</Badge>
                            <Badge v-if="dt.is_confidential" variant="destructive">Confidential</Badge>
                        </div>
                    </div>
                    <div class="flex items-center gap-1.5 shrink-0">
                        <button
                            type="button"
                            class="px-2.5 py-1 text-xs font-medium rounded-md border border-slate-300 bg-white text-slate-700 hover:bg-slate-50"
                            @click="startEdit(dt)"
                        >
                            Edit
                        </button>
                        <button
                            type="button"
                            class="px-2.5 py-1 text-xs font-medium rounded-md border border-red-200 bg-white text-red-600 hover:bg-red-50"
                            @click="remove(dt.id)"
                        >
                            Delete
                        </button>
                    </div>
                </div>
                <div v-if="totalPages > 1" class="flex items-center justify-between pt-2 border-t text-slate-600">
                    <span>Page {{ page }} of {{ totalPages }}</span>
                    <div class="flex gap-1.5">
                        <Button size="sm" variant="outline" :disabled="page <= 1" @click="page--">Prev</Button>
                        <Button size="sm" variant="outline" :disabled="page >= totalPages" @click="page++">Next</Button>
                    </div>
                </div>
            </CardContent>
        </Card>
    </div>
</template>
