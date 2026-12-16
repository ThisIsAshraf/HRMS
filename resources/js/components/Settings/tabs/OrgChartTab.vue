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

const form = useForm({
    org_chart_layout: props.settings.org_chart_layout || 'tree',
    org_chart_show_photo: props.settings.org_chart_show_photo ?? '1',
    org_chart_show_title: props.settings.org_chart_show_title ?? '1',
    org_chart_show_department: props.settings.org_chart_show_department ?? '1',
    org_chart_show_emp_id: props.settings.org_chart_show_emp_id ?? '1',
    org_chart_show_report_count: props.settings.org_chart_show_report_count ?? '1',
    org_chart_show_dotted_line: props.settings.org_chart_show_dotted_line ?? '1',
    org_chart_default_depth: Number(props.settings.org_chart_default_depth ?? 2),
    org_chart_card_accent_color: props.settings.org_chart_card_accent_color || props.settings.primary_color || '#0284c7',
    org_chart_default_department_id: props.settings.org_chart_default_department_id || '',
});

const submit = (): void => {
    form.post('/administration/settings/org-chart');
};
</script>

<template>
    <Card>
        <CardHeader>
            <CardTitle class="text-base">Org Chart & Reporting Hierarchy Customization</CardTitle>
            <CardDescription>
                Control default Org Chart layout, visible node card attributes (profile photos, job titles, departments, co-managers), and default department filtering.
            </CardDescription>
        </CardHeader>
        <CardContent>
            <form class="space-y-5 max-w-3xl" @submit.prevent="submit">
                <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
                    <div>
                        <Label>Default Chart Layout</Label>
                        <select v-model="form.org_chart_layout" class="mt-1 w-full rounded-md border border-slate-300 px-3 py-2 text-sm bg-white">
                            <option value="tree">Hierarchy Tree (Manager → Team)</option>
                            <option value="department">Department Matrix Columns</option>
                        </select>
                    </div>

                    <div>
                        <Label>Default Expand Depth</Label>
                        <Input v-model.number="form.org_chart_default_depth" type="number" min="1" max="6" class="mt-1" />
                    </div>

                    <div>
                        <Label>Node Card Accent Color</Label>
                        <div class="flex items-center gap-2 mt-1">
                            <input v-model="form.org_chart_card_accent_color" type="color" class="h-9 w-12 rounded border cursor-pointer" />
                            <Input v-model="form.org_chart_card_accent_color" class="font-mono text-xs" />
                        </div>
                    </div>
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

                <Button type="submit" :disabled="form.processing">Save Org Chart Settings</Button>
            </form>
        </CardContent>
    </Card>
</template>
