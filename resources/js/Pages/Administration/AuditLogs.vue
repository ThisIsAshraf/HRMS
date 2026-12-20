<script setup lang="ts">
import { computed, ref, watch } from "vue";
import { router, useForm, usePage } from "@inertiajs/vue3";
import AppLayout from "@/Layouts/AppLayout.vue";
import ModuleSectionSwitcher from "@/components/ModuleSectionSwitcher.vue";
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
    filters?: { q?: string; action?: string; status?: string; date_from?: string; date_to?: string; per_page?: number };
    canDeleteLogs?: boolean;
    loginLogs: Paginator<{ id: number; user_name: string | null; email_attempted: string; auth_method: string; status: string; ip_address: string | null; user_agent: string | null; logged_at: string }>;
    securityEvents: Paginator<{ id: number; actor_name: string | null; event_type: string; severity: string; metadata: string | null; ip_address: string | null; occurred_at: string }>;
    dataAccessLogs: Paginator<{ id: number; actor_name: string | null; resource_type: string; resource_id: number | null; access_type: string; ip_address: string | null; accessed_at: string }>;
    auditLogs: Paginator<{ id: number; actor_name: string | null; actor_email: string | null; entity_code: string | null; action: string; auditable_type: string; auditable_id: number; new_values: string | null; ip_address: string | null; user_agent: string | null; occurred_at: string }>;
    retentionPolicies: Array<{ id: number; country_name: string | null; data_category: string; retention_months: number; action_on_expiry: string }>;
    privacyControls: Array<{ id: number; country_name: string; iso2: string; regulation_name: string; data_residency_region: string }>;
    notificationRules: Array<{ id: number; uuid: string; event_code: string; channel: string; lead_days: number }>;
    backupSnapshots: Array<{ id: number; uuid: string; backup_label: string; checksum_sha256: string; status: string; completed_at: string }>;
    countries: Array<{ id: number; iso2: string; name: string }>;
}>();

const activeSection = ref("audit_trail");
const searchQuery = ref(props.filters?.q ?? "");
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
const purgeScope = ref<"older_90_days" | "older_30_days" | "all">("older_90_days");

const _cfgPage = usePage<{ platformSettings?: Record<string, string> }>();
const _cfg = computed(() => _cfgPage.props.platformSettings ?? {});
const _rawSections = computed(() => [
    { key: "audit_trail", label: "Immutable Audit & PII Access Logs", count: props.auditLogs.total + props.dataAccessLogs.total },
    { key: "login_security", label: "Login History & Security Events", count: props.loginLogs.total + props.securityEvents.total },
    { key: "privacy_retention", label: "Data Retention & Country Privacy", count: props.retentionPolicies.length + props.privacyControls.length },
    { key: "notifications_backups", label: "Notification Rules & Snapshots", count: props.notificationRules.length + props.backupSnapshots.length },
]);
const sections = computed(() => _rawSections.value.filter((item) => (_cfg.value["audit_tab_" + item.key] ?? "1") === "1"));
watch(sections, (list) => {
    if (list.length > 0 && !list.some((item) => item.key === activeSection.value)) {
        activeSection.value = list[0].key;
    }
}, { immediate: true });

const totalSelected = computed(() =>
    selectedIds.value.audit.length
    + selectedIds.value.access.length
    + selectedIds.value.login.length
    + selectedIds.value.security.length
);

const datasetIds = (dataset: DatasetKey): number[] => {
    if (dataset === "audit") return props.auditLogs.data.map((r) => r.id);
    if (dataset === "access") return props.dataAccessLogs.data.map((r) => r.id);
    if (dataset === "login") return props.loginLogs.data.map((r) => r.id);
    return props.securityEvents.data.map((r) => r.id);
};

const isAllSelected = (dataset: DatasetKey): boolean => {
    const ids = datasetIds(dataset);
    return ids.length > 0 && ids.every((id) => selectedIds.value[dataset].includes(id));
};

const toggleSelectAll = (dataset: DatasetKey, checked: boolean): void => {
    selectedIds.value[dataset] = checked ? [...datasetIds(dataset)] : [];
};

const deleteSelectedFor = (dataset: DatasetKey, ids?: number[]): void => {
    if (!props.canDeleteLogs) return;
    const targetIds = ids ?? selectedIds.value[dataset];
    if (targetIds.length === 0) return;

    router.delete("/administration/audit/logs", {
        data: { dataset, mode: "selected", ids: targetIds },
        preserveScroll: true,
        onSuccess: () => {
            selectedIds.value[dataset] = selectedIds.value[dataset].filter((id) => !targetIds.includes(id));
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
    router.get("/administration/audit", {
        q: searchQuery.value || undefined,
        status: statusFilter.value || undefined,
        date_from: dateFrom.value || undefined,
        date_to: dateTo.value || undefined,
        [param]: clamped,
    }, { preserveState: true, preserveScroll: true });
};

const applyFilters = (): void => {
    router.get("/administration/audit", {
        q: searchQuery.value || undefined,
        status: statusFilter.value || undefined,
        date_from: dateFrom.value || undefined,
        date_to: dateTo.value || undefined,
    }, { preserveState: true, preserveScroll: true });
};

const exportUrl = (dataset: "audit" | "login", format: "excel" | "pdf"): string => {
    const params = new URLSearchParams({ dataset, format });
    if (searchQuery.value) params.set("q", searchQuery.value);
    return `/administration/audit/export?${params.toString()}`;
};


const isAllNotifSelected = computed(() =>
    props.notificationRules.length > 0
    && props.notificationRules.every((r) => selectedNotifUuids.value.includes(r.uuid))
);
const toggleSelectAllNotif = (checked: boolean): void => {
    selectedNotifUuids.value = checked ? props.notificationRules.map((r) => r.uuid) : [];
};
const deleteNotificationRule = (uuid: string): void => {
    if (!props.canDeleteLogs) return;
    router.delete(`/administration/notification-rules/${uuid}`, {
        preserveScroll: true,
        onSuccess: () => {
            selectedNotifUuids.value = selectedNotifUuids.value.filter((u) => u !== uuid);
        },
    });
};
const deleteSelectedNotificationRules = (): void => {
    if (!props.canDeleteLogs || selectedNotifUuids.value.length === 0) return;
    const uuids = [...selectedNotifUuids.value];
    Promise.all(
        uuids.map((uuid) => new Promise<void>((resolve) => {
            router.delete(`/administration/notification-rules/${uuid}`, {
                preserveScroll: true,
                onFinish: () => resolve(),
            });
        }))
    ).then(() => {
        selectedNotifUuids.value = [];
    });
};

const isAllBackupSelected = computed(() =>
    props.backupSnapshots.length > 0
    && props.backupSnapshots.every((b) => selectedBackupUuids.value.includes(b.uuid))
);
const toggleSelectAllBackups = (checked: boolean): void => {
    selectedBackupUuids.value = checked ? props.backupSnapshots.map((b) => b.uuid) : [];
};
const deleteBackupSnapshot = (uuid: string): void => {
    if (!props.canDeleteLogs) return;
    router.delete(`/administration/backups/${uuid}`, {
        preserveScroll: true,
        onSuccess: () => {
            selectedBackupUuids.value = selectedBackupUuids.value.filter((u) => u !== uuid);
        },
    });
};
const deleteSelectedBackupSnapshots = (): void => {
    if (!props.canDeleteLogs || selectedBackupUuids.value.length === 0) return;
    const uuids = [...selectedBackupUuids.value];
    Promise.all(
        uuids.map((uuid) => new Promise<void>((resolve) => {
            router.delete(`/administration/backups/${uuid}`, {
                preserveScroll: true,
                onFinish: () => resolve(),
            });
        }))
    ).then(() => {
        selectedBackupUuids.value = [];
    });
};

const retentionForm = useForm({ country_id: "", data_category: "terminated_employee_records", retention_months: 84, action_on_expiry: "anonymize" });
const privacyForm = useForm({ country_id: props.countries[0]?.id ?? "", regulation_name: "GDPR / Country Data Protection", data_residency_region: "eu-west-1" });
const notifForm = useForm({ event_code: "document_expiry", channel: "in_app_email", lead_days: 30 });
const backupForm = useForm({ backup_label: `HRMS-SNAPSHOT-${new Date().toISOString().slice(0, 10)}` });
</script>

<template>
    <AppLayout>
        <div class="space-y-5">
            <div class="flex flex-wrap items-center justify-between gap-3">
                <div>
                    <h1 class="text-2xl font-bold tracking-tight text-slate-900">Security Governance, Privacy Controls & Audit Logs</h1>
                    <p class="text-sm text-slate-500">Full who/what/when/where audit trail with telemetry, search, pagination, Excel/PDF exports, and Global Super Admin delete controls.</p>
                </div>
                <div class="flex flex-wrap gap-2">
                    <a :href="exportUrl('audit', 'excel')" class="inline-flex items-center rounded-md border border-slate-300 bg-white px-3 py-2 text-xs font-semibold text-slate-700 hover:bg-slate-50">Export Audit Excel</a>
                    <a :href="exportUrl('audit', 'pdf')" class="inline-flex items-center rounded-md border border-slate-300 bg-white px-3 py-2 text-xs font-semibold text-slate-700 hover:bg-slate-50">Export Audit PDF</a>
                    <a :href="exportUrl('login', 'excel')" class="inline-flex items-center rounded-md border border-slate-300 bg-white px-3 py-2 text-xs font-semibold text-slate-700 hover:bg-slate-50">Export Login Excel</a>
                    <Button v-if="canDeleteLogs && totalSelected > 0" variant="destructive" size="sm" @click="deleteAllSelectedDatasets">
                        Delete Selected ({{ totalSelected }})
                    </Button>
                    <Button v-if="canDeleteLogs" variant="outline" size="sm" class="border-red-300 text-red-700 hover:bg-red-50" @click="openPurgeModal('audit')">
                        Clear Audit Log
                    </Button>
                </div>
            </div>

            <Card>
                <CardContent class="pt-4 grid grid-cols-1 md:grid-cols-5 gap-2">
                    <Input v-model="searchQuery" placeholder="Search actor, email, action, IP..." @keyup.enter="applyFilters" />
                    <select v-model="statusFilter" class="rounded-md border border-slate-300 px-3 py-2 text-xs">
                        <option value="">All Login Statuses</option>
                        <option value="success">Success</option>
                        <option value="failed">Failed</option>
                        <option value="mfa_required">MFA Required</option>
                        <option value="blocked">Blocked</option>
                    </select>
                    <Input v-model="dateFrom" type="date" />
                    <Input v-model="dateTo" type="date" />
                    <Button type="button" @click="applyFilters">Filter & Search</Button>
                </CardContent>
            </Card>

            <ModuleSectionSwitcher v-model="activeSection" title="Select Governance / Audit Module" :sections="sections" />

            <!-- 1. IMMUTABLE AUDIT & PII ACCESS LOGS -->
            <Card v-if="activeSection === 'audit_trail'">
                <CardHeader><CardTitle class="text-base">Immutable Audit Trail ({{ auditLogs.total }}) & PII Access Logs ({{ dataAccessLogs.total }})</CardTitle></CardHeader>
                <CardContent class="grid grid-cols-1 lg:grid-cols-2 gap-4 text-xs">
                    <div class="space-y-2">
                        <div class="flex flex-wrap items-center justify-between gap-2">
                            <p class="font-semibold text-slate-800">System Mutation Audit Trail (Who · What · Where · When)</p>
                            <div v-if="canDeleteLogs" class="flex items-center gap-2">
                                <label class="inline-flex items-center gap-1.5 cursor-pointer text-slate-700">
                                    <input type="checkbox" :checked="isAllSelected('audit')" @change="toggleSelectAll('audit', ($event.target as HTMLInputElement).checked)" />
                                    <span>Select All</span>
                                </label>
                                <Button v-if="selectedIds.audit.length > 0" size="sm" variant="destructive" class="h-6 px-2 text-[11px]" @click="deleteSelectedFor('audit')">Delete ({{ selectedIds.audit.length }})</Button>
                                <Button size="sm" variant="outline" class="h-6 px-2 text-[11px] border-red-300 text-red-700" @click="openPurgeModal('audit')">Clear</Button>
                            </div>
                        </div>
                        <div v-for="a in auditLogs.data" :key="a.id" class="p-2.5 rounded bg-slate-50 border space-y-1">
                            <div class="flex justify-between gap-2">
                                <label class="flex items-center gap-2 font-semibold text-slate-900">
                                    <input v-if="canDeleteLogs" v-model="selectedIds.audit" type="checkbox" :value="a.id" />
                                    <span>{{ a.action }} · {{ a.auditable_type }} #{{ a.auditable_id }}</span>
                                </label>
                                <div class="flex items-center gap-2">
                                    <span class="font-mono text-slate-600">{{ a.occurred_at }}</span>
                                    <button v-if="canDeleteLogs" type="button" class="text-red-600 hover:underline font-medium" @click="deleteSelectedFor('audit', [a.id])">Delete</button>
                                </div>
                            </div>
                            <p class="text-slate-600">Actor: <strong>{{ a.actor_name || 'System' }}</strong> ({{ a.actor_email || 'n/a' }}) · IP: <span class="font-mono">{{ a.ip_address || 'n/a' }}</span></p>
                            <p v-if="a.new_values" class="text-[11px] text-slate-500 break-all">{{ a.new_values }}</p>
                        </div>
                        <div class="flex items-center justify-between pt-1 text-[11px] text-slate-500">
                            <span>Page {{ auditLogs.current_page }} of {{ auditLogs.last_page }}</span>
                            <div class="flex gap-1.5">
                                <Button size="sm" variant="outline" class="h-6 px-2" :disabled="auditLogs.current_page <= 1" @click="goToPage('audit_page', auditLogs.current_page - 1)">Prev</Button>
                                <Button size="sm" variant="outline" class="h-6 px-2" :disabled="auditLogs.current_page >= auditLogs.last_page" @click="goToPage('audit_page', auditLogs.current_page + 1)">Next</Button>
                            </div>
                        </div>
                    </div>

                    <div class="space-y-2">
                        <div class="flex flex-wrap items-center justify-between gap-2">
                            <p class="font-semibold text-slate-800">Sensitive PII / Banking Access Logs</p>
                            <div v-if="canDeleteLogs" class="flex items-center gap-2">
                                <label class="inline-flex items-center gap-1.5 cursor-pointer text-slate-700">
                                    <input type="checkbox" :checked="isAllSelected('access')" @change="toggleSelectAll('access', ($event.target as HTMLInputElement).checked)" />
                                    <span>Select All</span>
                                </label>
                                <Button v-if="selectedIds.access.length > 0" size="sm" variant="destructive" class="h-6 px-2 text-[11px]" @click="deleteSelectedFor('access')">Delete ({{ selectedIds.access.length }})</Button>
                                <Button size="sm" variant="outline" class="h-6 px-2 text-[11px] border-red-300 text-red-700" @click="openPurgeModal('access')">Clear</Button>
                            </div>
                        </div>
                        <div v-for="d in dataAccessLogs.data" :key="d.id" class="p-2.5 rounded bg-amber-50/50 border flex justify-between gap-2">
                            <div class="flex items-start gap-2">
                                <input v-if="canDeleteLogs" v-model="selectedIds.access" type="checkbox" :value="d.id" class="mt-0.5" />
                                <div>
                                    <p><strong>{{ d.resource_type }}</strong> #{{ d.resource_id ?? '-' }} ({{ d.access_type }})</p>
                                    <p class="text-slate-600">Actor: {{ d.actor_name || 'System' }} · IP: <span class="font-mono">{{ d.ip_address || 'n/a' }}</span></p>
                                </div>
                            </div>
                            <div class="flex items-center gap-2 shrink-0">
                                <span class="font-mono">{{ d.accessed_at }}</span>
                                <button v-if="canDeleteLogs" type="button" class="text-red-600 hover:underline font-medium" @click="deleteSelectedFor('access', [d.id])">Delete</button>
                            </div>
                        </div>
                        <div class="flex items-center justify-between pt-1 text-[11px] text-slate-500">
                            <span>Page {{ dataAccessLogs.current_page }} of {{ dataAccessLogs.last_page }}</span>
                            <div class="flex gap-1.5">
                                <Button size="sm" variant="outline" class="h-6 px-2" :disabled="dataAccessLogs.current_page <= 1" @click="goToPage('access_page', dataAccessLogs.current_page - 1)">Prev</Button>
                                <Button size="sm" variant="outline" class="h-6 px-2" :disabled="dataAccessLogs.current_page >= dataAccessLogs.last_page" @click="goToPage('access_page', dataAccessLogs.current_page + 1)">Next</Button>
                            </div>
                        </div>
                    </div>
                </CardContent>
            </Card>

            <!-- 2. LOGIN HISTORY & SECURITY EVENTS -->
            <Card v-if="activeSection === 'login_security'">
                <CardHeader><CardTitle class="text-base">Authentication Login History ({{ loginLogs.total }}) & Security Events ({{ securityEvents.total }})</CardTitle></CardHeader>
                <CardContent class="grid grid-cols-1 lg:grid-cols-2 gap-4 text-xs">
                    <div class="space-y-2">
                        <div class="flex flex-wrap items-center justify-between gap-2">
                            <p class="font-semibold text-slate-800">Login Telemetry</p>
                            <div v-if="canDeleteLogs" class="flex items-center gap-2">
                                <label class="inline-flex items-center gap-1.5 cursor-pointer text-slate-700">
                                    <input type="checkbox" :checked="isAllSelected('login')" @change="toggleSelectAll('login', ($event.target as HTMLInputElement).checked)" />
                                    <span>Select All</span>
                                </label>
                                <Button v-if="selectedIds.login.length > 0" size="sm" variant="destructive" class="h-6 px-2 text-[11px]" @click="deleteSelectedFor('login')">Delete ({{ selectedIds.login.length }})</Button>
                                <Button size="sm" variant="outline" class="h-6 px-2 text-[11px] border-red-300 text-red-700" @click="openPurgeModal('login')">Clear</Button>
                            </div>
                        </div>
                        <div v-for="l in loginLogs.data" :key="l.id" class="p-2.5 rounded bg-slate-50 border flex justify-between gap-2">
                            <div class="flex items-start gap-2 min-w-0">
                                <input v-if="canDeleteLogs" v-model="selectedIds.login" type="checkbox" :value="l.id" class="mt-0.5" />
                                <div class="min-w-0">
                                    <p class="font-semibold">{{ l.email_attempted }} ({{ l.auth_method }})</p>
                                    <p class="text-slate-600">IP: <span class="font-mono">{{ l.ip_address || 'n/a' }}</span> · {{ l.logged_at }}</p>
                                    <p class="text-[11px] text-slate-500 truncate max-w-md">{{ l.user_agent || '' }}</p>
                                </div>
                            </div>
                            <div class="flex items-center gap-2 shrink-0">
                                <Badge :variant="l.status === 'success' ? 'default' : 'destructive'">{{ l.status }}</Badge>
                                <button v-if="canDeleteLogs" type="button" class="text-red-600 hover:underline font-medium" @click="deleteSelectedFor('login', [l.id])">Delete</button>
                            </div>
                        </div>
                        <div class="flex items-center justify-between pt-1 text-[11px] text-slate-500">
                            <span>Page {{ loginLogs.current_page }} of {{ loginLogs.last_page }}</span>
                            <div class="flex gap-1.5">
                                <Button size="sm" variant="outline" class="h-6 px-2" :disabled="loginLogs.current_page <= 1" @click="goToPage('login_page', loginLogs.current_page - 1)">Prev</Button>
                                <Button size="sm" variant="outline" class="h-6 px-2" :disabled="loginLogs.current_page >= loginLogs.last_page" @click="goToPage('login_page', loginLogs.current_page + 1)">Next</Button>
                            </div>
                        </div>
                    </div>

                    <div class="space-y-2">
                        <div class="flex flex-wrap items-center justify-between gap-2">
                            <p class="font-semibold text-slate-800">Security Events</p>
                            <div v-if="canDeleteLogs" class="flex items-center gap-2">
                                <label class="inline-flex items-center gap-1.5 cursor-pointer text-slate-700">
                                    <input type="checkbox" :checked="isAllSelected('security')" @change="toggleSelectAll('security', ($event.target as HTMLInputElement).checked)" />
                                    <span>Select All</span>
                                </label>
                                <Button v-if="selectedIds.security.length > 0" size="sm" variant="destructive" class="h-6 px-2 text-[11px]" @click="deleteSelectedFor('security')">Delete ({{ selectedIds.security.length }})</Button>
                                <Button size="sm" variant="outline" class="h-6 px-2 text-[11px] border-red-300 text-red-700" @click="openPurgeModal('security')">Clear</Button>
                            </div>
                        </div>
                        <div v-for="e in securityEvents.data" :key="e.id" class="p-2.5 rounded bg-red-50/50 border flex justify-between gap-2">
                            <div class="flex items-start gap-2">
                                <input v-if="canDeleteLogs" v-model="selectedIds.security" type="checkbox" :value="e.id" class="mt-0.5" />
                                <div>
                                    <p class="font-semibold">{{ e.event_type }} · {{ e.actor_name || 'System' }}</p>
                                    <p class="text-slate-600">IP: <span class="font-mono">{{ e.ip_address || 'n/a' }}</span> · {{ e.occurred_at }}</p>
                                </div>
                            </div>
                            <div class="flex items-center gap-2 shrink-0">
                                <Badge variant="destructive">{{ e.severity }}</Badge>
                                <button v-if="canDeleteLogs" type="button" class="text-red-600 hover:underline font-medium" @click="deleteSelectedFor('security', [e.id])">Delete</button>
                            </div>
                        </div>
                        <div class="flex items-center justify-between pt-1 text-[11px] text-slate-500">
                            <span>Page {{ securityEvents.current_page }} of {{ securityEvents.last_page }}</span>
                            <div class="flex gap-1.5">
                                <Button size="sm" variant="outline" class="h-6 px-2" :disabled="securityEvents.current_page <= 1" @click="goToPage('sec_page', securityEvents.current_page - 1)">Prev</Button>
                                <Button size="sm" variant="outline" class="h-6 px-2" :disabled="securityEvents.current_page >= securityEvents.last_page" @click="goToPage('sec_page', securityEvents.current_page + 1)">Next</Button>
                            </div>
                        </div>
                    </div>
                </CardContent>
            </Card>

            <!-- 3. DATA RETENTION & PRIVACY CONTROLS -->
            <Card v-if="activeSection === 'privacy_retention'">
                <CardHeader><CardTitle class="text-base">Data Retention Policies & Country Privacy Controls</CardTitle></CardHeader>
                <CardContent class="space-y-4 text-xs">
                    <div class="grid grid-cols-1 lg:grid-cols-2 gap-4 border-b pb-4">
                        <form class="space-y-2" @submit.prevent="retentionForm.post('/administration/retention-policies')">
                            <p class="font-semibold text-slate-700">Add Data Retention Policy</p>
                            <div class="grid grid-cols-3 gap-1.5">
                                <Input v-model="retentionForm.data_category" placeholder="Data Category" required />
                                <Input v-model="retentionForm.retention_months" type="number" placeholder="Months" required />
                                <select v-model="retentionForm.action_on_expiry" class="rounded-md border border-slate-300 px-2 py-1.5">
                                    <option value="anonymize">Anonymize</option>
                                    <option value="archive">Archive</option>
                                    <option value="delete">Purge / Delete</option>
                                </select>
                            </div>
                            <Button type="submit" size="sm">Add Retention Policy</Button>
                        </form>
                        <form class="space-y-2" @submit.prevent="privacyForm.post('/administration/privacy-controls')">
                            <p class="font-semibold text-slate-700">Configure Country Privacy Control</p>
                            <div class="grid grid-cols-3 gap-1.5">
                                <select v-model="privacyForm.country_id" class="rounded-md border border-slate-300 px-2 py-1.5">
                                    <option v-for="c in countries" :key="c.id" :value="c.id">{{ c.name }}</option>
                                </select>
                                <Input v-model="privacyForm.regulation_name" placeholder="GDPR / DPDP / CCPA" required />
                                <Input v-model="privacyForm.data_residency_region" placeholder="Region" required />
                            </div>
                            <Button type="submit" size="sm" variant="secondary">Save Privacy Control</Button>
                        </form>
                    </div>
                    <div class="grid grid-cols-1 md:grid-cols-2 gap-3">
                        <div class="space-y-1.5">
                            <div v-for="rp in retentionPolicies" :key="rp.id" class="p-2 rounded bg-slate-50 border flex justify-between">
                                <span><strong>{{ rp.data_category }}</strong> · {{ rp.retention_months }} months</span>
                                <Badge variant="outline">{{ rp.action_on_expiry }}</Badge>
                            </div>
                        </div>
                        <div class="space-y-1.5">
                            <div v-for="pc in privacyControls" :key="pc.id" class="p-2 rounded bg-emerald-50/50 border flex justify-between">
                                <span><strong>{{ pc.country_name }}</strong> · {{ pc.regulation_name }}</span>
                                <span class="font-mono">{{ pc.data_residency_region }}</span>
                            </div>
                        </div>
                    </div>
                </CardContent>
            </Card>

            <!-- 4. NOTIFICATIONS & BACKUPS -->
            <Card v-if="activeSection === 'notifications_backups'">
                <CardHeader><CardTitle class="text-base">Configurable Notifications & Backup Verification</CardTitle></CardHeader>
                <CardContent class="space-y-4 text-xs">
                    <div class="grid grid-cols-1 lg:grid-cols-2 gap-4 border-b pb-4">
                        <form class="space-y-2" @submit.prevent="notifForm.post('/administration/notification-rules')">
                            <p class="font-semibold text-slate-700">Add Notification Rule</p>
                            <div class="grid grid-cols-3 gap-1.5">
                                <select v-model="notifForm.event_code" class="rounded-md border border-slate-300 px-2 py-1.5">
                                    <option value="document_expiry">Document / Visa Expiry</option>
                                    <option value="probation_end">Probation End Alert</option>
                                    <option value="payslip_published">Payslip Published</option>
                                    <option value="leave_approved">Leave Decision</option>
                                </select>
                                <Input v-model="notifForm.channel" placeholder="in_app_email" required />
                                <Input v-model="notifForm.lead_days" type="number" placeholder="Lead Days" required />
                            </div>
                            <Button type="submit" size="sm">Save Notification Rule</Button>
                        </form>
                        <form class="space-y-2" @submit.prevent="backupForm.post('/administration/backups')">
                            <p class="font-semibold text-slate-700">Trigger Snapshot Verification</p>
                            <div class="flex gap-2">
                                <Input v-model="backupForm.backup_label" placeholder="Snapshot Label" required />
                                <Button type="submit" size="sm" variant="secondary">Verify Snapshot</Button>
                            </div>
                        </form>
                    </div>
                    <div class="grid grid-cols-1 md:grid-cols-2 gap-3">
                        <div class="space-y-1.5">
                            <div v-if="canDeleteLogs && notificationRules.length > 0" class="flex items-center justify-between px-1 text-[11px] text-slate-600">
                                <label class="inline-flex items-center gap-1.5 cursor-pointer">
                                    <input type="checkbox" :checked="isAllNotifSelected" @change="toggleSelectAllNotif(($event.target as HTMLInputElement).checked)" />
                                    <span>Select All Rules</span>
                                </label>
                                <Button v-if="selectedNotifUuids.length > 0" size="sm" variant="destructive" class="h-6 px-2 text-[11px]" @click="deleteSelectedNotificationRules">
                                    Delete ({{ selectedNotifUuids.length }})
                                </Button>
                            </div>
                            <div v-for="nr in notificationRules" :key="nr.uuid" class="p-2 rounded bg-slate-50 border flex items-center justify-between gap-2">
                                <label class="flex items-center gap-2 min-w-0">
                                    <input v-if="canDeleteLogs" v-model="selectedNotifUuids" type="checkbox" :value="nr.uuid" />
                                    <span class="truncate"><strong>{{ nr.event_code }}</strong> ({{ nr.channel }})</span>
                                </label>
                                <div class="flex items-center gap-2 shrink-0">
                                    <Badge>{{ nr.lead_days }}d lead</Badge>
                                    <button v-if="canDeleteLogs" type="button" class="text-red-600 hover:underline font-medium" @click="deleteNotificationRule(nr.uuid)">Delete</button>
                                </div>
                            </div>
                        </div>
                        <div class="space-y-1.5">
                            <div v-if="canDeleteLogs && backupSnapshots.length > 0" class="flex items-center justify-between px-1 text-[11px] text-slate-600">
                                <label class="inline-flex items-center gap-1.5 cursor-pointer">
                                    <input type="checkbox" :checked="isAllBackupSelected" @change="toggleSelectAllBackups(($event.target as HTMLInputElement).checked)" />
                                    <span>Select All Snapshots</span>
                                </label>
                                <Button v-if="selectedBackupUuids.length > 0" size="sm" variant="destructive" class="h-6 px-2 text-[11px]" @click="deleteSelectedBackupSnapshots">
                                    Delete ({{ selectedBackupUuids.length }})
                                </Button>
                            </div>
                            <div v-for="bk in backupSnapshots" :key="bk.uuid" class="p-2 rounded bg-slate-50 border flex items-center justify-between gap-2">
                                <label class="flex items-center gap-2 min-w-0">
                                    <input v-if="canDeleteLogs" v-model="selectedBackupUuids" type="checkbox" :value="bk.uuid" />
                                    <span class="truncate"><strong>{{ bk.backup_label }}</strong> ({{ bk.checksum_sha256.slice(0, 12) }}...)</span>
                                </label>
                                <div class="flex items-center gap-2 shrink-0">
                                    <Badge variant="secondary">{{ bk.status }}</Badge>
                                    <button v-if="canDeleteLogs" type="button" class="text-red-600 hover:underline font-medium" @click="deleteBackupSnapshot(bk.uuid)">Delete</button>
                                </div>
                            </div>
                        </div>
                    </div>
                </CardContent>
            </Card>
        </div>

        <!-- Global Super Admin Clear / Purge Audit Trail Modal -->
        <div v-if="purgeModalOpen && canDeleteLogs" class="fixed inset-0 z-50 flex items-center justify-center bg-black/50 p-4">
            <div class="w-full max-w-md rounded-xl bg-white shadow-2xl overflow-hidden border">
                <div class="bg-red-700 px-5 py-3.5 text-white flex items-center justify-between">
                    <h3 class="font-semibold text-sm">Clear Audit Trail Logs</h3>
                    <button type="button" class="text-white/90 hover:text-white text-lg leading-none" @click="purgeModalOpen = false">&times;</button>
                </div>
                <div class="p-5 space-y-4 text-xs">
                    <p class="text-slate-600">As a <strong>Global Super Admin</strong>, you can archive/clear historical records. Recommend exporting Excel/PDF first.</p>
                    <div>
                        <label class="block font-medium text-slate-700 mb-1">Log Dataset</label>
                        <select v-model="purgeDataset" class="w-full rounded-md border border-slate-300 px-3 py-2 text-xs">
                            <option value="audit">System Mutation Audit Trail</option>
                            <option value="access">Sensitive PII / Banking Access Logs</option>
                            <option value="login">Authentication Login Telemetry</option>
                            <option value="security">Security Events</option>
                        </select>
                    </div>
                    <div>
                        <label class="block font-medium text-slate-700 mb-1">Retention / Purge Scope</label>
                        <select v-model="purgeScope" class="w-full rounded-md border border-slate-300 px-3 py-2 text-xs">
                            <option value="older_90_days">Delete entries older than 90 days</option>
                            <option value="older_30_days">Delete entries older than 30 days</option>
                            <option value="all">Purge ALL log entries in dataset</option>
                        </select>
                    </div>
                    <div class="flex justify-end gap-2 pt-2">
                        <Button type="button" variant="outline" size="sm" @click="purgeModalOpen = false">Cancel</Button>
                        <Button type="button" variant="destructive" size="sm" @click="executePurge">Confirm Clear</Button>
                    </div>
                </div>
            </div>
        </div>
    </AppLayout>
</template>
