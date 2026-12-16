<script setup lang="ts">
import { computed, ref } from 'vue';
import { useForm } from '@inertiajs/vue3';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Badge } from '@/components/ui/badge';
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

const branchPalette = ['#d97706', '#15803d', '#b91c1c', '#6d28d9'];

// Compliance-safe dummy placeholders only (no real employee PII)
const sampleLead = {
    name: 'Alex Rivera',
    initials: 'AR',
    empId: 'EMP-001',
    title: 'VP of Operations',
    dept: 'Operations',
    reportsCount: 3,
};

const sampleReports = [
    {
        name: 'Jordan Taylor',
        initials: 'JT',
        empId: 'EMP-002',
        title: 'Senior Operations Manager',
        dept: 'Operations',
        dotted: 'Morgan Lee (dotted line)',
    },
    {
        name: 'Casey Morgan',
        initials: 'CM',
        empId: 'EMP-003',
        title: 'Team Lead',
        dept: 'Operations',
        dotted: '',
    },
    {
        name: 'Riley Brooks',
        initials: 'RB',
        empId: 'EMP-004',
        title: 'Operations Specialist',
        dept: 'Operations',
        dotted: '',
    },
];

const parseSavedOrder = (): number[] => {
    try {
        const parsed = JSON.parse(props.settings.org_chart_department_order || '[]');
        if (Array.isArray(parsed)) {
            return parsed.map((id) => Number(id)).filter((id) => Number.isFinite(id) && id > 0);
        }
    } catch {
        // fallback to default DB order
    }
    return [];
};

const initialOrderedDepartments = () => {
    const all = [...(props.departments ?? [])];
    const savedIds = parseSavedOrder();
    if (savedIds.length === 0) {
        return all;
    }
    const rankMap = new Map<number, number>();
    savedIds.forEach((id, idx) => rankMap.set(id, idx));

    return all.sort((a, b) => {
        const ra = rankMap.has(a.id) ? (rankMap.get(a.id) as number) : 9999;
        const rb = rankMap.has(b.id) ? (rankMap.get(b.id) as number) : 9999;
        if (ra !== rb) return ra - rb;
        return a.name.localeCompare(b.name);
    });
};

const orderedDepartments = ref(initialOrderedDepartments());
const deptOrderPage = ref(1);
const deptPerPage = 6;

const totalDeptPages = computed(() => Math.max(1, Math.ceil(orderedDepartments.value.length / deptPerPage)));
const paginatedDepartments = computed(() => {
    const start = (deptOrderPage.value - 1) * deptPerPage;
    return orderedDepartments.value.slice(start, start + deptPerPage);
});

const moveDepartment = (globalIndex: number, direction: -1 | 1): void => {
    const targetIndex = globalIndex + direction;
    if (targetIndex < 0 || targetIndex >= orderedDepartments.value.length) {
        return;
    }
    const copy = [...orderedDepartments.value];
    const [moved] = copy.splice(globalIndex, 1);
    copy.splice(targetIndex, 0, moved);
    orderedDepartments.value = copy;
};

const form = useForm({
    org_chart_template: props.settings.org_chart_template || 'executive_pill',
    org_chart_layout: props.settings.org_chart_layout || 'tree',
    org_chart_headline: props.settings.org_chart_headline || 'Company Structure',
    org_chart_subtitle: props.settings.org_chart_subtitle || props.settings.site_title || 'Organization Overview',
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
    org_chart_department_order: orderedDepartments.value.map((d) => d.id),
});

const applyPreset = (preset: { accent: string; secondary: string; canvas: string }): void => {
    form.org_chart_card_accent_color = preset.accent;
    form.org_chart_secondary_color = preset.secondary;
    form.org_chart_canvas_bg_color = preset.canvas;
};

const submit = (): void => {
    form.org_chart_department_order = orderedDepartments.value.map((d) => d.id);
    form.post('/administration/settings/org-chart');
};
</script>

<template>
    <div class="grid grid-cols-1 xl:grid-cols-12 gap-6 items-start">
        <!-- Left Column: Settings & Department Index Ordering -->
        <div class="xl:col-span-6 space-y-6">
            <Card>
                <CardHeader>
                    <CardTitle class="text-base">Org Chart Template, Color Palette & Export Settings</CardTitle>
                    <CardDescription>
                        Changes update the live preview on the right immediately. Save to apply across the Org Chart page and PDF/Excel exports.
                    </CardDescription>
                </CardHeader>
                <CardContent>
                    <form class="space-y-5" @submit.prevent="submit">
                        <!-- 1-Click Curated Color Palettes -->
                        <div class="space-y-2">
                            <Label class="text-xs uppercase tracking-wider text-slate-500">1-Click Executive Color Palettes</Label>
                            <div class="grid grid-cols-2 sm:grid-cols-3 gap-2">
                                <button
                                    v-for="preset in colorPresets"
                                    :key="preset.name"
                                    type="button"
                                    class="p-2.5 rounded-lg border text-left hover:border-slate-900 transition bg-white shadow-2xs"
                                    :class="form.org_chart_card_accent_color.toLowerCase() === preset.accent.toLowerCase() ? 'ring-2 ring-slate-900' : ''"
                                    @click="applyPreset(preset)"
                                >
                                    <div class="flex items-center gap-1.5 mb-1">
                                        <span class="h-3.5 w-3.5 rounded-full border" :style="{ backgroundColor: preset.secondary }" />
                                        <span class="h-3.5 w-3.5 rounded-full border" :style="{ backgroundColor: preset.accent }" />
                                        <span class="h-3.5 w-3.5 rounded-full border" :style="{ backgroundColor: preset.canvas }" />
                                    </div>
                                    <p class="text-[11px] font-semibold text-slate-800 leading-tight">{{ preset.name }}</p>
                                </button>
                            </div>
                        </div>

                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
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
                                <Label>Default Department Filter</Label>
                                <select v-model="form.org_chart_default_department_id" class="mt-1 w-full rounded-md border border-slate-300 px-3 py-2 text-sm bg-white">
                                    <option value="">Show All Departments</option>
                                    <option v-for="d in orderedDepartments" :key="d.id" :value="String(d.id)">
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
                                <Input v-model="form.org_chart_subtitle" placeholder="Organization Overview" class="mt-1" />
                            </div>
                        </div>

                        <div class="grid grid-cols-2 sm:grid-cols-4 gap-3">
                            <div>
                                <Label class="text-xs">Banner / Dark</Label>
                                <div class="flex items-center gap-1.5 mt-1">
                                    <input v-model="form.org_chart_secondary_color" type="color" class="h-9 w-9 rounded border cursor-pointer shrink-0" />
                                    <Input v-model="form.org_chart_secondary_color" class="font-mono text-xs px-2" />
                                </div>
                            </div>

                            <div>
                                <Label class="text-xs">Primary Accent</Label>
                                <div class="flex items-center gap-1.5 mt-1">
                                    <input v-model="form.org_chart_card_accent_color" type="color" class="h-9 w-9 rounded border cursor-pointer shrink-0" />
                                    <Input v-model="form.org_chart_card_accent_color" class="font-mono text-xs px-2" />
                                </div>
                            </div>

                            <div>
                                <Label class="text-xs">Soft Canvas</Label>
                                <div class="flex items-center gap-1.5 mt-1">
                                    <input v-model="form.org_chart_canvas_bg_color" type="color" class="h-9 w-9 rounded border cursor-pointer shrink-0" />
                                    <Input v-model="form.org_chart_canvas_bg_color" class="font-mono text-xs px-2" />
                                </div>
                            </div>

                            <div>
                                <Label class="text-xs">Expand Depth</Label>
                                <Input v-model.number="form.org_chart_default_depth" type="number" min="1" max="6" class="mt-1" />
                            </div>
                        </div>

                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-2.5 pt-2 border-t text-sm">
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

                        <!-- Department Display Order / Index Priority -->
                        <div class="pt-3 border-t space-y-2.5">
                            <div class="flex items-center justify-between">
                                <div>
                                    <Label class="text-sm font-semibold text-slate-900">Department Display Order (Priority Index)</Label>
                                    <p class="text-xs text-slate-500">
                                        Control which department appears 1st, 2nd, 3rd across the Org Chart, Department Matrix, and PDF/Excel exports.
                                    </p>
                                </div>
                                <Badge variant="secondary" class="text-[11px]">{{ orderedDepartments.length }} Depts</Badge>
                            </div>

                            <div class="rounded-lg border divide-y bg-slate-50/50">
                                <div
                                    v-for="(dept, localIdx) in paginatedDepartments"
                                    :key="dept.id"
                                    class="px-3 py-2 flex items-center justify-between gap-2 text-xs bg-white"
                                >
                                    <div class="flex items-center gap-2.5 min-w-0">
                                        <span class="inline-flex h-5 w-6 items-center justify-center rounded bg-slate-900 text-white font-mono text-[11px] font-bold shrink-0">
                                            #{{ (deptOrderPage - 1) * deptPerPage + localIdx + 1 }}
                                        </span>
                                        <div class="min-w-0">
                                            <p class="font-semibold text-slate-900 truncate">{{ dept.name }}</p>
                                            <p class="text-[10px] text-slate-400 truncate">{{ dept.company_name || dept.legal_entity_code }}</p>
                                        </div>
                                    </div>

                                    <div class="flex items-center gap-1 shrink-0">
                                        <Button
                                            type="button"
                                            size="sm"
                                            variant="outline"
                                            class="h-7 px-2 text-xs"
                                            :disabled="(deptOrderPage - 1) * deptPerPage + localIdx === 0"
                                            @click="moveDepartment((deptOrderPage - 1) * deptPerPage + localIdx, -1)"
                                        >
                                            &uarr; Up
                                        </Button>
                                        <Button
                                            type="button"
                                            size="sm"
                                            variant="outline"
                                            class="h-7 px-2 text-xs"
                                            :disabled="(deptOrderPage - 1) * deptPerPage + localIdx === orderedDepartments.length - 1"
                                            @click="moveDepartment((deptOrderPage - 1) * deptPerPage + localIdx, 1)"
                                        >
                                            &darr; Down
                                        </Button>
                                    </div>
                                </div>
                            </div>

                            <div v-if="totalDeptPages > 1" class="flex items-center justify-between text-[11px] text-slate-500">
                                <span>Page {{ deptOrderPage }} of {{ totalDeptPages }}</span>
                                <div class="flex items-center gap-1.5">
                                    <Button type="button" size="sm" variant="ghost" class="h-6 px-2 text-xs" :disabled="deptOrderPage <= 1" @click="deptOrderPage--">Prev</Button>
                                    <Button type="button" size="sm" variant="ghost" class="h-6 px-2 text-xs" :disabled="deptOrderPage >= totalDeptPages" @click="deptOrderPage++">Next</Button>
                                </div>
                            </div>
                        </div>

                        <Button type="submit" :disabled="form.processing" class="w-full sm:w-auto">
                            Save Org Chart Template & Department Order
                        </Button>
                    </form>
                </CardContent>
            </Card>
        </div>

        <!-- Right Column: Live Interactive Visual Preview (Sample Placeholder Data Only) -->
        <Card class="xl:col-span-6 overflow-hidden sticky top-6">
            <CardHeader class="pb-3 border-b bg-slate-50/70">
                <div class="flex items-center justify-between gap-2">
                    <div>
                        <CardTitle class="text-base">Live Visual Template Preview</CardTitle>
                        <CardDescription class="text-xs">
                            Sample placeholder preview of your selected template, colors, and field toggles
                        </CardDescription>
                    </div>
                    <Badge variant="outline" class="text-xs">Sample Preview</Badge>
                </div>
            </CardHeader>

            <CardContent class="p-4">
                <!-- Preview 1: Executive Portrait & Pill Tree -->
                <div
                    v-if="form.org_chart_template === 'executive_pill'"
                    class="rounded-xl p-5 space-y-5 transition-colors"
                    :style="{ backgroundColor: form.org_chart_secondary_color }"
                >
                    <div class="text-center text-white space-y-1">
                        <p class="text-[10px] tracking-[0.2em] uppercase text-white/75">
                            {{ form.org_chart_subtitle || 'Organization Overview' }}
                        </p>
                        <h3 class="text-xl font-bold">{{ form.org_chart_headline || 'Company Structure' }}</h3>
                        <div class="mx-auto w-14 h-0.5 rounded-full" :style="{ backgroundColor: form.org_chart_card_accent_color }" />
                    </div>

                    <div class="rounded-xl bg-white/95 p-5 shadow-lg flex flex-col items-center">
                        <div
                            v-if="form.org_chart_show_photo === '1'"
                            class="h-16 w-16 rounded-full flex items-center justify-center text-white font-bold text-base shadow"
                            :style="{ backgroundColor: form.org_chart_secondary_color, border: `3px solid ${form.org_chart_card_accent_color}` }"
                        >
                            {{ sampleLead.initials }}
                        </div>

                        <div
                            class="px-5 py-2 rounded-full text-white text-center shadow"
                            :class="form.org_chart_show_photo === '1' ? '-mt-2.5' : ''"
                            :style="{ backgroundColor: form.org_chart_card_accent_color }"
                        >
                            <div class="font-bold text-xs">
                                {{ sampleLead.name }}
                                <span v-if="form.org_chart_show_emp_id === '1'" class="text-[10px] opacity-80 font-mono">#{{ sampleLead.empId }}</span>
                            </div>
                            <div v-if="form.org_chart_show_title === '1'" class="text-[11px] italic text-white/90">
                                {{ sampleLead.title }}
                            </div>
                        </div>

                        <div class="flex items-center gap-1.5 mt-1.5">
                            <span
                                v-if="form.org_chart_show_department === '1'"
                                class="px-2.5 py-0.5 rounded-full text-[10px] font-semibold"
                                :style="{ backgroundColor: form.org_chart_canvas_bg_color, color: form.org_chart_secondary_color }"
                            >
                                {{ orderedDepartments[0]?.name || sampleLead.dept }}
                            </span>
                            <span
                                v-if="form.org_chart_show_report_count === '1'"
                                class="px-2 py-0.5 rounded-full bg-slate-100 text-slate-700 text-[10px] font-medium"
                            >
                                {{ sampleLead.reportsCount }} Reports
                            </span>
                        </div>

                        <div class="w-0.5 h-5 mt-2" :style="{ backgroundColor: form.org_chart_card_accent_color }" />
                        <div class="w-full pt-4 grid grid-cols-1 sm:grid-cols-3 gap-3 border-t border-slate-200">
                            <div
                                v-for="rep in sampleReports"
                                :key="rep.empId"
                                class="p-2.5 rounded-lg border border-slate-200/80 flex flex-col items-center text-center"
                                :style="{ backgroundColor: form.org_chart_canvas_bg_color }"
                            >
                                <div
                                    v-if="form.org_chart_show_photo === '1'"
                                    class="h-10 w-10 rounded-full flex items-center justify-center text-white font-bold text-xs mb-1.5"
                                    :style="{ backgroundColor: form.org_chart_secondary_color, border: `2px solid ${form.org_chart_card_accent_color}` }"
                                >
                                    {{ rep.initials }}
                                </div>
                                <div class="w-full px-2.5 py-1.5 rounded-full bg-white border border-slate-200">
                                    <p class="font-bold text-[11px] text-slate-900 truncate">
                                        {{ rep.name }}
                                        <span v-if="form.org_chart_show_emp_id === '1'" class="text-[9px] text-slate-400 font-mono">#{{ rep.empId }}</span>
                                    </p>
                                    <p v-if="form.org_chart_show_title === '1'" class="text-[10px] italic text-slate-600 truncate">
                                        {{ rep.title }}
                                    </p>
                                </div>
                                <p v-if="form.org_chart_show_department === '1'" class="text-[9px] font-medium mt-1" :style="{ color: form.org_chart_card_accent_color }">
                                    {{ orderedDepartments[0]?.name || rep.dept }}
                                </p>
                                <p v-if="form.org_chart_show_dotted_line === '1' && rep.dotted" class="text-[9px] text-amber-700 mt-0.5">
                                    + {{ rep.dotted }}
                                </p>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Preview 2: Corporate Banner & Portrait Plaques -->
                <div v-else-if="form.org_chart_template === 'corporate_banner'" class="rounded-xl overflow-hidden border shadow-sm bg-white">
                    <div class="p-5 text-white" :style="{ backgroundColor: form.org_chart_secondary_color }">
                        <h3 class="text-xl font-serif font-bold">{{ form.org_chart_headline || 'Company Structure' }}</h3>
                        <p class="text-xs text-white/80 italic">{{ form.org_chart_subtitle || 'Organization Overview' }}</p>
                    </div>

                    <div class="p-5" :style="{ backgroundColor: form.org_chart_canvas_bg_color }">
                        <div class="rounded-xl p-5 text-white shadow" :style="{ backgroundColor: form.org_chart_card_accent_color }">
                            <div class="flex flex-col items-center text-center">
                                <div
                                    v-if="form.org_chart_show_photo === '1'"
                                    class="h-16 w-16 rounded-full border-3 border-white flex items-center justify-center font-bold text-base shadow"
                                    :style="{ backgroundColor: form.org_chart_secondary_color }"
                                >
                                    {{ sampleLead.initials }}
                                </div>
                                <div class="mt-2 bg-white text-slate-900 px-4 py-1 rounded shadow font-serif font-bold text-xs">
                                    {{ sampleLead.name }}
                                    <span v-if="form.org_chart_show_emp_id === '1'" class="text-[10px] font-mono text-slate-500">#{{ sampleLead.empId }}</span>
                                </div>
                                <p v-if="form.org_chart_show_title === '1'" class="text-[11px] text-white/95 mt-1">{{ sampleLead.title }}</p>
                                <p v-if="form.org_chart_show_department === '1'" class="text-[10px] text-white/80">{{ orderedDepartments[0]?.name || sampleLead.dept }}</p>
                                <span
                                    v-if="form.org_chart_show_report_count === '1'"
                                    class="mt-1 px-2.5 py-0.5 rounded-full text-[10px] font-semibold"
                                    :style="{ backgroundColor: form.org_chart_secondary_color }"
                                >
                                    {{ sampleLead.reportsCount }} Direct Reports
                                </span>
                            </div>

                            <div class="mx-auto w-0.5 h-4 bg-white/80 mt-2" />
                            <div class="border-t border-white/80 pt-4 grid grid-cols-1 sm:grid-cols-3 gap-3">
                                <div v-for="rep in sampleReports" :key="rep.empId" class="flex flex-col items-center text-center">
                                    <div
                                        v-if="form.org_chart_show_photo === '1'"
                                        class="h-10 w-10 rounded-full border-2 border-white flex items-center justify-center font-bold text-xs"
                                        :style="{ backgroundColor: form.org_chart_secondary_color }"
                                    >
                                        {{ rep.initials }}
                                    </div>
                                    <div class="mt-1.5 w-full bg-white text-slate-900 px-2 py-1 rounded shadow-2xs font-serif font-bold text-[11px] truncate">
                                        {{ rep.name }}
                                    </div>
                                    <p v-if="form.org_chart_show_title === '1'" class="text-[10px] italic text-white/90 mt-0.5 truncate w-full">{{ rep.title }}</p>
                                    <p v-if="form.org_chart_show_department === '1'" class="text-[9px] text-white/75">{{ orderedDepartments[0]?.name || rep.dept }}</p>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Preview 3: Horizontal Pill & Color-Coded Branches -->
                <div v-else-if="form.org_chart_template === 'horizontal_pill'" class="rounded-xl border p-5 space-y-4" :style="{ backgroundColor: form.org_chart_canvas_bg_color }">
                    <div class="text-center">
                        <h3 class="text-lg font-extrabold" :style="{ color: form.org_chart_secondary_color }">
                            {{ form.org_chart_headline || 'Company Structure' }}
                        </h3>
                        <p class="text-[11px] text-slate-500">{{ form.org_chart_subtitle }}</p>
                    </div>

                    <div class="bg-white rounded-xl border p-4 shadow-xs space-y-4">
                        <div class="flex justify-center">
                            <div class="inline-flex items-center gap-2.5 pr-5 pl-1.5 py-1.5 rounded-full text-white shadow" :style="{ backgroundColor: form.org_chart_secondary_color }">
                                <div
                                    v-if="form.org_chart_show_photo === '1'"
                                    class="h-10 w-10 rounded-full flex items-center justify-center font-bold text-xs"
                                    :style="{ backgroundColor: form.org_chart_card_accent_color }"
                                >
                                    {{ sampleLead.initials }}
                                </div>
                                <div>
                                    <p class="font-bold text-xs">{{ sampleLead.name }}</p>
                                    <p v-if="form.org_chart_show_title === '1'" class="text-[10px] text-white/85">{{ sampleLead.title }}</p>
                                </div>
                            </div>
                        </div>

                        <div class="grid grid-cols-1 sm:grid-cols-3 gap-2.5 pt-3 border-t">
                            <div
                                v-for="(rep, idx) in sampleReports"
                                :key="rep.empId"
                                class="p-2.5 rounded-lg border bg-slate-50 flex items-center gap-2"
                                :style="{ borderLeftWidth: '4px', borderLeftColor: branchPalette[idx % branchPalette.length] }"
                            >
                                <div
                                    v-if="form.org_chart_show_photo === '1'"
                                    class="h-8 w-8 rounded-full text-white flex items-center justify-center font-bold text-[10px] shrink-0"
                                    :style="{ backgroundColor: branchPalette[idx % branchPalette.length] }"
                                >
                                    {{ rep.initials }}
                                </div>
                                <div class="min-w-0">
                                    <p class="font-bold text-xs truncate" :style="{ color: branchPalette[idx % branchPalette.length] }">{{ rep.name }}</p>
                                    <p v-if="form.org_chart_show_title === '1'" class="text-[10px] text-slate-600 truncate">{{ rep.title }}</p>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Preview 4: Department Matrix -->
                <div v-else class="rounded-xl border p-5 space-y-3" :style="{ backgroundColor: form.org_chart_canvas_bg_color }">
                    <div
                        v-for="(dept, idx) in orderedDepartments.slice(0, 2)"
                        :key="dept.id"
                        class="rounded-lg border bg-white overflow-hidden shadow-2xs"
                    >
                        <div class="px-4 py-2 text-white flex items-center justify-between" :style="{ backgroundColor: form.org_chart_secondary_color }">
                            <span class="font-bold text-xs">#{{ idx + 1 }} · {{ dept.name }}</span>
                            <span v-if="form.org_chart_show_report_count === '1'" class="px-2 py-0.5 rounded-full text-[10px] font-semibold" :style="{ backgroundColor: form.org_chart_card_accent_color }">
                                {{ sampleReports.length }} Members
                            </span>
                        </div>
                        <div class="p-2.5 space-y-1.5">
                            <div v-for="rep in sampleReports.slice(0, 2)" :key="rep.empId" class="p-2 rounded border bg-slate-50 flex items-center gap-2">
                                <div
                                    v-if="form.org_chart_show_photo === '1'"
                                    class="h-7 w-7 rounded-full text-white flex items-center justify-center font-bold text-[10px]"
                                    :style="{ backgroundColor: form.org_chart_card_accent_color }"
                                >
                                    {{ rep.initials }}
                                </div>
                                <div class="min-w-0">
                                    <p class="font-semibold text-xs text-slate-900 truncate">
                                        {{ rep.name }}
                                        <span v-if="form.org_chart_show_emp_id === '1'" class="text-[10px] text-slate-400 font-mono">#{{ rep.empId }}</span>
                                    </p>
                                    <p v-if="form.org_chart_show_title === '1'" class="text-[10px] text-slate-600 truncate">{{ rep.title }}</p>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </CardContent>
        </Card>
    </div>
</template>
