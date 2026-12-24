<script setup lang="ts">
import { ref } from "vue";
import { Link, router } from "@inertiajs/vue3";
import { Eye, X } from "@lucide/vue";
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

export interface EssChangeRequestItem {
    id: number;
    uuid: string;
    request_number: string;
    employment_id: number;
    employment_uuid: string;
    employee_number: string;
    employee_name: string;
    legal_entity_code: string;
    category: string;
    action_type: string;
    summary: string;
    status: string;
    rejection_reason: string | null;
    reviewed_by_name: string | null;
    reviewed_at: string | null;
    created_at: string | null;
    changes: Record<string, string>;
    staged_photo_url?: string | null;
}

interface Paginated<T> {
    data: T[];
    current_page: number;
    last_page: number;
    total: number;
    links: Array<{ url: string | null; label: string; active: boolean }>;
}

const props = defineProps<{
    essChangeRequests: Paginated<EssChangeRequestItem>;
    essFilters?: { ess_status?: string; ess_q?: string };
    isHrOrGlobalApprover?: boolean;
}>();

const { formatDateTime } = useDateTimeFormat();

const statusFilter = ref(props.essFilters?.ess_status ?? "pending");
const searchQuery = ref(props.essFilters?.ess_q ?? "");
const reasonByUuid = ref<Record<string, string>>({});
const expandedPhotoByUuid = ref<Record<string, boolean>>({});

const applyFilter = (): void => {
    router.get(
        "/approvals",
        {
            ess_status: statusFilter.value,
            ess_q: searchQuery.value,
        },
        { preserveState: true, preserveScroll: true, replace: true },
    );
};

const approve = (uuid: string): void => {
    router.post(
        `/ess/change-requests/${uuid}/approve`,
        {},
        { preserveScroll: true },
    );
};

const reject = (uuid: string): void => {
    router.post(
        `/ess/change-requests/${uuid}/reject`,
        { reason: reasonByUuid.value[uuid] || "Rejected by HR / Manager" },
        { preserveScroll: true },
    );
};

const removeRequest = (uuid: string, refNo: string): void => {
    if (!confirm(`Delete ESS change request ${refNo}?`)) return;
    router.delete(`/ess/change-requests/${uuid}`, { preserveScroll: true });
};
</script>

<template>
    <Card class="border-slate-300 min-w-0 overflow-hidden">
        <CardHeader class="pb-3 space-y-3">
            <div
                class="flex flex-col lg:flex-row lg:items-center justify-between gap-3"
            >
                <div class="min-w-0">
                    <CardTitle class="text-base">
                        ESS Self-Service Change Requests ({{
                            essChangeRequests.total
                        }})
                    </CardTitle>
                    <CardDescription class="text-xs">
                        Employee contact, address, banking, emergency contact,
                        dependent &amp; employee reference modifications
                        awaiting Global Admin, HR, or Manager approval (Name
                        &amp; Profile Photo update directly).
                    </CardDescription>
                </div>
                <div
                    class="flex flex-col sm:flex-row sm:items-center gap-2 text-xs w-full lg:w-auto"
                >
                    <select
                        v-model="statusFilter"
                        class="h-9 sm:h-8 w-full sm:w-auto rounded-md border border-slate-300 px-2 bg-white"
                        @change="applyFilter"
                    >
                        <option value="pending">Pending Only</option>
                        <option value="approved">Approved</option>
                        <option value="rejected">Rejected</option>
                        <option value="all">All Statuses</option>
                    </select>
                    <form
                        class="flex gap-1.5 w-full sm:w-auto"
                        @submit.prevent="applyFilter"
                    >
                        <Input
                            v-model="searchQuery"
                            placeholder="Search employee or summary..."
                            class="h-9 sm:h-8 flex-1 sm:w-52 min-w-0 text-xs"
                        />
                        <Button
                            type="submit"
                            size="sm"
                            variant="outline"
                            class="h-9 sm:h-8 shrink-0"
                        >
                            Filter
                        </Button>
                    </form>
                </div>
            </div>
        </CardHeader>

        <CardContent class="space-y-3 text-xs min-w-0">
            <div
                v-if="essChangeRequests.data.length === 0"
                class="p-5 text-center text-slate-500 rounded-lg border bg-slate-50"
            >
                No ESS self-service change requests match this filter.
            </div>

            <div
                v-for="req in essChangeRequests.data"
                :key="req.uuid"
                class="p-3 sm:p-3.5 rounded-lg border space-y-2.5 min-w-0 overflow-hidden"
                :class="
                    req.status === 'pending'
                        ? 'bg-amber-50/50 border-amber-200'
                        : 'bg-slate-50 border-slate-200'
                "
            >
                <div
                    class="flex flex-col sm:flex-row sm:items-start justify-between gap-2"
                >
                    <div class="space-y-0.5 min-w-0">
                        <div class="flex flex-wrap items-center gap-1.5">
                            <Badge
                                variant="outline"
                                class="font-mono text-[10px]"
                            >
                                {{ req.request_number }}
                            </Badge>
                            <Badge
                                variant="secondary"
                                class="uppercase text-[10px]"
                            >
                                {{ req.category }}
                            </Badge>
                            <span
                                class="font-semibold text-sm text-slate-900 break-words"
                            >
                                {{ req.summary }}
                            </span>
                        </div>
                        <p class="text-slate-600 break-words">
                            Employee:
                            <Link
                                v-if="req.employment_uuid"
                                :href="`/employees/${req.employment_uuid}`"
                                class="font-semibold text-blue-700 hover:underline"
                            >
                                {{ req.employee_name }}
                            </Link>
                            <strong v-else>{{ req.employee_name }}</strong>
                            <span class="font-mono text-slate-500">
                                ({{ req.employee_number }} ·
                                {{ req.legal_entity_code }})
                            </span>
                            <span
                                v-if="req.created_at"
                                class="block sm:inline text-slate-400 sm:ml-1"
                            >
                                · Submitted {{ formatDateTime(req.created_at) }}
                            </span>
                        </p>
                    </div>

                    <div class="flex items-center gap-1.5 shrink-0">
                        <Badge
                            :variant="
                                req.status === 'approved'
                                    ? 'default'
                                    : req.status === 'rejected'
                                      ? 'destructive'
                                      : 'outline'
                            "
                        >
                            {{ req.status }}
                        </Badge>
                        <button
                            v-if="isHrOrGlobalApprover"
                            type="button"
                            class="px-2.5 py-1 sm:py-0.5 text-[11px] font-medium rounded border border-red-200 bg-white text-red-600 hover:bg-red-50 cursor-pointer"
                            @click="removeRequest(req.uuid, req.request_number)"
                        >
                            Delete
                        </button>
                    </div>
                </div>

                <!-- Requested Field Changes + Inline Staged Photo Preview -->
                <div
                    v-if="
                        Object.keys(req.changes ?? {}).length > 0 ||
                        req.staged_photo_url
                    "
                    class="rounded-md border bg-white p-2.5 space-y-2"
                >
                    <div class="grid grid-cols-1 md:grid-cols-2 gap-1.5">
                        <div
                            v-for="(val, key) in req.changes"
                            :key="key"
                            class="text-[11px] break-words"
                        >
                            <span class="font-semibold text-slate-700"
                                >{{ key }}:</span
                            >
                            <span class="text-slate-800 ml-1">{{ val }}</span>
                        </div>
                    </div>

                    <div
                        v-if="req.staged_photo_url"
                        class="pt-2 border-t space-y-2"
                    >
                        <div class="flex flex-wrap items-center gap-2">
                            <button
                                type="button"
                                class="inline-flex items-center gap-1.5 px-2.5 py-1.5 sm:py-1 rounded border border-slate-300 bg-slate-50 text-slate-800 hover:bg-slate-100 text-[11px] font-medium cursor-pointer"
                                @click="
                                    expandedPhotoByUuid[req.uuid] =
                                        !expandedPhotoByUuid[req.uuid]
                                "
                            >
                                <Eye class="w-3.5 h-3.5" />
                                {{
                                    expandedPhotoByUuid[req.uuid]
                                        ? "Hide Inline Photo Preview"
                                        : "Preview Uploaded Photo Inline"
                                }}
                            </button>
                            <a
                                :href="req.staged_photo_url"
                                target="_blank"
                                rel="noopener"
                                class="text-[11px] font-medium text-blue-700 hover:underline"
                            >
                                Open in New Tab →
                            </a>
                        </div>

                        <div
                            v-if="expandedPhotoByUuid[req.uuid]"
                            class="rounded-lg border border-slate-300 bg-slate-50 p-2 relative"
                        >
                            <button
                                type="button"
                                class="absolute top-2 right-2 p-1 rounded bg-white/90 border text-slate-600 hover:text-slate-900 cursor-pointer"
                                @click="expandedPhotoByUuid[req.uuid] = false"
                            >
                                <X class="w-3.5 h-3.5" />
                            </button>
                            <img
                                :src="req.staged_photo_url"
                                alt="Uploaded Photo Preview"
                                class="max-h-72 max-w-full mx-auto rounded border bg-white object-contain"
                            />
                        </div>
                    </div>
                </div>

                <!-- Decision Controls -->
                <div
                    v-if="req.status === 'pending'"
                    class="flex flex-col md:flex-row items-stretch md:items-center gap-2 pt-1 min-w-0"
                >
                    <Input
                        v-model="reasonByUuid[req.uuid]"
                        placeholder="Optional rejection reason / reviewer note..."
                        class="h-9 sm:h-8 text-xs bg-white flex-1 min-w-0"
                    />
                    <div
                        class="grid grid-cols-2 sm:flex sm:flex-wrap sm:items-center gap-2 shrink-0"
                    >
                        <Button
                            size="sm"
                            class="w-full sm:w-auto"
                            @click="approve(req.uuid)"
                        >
                            Approve &amp; Apply
                        </Button>
                        <Button
                            size="sm"
                            variant="destructive"
                            class="w-full sm:w-auto"
                            @click="reject(req.uuid)"
                        >
                            Reject
                        </Button>
                    </div>
                </div>

                <p
                    v-else-if="req.reviewed_by_name || req.rejection_reason"
                    class="text-[11px] text-slate-500 break-words"
                >
                    Reviewed by
                    <strong>{{ req.reviewed_by_name ?? "HR" }}</strong>
                    <span v-if="req.reviewed_at">
                        on {{ formatDateTime(req.reviewed_at) }}
                    </span>
                    <span v-if="req.rejection_reason">
                        · Reason: {{ req.rejection_reason }}
                    </span>
                </p>
            </div>

            <div
                v-if="essChangeRequests.last_page > 1"
                class="flex flex-wrap items-center justify-between gap-2 pt-2 border-t text-slate-600"
            >
                <span>
                    Page {{ essChangeRequests.current_page }} of
                    {{ essChangeRequests.last_page }} ({{
                        essChangeRequests.total
                    }}
                    total)
                </span>
                <div class="flex flex-wrap gap-1">
                    <template
                        v-for="(lnk, i) in essChangeRequests.links"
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
            </div>
        </CardContent>
    </Card>
</template>
