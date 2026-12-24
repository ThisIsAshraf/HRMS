<script setup lang="ts">
import { computed, ref, watch } from "vue";
import { router, useForm, usePage } from "@inertiajs/vue3";
import { Button } from "@/components/ui/button";
import { Input } from "@/components/ui/input";
import { Label } from "@/components/ui/label";
import { Badge } from "@/components/ui/badge";

export interface EssReferenceItem {
    id: number;
    reference_code: string;
    full_name: string;
    relationship_type: string;
    relationship_label: string;
    company_organization: string;
    job_title: string;
    email: string;
    phone: string;
    known_duration: string;
    verification_status: string;
    notes: string;
}

const props = defineProps<{
    myEmployment: { id: number; uuid: string } | null;
    references: EssReferenceItem[];
}>();

const inertiaPage = usePage();
const siteSettings = computed(
    () => ((inertiaPage.props as any)?.siteSettings ?? {}) as Record<string, any>,
);

const refSettings = computed(() => {
    const raw = siteSettings.value.reference_settings;
    const fallbackTypes = [
        { code: "former_manager", name: "Former Manager / Supervisor" },
        { code: "colleague", name: "Professional / Colleague" },
        { code: "client", name: "Client / Stakeholder" },
        { code: "academic", name: "Academic / Professor" },
        { code: "personal", name: "Personal / Character" },
    ];
    return {
        org_prefix: String(raw?.org_prefix || siteSettings.value.org_prefix || "NSG"),
        min_count: Number(raw?.min_count ?? 2),
        max_count: Number(raw?.max_count ?? 10),
        active_types:
            Array.isArray(raw?.active_types) && raw.active_types.length
                ? raw.active_types
                : fallbackTypes,
    };
});

const createForm = useForm({
    full_name: "",
    relationship_type: refSettings.value.active_types[0]?.code ?? "former_manager",
    company_organization: "",
    job_title: "",
    email: "",
    phone: "",
    known_duration: "",
    notes: "",
});

const submitCreate = (): void => {
    createForm.post("/ess/profile/references", {
        preserveScroll: true,
        onSuccess: () => {
            createForm.reset(
                "full_name",
                "company_organization",
                "job_title",
                "email",
                "phone",
                "known_duration",
                "notes",
            );
        },
    });
};

const editingId = ref<number | null>(null);
const editForm = useForm({
    full_name: "",
    relationship_type: "former_manager",
    company_organization: "",
    job_title: "",
    email: "",
    phone: "",
    known_duration: "",
    notes: "",
});

const startEdit = (item: EssReferenceItem): void => {
    editingId.value = item.id;
    editForm.clearErrors();
    editForm.full_name = item.full_name;
    editForm.relationship_type = item.relationship_type;
    editForm.company_organization = item.company_organization ?? "";
    editForm.job_title = item.job_title ?? "";
    editForm.email = item.email ?? "";
    editForm.phone = item.phone ?? "";
    editForm.known_duration = item.known_duration ?? "";
    editForm.notes = item.notes ?? "";
};

const submitEdit = (id: number): void => {
    editForm.patch(`/ess/profile/references/${id}`, {
        preserveScroll: true,
        onSuccess: () => {
            editingId.value = null;
        },
    });
};

const requestDelete = (item: EssReferenceItem): void => {
    if (
        !confirm(
            `Submit removal request for reference ${item.reference_code} (${item.full_name})? It will take effect once approved by Global Admin, HR, or your Manager.`,
        )
    ) {
        return;
    }
    router.delete(`/ess/profile/references/${item.id}`, {
        preserveScroll: true,
    });
};

// Search & Pagination
const search = ref("");
const currentPage = ref(1);
const configuredPerPage = computed(() =>
    Math.max(5, Number(siteSettings.value.pagination_per_page || 15)),
);
const pageSize = ref(configuredPerPage.value);
watch(configuredPerPage, (v) => {
    pageSize.value = v;
});

const filtered = computed(() => {
    const q = search.value.trim().toLowerCase();
    const list = props.references ?? [];
    if (!q) return list;
    return list.filter((r) =>
        `${r.reference_code} ${r.full_name} ${r.relationship_label} ${r.company_organization} ${r.email} ${r.phone}`
            .toLowerCase()
            .includes(q),
    );
});

const totalPages = computed(() =>
    Math.max(1, Math.ceil(filtered.value.length / pageSize.value)),
);
const pagedRows = computed(() => {
    const safe = Math.min(Math.max(1, currentPage.value), totalPages.value);
    const start = (safe - 1) * pageSize.value;
    return filtered.value.slice(start, start + pageSize.value);
});
</script>

<template>
    <div class="grid grid-cols-1 lg:grid-cols-12 gap-6 items-start">
        <!-- Request New Reference Form -->
        <form
            class="lg:col-span-5 rounded-lg border bg-slate-50/70 p-3.5 space-y-2.5"
            @submit.prevent="submitCreate"
        >
            <div class="flex flex-wrap items-center justify-between gap-2">
                <p class="font-semibold text-slate-900">
                    Add Employee Reference
                </p>
                <Badge variant="secondary" class="text-[10px]">
                    Requires HR / Manager Approval
                </Badge>
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-2 gap-2">
                <div class="col-span-2">
                    <Label class="text-[11px]">Reference Full Name *</Label>
                    <Input
                        v-model="createForm.full_name"
                        placeholder="e.g. Sarah Jenkins"
                        class="mt-0.5 h-8 bg-white"
                        required
                    />
                </div>

                <div class="col-span-2">
                    <Label class="text-[11px]">Reference Type *</Label>
                    <select
                        v-model="createForm.relationship_type"
                        class="mt-0.5 h-8 w-full rounded-md border border-slate-300 px-2 bg-white"
                    >
                        <option
                            v-for="rt in refSettings.active_types"
                            :key="rt.code"
                            :value="rt.code"
                        >
                            {{ rt.name }}
                        </option>
                    </select>
                </div>

                <div>
                    <Label class="text-[11px]">Company / Organization</Label>
                    <Input
                        v-model="createForm.company_organization"
                        placeholder="Company name"
                        class="mt-0.5 h-8 bg-white"
                    />
                </div>

                <div>
                    <Label class="text-[11px]">Job Title</Label>
                    <Input
                        v-model="createForm.job_title"
                        placeholder="Role / Title"
                        class="mt-0.5 h-8 bg-white"
                    />
                </div>

                <div>
                    <Label class="text-[11px]">Email Address</Label>
                    <Input
                        v-model="createForm.email"
                        type="email"
                        placeholder="ref@company.com"
                        class="mt-0.5 h-8 bg-white"
                    />
                    <p
                        v-if="createForm.errors.email"
                        class="text-[11px] text-red-600 mt-0.5"
                    >
                        {{ createForm.errors.email }}
                    </p>
                </div>

                <div>
                    <Label class="text-[11px]">Phone Number</Label>
                    <Input
                        v-model="createForm.phone"
                        placeholder="+880 17XX..."
                        class="mt-0.5 h-8 bg-white"
                    />
                </div>

                <div>
                    <Label class="text-[11px]">Duration Known</Label>
                    <Input
                        v-model="createForm.known_duration"
                        placeholder="e.g. 3 years"
                        class="mt-0.5 h-8 bg-white"
                    />
                </div>

                <div>
                    <Label class="text-[11px]">Notes</Label>
                    <Input
                        v-model="createForm.notes"
                        placeholder="Optional context"
                        class="mt-0.5 h-8 bg-white"
                    />
                </div>
            </div>

            <Button
                type="submit"
                size="sm"
                :disabled="createForm.processing || !myEmployment"
            >
                {{
                    createForm.processing
                        ? "Submitting..."
                        : "Submit Reference for Approval"
                }}
            </Button>
        </form>

        <!-- Saved References List -->
        <div class="lg:col-span-7 space-y-2.5">
            <div class="flex flex-wrap items-center justify-between gap-2">
                <div class="flex items-center gap-2">
                    <p class="font-semibold text-slate-900">
                        My Registered References ({{ filtered.length }})
                    </p>
                    <Badge variant="outline" class="text-[10px]">
                        {{ references.length }} /
                        {{ refSettings.min_count }} min recommended
                    </Badge>
                </div>
                <Input
                    v-model="search"
                    placeholder="Filter references..."
                    class="h-8 w-48 text-xs"
                    @input="currentPage = 1"
                />
            </div>

            <div
                v-if="pagedRows.length === 0"
                class="p-4 rounded-lg border bg-slate-50 text-center text-slate-500"
            >
                No employee references registered yet.
            </div>

            <div
                v-for="item in pagedRows"
                :key="item.id"
                class="p-3 rounded-lg border bg-slate-50/80 space-y-2.5"
            >
                <div class="flex items-start justify-between gap-3">
                    <div class="space-y-0.5 min-w-0">
                        <div class="flex flex-wrap items-center gap-1.5">
                            <Badge
                                variant="outline"
                                class="font-mono text-[10px] bg-white"
                            >
                                {{ item.reference_code }}
                            </Badge>
                            <strong class="text-slate-900">{{
                                item.full_name
                            }}</strong>
                            <Badge variant="secondary" class="text-[10px]">
                                {{ item.relationship_label }}
                            </Badge>
                            <Badge variant="outline" class="text-[10px]">
                                {{ item.verification_status }}
                            </Badge>
                        </div>

                        <p
                            v-if="item.job_title || item.company_organization"
                            class="text-slate-700"
                        >
                            {{ item.job_title }}
                            <span v-if="item.company_organization"
                                >@ {{ item.company_organization }}</span
                            >
                            <span
                                v-if="item.known_duration"
                                class="text-slate-500"
                            >
                                · Known {{ item.known_duration }}
                            </span>
                        </p>

                        <p class="text-slate-600">
                            {{
                                [item.email, item.phone]
                                    .filter(Boolean)
                                    .join(" · ")
                            }}
                        </p>
                    </div>

                    <div class="flex items-center gap-1.5 shrink-0">
                        <Button
                            type="button"
                            size="sm"
                            variant="outline"
                            class="h-7 px-2.5 text-xs"
                            @click="
                                editingId === item.id
                                    ? (editingId = null)
                                    : startEdit(item)
                            "
                        >
                            {{ editingId === item.id ? "Close" : "Edit" }}
                        </Button>
                        <Button
                            type="button"
                            size="sm"
                            variant="outline"
                            class="h-7 px-2.5 text-xs text-red-600 border-red-200 hover:bg-red-50"
                            @click="requestDelete(item)"
                        >
                            Remove
                        </Button>
                    </div>
                </div>

                <!-- Inline Edit Reference Form -->
                <form
                    v-if="editingId === item.id"
                    class="p-3 rounded-md border border-amber-300 bg-white space-y-2.5"
                    @submit.prevent="submitEdit(item.id)"
                >
                    <p class="text-[11px] font-medium text-amber-800">
                        Updates to this reference require Global Admin / HR /
                        Manager approval before taking effect.
                    </p>
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-2">
                        <div>
                            <Label class="text-[11px]">Full Name *</Label>
                            <Input
                                v-model="editForm.full_name"
                                class="mt-0.5 h-8"
                                required
                            />
                        </div>
                        <div>
                            <Label class="text-[11px]">Reference Type *</Label>
                            <select
                                v-model="editForm.relationship_type"
                                class="mt-0.5 h-8 w-full rounded-md border border-slate-300 px-2 bg-white"
                            >
                                <option
                                    v-for="rt in refSettings.active_types"
                                    :key="rt.code"
                                    :value="rt.code"
                                >
                                    {{ rt.name }}
                                </option>
                            </select>
                        </div>
                        <div>
                            <Label class="text-[11px]">Company</Label>
                            <Input
                                v-model="editForm.company_organization"
                                class="mt-0.5 h-8"
                            />
                        </div>
                        <div>
                            <Label class="text-[11px]">Job Title</Label>
                            <Input
                                v-model="editForm.job_title"
                                class="mt-0.5 h-8"
                            />
                        </div>
                        <div>
                            <Label class="text-[11px]">Email</Label>
                            <Input
                                v-model="editForm.email"
                                type="email"
                                class="mt-0.5 h-8"
                            />
                        </div>
                        <div>
                            <Label class="text-[11px]">Phone</Label>
                            <Input
                                v-model="editForm.phone"
                                class="mt-0.5 h-8"
                            />
                        </div>
                        <div>
                            <Label class="text-[11px]">Duration Known</Label>
                            <Input
                                v-model="editForm.known_duration"
                                class="mt-0.5 h-8"
                            />
                        </div>
                        <div>
                            <Label class="text-[11px]">Notes</Label>
                            <Input
                                v-model="editForm.notes"
                                class="mt-0.5 h-8"
                            />
                        </div>
                    </div>
                    <div class="flex items-center gap-2">
                        <Button
                            type="submit"
                            size="sm"
                            :disabled="editForm.processing"
                        >
                            Submit Update for Approval
                        </Button>
                        <Button
                            type="button"
                            size="sm"
                            variant="outline"
                            @click="editingId = null"
                        >
                            Cancel
                        </Button>
                    </div>
                </form>
            </div>

            <!-- Pagination Footer -->
            <div
                v-if="filtered.length > 0"
                class="flex flex-wrap items-center justify-between gap-2 pt-2 border-t text-slate-600"
            >
                <span>
                    Page <strong>{{ currentPage }}</strong> of
                    <strong>{{ totalPages }}</strong> ({{ filtered.length }}
                    references)
                </span>
                <div class="flex items-center gap-1.5">
                    <select
                        v-model.number="pageSize"
                        class="h-7 rounded border border-slate-300 px-1.5 text-xs bg-white"
                        @change="currentPage = 1"
                    >
                        <option :value="5">5 / page</option>
                        <option :value="15">15 / page</option>
                        <option :value="25">25 / page</option>
                    </select>
                    <Button
                        type="button"
                        size="sm"
                        variant="outline"
                        class="h-7 px-2.5 text-xs"
                        :disabled="currentPage <= 1"
                        @click="currentPage--"
                    >
                        Prev
                    </Button>
                    <Button
                        type="button"
                        size="sm"
                        variant="outline"
                        class="h-7 px-2.5 text-xs"
                        :disabled="currentPage >= totalPages"
                        @click="currentPage++"
                    >
                        Next
                    </Button>
                </div>
            </div>
        </div>
    </div>
</template>
