<script setup lang="ts">
import { useForm } from "@inertiajs/vue3";
import FileDropzone from "@/components/FileDropzone.vue";
import { Button } from "@/components/ui/button";
import { Input } from "@/components/ui/input";
import { Label } from "@/components/ui/label";
import {
    Card,
    CardContent,
    CardDescription,
    CardHeader,
    CardTitle,
} from "@/components/ui/card";

const props = defineProps<{ settings: Record<string, string> }>();

const brandingForm = useForm<{
    site_title: string;
    site_subtitle: string;
    org_prefix: string;
    login_headline: string;
    login_subtitle: string;
    login_footer: string;
    footer_text: string;
    show_logo: string;
    logo_max_height: string;
    logo_max_width: string;
    remove_logo: boolean;
    login_bg_image: File | null;
    remove_login_bg: boolean;
    login_card_transparent: string;
    login_card_opacity: string;
    primary_color: string;
    sidebar_color: string;
    sidebar_text_color: string;
    accent_color: string;
    ess_banner_text: string;
    logo: File | null;
}>({
    site_title: props.settings.site_title ?? "Noor Staffing Group",
    site_subtitle: props.settings.site_subtitle ?? "Enterprise HRMS",
    org_prefix: props.settings.org_prefix ?? "NSG",
    login_headline:
        props.settings.login_headline ?? "Enterprise Workforce Intelligence",
    login_subtitle: props.settings.login_subtitle ?? "",
    login_footer:
        props.settings.login_footer ??
        "Authorized Personnel Only. All activities are monitored and audited.",
    footer_text: props.settings.footer_text ?? "Enterprise Multi-Country HRMS",
    show_logo: props.settings.show_logo ?? "1",
    logo_max_height: props.settings.logo_max_height ?? "38",
    logo_max_width: props.settings.logo_max_width ?? "170",
    remove_logo: false,
    login_bg_image: null,
    remove_login_bg: false,
    login_card_transparent: props.settings.login_card_transparent ?? "0",
    login_card_opacity: props.settings.login_card_opacity ?? "95",
    primary_color: props.settings.primary_color ?? "#0284c7",
    sidebar_color: props.settings.sidebar_color ?? "#7d1c2f",
    sidebar_text_color: props.settings.sidebar_text_color ?? "#e2e8f0",
    accent_color: props.settings.accent_color ?? "#0284c7",
    ess_banner_text: props.settings.ess_banner_text ?? "",
    logo: null,
});
</script>

<template>
    <form
        class="space-y-5"
        @submit.prevent="
            brandingForm.post('/administration/settings/branding', {
                forceFormData: true,
            })
        "
    >
        <Card>
            <CardHeader class="flex flex-row items-center justify-between">
                <div>
                    <CardTitle class="text-base"
                        >Branding, Global ID Prefix & Sidebar Theme</CardTitle
                    >
                    <CardDescription
                        >Controls sidebar identity, login screen copy, background,
                        card transparency, and generated Employee/Document ID
                        prefixes.</CardDescription
                    >
                </div>
                <Button :disabled="brandingForm.processing" type="submit"
                    >Save Branding & Theme</Button
                >
            </CardHeader>
            <CardContent class="space-y-4">
                <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
                    <div>
                        <Label>Application Title *</Label
                        ><Input
                            class="mt-1"
                            required
                            v-model="brandingForm.site_title"
                        />
                    </div>
                    <div>
                        <Label>Subtitle / Tagline *</Label
                        ><Input
                            class="mt-1"
                            required
                            v-model="brandingForm.site_subtitle"
                        />
                    </div>
                    <div>
                        <Label>Global Organization ID & Document Prefix</Label>
                        <Input
                            class="mt-1 font-mono uppercase"
                            placeholder="NSG"
                            v-model="brandingForm.org_prefix"
                        />
                        <p class="mt-1 text-[11px] font-mono text-rose-700">
                            {{ brandingForm.org_prefix || "NSG" }}-EMP-10001 ·
                            {{ brandingForm.org_prefix || "NSG" }}-PAY-2026-0001
                            ·
                            {{ brandingForm.org_prefix || "NSG" }}-OFR-2026-0001
                        </p>
                    </div>
                </div>
                <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                    <div>
                        <Label>Login Page Headline</Label
                        ><Input
                            class="mt-1"
                            v-model="brandingForm.login_headline"
                        />
                    </div>
                    <div>
                        <Label>Login Security Footer Note</Label
                        ><Input
                            class="mt-1"
                            v-model="brandingForm.login_footer"
                        />
                    </div>
                </div>
                <div>
                    <Label>Login Page Subtitle / Description</Label>
                    <textarea
                        v-model="brandingForm.login_subtitle"
                        rows="2"
                        class="mt-1 w-full rounded-md border border-slate-300 px-3 py-2 text-sm"
                    ></textarea>
                </div>

                <!-- Login Background & Card Transparency Controls -->
                <div class="rounded-lg border p-4 space-y-3 bg-slate-50/50">
                    <div class="flex flex-wrap items-center justify-between gap-3">
                        <div>
                            <p class="font-semibold text-sm">
                                Login Page Background & Card Transparency
                            </p>
                            <p class="text-xs text-slate-500">
                                Upload a login background image and toggle between
                                transparent glass and solid login card.
                            </p>
                        </div>
                        <div class="flex items-center gap-2">
                            <Button
                                type="button"
                                size="sm"
                                :variant="brandingForm.login_card_transparent === '1' ? 'default' : 'outline'"
                                @click="brandingForm.login_card_transparent = '1'"
                            >
                                Transparent Card
                            </Button>
                            <Button
                                type="button"
                                size="sm"
                                :variant="brandingForm.login_card_transparent !== '1' ? 'default' : 'outline'"
                                @click="brandingForm.login_card_transparent = '0'"
                            >
                                Non-Transparent Card
                            </Button>
                        </div>
                    </div>
                    <div class="grid grid-cols-1 md:grid-cols-3 gap-4 items-end">
                        <div>
                            <Label>Card Opacity (%)</Label>
                            <Input
                                class="mt-1"
                                type="number"
                                min="20"
                                max="100"
                                v-model="brandingForm.login_card_opacity"
                            />
                        </div>
                        <div v-if="settings.login_bg_url" class="flex items-center gap-2">
                            <img
                                :src="settings.login_bg_url"
                                alt="Login Background"
                                class="h-12 w-20 rounded border object-cover bg-white"
                            />
                            <label class="text-xs text-red-600 flex items-center gap-1">
                                <input v-model="brandingForm.remove_login_bg" type="checkbox" />
                                Remove bg
                            </label>
                        </div>
                        <div>
                            <Label>Upload Login Background Image</Label>
                            <FileDropzone
                                accept="image/*"
                                compact
                                hint="PNG, JPG, WebP (persists in backup/restore)"
                                label="Upload Background"
                                v-model="brandingForm.login_bg_image"
                            />
                        </div>
                    </div>
                </div>

                <div class="rounded-lg border p-4 space-y-3 bg-slate-50/50">
                    <div class="flex items-center justify-between">
                        <div>
                            <p class="font-semibold text-sm">
                                Application & Login Logo Display
                            </p>
                            <p class="text-xs text-slate-500">
                                Control whether your uploaded logo appears in
                                the sidebar and login screen.
                            </p>
                        </div>
                        <label
                            class="flex items-center gap-2 text-xs font-medium"
                        >
                            <input
                                type="checkbox"
                                :checked="brandingForm.show_logo === '1'"
                                @change="
                                    brandingForm.show_logo = (
                                        $event.target as HTMLInputElement
                                    ).checked
                                        ? '1'
                                        : '0'
                                "
                            />
                            Show Company Logo
                        </label>
                    </div>
                    <div
                        class="grid grid-cols-1 md:grid-cols-4 gap-4 items-end"
                    >
                        <div>
                            <Label>Logo Max Height (px)</Label
                            ><Input
                                class="mt-1"
                                max="160"
                                min="16"
                                type="number"
                                v-model="brandingForm.logo_max_height"
                            />
                        </div>
                        <div>
                            <Label>Logo Max Width (px)</Label
                            ><Input
                                class="mt-1"
                                max="400"
                                min="24"
                                type="number"
                                v-model="brandingForm.logo_max_width"
                            />
                        </div>
                        <div
                            v-if="settings.logo_url"
                            class="flex items-center gap-2"
                        >
                            <img
                                :src="settings.logo_url"
                                alt="Current Logo"
                                class="h-10 rounded border bg-white p-1"
                            />
                            <label
                                class="text-xs text-red-600 flex items-center gap-1"
                                ><input
                                    v-model="brandingForm.remove_logo"
                                    type="checkbox"
                                />
                                Remove logo</label
                            >
                        </div>
                        <div>
                            <Label>Upload New Logo</Label
                            ><FileDropzone
                                accept="image/*"
                                compact
                                hint="PNG, SVG, JPG, WebP"
                                label="Upload Company Logo"
                                v-model="brandingForm.logo"
                            />
                        </div>
                    </div>
                </div>
                <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
                    <div>
                        <Label>Sidebar Background</Label>
                        <div class="mt-1 flex items-center gap-2">
                            <input
                                v-model="brandingForm.sidebar_color"
                                type="color"
                                class="h-9 w-16 rounded border cursor-pointer"
                            /><Input
                                class="font-mono text-xs"
                                v-model="brandingForm.sidebar_color"
                            />
                        </div>
                    </div>
                    <div>
                        <Label>Text & Icon Color</Label>
                        <div class="mt-1 flex items-center gap-2">
                            <input
                                v-model="brandingForm.sidebar_text_color"
                                type="color"
                                class="h-9 w-16 rounded border cursor-pointer"
                            /><Input
                                class="font-mono text-xs"
                                v-model="brandingForm.sidebar_text_color"
                            />
                        </div>
                    </div>
                    <div>
                        <Label>Active Link Highlight</Label>
                        <div class="mt-1 flex items-center gap-2">
                            <input
                                v-model="brandingForm.primary_color"
                                type="color"
                                class="h-9 w-16 rounded border cursor-pointer"
                            /><Input
                                class="font-mono text-xs"
                                v-model="brandingForm.primary_color"
                            />
                        </div>
                    </div>
                </div>
                <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                    <div>
                        <Label>Global Top Announcement Banner (Optional)</Label
                        ><Input
                            class="mt-1"
                            v-model="brandingForm.ess_banner_text"
                        />
                    </div>
                    <div>
                        <Label>Footer Text</Label
                        ><Input
                            class="mt-1"
                            v-model="brandingForm.footer_text"
                        />
                    </div>
                </div>
            </CardContent>
        </Card>
    </form>
</template>
