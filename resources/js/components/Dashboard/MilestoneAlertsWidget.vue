<script setup lang="ts">
import { computed, ref, watch } from "vue";
import { Link, router, usePage } from "@inertiajs/vue3";
import { Bell, Cake, Award, Clock, FileWarning, X } from "@lucide/vue";
import { useDateTimeFormat } from "@/composables/useDateTimeFormat";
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
    };
}>();

const page = usePage();
const canManageSettings = computed(() => {
    const u = (page.props as any)?.auth?.user;
    if (!u) return false;
    const roles: string[] = Array.isArray(u.roles) ? u.roles : [];
    const perms: string[] = Array.isArray(u.permissions) ? u.permissions : [];
    return roles.includes('global_super_admin') || perms.includes('settings.manage');
});
const { formatDate } = useDateTimeFormat();

const configuredPerPage = computed(() => {
    const shared = Number(
        (page.props as Record<string, any>)?.siteSettings?.pagination_per_page ||
            0,
    );
    return shared > 0 ? shared : 15;
});

const popupOpen = ref<boolean>(
    Boolean(
        props.milestoneAlerts.popup_enabled &&
            !props.milestoneAlerts.dismissed_today &&
            (props.milestoneAlerts.items?.length ?? 0) > 0,
    ),
);

const categoryTab = ref<"all" | "anniversary" | "birthday" | "compliance">("all");
const search = ref("");
const currentPage = ref(1);
const pageSize = ref<number>(configuredPerPage.value);

watch(configuredPerPage, (val) => {
    if (val > 0) pageSize.value = val;
});

const dismissForToday = (): void => {
    popupOpen.value = false;
    router.post(
        "/dashboard/milestone-alerts/dismiss",
        {},
        { preserveScroll: true, preserveState: true },
    );
};

const filteredItems = computed(() => {
    const q = search.value.trim().toLowerCase();
    return (props.milestoneAlerts.items ?? []).filter((item) => {
        if (categoryTab.value === "anniversary" && item.category !== "anniversary")
            return false;
        if (categoryTab.value === "birthday" && item.category !== "birthday")
            return false;
        if (
            categoryTab.value === "compliance" &&
            item.category !== "probation" &&
            item.category !== "contract"
        ) {
            return false;
        }
        if (!q) return true;
        return `${item.employee_name} ${item.employee_number} ${item.category_label} ${item.milestone_detail} ${item.department} ${item.legal_entity} ${item.country}`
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

const whenBadgeLabel = (days: number): string => {
    if (days === 0) return "Today";
    if (days < 0) return `${Math.abs(days)}d overdue`;
    return `In ${days}d`;
};
</script>

<template>
    <div class="space-y-4">
        <!-- Automatic Dismissible Dashboard Notification Popup -->
        <div
            v-if="popupOpen"
            class="fixed inset-0 z-50 flex items-center justify-center bg-slate-950/55 p-4"
        >
            <div
                class="w-full max-w-2xl rounded-xl border border-slate-200 bg-white shadow-2xl overflow-hidden"
            >
                <div
                    class="flex items-center justify-between gap-3 px-5 py-3.5 bg-slate-900 text-white"
                >
                    <div class="flex items-center gap-2.5">
                        <Bell class="w-5 h-5 text-amber-400" />
                        <div>
                            <h3 class="text-sm font-bold">
                                Upcoming Employee Anniversaries, Birthdays &amp; HR Alerts
                            </h3>
                            <p class="text-[11px] text-slate-300">
                                Next {{ milestoneAlerts.lead_days }} days ·
                                {{ milestoneAlerts.counts.total }} event(s) in your scope
                            </p>
                        </div>
                    </div>
                    <button
                        type="button"
                        class="text-slate-300 hover:text-white p-1"
                        title="Close popup"
                        @click="popupOpen = false"
                    >
                        <X class="w-4 h-4" />
                    </button>
                </div>

                <div class="p-5 space-y-4 text-xs">
                    <div class="grid grid-cols-2 sm:grid-cols-4 gap-2">
                        <div class="rounded-lg border bg-emerald-50/70 p-2.5">
                            <p class="text-[11px] text-emerald-800">Work Anniversaries</p>
                            <p class="text-lg font-bold text-emerald-800">
                                {{ milestoneAlerts.counts.anniversary }}
                            </p>
                        </div>
                        <div class="rounded-lg border bg-blue-50/70 p-2.5">
                            <p class="text-[11px] text-blue-800">Birthdays</p>
                            <p class="text-lg font-bold text-blue-800">
                                {{ milestoneAlerts.counts.birthday }}
                            </p>
                        </div>
                        <div class="rounded-lg border bg-amber-50/70 p-2.5">
                            <p class="text-[11px] text-amber-800">Probations Due</p>
                            <p class="text-lg font-bold text-amber-800">
                                {{ milestoneAlerts.counts.probation }}
                            </p>
                        </div>
                        <div class="rounded-lg border bg-red-50/70 p-2.5">
                            <p class="text-[11px] text-red-800">Contracts Ending</p>
                            <p class="text-lg font-bold text-red-800">
                                {{ milestoneAlerts.counts.contract }}
                            </p>
                        </div>
                    </div>

                    <div class="max-h-72 overflow-y-auto divide-y rounded-lg border">
                        <div
                            v-for="item in milestoneAlerts.items.slice(0, 12)"
                            :key="item.id_key"
                            class="px-3.5 py-2.5 flex flex-wrap items-center justify-between gap-2 hover:bg-slate-50"
                        >
                            <div class="flex items-center gap-2.5 min-w-0">
                                <Award
                                    v-if="item.category === 'anniversary'"
                                    class="w-4 h-4 text-emerald-600 shrink-0"
                                />
                                <Cake
                                    v-else-if="item.category === 'birthday'"
                                    class="w-4 h-4 text-blue-600 shrink-0"
                                />
                                <Clock
                                    v-else-if="item.category === 'probation'"
                                    class="w-4 h-4 text-amber-600 shrink-0"
                                />
                                <FileWarning
                                    v-else
                                    class="w-4 h-4 text-red-600 shrink-0"
                                />
                                <div class="min-w-0">
                                    <Link
                                        :href="`/employees/${item.employment_uuid}`"
                                        class="font-semibold text-slate-900 hover:text-blue-700 hover:underline"
                                    >
                                        {{ item.employee_name }}
                                    </Link>
                                    <span class="font-mono text-[11px] text-slate-500 ml-1">
                                        ({{ item.employee_number }})
                                    </span>
                                    <p class="text-[11px] text-slate-600">
                                        {{ item.milestone_detail }} · {{ item.department }} ({{
                                            item.legal_entity
                                        }})
                                    </p>
                                </div>
                            </div>
                            <div class="flex items-center gap-1.5 shrink-0">
                                <span class="font-mono text-slate-700">
                                    {{ formatDate(item.event_date) }}
                                </span>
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
                            </div>
                        </div>
                    </div>

                    <div class="flex flex-wrap items-center justify-between gap-2 pt-1">
                        <Link
                            v-if="canManageSettings" href="/administration/settings?tab=milestone-alerts"
                            class="text-blue-700 hover:underline font-medium"
                        >
                            Configure Email &amp; Alert Rules →
                        </Link>
                        <div class="flex items-center gap-2">
                            <Button
                                size="sm"
                                variant="outline"
                                @click="popupOpen = false"
                            >
                                Close
                            </Button>
                            <Button size="sm" @click="dismissForToday">
                                Dismiss for Today
                            </Button>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- Permanent Paginated Dashboard Milestones & Alerts Card -->
        <Card>
            <CardHeader class="pb-3 space-y-3">
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <div>
                        <CardTitle class="text-base flex items-center gap-2">
                            <Bell class="w-4 h-4 text-amber-600" />
                            Upcoming Anniversaries, Birthdays &amp; HR Alerts (Next
                            {{ milestoneAlerts.lead_days }} Days)
                        </CardTitle>
                        <CardDescription class="text-xs">
                            Automated notifications &amp; HR/Admin email alerts configured in Site Settings.
                        </CardDescription>
                    </div>
                    <div class="flex flex-wrap items-center gap-2">
                        <Button
                            v-if="milestoneAlerts.items.length > 0"
                            size="sm"
                            variant="outline"
                            class="h-8 text-xs"
                            @click="popupOpen = true"
                        >
                            Open Popup ({{ milestoneAlerts.counts.total }})
                        </Button>
                        <Link v-if="canManageSettings" href="/administration/settings?tab=milestone-alerts">
                            <Button size="sm" variant="outline" class="h-8 text-xs">
                                Alert Settings
                            </Button>
                        </Link>
                    </div>
                </div>

                <div class="flex flex-wrap items-center justify-between gap-2">
                    <div class="flex flex-wrap gap-1.5 text-xs">
                        <button
                            type="button"
                            class="px-2.5 py-1 rounded-md border font-medium transition"
                            :class="
                                categoryTab === 'all'
                                    ? 'bg-slate-900 text-white border-slate-900'
                                    : 'bg-white text-slate-700 hover:bg-slate-50'
                            "
                            @click="
                                categoryTab = 'all';
                                currentPage = 1;
                            "
                        >
                            All ({{ milestoneAlerts.counts.total }})
                        </button>
                        <button
                            type="button"
                            class="px-2.5 py-1 rounded-md border font-medium transition"
                            :class="
                                categoryTab === 'anniversary'
                                    ? 'bg-emerald-700 text-white border-emerald-700'
                                    : 'bg-white text-slate-700 hover:bg-slate-50'
                            "
                            @click="
                                categoryTab = 'anniversary';
                                currentPage = 1;
                            "
                        >
                            Work Anniversaries ({{ milestoneAlerts.counts.anniversary }})
                        </button>
                        <button
                            type="button"
                            class="px-2.5 py-1 rounded-md border font-medium transition"
                            :class="
                                categoryTab === 'birthday'
                                    ? 'bg-blue-700 text-white border-blue-700'
                                    : 'bg-white text-slate-700 hover:bg-slate-50'
                            "
                            @click="
                                categoryTab = 'birthday';
                                currentPage = 1;
                            "
                        >
                            Birthdays ({{ milestoneAlerts.counts.birthday }})
                        </button>
                        <button
                            type="button"
                            class="px-2.5 py-1 rounded-md border font-medium transition"
                            :class="
                                categoryTab === 'compliance'
                                    ? 'bg-amber-600 text-white border-amber-600'
                                    : 'bg-white text-slate-700 hover:bg-slate-50'
                            "
                            @click="
                                categoryTab = 'compliance';
                                currentPage = 1;
                            "
                        >
                            Probation &amp; Contracts ({{
                                milestoneAlerts.counts.probation +
                                milestoneAlerts.counts.contract
                            }})
                        </button>
                    </div>

                    <Input
                        v-model="search"
                        placeholder="Search employee or dept..."
                        class="w-52 h-8 text-xs"
                        @input="currentPage = 1"
                    />
                </div>
            </CardHeader>

            <CardContent class="space-y-3 text-xs overflow-x-auto">
                <div
                    v-if="pagedItems.length === 0"
                    class="p-5 text-center text-slate-500 border rounded-lg bg-slate-50"
                >
                    No upcoming anniversaries, birthdays, or alerts in the next
                    {{ milestoneAlerts.lead_days }} days.
                </div>

                <table v-else class="w-full text-left border-collapse">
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
                    <tbody class="divide-y">
                        <tr
                            v-for="item in pagedItems"
                            :key="item.id_key"
                            class="hover:bg-slate-50"
                        >
                            <td class="p-2.5 whitespace-nowrap">
                                <Badge
                                    :variant="
                                        item.category === 'anniversary'
                                            ? 'default'
                                            : item.category === 'birthday'
                                              ? 'secondary'
                                              : 'outline'
                                    "
                                >
                                    {{ item.category_label }}
                                </Badge>
                            </td>
                            <td class="p-2.5 whitespace-nowrap">
                                <Link
                                    :href="`/employees/${item.employment_uuid}`"
                                    class="font-semibold text-blue-700 hover:underline"
                                >
                                    {{ item.employee_name }}
                                </Link>
                                <span class="font-mono text-[11px] text-slate-500 ml-1">
                                    ({{ item.employee_number }})
                                </span>
                            </td>
                            <td class="p-2.5">
                                {{ item.department }} · {{ item.country }} ({{
                                    item.legal_entity
                                }})
                            </td>
                            <td class="p-2.5 font-medium text-slate-800">
                                {{ item.milestone_detail }}
                            </td>
                            <td class="p-2.5 font-mono whitespace-nowrap">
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
                            <option :value="5">5 / page</option>
                            <option :value="10">10 / page</option>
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
