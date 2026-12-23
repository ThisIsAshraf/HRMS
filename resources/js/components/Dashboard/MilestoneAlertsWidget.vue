<script setup lang="ts">
import { computed, ref, watch } from "vue";
import { Link, router, usePage } from "@inertiajs/vue3";
import {
    Award,
    Bell,
    Cake,
    CalendarCheck,
    Clock,
    FileWarning,
    Search,
    Settings,
} from "@lucide/vue";
import { useDateTimeFormat } from "@/composables/useDateTimeFormat";
import MilestoneAlertsPopupModal from "@/components/Dashboard/MilestoneAlertsPopupModal.vue";
import { Button } from "@/components/ui/button";
import { Input } from "@/components/ui/input";
import { Badge } from "@/components/ui/badge";
import {
    Card,
    CardContent,
    CardDescription,
    CardHeader,
    CardTitle,
} from "@/components/ui/card";

export interface MilestoneAlertItem {
    id_key: string;
    category: "anniversary" | "birthday" | "probation" | "contract";
    category_label: string;
    employment_uuid: string;
    employee_number: string;
    employee_name: string;
    legal_entity: string;
    country: string;
    department: string;
    job_title: string;
    event_date: string;
    event_date_formatted: string;
    days_until: number;
    milestone_detail: string;
}

const props = defineProps<{
    milestoneAlerts: {
        popup_enabled: boolean;
        dismissed_today: boolean;
        lead_days: number;
        counts: {
            anniversary: number;
            birthday: number;
            probation: number;
            contract: number;
            total: number;
        };
        items: MilestoneAlertItem[];
        widget_config?: {
            org_prefix?: string;
            ref_pattern?: string;
            title?: string;
            subtitle?: string;
            default_view?: "cards" | "timeline" | "table" | string;
            show_today_spotlight?: boolean;
            per_page?: number;
        };
    };
}>();

const page = usePage();
const { formatDate } = useDateTimeFormat();

const canManageSettings = computed(() => {
    const u = (page.props as any)?.auth?.user;
    if (!u) return false;
    const roles: string[] = Array.isArray(u.roles) ? u.roles : [];
    const perms: string[] = Array.isArray(u.permissions) ? u.permissions : [];
    return (
        roles.includes("global_super_admin") ||
        perms.includes("settings.manage")
    );
});

const widgetCfg = computed(() => ({
    title:
        props.milestoneAlerts.widget_config?.title ||
        "Upcoming Anniversaries, Birthdays & HR Alerts",
    subtitle:
        props.milestoneAlerts.widget_config?.subtitle ||
        "Automated celebrations, work milestones & compliance alerts across your authorized scope.",
    default_view:
        props.milestoneAlerts.widget_config?.default_view === "timeline" ||
        props.milestoneAlerts.widget_config?.default_view === "table"
            ? props.milestoneAlerts.widget_config.default_view
            : "cards",
    show_today_spotlight:
        props.milestoneAlerts.widget_config?.show_today_spotlight !== false,
    per_page: Number(props.milestoneAlerts.widget_config?.per_page || 0),
}));

const configuredPerPage = computed(() => {
    if (widgetCfg.value.per_page >= 3) return widgetCfg.value.per_page;
    const shared = Number(
        (page.props as Record<string, any>)?.siteSettings?.pagination_per_page ||
            0,
    );
    return shared > 0 ? shared : 9;
});

const popupOpen = ref<boolean>(
    Boolean(
        props.milestoneAlerts.popup_enabled &&
            !props.milestoneAlerts.dismissed_today &&
            (props.milestoneAlerts.items?.length ?? 0) > 0,
    ),
);

const viewMode = ref<"cards" | "timeline" | "table">(
    widgetCfg.value.default_view as "cards" | "timeline" | "table",
);
const categoryTab = ref<"all" | "anniversary" | "birthday" | "probation" | "contract">("all");
const urgencyFilter = ref<"all" | "today" | "3d" | "7d">("all");
const search = ref("");
const currentPage = ref(1);
const pageSize = ref<number>(configuredPerPage.value);

watch(configuredPerPage, (val) => {
    if (val > 0) pageSize.value = val;
});

watch(
    () => props.milestoneAlerts.items?.length,
    () => {
        if (currentPage.value > totalPages.value) {
            currentPage.value = 1;
        }
    },
);

const dismissForToday = (): void => {
    popupOpen.value = false;
    router.post(
        "/dashboard/milestone-alerts/dismiss",
        {},
        { preserveScroll: true, preserveState: true },
    );
};

const todaySpotlightItems = computed(() =>
    (props.milestoneAlerts.items ?? []).filter((item) => item.days_until <= 0),
);

const filteredItems = computed(() => {
    const q = search.value.trim().toLowerCase();
    return (props.milestoneAlerts.items ?? []).filter((item) => {
        if (categoryTab.value !== "all" && item.category !== categoryTab.value) {
            return false;
        }
        if (urgencyFilter.value === "today" && item.days_until > 0) return false;
        if (urgencyFilter.value === "3d" && item.days_until > 3) return false;
        if (urgencyFilter.value === "7d" && item.days_until > 7) return false;
        if (!q) return true;
        return `${item.employee_name} ${item.employee_number} ${item.category_label} ${item.milestone_detail} ${item.department} ${item.job_title} ${item.legal_entity} ${item.country}`
            .toLowerCase()
            .includes(q);
    });
});

const totalPages = computed(() =>
    Math.max(1, Math.ceil(filteredItems.value.length / pageSize.value)),
);
const pagedItems = computed(() => {
    const safe = Math.min(Math.max(1, currentPage.value), totalPages.value);
    const start = (safe - 1) * pageSize.value;
    return filteredItems.value.slice(start, start + pageSize.value);
});
const rangeStart = computed(() =>
    filteredItems.value.length === 0
        ? 0
        : (currentPage.value - 1) * pageSize.value + 1,
);
const rangeEnd = computed(() =>
    Math.min(filteredItems.value.length, currentPage.value * pageSize.value),
);

// Grouped Date Buckets for Timeline View (operates on pagedItems so pagination stays exact)
const timelineGroups = computed(() => {
    const map = new Map<
        string,
        { dateKey: string; daysUntil: number; items: MilestoneAlertItem[] }
    >();
    for (const item of pagedItems.value) {
        const key = item.event_date || "upcoming";
        let bucket = map.get(key);
        if (!bucket) {
            bucket = {
                dateKey: key,
                daysUntil: item.days_until,
                items: [],
            };
            map.set(key, bucket);
        }
        bucket.items.push(item);
    }
    return Array.from(map.values());
});

const initialsFor = (name: string): string => {
    const parts = String(name || "")
        .trim()
        .split(/\s+/)
        .filter(Boolean);
    if (parts.length === 0) return "E";
    if (parts.length === 1) return parts[0].slice(0, 2).toUpperCase();
    return (parts[0][0] + parts[parts.length - 1][0]).toUpperCase();
};

const whenBadgeLabel = (days: number): string => {
    if (days === 0) return "Today";
    if (days < 0) return `${Math.abs(days)}d overdue`;
    return `In ${days}d`;
};

const categoryTheme = (cat: MilestoneAlertItem["category"]) => {
    switch (cat) {
        case "anniversary":
            return {
                stripe: "border-l-emerald-500",
                avatar: "bg-emerald-600 text-white",
                pill: "bg-emerald-50 text-emerald-800 border-emerald-200",
                iconColor: "text-emerald-600",
            };
        case "birthday":
            return {
                stripe: "border-l-sky-500",
                avatar: "bg-sky-600 text-white",
                pill: "bg-sky-50 text-sky-800 border-sky-200",
                iconColor: "text-sky-600",
            };
        case "probation":
            return {
                stripe: "border-l-amber-500",
                avatar: "bg-amber-600 text-white",
                pill: "bg-amber-50 text-amber-800 border-amber-200",
                iconColor: "text-amber-600",
            };
        default:
            return {
                stripe: "border-l-rose-600",
                avatar: "bg-rose-600 text-white",
                pill: "bg-rose-50 text-rose-800 border-rose-200",
                iconColor: "text-rose-600",
            };
    }
};

const selectCategory = (
    cat: "all" | "anniversary" | "birthday" | "probation" | "contract",
): void => {
    categoryTab.value = categoryTab.value === cat && cat !== "all" ? "all" : cat;
    currentPage.value = 1;
};

const resetFilters = (): void => {
    categoryTab.value = "all";
    urgencyFilter.value = "all";
    search.value = "";
    currentPage.value = 1;
};
</script>

<template>
    <div class="space-y-4">
        <!-- Modular Paginated Notification Popup -->
        <MilestoneAlertsPopupModal
            :open="popupOpen"
            :lead-days="milestoneAlerts.lead_days"
            :counts="milestoneAlerts.counts"
            :items="milestoneAlerts.items"
            :can-manage-settings="canManageSettings"
            @close="popupOpen = false"
            @dismiss-today="dismissForToday"
        />

        <!-- Redesigned Interactive Milestones, Celebrations & HR Alerts Hub -->
        <Card class="overflow-hidden border-slate-200/90 shadow-xs">
            <CardHeader class="pb-3 space-y-4 bg-gradient-to-r from-slate-50 via-white to-amber-50/40 border-b border-slate-100">
                <div class="flex flex-wrap items-start justify-between gap-3">
                    <div class="flex items-start gap-3">
                        <div
                            class="w-10 h-10 rounded-xl bg-amber-100/90 border border-amber-200 flex items-center justify-center shrink-0 mt-0.5"
                        >
                            <Bell class="w-5 h-5 text-amber-700" />
                        </div>
                        <div>
                            <div class="flex flex-wrap items-center gap-2">
                                <CardTitle class="text-base text-slate-900">
                                    {{ widgetCfg.title }}
                                </CardTitle>
                                <Badge
                                    variant="outline"
                                    class="font-mono text-[10px] bg-white border-amber-300 text-amber-800"
                                >
                                    Next {{ milestoneAlerts.lead_days }} Days
                                </Badge>
                                <Badge
                                    v-if="todaySpotlightItems.length > 0"
                                    class="bg-rose-600 text-white text-[10px] animate-pulse"
                                >
                                    {{ todaySpotlightItems.length }} Today
                                </Badge>
                            </div>
                            <CardDescription class="text-xs mt-0.5">
                                {{ widgetCfg.subtitle }}
                            </CardDescription>
                        </div>
                    </div>

                    <div class="flex flex-wrap items-center gap-2">
                        <!-- Interactive View Mode Switcher -->
                        <div
                            class="inline-flex rounded-lg border border-slate-200 bg-slate-100 p-0.5 text-xs"
                        >
                            <button
                                type="button"
                                class="px-2.5 py-1 rounded-md font-semibold transition"
                                :class="
                                    viewMode === 'cards'
                                        ? 'bg-white text-slate-900 shadow-xs'
                                        : 'text-slate-600 hover:text-slate-900'
                                "
                                @click="viewMode = 'cards'"
                            >
                                Cards
                            </button>
                            <button
                                type="button"
                                class="px-2.5 py-1 rounded-md font-semibold transition"
                                :class="
                                    viewMode === 'timeline'
                                        ? 'bg-white text-slate-900 shadow-xs'
                                        : 'text-slate-600 hover:text-slate-900'
                                "
                                @click="viewMode = 'timeline'"
                            >
                                Timeline
                            </button>
                            <button
                                type="button"
                                class="px-2.5 py-1 rounded-md font-semibold transition"
                                :class="
                                    viewMode === 'table'
                                        ? 'bg-white text-slate-900 shadow-xs'
                                        : 'text-slate-600 hover:text-slate-900'
                                "
                                @click="viewMode = 'table'"
                            >
                                Table
                            </button>
                        </div>

                        <Button
                            v-if="milestoneAlerts.items.length > 0"
                            size="sm"
                            variant="outline"
                            class="h-8 text-xs bg-white"
                            @click="popupOpen = true"
                        >
                            Open Popup ({{ milestoneAlerts.counts.total }})
                        </Button>

                        <Link
                            v-if="canManageSettings"
                            href="/administration/settings?tab=milestone-alerts"
                        >
                            <Button
                                size="sm"
                                variant="outline"
                                class="h-8 text-xs bg-white inline-flex items-center gap-1.5"
                            >
                                <Settings class="w-3.5 h-3.5" />
                                Alert Settings
                            </Button>
                        </Link>
                    </div>
                </div>

                <!-- 4 Interactive Category KPI Filter Cards -->
                <div class="grid grid-cols-2 lg:grid-cols-4 gap-2.5 text-xs">
                    <button
                        type="button"
                        class="text-left rounded-xl border p-3 transition flex items-center justify-between gap-2"
                        :class="
                            categoryTab === 'anniversary'
                                ? 'border-emerald-600 bg-emerald-50 ring-2 ring-emerald-500/20'
                                : 'border-emerald-200/80 bg-white hover:bg-emerald-50/40'
                        "
                        @click="selectCategory('anniversary')"
                    >
                        <div>
                            <p class="text-[11px] font-medium text-emerald-800">
                                Work Anniversaries
                            </p>
                            <p class="text-xl font-extrabold font-mono text-emerald-950 mt-0.5">
                                {{ milestoneAlerts.counts.anniversary }}
                            </p>
                        </div>
                        <div class="w-9 h-9 rounded-lg bg-emerald-100 flex items-center justify-center shrink-0">
                            <Award class="w-4 h-4 text-emerald-700" />
                        </div>
                    </button>

                    <button
                        type="button"
                        class="text-left rounded-xl border p-3 transition flex items-center justify-between gap-2"
                        :class="
                            categoryTab === 'birthday'
                                ? 'border-sky-600 bg-sky-50 ring-2 ring-sky-500/20'
                                : 'border-sky-200/80 bg-white hover:bg-sky-50/40'
                        "
                        @click="selectCategory('birthday')"
                    >
                        <div>
                            <p class="text-[11px] font-medium text-sky-800">
                                Birthdays
                            </p>
                            <p class="text-xl font-extrabold font-mono text-sky-950 mt-0.5">
                                {{ milestoneAlerts.counts.birthday }}
                            </p>
                        </div>
                        <div class="w-9 h-9 rounded-lg bg-sky-100 flex items-center justify-center shrink-0">
                            <Cake class="w-4 h-4 text-sky-700" />
                        </div>
                    </button>

                    <button
                        type="button"
                        class="text-left rounded-xl border p-3 transition flex items-center justify-between gap-2"
                        :class="
                            categoryTab === 'probation'
                                ? 'border-amber-600 bg-amber-50 ring-2 ring-amber-500/20'
                                : 'border-amber-200/80 bg-white hover:bg-amber-50/40'
                        "
                        @click="selectCategory('probation')"
                    >
                        <div>
                            <p class="text-[11px] font-medium text-amber-800">
                                Probation Reviews
                            </p>
                            <p class="text-xl font-extrabold font-mono text-amber-950 mt-0.5">
                                {{ milestoneAlerts.counts.probation }}
                            </p>
                        </div>
                        <div class="w-9 h-9 rounded-lg bg-amber-100 flex items-center justify-center shrink-0">
                            <Clock class="w-4 h-4 text-amber-700" />
                        </div>
                    </button>

                    <button
                        type="button"
                        class="text-left rounded-xl border p-3 transition flex items-center justify-between gap-2"
                        :class="
                            categoryTab === 'contract'
                                ? 'border-rose-600 bg-rose-50 ring-2 ring-rose-500/20'
                                : 'border-rose-200/80 bg-white hover:bg-rose-50/40'
                        "
                        @click="selectCategory('contract')"
                    >
                        <div>
                            <p class="text-[11px] font-medium text-rose-800">
                                Contracts Ending
                            </p>
                            <p class="text-xl font-extrabold font-mono text-rose-950 mt-0.5">
                                {{ milestoneAlerts.counts.contract }}
                            </p>
                        </div>
                        <div class="w-9 h-9 rounded-lg bg-rose-100 flex items-center justify-center shrink-0">
                            <FileWarning class="w-4 h-4 text-rose-700" />
                        </div>
                    </button>
                </div>
            </CardHeader>

            <CardContent class="p-4 sm:p-5 space-y-4 text-xs">
                <!-- "Happening Today" Celebration / Urgent Spotlight -->
                <div
                    v-if="widgetCfg.show_today_spotlight && todaySpotlightItems.length > 0"
                    class="rounded-xl border border-rose-200 bg-gradient-to-r from-rose-50 via-amber-50/70 to-emerald-50/60 p-3.5 space-y-2.5"
                >
                    <div class="flex items-center justify-between gap-2">
                        <span class="font-bold text-rose-900 flex items-center gap-1.5 text-xs">
                            <CalendarCheck class="w-4 h-4 text-rose-600" />
                            Spotlight — Happening Today / Immediate Attention ({{ todaySpotlightItems.length }})
                        </span>
                    </div>

                    <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-2.5">
                        <Link
                            v-for="spot in todaySpotlightItems.slice(0, 6)"
                            :key="spot.id_key"
                            :href="`/employees/${spot.employment_uuid}`"
                            class="group rounded-lg border border-white/80 bg-white/95 p-2.5 shadow-xs hover:shadow-md transition flex items-center justify-between gap-2.5"
                        >
                            <div class="flex items-center gap-2.5 min-w-0">
                                <div
                                    class="w-9 h-9 rounded-full font-bold text-[11px] flex items-center justify-center shrink-0"
                                    :class="categoryTheme(spot.category).avatar"
                                >
                                    {{ initialsFor(spot.employee_name) }}
                                </div>
                                <div class="min-w-0">
                                    <p class="font-bold text-slate-900 group-hover:text-blue-700 truncate">
                                        {{ spot.employee_name }}
                                    </p>
                                    <p class="text-[11px] text-slate-600 truncate">
                                        {{ spot.milestone_detail }} · {{ spot.department }}
                                    </p>
                                </div>
                            </div>
                            <Badge variant="destructive" class="shrink-0 text-[10px]">
                                {{ whenBadgeLabel(spot.days_until) }}
                            </Badge>
                        </Link>
                    </div>
                </div>

                <!-- Filter Toolbar: All/Urgency Pills + Live Search -->
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <div class="flex flex-wrap items-center gap-1.5">
                        <button
                            type="button"
                            class="px-2.5 py-1 rounded-md border text-[11px] font-semibold transition"
                            :class="
                                categoryTab === 'all' && urgencyFilter === 'all'
                                    ? 'bg-slate-900 text-white border-slate-900'
                                    : 'bg-white text-slate-700 border-slate-200 hover:bg-slate-50'
                            "
                            @click="resetFilters"
                        >
                            All ({{ milestoneAlerts.counts.total }})
                        </button>
                        <button
                            type="button"
                            class="px-2.5 py-1 rounded-md border text-[11px] font-medium transition"
                            :class="
                                urgencyFilter === 'today'
                                    ? 'bg-rose-600 text-white border-rose-600'
                                    : 'bg-white text-slate-700 border-slate-200 hover:bg-slate-50'
                            "
                            @click="
                                urgencyFilter = urgencyFilter === 'today' ? 'all' : 'today';
                                currentPage = 1;
                            "
                        >
                            Today / Overdue
                        </button>
                        <button
                            type="button"
                            class="px-2.5 py-1 rounded-md border text-[11px] font-medium transition"
                            :class="
                                urgencyFilter === '3d'
                                    ? 'bg-amber-600 text-white border-amber-600'
                                    : 'bg-white text-slate-700 border-slate-200 hover:bg-slate-50'
                            "
                            @click="
                                urgencyFilter = urgencyFilter === '3d' ? 'all' : '3d';
                                currentPage = 1;
                            "
                        >
                            Within 3 Days
                        </button>
                        <button
                            type="button"
                            class="px-2.5 py-1 rounded-md border text-[11px] font-medium transition"
                            :class="
                                urgencyFilter === '7d'
                                    ? 'bg-sky-700 text-white border-sky-700'
                                    : 'bg-white text-slate-700 border-slate-200 hover:bg-slate-50'
                            "
                            @click="
                                urgencyFilter = urgencyFilter === '7d' ? 'all' : '7d';
                                currentPage = 1;
                            "
                        >
                            Within 7 Days
                        </button>
                    </div>

                    <div class="relative w-56">
                        <Search class="w-3.5 h-3.5 text-slate-400 absolute left-2.5 top-2.5" />
                        <Input
                            v-model="search"
                            placeholder="Search name, ID, dept, entity..."
                            class="h-8 pl-8 text-xs"
                            @input="currentPage = 1"
                        />
                    </div>
                </div>

                <!-- Empty State -->
                <div
                    v-if="pagedItems.length === 0"
                    class="p-6 text-center text-slate-500 border rounded-xl bg-slate-50 space-y-2"
                >
                    <p>
                        No upcoming anniversaries, birthdays, or HR alerts match your current filter.
                    </p>
                    <Button
                        v-if="categoryTab !== 'all' || urgencyFilter !== 'all' || search.trim() !== ''"
                        size="sm"
                        variant="outline"
                        class="h-7 text-xs"
                        @click="resetFilters"
                    >
                        Reset Filters
                    </Button>
                </div>

                <!-- VIEW 1: Visual Cards Grid -->
                <div
                    v-else-if="viewMode === 'cards'"
                    class="grid grid-cols-1 md:grid-cols-2 xl:grid-cols-3 gap-3"
                >
                    <Link
                        v-for="item in pagedItems"
                        :key="item.id_key"
                        :href="`/employees/${item.employment_uuid}`"
                        class="group rounded-xl border border-slate-200 border-l-4 bg-white p-3.5 hover:shadow-md hover:border-slate-300 transition flex flex-col justify-between gap-2.5"
                        :class="categoryTheme(item.category).stripe"
                    >
                        <div class="flex items-start justify-between gap-2">
                            <div class="flex items-center gap-2.5 min-w-0">
                                <div
                                    class="w-10 h-10 rounded-full font-bold text-xs flex items-center justify-center shrink-0 shadow-xs"
                                    :class="categoryTheme(item.category).avatar"
                                >
                                    {{ initialsFor(item.employee_name) }}
                                </div>
                                <div class="min-w-0">
                                    <p class="font-bold text-sm text-slate-900 group-hover:text-blue-700 truncate">
                                        {{ item.employee_name }}
                                    </p>
                                    <p class="text-[11px] text-slate-500 truncate">
                                        <span class="font-mono">#{{ item.employee_number }}</span>
                                        · {{ item.department }}
                                    </p>
                                </div>
                            </div>

                            <Badge
                                :variant="
                                    item.days_until <= 0
                                        ? 'destructive'
                                        : item.days_until <= 3
                                          ? 'default'
                                          : 'secondary'
                                "
                                class="shrink-0 font-mono text-[10px]"
                            >
                                {{ whenBadgeLabel(item.days_until) }}
                            </Badge>
                        </div>

                        <div class="flex flex-wrap items-center justify-between gap-2 pt-2 border-t border-slate-100">
                            <span
                                class="inline-flex items-center gap-1 rounded-md border px-2 py-0.5 text-[11px] font-semibold"
                                :class="categoryTheme(item.category).pill"
                            >
                                <Award v-if="item.category === 'anniversary'" class="w-3 h-3" />
                                <Cake v-else-if="item.category === 'birthday'" class="w-3 h-3" />
                                <Clock v-else-if="item.category === 'probation'" class="w-3 h-3" />
                                <FileWarning v-else class="w-3 h-3" />
                                {{ item.milestone_detail }}
                            </span>

                            <div class="flex items-center gap-1.5 text-[11px] font-mono text-slate-500">
                                <Badge variant="outline" class="text-[10px] bg-slate-50">
                                    {{ item.legal_entity }}
                                </Badge>
                                <span>{{ formatDate(item.event_date) }}</span>
                            </div>
                        </div>
                    </Link>
                </div>

                <!-- VIEW 2: Grouped Date Timeline -->
                <div
                    v-else-if="viewMode === 'timeline'"
                    class="space-y-4 pl-2"
                >
                    <div
                        v-for="grp in timelineGroups"
                        :key="grp.dateKey"
                        class="relative pl-5 border-l-2 border-slate-200 space-y-2"
                    >
                        <span
                            class="absolute -left-[7px] top-1 w-3 h-3 rounded-full border-2 border-white shadow-xs"
                            :class="
                                grp.daysUntil <= 0
                                    ? 'bg-rose-600'
                                    : grp.daysUntil <= 3
                                      ? 'bg-amber-500'
                                      : 'bg-slate-600'
                            "
                        />
                        <div class="flex flex-wrap items-center gap-2">
                            <span class="font-bold text-slate-900 font-mono">
                                {{ formatDate(grp.dateKey) }}
                            </span>
                            <Badge
                                :variant="grp.daysUntil <= 0 ? 'destructive' : 'secondary'"
                                class="text-[10px]"
                            >
                                {{ whenBadgeLabel(grp.daysUntil) }}
                            </Badge>
                            <span class="text-[11px] text-slate-500">
                                · {{ grp.items.length }} event(s)
                            </span>
                        </div>

                        <div class="grid grid-cols-1 md:grid-cols-2 gap-2">
                            <Link
                                v-for="item in grp.items"
                                :key="item.id_key"
                                :href="`/employees/${item.employment_uuid}`"
                                class="rounded-lg border border-slate-200 bg-slate-50/70 hover:bg-white hover:border-slate-300 px-3 py-2 flex items-center justify-between gap-2 transition"
                            >
                                <div class="flex items-center gap-2.5 min-w-0">
                                    <div
                                        class="w-8 h-8 rounded-full font-bold text-[10px] flex items-center justify-center shrink-0"
                                        :class="categoryTheme(item.category).avatar"
                                    >
                                        {{ initialsFor(item.employee_name) }}
                                    </div>
                                    <div class="min-w-0">
                                        <p class="font-semibold text-slate-900 truncate">
                                            {{ item.employee_name }}
                                            <span class="font-mono text-[10px] text-slate-500 ml-1">
                                                ({{ item.employee_number }})
                                            </span>
                                        </p>
                                        <p class="text-[11px] text-slate-500 truncate">
                                            {{ item.department }} · {{ item.legal_entity }}
                                        </p>
                                    </div>
                                </div>
                                <span
                                    class="shrink-0 rounded-md border px-2 py-0.5 text-[10px] font-semibold"
                                    :class="categoryTheme(item.category).pill"
                                >
                                    {{ item.milestone_detail }}
                                </span>
                            </Link>
                        </div>
                    </div>
                </div>

                <!-- VIEW 3: Polished Executive Table -->
                <div v-else class="overflow-x-auto rounded-xl border border-slate-200">
                    <table class="w-full text-left border-collapse">
                        <thead class="border-b bg-slate-50 text-slate-600 uppercase text-[11px]">
                            <tr>
                                <th class="p-2.5">Type</th>
                                <th class="p-2.5">Employee</th>
                                <th class="p-2.5">Dept / Entity</th>
                                <th class="p-2.5">Milestone</th>
                                <th class="p-2.5">Date</th>
                                <th class="p-2.5 text-right">Countdown</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y bg-white">
                            <tr
                                v-for="item in pagedItems"
                                :key="item.id_key"
                                class="hover:bg-slate-50/90 transition"
                            >
                                <td class="p-2.5 whitespace-nowrap">
                                    <span
                                        class="inline-flex items-center gap-1 rounded-md border px-2 py-0.5 text-[11px] font-semibold"
                                        :class="categoryTheme(item.category).pill"
                                    >
                                        <Award v-if="item.category === 'anniversary'" class="w-3 h-3" />
                                        <Cake v-else-if="item.category === 'birthday'" class="w-3 h-3" />
                                        <Clock v-else-if="item.category === 'probation'" class="w-3 h-3" />
                                        <FileWarning v-else class="w-3 h-3" />
                                        {{ item.category_label }}
                                    </span>
                                </td>
                                <td class="p-2.5 whitespace-nowrap">
                                    <div class="flex items-center gap-2">
                                        <span
                                            class="w-7 h-7 rounded-full text-[10px] font-bold flex items-center justify-center shrink-0"
                                            :class="categoryTheme(item.category).avatar"
                                        >
                                            {{ initialsFor(item.employee_name) }}
                                        </span>
                                        <div>
                                            <Link
                                                :href="`/employees/${item.employment_uuid}`"
                                                class="font-semibold text-blue-700 hover:underline"
                                            >
                                                {{ item.employee_name }}
                                            </Link>
                                            <span class="font-mono text-[11px] text-slate-500 ml-1">
                                                ({{ item.employee_number }})
                                            </span>
                                        </div>
                                    </div>
                                </td>
                                <td class="p-2.5">
                                    <span>{{ item.department }}</span>
                                    <Badge variant="outline" class="font-mono text-[10px] ml-1.5 bg-slate-50">
                                        {{ item.legal_entity }}
                                    </Badge>
                                </td>
                                <td class="p-2.5 font-medium text-slate-800">
                                    {{ item.milestone_detail }}
                                </td>
                                <td class="p-2.5 font-mono whitespace-nowrap text-slate-600">
                                    {{ formatDate(item.event_date) }}
                                </td>
                                <td class="p-2.5 text-right whitespace-nowrap">
                                    <Badge
                                        :variant="
                                            item.days_until <= 0
                                                ? 'destructive'
                                                : item.days_until <= 3
                                                  ? 'default'
                                                  : 'secondary'
                                        "
                                    >
                                        {{ whenBadgeLabel(item.days_until) }}
                                    </Badge>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>

                <!-- Pagination Footer -->
                <div
                    v-if="filteredItems.length > 0"
                    class="flex flex-wrap items-center justify-between gap-2 pt-2 border-t border-slate-200 text-slate-600"
                >
                    <span>
                        Showing <strong>{{ rangeStart }}–{{ rangeEnd }}</strong> of
                        <strong>{{ filteredItems.length }}</strong> · Page
                        <strong>{{ currentPage }}</strong> of
                        <strong>{{ totalPages }}</strong>
                    </span>
                    <div class="flex items-center gap-1.5">
                        <select
                            v-model.number="pageSize"
                            class="h-7 rounded border border-slate-300 px-1.5 text-xs bg-white"
                            @change="currentPage = 1"
                        >
                            <option :value="6">6 / page</option>
                            <option :value="9">9 / page</option>
                            <option :value="12">12 / page</option>
                            <option :value="15">15 / page</option>
                            <option :value="25">25 / page</option>
                            <option :value="50">50 / page</option>
                        </select>
                        <Button
                            size="sm"
                            variant="outline"
                            class="h-7 px-2.5 text-xs"
                            :disabled="currentPage <= 1"
                            @click="currentPage--"
                        >
                            Prev
                        </Button>
                        <Button
                            size="sm"
                            variant="outline"
                            class="h-7 px-2.5 text-xs"
                            :disabled="currentPage >= totalPages"
                            @click="currentPage++"
                        >
                            Next
                        </Button>
                    </div>
                </div>
            </CardContent>
        </Card>
    </div>
</template>
