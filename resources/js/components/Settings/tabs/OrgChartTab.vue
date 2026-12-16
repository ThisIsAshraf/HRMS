<script setup lang="ts">
import { useForm } from '@inertiajs/vue3';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';

const props = defineProps<{
    settings: Record<string, string>;
    departments?: Array<{
        id: number;
        code: string;
        name: string;
        legal_entity_code: string;
        company_name?: string;
    }>;
}>();

const colorPresets = [
    {
        name: 'Noor Executive Burgundy',
        accent: '#9f1239',
        secondary: '#4c0519',
        canvas: '#fdf2f4',
    },
    {
        name: 'Evergreen Forest & Emerald',
        accent: '#15803d',
        secondary: '#1b3b2b',
        canvas: '#f0fdf4',
    },
    {
        name: 'Corporate Ocean Navy',
        accent: '#0369a1',
        secondary: '#0c3b4e',
        canvas: '#f0f9ff',
    },
    {
        name: 'Executive Slate & Gold',
        accent: '#b45309',
        secondary: '#1e293b',
        canvas: '#f8fafc',
    },
    {
        name: 'Royal Indigo & Violet',
        accent: '#4f46e5',
        secondary: '#1e1b4b',
        canvas: '#eef2ff',
    },
];

const form = useForm({
    org_chart_template: props.settings.org_chart_template || 'executive_pill',
    org_chart_layout: props.settings.org_chart_layout || 'tree',
    org_chart_headline: props.settings.org_chart_headline || 'Company Structure',
    org_chart_subtitle: props.settings.org_chart_subtitle || props.settings.site_title || 'Noor Staffing Group',
    org_chart_card_accent_color: props.settings.org_chart_card_accent_color || '#9f1239',
    org_chart_secondary_color: props.settings.org_chart_secondary_color || '#4c0519',
    org_chart_canvas_bg_color: props.settings.org_chart_canvas_bg_color || '#fdf2f4',
    org_chart_show_photo: props.settings.org_chart_show_photo ?? '1',
    org_chart_show_title: props.settings.org_chart_show_title ?? '1',
    org_chart_show_department: props.settings.org_chart_show_department ?? '1',
    org_chart_show_emp_id: props.settings.org_chart_show_emp_id ?? '1',
    org_chart_show_report_count: props.settings.org_chart_show_report_count ?? '1',
    org_chart_show_dotted_line: props.settings.org_chart_show_dotted_line ?? '1',
    org_chart_default_depth: Number(props.settings.org_chart_default_depth ?? 2),
    org_chart_default_department_id: props.settings.org_chart_default_department_id || '',
});

const applyPreset = (preset: { accent: string; secondary: string; canvas: string }): void => {
    form.org_chart_card_accent_color = preset.accent;
    form.org_chart_secondary_color = preset.secondary;
    form.org_chart_canvas_bg_color = preset.canvas;
};

const submit = (): void => {
    form.post('/administration/settings/org-chart');
};
</script>

<template>
    <Card>
        <CardHeader>
            <CardTitle class="text-base">Org Chart Template, Color Palette & Export Settings</CardTitle>
            <CardDescription>
                Choose a curated 3-tone executive color palette or customize your own Accent, Header/Banner, and Canvas colors across all 4 Org Chart templates and PDF exports.
            </CardDescription>
        </CardHeader>
        <CardContent>
            <form class="space-y-6 max-w-4xl" @submit.prevent="submit">
                <!-- 1-Click Curated Color Palettes -->
                <div class="space-y-2">
                    <Label class="text-xs uppercase tracking-wider text-slate-500">1-Click Executive Color Palettes</Label>
                    <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-5 gap-2.5">
                        <button
                            v-for="preset in colorPresets"
                            :key="preset.name"
                            type="button"
                            class="p-2.5 rounded-lg border text-left hover:border-slate-900 transition bg-white shadow-xs"
                            :class="form.org_chart_card_accent_color.toLowerCase() === preset.accent.toLowerCase() ? 'ring-2 ring-slate-900' : ''"
                            @click="applyPreset(preset)"
                        >
                            <div class="flex items-center gap-1.5 mb-1.5">
                                <span class="h-4 w-4 rounded-full border" :style="{ backgroundColor: preset.secondary }" />
                                <span class="h-4 w-4 rounded-full border" :style="{ backgroundColor: preset.accent }" />
                                <span class="h-4 w-4 rounded-full border" :style="{ backgroundColor: preset.canvas }" />
                            </div>
                            <p class="text-xs font-semibold text-slate-800 leading-tight">{{ preset.name }}</p>
                        </button>
                    </div>
                </div>

                <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                    <div>
                        <Label>Default Visual Template</Label>
                        <select v-model="form.org_chart_template" class="mt-1 w-full rounded-md border border-slate-300 px-3 py-2 text-sm bg-white">
                            <option value="executive_pill">1. Executive Portrait & Pill Tree</option>
                            <option value="corporate_banner">2. Corporate Banner & Portrait Plaques</option>
                            <option value="horizontal_pill">3. Horizontal Pill & Color-Coded Branches</option>
                            <option value="department">4. Department Matrix Columns</option>
                        </select>
                    </div>

                    <div>
                        <Label>Default Department Filter (Optional)</Label>
                        <select v-model="form.org_chart_default_department_id" class="mt-1 w-full rounded-md border border-slate-300 px-3 py-2 text-sm bg-white">
                            <option value="">Show All Departments</option>
                            <option v-for="d in departments ?? []" :key="d.id" :value="String(d.id)">
                                {{ d.name }} ({{ d.company_name || d.legal_entity_code }})
                            </option>
                        </select>
                    </div>

                    <div>
                        <Label>Chart Header Title</Label>
                        <Input v-model="form.org_chart_headline" placeholder="Company Structure" class="mt-1" />
                    </div>

                    <div>
                        <Label>Chart Subtitle / Website URL</Label>
                        <Input v-model="form.org_chart_subtitle" placeholder="Noor Staffing Group" class="mt-1" />
                    </div>
                </div>

                <div class="grid grid-cols-1 md:grid-cols-4 gap-4">
                    <div>
                        <Label>Deep Banner / Dark Tone</Label>
                        <div class="flex items-center gap-2 mt-1">
                            <input v-model="form.org_chart_secondary_color" type="color" class="h-9 w-11 rounded border cursor-pointer" />
                            <Input v-model="form.org_chart_secondary_color" class="font-mono text-xs" />
                        </div>
                    </div>

                    <div>
                        <Label>Primary Accent / Card Tone</Label>
                        <div class="flex items-center gap-2 mt-1">
                            <input v-model="form.org_chart_card_accent_color" type="color" class="h-9 w-11 rounded border cursor-pointer" />
                            <Input v-model="form.org_chart_card_accent_color" class="font-mono text-xs" />
                        </div>
                    </div>

                    <div>
                        <Label>Soft Canvas Background</Label>
                        <div class="flex items-center gap-2 mt-1">
                            <input v-model="form.org_chart_canvas_bg_color" type="color" class="h-9 w-11 rounded border cursor-pointer" />
                            <Input v-model="form.org_chart_canvas_bg_color" class="font-mono text-xs" />
                        </div>
                    </div>

                    <div>
                        <Label>Default Expand Depth</Label>
                        <Input v-model.number="form.org_chart_default_depth" type="number" min="1" max="6" class="mt-1" />
                    </div>
                </div>

                <!-- Live Mini Preview Bar -->
                <div class="rounded-lg border p-4 flex flex-wrap items-center justify-between gap-3" :style="{ backgroundColor: form.org_chart_canvas_bg_color }">
                    <div class="flex items-center gap-3">
                        <div class="h-10 w-10 rounded-full text-white flex items-center justify-center font-bold text-xs shadow" :style="{ backgroundColor: form.org_chart_secondary_color }">
                            NSG
                        </div>
                        <div class="px-4 py-1.5 rounded-full text-white text-xs font-semibold shadow-sm" :style="{ backgroundColor: form.org_chart_card_accent_color }">
                            {{ form.org_chart_headline || 'Company Structure' }} · Live Color Contrast Preview
                        </div>
                    </div>
                    <span class="text-xs font-medium text-slate-600">High-contrast 3-tone palette</span>
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-2 md:grid-cols-3 gap-3 pt-2 border-t text-sm">
                    <label class="flex items-center gap-2 cursor-pointer">
                        <input v-model="form.org_chart_show_photo" type="checkbox" true-value="1" false-value="0" />
                        <span>Show Profile Photos</span>
                    </label>
                    <label class="flex items-center gap-2 cursor-pointer">
                        <input v-model="form.org_chart_show_title" type="checkbox" true-value="1" false-value="0" />
                        <span>Show Job Titles</span>
                    </label>
                    <label class="flex items-center gap-2 cursor-pointer">
                        <input v-model="form.org_chart_show_department" type="checkbox" true-value="1" false-value="0" />
                        <span>Show Department Badges</span>
                    </label>
                    <label class="flex items-center gap-2 cursor-pointer">
                        <input v-model="form.org_chart_show_emp_id" type="checkbox" true-value="1" false-value="0" />
                        <span>Show Employee IDs</span>
                    </label>
                    <label class="flex items-center gap-2 cursor-pointer">
                        <input v-model="form.org_chart_show_report_count" type="checkbox" true-value="1" false-value="0" />
                        <span>Show Direct Report Counts</span>
                    </label>
                    <label class="flex items-center gap-2 cursor-pointer">
                        <input v-model="form.org_chart_show_dotted_line" type="checkbox" true-value="1" false-value="0" />
                        <span>Show Dotted-Line / Co-Managers</span>
                    </label>
                </div>

                <Button type="submit" :disabled="form.processing">Save Org Chart Template & Settings</Button>
            </form>
        </CardContent>
    </Card>
</template>
