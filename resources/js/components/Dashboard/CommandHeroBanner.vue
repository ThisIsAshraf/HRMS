<script setup lang="ts">
import { computed, onBeforeUnmount, onMounted, ref } from "vue";
import { Link, usePage } from "@inertiajs/vue3";
import { Building2, Clock, Layers, Settings, ShieldCheck } from "@lucide/vue";

export interface QuickActionItem {
    code: string;
    label: string;
    description: string;
    href: string;
    accent: string;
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
        theme_preset: "maroon" | "slate" | "emerald" | "ocean" | string;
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

const greetingText = computed(() => {
    const hr = nowTick.value.getHours();
    const salutation =
        hr < 12 ? "Good morning" : hr < 18 ? "Good afternoon" : "Good evening";
    const firstName = String(authUser.value?.name || "Administrator").split(
        " ",
    )[0];
    return `${salutation}, ${firstName}`;
});

const liveClockFormatted = computed(() =>
    nowTick.value.toLocaleTimeString([], {
        hour: "2-digit",
        minute: "2-digit",
        second: "2-digit",
    }),
);

const liveDateFormatted = computed(() =>
    nowTick.value.toLocaleDateString([], {
        weekday: "short",
        month: "short",
        day: "numeric",
        year: "numeric",
    }),
);

const bannerGradientClass = computed(() => {
    switch (props.config.theme_preset) {
        case "slate":
            return "from-slate-900 via-slate-800 to-slate-950";
        case "emerald":
            return "from-emerald-950 via-emerald-900 to-slate-900";
        case "ocean":
            return "from-sky-950 via-blue-900 to-slate-900";
        default:
            return "from-[#650d1b] via-[#7f1d1d] to-slate-900";
    }
});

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
        <!-- Executive Command Hero Banner -->
        <div
            v-if="config.widgets.show_hero_banner !== false"
            class="relative overflow-hidden rounded-2xl border border-slate-800/20 bg-gradient-to-r text-white shadow-lg"
            :class="bannerGradientClass"
        >
            <div
                class="pointer-events-none absolute -right-16 -top-16 h-56 w-56 rounded-full bg-white/5 blur-2xl"
            />
            <div
                class="pointer-events-none absolute right-24 bottom-0 h-32 w-32 rounded-full bg-amber-400/10 blur-xl"
            />

            <div class="relative p-5 sm:p-6 space-y-5">
                <div
                    class="flex flex-col lg:flex-row lg:items-start lg:justify-between gap-4"
                >
                    <div class="space-y-1.5 max-w-3xl">
                        <div class="flex flex-wrap items-center gap-2 text-xs">
                            <span
                                class="inline-flex items-center gap-1.5 rounded-full bg-white/15 px-2.5 py-0.5 font-mono text-[11px] font-semibold backdrop-blur-sm"
                            >
                                <Layers class="w-3.5 h-3.5 text-amber-300" />
                                {{ config.dashboard_ref }}
                            </span>
                            <span
                                class="inline-flex items-center gap-1 rounded-full bg-emerald-400/20 border border-emerald-300/30 px-2.5 py-0.5 text-[11px] font-medium text-emerald-100"
                            >
                                <ShieldCheck class="w-3.5 h-3.5" />
                                {{
                                    authUser?.has_global_scope
                                        ? "Global Multi-Country Scope"
                                        : "Entity-Isolated Scope"
                                }}
                            </span>
                            <span class="text-white/75 text-xs">
                                · {{ greetingText }}
                            </span>
                        </div>

                        <h1
                            class="text-2xl sm:text-3xl font-bold tracking-tight text-white"
                        >
                            {{ config.hero_title }}
                        </h1>
                        <p class="text-xs sm:text-sm text-white/80">
                            {{ config.hero_subtitle }}
                        </p>
                    </div>

                    <div class="flex flex-wrap items-center gap-2.5 shrink-0">
                        <div
                            v-if="config.show_live_clock"
                            class="rounded-xl bg-black/25 border border-white/15 px-3.5 py-2 text-right backdrop-blur-sm"
                        >
                            <div
                                class="flex items-center justify-end gap-1.5 font-mono text-sm font-bold text-white"
                            >
                                <Clock class="w-3.5 h-3.5 text-amber-300" />
                                {{ liveClockFormatted }}
                            </div>
                            <p class="text-[11px] text-white/70">
                                {{ liveDateFormatted }}
                            </p>
                        </div>

                        <Link
                            v-if="canManageSettings"
                            href="/administration/settings?tab=command-dashboard"
                            class="inline-flex items-center gap-1.5 rounded-xl bg-white/15 hover:bg-white/25 border border-white/25 px-3.5 py-2.5 text-xs font-semibold text-white transition"
                        >
                            <Settings class="w-3.5 h-3.5" />
                            Customize Dashboard
                        </Link>
                    </div>
                </div>

                <!-- Interactive Entity Scope Switcher Pills -->
                <div
                    v-if="
                        config.show_entity_filter && legalEntities.length > 0
                    "
                    class="pt-3 border-t border-white/15 flex flex-wrap items-center gap-2"
                >
                    <span
                        class="inline-flex items-center gap-1 text-[11px] font-semibold uppercase tracking-wider text-white/70 mr-1"
                    >
                        <Building2 class="w-3.5 h-3.5" />
                        Interactive Scope Filter:
                    </span>

                    <button
                        type="button"
                        class="px-3 py-1.5 rounded-lg text-xs font-semibold transition flex items-center gap-1.5"
                        :class="
                            selectedEntityId === null
                                ? 'bg-white text-slate-900 shadow-sm'
                                : 'bg-white/10 text-white/85 hover:bg-white/20'
                        "
                        @click="emit('selectEntity', null)"
                    >
                        <span>All Authorized Entities</span>
                        <span
                            class="rounded-full px-1.5 py-0.2 text-[10px] font-mono"
                            :class="
                                selectedEntityId === null
                                    ? 'bg-slate-900 text-white'
                                    : 'bg-black/25 text-white'
                            "
                        >
                            {{ totalEmployees }}
                        </span>
                    </button>

                    <button
                        v-for="le in legalEntities"
                        :key="le.id"
                        type="button"
                        class="px-3 py-1.5 rounded-lg text-xs font-medium transition flex items-center gap-1.5"
                        :class="
                            selectedEntityId === le.id
                                ? 'bg-white text-slate-900 font-semibold shadow-sm'
                                : 'bg-white/10 text-white/85 hover:bg-white/20'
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
                            :class="
                                selectedEntityId === le.id
                                    ? 'bg-slate-900 text-white'
                                    : 'bg-black/25 text-white'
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
