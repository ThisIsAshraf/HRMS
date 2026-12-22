<script setup lang="ts">
import { ref } from "vue";
import { Link } from "@inertiajs/vue3";
import {
    ArrowRight,
    Clock,
    ExternalLink,
    Eye,
    Globe,
    MapPin,
    ShieldAlert,
    User as UserIcon,
} from "@lucide/vue";
import { useDateTimeFormat } from "@/composables/useDateTimeFormat";
import { Button } from "@/components/ui/button";
import { Badge } from "@/components/ui/badge";
import { Card, CardContent, CardHeader, CardTitle } from "@/components/ui/card";

export interface FormattedAuditChange {
    field: string;
    before: string;
    after: string;
}

export interface FormattedAuditEntry {
    id: number;
    ref_number: string;
    action: string;
    action_label: string;
    action_tone: string;
    module: string;
    where_location: string;
    actor_name: string;
    actor_email: string | null;
    actor_role: string;
    target_type_label: string;
    target_label: string;
    target_sublabel: string | null;
    target_url: string | null;
    entity_display: string;
    summary: string;
    changes: FormattedAuditChange[];
    ip_address: string;
    device_summary: string;
    occurred_at: string;
}

export interface FormattedDataAccessEntry {
    id: number;
    ref_number: string;
    action_label: string;
    module: string;
    actor_name: string;
    actor_email: string | null;
    actor_role: string;
    target_label: string;
    target_sublabel: string | null;
    target_url: string | null;
    entity_display: string;
    summary: string;
    ip_address: string;
    accessed_at: string;
}

interface Paginator<T> {
    data: T[];
    current_page: number;
    last_page: number;
    total: number;
}

const props = defineProps<{
    auditLogs: Paginator<FormattedAuditEntry>;
    dataAccessLogs: Paginator<FormattedDataAccessEntry>;
    canDeleteLogs?: boolean;
    selectedAuditIds: number[];
    selectedAccessIds: number[];
}>();

const emit = defineEmits<{
    (e: "update:selectedAuditIds", ids: number[]): void;
    (e: "update:selectedAccessIds", ids: number[]): void;
    (e: "delete-selected", dataset: "audit" | "access", ids?: number[]): void;
    (e: "open-purge", dataset: "audit" | "access"): void;
    (e: "go-page", param: string, page: number): void;
}>();

const { formatDateTime } = useDateTimeFormat();
const viewMode = ref<"changes" | "pii" | "both">("changes");
const expandedIds = ref<Record<number, boolean>>({});

const toneBadgeClass = (tone: string): string => {
    if (tone === "create")
        return "bg-emerald-100 text-emerald-800 border-emerald-200";
    if (tone === "delete") return "bg-red-100 text-red-800 border-red-200";
    if (tone === "approval")
        return "bg-indigo-100 text-indigo-800 border-indigo-200";
    if (tone === "update") return "bg-blue-100 text-blue-800 border-blue-200";
    return "bg-slate-100 text-slate-800 border-slate-200";
};

const isAllAuditSelected = (): boolean =>
    props.auditLogs.data.length > 0 &&
    props.auditLogs.data.every((r) => props.selectedAuditIds.includes(r.id));

const toggleAllAudit = (checked: boolean): void => {
    emit(
        "update:selectedAuditIds",
        checked ? props.auditLogs.data.map((r) => r.id) : [],
    );
};

const toggleAuditId = (id: number, checked: boolean): void => {
    const next = checked
        ? Array.from(new Set([...props.selectedAuditIds, id]))
        : props.selectedAuditIds.filter((x) => x !== id);
    emit("update:selectedAuditIds", next);
};

const isAllAccessSelected = (): boolean =>
    props.dataAccessLogs.data.length > 0 &&
    props.dataAccessLogs.data.every((r) =>
        props.selectedAccessIds.includes(r.id),
    );

const toggleAllAccess = (checked: boolean): void => {
    emit(
        "update:selectedAccessIds",
        checked ? props.dataAccessLogs.data.map((r) => r.id) : [],
    );
};

const toggleAccessId = (id: number, checked: boolean): void => {
    const next = checked
        ? Array.from(new Set([...props.selectedAccessIds, id]))
        : props.selectedAccessIds.filter((x) => x !== id);
    emit("update:selectedAccessIds", next);
};

const visibleChanges = (entry: FormattedAuditEntry): FormattedAuditChange[] => {
    if (expandedIds.value[entry.id] || entry.changes.length <= 4) {
        return entry.changes;
    }
    return entry.changes.slice(0, 4);
};
</script>

<template>
    <Card>
        <CardHeader class="pb-3 space-y-3">
            <div class="flex flex-wrap items-center justify-between gap-3">
                <div>
                    <CardTitle class="text-base">
                        Activity &amp; Change Audit Trail
                    </CardTitle>
                    <p class="text-xs text-slate-500 mt-0.5">
                        Clear plain-English history of who changed what, where
                        it happened, what record was affected, and the exact
                        Before → After values.
                    </p>
                </div>
                <div
                    class="inline-flex rounded-lg border border-slate-200 bg-slate-50 p-0.5 text-xs"
                >
                    <button
                        type="button"
                        class="px-3 py-1.5 rounded-md font-medium transition-colors"
                        :class="
                            viewMode === 'changes'
                                ? 'bg-slate-900 text-white'
                                : 'text-slate-700 hover:bg-white'
                        "
                        @click="viewMode = 'changes'"
                    >
                        System Changes ({{ auditLogs.total }})
                    </button>
                    <button
                        type="button"
                        class="px-3 py-1.5 rounded-md font-medium transition-colors"
                        :class="
                            viewMode === 'pii'
                                ? 'bg-slate-900 text-white'
                                : 'text-slate-700 hover:bg-white'
                        "
                        @click="viewMode = 'pii'"
                    >
                        Sensitive Data Views ({{ dataAccessLogs.total }})
                    </button>
                    <button
                        type="button"
                        class="px-3 py-1.5 rounded-md font-medium transition-colors"
                        :class="
                            viewMode === 'both'
                                ? 'bg-slate-900 text-white'
                                : 'text-slate-700 hover:bg-white'
                        "
                        @click="viewMode = 'both'"
                    >
                        Split View
                    </button>
                </div>
            </div>
        </CardHeader>

        <CardContent
            class="grid gap-6 text-xs"
            :class="viewMode === 'both' ? 'grid-cols-1 xl:grid-cols-2' : 'grid-cols-1'"
        >
            <!-- SYSTEM CHANGES & MUTATION AUDIT TRAIL -->
            <div v-if="viewMode === 'changes' || viewMode === 'both'" class="space-y-3">
                <div
                    class="flex flex-wrap items-center justify-between gap-2 pb-2 border-b border-slate-100"
                >
                    <p class="font-semibold text-slate-800 text-sm">
                        Changes &amp; Actions Log ({{ auditLogs.total }})
                    </p>
                    <div v-if="canDeleteLogs" class="flex items-center gap-2">
                        <label
                            class="inline-flex items-center gap-1.5 cursor-pointer text-slate-700"
                        >
                            <input
                                type="checkbox"
                                :checked="isAllAuditSelected()"
                                @change="
                                    toggleAllAudit(
                                        ($event.target as HTMLInputElement)
                                            .checked,
                                    )
                                "
                            />
                            <span>Select All</span>
                        </label>
                        <Button
                            v-if="selectedAuditIds.length > 0"
                            size="sm"
                            variant="destructive"
                            class="h-6 px-2 text-[11px]"
                            @click="emit('delete-selected', 'audit')"
                        >
                            Delete ({{ selectedAuditIds.length }})
                        </Button>
                        <Button
                            size="sm"
                            variant="outline"
                            class="h-6 px-2 text-[11px] border-red-300 text-red-700"
                            @click="emit('open-purge', 'audit')"
                        >
                            Clear
                        </Button>
                    </div>
                </div>

                <div
                    v-if="auditLogs.data.length === 0"
                    class="p-8 text-center text-slate-500 rounded-lg border bg-slate-50"
                >
                    No change records found matching your current search or date
                    filters.
                </div>

                <div
                    v-for="a in auditLogs.data"
                    :key="a.id"
                    class="rounded-lg border border-slate-200 bg-white shadow-sm overflow-hidden"
                >
                    <!-- Header: Action Badge + Plain-English Summary + Ref & When -->
                    <div
                        class="px-3.5 py-2.5 bg-slate-50/90 border-b border-slate-100 flex flex-wrap items-start justify-between gap-2"
                    >
                        <div class="flex items-start gap-2.5 min-w-0 flex-1">
                            <input
                                v-if="canDeleteLogs"
                                type="checkbox"
                                class="mt-1"
                                :checked="selectedAuditIds.includes(a.id)"
                                @change="
                                    toggleAuditId(
                                        a.id,
                                        ($event.target as HTMLInputElement)
                                            .checked,
                                    )
                                "
                            />
                            <div class="min-w-0 space-y-1">
                                <div class="flex flex-wrap items-center gap-1.5">
                                    <span
                                        class="inline-flex items-center px-2 py-0.5 rounded-full border text-[11px] font-semibold"
                                        :class="toneBadgeClass(a.action_tone)"
                                    >
                                        {{ a.action_label }}
                                    </span>
                                    <Badge
                                        variant="outline"
                                        class="font-mono text-[10px] bg-white"
                                    >
                                        {{ a.ref_number }}
                                    </Badge>
                                    <Badge
                                        variant="secondary"
                                        class="text-[10px]"
                                    >
                                        {{ a.module }}
                                    </Badge>
                                </div>
                                <p class="text-xs font-medium text-slate-900 leading-snug">
                                    {{ a.summary }}
                                </p>
                            </div>
                        </div>

                        <div
                            class="flex items-center gap-2.5 shrink-0 text-[11px] text-slate-600"
                        >
                            <span class="inline-flex items-center gap-1 font-mono">
                                <Clock class="w-3 h-3 text-slate-400" />
                                {{ formatDateTime(a.occurred_at) }}
                            </span>
                            <button
                                v-if="canDeleteLogs"
                                type="button"
                                class="text-red-600 hover:underline font-medium"
                                @click="
                                    emit('delete-selected', 'audit', [a.id])
                                "
                            >
                                Delete
                            </button>
                        </div>
                    </div>

                    <!-- Who / Where / Affected Record / Source Strip -->
                    <div
                        class="px-3.5 py-2.5 grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-3 text-[11px] border-b border-slate-100"
                    >
                        <div class="space-y-0.5">
                            <p
                                class="text-[10px] uppercase tracking-wider font-semibold text-slate-400 flex items-center gap-1"
                            >
                                <UserIcon class="w-3 h-3" /> Who Made Change
                            </p>
                            <p class="font-semibold text-slate-900">
                                {{ a.actor_name }}
                            </p>
                            <p class="text-slate-500">
                                {{ a.actor_role
                                }}<template v-if="a.actor_email">
                                    · {{ a.actor_email }}</template
                                >
                            </p>
                        </div>

                        <div class="space-y-0.5">
                            <p
                                class="text-[10px] uppercase tracking-wider font-semibold text-slate-400 flex items-center gap-1"
                            >
                                <ShieldAlert class="w-3 h-3" /> Affected Record
                            </p>
                            <p class="font-semibold text-slate-900">
                                <Link
                                    v-if="a.target_url"
                                    :href="a.target_url"
                                    class="text-blue-700 hover:underline inline-flex items-center gap-1"
                                >
                                    {{ a.target_label }}
                                    <ExternalLink class="w-3 h-3" />
                                </Link>
                                <span v-else>{{ a.target_label }}</span>
                            </p>
                            <p class="text-slate-500">
                                {{ a.target_sublabel || a.target_type_label }}
                            </p>
                        </div>

                        <div class="space-y-0.5">
                            <p
                                class="text-[10px] uppercase tracking-wider font-semibold text-slate-400 flex items-center gap-1"
                            >
                                <MapPin class="w-3 h-3" /> Where / Entity
                            </p>
                            <p class="font-medium text-slate-800">
                                {{ a.where_location }}
                            </p>
                            <p class="text-slate-500">{{ a.entity_display }}</p>
                        </div>

                        <div class="space-y-0.5">
                            <p
                                class="text-[10px] uppercase tracking-wider font-semibold text-slate-400 flex items-center gap-1"
                            >
                                <Globe class="w-3 h-3" /> Source &amp; Device
                            </p>
                            <p class="font-mono text-slate-800">
                                {{ a.ip_address }}
                            </p>
                            <p class="text-slate-500">{{ a.device_summary }}</p>
                        </div>
                    </div>

                    <!-- Structured What Changed (Before -> After) Table -->
                    <div v-if="a.changes.length > 0" class="px-3.5 py-2.5 bg-white">
                        <p
                            class="text-[10px] uppercase tracking-wider font-semibold text-slate-400 mb-1.5"
                        >
                            What Changed ({{ a.changes.length }} field{{
                                a.changes.length === 1 ? "" : "s"
                            }})
                        </p>
                        <div
                            class="overflow-x-auto rounded border border-slate-200"
                        >
                            <table class="w-full text-[11px] text-left">
                                <thead
                                    class="bg-slate-50 text-slate-500 border-b border-slate-200"
                                >
                                    <tr>
                                        <th class="py-1.5 px-2.5 font-semibold w-1/4">
                                            Field
                                        </th>
                                        <th class="py-1.5 px-2.5 font-semibold w-[36%]">
                                            Previous Value (Before)
                                        </th>
                                        <th class="py-1.5 px-1 w-5"></th>
                                        <th class="py-1.5 px-2.5 font-semibold w-[36%]">
                                            New Value (After)
                                        </th>
                                    </tr>
                                </thead>
                                <tbody class="divide-y divide-slate-100">
                                    <tr
                                        v-for="(c, idx) in visibleChanges(a)"
                                        :key="idx"
                                    >
                                        <td
                                            class="py-1.5 px-2.5 font-medium text-slate-800"
                                        >
                                            {{ c.field }}
                                        </td>
                                        <td
                                            class="py-1.5 px-2.5 break-words"
                                            :class="
                                                c.before !== '—'
                                                    ? 'bg-red-50/50 text-red-800'
                                                    : 'text-slate-400'
                                            "
                                        >
                                            {{ c.before }}
                                        </td>
                                        <td
                                            class="py-1.5 px-1 text-center text-slate-400"
                                        >
                                            <ArrowRight class="w-3 h-3 inline" />
                                        </td>
                                        <td
                                            class="py-1.5 px-2.5 break-words font-medium"
                                            :class="
                                                c.after !== '—'
                                                    ? 'bg-emerald-50/60 text-emerald-900'
                                                    : 'text-slate-400'
                                            "
                                        >
                                            {{ c.after }}
                                        </td>
                                    </tr>
                                </tbody>
                            </table>
                        </div>
                        <button
                            v-if="a.changes.length > 4"
                            type="button"
                            class="mt-1.5 text-[11px] font-medium text-blue-700 hover:underline"
                            @click="expandedIds[a.id] = !expandedIds[a.id]"
                        >
                            {{
                                expandedIds[a.id]
                                    ? "Show fewer fields"
                                    : `Show all ${a.changes.length} changed fields`
                            }}
                        </button>
                    </div>
                </div>

                <!-- Pagination -->
                <div
                    class="flex items-center justify-between pt-2 text-[11px] text-slate-600"
                >
                    <span>
                        Page {{ auditLogs.current_page }} of
                        {{ auditLogs.last_page }} ({{ auditLogs.total }} total)
                    </span>
                    <div class="flex gap-1.5">
                        <Button
                            size="sm"
                            variant="outline"
                            class="h-7 px-2.5 text-xs"
                            :disabled="auditLogs.current_page <= 1"
                            @click="
                                emit(
                                    'go-page',
                                    'audit_page',
                                    auditLogs.current_page - 1,
                                )
                            "
                        >
                            Prev
                        </Button>
                        <Button
                            size="sm"
                            variant="outline"
                            class="h-7 px-2.5 text-xs"
                            :disabled="
                                auditLogs.current_page >= auditLogs.last_page
                            "
                            @click="
                                emit(
                                    'go-page',
                                    'audit_page',
                                    auditLogs.current_page + 1,
                                )
                            "
                        >
                            Next
                        </Button>
                    </div>
                </div>
            </div>

            <!-- SENSITIVE PII / BANKING DATA ACCESS LOGS -->
            <div v-if="viewMode === 'pii' || viewMode === 'both'" class="space-y-3">
                <div
                    class="flex flex-wrap items-center justify-between gap-2 pb-2 border-b border-slate-100"
                >
                    <p class="font-semibold text-slate-800 text-sm">
                        Sensitive PII &amp; Banking Access Log ({{
                            dataAccessLogs.total
                        }})
                    </p>
                    <div v-if="canDeleteLogs" class="flex items-center gap-2">
                        <label
                            class="inline-flex items-center gap-1.5 cursor-pointer text-slate-700"
                        >
                            <input
                                type="checkbox"
                                :checked="isAllAccessSelected()"
                                @change="
                                    toggleAllAccess(
                                        ($event.target as HTMLInputElement)
                                            .checked,
                                    )
                                "
                            />
                            <span>Select All</span>
                        </label>
                        <Button
                            v-if="selectedAccessIds.length > 0"
                            size="sm"
                            variant="destructive"
                            class="h-6 px-2 text-[11px]"
                            @click="emit('delete-selected', 'access')"
                        >
                            Delete ({{ selectedAccessIds.length }})
                        </Button>
                        <Button
                            size="sm"
                            variant="outline"
                            class="h-6 px-2 text-[11px] border-red-300 text-red-700"
                            @click="emit('open-purge', 'access')"
                        >
                            Clear
                        </Button>
                    </div>
                </div>

                <div
                    v-if="dataAccessLogs.data.length === 0"
                    class="p-8 text-center text-slate-500 rounded-lg border bg-slate-50"
                >
                    No sensitive PII or banking view logs found for this filter.
                </div>

                <div
                    v-for="d in dataAccessLogs.data"
                    :key="d.id"
                    class="rounded-lg border border-amber-200/80 bg-amber-50/30 p-3.5 space-y-2"
                >
                    <div class="flex flex-wrap items-start justify-between gap-2">
                        <div class="flex items-start gap-2.5 min-w-0 flex-1">
                            <input
                                v-if="canDeleteLogs"
                                type="checkbox"
                                class="mt-1"
                                :checked="selectedAccessIds.includes(d.id)"
                                @change="
                                    toggleAccessId(
                                        d.id,
                                        ($event.target as HTMLInputElement)
                                            .checked,
                                    )
                                "
                            />
                            <div class="space-y-1 min-w-0">
                                <div class="flex flex-wrap items-center gap-1.5">
                                    <span
                                        class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full border border-amber-300 bg-amber-100 text-amber-900 text-[11px] font-semibold"
                                    >
                                        <Eye class="w-3 h-3" />
                                        {{ d.action_label }}
                                    </span>
                                    <Badge
                                        variant="outline"
                                        class="font-mono text-[10px] bg-white"
                                    >
                                        {{ d.ref_number }}
                                    </Badge>
                                    <Badge variant="secondary" class="text-[10px]">
                                        {{ d.module }}
                                    </Badge>
                                </div>
                                <p class="text-xs font-medium text-slate-900">
                                    {{ d.summary }}
                                </p>
                            </div>
                        </div>

                        <div
                            class="flex items-center gap-2.5 shrink-0 text-[11px] text-slate-600"
                        >
                            <span class="font-mono">{{
                                formatDateTime(d.accessed_at)
                            }}</span>
                            <button
                                v-if="canDeleteLogs"
                                type="button"
                                class="text-red-600 hover:underline font-medium"
                                @click="
                                    emit('delete-selected', 'access', [d.id])
                                "
                            >
                                Delete
                            </button>
                        </div>
                    </div>

                    <div
                        class="grid grid-cols-1 sm:grid-cols-3 gap-2 pt-2 border-t border-amber-200/60 text-[11px] text-slate-600"
                    >
                        <div>
                            <span class="text-slate-400 font-semibold">Who:</span>
                            <strong class="text-slate-800 ml-1">{{
                                d.actor_name
                            }}</strong>
                            <span> ({{ d.actor_role }})</span>
                        </div>
                        <div>
                            <span class="text-slate-400 font-semibold"
                                >Whose Record:</span
                            >
                            <Link
                                v-if="d.target_url"
                                :href="d.target_url"
                                class="text-blue-700 hover:underline font-semibold ml-1 inline-flex items-center gap-0.5"
                            >
                                {{ d.target_label }}
                                <ExternalLink class="w-3 h-3" />
                            </Link>
                            <strong v-else class="text-slate-800 ml-1">{{
                                d.target_label
                            }}</strong>
                        </div>
                        <div>
                            <span class="text-slate-400 font-semibold"
                                >Entity &amp; IP:</span
                            >
                            <span class="ml-1">{{ d.entity_display }}</span> ·
                            <span class="font-mono">{{ d.ip_address }}</span>
                        </div>
                    </div>
                </div>

                <!-- Pagination -->
                <div
                    class="flex items-center justify-between pt-2 text-[11px] text-slate-600"
                >
                    <span>
                        Page {{ dataAccessLogs.current_page }} of
                        {{ dataAccessLogs.last_page }} ({{
                            dataAccessLogs.total
                        }}
                        total)
                    </span>
                    <div class="flex gap-1.5">
                        <Button
                            size="sm"
                            variant="outline"
                            class="h-7 px-2.5 text-xs"
                            :disabled="dataAccessLogs.current_page <= 1"
                            @click="
                                emit(
                                    'go-page',
                                    'access_page',
                                    dataAccessLogs.current_page - 1,
                                )
                            "
                        >
                            Prev
                        </Button>
                        <Button
                            size="sm"
                            variant="outline"
                            class="h-7 px-2.5 text-xs"
                            :disabled="
                                dataAccessLogs.current_page >=
                                dataAccessLogs.last_page
                            "
                            @click="
                                emit(
                                    'go-page',
                                    'access_page',
                                    dataAccessLogs.current_page + 1,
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
