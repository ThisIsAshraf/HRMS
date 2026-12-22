<script setup lang="ts">
import { computed, onBeforeUnmount, onMounted, ref, watch } from "vue";
import { Link, usePage } from "@inertiajs/vue3";
import { Check, ChevronDown, Search, UserPlus, Users, X } from "@lucide/vue";
import { Badge } from "@/components/ui/badge";
import { Button } from "@/components/ui/button";

export interface LinkablePersonOption {
    id: number;
    uuid?: string;
    person_ref?: string;
    first_name: string;
    last_name: string | null;
    preferred_name?: string;
    full_name?: string;
    employee_number?: string;
    legal_entity_code?: string;
    legal_entity_name?: string;
    email?: string;
    status_name?: string;
    active_employments_count?: number;
}

export interface LinkablePersonPage {
    data: LinkablePersonOption[];
    current_page: number;
    last_page: number;
    per_page: number;
    total: number;
    from: number;
    to: number;
}

const props = defineProps<{
    modelValue: number | string;
    initialPage?: LinkablePersonPage | null;
    fallbackPersons?: LinkablePersonOption[];
    policy?: {
        allow_link_existing_person?: boolean;
        require_active_workforce?: boolean;
        per_page?: number;
    } | null;
}>();

const emit = defineEmits<{
    (e: "update:modelValue", value: number | string): void;
    (e: "selected", person: LinkablePersonOption | null): void;
}>();

const inertiaPage = usePage();
const canManageSettings = computed(() => {
    const u = (inertiaPage.props as any)?.auth?.user;
    if (!u) return false;
    const roles: string[] = Array.isArray(u.roles) ? u.roles : [];
    const perms: string[] = Array.isArray(u.permissions) ? u.permissions : [];
    return (
        roles.includes("global_super_admin") ||
        roles.includes("global_hr_admin") ||
        perms.includes("audit.view")
    );
});

const isEnabled = computed(
    () => props.policy?.allow_link_existing_person !== false,
);

const mode = ref<"new" | "existing">(props.modelValue ? "existing" : "new");
const dropdownOpen = ref(false);
const loading = ref(false);
const searchQuery = ref("");
const rootRef = ref<HTMLElement | null>(null);
const searchInputRef = ref<HTMLInputElement | null>(null);
let debounceTimer: ReturnType<typeof setTimeout> | null = null;

const makeFallbackPage = (): LinkablePersonPage => {
    const list = props.fallbackPersons ?? [];
    return {
        data: list,
        current_page: 1,
        last_page: 1,
        per_page: props.policy?.per_page ?? 10,
        total: list.length,
        from: list.length > 0 ? 1 : 0,
        to: list.length,
    };
};

const pageData = ref<LinkablePersonPage>(
    props.initialPage ?? makeFallbackPage(),
);

const selectedPerson = ref<LinkablePersonOption | null>(
    props.modelValue
        ? (pageData.value.data.find(
              (p) => String(p.id) === String(props.modelValue),
          ) ?? null)
        : null,
);

const displayNameFor = (p: LinkablePersonOption): string =>
    p.full_name || `${p.first_name ?? ""} ${p.last_name ?? ""}`.trim();

const fetchPage = async (pageNum: number): Promise<void> => {
    loading.value = true;
    try {
        const params = new URLSearchParams({
            q: searchQuery.value.trim(),
            page: String(pageNum),
            per_page: String(props.policy?.per_page ?? 10),
        });
        const resp = await fetch(
            `/employees/existing-persons/search?${params.toString()}`,
            {
                headers: {
                    Accept: "application/json",
                    "X-Requested-With": "XMLHttpRequest",
                },
                credentials: "same-origin",
            },
        );
        if (resp.ok) {
            pageData.value = (await resp.json()) as LinkablePersonPage;
        }
    } finally {
        loading.value = false;
    }
};

const onSearchInput = (): void => {
    if (debounceTimer) clearTimeout(debounceTimer);
    debounceTimer = setTimeout(() => {
        void fetchPage(1);
    }, 220);
};

const switchMode = (nextMode: "new" | "existing"): void => {
    mode.value = nextMode;
    if (nextMode === "new") {
        clearSelection();
        dropdownOpen.value = false;
    } else {
        dropdownOpen.value = true;
        setTimeout(() => searchInputRef.value?.focus(), 20);
    }
};

const selectPerson = (person: LinkablePersonOption): void => {
    selectedPerson.value = person;
    emit("update:modelValue", person.id);
    emit("selected", person);
    dropdownOpen.value = false;
};

const clearSelection = (): void => {
    selectedPerson.value = null;
    emit("update:modelValue", "");
    emit("selected", null);
};

const toggleDropdown = (): void => {
    dropdownOpen.value = !dropdownOpen.value;
    if (dropdownOpen.value) {
        setTimeout(() => searchInputRef.value?.focus(), 20);
    }
};

const onOutsideClick = (e: MouseEvent): void => {
    if (rootRef.value && !rootRef.value.contains(e.target as Node)) {
        dropdownOpen.value = false;
    }
};

onMounted(() => document.addEventListener("mousedown", onOutsideClick));
onBeforeUnmount(() => {
    document.removeEventListener("mousedown", onOutsideClick);
    if (debounceTimer) clearTimeout(debounceTimer);
});

watch(
    () => props.modelValue,
    (val) => {
        if (!val) {
            selectedPerson.value = null;
        }
    },
);
</script>

<template>
    <div
        v-if="isEnabled"
        ref="rootRef"
        class="rounded-lg border border-slate-200 bg-slate-50/70 p-3 space-y-2.5 text-xs"
    >
        <div class="flex flex-wrap items-center justify-between gap-2">
            <div class="inline-flex rounded-md border border-slate-300 bg-white p-0.5">
                <button
                    type="button"
                    class="px-2.5 py-1 rounded text-xs font-medium inline-flex items-center gap-1.5 transition"
                    :class="
                        mode === 'new'
                            ? 'bg-slate-900 text-white'
                            : 'text-slate-600 hover:text-slate-900'
                    "
                    @click="switchMode('new')"
                >
                    <UserPlus class="w-3.5 h-3.5" />
                    New Employee Identity
                </button>
                <button
                    type="button"
                    class="px-2.5 py-1 rounded text-xs font-medium inline-flex items-center gap-1.5 transition"
                    :class="
                        mode === 'existing'
                            ? 'bg-slate-900 text-white'
                            : 'text-slate-600 hover:text-slate-900'
                    "
                    @click="switchMode('existing')"
                >
                    <Users class="w-3.5 h-3.5" />
                    Add Second Entity to Existing Employee
                </button>
            </div>

            <Link
                v-if="canManageSettings"
                href="/administration/settings?tab=onboarding-packet"
                class="text-[11px] font-medium text-blue-700 hover:underline"
            >
                Form Settings →
            </Link>
        </div>

        <p v-if="mode === 'new'" class="text-[11px] text-slate-500">
            Standard hire mode — creates a brand-new global person profile below.
            Switch to <strong>Add Second Entity</strong> only if an active employee
            is taking an additional assignment under another company / country.
        </p>

        <!-- Searchable & Paginated Existing Active Person Picker -->
        <div v-else class="space-y-2 relative">
            <p class="text-[11px] text-slate-600">
                Search active employees by name, employee #, email, or entity
                (deleted employees are automatically excluded).
            </p>

            <!-- Trigger Button -->
            <button
                type="button"
                class="w-full min-h-9 rounded-md border border-slate-300 bg-white px-3 py-1.5 text-left flex items-center justify-between gap-2 hover:border-slate-400"
                @click="toggleDropdown"
            >
                <div v-if="selectedPerson" class="flex flex-wrap items-center gap-1.5 min-w-0">
                    <Badge
                        v-if="selectedPerson.person_ref"
                        variant="outline"
                        class="font-mono text-[10px]"
                    >
                        {{ selectedPerson.person_ref }}
                    </Badge>
                    <span class="font-semibold text-slate-900 truncate">
                        {{ displayNameFor(selectedPerson) }}
                    </span>
                    <span
                        v-if="selectedPerson.employee_number"
                        class="font-mono text-[11px] text-slate-500"
                    >
                        (#{{ selectedPerson.employee_number }} ·
                        {{ selectedPerson.legal_entity_code }})
                    </span>
                </div>
                <span v-else class="text-slate-400">
                    Search &amp; select an existing active employee...
                </span>

                <div class="flex items-center gap-1.5 shrink-0">
                    <X
                        v-if="selectedPerson"
                        class="w-3.5 h-3.5 text-slate-400 hover:text-red-600"
                        @click.stop="clearSelection"
                    />
                    <ChevronDown class="w-4 h-4 text-slate-400" />
                </div>
            </button>

            <!-- Dropdown Panel with Live Search + Server Pagination -->
            <div
                v-if="dropdownOpen"
                class="absolute left-0 right-0 z-50 mt-1 rounded-lg border border-slate-200 bg-white shadow-xl overflow-hidden"
            >
                <div class="p-2 border-b bg-slate-50">
                    <div class="relative">
                        <Search
                            class="w-3.5 h-3.5 text-slate-400 absolute left-2.5 top-2.5"
                        />
                        <input
                            ref="searchInputRef"
                            v-model="searchQuery"
                            type="text"
                            placeholder="Search name, employee #, email, entity..."
                            class="w-full h-8 rounded-md border border-slate-300 bg-white pl-8 pr-3 text-xs focus:outline-none focus:border-slate-500"
                            @input="onSearchInput"
                        />
                    </div>
                </div>

                <div
                    v-if="loading"
                    class="p-4 text-center text-slate-400 text-xs"
                >
                    Searching active directory...
                </div>

                <div
                    v-else-if="pageData.data.length === 0"
                    class="p-4 text-center text-slate-400 text-xs"
                >
                    No active employees match "{{ searchQuery }}".
                </div>

                <div v-else class="max-h-60 overflow-y-auto divide-y">
                    <button
                        v-for="p in pageData.data"
                        :key="p.id"
                        type="button"
                        class="w-full px-3 py-2 text-left flex items-center justify-between gap-2 hover:bg-slate-50 transition"
                        :class="
                            String(modelValue) === String(p.id)
                                ? 'bg-blue-50/70'
                                : ''
                        "
                        @click="selectPerson(p)"
                    >
                        <div class="min-w-0">
                            <div class="flex flex-wrap items-center gap-1.5">
                                <span class="font-semibold text-slate-900">
                                    {{ displayNameFor(p) }}
                                </span>
                                <Badge
                                    v-if="p.employee_number"
                                    variant="outline"
                                    class="font-mono text-[10px]"
                                >
                                    #{{ p.employee_number }}
                                </Badge>
                                <Badge
                                    v-if="p.legal_entity_code"
                                    variant="secondary"
                                    class="text-[10px]"
                                >
                                    {{ p.legal_entity_code }}
                                </Badge>
                            </div>
                            <p class="text-[11px] text-slate-500 truncate mt-0.5">
                                <span v-if="p.person_ref" class="font-mono mr-1.5">{{
                                    p.person_ref
                                }}</span>
                                <span v-if="p.email">{{ p.email }} · </span>
                                <span>{{ p.status_name || "Active" }}</span>
                            </p>
                        </div>
                        <Check
                            v-if="String(modelValue) === String(p.id)"
                            class="w-4 h-4 text-blue-600 shrink-0"
                        />
                    </button>
                </div>

                <div
                    v-if="pageData.total > 0"
                    class="px-3 py-2 border-t bg-slate-50 flex items-center justify-between gap-2 text-[11px] text-slate-600"
                >
                    <span>
                        Showing <strong>{{ pageData.from }}–{{ pageData.to }}</strong>
                        of <strong>{{ pageData.total }}</strong> · Page
                        <strong>{{ pageData.current_page }}</strong> /
                        <strong>{{ pageData.last_page }}</strong>
                    </span>
                    <div class="flex items-center gap-1">
                        <Button
                            type="button"
                            size="sm"
                            variant="outline"
                            class="h-6 px-2 text-[11px]"
                            :disabled="loading || pageData.current_page <= 1"
                            @click="fetchPage(pageData.current_page - 1)"
                        >
                            Prev
                        </Button>
                        <Button
                            type="button"
                            size="sm"
                            variant="outline"
                            class="h-6 px-2 text-[11px]"
                            :disabled="
                                loading ||
                                pageData.current_page >= pageData.last_page
                            "
                            @click="fetchPage(pageData.current_page + 1)"
                        >
                            Next
                        </Button>
                    </div>
                </div>
            </div>
        </div>
    </div>
</template>
