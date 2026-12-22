<script setup lang="ts">
import { useDateTimeFormat } from "@/composables/useDateTimeFormat";
import { Button } from "@/components/ui/button";
import { Badge } from "@/components/ui/badge";
import { Card, CardContent, CardHeader, CardTitle } from "@/components/ui/card";

export interface FormattedLoginEntry {
    id: number;
    user_name: string;
    email_attempted: string;
    auth_method_label: string;
    status: string;
    status_label: string;
    failure_reason: string | null;
    ip_address: string;
    device_summary: string;
    location_summary: string | null;
    summary: string;
    logged_at: string;
}

export interface FormattedSecurityEvent {
    id: number;
    ref_number: string;
    event_type: string;
    event_label: string;
    severity: string;
    actor_name: string;
    actor_email: string | null;
    summary: string;
    details: Array<{ label: string; value: string }>;
    where_path: string | null;
    ip_address: string;
    device_summary: string;
    occurred_at: string;
}

interface Paginator<T> {
    data: T[];
    current_page: number;
    last_page: number;
    total: number;
}

const props = defineProps<{
    loginLogs: Paginator<FormattedLoginEntry>;
    securityEvents: Paginator<FormattedSecurityEvent>;
    canDeleteLogs?: boolean;
    selectedLoginIds: number[];
    selectedSecurityIds: number[];
}>();

const emit = defineEmits<{
    (e: "update:selectedLoginIds", ids: number[]): void;
    (e: "update:selectedSecurityIds", ids: number[]): void;
    (
        e: "delete-selected",
        dataset: "login" | "security",
        ids?: number[],
    ): void;
    (e: "open-purge", dataset: "login" | "security"): void;
    (e: "go-page", param: string, page: number): void;
}>();

const { formatDateTime } = useDateTimeFormat();

const isAllLoginSelected = (): boolean =>
    props.loginLogs.data.length > 0 &&
    props.loginLogs.data.every((r) => props.selectedLoginIds.includes(r.id));

const toggleAllLogin = (checked: boolean): void => {
    emit(
        "update:selectedLoginIds",
        checked ? props.loginLogs.data.map((r) => r.id) : [],
    );
};

const toggleLoginId = (id: number, checked: boolean): void => {
    const next = checked
        ? Array.from(new Set([...props.selectedLoginIds, id]))
        : props.selectedLoginIds.filter((x) => x !== id);
    emit("update:selectedLoginIds", next);
};

const isAllSecuritySelected = (): boolean =>
    props.securityEvents.data.length > 0 &&
    props.securityEvents.data.every((r) =>
        props.selectedSecurityIds.includes(r.id),
    );

const toggleAllSecurity = (checked: boolean): void => {
    emit(
        "update:selectedSecurityIds",
        checked ? props.securityEvents.data.map((r) => r.id) : [],
    );
};

const toggleSecurityId = (id: number, checked: boolean): void => {
    const next = checked
        ? Array.from(new Set([...props.selectedSecurityIds, id]))
        : props.selectedSecurityIds.filter((x) => x !== id);
    emit("update:selectedSecurityIds", next);
};
</script>

<template>
    <Card>
        <CardHeader>
            <CardTitle class="text-base">
                Authentication Login History ({{ loginLogs.total }}) &amp;
                Security Alerts ({{ securityEvents.total }})
            </CardTitle>
        </CardHeader>
        <CardContent class="grid grid-cols-1 lg:grid-cols-2 gap-6 text-xs">
            <!-- LOGIN HISTORY -->
            <div class="space-y-2.5">
                <div
                    class="flex flex-wrap items-center justify-between gap-2 pb-1.5 border-b border-slate-100"
                >
                    <p class="font-semibold text-slate-800 text-sm">
                        Sign-In Activity
                    </p>
                    <div v-if="canDeleteLogs" class="flex items-center gap-2">
                        <label
                            class="inline-flex items-center gap-1.5 cursor-pointer text-slate-700"
                        >
                            <input
                                type="checkbox"
                                :checked="isAllLoginSelected()"
                                @change="
                                    toggleAllLogin(
                                        ($event.target as HTMLInputElement)
                                            .checked,
                                    )
                                "
                            />
                            <span>Select All</span>
                        </label>
                        <Button
                            v-if="selectedLoginIds.length > 0"
                            size="sm"
                            variant="destructive"
                            class="h-6 px-2 text-[11px]"
                            @click="emit('delete-selected', 'login')"
                        >
                            Delete ({{ selectedLoginIds.length }})
                        </Button>
                        <Button
                            size="sm"
                            variant="outline"
                            class="h-6 px-2 text-[11px] border-red-300 text-red-700"
                            @click="emit('open-purge', 'login')"
                        >
                            Clear
                        </Button>
                    </div>
                </div>

                <div
                    v-if="loginLogs.data.length === 0"
                    class="p-6 text-center text-slate-500 rounded-lg border bg-slate-50"
                >
                    No login history entries match your filters.
                </div>

                <div
                    v-for="l in loginLogs.data"
                    :key="l.id"
                    class="p-3 rounded-lg bg-slate-50 border border-slate-200 space-y-1.5"
                >
                    <div class="flex items-start justify-between gap-2">
                        <div class="flex items-start gap-2 min-w-0">
                            <input
                                v-if="canDeleteLogs"
                                type="checkbox"
                                class="mt-0.5"
                                :checked="selectedLoginIds.includes(l.id)"
                                @change="
                                    toggleLoginId(
                                        l.id,
                                        ($event.target as HTMLInputElement)
                                            .checked,
                                    )
                                "
                            />
                            <div class="min-w-0">
                                <p class="font-semibold text-slate-900">
                                    {{ l.user_name }}
                                    <span
                                        class="font-normal text-slate-500 ml-1"
                                    >
                                        ({{ l.email_attempted }})
                                    </span>
                                </p>
                                <p class="text-[11px] text-slate-700 mt-0.5">
                                    {{ l.summary }}
                                </p>
                            </div>
                        </div>
                        <div class="flex items-center gap-2 shrink-0">
                            <Badge
                                :variant="
                                    l.status === 'success'
                                        ? 'default'
                                        : 'destructive'
                                "
                            >
                                {{ l.status_label }}
                            </Badge>
                            <button
                                v-if="canDeleteLogs"
                                type="button"
                                class="text-red-600 hover:underline font-medium"
                                @click="
                                    emit('delete-selected', 'login', [l.id])
                                "
                            >
                                Delete
                            </button>
                        </div>
                    </div>

                    <div
                        class="flex flex-wrap items-center gap-x-3 gap-y-1 text-[11px] text-slate-500 pl-5"
                    >
                        <span class="font-mono">{{
                            formatDateTime(l.logged_at)
                        }}</span>
                        <span>· {{ l.device_summary }}</span>
                        <span>· IP: <span class="font-mono">{{ l.ip_address }}</span></span>
                        <span v-if="l.location_summary">
                            · {{ l.location_summary }}
                        </span>
                    </div>
                    <p
                        v-if="l.failure_reason"
                        class="text-[11px] text-red-700 pl-5"
                    >
                        Reason: {{ l.failure_reason }}
                    </p>
                </div>

                <div
                    class="flex items-center justify-between pt-1 text-[11px] text-slate-500"
                >
                    <span>
                        Page {{ loginLogs.current_page }} of
                        {{ loginLogs.last_page }}
                    </span>
                    <div class="flex gap-1.5">
                        <Button
                            size="sm"
                            variant="outline"
                            class="h-6 px-2"
                            :disabled="loginLogs.current_page <= 1"
                            @click="
                                emit(
                                    'go-page',
                                    'login_page',
                                    loginLogs.current_page - 1,
                                )
                            "
                        >
                            Prev
                        </Button>
                        <Button
                            size="sm"
                            variant="outline"
                            class="h-6 px-2"
                            :disabled="
                                loginLogs.current_page >= loginLogs.last_page
                            "
                            @click="
                                emit(
                                    'go-page',
                                    'login_page',
                                    loginLogs.current_page + 1,
                                )
                            "
                        >
                            Next
                        </Button>
                    </div>
                </div>
            </div>

            <!-- SECURITY EVENTS -->
            <div class="space-y-2.5">
                <div
                    class="flex flex-wrap items-center justify-between gap-2 pb-1.5 border-b border-slate-100"
                >
                    <p class="font-semibold text-slate-800 text-sm">
                        Security &amp; Governance Alerts
                    </p>
                    <div v-if="canDeleteLogs" class="flex items-center gap-2">
                        <label
                            class="inline-flex items-center gap-1.5 cursor-pointer text-slate-700"
                        >
                            <input
                                type="checkbox"
                                :checked="isAllSecuritySelected()"
                                @change="
                                    toggleAllSecurity(
                                        ($event.target as HTMLInputElement)
                                            .checked,
                                    )
                                "
                            />
                            <span>Select All</span>
                        </label>
                        <Button
                            v-if="selectedSecurityIds.length > 0"
                            size="sm"
                            variant="destructive"
                            class="h-6 px-2 text-[11px]"
                            @click="emit('delete-selected', 'security')"
                        >
                            Delete ({{ selectedSecurityIds.length }})
                        </Button>
                        <Button
                            size="sm"
                            variant="outline"
                            class="h-6 px-2 text-[11px] border-red-300 text-red-700"
                            @click="emit('open-purge', 'security')"
                        >
                            Clear
                        </Button>
                    </div>
                </div>

                <div
                    v-if="securityEvents.data.length === 0"
                    class="p-6 text-center text-slate-500 rounded-lg border bg-slate-50"
                >
                    No security events recorded for this filter.
                </div>

                <div
                    v-for="e in securityEvents.data"
                    :key="e.id"
                    class="p-3 rounded-lg bg-red-50/50 border border-red-200/80 space-y-2"
                >
                    <div class="flex items-start justify-between gap-2">
                        <div class="flex items-start gap-2 min-w-0">
                            <input
                                v-if="canDeleteLogs"
                                type="checkbox"
                                class="mt-0.5"
                                :checked="selectedSecurityIds.includes(e.id)"
                                @change="
                                    toggleSecurityId(
                                        e.id,
                                        ($event.target as HTMLInputElement)
                                            .checked,
                                    )
                                "
                            />
                            <div class="min-w-0 space-y-0.5">
                                <div class="flex flex-wrap items-center gap-1.5">
                                    <span class="font-semibold text-slate-900">
                                        {{ e.event_label }}
                                    </span>
                                    <Badge
                                        variant="outline"
                                        class="font-mono text-[10px] bg-white"
                                    >
                                        {{ e.ref_number }}
                                    </Badge>
                                </div>
                                <p class="text-[11px] text-slate-800">
                                    {{ e.summary }}
                                </p>
                            </div>
                        </div>

                        <div class="flex items-center gap-2 shrink-0">
                            <Badge
                                :variant="
                                    e.severity === 'low'
                                        ? 'secondary'
                                        : 'destructive'
                                "
                            >
                                {{ e.severity }}
                            </Badge>
                            <button
                                v-if="canDeleteLogs"
                                type="button"
                                class="text-red-600 hover:underline font-medium"
                                @click="
                                    emit('delete-selected', 'security', [e.id])
                                "
                            >
                                Delete
                            </button>
                        </div>
                    </div>

                    <div
                        v-if="e.details.length > 0"
                        class="flex flex-wrap gap-1.5 pl-5"
                    >
                        <span
                            v-for="(det, idx) in e.details"
                            :key="idx"
                            class="px-2 py-0.5 rounded bg-white border border-red-100 text-[10px] text-slate-700"
                        >
                            <strong>{{ det.label }}:</strong> {{ det.value }}
                        </span>
                    </div>

                    <div
                        class="flex flex-wrap items-center gap-x-3 gap-y-1 text-[11px] text-slate-500 pl-5"
                    >
                        <span class="font-mono">{{
                            formatDateTime(e.occurred_at)
                        }}</span>
                        <span v-if="e.where_path">· {{ e.where_path }}</span>
                        <span>· {{ e.device_summary }}</span>
                        <span>· IP: <span class="font-mono">{{ e.ip_address }}</span></span>
                    </div>
                </div>

                <div
                    class="flex items-center justify-between pt-1 text-[11px] text-slate-500"
                >
                    <span>
                        Page {{ securityEvents.current_page }} of
                        {{ securityEvents.last_page }}
                    </span>
                    <div class="flex gap-1.5">
                        <Button
                            size="sm"
                            variant="outline"
                            class="h-6 px-2"
                            :disabled="securityEvents.current_page <= 1"
                            @click="
                                emit(
                                    'go-page',
                                    'sec_page',
                                    securityEvents.current_page - 1,
                                )
                            "
                        >
                            Prev
                        </Button>
                        <Button
                            size="sm"
                            variant="outline"
                            class="h-6 px-2"
                            :disabled="
                                securityEvents.current_page >=
                                securityEvents.last_page
                            "
                            @click="
                                emit(
                                    'go-page',
                                    'sec_page',
                                    securityEvents.current_page + 1,
                                )
                            "
                        >
                            Next
                        </Button>
                    </div>
                </div>
            </div>
        </CardContent>
    </Card>
</template>
