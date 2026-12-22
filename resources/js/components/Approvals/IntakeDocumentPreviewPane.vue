<script setup lang="ts">
import { computed, onBeforeUnmount, ref, watch } from "vue";
import { Eye, X } from "@lucide/vue";

export interface PreviewableIntakeFile {
    uuid: string;
    file_category: string;
    original_name: string;
    mime_type?: string;
    size_bytes?: number;
    preview_url: string;
    download_url: string;
}

const props = defineProps<{
    candidateName: string;
    files: PreviewableIntakeFile[];
    activeFileUuid: string | null;
}>();

const emit = defineEmits<{
    (e: "select", fileUuid: string): void;
    (e: "close"): void;
}>();

const loading = ref(false);
const errorMsg = ref<string | null>(null);
const blobUrl = ref<string | null>(null);
const resolvedMime = ref<string>("");
const frameRef = ref<HTMLIFrameElement | null>(null);

const activeFile = computed(
    () =>
        props.files.find((f) => f.uuid === props.activeFileUuid) ??
        props.files[0] ??
        null,
);

const inferKind = (
    mime: string,
    filename: string,
): "pdf" | "image" | "text" | "other" => {
    const m = (mime || "").toLowerCase();
    const f = (filename || "").toLowerCase();
    if (m.includes("pdf") || f.endsWith(".pdf")) return "pdf";
    if (m.startsWith("image/") || /\.(png|jpe?g|gif|webp|svg|bmp)$/i.test(f)) {
        return "image";
    }
    if (m.startsWith("text/") || /\.(txt|csv|log)$/i.test(f)) return "text";
    return "other";
};

const activeKind = computed(() =>
    activeFile.value
        ? inferKind(
              resolvedMime.value || activeFile.value.mime_type || "",
              activeFile.value.original_name,
          )
        : "other",
);

const revokeBlob = (): void => {
    if (blobUrl.value) {
        URL.revokeObjectURL(blobUrl.value);
        blobUrl.value = null;
    }
};

const loadFile = async (file: PreviewableIntakeFile | null): Promise<void> => {
    revokeBlob();
    errorMsg.value = null;
    if (!file) return;

    loading.value = true;
    try {
        const res = await fetch(file.preview_url, {
            method: "GET",
            credentials: "same-origin",
            headers: { Accept: "*/*" },
        });
        if (!res.ok) {
            throw new Error(`Unable to load preview (HTTP ${res.status})`);
        }
        const raw = await res.blob();
        const headerMime =
            res.headers.get("Content-Type") ||
            file.mime_type ||
            raw.type ||
            "";
        const kind = inferKind(headerMime, file.original_name);
        const normMime =
            kind === "pdf"
                ? "application/pdf"
                : headerMime || "application/octet-stream";
        resolvedMime.value = normMime;
        blobUrl.value = URL.createObjectURL(new Blob([raw], { type: normMime }));
    } catch (err: any) {
        errorMsg.value = err?.message || "Failed to load document preview.";
    } finally {
        loading.value = false;
    }
};

watch(
    () => activeFile.value?.uuid,
    () => {
        void loadFile(activeFile.value);
    },
    { immediate: true },
);

onBeforeUnmount(() => {
    revokeBlob();
});

const printActive = (): void => {
    if (!blobUrl.value || !activeFile.value) return;
    if (activeKind.value === "pdf" && frameRef.value?.contentWindow) {
        try {
            frameRef.value.contentWindow.focus();
            frameRef.value.contentWindow.print();
            return;
        } catch {
            // fallback below
        }
    }
    if (activeKind.value === "image") {
        const w = window.open("", "_blank", "width=900,height=700");
        if (!w) return;
        w.document.write(
            `<!DOCTYPE html><html><head><title>${activeFile.value.original_name}</title><style>body{margin:0;display:flex;justify-content:center;align-items:center;}img{max-width:100%;max-height:100vh;}</style></head><body><img src="${blobUrl.value}" onload="window.focus();window.print();" /></body></html>`,
        );
        w.document.close();
        return;
    }
    window.open(blobUrl.value, "_blank", "noopener");
};

const formatCategory = (cat: string): string =>
    cat
        .replace(/^ec_photo_(\d+)$/, (_, n) => `Emergency #${Number(n) + 1} Photo`)
        .replaceAll("_", " ")
        .replace(/\b\w/g, (c) => c.toUpperCase());
</script>

<template>
    <div
        v-if="activeFile"
        class="rounded-lg border border-slate-300 bg-white overflow-hidden shadow-sm"
    >
        <!-- Header + Action Buttons -->
        <div
            class="flex flex-wrap items-center justify-between gap-2 px-3 py-2 bg-slate-100 border-b border-slate-200"
        >
            <div class="flex items-center gap-2 min-w-0">
                <Eye class="w-4 h-4 text-slate-700 shrink-0" />
                <div class="min-w-0">
                    <p class="font-semibold text-slate-900 truncate">
                        Document Preview — {{ candidateName }}
                    </p>
                    <p class="text-[11px] text-slate-500 truncate">
                        {{ formatCategory(activeFile.file_category) }} ·
                        {{ activeFile.original_name }}
                        <span v-if="activeFile.size_bytes">
                            ({{ Math.ceil(activeFile.size_bytes / 1024) }} KB)
                        </span>
                    </p>
                </div>
            </div>

            <div class="flex flex-wrap items-center gap-1.5 shrink-0">
                <button
                    v-if="blobUrl"
                    type="button"
                    class="px-2.5 py-1 text-[11px] font-medium rounded border border-slate-300 bg-white text-slate-700 hover:bg-slate-50"
                    @click="printActive"
                >
                    Print
                </button>
                <a
                    :href="activeFile.download_url"
                    class="px-2.5 py-1 text-[11px] font-medium rounded border border-emerald-200 bg-emerald-50 text-emerald-700 hover:bg-emerald-100"
                >
                    Download
                </a>
                <a
                    :href="blobUrl || activeFile.preview_url"
                    target="_blank"
                    rel="noopener"
                    class="px-2.5 py-1 text-[11px] font-medium rounded border border-blue-200 bg-blue-50 text-blue-700 hover:bg-blue-100"
                >
                    Open Tab
                </a>
                <button
                    type="button"
                    class="p-1 rounded text-slate-600 hover:bg-slate-200 hover:text-slate-900"
                    title="Close preview"
                    @click="emit('close')"
                >
                    <X class="w-4 h-4" />
                </button>
            </div>
        </div>

        <!-- Multi-File Switcher Bar -->
        <div
            v-if="files.length > 1"
            class="flex flex-wrap items-center gap-1.5 px-3 py-2 bg-slate-50 border-b border-slate-200"
        >
            <button
                v-for="f in files"
                :key="f.uuid"
                type="button"
                class="px-2.5 py-1 rounded-md border text-[11px] font-medium transition"
                :class="
                    activeFile.uuid === f.uuid
                        ? 'bg-slate-900 text-white border-slate-900'
                        : 'bg-white text-slate-700 border-slate-300 hover:bg-slate-100'
                "
                @click="emit('select', f.uuid)"
            >
                {{ formatCategory(f.file_category) }}
            </button>
        </div>

        <!-- Inline Viewer Body -->
        <div class="p-3 bg-slate-50">
            <div
                v-if="loading"
                class="py-10 text-center text-slate-500 text-xs"
            >
                Loading secure document preview...
            </div>
            <div
                v-else-if="errorMsg"
                class="p-3 rounded border border-red-200 bg-red-50 text-red-700 text-xs"
            >
                {{ errorMsg }}
            </div>
            <img
                v-else-if="activeKind === 'image' && blobUrl"
                :src="blobUrl"
                :alt="activeFile.original_name"
                class="max-h-[30rem] mx-auto rounded border bg-white object-contain"
            />
            <iframe
                v-else-if="(activeKind === 'pdf' || activeKind === 'text') && blobUrl"
                ref="frameRef"
                :src="blobUrl"
                class="w-full h-[30rem] rounded border bg-white"
                title="Onboarding Document Preview"
            />
            <div
                v-else
                class="p-6 text-center text-slate-600 rounded border bg-white space-y-2"
            >
                <p class="font-medium text-slate-800">
                    Inline preview is not supported for "{{
                        activeFile.original_name
                    }}".
                </p>
                <a
                    :href="activeFile.download_url"
                    class="inline-block px-3 py-1 rounded bg-slate-900 text-white text-xs"
                >
                    Download File
                </a>
            </div>
        </div>
    </div>
</template>
