<script setup lang="ts">
import { computed, ref } from "vue";
import { useDateTimeFormat } from "@/composables/useDateTimeFormat";
import { Button } from "@/components/ui/button";
import { Input } from "@/components/ui/input";
import { Label } from "@/components/ui/label";
import { Badge } from "@/components/ui/badge";
import {
    Card,
    CardContent,
    CardDescription,
    CardHeader,
    CardTitle,
} from "@/components/ui/card";

interface PreviewItem {
    id_key: string;
    category: string;
    category_label: string;
    rule_code?: string;
    rule_title?: string;
    color_theme?: string;
    delivery_mode?: string;
    employment_uuid: string;
    employee_number: string;
    employee_name: string;
    legal_entity: string;
    country: string;
    department: string;
    event_date: string;
    days_until: number;
    milestone_detail: string;
}

const props = defineProps<{
    form: Record<string, any>;
    settings: Record<string, string>;
    previewItems: Array<Record<string, any>>;
    leadDays: number;
    sendNowForm: Record<string, any>;
}>();

const emit = defineEmits<{
    (e: "save"): void;
    (e: "send-test"): void;
}>();

const { formatDate } = useDateTimeFormat();

const previewMode = ref<"html" | "text">("html");
const forceSample = ref(false);

const samplePlaceholderItems: PreviewItem[] = [
    {
        id_key: "sample-3m",
        category: "probation",
        category_label: "Probation Review",
        rule_code: "probation_3m",
        rule_title: "3-Month Probation Completions",
        color_theme: "orange",
        delivery_mode: "digest",
        employment_uuid: "00000000-0000-0000-0000-000000000001",
        employee_number: "EMP-1001",
        employee_name: "Casey Morgan",
        legal_entity: "LE-ORG-BD",
        country: "Bangladesh",
        department: "Compliance",
        event_date: "2026-12-28",
        days_until: 3,
        milestone_detail: "3-Month Probation Completing",
    },
    {
        id_key: "sample-6m",
        category: "probation",
        category_label: "Probation Review",
        rule_code: "probation_6m",
        rule_title: "6-Month Probation Completions",
        color_theme: "amber",
        delivery_mode: "digest",
        employment_uuid: "00000000-0000-0000-0000-000000000002",
        employee_number: "EMP-1002",
        employee_name: "Samanta Rahman",
        legal_entity: "LE-ORG-BD",
        country: "Bangladesh",
        department: "Client Operations",
        event_date: "2027-01-03",
        days_until: 9,
        milestone_detail: "6-Month Probation Completing",
    },
    {
        id_key: "sample-anniv",
        category: "anniversary",
        category_label: "Work Anniversary",
        rule_code: "work_anniversary",
        rule_title: "Upcoming Work Anniversaries",
        color_theme: "emerald",
        delivery_mode: "digest",
        employment_uuid: "00000000-0000-0000-0000-000000000003",
        employee_number: "EMP-1003",
        employee_name: "Alex Rivera",
        legal_entity: "LE-ORG-US",
        country: "United States",
        department: "Operations",
        event_date: "2027-01-01",
        days_until: 7,
        milestone_detail: "2nd Work Anniversary",
    },
    {
        id_key: "sample-bday",
        category: "birthday",
        category_label: "Birthday",
        rule_code: "birthday",
        rule_title: "Upcoming Birthdays",
        color_theme: "sky",
        delivery_mode: "digest",
        employment_uuid: "00000000-0000-0000-0000-000000000004",
        employee_number: "EMP-1004",
        employee_name: "Jordan Taylor",
        legal_entity: "LE-ORG-US",
        country: "United States",
        department: "Client Success",
        event_date: "2026-12-25",
        days_until: 0,
        milestone_detail: "Birthday Today",
    },
];

const orgPrefix = computed(() => props.settings?.org_prefix || "NSG");
const orgName = computed(
    () => props.settings?.brand_site_title || "Noor Staffing Group",
);
const logoUrl = computed(() => props.settings?.brand_logo_url || "");
const sampleRef = computed(() => `${orgPrefix.value}-MLST-2026-0001`);
const todayFormatted = computed(() =>
    formatDate(new Date().toISOString().slice(0, 10)),
);

const themePalette = (theme?: string, cat?: string) => {
    const key = theme || (cat === "anniversary" ? "emerald" : cat === "birthday" ? "sky" : cat === "contract" ? "rose" : "amber");
    if (key === "orange") return { stripe: "#ea580c", bg: "#fff7ed", color: "#9a3412", border: "#fed7aa" };
    if (key === "amber") return { stripe: "#d97706", bg: "#fffbeb", color: "#92400e", border: "#fde68a" };
    if (key === "emerald") return { stripe: "#059669", bg: "#ecfdf5", color: "#065f46", border: "#a7f3d0" };
    if (key === "sky") return { stripe: "#0284c7", bg: "#eff6ff", color: "#1e40af", border: "#bfdbfe" };
    if (key === "rose") return { stripe: "#dc2626", bg: "#fef2f2", color: "#991b1b", border: "#fecaca" };
    if (key === "violet") return { stripe: "#7c3aed", bg: "#f5f3ff", color: "#5b21b6", border: "#ddd6fe" };
    return { stripe: "#475569", bg: "#f8fafc", color: "#1e293b", border: "#cbd5e1" };
};

const activeItems = computed<PreviewItem[]>(() => {
    const source =
        forceSample.value || (props.previewItems?.length ?? 0) === 0
            ? samplePlaceholderItems
            : (props.previewItems as PreviewItem[]);

    return source.filter((i) => i.delivery_mode !== "dashboard_only");
});

const counts = computed(() => {
    const c = { anniversary: 0, birthday: 0, probation: 0, contract: 0, total: 0 };
    for (const item of activeItems.value) {
        if (item.category in c) {
            (c as Record<string, number>)[item.category]++;
        }
        c.total++;
    }
    return c;
});

const entityCounts = computed(() => {
    const map: Record<string, number> = {};
    for (const item of activeItems.value) {
        const key = item.legal_entity || "General";
        map[key] = (map[key] ?? 0) + 1;
    }
    return Object.entries(map).sort((a, b) => b[1] - a[1]);
});

const countdownBadge = (days: number) => {
    if (days < 0) return { label: `${Math.abs(days)}d overdue`, bg: "#dc2626", color: "#ffffff" };
    if (days === 0) return { label: "TODAY", bg: "#be123c", color: "#ffffff" };
    if (days <= 3) return { label: `in ${days}d`, bg: "#d97706", color: "#ffffff" };
    if (days <= 7) return { label: `in ${days}d`, bg: "#e0f2fe", color: "#0369a1" };
    return { label: `in ${days}d`, bg: "#f1f5f9", color: "#475569" };
};

const previewSections = computed(() => {
    const list = activeItems.value;
    if (list.length === 0) return [];
    const cap = Math.max(5, Math.min(100, Number(props.form.milestone_email_max_rows_per_section || 25)));
    const mode = props.form.milestone_email_grouping || "category";

    if (mode === "date") {
        const grouped: Record<string, PreviewItem[]> = {};
        for (const item of list) {
            const k = item.event_date || "upcoming";
            (grouped[k] ??= []).push(item);
        }
        return Object.keys(grouped)
            .sort()
            .map((dateKey) => {
                const rows = grouped[dateKey];
                const badge = countdownBadge(rows[0].days_until);
                return {
                    key: `date-${dateKey}`,
                    title: `${formatDate(dateKey)} (${badge.label})`,
                    total: rows.length,
                    rows: rows.slice(0, cap),
                    overflow: Math.max(0, rows.length - cap),
                    stripe: props.form.milestone_email_accent_color || "#0284c7",
                    bg: "#eff6ff",
                    color: "#1e40af",
                    border: "#bfdbfe",
                };
            });
    }

    if (mode === "entity") {
        const grouped: Record<string, PreviewItem[]> = {};
        for (const item of list) {
            const k = item.legal_entity || "General";
            (grouped[k] ??= []).push(item);
        }
        return Object.entries(grouped)
            .sort((a, b) => b[1].length - a[1].length)
            .map(([entity, rows]) => ({
                key: `ent-${entity}`,
                title: entity,
                total: rows.length,
                rows: rows.slice(0, cap),
                overflow: Math.max(0, rows.length - cap),
                stripe: props.form.milestone_email_accent_color || "#0284c7",
                bg: "#f8fafc",
                color: "#1e293b",
                border: "#cbd5e1",
            }));
    }

    // Group by Independent Rule (separates 3-Month Probation, 6-Month Probation, Anniversaries, Birthdays, Contracts, Custom Rules)
    const buckets = new Map<string, { title: string; rows: PreviewItem[]; palette: ReturnType<typeof themePalette> }>();
    for (const item of list) {
        const rCode = item.rule_code || item.category;
        let bucket = buckets.get(rCode);
        if (!bucket) {
            bucket = {
                title: item.rule_title || item.category_label,
                rows: [],
                palette: themePalette(item.color_theme, item.category),
            };
            buckets.set(rCode, bucket);
        }
        bucket.rows.push(item);
    }

    return Array.from(buckets.entries()).map(([code, b]) => ({
        key: `rule-${code}`,
        title: b.title,
        total: b.rows.length,
        rows: b.rows.slice(0, cap),
        overflow: Math.max(0, b.rows.length - cap),
        stripe: b.palette.stripe,
        bg: b.palette.bg,
        color: b.palette.color,
        border: b.palette.border,
    }));
});

const renderedSubject = computed(() => {
    const prefix = String(
        props.form.milestone_email_subject_prefix || `[${orgPrefix.value} HR Milestone Alert]`,
    ).trim();
    const tpl = String(
        props.form.milestone_email_subject_template ||
            "{{prefix}} {{ref_no}} - {{count}} Upcoming Event(s) ({{date}})",
    );
    return tpl
        .replace(/\{\{prefix\}\}/g, prefix)
        .replace(/\{\{ref_no\}\}/g, sampleRef.value)
        .replace(/\{\{count\}\}/g, String(counts.value.total))
        .replace(/\{\{date\}\}/g, todayFormatted.value)
        .replace(/\{\{lead_days\}\}/g, String(props.leadDays || props.form.milestone_lead_days || 14))
        .replace(/\s+/g, " ")
        .trim();
});

const plainTextPreview = computed(() => {
    const lines: string[] = [
        String(props.form.milestone_email_header_title || "Upcoming HR Milestones & Alerts"),
        `${orgName.value} | Ref: ${sampleRef.value}`,
        `Generated On: ${todayFormatted.value} (Next ${props.leadDays || props.form.milestone_lead_days} Days Window)`,
        "",
    ];
    if (props.form.milestone_email_intro) {
        lines.push(String(props.form.milestone_email_intro), "");
    }
    if (props.form.milestone_email_show_kpi_summary) {
        lines.push(
            `Summary: ${counts.value.total} Total | ${counts.value.anniversary} Anniversaries | ${counts.value.birthday} Birthdays | ${counts.value.probation + counts.value.contract} Probation & Compliance`,
        );
        if (entityCounts.value.length > 0) {
            lines.push(`By Entity: ${entityCounts.value.map(([e, n]) => `${e}: ${n}`).join(" | ")}`);
        }
        lines.push("");
    }
    for (const sec of previewSections.value) {
        lines.push(`=== ${sec.title.toUpperCase()} (${sec.total}) ===`);
        for (const row of sec.rows) {
            const parts = [
                `${row.employee_name}${props.form.milestone_email_show_emp_id ? ` (#${row.employee_number})` : ""}`,
                row.milestone_detail,
            ];
            if (props.form.milestone_email_show_department || props.form.milestone_email_show_entity) {
                parts.push(
                    [
                        props.form.milestone_email_show_department ? row.department : "",
                        props.form.milestone_email_show_entity ? `(${row.legal_entity})` : "",
                    ]
                        .filter(Boolean)
                        .join(" "),
                );
            }
            parts.push(
                `${formatDate(row.event_date)}${props.form.milestone_email_show_countdown ? ` (${countdownBadge(row.days_until).label})` : ""}`,
            );
            lines.push(`- ${parts.join(" | ")}`);
        }
        if (sec.overflow > 0) {
            lines.push(`  ... +${sec.overflow} more event(s).`);
        }
        lines.push("");
    }
    lines.push(`${props.form.milestone_email_cta_label || "Open Command Dashboard"}: /dashboard`);
    return lines.join("\n");
});

const appendPlaceholder = (token: string): void => {
    const current = String(props.form.milestone_email_subject_template || "");
    props.form.milestone_email_subject_template = current ? `${current} ${token}` : token;
};

const showDeptCol = computed(
    () => Boolean(props.form.milestone_email_show_department || props.form.milestone_email_show_entity),
);
</script>

<template>
    <div class="grid grid-cols-1 xl:grid-cols-12 gap-6 items-start">
        <!-- Left 5 Cols: Email Designer Controls -->
        <Card class="xl:col-span-5">
            <CardHeader class="pb-3 border-b bg-slate-50/70">
                <CardTitle class="text-base">Milestone Email Designer &amp; Layout</CardTitle>
                <CardDescription>
                    Customize how Probation (3M / 6M), Anniversary, Birthday &amp; Custom Alert sections appear in Gmail &amp; Outlook.
                </CardDescription>
            </CardHeader>
            <CardContent class="pt-4 space-y-4 text-xs">
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                    <div>
                        <Label class="text-xs">Email Format</Label>
                        <select
                            v-model="form.milestone_email_format"
                            class="mt-1 h-8 w-full rounded-md border border-slate-300 px-2 bg-white text-xs"
                        >
                            <option value="html">Rich HTML + Text Fallback</option>
                            <option value="text">Plain Text Only</option>
                        </select>
                    </div>
                    <div>
                        <Label class="text-xs">Group Rows By</Label>
                        <select
                            v-model="form.milestone_email_grouping"
                            class="mt-1 h-8 w-full rounded-md border border-slate-300 px-2 bg-white text-xs"
                        >
                            <option value="category">By Independent Rule (3M / 6M / Category)</option>
                            <option value="rule">By Rule Section Order</option>
                            <option value="date">By Event Date</option>
                            <option value="entity">By Legal Entity</option>
                        </select>
                    </div>
                </div>

                <div>
                    <Label class="text-xs">Email Banner Title</Label>
                    <Input
                        v-model="form.milestone_email_header_title"
                        class="mt-1 h-8 text-xs"
                        placeholder="Upcoming HR Milestones & Alerts"
                    />
                </div>

                <div>
                    <div class="flex items-center justify-between gap-2">
                        <Label class="text-xs">Subject Line Template</Label>
                        <span class="text-[10px] text-slate-400">Click chip to insert</span>
                    </div>
                    <Input
                        v-model="form.milestone_email_subject_template"
                        class="mt-1 h-8 text-xs font-mono"
                    />
                    <div class="flex flex-wrap gap-1 mt-1.5">
                        <button
                            v-for="tok in ['{{prefix}}', '{{ref_no}}', '{{count}}', '{{date}}', '{{lead_days}}']"
                            :key="tok"
                            type="button"
                            class="px-1.5 py-0.5 rounded border border-slate-200 bg-slate-50 hover:bg-slate-100 font-mono text-[10px] text-slate-700 cursor-pointer"
                            @click="appendPlaceholder(tok)"
                        >
                            {{ tok }}
                        </button>
                    </div>
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-3 gap-2.5 pt-2 border-t">
                    <div>
                        <Label class="text-[11px]">Header Color</Label>
                        <div class="flex items-center gap-1.5 mt-1">
                            <input
                                v-model="form.milestone_email_header_color"
                                type="color"
                                class="h-8 w-8 rounded border cursor-pointer shrink-0"
                            />
                            <Input
                                v-model="form.milestone_email_header_color"
                                class="h-8 px-1.5 text-[11px] font-mono"
                            />
                        </div>
                    </div>
                    <div>
                        <Label class="text-[11px]">Accent / Button</Label>
                        <div class="flex items-center gap-1.5 mt-1">
                            <input
                                v-model="form.milestone_email_accent_color"
                                type="color"
                                class="h-8 w-8 rounded border cursor-pointer shrink-0"
                            />
                            <Input
                                v-model="form.milestone_email_accent_color"
                                class="h-8 px-1.5 text-[11px] font-mono"
                            />
                        </div>
                    </div>
                    <div>
                        <Label class="text-[11px]">Table Head Bg</Label>
                        <div class="flex items-center gap-1.5 mt-1">
                            <input
                                v-model="form.milestone_email_table_header_bg"
                                type="color"
                                class="h-8 w-8 rounded border cursor-pointer shrink-0"
                            />
                            <Input
                                v-model="form.milestone_email_table_header_bg"
                                class="h-8 px-1.5 text-[11px] font-mono"
                            />
                        </div>
                    </div>
                </div>

                <div class="grid grid-cols-3 gap-2.5 pt-2 border-t">
                    <div>
                        <Label class="text-[11px]">Logo Max H (px)</Label>
                        <Input
                            v-model.number="form.milestone_email_logo_max_height"
                            type="number"
                            min="24"
                            max="120"
                            class="mt-1 h-8 text-xs font-mono"
                        />
                    </div>
                    <div>
                        <Label class="text-[11px]">Logo Max W (px)</Label>
                        <Input
                            v-model.number="form.milestone_email_logo_max_width"
                            type="number"
                            min="60"
                            max="320"
                            class="mt-1 h-8 text-xs font-mono"
                        />
                    </div>
                    <div>
                        <Label class="text-[11px]">Max Rows / Sec</Label>
                        <Input
                            v-model.number="form.milestone_email_max_rows_per_section"
                            type="number"
                            min="5"
                            max="100"
                            class="mt-1 h-8 text-xs font-mono"
                        />
                    </div>
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-2 gap-2 pt-2 border-t">
                    <label class="inline-flex items-center gap-2 cursor-pointer">
                        <input v-model="form.milestone_email_show_logo" type="checkbox" />
                        <span>Show Company Logo</span>
                    </label>
                    <label class="inline-flex items-center gap-2 cursor-pointer">
                        <input v-model="form.milestone_email_show_kpi_summary" type="checkbox" />
                        <span>Show KPI Summary Strip</span>
                    </label>
                    <label class="inline-flex items-center gap-2 cursor-pointer">
                        <input v-model="form.milestone_email_show_emp_id" type="checkbox" />
                        <span>Show Employee ID (#)</span>
                    </label>
                    <label class="inline-flex items-center gap-2 cursor-pointer">
                        <input v-model="form.milestone_email_show_department" type="checkbox" />
                        <span>Show Department</span>
                    </label>
                    <label class="inline-flex items-center gap-2 cursor-pointer">
                        <input v-model="form.milestone_email_show_entity" type="checkbox" />
                        <span>Show Legal Entity Code</span>
                    </label>
                    <label class="inline-flex items-center gap-2 cursor-pointer">
                        <input v-model="form.milestone_email_show_countdown" type="checkbox" />
                        <span>Show Countdown Pill</span>
                    </label>
                    <label class="inline-flex items-center gap-2 cursor-pointer">
                        <input v-model="form.milestone_email_show_profile_link" type="checkbox" />
                        <span>Show View Profile Link</span>
                    </label>
                    <label class="inline-flex items-center gap-2 cursor-pointer">
                        <input v-model="form.milestone_email_show_signature" type="checkbox" />
                        <span>Append Global Signature</span>
                    </label>
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-2 gap-3 pt-2 border-t">
                    <div>
                        <Label class="text-[11px]">Row Link Label</Label>
                        <Input
                            v-model="form.milestone_email_profile_btn_label"
                            class="mt-1 h-8 text-xs"
                        />
                    </div>
                    <div>
                        <Label class="text-[11px]">Main CTA Button Text</Label>
                        <Input
                            v-model="form.milestone_email_cta_label"
                            class="mt-1 h-8 text-xs"
                        />
                    </div>
                </div>

                <div>
                    <Label class="text-[11px]">Footer Disclaimer Note</Label>
                    <textarea
                        v-model="form.milestone_email_footer_note"
                        rows="2"
                        class="mt-1 w-full rounded-md border border-slate-300 px-2.5 py-1.5 text-xs"
                    />
                </div>

                <Button
                    type="button"
                    size="sm"
                    class="w-full"
                    :disabled="form.processing"
                    @click="emit('save')"
                >
                    {{ form.processing ? "Saving..." : "Save Milestone Settings & Email Design" }}
                </Button>
            </CardContent>
        </Card>

        <!-- Right 7 Cols: Live Email Preview -->
        <Card class="xl:col-span-7 xl:sticky xl:top-4 overflow-hidden">
            <CardHeader class="pb-3 border-b bg-slate-50/70">
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <div>
                        <CardTitle class="text-base">Live Email Preview</CardTitle>
                        <CardDescription class="text-xs">
                            {{
                                forceSample || (previewItems?.length ?? 0) === 0
                                    ? "Showing sample 3M/6M Probation, Anniversary & Birthday events"
                                    : `Live preview using ${activeItems.length} upcoming event(s) across ${previewSections.length} section(s)`
                            }}
                        </CardDescription>
                    </div>
                    <div class="flex flex-wrap items-center gap-2">
                        <label class="inline-flex items-center gap-1.5 text-[11px] text-slate-600 cursor-pointer">
                            <input v-model="forceSample" type="checkbox" />
                            <span>Sample Data</span>
                        </label>
                        <div class="inline-flex rounded-md border bg-white p-0.5 text-[11px]">
                            <button
                                type="button"
                                class="px-2.5 py-1 rounded font-medium cursor-pointer"
                                :class="previewMode === 'html' ? 'bg-slate-900 text-white' : 'text-slate-600'"
                                @click="previewMode = 'html'"
                            >
                                HTML View
                            </button>
                            <button
                                type="button"
                                class="px-2.5 py-1 rounded font-medium cursor-pointer"
                                :class="previewMode === 'text' ? 'bg-slate-900 text-white' : 'text-slate-600'"
                                @click="previewMode = 'text'"
                            >
                                Plain Text
                            </button>
                        </div>
                    </div>
                </div>
            </CardHeader>

            <CardContent class="p-4 space-y-3 bg-slate-100/80">
                <div class="rounded-lg border border-slate-200 bg-white px-3.5 py-2 text-[11px] space-y-0.5">
                    <div class="flex items-center gap-2">
                        <span class="text-slate-400 font-semibold w-14">Subject:</span>
                        <span class="font-semibold text-slate-900 break-words">{{ renderedSubject }}</span>
                    </div>
                    <div class="flex items-center gap-2">
                        <span class="text-slate-400 font-semibold w-14">Format:</span>
                        <Badge variant="outline" class="text-[10px]">
                            {{ form.milestone_email_format === "text" ? "Plain Text Only" : "HTML + Plain-Text Fallback" }}
                        </Badge>
                    </div>
                </div>

                <div
                    v-if="previewMode === 'html' && form.milestone_email_format !== 'text'"
                    class="rounded-xl border border-slate-200 bg-white shadow-xs overflow-hidden max-h-[640px] overflow-y-auto"
                >
                    <div
                        class="px-5 py-4 text-white flex items-center justify-between gap-4"
                        :style="{ backgroundColor: form.milestone_email_header_color || '#7d1c2f' }"
                    >
                        <div class="min-w-0">
                            <p class="text-[10px] uppercase tracking-wider text-white/85">
                                {{ orgName }} &middot; Ref: {{ sampleRef }}
                            </p>
                            <p class="text-base font-bold leading-snug mt-0.5">
                                {{ form.milestone_email_header_title || "Upcoming HR Milestones & Alerts" }}
                            </p>
                            <p class="text-[11px] text-white/80 mt-0.5">
                                Generated {{ todayFormatted }} &middot; Next {{ leadDays || form.milestone_lead_days }} Days Window
                            </p>
                        </div>
                        <div
                            v-if="form.milestone_email_show_logo && logoUrl"
                            class="bg-white rounded-md px-2.5 py-1.5 shrink-0"
                        >
                            <img
                                :src="logoUrl"
                                :alt="orgName"
                                class="object-contain block"
                                :style="{
                                    maxHeight: `${Math.min(64, Number(form.milestone_email_logo_max_height || 44))}px`,
                                    maxWidth: `${Math.min(180, Number(form.milestone_email_logo_max_width || 180))}px`,
                                }"
                            />
                        </div>
                    </div>
                    <div
                        class="h-1"
                        :style="{ backgroundColor: form.milestone_email_accent_color || '#0284c7' }"
                    />

                    <div class="p-4 sm:p-5 space-y-4">
                        <p
                            v-if="form.milestone_email_intro"
                            class="text-xs text-slate-700 leading-relaxed whitespace-pre-line"
                        >
                            {{ form.milestone_email_intro }}
                        </p>

                        <div v-if="form.milestone_email_show_kpi_summary" class="space-y-2">
                            <div class="grid grid-cols-2 sm:grid-cols-4 gap-2">
                                <div class="rounded-md border border-slate-300 bg-slate-50 p-2 text-center">
                                    <p class="text-lg font-bold text-slate-900 leading-none">{{ counts.total }}</p>
                                    <p class="text-[9px] font-bold uppercase text-slate-500 mt-1">Total Events</p>
                                </div>
                                <div class="rounded-md border border-emerald-200 bg-emerald-50 p-2 text-center">
                                    <p class="text-lg font-bold text-emerald-800 leading-none">{{ counts.anniversary }}</p>
                                    <p class="text-[9px] font-bold uppercase text-emerald-700 mt-1">Anniversaries</p>
                                </div>
                                <div class="rounded-md border border-blue-200 bg-blue-50 p-2 text-center">
                                    <p class="text-lg font-bold text-blue-800 leading-none">{{ counts.birthday }}</p>
                                    <p class="text-[9px] font-bold uppercase text-blue-700 mt-1">Birthdays</p>
                                </div>
                                <div class="rounded-md border border-amber-200 bg-amber-50 p-2 text-center">
                                    <p class="text-lg font-bold text-amber-800 leading-none">{{ counts.probation + counts.contract }}</p>
                                    <p class="text-[9px] font-bold uppercase text-amber-700 mt-1">Probation / Compliance</p>
                                </div>
                            </div>

                            <div v-if="entityCounts.length > 0" class="flex flex-wrap items-center gap-1.5 text-[11px] text-slate-600">
                                <span class="font-semibold">By Entity:</span>
                                <span
                                    v-for="[ent, num] in entityCounts"
                                    :key="ent"
                                    class="px-2 py-0.5 rounded-full border border-slate-300 bg-slate-100 text-slate-800 text-[10px]"
                                >
                                    <strong>{{ ent }}</strong>: {{ num }}
                                </span>
                            </div>
                        </div>

                        <div
                            v-if="previewSections.length === 0"
                            class="rounded-lg border bg-slate-50 p-5 text-center text-xs text-slate-500"
                        >
                            No enabled events fall within the configured lead window.
                        </div>

                        <div
                            v-for="sec in previewSections"
                            :key="sec.key"
                            class="rounded-md border border-slate-200 overflow-hidden"
                        >
                            <div
                                class="px-3 py-2 flex items-center justify-between border-b bg-white"
                                :style="{ borderLeftWidth: '4px', borderLeftColor: sec.stripe }"
                            >
                                <span class="font-bold text-xs text-slate-900">{{ sec.title }}</span>
                                <span
                                    class="px-2 py-0.5 rounded-full text-[10px] font-bold border"
                                    :style="{ backgroundColor: sec.bg, color: sec.color, borderColor: sec.border }"
                                >
                                    {{ sec.total }}
                                </span>
                            </div>
                            <div class="overflow-x-auto">
                                <table class="w-full text-left border-collapse text-[11px]">
                                    <thead :style="{ backgroundColor: form.milestone_email_table_header_bg || '#f1f5f9' }">
                                        <tr class="text-[9px] uppercase tracking-wider text-slate-600 border-b">
                                            <th class="py-1.5 px-2.5">Employee</th>
                                            <th class="py-1.5 px-2.5">Milestone</th>
                                            <th v-if="showDeptCol" class="py-1.5 px-2.5">Dept / Entity</th>
                                            <th class="py-1.5 px-2.5">Date</th>
                                            <th v-if="form.milestone_email_show_profile_link" class="py-1.5 px-2.5 text-right">Action</th>
                                        </tr>
                                    </thead>
                                    <tbody class="divide-y">
                                        <tr
                                            v-for="(row, rIdx) in sec.rows"
                                            :key="row.id_key"
                                            :class="rIdx % 2 === 1 ? 'bg-slate-50/70' : 'bg-white'"
                                        >
                                            <td class="py-2 px-2.5">
                                                <div class="font-bold text-slate-900">{{ row.employee_name }}</div>
                                                <div v-if="form.milestone_email_show_emp_id" class="text-[10px] text-slate-500 font-mono">
                                                    #{{ row.employee_number }}
                                                </div>
                                            </td>
                                            <td class="py-2 px-2.5">
                                                <span
                                                    class="inline-block px-1.5 py-0.5 rounded border text-[10px] font-bold"
                                                    :style="{
                                                        backgroundColor: themePalette(row.color_theme, row.category).bg,
                                                        color: themePalette(row.color_theme, row.category).color,
                                                        borderColor: themePalette(row.color_theme, row.category).border,
                                                    }"
                                                >
                                                    {{ row.milestone_detail }}
                                                </span>
                                            </td>
                                            <td v-if="showDeptCol" class="py-2 px-2.5 text-slate-700">
                                                <div v-if="form.milestone_email_show_department">{{ row.department }}</div>
                                                <div v-if="form.milestone_email_show_entity" class="text-[10px] text-slate-500">
                                                    {{ row.legal_entity }}
                                                </div>
                                            </td>
                                            <td class="py-2 px-2.5 whitespace-nowrap">
                                                <div class="font-semibold text-slate-900">{{ formatDate(row.event_date) }}</div>
                                                <span
                                                    v-if="form.milestone_email_show_countdown"
                                                    class="inline-block px-1.5 py-0.5 rounded-full text-[9px] font-bold mt-0.5"
                                                    :style="{
                                                        backgroundColor: countdownBadge(row.days_until).bg,
                                                        color: countdownBadge(row.days_until).color,
                                                    }"
                                                >
                                                    {{ countdownBadge(row.days_until).label }}
                                                </span>
                                            </td>
                                            <td
                                                v-if="form.milestone_email_show_profile_link"
                                                class="py-2 px-2.5 text-right whitespace-nowrap font-bold"
                                                :style="{ color: form.milestone_email_accent_color || '#0284c7' }"
                                            >
                                                {{ form.milestone_email_profile_btn_label || "View Profile" }} &rarr;
                                            </td>
                                        </tr>
                                        <tr v-if="sec.overflow > 0" class="bg-slate-50 text-center text-[10px] text-slate-600">
                                            <td colspan="5" class="py-1.5 px-2">
                                                +<strong>{{ sec.overflow }}</strong> more event(s) in this section &mdash;
                                                <span class="font-bold" :style="{ color: form.milestone_email_accent_color || '#0284c7' }">
                                                    View all in Command Dashboard &rarr;
                                                </span>
                                            </td>
                                        </tr>
                                    </tbody>
                                </table>
                            </div>
                        </div>

                        <div class="text-center pt-1">
                            <span
                                class="inline-block px-5 py-2 rounded-md text-white font-bold text-xs"
                                :style="{ backgroundColor: form.milestone_email_accent_color || '#0284c7' }"
                            >
                                {{ form.milestone_email_cta_label || "Open Command Dashboard" }} &rarr;
                            </span>
                        </div>
                    </div>

                    <div class="px-5 py-3.5 border-t bg-slate-50 space-y-2.5">
                        <p
                            v-if="form.milestone_email_footer_note"
                            class="text-[10px] text-slate-500 leading-relaxed whitespace-pre-line"
                        >
                            {{ form.milestone_email_footer_note }}
                        </p>

                        <div v-if="form.milestone_email_show_signature && settings?.sig_enabled === '1'" class="space-y-1.5">
                            <p v-if="settings.sig_closing" class="text-[11px] text-slate-700">
                                {{ settings.sig_closing }}
                            </p>
                            <div
                                class="pl-3 space-y-0.5 text-[11px]"
                                :style="{ borderLeft: `3px solid ${settings.sig_color || '#cc0000'}` }"
                            >
                                <p v-if="settings.sig_name" class="font-bold text-slate-900">{{ settings.sig_name }}</p>
                                <p v-if="settings.sig_title" class="text-[10px] text-slate-600">{{ settings.sig_title }}</p>
                                <p
                                    v-if="settings.sig_company"
                                    class="text-[10px] font-bold tracking-wide"
                                    :style="{ color: settings.sig_color || '#cc0000' }"
                                >
                                    {{ settings.sig_company }}
                                </p>
                                <p v-if="settings.sig_email || settings.sig_phone" class="text-[10px] text-slate-600">
                                    {{ [settings.sig_email, settings.sig_phone].filter(Boolean).join(" | ") }}
                                </p>
                                <p v-if="settings.sig_footer" class="text-[9px] text-slate-500">{{ settings.sig_footer }}</p>
                            </div>
                        </div>
                        <p class="text-[9px] text-slate-400">Ref: {{ sampleRef }} &middot; {{ orgName }}</p>
                    </div>
                </div>

                <pre
                    v-else
                    class="rounded-xl border border-slate-200 bg-white p-4 text-[11px] font-mono text-slate-800 whitespace-pre-wrap leading-relaxed max-h-[600px] overflow-y-auto"
                >{{ plainTextPreview }}</pre>

                <form
                    class="flex flex-col sm:flex-row items-stretch sm:items-center gap-2 pt-1"
                    @submit.prevent="emit('send-test')"
                >
                    <Input
                        v-model="sendNowForm.test_recipient"
                        type="email"
                        placeholder="Send saved template test to email (e.g. you@noorstaffing.com)"
                        class="h-8 text-xs bg-white flex-1"
                    />
                    <Button
                        type="submit"
                        size="sm"
                        variant="outline"
                        class="h-8 text-xs bg-white shrink-0"
                        :disabled="sendNowForm.processing"
                    >
                        {{ sendNowForm.processing ? "Sending..." : "Send Test Email" }}
                    </Button>
                </form>
            </CardContent>
        </Card>
    </div>
</template>
