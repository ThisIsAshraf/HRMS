<script setup lang="ts">
export interface SectionOption {
    key: string;
    label: string;
    count?: number;
}

defineProps<{
    title?: string;
    sections: SectionOption[];
    modelValue: string;
}>();

const emit = defineEmits<{
    (e: 'update:modelValue', value: string): void;
}>();
</script>

<template>
    <div class="rounded-xl border border-slate-200 bg-white p-3.5 shadow-xs space-y-2.5">
        <p class="text-[11px] font-bold uppercase tracking-wider text-slate-500">
            {{ title ?? 'Select Sub-Module / Section' }}
        </p>
        <div class="flex flex-col lg:flex-row lg:items-center gap-2.5">
            <select
                :value="modelValue"
                class="w-full lg:w-96 rounded-lg border-2 border-slate-300 bg-white px-3 py-2 text-sm font-medium text-slate-900 focus:border-slate-900 focus:outline-none"
                @change="emit('update:modelValue', ($event.target as HTMLSelectElement).value)"
            >
                <option v-for="(sec, idx) in sections" :key="sec.key" :value="sec.key">
                    {{ idx + 1 }}. {{ sec.label }}{{ sec.count !== undefined ? ` (${sec.count})` : '' }}
                </option>
            </select>

            <div class="flex flex-wrap gap-1.5">
                <button
                    v-for="sec in sections"
                    :key="sec.key"
                    type="button"
                    class="rounded-md border px-2.5 py-1.5 text-xs font-medium transition-colors"
                    :class="modelValue === sec.key
                        ? 'border-slate-900 bg-slate-900 text-white shadow-2xs'
                        : 'border-slate-200 bg-slate-50 text-slate-700 hover:bg-slate-100'"
                    @click="emit('update:modelValue', sec.key)"
                >
                    {{ sec.label }}
                    <span v-if="sec.count !== undefined" class="ml-1 opacity-75">({{ sec.count }})</span>
                </button>
            </div>
        </div>
    </div>
</template>
