<script setup lang="ts">
import { computed } from "vue";
import { usePage } from "@inertiajs/vue3";

export interface GenderOptionItem {
    id?: number;
    option_number?: string;
    code: string;
    name: string;
    is_active?: boolean;
}

const props = withDefaults(
    defineProps<{
        modelValue?: string | null;
        placeholder?: string;
        selectClass?: string;
        disabled?: boolean;
        required?: boolean;
    }>(),
    {
        modelValue: "",
        placeholder: "-- Select Gender --",
        selectClass:
            "w-full rounded-md border border-slate-300 px-2.5 py-1.5 text-xs bg-white",
        disabled: false,
        required: false,
    },
);

const emit = defineEmits<{
    (e: "update:modelValue", value: string): void;
}>();

const page = usePage();

const fallbackOptions: GenderOptionItem[] = [
    { code: "male", name: "Male" },
    { code: "female", name: "Female" },
    { code: "non_binary", name: "Non-Binary" },
    { code: "prefer_not_to_say", name: "Prefer Not to Say" },
];

const configuredOptions = computed<GenderOptionItem[]>(() => {
    const shared = ((page.props as any)?.siteSettings?.gender_options ??
        []) as GenderOptionItem[];
    return Array.isArray(shared) && shared.length > 0 ? shared : fallbackOptions;
});

const hasLegacyValue = computed(() => {
    const cur = String(props.modelValue ?? "").trim();
    if (!cur) return false;
    return !configuredOptions.value.some((o) => o.code === cur);
});

const onChange = (event: Event): void => {
    emit("update:modelValue", (event.target as HTMLSelectElement).value);
};
</script>

<template>
    <select
        :value="modelValue ?? ''"
        :class="selectClass"
        :disabled="disabled"
        :required="required"
        @change="onChange"
    >
        <option value="">{{ placeholder }}</option>
        <option
            v-for="opt in configuredOptions"
            :key="opt.code"
            :value="opt.code"
        >
            {{ opt.name }}
        </option>
        <option v-if="hasLegacyValue" :value="modelValue ?? ''">
            {{ modelValue }} (Custom)
        </option>
    </select>
</template>
