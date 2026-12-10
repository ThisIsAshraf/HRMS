<script setup lang="ts">
import { computed, onUnmounted, ref, watch } from 'vue';
import { UploadCloud, FileText, Image as ImageIcon, X } from '@lucide/vue';

const props = withDefaults(
    defineProps<{
        modelValue?: File | null;
        accept?: string;
        label?: string;
        hint?: string;
        required?: boolean;
        compact?: boolean;
    }>(),
    {
        modelValue: null,
        accept: '*/*',
        label: 'Click to upload or drag and drop a file',
        hint: 'Supports PDF, PNG, JPG, CSV, XLSX (Max 10 MB)',
        required: false,
        compact: false,
    }
);

const emit = defineEmits<{
    (e: 'update:modelValue', file: File | null): void;
    (e: 'selected', file: File): void;
}>();

const inputRef = ref<HTMLInputElement | null>(null);
const isDragging = ref(false);
const selectedFile = ref<File | null>(props.modelValue ?? null);
const previewUrl = ref<string | null>(null);

watch(
    () => props.modelValue,
    (val) => {
        selectedFile.value = val ?? null;
        if (!val && previewUrl.value) {
            URL.revokeObjectURL(previewUrl.value);
            previewUrl.value = null;
        }
    }
);

const isImage = computed(() => Boolean(selectedFile.value && selectedFile.value.type.startsWith('image/')));

const formattedSize = computed(() => {
    if (!selectedFile.value) return '';
    const bytes = selectedFile.value.size;
    if (bytes < 1024) return `${bytes} B`;
    if (bytes < 1024 * 1024) return `${(bytes / 1024).toFixed(1)} KB`;
    return `${(bytes / (1024 * 1024)).toFixed(2)} MB`;
});

const applyFile = (file: File | null): void => {
    if (previewUrl.value) {
        URL.revokeObjectURL(previewUrl.value);
        previewUrl.value = null;
    }
    selectedFile.value = file;
    if (file && file.type.startsWith('image/')) {
        previewUrl.value = URL.createObjectURL(file);
    }
    emit('update:modelValue', file);
    if (file) emit('selected', file);
};

const onInputChange = (e: Event): void => {
    const file = (e.target as HTMLInputElement).files?.[0] ?? null;
    applyFile(file);
};

const onDrop = (e: DragEvent): void => {
    isDragging.value = false;
    const file = e.dataTransfer?.files?.[0] ?? null;
    if (file) applyFile(file);
};

const clearFile = (): void => {
    if (inputRef.value) inputRef.value.value = '';
    applyFile(null);
};

onUnmounted(() => {
    if (previewUrl.value) URL.revokeObjectURL(previewUrl.value);
});
</script>

<template>
    <div class="w-full">
        <input
            ref="inputRef"
            type="file"
            :accept="accept"
            :required="required && !selectedFile"
            class="sr-only"
            @change="onInputChange"
        />

        <!-- Empty Dropzone State -->
        <div
            v-if="!selectedFile"
            role="button"
            tabindex="0"
            class="group relative flex flex-col items-center justify-center rounded-xl border-2 border-dashed transition cursor-pointer text-center"
            :class="[
                compact ? 'px-4 py-3.5' : 'px-6 py-6',
                isDragging
                    ? 'border-blue-600 bg-blue-50/70'
                    : 'border-slate-300 bg-slate-50/60 hover:border-slate-400 hover:bg-slate-100/70',
            ]"
            @click="inputRef?.click()"
            @keydown.enter.prevent="inputRef?.click()"
            @keydown.space.prevent="inputRef?.click()"
            @dragover.prevent="isDragging = true"
            @dragleave.prevent="isDragging = false"
            @drop.prevent="onDrop"
        >
            <div
                class="flex items-center justify-center rounded-full bg-white border border-slate-200 shadow-2xs group-hover:scale-105 transition"
                :class="compact ? 'h-8 w-8 mb-1.5' : 'h-11 w-11 mb-2.5'"
            >
                <UploadCloud :class="compact ? 'w-4 h-4 text-blue-600' : 'w-5 h-5 text-blue-600'" />
            </div>
            <p class="font-semibold text-slate-800" :class="compact ? 'text-xs' : 'text-sm'">
                <span class="text-blue-600 underline underline-offset-2">Choose file</span> or drag & drop here
            </p>
            <p class="text-[11px] text-slate-500 mt-0.5">{{ label }}</p>
            <p class="text-[10px] text-slate-400 mt-0.5">{{ hint }}</p>
        </div>

        <!-- Selected File Preview Card -->
        <div
            v-else
            class="flex items-center justify-between gap-3 rounded-xl border border-emerald-200 bg-emerald-50/60 px-3.5 py-2.5"
        >
            <div class="flex items-center gap-3 min-w-0">
                <img
                    v-if="isImage && previewUrl"
                    :src="previewUrl"
                    alt="Preview"
                    class="h-11 w-11 rounded-lg object-cover border border-slate-200 bg-white shrink-0"
                />
                <div
                    v-else
                    class="h-10 w-10 rounded-lg bg-white border border-emerald-200 flex items-center justify-center shrink-0"
                >
                    <ImageIcon v-if="isImage" class="w-5 h-5 text-emerald-700" />
                    <FileText v-else class="w-5 h-5 text-emerald-700" />
                </div>
                <div class="min-w-0">
                    <p class="text-xs font-semibold text-slate-900 truncate">{{ selectedFile.name }}</p>
                    <p class="text-[11px] text-slate-500">{{ formattedSize }} · Ready to upload</p>
                </div>
            </div>

            <div class="flex items-center gap-1.5 shrink-0">
                <button
                    type="button"
                    class="rounded-md border border-slate-300 bg-white px-2.5 py-1 text-[11px] font-medium text-slate-700 hover:bg-slate-50"
                    @click="inputRef?.click()"
                >
                    Change
                </button>
                <button
                    type="button"
                    class="rounded-md p-1 text-slate-400 hover:text-red-600 hover:bg-red-50 transition"
                    title="Remove file"
                    @click="clearFile"
                >
                    <X class="w-4 h-4" />
                </button>
            </div>
        </div>
    </div>
</template>
