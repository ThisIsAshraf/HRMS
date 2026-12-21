<script setup lang="ts">
import { computed, ref, useAttrs, watch, type HTMLAttributes } from "vue";
import { Calendar } from "@lucide/vue";
import { cn } from "cn";
import {
    dateFormatPlaceholder,
    formatDateWithConfig,
    parseDateWithConfig,
    useDateTimeFormat,
} from "@/composables/useDateTimeFormat";

defineOptions({ inheritAttrs: false });

const props = defineProps<{
    modelValue?: string | number | null;
    class?: HTMLAttributes["class"];
}>();

const emit = defineEmits<{
    (e: "update:modelValue", payload: string): void;
}>();

const attrs = useAttrs();
const { dateFormat } = useDateTimeFormat();
const nativePickerRef = ref<HTMLInputElement | null>(null);

const isoValue = computed(() => {
    const raw = String(props.modelValue ?? "").trim();
    if (!raw) return "";
    if (/^\d{4}-\d{2}-\d{2}/.test(raw)) {
        return raw.slice(0, 10);
    }
    return parseDateWithConfig(raw, dateFormat.value) ?? "";
});

const displayValue = ref("");

const syncDisplayFromModel = (): void => {
    displayValue.value = isoValue.value
        ? formatDateWithConfig(isoValue.value, dateFormat.value)
        : "";
};

watch([isoValue, dateFormat], syncDisplayFromModel, { immediate: true });

const placeholderText = computed(() => {
    const attrPlaceholder = attrs.placeholder;
    if (typeof attrPlaceholder === "string" && attrPlaceholder.trim() !== "") {
        return attrPlaceholder;
    }
    return dateFormatPlaceholder(dateFormat.value);
});

const splitClassTokens = computed(() => {
    const raw = typeof props.class === "string" ? props.class : "";
    const tokens = raw.split(/\s+/).filter(Boolean);
    const wrapperPattern =
        /(?:^|:)(?:w-|min-w-|max-w-|m-|mt-|mb-|ml-|mr-|mx-|my-|flex-|grow|shrink|col-span-)/;

    const wrapperTokens: string[] = [];
    const inputTokens: string[] = [];

    for (const token of tokens) {
        if (wrapperPattern.test(token)) {
            wrapperTokens.push(token);
        } else {
            inputTokens.push(token);
        }
    }

    const hasWidth = wrapperTokens.some((t) => /(?:^|:)w-/.test(t));
    if (!hasWidth) {
        wrapperTokens.unshift("w-full");
    }

    return {
        wrapper: wrapperTokens.join(" "),
        input: inputTokens.join(" "),
    };
});

const textInputAttrs = computed(() => {
    const copy: Record<string, unknown> = {};
    for (const [k, v] of Object.entries(attrs)) {
        if (k === "type" || k === "min" || k === "max" || k === "placeholder") {
            continue;
        }
        copy[k] = v;
    }
    return copy;
});

const commitTypedValue = (): void => {
    const clean = displayValue.value.trim();
    if (clean === "") {
        emit("update:modelValue", "");
        return;
    }
    const parsed = parseDateWithConfig(clean, dateFormat.value);
    if (parsed !== null) {
        emit("update:modelValue", parsed);
        displayValue.value = parsed
            ? formatDateWithConfig(parsed, dateFormat.value)
            : "";
    } else {
        // Revert invalid manual entry back to last valid date
        syncDisplayFromModel();
    }
};

const onNativePickerChange = (event: Event): void => {
    const picked = (event.target as HTMLInputElement).value;
    emit("update:modelValue", picked);
    displayValue.value = picked
        ? formatDateWithConfig(picked, dateFormat.value)
        : "";
};

const openNativePicker = (): void => {
    const el = nativePickerRef.value;
    if (!el || Boolean(attrs.disabled) || Boolean(attrs.readonly)) return;
    try {
        if (typeof el.showPicker === "function") {
            el.showPicker();
            return;
        }
    } catch {
        // Fallback below
    }
    el.focus();
    el.click();
};
</script>

<template>
    <div :class="cn('relative inline-flex items-center', splitClassTokens.wrapper)">
        <input
            v-model="displayValue"
            type="text"
            inputmode="numeric"
            autocomplete="off"
            data-slot="input"
            :placeholder="placeholderText"
            v-bind="textInputAttrs"
            :class="
                cn(
                    'file:text-foreground placeholder:text-muted-foreground selection:bg-primary selection:text-primary-foreground dark:bg-input/30 border-input h-9 w-full min-w-0 rounded-md border bg-transparent px-3 pr-8 py-1 text-base shadow-xs transition-[color,box-shadow] outline-none disabled:pointer-events-none disabled:cursor-not-allowed disabled:opacity-50 md:text-sm',
                    'focus-visible:border-ring focus-visible:ring-ring/50 focus-visible:ring-3',
                    'aria-invalid:ring-destructive/20 dark:aria-invalid:ring-destructive/40 aria-invalid:border-destructive',
                    splitClassTokens.input,
                )
            "
            @blur="commitTypedValue"
            @keydown.enter="commitTypedValue"
        />
        <input
            ref="nativePickerRef"
            type="date"
            tabindex="-1"
            aria-hidden="true"
            :value="isoValue"
            :min="attrs.min as string | undefined"
            :max="attrs.max as string | undefined"
            :disabled="Boolean(attrs.disabled)"
            class="absolute inset-0 w-full h-full opacity-0 pointer-events-none"
            @change="onNativePickerChange"
        />
        <button
            type="button"
            tabindex="-1"
            :disabled="Boolean(attrs.disabled)"
            :title="`Pick date (${placeholderText})`"
            class="absolute right-2 inline-flex items-center justify-center text-slate-500 hover:text-slate-900 disabled:opacity-40 cursor-pointer"
            @click="openNativePicker"
        >
            <Calendar class="w-3.5 h-3.5" />
        </button>
    </div>
</template>
