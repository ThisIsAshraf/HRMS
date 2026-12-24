<script setup lang="ts">
import { computed, onBeforeUnmount, onMounted, ref, watch } from "vue";
import { router, useForm } from "@inertiajs/vue3";
import { Clock, Globe, Palette } from "@lucide/vue";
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

export interface WorldClockRow {
    code: string;
    label: string;
    timezone: string;
    is_active: boolean;
}

const props = defineProps<{
    layoutForm: any;
    themePalettes: Record<string, Record<string, string>>;
    availableTimezones: string[];
    worldClocks: WorldClockRow[];
    perPage: number;
    dashboardRef: string;
}>();

const emit = defineEmits<{
    (e: "save"): void;
}>();

const studioSection = ref<"colors" | "texts" | "clock">("colors");

// Live Clock Tick for Real-Time Preview in Settings
const previewTick = ref(new Date());
let timerId: ReturnType<typeof setInterval> | null = null;
onMounted(() => {
    timerId = setInterval(() => {
        previewTick.value = new Date();
    }, 1000);
});
onBeforeUnmount(() => {
    if (timerId) clearInterval(timerId);
});

const presetButtons = [
    { key: "maroon", label: "Noor Crimson" },
    { key: "slate", label: "Midnight Slate" },
    { key: "emerald", label: "Sovereign Emerald" },
    { key: "ocean", label: "Royal Ocean" },
    { key: "plum", label: "Imperial Plum" },
    { key: "custom", label: "Custom Palette" },
];

const applyPreset = (presetKey: string): void => {
    props.layoutForm.dashboard_theme_preset = presetKey;
    const pal = props.themePalettes?.[presetKey];
    if (pal) {
        props.layoutForm.colors.hero_start = pal.hero_start;
        props.layoutForm.colors.hero_via = pal.hero_via;
        props.layoutForm.colors.hero_end = pal.hero_end;
        props.layoutForm.colors.hero_text = pal.hero_text;
        props.layoutForm.colors.hero_accent = pal.hero_accent;
        props.layoutForm.colors.chart_primary = pal.chart_primary;
        props.layoutForm.colors.chart_secondary = pal.chart_secondary;
    }
};

const onCustomColorPicked = (): void => {
    props.layoutForm.dashboard_theme_preset = "custom";
};

const colorFields = [
    { key: "hero_start", label: "Banner Gradient Start" },
    { key: "hero_via", label: "Banner Gradient Middle" },
    { key: "hero_end", label: "Banner Gradient End" },
    { key: "hero_text", label: "Banner Text Color" },
    { key: "hero_accent", label: "Accent / Icon Highlight" },
    { key: "chart_primary", label: "Chart & KPI Primary" },
    { key: "chart_secondary", label: "Chart Gradient End" },
];

// Quick-Pick Global Hub Timezones + Full Searchable IANA List
const quickTimezones = [
    { label: "New York, USA (ET)", tz: "America/New_York" },
    { label: "Chicago, USA (CT)", tz: "America/Chicago" },
    { label: "Los Angeles, USA (PT)", tz: "America/Los_Angeles" },
    { label: "UTC Global", tz: "UTC" },
    { label: "London, UK", tz: "Europe/London" },
    { label: "Dubai, UAE", tz: "Asia/Dubai" },
    { label: "Dhaka, Bangladesh", tz: "Asia/Dhaka" },
    { label: "Singapore", tz: "Asia/Singapore" },
];

const tzFilter = ref("");
const filteredTimezones = computed(() => {
    const q = tzFilter.value.trim().toLowerCase();
    const all = props.availableTimezones?.length
        ? props.availableTimezones
        : quickTimezones.map((x) => x.tz);
    if (!q) return all;
    const matches = all.filter((tz) => tz.toLowerCase().includes(q));
    if (
        props.layoutForm.clock_timezone &&
        !matches.includes(props.layoutForm.clock_timezone)
    ) {
        matches.unshift(props.layoutForm.clock_timezone);
    }
    return matches;
});

const pickQuickTimezone = (hub: { label: string; tz: string }): void => {
    props.layoutForm.clock_timezone = hub.tz;
    props.layoutForm.clock_label = hub.label;
};

const previewClock = computed(() => {
    const tz = props.layoutForm.clock_timezone || "America/New_York";
    const use24 = props.layoutForm.clock_format === "24h";
    const safeTz = (() => {
        try {
            Intl.DateTimeFormat("en-US", { timeZone: tz });
            return tz;
        } catch {
            return "UTC";
        }
    })();

    const time = new Intl.DateTimeFormat("en-US", {
        timeZone: safeTz,
        hour: "2-digit",
        minute: "2-digit",
        second: "2-digit",
        hour12: !use24,
    }).format(previewTick.value);

    const dateStr = new Intl.DateTimeFormat("en-US", {
        timeZone: safeTz,
        weekday: "short",
        month: "short",
        day: "numeric",
        year: "numeric",
    }).format(previewTick.value);

    let offset = "UTC";
    try {
        const raw =
            new Intl.DateTimeFormat("en-US", {
                timeZone: safeTz,
                timeZoneName: "shortOffset",
            })
                .formatToParts(previewTick.value)
                .find((p) => p.type === "timeZoneName")?.value || "UTC";
        offset = raw === "GMT" ? "GMT+0" : raw;
    } catch {
        offset = safeTz;
    }

    return { time, dateStr, offset, safeTz };
});

// Additional World Clocks CRUD + Pagination
const addClockForm = useForm({
    label: "",
    timezone: "America/New_York",
});

const submitAddWorldClock = (): void => {
    addClockForm.post(
        "/administration/settings/command-dashboard/world-clocks",
        {
            preserveScroll: true,
            onSuccess: () => addClockForm.reset("label"),
        },
    );
};

const editingClockCode = ref<string | null>(null);
const editClockForm = useForm({
    label: "",
    timezone: "UTC",
    is_active: true,
});

const startEditClock = (wc: WorldClockRow): void => {
    editingClockCode.value = wc.code;
    editClockForm.label = wc.label;
    editClockForm.timezone = wc.timezone;
    editClockForm.is_active = wc.is_active;
};

const submitEditClock = (code: string): void => {
    editClockForm.patch(
        `/administration/settings/command-dashboard/world-clocks/${code}`,
        {
            preserveScroll: true,
            onSuccess: () => {
                editingClockCode.value = null;
            },
        },
    );
};

const deleteClock = (wc: WorldClockRow): void => {
    if (!confirm(`Remove world clock '${wc.label}' (${wc.timezone})?`)) return;
    router.delete(
        `/administration/settings/command-dashboard/world-clocks/${wc.code}`,
        { preserveScroll: true },
    );
};

const wcPage = ref(1);
const wcPageSize = ref(Math.max(4, props.perPage || 6));
watch(
    () => props.perPage,
    (v) => {
        if (v > 0) wcPageSize.value = v;
    },
);
const wcTotalPages = computed(() =>
    Math.max(1, Math.ceil((props.worldClocks?.length || 0) / wcPageSize.value)),
);
const pagedWorldClocks = computed(() => {
    const safe = Math.min(Math.max(1, wcPage.value), wcTotalPages.value);
    const start = (safe - 1) * wcPageSize.value;
    return (props.worldClocks ?? []).slice(start, start + wcPageSize.value);
});
</script>

<template>
    <Card>
        <CardHeader class="pb-3 space-y-3">
            <div class="flex flex-wrap items-center justify-between gap-2">
                <div>
                    <CardTitle class="text-base flex items-center gap-2">
                        <Palette class="w-4 h-4 text-rose-700" />
                        Interactive Appearance, Text Labels &amp; Multi-Timezone
                        Clock Studio
                    </CardTitle>
                    <CardDescription class="text-xs">
                        Customize every banner/section text, build your own hex
                        color combination, and set the dashboard clock to New
                        York / USA or any global timezone.
                    </CardDescription>
                </div>

                <Button
                    type="button"
                    size="sm"
                    :disabled="layoutForm.processing"
                    @click="emit('save')"
                >
                    {{
                        layoutForm.processing
                            ? "Saving..."
                            : "Save Text, Colors & Clock"
                    }}
                </Button>
            </div>

            <!-- Live Real-Time Mini Hero Banner Preview -->
            <div
                class="rounded-xl p-4 shadow-sm border border-slate-900/10 flex flex-col md:flex-row md:items-center justify-between gap-4 transition-all"
                :style="{
                    background: `linear-gradient(135deg, ${layoutForm.colors.hero_start} 0%, ${layoutForm.colors.hero_via} 52%, ${layoutForm.colors.hero_end} 100%)`,
                    color: layoutForm.colors.hero_text,
                }"
            >
                <div class="space-y-1">
                    <div class="flex flex-wrap items-center gap-1.5 text-[11px]">
                        <span
                            class="rounded-full px-2 py-0.5 font-mono font-semibold bg-white/15 border border-white/20"
                        >
                            {{ dashboardRef }}
                        </span>
                        <span
                            class="rounded-full px-2 py-0.5 font-medium bg-white/15 border border-white/20"
                        >
                            {{ layoutForm.texts.scope_badge_global }}
                        </span>
                        <span
                            v-if="layoutForm.texts.greeting_mode !== 'none'"
                            class="opacity-85"
                        >
                            ·
                            {{
                                layoutForm.texts.greeting_mode === "custom"
                                    ? `${layoutForm.texts.custom_greeting}, Admin`
                                    : "Auto Timezone Greeting"
                            }}
                        </span>
                    </div>
                    <p class="text-lg font-bold leading-snug">
                        {{ layoutForm.dashboard_hero_title }}
                    </p>
                    <p class="text-xs opacity-85">
                        {{ layoutForm.dashboard_hero_subtitle }}
                    </p>
                    <div class="pt-1.5 flex items-center gap-2 text-[11px]">
                        <span class="opacity-75 font-semibold uppercase">{{
                            layoutForm.texts.filter_label
                        }}</span>
                        <span
                            class="rounded-md px-2 py-0.5 font-semibold text-[11px]"
                            :style="{
                                backgroundColor: layoutForm.colors.hero_accent,
                                color: '#0f172a',
                            }"
                        >
                            {{ layoutForm.texts.all_entities_label }}
                        </span>
                    </div>
                </div>

                <div
                    v-if="layoutForm.dashboard_show_live_clock"
                    class="rounded-xl bg-black/25 border border-white/20 px-3.5 py-2 text-right shrink-0"
                >
                    <div
                        class="flex items-center justify-end gap-1 text-[10px] font-semibold uppercase"
                    >
                        <Globe
                            class="w-3 h-3"
                            :style="{ color: layoutForm.colors.hero_accent }"
                        />
                        <span>{{
                            layoutForm.clock_label || previewClock.safeTz
                        }}</span>
                        <span
                            class="font-mono bg-white/15 px-1 rounded text-[9px]"
                            >{{ previewClock.offset }}</span
                        >
                    </div>
                    <div
                        class="flex items-center justify-end gap-1.5 font-mono text-base font-bold mt-0.5"
                    >
                        <Clock
                            class="w-3.5 h-3.5"
                            :style="{ color: layoutForm.colors.hero_accent }"
                        />
                        {{ previewClock.time }}
                    </div>
                    <p class="text-[10px] opacity-80 font-mono">
                        {{ previewClock.dateStr }} · {{ previewClock.safeTz }}
                    </p>
                </div>
            </div>

            <!-- Studio Section Switcher Tabs -->
            <div
                class="inline-flex flex-wrap rounded-lg border border-slate-200 bg-slate-100 p-0.5 text-xs"
            >
                <button
                    type="button"
                    class="px-3 py-1.5 rounded-md font-semibold transition"
                    :class="
                        studioSection === 'colors'
                            ? 'bg-white text-slate-900 shadow-xs'
                            : 'text-slate-600 hover:text-slate-900'
                    "
                    @click="studioSection = 'colors'"
                >
                    1. Color Combination &amp; Theme
                </button>
                <button
                    type="button"
                    class="px-3 py-1.5 rounded-md font-semibold transition"
                    :class="
                        studioSection === 'clock'
                            ? 'bg-white text-slate-900 shadow-xs'
                            : 'text-slate-600 hover:text-slate-900'
                    "
                    @click="studioSection = 'clock'"
                >
                    2. Clock Region &amp; Timezones ({{
                        layoutForm.clock_timezone
                    }})
                </button>
                <button
                    type="button"
                    class="px-3 py-1.5 rounded-md font-semibold transition"
                    :class="
                        studioSection === 'texts'
                            ? 'bg-white text-slate-900 shadow-xs'
                            : 'text-slate-600 hover:text-slate-900'
                    "
                    @click="studioSection = 'texts'"
                >
                    3. Dashboard Texts &amp; Section Titles
                </button>
            </div>
        </CardHeader>

        <CardContent class="text-xs space-y-4">
            <!-- SECTION 1: COLOR COMBINATION STUDIO -->
            <div v-if="studioSection === 'colors'" class="space-y-4">
                <div class="flex flex-wrap items-center gap-2">
                    <span class="font-semibold text-slate-700 mr-1">
                        Quick Theme Presets:
                    </span>
                    <button
                        v-for="p in presetButtons"
                        :key="p.key"
                        type="button"
                        class="px-3 py-1.5 rounded-lg border text-xs font-medium transition"
                        :class="
                            layoutForm.dashboard_theme_preset === p.key
                                ? 'bg-slate-900 text-white border-slate-900'
                                : 'bg-white text-slate-700 border-slate-300 hover:bg-slate-50'
                        "
                        @click="applyPreset(p.key)"
                    >
                        {{ p.label }}
                    </button>
                </div>

                <div
                    class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-3"
                >
                    <div
                        v-for="cf in colorFields"
                        :key="cf.key"
                        class="rounded-lg border border-slate-200 bg-slate-50/70 p-2.5 space-y-1.5"
                    >
                        <Label class="text-[11px] text-slate-700">{{
                            cf.label
                        }}</Label>
                        <div class="flex items-center gap-2">
                            <input
                                v-model="layoutForm.colors[cf.key]"
                                type="color"
                                class="h-8 w-11 rounded border border-slate-300 bg-white cursor-pointer p-0.5"
                                @input="onCustomColorPicked"
                            />
                            <Input
                                v-model="layoutForm.colors[cf.key]"
                                maxlength="7"
                                placeholder="#7f1d1d"
                                class="h-8 font-mono text-xs bg-white uppercase"
                                @input="onCustomColorPicked"
                            />
                        </div>
                    </div>
                </div>

                <div
                    class="rounded-lg border border-slate-200 bg-slate-50 p-3 flex items-center justify-between gap-3"
                >
                    <span class="font-medium text-slate-700">
                        Chart Bar Gradient Sample:
                    </span>
                    <div
                        class="h-3 flex-1 max-w-md rounded-full"
                        :style="{
                            background: `linear-gradient(90deg, ${layoutForm.colors.chart_primary}, ${layoutForm.colors.chart_secondary})`,
                        }"
                    />
                </div>
            </div>

            <!-- SECTION 2: CLOCK REGION, TIMEZONE & WORLD CLOCKS -->
            <div v-else-if="studioSection === 'clock'" class="space-y-5">
                <div class="space-y-2">
                    <span class="font-semibold text-slate-700 block">
                        1-Click Global Clock Hubs (e.g. New York / USA, London,
                        Dubai, Dhaka, UTC):
                    </span>
                    <div class="flex flex-wrap gap-1.5">
                        <button
                            v-for="hub in quickTimezones"
                            :key="hub.tz"
                            type="button"
                            class="px-2.5 py-1 rounded-md border text-xs font-medium transition"
                            :class="
                                layoutForm.clock_timezone === hub.tz
                                    ? 'bg-slate-900 text-white border-slate-900'
                                    : 'bg-white text-slate-700 border-slate-300 hover:bg-slate-50'
                            "
                            @click="pickQuickTimezone(hub)"
                        >
                            {{ hub.label }}
                        </button>
                    </div>
                </div>

                <div class="grid grid-cols-1 md:grid-cols-4 gap-3">
                    <div>
                        <Label class="text-xs">Search Any Timezone</Label>
                        <Input
                            v-model="tzFilter"
                            placeholder="Type America/ or Europe/..."
                            class="mt-1 h-9 text-xs"
                        />
                    </div>

                    <div>
                        <Label class="text-xs">
                            Primary Clock IANA Timezone *
                        </Label>
                        <select
                            v-model="layoutForm.clock_timezone"
                            class="mt-1 h-9 w-full rounded-md border border-slate-300 px-2 bg-white font-mono text-xs"
                        >
                            <option
                                v-for="tz in filteredTimezones"
                                :key="tz"
                                :value="tz"
                            >
                                {{ tz }}
                            </option>
                        </select>
                    </div>

                    <div>
                        <Label class="text-xs">
                            Clock Region Display Label *
                        </Label>
                        <Input
                            v-model="layoutForm.clock_label"
                            placeholder="e.g. New York, USA (ET)"
                            class="mt-1 h-9 text-xs"
                        />
                    </div>

                    <div>
                        <Label class="text-xs">Time Format</Label>
                        <select
                            v-model="layoutForm.clock_format"
                            class="mt-1 h-9 w-full rounded-md border border-slate-300 px-2 bg-white text-xs"
                        >
                            <option value="12h">12-Hour (01:30:00 PM)</option>
                            <option value="24h">24-Hour (13:30:00)</option>
                        </select>
                    </div>
                </div>

                <div
                    class="flex flex-wrap items-center gap-5 rounded-lg border bg-slate-50 p-3"
                >
                    <label class="flex items-center gap-2 cursor-pointer">
                        <input
                            v-model="layoutForm.dashboard_show_live_clock"
                            type="checkbox"
                        />
                        <span
                            >Show <strong>Live Ticking Clock</strong> on Command
                            Dashboard</span
                        >
                    </label>
                    <label class="flex items-center gap-2 cursor-pointer">
                        <input
                            v-model="layoutForm.allow_clock_switcher"
                            type="checkbox"
                        />
                        <span
                            >Allow clicking
                            <strong>World Clock Pills</strong> on banner to
                            switch region view</span
                        >
                    </label>
                </div>

                <!-- Paginated Additional World Clocks CRUD -->
                <div class="border-t pt-4 space-y-3">
                    <div
                        class="flex flex-wrap items-center justify-between gap-2"
                    >
                        <div>
                            <p class="font-bold text-slate-900">
                                Additional World Clock Pills ({{
                                    worldClocks.length
                                }})
                            </p>
                            <p class="text-[11px] text-slate-500">
                                Optional secondary regions displayed underneath
                                the primary clock (e.g., show both New York, USA
                                and Dhaka, BD).
                            </p>
                        </div>
                    </div>

                    <form
                        class="grid grid-cols-1 sm:grid-cols-12 gap-2 rounded-lg border bg-slate-50 p-2.5"
                        @submit.prevent="submitAddWorldClock"
                    >
                        <Input
                            v-model="addClockForm.label"
                            placeholder="Region Label (e.g. New York HQ / London Office)"
                            class="sm:col-span-5 h-8 text-xs bg-white"
                            required
                        />
                        <select
                            v-model="addClockForm.timezone"
                            class="sm:col-span-5 h-8 rounded-md border border-slate-300 px-2 bg-white font-mono text-xs"
                        >
                            <option
                                v-for="tz in filteredTimezones"
                                :key="tz"
                                :value="tz"
                            >
                                {{ tz }}
                            </option>
                        </select>
                        <Button
                            type="submit"
                            size="sm"
                            class="sm:col-span-2 h-8"
                            :disabled="addClockForm.processing"
                        >
                            Add Region
                        </Button>
                    </form>

                    <div class="grid grid-cols-1 md:grid-cols-2 gap-2">
                        <div
                            v-for="wc in pagedWorldClocks"
                            :key="wc.code"
                            class="rounded-lg border border-slate-200 bg-slate-50/70 p-2.5 space-y-2"
                        >
                            <div
                                class="flex items-center justify-between gap-2"
                            >
                                <div class="flex items-center gap-1.5 min-w-0">
                                    <span
                                        class="font-semibold text-slate-900 truncate"
                                        >{{ wc.label }}</span
                                    >
                                    <Badge
                                        variant="outline"
                                        class="font-mono text-[10px] bg-white"
                                    >
                                        {{ wc.timezone }}
                                    </Badge>
                                    <Badge
                                        :variant="
                                            wc.is_active
                                                ? 'default'
                                                : 'secondary'
                                        "
                                        class="text-[10px]"
                                    >
                                        {{
                                            wc.is_active ? "Visible" : "Hidden"
                                        }}
                                    </Badge>
                                </div>
                                <div class="flex items-center gap-1.5 shrink-0">
                                    <button
                                        type="button"
                                        class="px-2 py-0.5 rounded border border-slate-300 bg-white text-slate-700 hover:bg-slate-100"
                                        @click="
                                            editingClockCode === wc.code
                                                ? (editingClockCode = null)
                                                : startEditClock(wc)
                                        "
                                    >
                                        {{
                                            editingClockCode === wc.code
                                                ? "Close"
                                                : "Edit"
                                        }}
                                    </button>
                                    <button
                                        type="button"
                                        class="px-2 py-0.5 rounded border border-red-200 bg-white text-red-600 hover:bg-red-50"
                                        @click="deleteClock(wc)"
                                    >
                                        Delete
                                    </button>
                                </div>
                            </div>

                            <form
                                v-if="editingClockCode === wc.code"
                                class="rounded border bg-white p-2 space-y-2"
                                @submit.prevent="submitEditClock(wc.code)"
                            >
                                <div class="grid grid-cols-1 sm:grid-cols-2 gap-2">
                                    <Input
                                        v-model="editClockForm.label"
                                        class="h-8 text-xs"
                                        required
                                    />
                                    <select
                                        v-model="editClockForm.timezone"
                                        class="h-8 rounded border border-slate-300 px-2 bg-white font-mono text-xs"
                                    >
                                        <option
                                            v-for="tz in availableTimezones"
                                            :key="tz"
                                            :value="tz"
                                        >
                                            {{ tz }}
                                        </option>
                                    </select>
                                </div>
                                <div class="flex items-center justify-between">
                                    <label class="flex items-center gap-1.5">
                                        <input
                                            v-model="editClockForm.is_active"
                                            type="checkbox"
                                        />
                                        Show Pill on Banner
                                    </label>
                                    <Button type="submit" size="sm">
                                        Save
                                    </Button>
                                </div>
                            </form>
                        </div>
                    </div>

                    <div
                        v-if="worldClocks.length > wcPageSize"
                        class="flex items-center justify-between pt-1 text-slate-600"
                    >
                        <span>
                            Page <strong>{{ wcPage }}</strong> of
                            <strong>{{ wcTotalPages }}</strong>
                        </span>
                        <div class="flex items-center gap-1.5">
                            <Button
                                size="sm"
                                variant="outline"
                                class="h-7 px-2.5 text-xs"
                                :disabled="wcPage <= 1"
                                @click="wcPage--"
                            >
                                Prev
                            </Button>
                            <Button
                                size="sm"
                                variant="outline"
                                class="h-7 px-2.5 text-xs"
                                :disabled="wcPage >= wcTotalPages"
                                @click="wcPage++"
                            >
                                Next
                            </Button>
                        </div>
                    </div>
                </div>
            </div>

            <!-- SECTION 3: ALL DASHBOARD TEXTS & SECTION HEADINGS -->
            <div v-else class="space-y-4">
                <div class="grid grid-cols-1 md:grid-cols-2 gap-3">
                    <div>
                        <Label class="text-xs">Main Banner Title *</Label>
                        <Input
                            v-model="layoutForm.dashboard_hero_title"
                            class="mt-1"
                            required
                        />
                    </div>
                    <div>
                        <Label class="text-xs">Main Banner Subtitle *</Label>
                        <Input
                            v-model="layoutForm.dashboard_hero_subtitle"
                            class="mt-1"
                            required
                        />
                    </div>

                    <div>
                        <Label class="text-xs">Greeting Mode</Label>
                        <select
                            v-model="layoutForm.texts.greeting_mode"
                            class="mt-1 h-9 w-full rounded-md border border-slate-300 px-2 bg-white"
                        >
                            <option value="auto">
                                Automatic (Good morning/afternoon/evening in
                                Clock Timezone)
                            </option>
                            <option value="custom">Custom Greeting Text</option>
                            <option value="none">Hide Greeting</option>
                        </select>
                    </div>

                    <div>
                        <Label class="text-xs">
                            Custom Greeting Prefix (when mode = Custom)
                        </Label>
                        <Input
                            v-model="layoutForm.texts.custom_greeting"
                            placeholder="e.g. Welcome to Noor Staffing HQ"
                            class="mt-1"
                            :disabled="
                                layoutForm.texts.greeting_mode !== 'custom'
                            "
                        />
                    </div>

                    <div>
                        <Label class="text-xs">Global Scope Badge Text</Label>
                        <Input
                            v-model="layoutForm.texts.scope_badge_global"
                            class="mt-1"
                        />
                    </div>

                    <div>
                        <Label class="text-xs">Entity Scope Badge Text</Label>
                        <Input
                            v-model="layoutForm.texts.scope_badge_entity"
                            class="mt-1"
                        />
                    </div>

                    <div>
                        <Label class="text-xs">Scope Filter Caption</Label>
                        <Input
                            v-model="layoutForm.texts.filter_label"
                            class="mt-1"
                        />
                    </div>

                    <div>
                        <Label class="text-xs">
                            "All Entities" Filter Pill Label
                        </Label>
                        <Input
                            v-model="layoutForm.texts.all_entities_label"
                            class="mt-1"
                        />
                    </div>

                    <div>
                        <Label class="text-xs">
                            Distribution &amp; Velocity Card Title
                        </Label>
                        <Input
                            v-model="layoutForm.texts.charts_title"
                            class="mt-1"
                        />
                    </div>

                    <div>
                        <Label class="text-xs">
                            Distribution &amp; Velocity Subtitle
                        </Label>
                        <Input
                            v-model="layoutForm.texts.charts_subtitle"
                            class="mt-1"
                        />
                    </div>

                    <div>
                        <Label class="text-xs">
                            Status Donut &amp; Action Center Title
                        </Label>
                        <Input
                            v-model="layoutForm.texts.donut_title"
                            class="mt-1"
                        />
                    </div>

                    <div>
                        <Label class="text-xs">
                            Status Donut &amp; Action Center Subtitle
                        </Label>
                        <Input
                            v-model="layoutForm.texts.donut_subtitle"
                            class="mt-1"
                        />
                    </div>

                    <div>
                        <Label class="text-xs">Recent Hires Card Title</Label>
                        <Input
                            v-model="layoutForm.texts.recent_hires_title"
                            class="mt-1"
                        />
                    </div>

                    <div>
                        <Label class="text-xs">
                            Legal Entities &amp; Bulletins Card Title
                        </Label>
                        <Input
                            v-model="layoutForm.texts.entities_card_title"
                            class="mt-1"
                        />
                    </div>
                </div>
            </div>
        </CardContent>
    </Card>
</template>
