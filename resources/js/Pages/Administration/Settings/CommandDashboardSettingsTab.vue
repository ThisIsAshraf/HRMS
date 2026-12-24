<script setup lang="ts">
import { computed, ref, watch } from "vue";
import { Link, router, useForm } from "@inertiajs/vue3";
import DashboardThemeTextClockCard, {
    type WorldClockRow,
} from "@/components/Settings/DashboardThemeTextClockCard.vue";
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

interface QuickActionRow {
    code: string;
    label: string;
    description: string;
    href: string;
    accent: string;
    is_active: boolean;
}

interface LogRow {
    id: number;
    ref_code: string;
    actor_name: string;
    ip_address: string;
    occurred_at: string;
    summary: string;
}

const props = defineProps<{
    dashboardSettings?: {
        org_prefix: string;
        dashboard_ref: string;
        hero_title: string;
        hero_subtitle: string;
        theme_preset: string;
        colors?: Record<string, string>;
        theme_palettes?: Record<string, Record<string, string>>;
        texts?: Record<string, string>;
        clock?: {
            timezone: string;
            label: string;
            format: string;
            allow_switcher: boolean;
        };
        world_clocks?: WorldClockRow[];
        available_timezones?: string[];
        default_chart_tab: string;
        dept_display_mode?: string;
        hiring_trend_months: number;
        widget_per_page: number;
        show_live_clock: boolean;
        show_entity_filter: boolean;
        widgets: Record<string, boolean>;
        quick_actions: QuickActionRow[];
    } | null;
    dashboardLogs?: LogRow[];
    perPage?: number;
}>();

const widgetCatalog = [
    {
        key: "show_hero_banner",
        label: "Executive Hero Banner & Scope Header",
        hint: "Custom gradient banner with greeting, prefix ID, multi-region clock & entity filter pills",
    },
    {
        key: "show_quick_actions",
        label: "Quick-Action Launchpad Shortcuts",
        hint: "1-click action cards right below the hero banner",
    },
    {
        key: "show_kpi_cards",
        label: "6 Interactive KPI Metric Cards",
        hint: "Entities, Branches/Depts, Active Workforce, Pending Approvals, Milestones & Today's Pulse",
    },
    {
        key: "show_visual_charts",
        label: "Workforce Distribution & Hiring Velocity Charts",
        hint: "Interactive Department bars, Entity split & 6M/12M Hiring Velocity chart",
    },
    {
        key: "show_status_donut_and_pulse",
        label: "Employment Status SVG Donut & Action Center",
        hint: "Interactive status ring chart + clickable pending approvals queue",
    },
    {
        key: "show_milestone_alerts",
        label: "Upcoming Anniversaries, Birthdays & HR Alerts",
        hint: "Dismissible daily popup + paginated countdown table",
    },
    {
        key: "show_recent_hires",
        label: "Recent Hires & Workforce Additions Directory",
        hint: "Searchable, paginated recent hires card with Employee 360° links",
    },
    {
        key: "show_entities_and_bulletins",
        label: "Authorized Legal Entities & Corporate Bulletins",
        hint: "Tabbed & paginated legal entities directory + announcements",
    },
];

const buildInitialWidgets = (): Record<string, boolean> => {
    const src = props.dashboardSettings?.widgets ?? {};
    const out: Record<string, boolean> = {};
    for (const w of widgetCatalog) {
        out[w.key] = src[w.key] !== undefined ? Boolean(src[w.key]) : true;
    }
    return out;
};

const layoutForm = useForm({
    dashboard_hero_title:
        props.dashboardSettings?.hero_title ??
        "Global Workforce & Command Center",
    dashboard_hero_subtitle:
        props.dashboardSettings?.hero_subtitle ??
        "Centralized multi-company, multi-country operations with strict legal-entity isolation.",
    dashboard_theme_preset: props.dashboardSettings?.theme_preset ?? "maroon",
    colors: {
        hero_start: props.dashboardSettings?.colors?.hero_start ?? "#650d1b",
        hero_via: props.dashboardSettings?.colors?.hero_via ?? "#7f1d1d",
        hero_end: props.dashboardSettings?.colors?.hero_end ?? "#0f172a",
        hero_text: props.dashboardSettings?.colors?.hero_text ?? "#ffffff",
        hero_accent: props.dashboardSettings?.colors?.hero_accent ?? "#fbbf24",
        chart_primary:
            props.dashboardSettings?.colors?.chart_primary ?? "#7f1d1d",
        chart_secondary:
            props.dashboardSettings?.colors?.chart_secondary ?? "#f43f5e",
    },
    texts: {
        greeting_mode: props.dashboardSettings?.texts?.greeting_mode ?? "auto",
        custom_greeting:
            props.dashboardSettings?.texts?.custom_greeting ?? "Welcome back",
        scope_badge_global:
            props.dashboardSettings?.texts?.scope_badge_global ??
            "Global Multi-Country Scope",
        scope_badge_entity:
            props.dashboardSettings?.texts?.scope_badge_entity ??
            "Entity-Isolated Scope",
        filter_label:
            props.dashboardSettings?.texts?.filter_label ??
            "Interactive Scope Filter:",
        all_entities_label:
            props.dashboardSettings?.texts?.all_entities_label ??
            "All Authorized Entities",
        charts_title:
            props.dashboardSettings?.texts?.charts_title ??
            "Workforce Distribution & Hiring Velocity",
        charts_subtitle:
            props.dashboardSettings?.texts?.charts_subtitle ??
            "Switch views interactively or click any legal entity to isolate metrics.",
        donut_title:
            props.dashboardSettings?.texts?.donut_title ??
            "Workforce Status Mix & Action Center",
        donut_subtitle:
            props.dashboardSettings?.texts?.donut_subtitle ??
            "Hover any status slice to inspect composition, or jump straight into pending approvals.",
        recent_hires_title:
            props.dashboardSettings?.texts?.recent_hires_title ??
            "Recent Hires & Workforce Directory",
        entities_card_title:
            props.dashboardSettings?.texts?.entities_card_title ??
            "Registered Legal Entities & Bulletins",
    },
    clock_timezone:
        props.dashboardSettings?.clock?.timezone ?? "America/New_York",
    clock_label: props.dashboardSettings?.clock?.label ?? "New York, USA",
    clock_format: props.dashboardSettings?.clock?.format ?? "12h",
    allow_clock_switcher: Boolean(
        props.dashboardSettings?.clock?.allow_switcher ?? true,
    ),
    dashboard_dept_display_mode:
        props.dashboardSettings?.dept_display_mode ?? "unified",
    dashboard_default_chart_tab:
        props.dashboardSettings?.default_chart_tab ?? "departments",
    dashboard_hiring_trend_months: Number(
        props.dashboardSettings?.hiring_trend_months ?? 12,
    ),
    dashboard_widget_per_page: Number(
        props.dashboardSettings?.widget_per_page ?? 6,
    ),
    dashboard_show_live_clock: Boolean(
        props.dashboardSettings?.show_live_clock ?? true,
    ),
    dashboard_show_entity_filter: Boolean(
        props.dashboardSettings?.show_entity_filter ?? true,
    ),
    widgets: buildInitialWidgets(),
});

const submitLayout = (): void => {
    layoutForm.post("/administration/settings/command-dashboard", {
        preserveScroll: true,
    });
};

// Quick Actions CRUD
const accentOptions = [
    { value: "emerald", label: "Emerald" },
    { value: "blue", label: "Sky Blue" },
    { value: "amber", label: "Amber" },
    { value: "rose", label: "Crimson / Rose" },
    { value: "violet", label: "Violet" },
    { value: "slate", label: "Executive Slate" },
];

const addActionForm = useForm({
    label: "",
    description: "",
    href: "",
    accent: "emerald",
    code: "",
});

const submitAddAction = (): void => {
    addActionForm.post(
        "/administration/settings/command-dashboard/quick-actions",
        {
            preserveScroll: true,
            onSuccess: () =>
                addActionForm.reset("label", "description", "href", "code"),
        },
    );
};

const editingCode = ref<string | null>(null);
const editActionForm = useForm({
    label: "",
    description: "",
    href: "",
    accent: "slate",
    is_active: true,
});

const startEditAction = (item: QuickActionRow): void => {
    editingCode.value = item.code;
    editActionForm.clearErrors();
    editActionForm.label = item.label;
    editActionForm.description = item.description ?? "";
    editActionForm.href = item.href;
    editActionForm.accent = item.accent || "slate";
    editActionForm.is_active = item.is_active;
};

const submitEditAction = (code: string): void => {
    editActionForm.patch(
        `/administration/settings/command-dashboard/quick-actions/${code}`,
        {
            preserveScroll: true,
            onSuccess: () => {
                editingCode.value = null;
            },
        },
    );
};

const deleteAction = (item: QuickActionRow): void => {
    if (!confirm(`Remove quick-action shortcut '${item.label}'?`)) return;
    router.delete(
        `/administration/settings/command-dashboard/quick-actions/${item.code}`,
        { preserveScroll: true },
    );
};

const resetActions = (): void => {
    if (!confirm("Restore default Command Dashboard quick-action shortcuts?")) {
        return;
    }
    router.post(
        "/administration/settings/command-dashboard/quick-actions/reset",
        {},
        { preserveScroll: true },
    );
};

const basePerPage = Math.max(5, Number(props.perPage || 15));

const widgetPage = ref(1);
const widgetPageSize = ref(basePerPage);
const widgetTotalPages = computed(() =>
    Math.max(1, Math.ceil(widgetCatalog.length / widgetPageSize.value)),
);
const pagedWidgets = computed(() => {
    const start = (widgetPage.value - 1) * widgetPageSize.value;
    return widgetCatalog.slice(start, start + widgetPageSize.value);
});

const actionSearch = ref("");
const actionPage = ref(1);
const actionPageSize = ref(basePerPage);
const filteredActions = computed(() => {
    const all = props.dashboardSettings?.quick_actions ?? [];
    const q = actionSearch.value.trim().toLowerCase();
    return q
        ? all.filter((a) =>
              `${a.label} ${a.description} ${a.href} ${a.code}`
                  .toLowerCase()
                  .includes(q),
          )
        : all;
});
const actionTotalPages = computed(() =>
    Math.max(1, Math.ceil(filteredActions.value.length / actionPageSize.value)),
);
const pagedActions = computed(() => {
    const safe = Math.min(Math.max(1, actionPage.value), actionTotalPages.value);
    const start = (safe - 1) * actionPageSize.value;
    return filteredActions.value.slice(start, start + actionPageSize.value);
});

const logSearch = ref("");
const logPage = ref(1);
const logPageSize = ref(basePerPage);
const filteredLogs = computed(() => {
    const all = props.dashboardLogs ?? [];
    const q = logSearch.value.trim().toLowerCase();
    return q
        ? all.filter((l) =>
              `${l.ref_code} ${l.actor_name} ${l.summary}`
                  .toLowerCase()
                  .includes(q),
          )
        : all;
});
const logTotalPages = computed(() =>
    Math.max(1, Math.ceil(filteredLogs.value.length / logPageSize.value)),
);
const pagedLogs = computed(() => {
    const safe = Math.min(Math.max(1, logPage.value), logTotalPages.value);
    const start = (safe - 1) * logPageSize.value;
    return filteredLogs.value.slice(start, start + logPageSize.value);
});

watch(
    () => props.perPage,
    (v) => {
        if (v && v > 0) {
            widgetPageSize.value = v;
            actionPageSize.value = v;
            logPageSize.value = v;
        }
    },
);
</script>

<template>
    <div class="space-y-6">
        <!-- 1. Full Color Combination Studio, Clock Region/Timezones & All Dashboard Texts -->
        <DashboardThemeTextClockCard
            :layout-form="layoutForm"
            :theme-palettes="dashboardSettings?.theme_palettes ?? {}"
            :available-timezones="dashboardSettings?.available_timezones ?? []"
            :world-clocks="dashboardSettings?.world_clocks ?? []"
            :per-page="basePerPage"
            :dashboard-ref="dashboardSettings?.dashboard_ref || 'NSG-CMD-01'"
            @save="submitLayout"
        />

        <!-- 2. Chart Defaults + Paginated Widget Visibility Toggles -->
        <div class="grid grid-cols-1 lg:grid-cols-12 gap-6 items-start">
            <Card class="lg:col-span-4">
                <CardHeader class="pb-3">
                    <div class="flex items-center justify-between gap-2">
                        <CardTitle class="text-base">
                            Analytics &amp; Layout Defaults
                        </CardTitle>
                        <Link
                            href="/dashboard"
                            class="text-xs font-semibold text-blue-700 hover:underline"
                        >
                            Open Dashboard →
                        </Link>
                    </div>
                    <CardDescription class="text-xs">
                        Audit Prefix:
                        <code class="font-mono font-semibold"
                            >{{
                                dashboardSettings?.org_prefix || "NSG"
                            }}-DSHCFG-####</code
                        >
                    </CardDescription>
                </CardHeader>
                <CardContent class="space-y-3 text-xs">
                    <div>
                        <Label class="text-xs">Default Analytics Tab</Label>
                        <select
                            v-model="layoutForm.dashboard_default_chart_tab"
                            class="mt-1 h-9 w-full rounded-md border border-slate-300 px-2 bg-white"
                        >
                            <option value="departments">By Department</option>
                            <option value="entities">By Legal Entity</option>
                            <option value="hiring_trend">
                                Hiring Velocity Trend
                            </option>
                        </select>
                    </div>

                    <div>
                        <Label class="text-xs">Default Department Display</Label>
                        <select
                            v-model="layoutForm.dashboard_dept_display_mode"
                            class="mt-1 h-9 w-full rounded-md border border-slate-300 px-2 bg-white"
                        >
                            <option value="unified">
                                Departments Overview (Unified Stacked Bars)
                            </option>
                            <option value="entity_split">
                                Entity Teams Breakdown (2-Column Grid)
                            </option>
                        </select>
                    </div>
                    <div>
                        <Label class="text-xs">Hiring Trend Window</Label>
                        <select
                            v-model.number="
                                layoutForm.dashboard_hiring_trend_months
                            "
                            class="mt-1 h-9 w-full rounded-md border border-slate-300 px-2 bg-white"
                        >
                            <option :value="6">Last 6 Months</option>
                            <option :value="12">Last 12 Months</option>
                        </select>
                    </div>

                    <div>
                        <Label class="text-xs">Widget Rows / Page</Label>
                        <Input
                            v-model.number="
                                layoutForm.dashboard_widget_per_page
                            "
                            type="number"
                            min="4"
                            max="50"
                            class="mt-1 font-mono"
                            required
                        />
                    </div>

                    <label
                        class="flex items-center gap-2 rounded-lg border bg-slate-50 p-2.5 cursor-pointer"
                    >
                        <input
                            v-model="layoutForm.dashboard_show_entity_filter"
                            type="checkbox"
                        />
                        <span
                            >Show
                            <strong
                                >Interactive Legal Entity Filter Pills</strong
                            ></span
                        >
                    </label>

                    <Button
                        type="button"
                        size="sm"
                        :disabled="layoutForm.processing"
                        @click="submitLayout"
                    >
                        Save Defaults
                    </Button>
                </CardContent>
            </Card>

            <Card class="lg:col-span-8">
                <CardHeader class="pb-3">
                    <div class="flex items-center justify-between gap-2">
                        <div>
                            <CardTitle class="text-base">
                                Dashboard Section &amp; Widget Toggles ({{
                                    widgetCatalog.length
                                }})
                            </CardTitle>
                            <CardDescription class="text-xs">
                                Enable or hide individual Command Dashboard
                                modules, then click Save.
                            </CardDescription>
                        </div>
                        <Button
                            type="button"
                            size="sm"
                            :disabled="layoutForm.processing"
                            @click="submitLayout"
                        >
                            Save Widget Toggles
                        </Button>
                    </div>
                </CardHeader>

                <CardContent class="space-y-2.5 text-xs">
                    <div
                        v-for="w in pagedWidgets"
                        :key="w.key"
                        class="flex items-center justify-between gap-3 rounded-lg border border-slate-200 bg-slate-50/70 p-2.5"
                    >
                        <div>
                            <p class="font-semibold text-slate-900">
                                {{ w.label }}
                            </p>
                            <p class="text-[11px] text-slate-500">
                                {{ w.hint }}
                            </p>
                        </div>
                        <label
                            class="inline-flex items-center gap-1.5 font-medium shrink-0 cursor-pointer"
                        >
                            <input
                                v-model="layoutForm.widgets[w.key]"
                                type="checkbox"
                            />
                            <Badge
                                :variant="
                                    layoutForm.widgets[w.key]
                                        ? 'default'
                                        : 'secondary'
                                "
                                class="text-[10px]"
                            >
                                {{
                                    layoutForm.widgets[w.key]
                                        ? "Visible"
                                        : "Hidden"
                                }}
                            </Badge>
                        </label>
                    </div>

                    <div
                        class="flex items-center justify-between pt-2 border-t text-slate-600"
                    >
                        <span>
                            Page <strong>{{ widgetPage }}</strong> of
                            <strong>{{ widgetTotalPages }}</strong>
                        </span>
                        <div class="flex items-center gap-1.5">
                            <Button
                                size="sm"
                                variant="outline"
                                class="h-7 px-2.5 text-xs"
                                :disabled="widgetPage <= 1"
                                @click="widgetPage--"
                            >
                                Prev
                            </Button>
                            <Button
                                size="sm"
                                variant="outline"
                                class="h-7 px-2.5 text-xs"
                                :disabled="widgetPage >= widgetTotalPages"
                                @click="widgetPage++"
                            >
                                Next
                            </Button>
                        </div>
                    </div>
                </CardContent>
            </Card>
        </div>

        <!-- 3. Quick-Action Launchpad CRUD Manager (Paginated) -->
        <Card>
            <CardHeader class="pb-3">
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <div>
                        <CardTitle class="text-base">
                            Quick-Action Launchpad Shortcuts ({{
                                filteredActions.length
                            }})
                        </CardTitle>
                        <CardDescription class="text-xs">
                            Add, edit, toggle, or remove shortcut cards
                            displayed at the top of the Command Dashboard.
                        </CardDescription>
                    </div>
                    <div class="flex items-center gap-2">
                        <Input
                            v-model="actionSearch"
                            placeholder="Filter shortcuts..."
                            class="h-8 w-44 text-xs"
                            @input="actionPage = 1"
                        />
                        <Button
                            type="button"
                            size="sm"
                            variant="outline"
                            class="h-8 text-xs"
                            @click="resetActions"
                        >
                            Reset Defaults
                        </Button>
                    </div>
                </div>
            </CardHeader>

            <CardContent class="space-y-3 text-xs">
                <form
                    class="grid grid-cols-1 sm:grid-cols-12 gap-2 rounded-lg border bg-slate-50 p-3"
                    @submit.prevent="submitAddAction"
                >
                    <Input
                        v-model="addActionForm.label"
                        placeholder="Label (e.g. Run Payroll)"
                        class="sm:col-span-3 h-8 text-xs bg-white"
                        required
                    />
                    <Input
                        v-model="addActionForm.description"
                        placeholder="Short subtitle"
                        class="sm:col-span-3 h-8 text-xs bg-white"
                    />
                    <Input
                        v-model="addActionForm.href"
                        placeholder="/payroll or /reports"
                        class="sm:col-span-2 h-8 text-xs font-mono bg-white"
                        required
                    />
                    <select
                        v-model="addActionForm.accent"
                        class="sm:col-span-2 h-8 rounded-md border border-slate-300 px-2 bg-white"
                    >
                        <option
                            v-for="ac in accentOptions"
                            :key="ac.value"
                            :value="ac.value"
                        >
                            {{ ac.label }}
                        </option>
                    </select>
                    <Button
                        type="submit"
                        size="sm"
                        class="sm:col-span-2 h-8"
                        :disabled="addActionForm.processing"
                    >
                        Add Shortcut
                    </Button>
                </form>

                <div class="grid grid-cols-1 md:grid-cols-2 gap-2.5">
                    <div
                        v-for="act in pagedActions"
                        :key="act.code"
                        class="rounded-lg border border-slate-200 bg-slate-50/70 p-3 space-y-2"
                    >
                        <div class="flex items-start justify-between gap-2">
                            <div>
                                <div class="flex items-center gap-1.5">
                                    <span class="font-semibold text-slate-900">
                                        {{ act.label }}
                                    </span>
                                    <Badge
                                        variant="outline"
                                        class="font-mono text-[10px]"
                                    >
                                        {{ act.href }}
                                    </Badge>
                                    <Badge
                                        :variant="
                                            act.is_active
                                                ? 'default'
                                                : 'secondary'
                                        "
                                        class="text-[10px]"
                                    >
                                        {{
                                            act.is_active ? "Active" : "Hidden"
                                        }}
                                    </Badge>
                                </div>
                                <p
                                    v-if="act.description"
                                    class="text-[11px] text-slate-500 mt-0.5"
                                >
                                    {{ act.description }}
                                </p>
                            </div>

                            <div class="flex items-center gap-1.5 shrink-0">
                                <button
                                    type="button"
                                    class="px-2.5 py-1 rounded border border-slate-300 bg-white text-slate-700 hover:bg-slate-100"
                                    @click="
                                        editingCode === act.code
                                            ? (editingCode = null)
                                            : startEditAction(act)
                                    "
                                >
                                    {{
                                        editingCode === act.code
                                            ? "Close"
                                            : "Edit"
                                    }}
                                </button>
                                <button
                                    type="button"
                                    class="px-2.5 py-1 rounded border border-red-200 bg-white text-red-600 hover:bg-red-50"
                                    @click="deleteAction(act)"
                                >
                                    Delete
                                </button>
                            </div>
                        </div>

                        <form
                            v-if="editingCode === act.code"
                            class="rounded-md border bg-white p-2.5 space-y-2"
                            @submit.prevent="submitEditAction(act.code)"
                        >
                            <div class="grid grid-cols-1 sm:grid-cols-2 gap-2">
                                <Input
                                    v-model="editActionForm.label"
                                    placeholder="Label"
                                    class="h-8 text-xs"
                                    required
                                />
                                <Input
                                    v-model="editActionForm.href"
                                    placeholder="/path"
                                    class="h-8 text-xs font-mono"
                                    required
                                />
                                <Input
                                    v-model="editActionForm.description"
                                    placeholder="Subtitle"
                                    class="h-8 text-xs"
                                />
                                <select
                                    v-model="editActionForm.accent"
                                    class="h-8 rounded-md border border-slate-300 px-2 bg-white"
                                >
                                    <option
                                        v-for="ac in accentOptions"
                                        :key="ac.value"
                                        :value="ac.value"
                                    >
                                        {{ ac.label }}
                                    </option>
                                </select>
                            </div>
                            <div class="flex items-center justify-between">
                                <label class="flex items-center gap-1.5">
                                    <input
                                        v-model="editActionForm.is_active"
                                        type="checkbox"
                                    />
                                    Active on Dashboard
                                </label>
                                <Button
                                    type="submit"
                                    size="sm"
                                    :disabled="editActionForm.processing"
                                >
                                    Save Changes
                                </Button>
                            </div>
                        </form>
                    </div>
                </div>

                <div
                    v-if="filteredActions.length > 0"
                    class="flex items-center justify-between pt-2 border-t text-slate-600"
                >
                    <span>
                        Page <strong>{{ actionPage }}</strong> of
                        <strong>{{ actionTotalPages }}</strong> ({{
                            filteredActions.length
                        }}
                        shortcuts)
                    </span>
                    <div class="flex items-center gap-1.5">
                        <Button
                            size="sm"
                            variant="outline"
                            class="h-7 px-2.5 text-xs"
                            :disabled="actionPage <= 1"
                            @click="actionPage--"
                        >
                            Prev
                        </Button>
                        <Button
                            size="sm"
                            variant="outline"
                            class="h-7 px-2.5 text-xs"
                            :disabled="actionPage >= actionTotalPages"
                            @click="actionPage++"
                        >
                            Next
                        </Button>
                    </div>
                </div>
            </CardContent>
        </Card>

        <!-- 4. Paginated Dashboard Settings Audit History -->
        <Card>
            <CardHeader class="pb-3">
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <CardTitle class="text-base">
                        Command Dashboard Settings Audit History ({{
                            filteredLogs.length
                        }})
                    </CardTitle>
                    <Input
                        v-model="logSearch"
                        placeholder="Search ref # or summary..."
                        class="h-8 w-52 text-xs"
                        @input="logPage = 1"
                    />
                </div>
            </CardHeader>
            <CardContent class="space-y-2 text-xs">
                <div
                    v-if="pagedLogs.length === 0"
                    class="p-4 text-center text-slate-500 border rounded-lg bg-slate-50"
                >
                    No Command Dashboard configuration changes logged yet.
                </div>
                <div v-else class="overflow-x-auto rounded-lg border">
                    <table class="w-full text-left border-collapse">
                        <thead
                            class="bg-slate-50 border-b text-[11px] text-slate-600"
                        >
                            <tr>
                                <th class="py-2 px-3 font-semibold">Ref #</th>
                                <th class="py-2 px-3 font-semibold">Admin</th>
                                <th class="py-2 px-3 font-semibold">Change</th>
                                <th class="py-2 px-3 font-semibold">
                                    Time (UTC)
                                </th>
                            </tr>
                        </thead>
                        <tbody class="divide-y">
                            <tr v-for="l in pagedLogs" :key="l.id">
                                <td class="py-2 px-3 font-mono font-semibold">
                                    {{ l.ref_code }}
                                </td>
                                <td class="py-2 px-3">
                                    {{ l.actor_name }} ({{ l.ip_address }})
                                </td>
                                <td class="py-2 px-3">{{ l.summary }}</td>
                                <td class="py-2 px-3 font-mono text-[11px]">
                                    {{ l.occurred_at }}
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
                <div
                    v-if="filteredLogs.length > 0"
                    class="flex items-center justify-between pt-2 border-t text-slate-600"
                >
                    <span>
                        Page <strong>{{ logPage }}</strong> of
                        <strong>{{ logTotalPages }}</strong>
                    </span>
                    <div class="flex items-center gap-1.5">
                        <Button
                            size="sm"
                            variant="outline"
                            class="h-7 px-2.5 text-xs"
                            :disabled="logPage <= 1"
                            @click="logPage--"
                        >
                            Prev
                        </Button>
                        <Button
                            size="sm"
                            variant="outline"
                            class="h-7 px-2.5 text-xs"
                            :disabled="logPage >= logTotalPages"
                            @click="logPage++"
                        >
                            Next
                        </Button>
                    </div>
                </div>
            </CardContent>
        </Card>
    </div>
</template>
