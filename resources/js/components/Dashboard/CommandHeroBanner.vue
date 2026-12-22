<script setup lang="ts">
import { computed, onBeforeUnmount, onMounted, ref, watch } from "vue";
import { Link, usePage } from "@inertiajs/vue3";
import {
    Building2,
    Clock,
    Globe,
    Layers,
    Settings,
    ShieldCheck,
} from "@lucide/vue";

export interface QuickActionItem {
    code: string;
    label: string;
    description: string;
    href: string;
    accent: string;
    is_active: boolean;
}

export interface WorldClockItem {
    code: string;
    label: string;
    timezone: string;
    is_active: boolean;
}

export interface HeroEntityItem {
    id: number;
    uuid: string;
    code: string;
    legal_name: string;
    country_name: string;
    country_iso2: string;
    currency_code: string;
    employees_count?: number;
}

const props = defineProps<{
    config: {
        org_prefix: string;
        dashboard_ref: string;
        hero_title: string;
        hero_subtitle: string;
        theme_preset: string;
        colors?: {
            hero_start: string;
            hero_via: string;
            hero_end: string;
            hero_text: string;
            hero_accent: string;
            chart_primary: string;
            chart_secondary: string;
        };
        texts?: {
            greeting_mode?: string;
            custom_greeting?: string;
            scope_badge_global?: string;
            scope_badge_entity?: string;
            filter_label?: string;
            all_entities_label?: string;
        };
        clock?: {
            timezone: string;
            label: string;
            format: "12h" | "24h" | string;
            allow_switcher: boolean;
        };
        active_world_clocks?: WorldClockItem[];
        show_live_clock: boolean;
        show_entity_filter: boolean;
        widgets: Record<string, boolean>;
        active_quick_actions: QuickActionItem[];
    };
    legalEntities: HeroEntityItem[];
    selectedEntityId: number | null;
    totalEmployees: number;
    pendingApprovalsTotal: number;
}>();

const emit = defineEmits<{
    (e: "selectEntity", entityId: number | null): void;
}>();

const page = usePage();
const authUser = computed(() => (page.props as any)?.auth?.user ?? null);

const canManageSettings = computed(() => {
    const u = authUser.value;
    if (!u) return false;
    const roles: string[] = Array.isArray(u.roles) ? u.roles : [];
    const perms: string[] = Array.isArray(u.permissions) ? u.permissions : [];
    return (
        roles.includes("global_super_admin") ||
        roles.includes("global_hr_admin") ||
        perms.includes("audit.view")
    );
});

const nowTick = ref(new Date());
let timerId: ReturnType<typeof setInterval> | null = null;

onMounted(() => {
    timerId = setInterval(() => {
        nowTick.value = new Date();
    }, 1000);
});

onBeforeUnmount(() => {
    if (timerId) clearInterval(timerId);
});

// Active Timezone Selection (defaults to Admin-configured primary clock timezone)
const configuredPrimaryTz = computed(
    () => props.config.clock?.timezone || "America/New_York",
);
const configuredPrimaryLabel = computed(
    () =>
        props.config.clock?.label ||
        configuredPrimaryTz.value.split("/").pop()?.replace(/_/g, " ") ||
        "UTC",
);

const activeClockTz = ref<string>(configuredPrimaryTz.value);
const activeClockLabel = ref<string>(configuredPrimaryLabel.value);

watch(
    () => [configuredPrimaryTz.value, configuredPrimaryLabel.value],
    ([newTz, newLbl]) => {
        activeClockTz.value = String(newTz);
        activeClockLabel.value = String(newLbl);
    },
);

const selectableClocks = computed(() => {
    const list: Array<{ code: string; label: string; timezone: string }> = [
        {
            code: "__primary__",
            label: configuredPrimaryLabel.value,
            timezone: configuredPrimaryTz.value,
        },
    ];
    for (const wc of props.config.active_world_clocks ?? []) {
        if (
            !list.some(
                (x) => x.timezone === wc.timezone && x.label === wc.label,
            )
        ) {
            list.push({
                code: wc.code,
                label: wc.label,
                timezone: wc.timezone,
            });
        }
    }
    return list;
});

const switchClockRegion = (item: { label: string; timezone: string }): void => {
    if (props.config.clock?.allow_switcher === false) return;
    activeClockTz.value = item.timezone;
    activeClockLabel.value = item.label;
};

const formatZoneSnapshot = (
    date: Date,
    tz: string,
    use24h: boolean,
): { time: string; dateStr: string; offset: string; hour24: number } => {
    const safeTz = (() => {
        try {
            Intl.DateTimeFormat("en-US", { timeZone: tz });
            return tz;
        } catch {
            return "UTC";
        }
    })();

    const timeStr = new Intl.DateTimeFormat("en-US", {
        timeZone: safeTz,
        hour: "2-digit",
        minute: "2-digit",
        second: "2-digit",
        hour12: !use24h,
    }).format(date);

    const dateStr = new Intl.DateTimeFormat("en-US", {
        timeZone: safeTz,
        weekday: "short",
        month: "short",
        day: "numeric",
        year: "numeric",
    }).format(date);

    let offset = safeTz === "UTC" ? "UTC" : "";
    try {
        const parts = new Intl.DateTimeFormat("en-US", {
            timeZone: safeTz,
            timeZoneName: "shortOffset",
        }).formatToParts(date);
        const rawOffset =
            parts.find((p) => p.type === "timeZoneName")?.value || "";
        offset = rawOffset === "GMT" ? "GMT+0" : rawOffset;
    } catch {
        offset = safeTz;
    }

    const hrParts = new Intl.DateTimeFormat("en-US", {
        timeZone: safeTz,
        hour: "numeric",
        hourCycle: "h23",
    }).formatToParts(date);
    const hour24 = Number(
        hrParts.find((p) => p.type === "hour")?.value ?? date.getUTCHours(),
    );

    return { time: timeStr, dateStr, offset, hour24 };
};

const is24Hour = computed(() => props.config.clock?.format === "24h");

const primaryClockSnapshot = computed(() =>
    formatZoneSnapshot(nowTick.value, activeClockTz.value, is24Hour.value),
);

const miniWorldClockSnapshots = computed(() =>
    selectableClocks.value.map((c) => {
        const snap = formatZoneSnapshot(
            nowTick.value,
            c.timezone,
            is24Hour.value,
        );
        const shortTime = new Intl.DateTimeFormat("en-US", {
            timeZone: (() => {
                try {
                    Intl.DateTimeFormat("en-US", { timeZone: c.timezone });
                    return c.timezone;
                } catch {
                    return "UTC";
                }
            })(),
            hour: "2-digit",
            minute: "2-digit",
            hour12: !is24Hour.value,
        }).format(nowTick.value);

        return {
            ...c,
            shortTime,
            offset: snap.offset,
            isSelected:
                c.timezone === activeClockTz.value &&
                c.label === activeClockLabel.value,
        };
    }),
);

const greetingText = computed(() => {
    const mode = props.config.texts?.greeting_mode ?? "auto";
    if (mode === "none") return "";
    const firstName = String(authUser.value?.name || "Administrator").split(
        " ",
    )[0];
    if (mode === "custom") {
        const custom = String(
            props.config.texts?.custom_greeting || "Welcome back",
        ).trim();
        return `${custom}, ${firstName}`;
    }
    const hr = primaryClockSnapshot.value.hour24;
    const salutation =
        hr < 12 ? "Good morning" : hr < 18 ? "Good afternoon" : "Good evening";
    return `${salutation}, ${firstName}`;
});

// Resolved Custom Color Palette & Contrast Detection
const palette = computed(() => ({
    hero_start: props.config.colors?.hero_start || "#650d1b",
    hero_via: props.config.colors?.hero_via || "#7f1d1d",
    hero_end: props.config.colors?.hero_end || "#0f172a",
    hero_text: props.config.colors?.hero_text || "#ffffff",
    hero_accent: props.config.colors?.hero_accent || "#fbbf24",
}));

const isLightText = computed(() => {
    const hex = palette.value.hero_text.replace("#", "");
    if (hex.length !== 6) return true;
    const r = parseInt(hex.slice(0, 2), 16) / 255;
    const g = parseInt(hex.slice(2, 4), 16) / 255;
    const b = parseInt(hex.slice(4, 6), 16) / 255;
    return 0.2126 * r + 0.7152 * g + 0.0722 * b > 0.55;
});

const heroBannerStyle = computed(() => ({
    background: `linear-gradient(135deg, ${palette.value.hero_start} 0%, ${palette.value.hero_via} 52%, ${palette.value.hero_end} 100%)`,
    color: palette.value.hero_text,
}));

const glassSurfaceStyle = computed(() => ({
    backgroundColor: isLightText.value
        ? "rgba(255, 255, 255, 0.13)"
        : "rgba(15, 23, 42, 0.08)",
    borderColor: isLightText.value
        ? "rgba(255, 255, 255, 0.22)"
        : "rgba(15, 23, 42, 0.18)",
    color: palette.value.hero_text,
}));

const clockCardStyle = computed(() => ({
    backgroundColor: isLightText.value
        ? "rgba(0, 0, 0, 0.26)"
        : "rgba(255, 255, 255, 0.65)",
    borderColor: isLightText.value
        ? "rgba(255, 255, 255, 0.2)"
        : "rgba(15, 23, 42, 0.18)",
    color: palette.value.hero_text,
}));

const quickAccentClasses = (accent: string): string => {
    switch (accent) {
        case "emerald":
            return "border-emerald-200/80 hover:border-emerald-400 bg-white text-slate-900";
        case "blue":
            return "border-sky-200/80 hover:border-sky-400 bg-white text-slate-900";
        case "amber":
            return "border-amber-200/80 hover:border-amber-400 bg-white text-slate-900";
        case "rose":
            return "border-rose-200/80 hover:border-rose-400 bg-white text-slate-900";
        case "violet":
            return "border-violet-200/80 hover:border-violet-400 bg-white text-slate-900";
        default:
            return "border-slate-200 hover:border-slate-400 bg-white text-slate-900";
    }
};

const quickDotClasses = (accent: string): string => {
    switch (accent) {
        case "emerald":
            return "bg-emerald-500";
        case "blue":
            return "bg-sky-500";
        case "amber":
            return "bg-amber-500";
        case "rose":
            return "bg-rose-500";
        case "violet":
            return "bg-violet-500";
        default:
            return "bg-slate-600";
    }
};
</script>

<template>
    <div class="space-y-4">
        <!-- Executive Command Hero Banner (Custom Gradient, Text & Multi-Timezone Clock) -->
        <div
            v-if="config.widgets.show_hero_banner !== false"
            class="relative overflow-hidden rounded-2xl border border-slate-800/15 shadow-lg transition-colors"
            :style="heroBannerStyle"
        >
            <div
                class="pointer-events-none absolute -right-16 -top-16 h-56 w-56 rounded-full opacity-15 blur-2xl"
                :style="{ backgroundColor: palette.hero_accent }"
            />

            <div class="relative p-5 sm:p-6 space-y-5">
                <div
                    class="flex flex-col lg:flex-row lg:items-start lg:justify-between gap-4"
                >
                    <div class="space-y-1.5 max-w-3xl">
                        <div class="flex flex-wrap items-center gap-2 text-xs">
                            <span
                                class="inline-flex items-center gap-1.5 rounded-full border px-2.5 py-0.5 font-mono text-[11px] font-semibold backdrop-blur-sm"
                                :style="glassSurfaceStyle"
                            >
                                <Layers
                                    class="w-3.5 h-3.5"
                                    :style="{ color: palette.hero_accent }"
                                />
                                {{ config.dashboard_ref }}
                            </span>
                            <span
                                class="inline-flex items-center gap-1 rounded-full border px-2.5 py-0.5 text-[11px] font-medium backdrop-blur-sm"
                                :style="glassSurfaceStyle"
                            >
                                <ShieldCheck
                                    class="w-3.5 h-3.5"
                                    :style="{ color: palette.hero_accent }"
                                />
                                {{
                                    authUser?.has_global_scope
                                        ? config.texts?.scope_badge_global ||
                                          "Global Multi-Country Scope"
                                        : config.texts?.scope_badge_entity ||
                                          "Entity-Isolated Scope"
                                }}
                            </span>
                            <span
                                v-if="greetingText"
                                class="opacity-85 text-xs font-medium"
                            >
                                · {{ greetingText }}
                            </span>
                        </div>

                        <h1 class="text-2xl sm:text-3xl font-bold tracking-tight">
                            {{ config.hero_title }}
                        </h1>
                        <p class="text-xs sm:text-sm opacity-85">
                            {{ config.hero_subtitle }}
                        </p>
                    </div>

                    <!-- Right: Multi-Timezone Clock Widget + Customize Link -->
                    <div
                        class="flex flex-col sm:items-end gap-2 shrink-0"
                    >
                        <div class="flex flex-wrap items-center gap-2.5">
                            <div
                                v-if="config.show_live_clock"
                                class="rounded-xl border px-3.5 py-2 text-right backdrop-blur-sm min-w-[185px]"
                                :style="clockCardStyle"
                            >
                                <div
                                    class="flex items-center justify-end gap-1.5 text-[10px] font-semibold uppercase tracking-wide opacity-85"
                                >
                                    <Globe
                                        class="w-3 h-3"
                                        :style="{ color: palette.hero_accent }"
                                    />
                                    <span>{{ activeClockLabel }}</span>
                                    <span
                                        class="font-mono rounded px-1 py-0.2 text-[9px]"
                                        :style="glassSurfaceStyle"
                                    >
                                        {{ primaryClockSnapshot.offset }}
                                    </span>
                                </div>
                                <div
                                    class="flex items-center justify-end gap-1.5 font-mono text-base font-bold mt-0.5"
                                >
                                    <Clock
                                        class="w-3.5 h-3.5"
                                        :style="{ color: palette.hero_accent }"
                                    />
                                    {{ primaryClockSnapshot.time }}
                                </div>
                                <p class="text-[11px] opacity-75">
                                    {{ primaryClockSnapshot.dateStr }} ·
                                    <span class="font-mono text-[10px]">{{
                                        activeClockTz
                                    }}</span>
                                </p>
                            </div>

                            <Link
                                v-if="canManageSettings"
                                href="/administration/settings?tab=command-dashboard"
                                class="inline-flex items-center gap-1.5 rounded-xl border px-3.5 py-2.5 text-xs font-semibold transition hover:opacity-90"
                                :style="glassSurfaceStyle"
                            >
                                <Settings class="w-3.5 h-3.5" />
                                Customize Dashboard
                            </Link>
                        </div>

                        <!-- World Clock Region Pills (Click to Switch Timezone on the Fly) -->
                        <div
                            v-if="
                                config.show_live_clock &&
                                miniWorldClockSnapshots.length > 1
                            "
                            class="flex flex-wrap items-center justify-end gap-1.5"
                        >
                            <button
                                v-for="wc in miniWorldClockSnapshots"
                                :key="wc.code"
                                type="button"
                                class="px-2 py-0.5 rounded-md border text-[10px] font-medium transition flex items-center gap-1"
                                :class="
                                    config.clock?.allow_switcher !== false
                                        ? 'cursor-pointer'
                                        : 'cursor-default'
                                "
                                :style="
                                    wc.isSelected
                                        ? {
                                              backgroundColor:
                                                  palette.hero_accent,
                                              borderColor: palette.hero_accent,
                                              color: '#0f172a',
                                              fontWeight: '700',
                                          }
                                        : glassSurfaceStyle
                                "
                                :title="`Switch clock display to ${wc.label} (${wc.timezone})`"
                                @click="switchClockRegion(wc)"
                            >
                                <span>{{ wc.label }}:</span>
                                <span class="font-mono">{{
                                    wc.shortTime
                                }}</span>
                                <span class="opacity-75 font-mono"
                                    >({{ wc.offset }})</span
                                >
                            </button>
                        </div>
                    </div>
                </div>

                <!-- Interactive Entity Scope Switcher Pills -->
                <div
                    v-if="
                        config.show_entity_filter && legalEntities.length > 0
                    "
                    class="pt-3 border-t flex flex-wrap items-center gap-2"
                    :style="{
                        borderColor: isLightText
                            ? 'rgba(255,255,255,0.16)'
                            : 'rgba(15,23,42,0.15)',
                    }"
                >
                    <span
                        class="inline-flex items-center gap-1 text-[11px] font-semibold uppercase tracking-wider opacity-75 mr-1"
                    >
                        <Building2 class="w-3.5 h-3.5" />
                        {{
                            config.texts?.filter_label ||
                            "Interactive Scope Filter:"
                        }}
                    </span>

                    <button
                        type="button"
                        class="px-3 py-1.5 rounded-lg text-xs font-semibold transition flex items-center gap-1.5 border"
                        :style="
                            selectedEntityId === null
                                ? {
                                      backgroundColor: palette.hero_text,
                                      borderColor: palette.hero_text,
                                      color: palette.hero_start,
                                  }
                                : glassSurfaceStyle
                        "
                        @click="emit('selectEntity', null)"
                    >
                        <span>{{
                            config.texts?.all_entities_label ||
                            "All Authorized Entities"
                        }}</span>
                        <span
                            class="rounded-full px-1.5 py-0.2 text-[10px] font-mono"
                            :style="
                                selectedEntityId === null
                                    ? {
                                          backgroundColor: palette.hero_start,
                                          color: '#ffffff',
                                      }
                                    : {
                                          backgroundColor: 'rgba(0,0,0,0.28)',
                                          color: '#ffffff',
                                      }
                            "
                        >
                            {{ totalEmployees }}
                        </span>
                    </button>

                    <button
                        v-for="le in legalEntities"
                        :key="le.id"
                        type="button"
                        class="px-3 py-1.5 rounded-lg text-xs font-medium transition flex items-center gap-1.5 border"
                        :style="
                            selectedEntityId === le.id
                                ? {
                                      backgroundColor: palette.hero_text,
                                      borderColor: palette.hero_text,
                                      color: palette.hero_start,
                                      fontWeight: '700',
                                  }
                                : glassSurfaceStyle
                        "
                        @click="
                            emit(
                                'selectEntity',
                                selectedEntityId === le.id ? null : le.id,
                            )
                        "
                    >
                        <span class="font-mono text-[11px]">{{ le.code }}</span>
                        <span class="opacity-75">·</span>
                        <span>{{ le.country_name }}</span>
                        <span
                            class="rounded-full px-1.5 py-0.2 text-[10px] font-mono"
                            :style="
                                selectedEntityId === le.id
                                    ? {
                                          backgroundColor: palette.hero_start,
                                          color: '#ffffff',
                                      }
                                    : {
                                          backgroundColor: 'rgba(0,0,0,0.28)',
                                          color: '#ffffff',
                                      }
                            "
                        >
                            {{ le.employees_count ?? 0 }}
                        </span>
                    </button>
                </div>
            </div>
        </div>

        <!-- Admin-Configurable Quick-Action Launchpad -->
        <div
            v-if="
                config.widgets.show_quick_actions !== false &&
                config.active_quick_actions.length > 0
            "
            class="grid grid-cols-2 sm:grid-cols-3 lg:grid-cols-6 gap-2.5"
        >
            <Link
                v-for="qa in config.active_quick_actions"
                :key="qa.code"
                :href="qa.href"
                class="group rounded-xl border p-3 shadow-xs hover:shadow-md hover:-translate-y-0.5 transition-all flex flex-col justify-between gap-1"
                :class="quickAccentClasses(qa.accent)"
            >
                <div class="flex items-center justify-between gap-1.5">
                    <span class="inline-flex items-center gap-1.5">
                        <span
                            class="w-2 h-2 rounded-full shrink-0"
                            :class="quickDotClasses(qa.accent)"
                        />
                        <span
                            class="text-xs font-bold group-hover:underline leading-tight"
                        >
                            {{ qa.label }}
                        </span>
                    </span>
                    <span
                        v-if="
                            qa.href === '/approvals' &&
                            pendingApprovalsTotal > 0
                        "
                        class="rounded-full bg-amber-600 text-white font-mono text-[10px] font-bold px-1.5 py-0.5"
                    >
                        {{ pendingApprovalsTotal }}
                    </span>
                </div>
                <p
                    v-if="qa.description"
                    class="text-[11px] text-slate-500 line-clamp-1"
                >
                    {{ qa.description }}
                </p>
            </Link>
        </div>
    </div>
</template>
