<script setup lang="ts">
import { computed, ref, watch } from "vue";
import { router, useForm, usePage } from "@inertiajs/vue3";
import AppLayout from "@/Layouts/AppLayout.vue";
import ModuleSectionSwitcher from "@/components/ModuleSectionSwitcher.vue";
import AuditTrailPanel, {
    type FormattedAuditEntry,
    type FormattedDataAccessEntry,
} from "@/components/Administration/AuditTrailPanel.vue";
import LoginAndSecurityPanel, {
    type FormattedLoginEntry,
    type FormattedSecurityEvent,
} from "@/components/Administration/LoginAndSecurityPanel.vue";
import { Button } from "@/components/ui/button";
import { Input } from "@/components/ui/input";
import { Card, CardContent, CardHeader, CardTitle } from "@/components/ui/card";
import { Badge } from "@/components/ui/badge";

interface Paginator<T> {
    data: T[];
    current_page: number;
    last_page: number;
    total: number;
}

type DatasetKey = "audit" | "access" | "login" | "security";

const props = defineProps<{
    filters?: {
        q?: string;
        action?: string;
        status?: string;
        date_from?: string;
        date_to?: string;
        per_page?: number;
    };
    canDeleteLogs?: boolean;
    loginLogs: Paginator<FormattedLoginEntry>;
    securityEvents: Paginator<FormattedSecurityEvent>;
    dataAccessLogs: Paginator<FormattedDataAccessEntry>;
    auditLogs: Paginator<FormattedAuditEntry>;
    retentionPolicies: Array<{
        id: number;
        country_name: string | null;
        data_category: string;
        retention_months: number;
        action_on_expiry: string;
    }>;
    privacyControls: Array<{
        id: number;
        country_name: string;
        iso2: string;
        regulation_name: string;
        data_residency_region: string;
    }>;
    notificationRules: Array<{
        id: number;
        uuid: string;
        event_code: string;
        channel: string;
        lead_days: number;
    }>;
    backupSnapshots: Array<{
        id: number;
        uuid: string;
        backup_label: string;
        checksum_sha256: string;
        status: string;
        completed_at: string;
    }>;
    countries: Array<{ id: number; iso2: string; name: string }>;
}>();

const activeSection = ref("audit_trail");
const searchQuery = ref(props.filters?.q ?? "");
const actionFilter = ref(props.filters?.action ?? "");
const statusFilter = ref(props.filters?.status ?? "");
const dateFrom = ref(props.filters?.date_from ?? "");
const dateTo = ref(props.filters?.date_to ?? "");

const selectedIds = ref<Record<DatasetKey, number[]>>({
    audit: [],
    access: [],
    login: [],
    security: [],
});

const selectedNotifUuids = ref<string[]>([]);
const selectedBackupUuids = ref<string[]>([]);
const purgeModalOpen = ref(false);
const purgeDataset = ref<DatasetKey>("audit");
const purgeScope = ref<"older_90_days" | "older_30_days" | "all">(
    "older_90_days",
);

const _cfgPage = usePage<{ platformSettings?: Record<string, string> }>();
const _cfg = computed(() => _cfgPage.props.platformSettings ?? {});
const _rawSections = computed(() => [
    {
        key: "audit_trail",
        label: "Audit Trail & PII Access Logs",
        count: props.auditLogs.total + props.dataAccessLogs.total,
    },
    {
        key: "login_security",
        label: "Login History & Security Events",
        count: props.loginLogs.total + props.securityEvents.total,
    },
    {
        key: "privacy_retention",
        label: "Data Retention & Country Privacy",
        count: props.retentionPolicies.length + props.privacyControls.length,
    },
    {
        key: "notifications_backups",
        label: "Notification Rules & Snapshots",
        count: props.notificationRules.length + props.backupSnapshots.length,
    },
]);
const sections = computed(() =>
    _rawSections.value.filter(
        (item) => (_cfg.value["audit_tab_" + item.key] ?? "1") === "1",
    ),
);
watch(
    sections,
    (list) => {
        if (
            list.length > 0 &&
            !list.some((item) => item.key === activeSection.value)
        ) {
            activeSection.value = list[0].key;
        }
    },
    { immediate: true },
);

const totalSelected = computed(
    () =>
        selectedIds.value.audit.length +
        selectedIds.value.access.length +
        selectedIds.value.login.length +
        selectedIds.value.security.length,
);

const hasActiveFilters = computed(
    () =>
        searchQuery.value.trim() !== "" ||
        actionFilter.value !== "" ||
        statusFilter.value !== "" ||
        dateFrom.value !== "" ||
        dateTo.value !== "",
);

const deleteSelectedFor = (dataset: DatasetKey, ids?: number[]): void => {
    if (!props.canDeleteLogs) return;
    const targetIds = ids ?? selectedIds.value[dataset];
    if (targetIds.length === 0) return;

    router.delete("/administration/audit/logs", {
        data: { dataset, mode: "selected", ids: targetIds },
        preserveScroll: true,
        onSuccess: () => {
            selectedIds.value[dataset] = selectedIds.value[dataset].filter(
                (id) => !targetIds.includes(id),
            );
        },
    });
};

const deleteAllSelectedDatasets = (): void => {
    if (!props.canDeleteLogs || totalSelected.value === 0) return;
    (["audit", "access", "login", "security"] as DatasetKey[]).forEach((ds) => {
        if (selectedIds.value[ds].length > 0) {
            deleteSelectedFor(ds);
        }
    });
};

const openPurgeModal = (dataset: DatasetKey): void => {
    purgeDataset.value = dataset;
    purgeScope.value = "older_90_days";
    purgeModalOpen.value = true;
};

const executePurge = (): void => {
    if (!props.canDeleteLogs) return;
    router.delete("/administration/audit/logs", {
        data: { dataset: purgeDataset.value, mode: purgeScope.value },
        preserveScroll: true,
        onSuccess: () => {
            selectedIds.value[purgeDataset.value] = [];
            purgeModalOpen.value = false;
        },
    });
};

const goToPage = (param: string, page: number): void => {
    const clamped = Math.max(1, page);
    router.get(
        "/administration/audit",
        {
            q: searchQuery.value || undefined,
            action: actionFilter.value || undefined,
            status: statusFilter.value || undefined,
            date_from: dateFrom.value || undefined,
            date_to: dateTo.value || undefined,
            [param]: clamped,
        },
        { preserveState: true, preserveScroll: true },
    );
};

const applyFilters = (): void => {
    router.get(
        "/administration/audit",
        {
            q: searchQuery.value || undefined,
            action: actionFilter.value || undefined,
            status: statusFilter.value || undefined,
            date_from: dateFrom.value || undefined,
            date_to: dateTo.value || undefined,
        },
        { preserveState: true, preserveScroll: true },
    );
};

const clearFilters = (): void => {
    searchQuery.value = "";
    actionFilter.value = "";
    statusFilter.value = "";
    dateFrom.value = "";
    dateTo.value = "";
    applyFilters();
};

const exportUrl = (
    dataset: "audit" | "login",
    format: "excel" | "pdf",
): string => {
    const params = new URLSearchParams({ dataset, format });
    if (searchQuery.value) params.set("q", searchQuery.value);
    if (actionFilter.value) params.set("action", actionFilter.value);
    if (dateFrom.value) params.set("date_from", dateFrom.value);
    if (dateTo.value) params.set("date_to", dateTo.value);
    return `/administration/audit/export?${params.toString()}`;
};

const isAllNotifSelected = computed(
    () =>
        props.notificationRules.length > 0 &&
        props.notificationRules.every((r) =>
            selectedNotifUuids.value.includes(r.uuid),
        ),
);
const toggleSelectAllNotif = (checked: boolean): void => {
    selectedNotifUuids.value = checked
        ? props.notificationRules.map((r) => r.uuid)
        : [];
};
const deleteNotificationRule = (uuid: string): void => {
    if (!props.canDeleteLogs) return;
    router.delete(`/administration/notification-rules/${uuid}`, {
        preserveScroll: true,
        onSuccess: () => {
            selectedNotifUuids.value = selectedNotifUuids.value.filter(
                (u) => u !== uuid,
            );
        },
    });
};
const deleteSelectedNotificationRules = (): void => {
    if (!props.canDeleteLogs || selectedNotifUuids.value.length === 0) return;
    const uuids = [...selectedNotifUuids.value];
    Promise.all(
        uuids.map(
            (uuid) =>
                new Promise<void>((resolve) => {
                    router.delete(`/administration/notification-rules/${uuid}`, {
                        preserveScroll: true,
                        onFinish: () => resolve(),
                    });
                }),
        ),
    ).then(() => {
        selectedNotifUuids.value = [];
    });
};

const isAllBackupSelected = computed(
    () =>
        props.backupSnapshots.length > 0 &&
        props.backupSnapshots.every((b) =>
            selectedBackupUuids.value.includes(b.uuid),
        ),
);
const toggleSelectAllBackups = (checked: boolean): void => {
    selectedBackupUuids.value = checked
        ? props.backupSnapshots.map((b) => b.uuid)
        : [];
};
const deleteBackupSnapshot = (uuid: string): void => {
    if (!props.canDeleteLogs) return;
    router.delete(`/administration/backups/${uuid}`, {
        preserveScroll: true,
        onSuccess: () => {
            selectedBackupUuids.value = selectedBackupUuids.value.filter(
                (u) => u !== uuid,
            );
        },
    });
};
const deleteSelectedBackupSnapshots = (): void => {
    if (!props.canDeleteLogs || selectedBackupUuids.value.length === 0) return;
    const uuids = [...selectedBackupUuids.value];
    Promise.all(
        uuids.map(
            (uuid) =>
                new Promise<void>((resolve) => {
                    router.delete(`/administration/backups/${uuid}`, {
                        preserveScroll: true,
                        onFinish: () => resolve(),
                    });
                }),
        ),
    ).then(() => {
        selectedBackupUuids.value = [];
    });
};

const retentionForm = useForm({
    country_id: "",
    data_category: "terminated_employee_records",
    retention_months: 84,
    action_on_expiry: "anonymize",
});
const privacyForm = useForm({
    country_id: props.countries[0]?.id ?? "",
    regulation_name: "GDPR / Country Data Protection",
    data_residency_region: "eu-west-1",
});
const notifForm = useForm({
    event_code: "document_expiry",
    channel: "in_app_email",
    lead_days: 30,
});
const backupForm = useForm({
    backup_label: `HRMS-SNAPSHOT-${new Date().toISOString().slice(0, 10)}`,
});
</script>

<template>
    <AppLayout>
        <div class="space-y-5">
            <div class="flex flex-wrap items-center justify-between gap-3">
                <div>
                    <h1
                        class="text-2xl font-bold tracking-tight text-slate-900"
                    >
                        Security Governance, Privacy Controls &amp; Audit Logs
                    </h1>
                    <p class="text-sm text-slate-500">
                        Organized plain-English audit trail showing who made
                        each change, where, when, which record was affected, and
                        Before → After values.
                    </p>
                </div>
                <div class="flex flex-wrap gap-2">
                    <a
                        :href="exportUrl('audit', 'excel')"
                        class="inline-flex items-center rounded-md border border-slate-300 bg-white px-3 py-2 text-xs font-semibold text-slate-700 hover:bg-slate-50"
                        >Export Audit Excel</a
                    >
                    <a
                        :href="exportUrl('audit', 'pdf')"
                        class="inline-flex items-center rounded-md border border-slate-300 bg-white px-3 py-2 text-xs font-semibold text-slate-700 hover:bg-slate-50"
                        >Export Audit PDF</a
                    >
                    <a
                        :href="exportUrl('login', 'excel')"
                        class="inline-flex items-center rounded-md border border-slate-300 bg-white px-3 py-2 text-xs font-semibold text-slate-700 hover:bg-slate-50"
                        >Export Login Excel</a
                    >
                    <Button
                        v-if="canDeleteLogs && totalSelected > 0"
                        variant="destructive"
                        size="sm"
                        @click="deleteAllSelectedDatasets"
                    >
                        Delete Selected ({{ totalSelected }})
                    </Button>
                    <Button
                        v-if="canDeleteLogs"
                        variant="outline"
                        size="sm"
                        class="border-red-300 text-red-700 hover:bg-red-50"
                        @click="openPurgeModal('audit')"
                    >
                        Clear Audit Log
                    </Button>
                </div>
            </div>

            <!-- Unified Search & Filter Bar -->
            <Card>
                <CardContent
                    class="pt-4 grid grid-cols-1 md:grid-cols-6 gap-2 items-center"
                >
                    <Input
                        v-model="searchQuery"
                        placeholder="Search actor, employee name/ID, field, IP..."
                        class="md:col-span-2"
                        @keyup.enter="applyFilters"
                    />
                    <select
                        v-model="actionFilter"
                        class="rounded-md border border-slate-300 bg-white px-2.5 py-2 text-xs"
                    >
                        <option value="">All Change Types</option>
                        <option value="employee">Employee &amp; Profile Changes</option>
                        <option value="ess">ESS Self-Service Changes</option>
                        <option value="offers">Offer Letters</option>
                        <option value="created">Created Records</option>
                        <option value="updated">Updated Records</option>
                        <option value="deleted">Deleted / Removed Records</option>
                    </select>
                    <select
                        v-model="statusFilter"
                        class="rounded-md border border-slate-300 bg-white px-2.5 py-2 text-xs"
                    >
                        <option value="">All Login Statuses</option>
                        <option value="success">Signed In</option>
                        <option value="failed">Failed Login</option>
                        <option value="mfa_required">MFA Prompted</option>
                        <option value="blocked">Blocked</option>
                    </select>
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-1.5">
                        <Input v-model="dateFrom" type="date" title="From Date" />
                        <Input v-model="dateTo" type="date" title="To Date" />
                    </div>
                    <div class="flex gap-1.5">
                        <Button
                            type="button"
                            class="flex-1"
                            @click="applyFilters"
                            >Filter</Button
                        >
                        <Button
                            v-if="hasActiveFilters"
                            type="button"
                            variant="outline"
                            @click="clearFilters"
                            >Reset</Button
                        >
                    </div>
                </CardContent>
            </Card>

            <ModuleSectionSwitcher
                v-model="activeSection"
                title="Select Governance / Audit Module"
                :sections="sections"
            />

            <!-- 1. ORGANIZED AUDIT TRAIL & PII ACCESS LOGS -->
            <AuditTrailPanel
                v-if="activeSection === 'audit_trail'"
                :audit-logs="auditLogs"
                :data-access-logs="dataAccessLogs"
                :can-delete-logs="canDeleteLogs"
                :selected-audit-ids="selectedIds.audit"
                :selected-access-ids="selectedIds.access"
                @update:selected-audit-ids="selectedIds.audit = $event"
                @update:selected-access-ids="selectedIds.access = $event"
                @delete-selected="deleteSelectedFor"
                @open-purge="openPurgeModal"
                @go-page="goToPage"
            />

            <!-- 2. LOGIN HISTORY & SECURITY EVENTS -->
            <LoginAndSecurityPanel
                v-if="activeSection === 'login_security'"
                :login-logs="loginLogs"
                :security-events="securityEvents"
                :can-delete-logs="canDeleteLogs"
                :selected-login-ids="selectedIds.login"
                :selected-security-ids="selectedIds.security"
                @update:selected-login-ids="selectedIds.login = $event"
                @update:selected-security-ids="selectedIds.security = $event"
                @delete-selected="deleteSelectedFor"
                @open-purge="openPurgeModal"
                @go-page="goToPage"
            />

            <!-- 3. DATA RETENTION & PRIVACY CONTROLS -->
            <Card v-if="activeSection === 'privacy_retention'">
                <CardHeader
                    ><CardTitle class="text-base"
                        >Data Retention Policies &amp; Country Privacy
                        Controls</CardTitle
                    ></CardHeader
                >
                <CardContent class="space-y-4 text-xs">
                    <div
                        class="grid grid-cols-1 lg:grid-cols-2 gap-4 border-b pb-4"
                    >
                        <form
                            class="space-y-2"
                            @submit.prevent="
                                retentionForm.post(
                                    '/administration/retention-policies',
                                )
                            "
                        >
                            <p class="font-semibold text-slate-700">
                                Add Data Retention Policy
                            </p>
                            <div class="grid grid-cols-1 sm:grid-cols-3 gap-1.5">
                                <Input
                                    v-model="retentionForm.data_category"
                                    placeholder="Data Category"
                                    required
                                />
                                <Input
                                    v-model="retentionForm.retention_months"
                                    type="number"
                                    placeholder="Months"
                                    required
                                />
                                <select
                                    v-model="retentionForm.action_on_expiry"
                                    class="rounded-md border border-slate-300 px-2 py-1.5"
                                >
                                    <option value="anonymize">Anonymize</option>
                                    <option value="archive">Archive</option>
                                    <option value="delete">
                                        Purge / Delete
                                    </option>
                                </select>
                            </div>
                            <Button type="submit" size="sm"
                                >Add Retention Policy</Button
                            >
                        </form>
                        <form
                            class="space-y-2"
                            @submit.prevent="
                                privacyForm.post(
                                    '/administration/privacy-controls',
                                )
                            "
                        >
                            <p class="font-semibold text-slate-700">
                                Configure Country Privacy Control
                            </p>
                            <div class="grid grid-cols-1 sm:grid-cols-3 gap-1.5">
                                <select
                                    v-model="privacyForm.country_id"
                                    class="rounded-md border border-slate-300 px-2 py-1.5"
                                >
                                    <option
                                        v-for="c in countries"
                                        :key="c.id"
                                        :value="c.id"
                                    >
                                        {{ c.name }}
                                    </option>
                                </select>
                                <Input
                                    v-model="privacyForm.regulation_name"
                                    placeholder="GDPR / DPDP / CCPA"
                                    required
                                />
                                <Input
                                    v-model="privacyForm.data_residency_region"
                                    placeholder="Region"
                                    required
                                />
                            </div>
                            <Button
                                type="submit"
                                size="sm"
                                variant="secondary"
                                >Save Privacy Control</Button
                            >
                        </form>
                    </div>
                    <div class="grid grid-cols-1 md:grid-cols-2 gap-3">
                        <div class="space-y-1.5">
                            <div
                                v-for="rp in retentionPolicies"
                                :key="rp.id"
                                class="p-2 rounded bg-slate-50 border flex justify-between"
                            >
                                <span
                                    ><strong>{{ rp.data_category }}</strong> ·
                                    {{ rp.retention_months }} months</span
                                >
                                <Badge variant="outline">{{
                                    rp.action_on_expiry
                                }}</Badge>
                            </div>
                        </div>
                        <div class="space-y-1.5">
                            <div
                                v-for="pc in privacyControls"
                                :key="pc.id"
                                class="p-2 rounded bg-emerald-50/50 border flex justify-between"
                            >
                                <span
                                    ><strong>{{ pc.country_name }}</strong> ·
                                    {{ pc.regulation_name }}</span
                                >
                                <span class="font-mono">{{
                                    pc.data_residency_region
                                }}</span>
                            </div>
                        </div>
                    </div>
                </CardContent>
            </Card>

            <!-- 4. NOTIFICATIONS & BACKUPS -->
            <Card v-if="activeSection === 'notifications_backups'">
                <CardHeader
                    ><CardTitle class="text-base"
                        >Configurable Notifications &amp; Backup
                        Verification</CardTitle
                    ></CardHeader
                >
                <CardContent class="space-y-4 text-xs">
                    <div
                        class="grid grid-cols-1 lg:grid-cols-2 gap-4 border-b pb-4"
                    >
                        <form
                            class="space-y-2"
                            @submit.prevent="
                                notifForm.post(
                                    '/administration/notification-rules',
                                )
                            "
                        >
                            <p class="font-semibold text-slate-700">
                                Add Notification Rule
                            </p>
                            <div class="grid grid-cols-1 sm:grid-cols-3 gap-1.5">
                                <select
                                    v-model="notifForm.event_code"
                                    class="rounded-md border border-slate-300 px-2 py-1.5"
                                >
                                    <option value="document_expiry">
                                        Document / Visa Expiry
                                    </option>
                                    <option value="probation_end">
                                        Probation End Alert
                                    </option>
                                    <option value="payslip_published">
                                        Payslip Published
                                    </option>
                                    <option value="leave_approved">
                                        Leave Decision
                                    </option>
                                </select>
                                <Input
                                    v-model="notifForm.channel"
                                    placeholder="in_app_email"
                                    required
                                />
                                <Input
                                    v-model="notifForm.lead_days"
                                    type="number"
                                    placeholder="Lead Days"
                                    required
                                />
                            </div>
                            <Button type="submit" size="sm"
                                >Save Notification Rule</Button
                            >
                        </form>
                        <form
                            class="space-y-2"
                            @submit.prevent="
                                backupForm.post('/administration/backups')
                            "
                        >
                            <p class="font-semibold text-slate-700">
                                Trigger Snapshot Verification
                            </p>
                            <div class="flex gap-2">
                                <Input
                                    v-model="backupForm.backup_label"
                                    placeholder="Snapshot Label"
                                    required
                                />
                                <Button
                                    type="submit"
                                    size="sm"
                                    variant="secondary"
                                    >Verify Snapshot</Button
                                >
                            </div>
                        </form>
                    </div>
                    <div class="grid grid-cols-1 md:grid-cols-2 gap-3">
                        <div class="space-y-1.5">
                            <div
                                v-if="
                                    canDeleteLogs &&
                                    notificationRules.length > 0
                                "
                                class="flex items-center justify-between px-1 text-[11px] text-slate-600"
                            >
                                <label
                                    class="inline-flex items-center gap-1.5 cursor-pointer"
                                >
                                    <input
                                        type="checkbox"
                                        :checked="isAllNotifSelected"
                                        @change="
                                            toggleSelectAllNotif(
                                                (
                                                    $event.target as HTMLInputElement
                                                ).checked,
                                            )
                                        "
                                    />
                                    <span>Select All Rules</span>
                                </label>
                                <Button
                                    v-if="selectedNotifUuids.length > 0"
                                    size="sm"
                                    variant="destructive"
                                    class="h-6 px-2 text-[11px]"
                                    @click="deleteSelectedNotificationRules"
                                >
                                    Delete ({{ selectedNotifUuids.length }})
                                </Button>
                            </div>
                            <div
                                v-for="nr in notificationRules"
                                :key="nr.uuid"
                                class="p-2 rounded bg-slate-50 border flex items-center justify-between gap-2"
                            >
                                <label class="flex items-center gap-2 min-w-0">
                                    <input
                                        v-if="canDeleteLogs"
                                        v-model="selectedNotifUuids"
                                        type="checkbox"
                                        :value="nr.uuid"
                                    />
                                    <span class="truncate"
                                        ><strong>{{ nr.event_code }}</strong> ({{
                                            nr.channel
                                        }})</span
                                    >
                                </label>
                                <div class="flex items-center gap-2 shrink-0">
                                    <Badge>{{ nr.lead_days }}d lead</Badge>
                                    <button
                                        v-if="canDeleteLogs"
                                        type="button"
                                        class="text-red-600 hover:underline font-medium"
                                        @click="deleteNotificationRule(nr.uuid)"
                                    >
                                        Delete
                                    </button>
                                </div>
                            </div>
                        </div>
                        <div class="space-y-1.5">
                            <div
                                v-if="
                                    canDeleteLogs && backupSnapshots.length > 0
                                "
                                class="flex items-center justify-between px-1 text-[11px] text-slate-600"
                            >
                                <label
                                    class="inline-flex items-center gap-1.5 cursor-pointer"
                                >
                                    <input
                                        type="checkbox"
                                        :checked="isAllBackupSelected"
                                        @change="
                                            toggleSelectAllBackups(
                                                (
                                                    $event.target as HTMLInputElement
                                                ).checked,
                                            )
                                        "
                                    />
                                    <span>Select All Snapshots</span>
                                </label>
                                <Button
                                    v-if="selectedBackupUuids.length > 0"
                                    size="sm"
                                    variant="destructive"
                                    class="h-6 px-2 text-[11px]"
                                    @click="deleteSelectedBackupSnapshots"
                                >
                                    Delete ({{ selectedBackupUuids.length }})
                                </Button>
                            </div>
                            <div
                                v-for="bk in backupSnapshots"
                                :key="bk.uuid"
                                class="p-2 rounded bg-slate-50 border flex items-center justify-between gap-2"
                            >
                                <label class="flex items-center gap-2 min-w-0">
                                    <input
                                        v-if="canDeleteLogs"
                                        v-model="selectedBackupUuids"
                                        type="checkbox"
                                        :value="bk.uuid"
                                    />
                                    <span class="truncate"
                                        ><strong>{{ bk.backup_label }}</strong>
                                        ({{
                                            bk.checksum_sha256.slice(0, 12)
                                        }}...)</span
                                    >
                                </label>
                                <div class="flex items-center gap-2 shrink-0">
                                    <Badge variant="secondary">{{
                                        bk.status
                                    }}</Badge>
                                    <button
                                        v-if="canDeleteLogs"
                                        type="button"
                                        class="text-red-600 hover:underline font-medium"
                                        @click="deleteBackupSnapshot(bk.uuid)"
                                    >
                                        Delete
                                    </button>
                                </div>
                            </div>
                        </div>
                    </div>
                </CardContent>
            </Card>
        </div>

        <!-- Global Super Admin Clear / Purge Audit Trail Modal -->
        <div
            v-if="purgeModalOpen && canDeleteLogs"
            class="fixed inset-0 z-50 flex items-center justify-center bg-black/50 p-4"
        >
            <div
                class="w-full max-w-md rounded-xl bg-white shadow-2xl overflow-hidden border"
            >
                <div
                    class="bg-red-700 px-5 py-3.5 text-white flex items-center justify-between"
                >
                    <h3 class="font-semibold text-sm">
                        Clear Audit Trail Logs
                    </h3>
                    <button
                        type="button"
                        class="text-white/90 hover:text-white text-lg leading-none"
                        @click="purgeModalOpen = false"
                    >
                        &times;
                    </button>
                </div>
                <div class="p-5 space-y-4 text-xs">
                    <p class="text-slate-600">
                        As a <strong>Global Super Admin</strong>, you can
                        archive/clear historical records. Recommend exporting
                        Excel/PDF first.
                    </p>
                    <div>
                        <label class="block font-medium text-slate-700 mb-1"
                            >Log Dataset</label
                        >
                        <select
                            v-model="purgeDataset"
                            class="w-full rounded-md border border-slate-300 px-3 py-2 text-xs"
                        >
                            <option value="audit">
                                Changes &amp; Actions Audit Trail
                            </option>
                            <option value="access">
                                Sensitive PII &amp; Banking Access Logs
                            </option>
                            <option value="login">
                                Authentication Login History
                            </option>
                            <option value="security">
                                Security &amp; Governance Alerts
                            </option>
                        </select>
                    </div>
                    <div>
                        <label class="block font-medium text-slate-700 mb-1"
                            >Retention / Purge Scope</label
                        >
                        <select
                            v-model="purgeScope"
                            class="w-full rounded-md border border-slate-300 px-3 py-2 text-xs"
                        >
                            <option value="older_90_days">
                                Delete entries older than 90 days
                            </option>
                            <option value="older_30_days">
                                Delete entries older than 30 days
                            </option>
                            <option value="all">
                                Purge ALL log entries in dataset
                            </option>
                        </select>
                    </div>
                    <div class="flex justify-end gap-2 pt-2">
                        <Button
                            type="button"
                            variant="outline"
                            size="sm"
                            @click="purgeModalOpen = false"
                            >Cancel</Button
                        >
                        <Button
                            type="button"
                            variant="destructive"
                            size="sm"
                            @click="executePurge"
                            >Confirm Clear</Button
                        >
                    </div>
                </div>
            </div>
        </div>
    </AppLayout>
</template>
