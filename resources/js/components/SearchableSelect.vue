<script setup lang="ts">
import { computed, onBeforeUnmount, onMounted, ref, watch } from "vue";
import { Check, ChevronDown, Search, X } from "@lucide/vue";

export interface SelectOption {
    value: string | number;
    label: string;
    sublabel?: string;
}

const props = withDefaults(
    defineProps<{
        modelValue: string | number | Array<string | number>;
        options: SelectOption[];
        placeholder?: string;
        searchPlaceholder?: string;
        multiple?: boolean;
        disabled?: boolean;
        emptyText?: string;
    }>(),
    {
        placeholder: "Select an option...",
        searchPlaceholder: "Type to search...",
        multiple: false,
        disabled: false,
        emptyText: "No matching records found.",
    },
);

const emit = defineEmits<{
    (
        e: "update:modelValue",
        value: string | number | Array<string | number>,
    ): void;
    (e: "change", value: string | number | Array<string | number>): void;
}>();

const open = ref(false);
const query = ref("");
const rootRef = ref<HTMLElement | null>(null);
const inputRef = ref<HTMLInputElement | null>(null);

const normalizedSelected = computed((): Array<string | number> => {
    if (props.multiple) {
        return Array.isArray(props.modelValue) ? [...props.modelValue] : [];
    }
    if (
        props.modelValue !== "" &&
        props.modelValue !== null &&
        props.modelValue !== undefined &&
        !Array.isArray(props.modelValue)
    ) {
        return [props.modelValue];
    }
    return [];
});

const isSelected = (val: string | number): boolean =>
    normalizedSelected.value.some((v) => String(v) === String(val));

const filteredOptions = computed(() => {
    const q = query.value.trim().toLowerCase();
    if (!q) return props.options;
    return props.options.filter(
        (opt) =>
            opt.label.toLowerCase().includes(q) ||
            (opt.sublabel && opt.sublabel.toLowerCase().includes(q)),
    );
});

const selectedLabels = computed(() =>
    props.options.filter((opt) => isSelected(opt.value)),
);

const toggleDropdown = (): void => {
    if (props.disabled) return;
    open.value = !open.value;
    if (open.value) {
        query.value = "";
        setTimeout(() => inputRef.value?.focus(), 10);
    }
};

const selectOption = (opt: SelectOption): void => {
    if (props.multiple) {
        const current = [...normalizedSelected.value];
        const idx = current.findIndex((v) => String(v) === String(opt.value));
        if (idx >= 0) {
            current.splice(idx, 1);
        } else {
            current.push(opt.value);
        }
        emit("update:modelValue", current);
        emit("change", current);
    } else {
        emit("update:modelValue", opt.value);
        emit("change", opt.value);
        open.value = false;
        query.value = "";
    }
};

const removeTag = (val: string | number): void => {
    if (!props.multiple) {
        emit("update:modelValue", "");
        emit("change", "");
        return;
    }
    const next = normalizedSelected.value.filter(
        (v) => String(v) !== String(val),
    );
    emit("update:modelValue", next);
    emit("change", next);
};

const selectAllFiltered = (): void => {
    if (!props.multiple) return;
    const merged = new Map<string, string | number>();
    for (const v of normalizedSelected.value) merged.set(String(v), v);
    for (const opt of filteredOptions.value)
        merged.set(String(opt.value), opt.value);
    const next = Array.from(merged.values());
    emit("update:modelValue", next);
    emit("change", next);
};

const clearAll = (): void => {
    const next = props.multiple ? [] : "";
    emit("update:modelValue", next);
    emit("change", next);
};

const onClickOutside = (e: MouseEvent): void => {
    if (rootRef.value && !rootRef.value.contains(e.target as Node)) {
        open.value = false;
    }
};

onMounted(() => document.addEventListener("mousedown", onClickOutside));
onBeforeUnmount(() =>
    document.removeEventListener("mousedown", onClickOutside),
);

watch(
    () => props.disabled,
    (val) => {
        if (val) open.value = false;
    },
);
</script>

<template>
    <div ref="rootRef" class="relative w-full text-xs">
        <button
            type="button"
            :disabled="disabled"
            class="w-full min-h-9 rounded-md border border-slate-300 bg-white px-2.5 py-1.5 text-left flex items-center justify-between gap-2 hover:border-slate-400 focus:outline-none focus:ring-2 focus:ring-slate-900/15 disabled:bg-slate-100 disabled:cursor-not-allowed"
            @click="toggleDropdown"
        >
            <div class="flex flex-wrap items-center gap-1 min-w-0 flex-1">
                <template v-if="multiple && selectedLabels.length > 0">
                    <span
                        v-for="item in selectedLabels.slice(0, 4)"
                        :key="String(item.value)"
                        class="inline-flex items-center gap-1 rounded bg-slate-100 border border-slate-300 px-1.5 py-0.5 text-[11px] font-medium text-slate-800"
                    >
                        <span class="truncate max-w-36">{{ item.label }}</span>
                        <X
                            class="w-3 h-3 text-slate-500 hover:text-red-600 cursor-pointer"
                            @click.stop="removeTag(item.value)"
                        />
                    </span>
                    <span
                        v-if="selectedLabels.length > 4"
                        class="text-[11px] font-semibold text-blue-700 px-1"
                    >
                        +{{ selectedLabels.length - 4 }} more
                    </span>
                </template>
                <span
                    v-else-if="!multiple && selectedLabels.length === 1"
                    class="truncate text-slate-900 font-medium"
                >
                    {{ selectedLabels[0].label }}
                </span>
                <span v-else class="truncate text-slate-400">
                    {{ placeholder }}
                </span>
            </div>

            <div class="flex items-center gap-1 shrink-0">
                <X
                    v-if="selectedLabels.length > 0 && !disabled"
                    class="w-3.5 h-3.5 text-slate-400 hover:text-slate-700"
                    @click.stop="clearAll"
                />
                <ChevronDown class="w-4 h-4 text-slate-400" />
            </div>
        </button>

        <div
            v-if="open"
            class="absolute z-50 mt-1 w-full min-w-60 rounded-md border border-slate-200 bg-white shadow-lg"
        >
            <div class="p-2 border-b bg-slate-50/80 space-y-1.5">
                <div class="relative">
                    <Search
                        class="w-3.5 h-3.5 text-slate-400 absolute left-2.5 top-2"
                    />
                    <input
                        ref="inputRef"
                        v-model="query"
                        type="text"
                        :placeholder="searchPlaceholder"
                        class="w-full rounded border border-slate-300 bg-white pl-7 pr-2 py-1 text-xs focus:outline-none focus:border-slate-500"
                    />
                </div>
                <div
                    v-if="multiple"
                    class="flex items-center justify-between text-[11px] text-slate-500 px-0.5"
                >
                    <span>{{ normalizedSelected.length }} selected</span>
                    <div class="space-x-2">
                        <button
                            type="button"
                            class="text-blue-600 hover:underline font-medium"
                            @click="selectAllFiltered"
                        >
                            Select All ({{ filteredOptions.length }})
                        </button>
                        <button
                            v-if="normalizedSelected.length > 0"
                            type="button"
                            class="text-red-600 hover:underline"
                            @click="clearAll"
                        >
                            Clear
                        </button>
                    </div>
                </div>
            </div>

            <div class="max-h-56 overflow-y-auto divide-y divide-slate-100">
                <button
                    v-for="opt in filteredOptions"
                    :key="String(opt.value)"
                    type="button"
                    class="w-full px-3 py-2 text-left flex items-center justify-between gap-2 hover:bg-slate-50 transition"
                    :class="isSelected(opt.value) ? 'bg-blue-50/60' : ''"
                    @click="selectOption(opt)"
                >
                    <div class="min-w-0">
                        <p class="font-medium text-slate-900 truncate">
                            {{ opt.label }}
                        </p>
                        <p
                            v-if="opt.sublabel"
                            class="text-[11px] text-slate-500 truncate"
                        >
                            {{ opt.sublabel }}
                        </p>
                    </div>
                    <Check
                        v-if="isSelected(opt.value)"
                        class="w-4 h-4 text-blue-600 shrink-0"
                    />
                </button>
                <p
                    v-if="filteredOptions.length === 0"
                    class="p-3 text-center text-slate-400"
                >
                    {{ emptyText }}
                </p>
            </div>
        </div>
    </div>
</template>
