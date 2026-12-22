<script setup lang="ts">
import { onBeforeUnmount, onMounted, ref, watch } from "vue";
import { router } from "@inertiajs/vue3";
import { Loader2, Mail, Search, X } from "@lucide/vue";
import { Input } from "@/components/ui/input";
import { Button } from "@/components/ui/button";

export interface LiveSearchSuggestion {
    id: number;
    uuid: string;
    employee_number: string;
    full_name: string;
    first_name: string;
    last_name: string | null;
    preferred_name: string | null;
    has_photo: boolean;
    work_email: string | null;
    personal_email: string | null;
    legal_entity_code: string;
    department_name: string | null;
    position_title: string | null;
    status_code: string;
    status_name: string;
}

const props = defineProps<{
    modelValue: string;
    role?: string;
    departmentId?: string;
    legalEntityId?: string;
    status?: string;
}>();

const emit = defineEmits<{
    (e: "update:modelValue", value: string): void;
    (e: "search", value: string): void;
}>();

const containerRef = ref<HTMLElement | null>(null);
const localQuery = ref(props.modelValue ?? "");
const suggestions = ref<LiveSearchSuggestion[]>([]);
const totalMatches = ref(0);
const isLoading = ref(false);
const isOpen = ref(false);
const activeIndex = ref(-1);

let suggestTimer: ReturnType<typeof setTimeout> | null = null;
let tableTimer: ReturnType<typeof setTimeout> | null = null;
let abortCtrl: AbortController | null = null;

watch(
    () => props.modelValue,
    (nextVal) => {
        const clean = nextVal ?? "";
        if (clean !== localQuery.value) {
            localQuery.value = clean;
            if (clean.trim() === "") {
                suggestions.value = [];
                totalMatches.value = 0;
                isOpen.value = false;
            }
        }
    },
);

const clearTimers = (): void => {
    if (suggestTimer !== null) {
        clearTimeout(suggestTimer);
        suggestTimer = null;
    }
    if (tableTimer !== null) {
        clearTimeout(tableTimer);
        tableTimer = null;
    }
};

const fetchSuggestions = async (term: string): Promise<void> => {
    const clean = term.trim();
    if (clean === "") {
        suggestions.value = [];
        totalMatches.value = 0;
        isOpen.value = false;
        isLoading.value = false;
        return;
    }

    if (abortCtrl) {
        abortCtrl.abort();
    }
    abortCtrl = new AbortController();
    isLoading.value = true;

    try {
        const params = new URLSearchParams({ search: clean });
        if (props.role) params.set("role", props.role);
        if (props.departmentId) params.set("department_id", props.departmentId);
        if (props.legalEntityId)
            params.set("legal_entity_id", props.legalEntityId);
        if (props.status) params.set("status", props.status);

        const res = await fetch(`/employees/live-search?${params.toString()}`, {
            headers: {
                Accept: "application/json",
                "X-Requested-With": "XMLHttpRequest",
            },
            signal: abortCtrl.signal,
        });
        if (!res.ok) return;

        const data = (await res.json()) as {
            total?: number;
            items?: LiveSearchSuggestion[];
        };
        suggestions.value = Array.isArray(data.items) ? data.items : [];
        totalMatches.value = Number(data.total ?? suggestions.value.length);
        activeIndex.value = -1;
        isOpen.value = true;
    } catch (err: any) {
        if (err?.name !== "AbortError") {
            suggestions.value = [];
        }
    } finally {
        isLoading.value = false;
    }
};

const onInput = (): void => {
    const val = localQuery.value;
    emit("update:modelValue", val);
    clearTimers();

    if (val.trim() === "") {
        if (abortCtrl) abortCtrl.abort();
        suggestions.value = [];
        totalMatches.value = 0;
        isOpen.value = false;
        isLoading.value = false;
        emit("search", "");
        return;
    }

    suggestTimer = setTimeout(() => {
        void fetchSuggestions(val);
    }, 180);

    tableTimer = setTimeout(() => {
        emit("search", val);
    }, 300);
};

const onFocus = (): void => {
    if (localQuery.value.trim() !== "") {
        if (suggestions.value.length > 0) {
            isOpen.value = true;
        } else {
            void fetchSuggestions(localQuery.value);
        }
    }
};

const submitNow = (): void => {
    clearTimers();
    isOpen.value = false;
    emit("update:modelValue", localQuery.value);
    emit("search", localQuery.value);
};

const clearInput = (): void => {
    clearTimers();
    if (abortCtrl) abortCtrl.abort();
    localQuery.value = "";
    suggestions.value = [];
    totalMatches.value = 0;
    isOpen.value = false;
    isLoading.value = false;
    emit("update:modelValue", "");
    emit("search", "");
};

const openEmployee = (item: LiveSearchSuggestion): void => {
    clearTimers();
    isOpen.value = false;
    router.visit(`/employees/${item.uuid}`);
};

const onKeydown = (e: KeyboardEvent): void => {
    if (e.key === "Escape") {
        isOpen.value = false;
        activeIndex.value = -1;
        return;
    }

    if (!isOpen.value || suggestions.value.length === 0) {
        return;
    }

    if (e.key === "ArrowDown") {
        e.preventDefault();
        activeIndex.value =
            (activeIndex.value + 1) % suggestions.value.length;
    } else if (e.key === "ArrowUp") {
        e.preventDefault();
        activeIndex.value =
            activeIndex.value <= 0
                ? suggestions.value.length - 1
                : activeIndex.value - 1;
    } else if (e.key === "Enter" && activeIndex.value >= 0) {
        e.preventDefault();
        const selected = suggestions.value[activeIndex.value];
        if (selected) {
            openEmployee(selected);
        }
    }
};

const handleOutsideClick = (e: MouseEvent): void => {
    if (
        containerRef.value &&
        !containerRef.value.contains(e.target as Node)
    ) {
        isOpen.value = false;
    }
};

onMounted(() => {
    document.addEventListener("mousedown", handleOutsideClick);
});

onBeforeUnmount(() => {
    clearTimers();
    if (abortCtrl) abortCtrl.abort();
    document.removeEventListener("mousedown", handleOutsideClick);
});
</script>

<template>
    <div ref="containerRef" class="relative w-full sm:w-96">
        <form class="flex items-center gap-1.5" @submit.prevent="submitNow">
            <div class="relative flex-1">
                <Search
                    class="w-4 h-4 text-slate-400 absolute left-3 top-1/2 -translate-y-1/2 pointer-events-none"
                />
                <Input
                    v-model="localQuery"
                    type="text"
                    autocomplete="off"
                    placeholder="Live search: full name, work/personal email, or emp ID..."
                    class="pl-9 pr-14 text-xs sm:text-sm"
                    @input="onInput"
                    @focus="onFocus"
                    @keydown="onKeydown"
                />
                <div
                    class="absolute right-2.5 top-1/2 -translate-y-1/2 flex items-center gap-1"
                >
                    <Loader2
                        v-if="isLoading"
                        class="w-3.5 h-3.5 text-slate-400 animate-spin"
                    />
                    <button
                        v-if="localQuery.length > 0"
                        type="button"
                        title="Clear search"
                        class="p-0.5 rounded-full text-slate-400 hover:text-slate-700 hover:bg-slate-100"
                        @click="clearInput"
                    >
                        <X class="w-3.5 h-3.5" />
                    </button>
                </div>
            </div>
            <Button type="submit" variant="secondary" size="sm" title="Search">
                <Search class="w-4 h-4" />
            </Button>
        </form>

        <!-- Interactive Live Suggestions Dropdown -->
        <div
            v-if="isOpen"
            class="absolute right-0 mt-1.5 w-full sm:w-[28rem] rounded-lg border border-slate-200 bg-white shadow-xl z-50 overflow-hidden"
        >
            <div
                v-if="suggestions.length === 0 && !isLoading"
                class="px-4 py-4 text-xs text-slate-500 text-center"
            >
                No employees matched
                <span class="font-semibold text-slate-700"
                    >"{{ localQuery }}"</span
                >
            </div>

            <ul v-else class="divide-y divide-slate-100 max-h-80 overflow-y-auto">
                <li
                    v-for="(item, idx) in suggestions"
                    :key="item.uuid"
                    class="px-3 py-2.5 cursor-pointer transition-colors flex items-start gap-2.5"
                    :class="
                        idx === activeIndex
                            ? 'bg-slate-100'
                            : 'hover:bg-slate-50'
                    "
                    @mousedown.prevent="openEmployee(item)"
                    @mouseenter="activeIndex = idx"
                >
                    <img
                        v-if="item.has_photo"
                        :src="`/employees/${item.uuid}/photo`"
                        :alt="item.full_name"
                        class="h-8 w-8 rounded-full object-cover border border-slate-200 shrink-0 mt-0.5"
                    />
                    <div
                        v-else
                        class="h-8 w-8 rounded-full bg-slate-900 text-white flex items-center justify-center text-[11px] font-bold shrink-0 mt-0.5"
                    >
                        {{ (item.first_name || "E")[0]
                        }}{{ item.last_name?.[0] ?? "" }}
                    </div>

                    <div class="min-w-0 flex-1">
                        <div class="flex items-center justify-between gap-2">
                            <p
                                class="text-xs font-semibold text-slate-900 truncate"
                            >
                                {{ item.full_name }}
                                <span
                                    v-if="item.preferred_name"
                                    class="font-normal text-slate-500"
                                >
                                    ({{ item.preferred_name }})
                                </span>
                            </p>
                            <span
                                class="font-mono text-[10px] font-semibold px-1.5 py-0.5 rounded bg-slate-100 text-slate-700 shrink-0"
                            >
                                {{ item.employee_number }}
                            </span>
                        </div>
                        <p class="text-[11px] text-slate-500 truncate">
                            {{ item.position_title ?? "—" }} ·
                            {{ item.legal_entity_code }}
                            <template v-if="item.department_name">
                                · {{ item.department_name }}
                            </template>
                        </p>
                        <div
                            v-if="item.work_email || item.personal_email"
                            class="mt-0.5 flex flex-wrap items-center gap-x-2.5 gap-y-0.5 text-[10px] text-slate-500"
                        >
                            <span
                                v-if="item.work_email"
                                class="inline-flex items-center gap-1 truncate max-w-full"
                            >
                                <Mail class="w-2.5 h-2.5 text-slate-400 shrink-0" />
                                {{ item.work_email }}
                            </span>
                            <span
                                v-if="
                                    item.personal_email &&
                                    item.personal_email !== item.work_email
                                "
                                class="text-emerald-700 truncate max-w-full"
                            >
                                Personal: {{ item.personal_email }}
                            </span>
                        </div>
                    </div>
                </li>
            </ul>

            <div
                v-if="suggestions.length > 0"
                class="px-3 py-2 bg-slate-50 border-t border-slate-100 flex items-center justify-between text-[11px] text-slate-600"
            >
                <span>
                    Showing {{ suggestions.length }} of
                    <strong>{{ totalMatches }}</strong> match(es)
                </span>
                <button
                    type="button"
                    class="font-medium text-blue-700 hover:underline"
                    @mousedown.prevent="submitNow"
                >
                    Filter table ({{ totalMatches }}) →
                </button>
            </div>
        </div>
    </div>
</template>
