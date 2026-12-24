<script setup lang="ts">
import { computed, onMounted, ref, watch } from "vue";
import { router, useForm, usePage } from "@inertiajs/vue3";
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

interface GenderOptionRow {
    id: number;
    option_number: string;
    code: string;
    name: string;
    sort_order: number;
    is_active: boolean | number;
    usage_count?: number;
}

const props = defineProps<{
    genderOptions: GenderOptionRow[];
    perPage?: number;
}>();

const inertiaPage = usePage();
const siteSettings = computed(
    () => ((inertiaPage.props as any)?.siteSettings ?? {}) as Record<string, any>,
);
const orgPrefix = computed(() =>
    String(siteSettings.value.org_prefix || "NSG")
        .trim()
        .toUpperCase(),
);
const configuredPerPage = computed(() => {
    const shared = Number(siteSettings.value.pagination_per_page || 0);
    return props.perPage || (shared > 0 ? shared : 15);
});

const search = ref("");
const page = ref(1);
const pageSize = ref<number>(configuredPerPage.value);
const editingId = ref<number | null>(null);

watch(configuredPerPage, (val) => {
    if (val > 0) {
        pageSize.value = val;
    }
});

const suggestedOptionNumber = computed(() => {
    const year = new Date().getUTCFullYear();
    const maxId = (props.genderOptions ?? []).reduce(
        (max, r) => Math.max(max, Number(r.id || 0)),
        0,
    );
    const nextSeq = String(maxId + 1).padStart(4, "0");
    return `${orgPrefix.value}-GEN-${year}-${nextSeq}`;
});

const form = useForm({
    option_number: "",
    name: "",
    code: "",
    sort_order: ((props.genderOptions?.length ?? 0) + 1) as number,
    is_active: true,
});

const applySuggestedOptionNumber = (): void => {
    form.option_number = suggestedOptionNumber.value;
};

onMounted(() => {
    if (!form.option_number) {
        form.option_number = suggestedOptionNumber.value;
    }
});

const filtered = computed(() => {
    const q = search.value.trim().toLowerCase();
    const list = props.genderOptions ?? [];
    if (!q) return list;
    return list.filter((g) =>
        `${g.option_number} ${g.name} ${g.code}`.toLowerCase().includes(q),
    );
});

const totalPages = computed(() =>
    Math.max(1, Math.ceil(filtered.value.length / pageSize.value)),
);

const paged = computed(() => {
    const safePage = Math.min(Math.max(1, page.value), totalPages.value);
    const start = (safePage - 1) * pageSize.value;
    return filtered.value.slice(start, start + pageSize.value);
});

const rangeStart = computed(() =>
    filtered.value.length === 0 ? 0 : (page.value - 1) * pageSize.value + 1,
);
const rangeEnd = computed(() =>
    Math.min(filtered.value.length, page.value * pageSize.value),
);

const startEdit = (row: GenderOptionRow): void => {
    editingId.value = row.id;
    form.clearErrors();
    form.option_number = row.option_number;
    form.name = row.name;
    form.code = row.code;
    form.sort_order = Number(row.sort_order ?? 0);
    form.is_active = Boolean(row.is_active);
};

const resetForm = (): void => {
    editingId.value = null;
    form.reset();
    form.clearErrors();
    form.option_number = suggestedOptionNumber.value;
    form.sort_order = (props.genderOptions?.length ?? 0) + 1;
    form.is_active = true;
};

const submit = (): void => {
    if (editingId.value !== null) {
        form.patch(`/administration/settings/gender-options/${editingId.value}`, {
            preserveScroll: true,
            onSuccess: resetForm,
        });
    } else {
        form.post("/administration/settings/gender-options", {
            preserveScroll: true,
            onSuccess: resetForm,
        });
    }
};

const remove = (row: GenderOptionRow): void => {
    const usage = Number(row.usage_count ?? 0);
    if (usage > 0) {
        const ok = confirm(
            `'${row.name}' is currently assigned to ${usage} employee record(s).\n\nClick OK to unassign/clear gender on those ${usage} record(s) and delete this option.`,
        );
        if (!ok) return;
        router.delete(
            `/administration/settings/gender-options/${row.id}?clear_assigned=1`,
            { preserveScroll: true },
        );
        return;
    }

    if (!confirm(`Delete gender option '${row.name}'?`)) return;
    router.delete(`/administration/settings/gender-options/${row.id}`, {
        preserveScroll: true,
    });
};
</script>

<template>
    <div class="grid grid-cols-1 lg:grid-cols-3 gap-6 items-start">
        <Card>
            <CardHeader>
                <CardTitle class="text-base">
                    {{ editingId ? "Edit Gender Option" : "Add Gender Option" }}
                </CardTitle>
                <CardDescription>
                    Manage gender choices available across Employee Onboarding,
                    360° Profile, and Demographics Analytics.
                </CardDescription>
            </CardHeader>
            <CardContent>
                <form class="space-y-3 text-xs" @submit.prevent="submit">
                    <div>
                        <label class="block font-medium text-slate-700 mb-1">
                            Option Reference ID ({{ orgPrefix }} Prefix)
                        </label>
                        <div class="flex gap-1.5">
                            <Input
                                v-model="form.option_number"
                                :placeholder="suggestedOptionNumber"
                                class="font-mono text-xs"
                                required
                            />
                            <button
                                type="button"
                                class="px-2.5 text-xs font-medium rounded-md border border-slate-300 bg-slate-50 text-slate-700 hover:bg-slate-100 shrink-0"
                                :title="`Generate with ${orgPrefix} prefix`"
                                @click="applySuggestedOptionNumber"
                            >
                                Auto #
                            </button>
                        </div>
                        <p
                            v-if="form.errors.option_number"
                            class="text-red-600 mt-1"
                        >
                            {{ form.errors.option_number }}
                        </p>
                    </div>

                    <div>
                        <label class="block font-medium text-slate-700 mb-1">
                            Display Label *
                        </label>
                        <Input
                            v-model="form.name"
                            placeholder="e.g. Male / Female / Non-Binary"
                            required
                        />
                        <p v-if="form.errors.name" class="text-red-600 mt-1">
                            {{ form.errors.name }}
                        </p>
                    </div>

                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-2">
                        <div>
                            <label class="block font-medium text-slate-700 mb-1">
                                System Code (max 30)
                            </label>
                            <Input
                                v-model="form.code"
                                maxlength="30"
                                placeholder="e.g. non_binary"
                                class="font-mono text-xs"
                                :required="editingId !== null"
                            />
                            <p v-if="form.errors.code" class="text-red-600 mt-1">
                                {{ form.errors.code }}
                            </p>
                        </div>
                        <div>
                            <label class="block font-medium text-slate-700 mb-1">
                                Sort Order
                            </label>
                            <Input
                                v-model.number="form.sort_order"
                                type="number"
                                min="0"
                                max="9999"
                            />
                        </div>
                    </div>

                    <div class="pt-1">
                        <label class="inline-flex items-center gap-2 cursor-pointer">
                            <input
                                v-model="form.is_active"
                                type="checkbox"
                                class="rounded border-slate-300"
                            />
                            <span class="font-medium text-slate-700">
                                Active (available in employee dropdowns)
                            </span>
                        </label>
                    </div>

                    <div class="flex items-center gap-2 pt-2">
                        <Button
                            type="submit"
                            size="sm"
                            :disabled="form.processing"
                        >
                            {{
                                editingId
                                    ? "Save Changes"
                                    : "Add Gender Option"
                            }}
                        </Button>
                        <Button
                            v-if="editingId"
                            type="button"
                            size="sm"
                            variant="outline"
                            @click="resetForm"
                        >
                            Cancel
                        </Button>
                    </div>
                </form>
            </CardContent>
        </Card>

        <Card class="lg:col-span-2">
            <CardHeader class="pb-3">
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <CardTitle class="text-base">
                        Configured Gender Options ({{ filtered.length }})
                    </CardTitle>
                    <Input
                        v-model="search"
                        placeholder="Search label, code, or ID..."
                        class="w-56 h-8 text-xs"
                        @input="page = 1"
                    />
                </div>
            </CardHeader>
            <CardContent class="space-y-2 text-xs">
                <div
                    v-if="paged.length === 0"
                    class="p-4 text-center text-slate-500 border rounded-lg bg-slate-50"
                >
                    No gender options found.
                </div>

                <div
                    v-for="g in paged"
                    :key="g.id"
                    class="px-3 py-2.5 rounded-lg bg-slate-50/80 border border-slate-200 flex flex-wrap items-center justify-between gap-2"
                >
                    <div>
                        <div class="flex flex-wrap items-center gap-1.5">
                            <p class="font-semibold text-sm text-slate-900">
                                {{ g.name }}
                            </p>
                            <span class="font-mono text-xs text-slate-500">
                                ({{ g.code }})
                            </span>
                            <Badge variant="outline" class="font-mono text-[10px]">
                                {{ g.option_number }}
                            </Badge>
                        </div>
                        <div class="flex flex-wrap gap-1.5 mt-1">
                            <Badge
                                :variant="g.is_active ? 'default' : 'secondary'"
                            >
                                {{ g.is_active ? "Active" : "Inactive" }}
                            </Badge>
                            <Badge variant="outline">
                                Order: {{ g.sort_order }}
                            </Badge>
                            <Badge variant="secondary">
                                Assigned: {{ g.usage_count ?? 0 }}
                            </Badge>
                        </div>
                    </div>

                    <div class="flex items-center gap-1.5 shrink-0">
                        <button
                            type="button"
                            class="px-2.5 py-1 text-xs font-medium rounded-md border border-slate-300 bg-white text-slate-700 hover:bg-slate-50"
                            @click="startEdit(g)"
                        >
                            Edit
                        </button>
                        <button
                            type="button"
                            class="px-2.5 py-1 text-xs font-medium rounded-md border border-red-200 bg-white text-red-600 hover:bg-red-50"
                            @click="remove(g)"
                        >
                            Delete
                        </button>
                    </div>
                </div>

                <div
                    v-if="filtered.length > 0"
                    class="flex flex-wrap items-center justify-between gap-2 pt-2 border-t border-slate-200 text-slate-600"
                >
                    <span>
                        Showing
                        <strong>{{ rangeStart }}–{{ rangeEnd }}</strong> of
                        <strong>{{ filtered.length }}</strong> · Page
                        <strong>{{ page }}</strong> of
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
                        <Button
                            size="sm"
                            variant="outline"
                            class="h-7 px-2.5 text-xs"
                            :disabled="page <= 1"
                            @click="page--"
                        >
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
            </CardContent>
        </Card>
    </div>
</template>
