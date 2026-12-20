<script setup lang="ts">
import { computed, ref } from "vue";
import { Input } from "@/components/ui/input";
import { Label } from "@/components/ui/label";

const props = defineProps<{
    settings: Record<string, string>;
    form: Record<string, any>;
}>();

const localPreviewUrl = ref<string>("");

const activeLogoPreview = computed(() => {
    if (localPreviewUrl.value) {
        return localPreviewUrl.value;
    }
    if (props.form.remove_offer_logo || props.form.offer_logo_mode === "branding_logo") {
        return props.settings.logo_url || "";
    }
    return props.settings.offer_logo_url || props.settings.logo_url || "";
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
                    <option value="auto">Auto (Offer Letter Upload → Branding Logo)</option>
                    <option value="branding_logo">Branding &amp; Theme Logo Only</option>
                    <option value="custom_upload">Offer Letter Uploaded Logo</option>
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
                <Label>Logo Max H (px)</Label>
                <Input v-model="form.offer_logo_height" type="number" class="mt-1" />
            </div>
            <div>
                <Label>Logo Max W (px)</Label>
                <Input v-model="form.offer_logo_width" type="number" class="mt-1" />
            </div>
        </div>

        <div class="grid grid-cols-1 md:grid-cols-12 gap-3 items-center border-t pt-3">
            <div class="md:col-span-7">
                <Label class="font-semibold">Upload Dedicated Offer Letter Logo (Optional — defaults to Branding Logo)</Label>
                <input
                    type="file"
                    accept="image/png,image/jpeg,image/webp"
                    class="mt-1 block w-full text-xs text-slate-600 file:mr-3 file:rounded file:border-0 file:bg-slate-900 file:px-3 file:py-1.5 file:text-xs file:font-semibold file:text-white hover:file:bg-slate-700"
                    @change="onFileSelected"
                />
                <p class="mt-1 text-[11px] text-slate-500">
                    Uses your Branding logo automatically, or upload a dedicated Offer Letter PNG/JPG here (e.g. your red rounded Noor badge).
                </p>
            </div>
            <div class="md:col-span-5 flex flex-wrap items-center justify-end gap-3">
                <div v-if="activeLogoPreview" class="rounded border bg-white p-1.5 shadow-xs">
                    <img :src="activeLogoPreview" alt="Active Logo" class="max-h-12 max-w-[160px] object-contain" />
                </div>
                <span v-else class="text-[11px] text-slate-400 italic">No Branding/Offer logo uploaded yet</span>
                <label v-if="settings.offer_logo_url" class="flex items-center gap-1 text-xs text-rose-700 font-medium cursor-pointer">
                    <input v-model="form.remove_offer_logo" type="checkbox" />
                    Revert to Branding Logo
                </label>
            </div>
        </div>
    </div>
</template>
