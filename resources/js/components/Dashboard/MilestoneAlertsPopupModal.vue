<script setup lang="ts">
import { computed, ref } from "vue";
import { Link } from "@inertiajs/vue3";
import { Award, Bell, Cake, Clock, FileWarning, X } from "@lucide/vue";
import { useDateTimeFormat } from "@/composables/useDateTimeFormat";
import { Button } from "@/components/ui/button";
import { Badge } from "@/components/ui/badge";
import type { MilestoneAlertItem } from "@/components/Dashboard/MilestoneAlertsWidget.vue";

const props = defineProps<{
    open: boolean;
    leadDays: number;
    counts: {
        anniversary: number;
        birthday: number;
        probation: number;
        contract: number;
        total: number;
    };
    items: MilestoneAlertItem[];
    canManageSettings: boolean;
}>();

const emit = defineEmits<{
    (e: "close"): void;
    (e: "dismissToday"): void;
}>();

const { formatDate } = useDateTimeFormat();

const modalPage = ref(1);
const modalPageSize = 8;

const modalTotalPages = computed(() =>
    Math.max(1, Math.ceil((props.items?.length ?? 0) / modalPageSize)),
);

const pagedModalItems = computed(() => {
    const safe = Math.min(Math.max(1, modalPage.value), modalTotalPages.value);
    const start = (safe - 1) * modalPageSize;
    return (props.items ?? []).slice(start, start + modalPageSize);
});

const whenBadgeLabel = (days: number): string => {
    if (days === 0) return "Today";
    if (days < 0) return `${Math.abs(days)}d overdue`;
    return `In ${days}d`;
};
</script>

<template>
    <div
        v-if="open"
        class="fixed inset-0 z-50 flex items-center justify-center bg-slate-950/60 backdrop-blur-[1px] p-4"
    >
        <div
            class="w-full max-w-2xl rounded-2xl border border-slate-200 bg-white shadow-2xl overflow-hidden"
        >
            <div
                class="flex items-center justify-between gap-3 px-5 py-4 bg-gradient-to-r from-[#650d1b] via-slate-900 to-slate-950 text-white"
            >
                <div class="flex items-center gap-3">
                    <div
                        class="w-9 h-9 rounded-xl bg-amber-400/20 border border-amber-300/30 flex items-center justify-center shrink-0"
                    >
                        <Bell class="w-5 h-5 text-amber-300" />
                    </div>
                    <div>
                        <h3 class="text-sm font-bold">
                            Upcoming Employee Anniversaries, Birthdays &amp; HR Alerts
                        </h3>
                        <p class="text-[11px] text-white/75">
                            Next {{ leadDays }} days · {{ counts.total }} event(s) in your authorized scope
                        </p>
                    </div>
                </div>
                <button
                    type="button"
                    class="text-white/75 hover:text-white p-1 rounded-md hover:bg-white/10 transition"
                    title="Close popup"
                    @click="emit('close')"
                >
                    <X class="w-4 h-4" />
                </button>
            </div>

            <div class="p-5 space-y-4 text-xs">
                <div class="grid grid-cols-2 sm:grid-cols-4 gap-2.5">
                    <div class="rounded-xl border border-emerald-200 bg-emerald-50/70 p-2.5">
                        <p class="text-[11px] text-emerald-800 font-medium">Anniversaries</p>
                        <p class="text-xl font-extrabold font-mono text-emerald-900">
                            {{ counts.anniversary }}
                        </p>
                    </div>
                    <div class="rounded-xl border border-sky-200 bg-sky-50/70 p-2.5">
                        <p class="text-[11px] text-sky-800 font-medium">Birthdays</p>
                        <p class="text-xl font-extrabold font-mono text-sky-900">
                            {{ counts.birthday }}
                        </p>
                    </div>
                    <div class="rounded-xl border border-amber-200 bg-amber-50/70 p-2.5">
                        <p class="text-[11px] text-amber-800 font-medium">Probations</p>
                        <p class="text-xl font-extrabold font-mono text-amber-900">
                            {{ counts.probation }}
                        </p>
                    </div>
                    <div class="rounded-xl border border-rose-200 bg-rose-50/70 p-2.5">
                        <p class="text-[11px] text-rose-800 font-medium">Contracts</p>
                        <p class="text-xl font-extrabold font-mono text-rose-900">
                            {{ counts.contract }}
                        </p>
                    </div>
                </div>

                <div class="max-h-72 overflow-y-auto divide-y rounded-xl border border-slate-200">
                    <div
                        v-for="item in pagedModalItems"
                        :key="item.id_key"
                        class="px-3.5 py-2.5 flex flex-wrap items-center justify-between gap-2 hover:bg-slate-50 transition"
                    >
                        <div class="flex items-center gap-2.5 min-w-0">
                            <Award
                                v-if="item.category === 'anniversary'"
                                class="w-4 h-4 text-emerald-600 shrink-0"
                            />
                            <Cake
                                v-else-if="item.category === 'birthday'"
                                class="w-4 h-4 text-sky-600 shrink-0"
                            />
                            <Clock
                                v-else-if="item.category === 'probation'"
                                class="w-4 h-4 text-amber-600 shrink-0"
                            />
                            <FileWarning
                                v-else
                                class="w-4 h-4 text-rose-600 shrink-0"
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
                                    {{ item.milestone_detail }} · {{ item.department }} ({{ item.legal_entity }})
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

                <!-- Modal Pagination Bar -->
                <div
                    v-if="modalTotalPages > 1"
                    class="flex items-center justify-between text-[11px] text-slate-600"
                >
                    <span>
                        Page <strong>{{ modalPage }}</strong> of <strong>{{ modalTotalPages }}</strong> ({{ items.length }} events)
                    </span>
                    <div class="flex items-center gap-1.5">
                        <Button
                            size="sm"
                            variant="outline"
                            class="h-7 px-2.5 text-xs"
                            :disabled="modalPage <= 1"
                            @click="modalPage--"
                        >
                            Prev
                        </Button>
                        <Button
                            size="sm"
                            variant="outline"
                            class="h-7 px-2.5 text-xs"
                            :disabled="modalPage >= modalTotalPages"
                            @click="modalPage++"
                        >
                            Next
                        </Button>
                    </div>
                </div>

                <div class="flex flex-wrap items-center justify-between gap-2 pt-2 border-t">
                    <Link
                        v-if="canManageSettings"
                        href="/administration/settings?tab=milestone-alerts"
                        class="text-blue-700 hover:underline font-semibold"
                    >
                        Configure Email &amp; Alert Rules →
                    </Link>
                    <span v-else class="text-[11px] text-slate-400">
                        Managed in Site Settings
                    </span>
                    <div class="flex items-center gap-2">
                        <Button size="sm" variant="outline" @click="emit('close')">
                            Close
                        </Button>
                        <Button size="sm" @click="emit('dismissToday')">
                            Dismiss for Today
                        </Button>
                    </div>
                </div>
            </div>
        </div>
    </div>
</template>
