<script setup lang="ts">
import { computed, ref } from "vue";
import { Link } from "@inertiajs/vue3";
import {
    Award,
    Bell,
    Building2,
    Clock,
    Inbox,
    Layers,
    Users,
} from "@lucide/vue";
import AppLayout from "@/Layouts/AppLayout.vue";
import CommandHeroBanner from "@/components/Dashboard/CommandHeroBanner.vue";
import WorkforceVisualCharts from "@/components/Dashboard/WorkforceVisualCharts.vue";
import DirectoryAndPulseSection from "@/components/Dashboard/DirectoryAndPulseSection.vue";
import MilestoneAlertsWidget, {
    type MilestoneAlertItem,
} from "@/components/Dashboard/MilestoneAlertsWidget.vue";
import { Badge } from "@/components/ui/badge";

interface LegalEntitySummary {
    id: number;
    uuid: string;
    code: string;
    legal_name: string;
    timezone: string;
    status: string;
    country_name: string;
    country_iso2: string;
    currency_code: string;
    currency_symbol: string;
    employees_count?: number;
    branches_count?: number;
    departments_count?: number;
    new_hires_90d?: number;
}

const props = defineProps<{
    legalEntities: LegalEntitySummary[];
    metrics: {
        legal_entities_count: number;
        branches_count: number;
        departments_count?: number;
        active_employees_count: number;
        new_hires_30d_count?: number;
        new_hires_90d_count?: number;
        pending_approvals_total?: number;
        today_clocked_in_count?: number;
        today_on_leave_count?: number;
    };
    dashboardConfig?: {
        org_prefix: string;
        dashboard_ref: string;
        hero_title: string;
        hero_subtitle: string;
        theme_preset: string;
        default_chart_tab: string;
        hiring_trend_months: number;
        widget_per_page: number;
        show_live_clock: boolean;
        show_entity_filter: boolean;
        widgets: Record<string, boolean>;
        active_quick_actions: Array<{
            code: string;
            label: string;
            description: string;
            href: string;
            accent: string;
            is_active: boolean;
        }>;
    };
    analytics?: {
        departments: Array<any>;
        statuses: Array<any>;
        hiring_trend: Array<any>;
        pulse: Record<string, any>;
        recent_hires: Array<any>;
        announcements: Array<any>;
    };
    milestoneAlerts?: {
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
    };
}>();

const selectedEntityId = ref<number | null>(null);

const resolvedConfig = computed(
    () =>
        props.dashboardConfig ?? {
            org_prefix: "NSG",
            dashboard_ref: "NSG-CMD-01",
            hero_title: "Global Workforce & Command Center",
            hero_subtitle:
                "Centralized multi-company, multi-country operations with strict legal-entity isolation.",
            theme_preset: "maroon",
            default_chart_tab: "departments",
            hiring_trend_months: 12,
            widget_per_page: 6,
            show_live_clock: true,
            show_entity_filter: true,
            widgets: {
                show_hero_banner: true,
                show_quick_actions: true,
                show_kpi_cards: true,
                show_visual_charts: true,
                show_status_donut_and_pulse: true,
                show_milestone_alerts: true,
                show_recent_hires: true,
                show_entities_and_bulletins: true,
            },
            active_quick_actions: [],
        },
);

const selectedEntity = computed(
    () =>
        props.legalEntities.find((e) => e.id === selectedEntityId.value) ??
        null,
);

const setSelectedEntity = (id: number | null): void => {
    selectedEntityId.value = id;
};

// Reactive Scoped KPI Numbers (Respond immediately when user clicks an Entity Filter Pill)
const scopedKpis = computed(() => {
    const ent = selectedEntity.value;
    const pulse = props.analytics?.pulse;

    if (!ent) {
        return {
            entitiesCount: props.metrics.legal_entities_count,
            entitiesSub: "Multi-country isolated payroll & tax",
            branchesCount: props.metrics.branches_count,
            deptsCount: props.metrics.departments_count ?? 0,
            employeesCount: props.metrics.active_employees_count,
            newHires90d: props.metrics.new_hires_90d_count ?? 0,
            approvalsCount: props.metrics.pending_approvals_total ?? 0,
            clockedInToday: props.metrics.today_clocked_in_count ?? 0,
            onLeaveToday: props.metrics.today_on_leave_count ?? 0,
        };
    }

    const eid = ent.id;
    const scopedApprovals =
        Number(pulse?.ess_requests?.by_entity?.[eid] ?? 0) +
        Number(pulse?.leave_requests?.by_entity?.[eid] ?? 0) +
        Number(pulse?.expense_claims?.by_entity?.[eid] ?? 0) +
        Number(pulse?.onboarding_intakes?.total ?? 0);

    return {
        entitiesCount: 1,
        entitiesSub: `${ent.code} · ${ent.country_name} (${ent.currency_code})`,
        branchesCount: ent.branches_count ?? 0,
        deptsCount: ent.departments_count ?? 0,
        employeesCount: ent.employees_count ?? 0,
        newHires90d: ent.new_hires_90d ?? 0,
        approvalsCount: scopedApprovals,
        clockedInToday: Number(pulse?.today_clocked_in?.by_entity?.[eid] ?? 0),
        onLeaveToday: Number(pulse?.today_on_leave?.by_entity?.[eid] ?? 0),
    };
});

// Reactive Milestone Alerts filtered by selected Legal Entity
const scopedMilestoneAlerts = computed(() => {
    if (!props.milestoneAlerts) return null;
    if (!selectedEntity.value) return props.milestoneAlerts;

    const code = selectedEntity.value.code;
    const items = (props.milestoneAlerts.items ?? []).filter(
        (i) => i.legal_entity === code,
    );

    const counts = {
        anniversary: items.filter((i) => i.category === "anniversary").length,
        birthday: items.filter((i) => i.category === "birthday").length,
        probation: items.filter((i) => i.category === "probation").length,
        contract: items.filter((i) => i.category === "contract").length,
        total: items.length,
    };

    return {
        ...props.milestoneAlerts,
        counts,
        items,
    };
});
</script>

<template>
    <AppLayout>
        <div class="space-y-6">
            <!-- 1. Executive Hero Banner, Live Clock, Entity Filter & Quick-Action Launchpad -->
            <CommandHeroBanner
                :config="resolvedConfig"
                :legal-entities="legalEntities"
                :selected-entity-id="selectedEntityId"
                :total-employees="metrics.active_employees_count"
                :pending-approvals-total="metrics.pending_approvals_total ?? 0"
                @select-entity="setSelectedEntity"
            />

            <!-- Fallback Compact Header When Hero Banner Is Disabled in Admin Settings -->
            <div
                v-if="resolvedConfig.widgets.show_hero_banner === false"
                class="flex flex-wrap items-center justify-between gap-2"
            >
                <div>
                    <h1
                        class="text-2xl font-bold tracking-tight text-slate-900"
                    >
                        {{ resolvedConfig.hero_title }}
                    </h1>
                    <p class="text-sm text-slate-500">
                        {{ resolvedConfig.hero_subtitle }}
                    </p>
                </div>
                <Link
                    href="/administration/settings?tab=command-dashboard"
                    class="text-xs font-semibold text-blue-700 hover:underline"
                >
                    Customize Dashboard →
                </Link>
            </div>

            <!-- Active Entity Filter Notice Pill -->
            <div
                v-if="selectedEntity"
                class="flex flex-wrap items-center justify-between gap-2 rounded-xl border border-rose-200 bg-rose-50/70 px-4 py-2 text-xs text-rose-950"
            >
                <span>
                    Filtering Command Dashboard by
                    <strong
                        >{{ selectedEntity.legal_name }} ({{
                            selectedEntity.code
                        }})</strong
                    >
                    · {{ selectedEntity.country_name }} ·
                    {{ selectedEntity.currency_code }}
                </span>
                <button
                    type="button"
                    class="font-semibold text-rose-800 hover:underline"
                    @click="selectedEntityId = null"
                >
                    Reset to All Entities ×
                </button>
            </div>

            <!-- 2. Six Interactive KPI Cards -->
            <div
                v-if="resolvedConfig.widgets.show_kpi_cards !== false"
                class="grid grid-cols-1 sm:grid-cols-2 xl:grid-cols-6 gap-4"
            >
                <Link
                    href="/organization"
                    class="rounded-xl border border-slate-200 bg-white p-4 shadow-xs hover:shadow-md hover:border-slate-300 transition border-t-4 border-t-[#7f1d1d] flex flex-col justify-between gap-2"
                >
                    <div class="flex items-center justify-between">
                        <span class="text-xs font-medium text-slate-500">
                            Legal Entities
                        </span>
                        <Building2 class="w-4 h-4 text-[#7f1d1d]" />
                    </div>
                    <p class="text-3xl font-extrabold font-mono text-slate-900">
                        {{ scopedKpis.entitiesCount }}
                    </p>
                    <p class="text-[11px] text-slate-500 truncate">
                        {{ scopedKpis.entitiesSub }}
                    </p>
                </Link>

                <Link
                    href="/organization"
                    class="rounded-xl border border-slate-200 bg-white p-4 shadow-xs hover:shadow-md hover:border-slate-300 transition border-t-4 border-t-sky-600 flex flex-col justify-between gap-2"
                >
                    <div class="flex items-center justify-between">
                        <span class="text-xs font-medium text-slate-500">
                            Branches &amp; Depts
                        </span>
                        <Layers class="w-4 h-4 text-sky-600" />
                    </div>
                    <p class="text-3xl font-extrabold font-mono text-slate-900">
                        {{ scopedKpis.branchesCount }}
                    </p>
                    <p class="text-[11px] text-slate-500">
                        <strong>{{ scopedKpis.deptsCount }}</strong> Active
                        Departments
                    </p>
                </Link>

                <Link
                    href="/employees"
                    class="rounded-xl border border-slate-200 bg-white p-4 shadow-xs hover:shadow-md hover:border-slate-300 transition border-t-4 border-t-emerald-600 flex flex-col justify-between gap-2"
                >
                    <div class="flex items-center justify-between">
                        <span class="text-xs font-medium text-slate-500">
                            Active Employments
                        </span>
                        <Users class="w-4 h-4 text-emerald-600" />
                    </div>
                    <div class="flex items-baseline gap-2">
                        <p
                            class="text-3xl font-extrabold font-mono text-slate-900"
                        >
                            {{ scopedKpis.employeesCount }}
                        </p>
                        <Badge
                            v-if="scopedKpis.newHires90d > 0"
                            variant="outline"
                            class="text-[10px] bg-emerald-50 text-emerald-700 border-emerald-200"
                        >
                            +{{ scopedKpis.newHires90d }} (90d)
                        </Badge>
                    </div>
                    <p class="text-[11px] text-slate-500">
                        View Employee 360° Directory →
                    </p>
                </Link>

                <Link
                    href="/approvals"
                    class="rounded-xl border border-slate-200 bg-white p-4 shadow-xs hover:shadow-md hover:border-slate-300 transition border-t-4 border-t-amber-500 flex flex-col justify-between gap-2"
                >
                    <div class="flex items-center justify-between">
                        <span class="text-xs font-medium text-slate-500">
                            Pending Approvals
                        </span>
                        <Inbox class="w-4 h-4 text-amber-600" />
                    </div>
                    <p class="text-3xl font-extrabold font-mono text-slate-900">
                        {{ scopedKpis.approvalsCount }}
                    </p>
                    <p class="text-[11px] text-slate-500">
                        ESS, Onboarding, Leave &amp; Expense
                    </p>
                </Link>

                <Link
                    href="/administration/settings?tab=milestone-alerts"
                    class="rounded-xl border border-slate-200 bg-white p-4 shadow-xs hover:shadow-md hover:border-slate-300 transition border-t-4 border-t-violet-600 flex flex-col justify-between gap-2"
                >
                    <div class="flex items-center justify-between">
                        <span class="text-xs font-medium text-slate-500">
                            Upcoming Milestones
                        </span>
                        <Award class="w-4 h-4 text-violet-600" />
                    </div>
                    <p class="text-3xl font-extrabold font-mono text-slate-900">
                        {{ scopedMilestoneAlerts?.counts.total ?? 0 }}
                    </p>
                    <p class="text-[11px] text-slate-500">
                        Next {{ scopedMilestoneAlerts?.lead_days ?? 14 }} days
                        window
                    </p>
                </Link>

                <Link
                    href="/ess"
                    class="rounded-xl border border-slate-200 bg-white p-4 shadow-xs hover:shadow-md hover:border-slate-300 transition border-t-4 border-t-teal-600 flex flex-col justify-between gap-2"
                >
                    <div class="flex items-center justify-between">
                        <span class="text-xs font-medium text-slate-500">
                            Today's Pulse
                        </span>
                        <Clock class="w-4 h-4 text-teal-600" />
                    </div>
                    <p class="text-3xl font-extrabold font-mono text-slate-900">
                        {{ scopedKpis.clockedInToday }}
                    </p>
                    <p class="text-[11px] text-slate-500">
                        Clocked In ·
                        <strong>{{ scopedKpis.onLeaveToday }}</strong> On Leave
                    </p>
                </Link>
            </div>

            <!-- 3. Interactive Visual Analytics & Workforce Donut + Action Center -->
            <WorkforceVisualCharts
                v-if="analytics"
                :show-visual-charts="
                    resolvedConfig.widgets.show_visual_charts !== false
                "
                :show-donut-and-pulse="
                    resolvedConfig.widgets.show_status_donut_and_pulse !== false
                "
                :default-chart-tab="resolvedConfig.default_chart_tab"
                :default-trend-months="resolvedConfig.hiring_trend_months"
                :default-per-page="resolvedConfig.widget_per_page"
                :selected-entity-id="selectedEntityId"
                :legal-entities="legalEntities as any"
                :departments="analytics.departments"
                :statuses="analytics.statuses"
                :hiring-trend="analytics.hiring_trend"
                :pulse="analytics.pulse as any"
                @select-entity="setSelectedEntity"
            />

            <!-- 4. Upcoming Anniversaries, Birthdays & HR Alerts (Existing Popup + Paginated Table Preserved) -->
            <MilestoneAlertsWidget
                v-if="
                    scopedMilestoneAlerts &&
                    resolvedConfig.widgets.show_milestone_alerts !== false
                "
                :milestone-alerts="scopedMilestoneAlerts"
            />

            <!-- 5. Paginated Recent Hires, Legal Entities & Corporate Bulletins -->
            <DirectoryAndPulseSection
                :show-recent-hires="
                    resolvedConfig.widgets.show_recent_hires !== false
                "
                :show-entities-and-bulletins="
                    resolvedConfig.widgets.show_entities_and_bulletins !== false
                "
                :default-per-page="resolvedConfig.widget_per_page"
                :selected-entity-id="selectedEntityId"
                :recent-hires="analytics?.recent_hires ?? []"
                :announcements="analytics?.announcements ?? []"
                :legal-entities="legalEntities"
                @select-entity="setSelectedEntity"
            />
        </div>
    </AppLayout>
</template>
