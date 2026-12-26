<script setup lang="ts">
import { ref } from "vue";
import { Link, router } from "@inertiajs/vue3";
import AppLayout from "@/Layouts/AppLayout.vue";
import EssChangeRequestsCard, {
    type EssChangeRequestItem,
} from "@/components/Approvals/EssChangeRequestsCard.vue";
import OnboardingIntakesApprovalCard, {
    type OnboardingIntakeApprovalRow,
} from "@/components/Approvals/OnboardingIntakesApprovalCard.vue";
import { useDateTimeFormat } from "@/composables/useDateTimeFormat";
import {
    Card,
    CardContent,
    CardDescription,
    CardHeader,
    CardTitle,
} from "@/components/ui/card";
import { Badge } from "@/components/ui/badge";
import { Button } from "@/components/ui/button";
import { Input } from "@/components/ui/input";

interface Paginated<T> {
    data: T[];
    current_page: number;
    last_page: number;
    total: number;
    links: Array<{ url: string | null; label: string; active: boolean }>;
}

defineProps<{
    isHrOrGlobalApprover?: boolean;
    directReportsCount?: number | null;
    essFilters?: { ess_status?: string; ess_q?: string };
    essChangeRequests?: Paginated<EssChangeRequestItem> | null;
    intakeFilters?: { intake_status?: string; intake_q?: string };
    pendingOnboardingIntakes?: Paginated<OnboardingIntakeApprovalRow> | null;
    instances: Paginated<{
        id: number;
        uuid: string;
        subject_type: string;
        subject_id: number;
        current_step_order: number;
        status: string;
        workflow_name: string;
        module: string;
        initiator_name: string | null;
        active_step_name: string | null;
    }>;
    pendingLeaves: Paginated<{
        uuid: string;
        start_date: string;
        end_date: string;
        total_days: string;
        employee_number: string;
        first_name: string;
        last_name: string | null;
        leave_type_name: string;
    }>;
    pendingExpenses: Paginated<{
        uuid: string;
        claim_number: string;
        total_claimed_amount: string;
        employee_number: string;
        first_name: string;
        last_name: string | null;
    }>;
    notifications: Paginated<{
        id: number;
        title: string;
        body: string;
        sent_at: string;
    }>;
}>();

const { formatDate, formatDateTime } = useDateTimeFormat();
const commentsByUuid = ref<Record<string, string>>({});

const act = (uuid: string, decision: "approved" | "rejected"): void => {
    router.post(`/approvals/${uuid}/act`, {
        decision,
        comments: commentsByUuid.value[uuid] || null,
    });
};
</script>

<template>
    <AppLayout>
        <div class="space-y-5 sm:space-y-6 min-w-0">
            <div
                class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-2"
            >
                <div class="min-w-0">
                    <h1
                        class="text-xl sm:text-2xl font-bold tracking-tight text-slate-900 break-words"
                    >
                        Unified Approvals Inbox &amp; Alerts
                    </h1>
                    <p
                        class="text-xs sm:text-sm text-slate-500 break-words mt-0.5"
                    >
                        {{
                            isHrOrGlobalApprover
                                ? "Entity & Global HR approval queue across ESS changes, onboarding packets, leave, expense, and lifecycle workflows."
                                : `Direct-Report Manager Queue (${directReportsCount ?? 0} assigned direct report(s) + active delegations).`
                        }}
                    </p>
                </div>
            </div>

            <!-- Dedicated ESS Change Requests Approval Queue -->
            <EssChangeRequestsCard
                v-if="essChangeRequests"
                :ess-change-requests="essChangeRequests"
                :ess-filters="essFilters"
                :is-hr-or-global-approver="isHrOrGlobalApprover"
            />

            <!-- Dedicated Onboarding Packet Review & Approval Queue -->
            <OnboardingIntakesApprovalCard
                v-if="pendingOnboardingIntakes"
                :pending-onboarding-intakes="pendingOnboardingIntakes"
                :intake-filters="intakeFilters"
            />

            <div class="grid grid-cols-1 lg:grid-cols-3 gap-5 sm:gap-6 min-w-0">
                <Card class="lg:col-span-2 min-w-0 overflow-hidden">
                    <CardHeader>
                        <CardTitle class="text-base"
                            >Workflow Approval Queue ({{
                                instances.total
                            }})</CardTitle
                        >
                        <CardDescription
                            >Page {{ instances.current_page }} of
                            {{ instances.last_page }} · Every decision records
                            actor attribution and automatic delegation
                            tracking.</CardDescription
                        >
                    </CardHeader>
                    <CardContent class="space-y-4 text-xs">
                        <div
                            v-for="inst in instances.data"
                            :key="inst.uuid"
                            class="p-3 rounded border bg-slate-50 flex flex-col gap-2.5 min-w-0"
                        >
                            <div
                                class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-2"
                            >
                                <div class="min-w-0">
                                    <p
                                        class="font-semibold text-sm text-slate-900 break-words"
                                    >
                                        {{ inst.workflow_name }}
                                        <span class="text-slate-400"
                                            >({{ inst.subject_type }} #{{
                                                inst.subject_id
                                            }})</span
                                        >
                                    </p>
                                    <p class="text-slate-600 break-words">
                                        Initiated by:
                                        {{ inst.initiator_name ?? "System" }} ·
                                        Active Step:
                                        <strong>{{
                                            inst.active_step_name ?? "Completed"
                                        }}</strong>
                                    </p>
                                </div>
                                <Badge
                                    class="w-fit shrink-0"
                                    :variant="
                                        inst.status === 'approved'
                                            ? 'default'
                                            : 'secondary'
                                    "
                                    >{{ inst.status }}</Badge
                                >
                            </div>

                            <div
                                v-if="inst.status === 'in_progress'"
                                class="flex flex-col sm:flex-row items-stretch sm:items-center gap-2"
                            >
                                <Input
                                    v-model="commentsByUuid[inst.uuid]"
                                    placeholder="Optional decision notes / delegation comment..."
                                    class="h-9 sm:h-8 text-xs bg-white flex-1 min-w-0"
                                />
                                <div
                                    class="grid grid-cols-2 sm:flex sm:items-center gap-2 shrink-0"
                                >
                                    <Button
                                        size="sm"
                                        class="w-full sm:w-auto"
                                        @click="act(inst.uuid, 'approved')"
                                        >Approve</Button
                                    >
                                    <Button
                                        size="sm"
                                        variant="destructive"
                                        class="w-full sm:w-auto"
                                        @click="act(inst.uuid, 'rejected')"
                                        >Reject</Button
                                    >
                                </div>
                            </div>
                        </div>

                        <div
                            v-if="instances.last_page > 1"
                            class="flex flex-wrap gap-1 pt-1"
                        >
                            <template
                                v-for="(lnk, i) in instances.links"
                                :key="i"
                            >
                                <Link
                                    v-if="lnk.url"
                                    :href="lnk.url"
                                    class="px-2.5 py-1.5 sm:py-1 rounded border"
                                    :class="
                                        lnk.active
                                            ? 'bg-slate-900 text-white'
                                            : 'bg-white text-slate-700 hover:bg-slate-100'
                                    "
                                    v-html="lnk.label"
                                />
                            </template>
                        </div>

                        <div
                            v-if="pendingLeaves.total > 0"
                            class="border-t pt-3 space-y-2"
                        >
                            <p class="font-semibold text-slate-800">
                                Pending Leave Requests ({{
                                    pendingLeaves.total
                                }})
                            </p>
                            <div
                                v-for="lv in pendingLeaves.data"
                                :key="lv.uuid"
                                class="p-2.5 rounded border bg-amber-50/40 flex flex-col sm:flex-row sm:items-center justify-between gap-2 min-w-0"
                            >
                                <span class="min-w-0 break-words"
                                    ><strong
                                        >{{ lv.first_name }}
                                        {{ lv.last_name ?? "" }}</strong
                                    >
                                    ({{ lv.employee_number }}) ·
                                    {{ lv.leave_type_name }} ({{
                                        formatDate(lv.start_date)
                                    }}
                                    → {{ formatDate(lv.end_date) }},
                                    {{ lv.total_days }}d)</span
                                >
                                <div
                                    class="grid grid-cols-2 sm:flex sm:items-center gap-1.5 shrink-0"
                                >
                                    <Button
                                        size="sm"
                                        class="w-full sm:w-auto"
                                        @click="
                                            router.post(
                                                `/leave-attendance/requests/${lv.uuid}/decide`,
                                                { decision: 'approved' },
                                            )
                                        "
                                        >Approve</Button
                                    >
                                    <Button
                                        size="sm"
                                        variant="outline"
                                        class="w-full sm:w-auto"
                                        @click="
                                            router.post(
                                                `/leave-attendance/requests/${lv.uuid}/decide`,
                                                { decision: 'rejected' },
                                            )
                                        "
                                        >Reject</Button
                                    >
                                </div>
                            </div>
                            <div
                                v-if="pendingLeaves.last_page > 1"
                                class="flex flex-wrap gap-1 pt-1"
                            >
                                <template
                                    v-for="(lnk, i) in pendingLeaves.links"
                                    :key="i"
                                >
                                    <Link
                                        v-if="lnk.url"
                                        :href="lnk.url"
                                        class="px-2.5 py-1 rounded border"
                                        :class="
                                            lnk.active
                                                ? 'bg-slate-900 text-white'
                                                : 'bg-white text-slate-700'
                                        "
                                        v-html="lnk.label"
                                    />
                                </template>
                            </div>
                        </div>

                        <div
                            v-if="pendingExpenses.total > 0"
                            class="border-t pt-3 space-y-2"
                        >
                            <p class="font-semibold text-slate-800">
                                Pending Expense Claims ({{
                                    pendingExpenses.total
                                }})
                            </p>
                            <div
                                v-for="exp in pendingExpenses.data"
                                :key="exp.uuid"
                                class="p-2.5 rounded border bg-blue-50/40 flex flex-col sm:flex-row sm:items-center justify-between gap-2 min-w-0"
                            >
                                <span class="min-w-0 break-words"
                                    ><strong>{{ exp.claim_number }}</strong> —
                                    {{ exp.first_name }}
                                    {{ exp.last_name ?? "" }} ({{
                                        exp.employee_number
                                    }}) · {{ exp.total_claimed_amount }}</span
                                >
                                <Link href="/talent-expenses" class="shrink-0"
                                    ><Button
                                        size="sm"
                                        variant="outline"
                                        class="w-full sm:w-auto"
                                        >Review Claim</Button
                                    ></Link
                                >
                            </div>
                            <div
                                v-if="pendingExpenses.last_page > 1"
                                class="flex flex-wrap gap-1 pt-1"
                            >
                                <template
                                    v-for="(lnk, i) in pendingExpenses.links"
                                    :key="i"
                                >
                                    <Link
                                        v-if="lnk.url"
                                        :href="lnk.url"
                                        class="px-2.5 py-1 rounded border"
                                        :class="
                                            lnk.active
                                                ? 'bg-slate-900 text-white'
                                                : 'bg-white text-slate-700'
                                        "
                                        v-html="lnk.label"
                                    />
                                </template>
                            </div>
                        </div>

                        <div
                            v-if="
                                instances.total === 0 &&
                                pendingLeaves.total === 0 &&
                                pendingExpenses.total === 0
                            "
                            class="text-slate-500 py-6 text-center space-y-2"
                        >
                            <p>
                                No workflow instances or pending leave/expense
                                items queued right now.
                            </p>
                        </div>
                    </CardContent>
                </Card>

                <Card class="min-w-0 overflow-hidden">
                    <CardHeader class="flex flex-row items-center justify-between gap-2"><CardTitle class="text-base">In-App Notifications ({{ notifications.total }})</CardTitle><button v-if="notifications.total > 0" type="button" class="rounded border border-slate-300 bg-white px-2 py-1 text-xs font-medium text-slate-700 hover:bg-slate-50" @click="router.post('/approvals/notifications/clear', {}, { preserveScroll: true })">Clear All</button></CardHeader>
                    <CardContent class="space-y-2 text-xs">
                        <div
                            v-for="n in notifications.data"
                            :key="n.id"
                            class="p-2.5 rounded border bg-amber-50/60 break-words"
                        >
                            <div class="flex items-start justify-between gap-2"><p class="font-semibold text-slate-900">{{ n.title }}</p><button type="button" class="shrink-0 rounded px-1.5 py-0.5 text-[11px] text-slate-500 hover:bg-slate-200/70 hover:text-slate-900" @click="router.post(`/approvals/notifications/${n.id}/dismiss`, {}, { preserveScroll: true })">Clear</button></div>
                            <p class="text-slate-600 mt-0.5">{{ n.body }}</p>
                            <p
                                v-if="n.sent_at"
                                class="text-[10px] text-slate-400 mt-1 font-mono"
                            >
                                {{ formatDateTime(n.sent_at) }}
                            </p>
                        </div>
                        <p
                            v-if="notifications.total === 0"
                            class="text-slate-400 py-4 text-center"
                        >
                            No notifications yet.
                        </p>
                        <div
                            v-if="notifications.last_page > 1"
                            class="flex flex-wrap gap-1 pt-1"
                        >
                            <template
                                v-for="(lnk, i) in notifications.links"
                                :key="i"
                            >
                                <Link
                                    v-if="lnk.url"
                                    :href="lnk.url"
                                    class="px-2.5 py-1 rounded border"
                                    :class="
                                        lnk.active
                                            ? 'bg-slate-900 text-white'
                                            : 'bg-white text-slate-700'
                                    "
                                    v-html="lnk.label"
                                />
                            </template>
                        </div>
                    </CardContent>
                </Card>
            </div>
        </div>
    </AppLayout>
</template>
