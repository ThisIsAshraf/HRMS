<script setup lang="ts">
import { computed, ref } from "vue";
import { Input } from "@/components/ui/input";
import { Label } from "@/components/ui/label";

const props = defineProps<{
    settings: Record<string, string>;
    form: Record<string, any>;
}>();

const localPreviewUrl = ref<string>("");

const activeUploadedUrl = computed(() => {
    if (localPreviewUrl.value) return localPreviewUrl.value;
    if (props.form.offer_logo_mode === "branding_logo") {
        return props.settings.logo_url || "";
    }
    if (props.form.offer_logo_mode === "custom_upload") {
        return props.settings.offer_logo_url || props.settings.logo_url || "";
    }
    return "";
});

const onFileSelected = (event: Event): void => {
    const input = event.target as HTMLInputElement;
    const file = input.files?.[0] ?? null;
    props.form.offer_logo_image = file;
    if (file) {
        props.form.remove_offer_logo = false;
        props.form.offer_logo_mode = "custom_upload";
        localPreviewUrl.value = URL.createObjectURL(file);
    } else {
        localPreviewUrl.value = "";
    }
};
</script>

<template>
    <div class="p-3 rounded-lg border bg-slate-50 space-y-3">
        <div class="grid grid-cols-1 md:grid-cols-6 gap-3 items-end">
            <label class="flex items-center gap-2 font-semibold pb-2">
                <input
                    type="checkbox"
                    :checked="form.offer_show_logo === '1'"
                    @change="form.offer_show_logo = ($event.target as HTMLInputElement).checked ? '1' : '0'"
                />
                Show Logo
            </label>
            <div class="md:col-span-2">
                <Label>Logo Source</Label>
                <select
                    v-model="form.offer_logo_mode"
                    class="mt-1 w-full rounded-md border border-slate-300 bg-white px-2 py-1.5 text-xs font-medium"
                >
                    <option value="crimson_badge">Original Crimson Noor Badge (Exact PDF Match)</option>
                    <option value="custom_upload">Custom Uploaded Offer Letter Logo</option>
                    <option value="branding_logo">Global Branding &amp; Theme Logo</option>
                </select>
            </div>
            <div>
                <Label>Logo Position</Label>
                <select
                    v-model="form.offer_logo_alignment"
                    class="mt-1 w-full rounded-md border border-slate-300 bg-white px-2 py-1.5 text-xs font-medium"
                >
                    <option value="center">Center (Middle)</option>
                    <option value="left">Left Aligned</option>
                    <option value="right">Right Aligned</option>
                </select>
            </div>
            <div>
                <Label>Logo H (px)</Label>
                <Input v-model="form.offer_logo_height" type="number" class="mt-1" />
            </div>
            <div>
                <Label>Logo W (px)</Label>
                <Input v-model="form.offer_logo_width" type="number" class="mt-1" />
            </div>
        </div>

        <div class="grid grid-cols-1 md:grid-cols-12 gap-3 items-center border-t pt-3">
            <div class="md:col-span-3">
                <Label>Badge Color</Label>
                <div class="mt-1 flex items-center gap-1.5">
                    <input v-model="form.offer_heading_color" type="color" class="h-8 w-10 rounded border" />
                    <Input v-model="form.offer_heading_color" class="font-mono text-xs" />
                </div>
            </div>
            <div class="md:col-span-6">
                <Label class="font-semibold">Upload Custom Offer Letter Logo (PNG / JPG / SVG)</Label>
                <input
                    type="file"
                    accept="image/png,image/jpeg,image/webp,image/svg+xml"
                    class="mt-1 block w-full text-xs text-slate-600 file:mr-3 file:rounded file:border-0 file:bg-slate-900 file:px-3 file:py-1.5 file:text-xs file:font-semibold file:text-white hover:file:bg-slate-700"
                    @change="onFileSelected"
                />
            </div>
            <div class="md:col-span-3 flex flex-wrap items-center justify-end gap-2">
                <div v-if="activeUploadedUrl" class="rounded border bg-white p-1">
                    <img :src="activeUploadedUrl" alt="Offer Logo" class="max-h-11 max-w-[140px] object-contain" />
                </div>
                <label v-if="settings.offer_logo_url" class="flex items-center gap-1 text-[11px] text-rose-700 font-medium cursor-pointer">
                    <input v-model="form.remove_offer_logo" type="checkbox" />
                    Clear Upload
                </label>
            </div>
        </div>
    </div>
</template>
