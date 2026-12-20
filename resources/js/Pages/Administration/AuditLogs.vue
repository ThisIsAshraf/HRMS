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
const selectedAuditIds = ref<number[]>([]);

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

const deleteSelectedAuditLogs = (): void => {
    if (!props.canDeleteLogs || selectedAuditIds.value.length === 0) return;
    router.delete("/administration/audit/logs", {
        data: { dataset: "audit", ids: selectedAuditIds.value },
        onSuccess: () => {
            selectedAuditIds.value = [];
        },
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
                    <Button v-if="canDeleteLogs && selectedAuditIds.length > 0" variant="destructive" size="sm" @click="deleteSelectedAuditLogs">
                        Delete Selected ({{ selectedAuditIds.length }})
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

            <Card v-if="activeSection === 'audit_trail'">
                <CardHeader><CardTitle class="text-base">Immutable Audit Trail ({{ auditLogs.total }}) & PII Access Logs ({{ dataAccessLogs.total }})</CardTitle></CardHeader>
                <CardContent class="grid grid-cols-1 lg:grid-cols-2 gap-4 text-xs">
                    <div class="space-y-1.5">
                        <p class="font-semibold text-slate-800">System Mutation Audit Trail (Who · What · Where · When)</p>
                        <div v-for="a in auditLogs.data" :key="a.id" class="p-2.5 rounded bg-slate-50 border space-y-1">
                            <div class="flex justify-between gap-2">
                                <label class="flex items-center gap-2 font-semibold text-slate-900">
                                    <input v-if="canDeleteLogs" v-model="selectedAuditIds" type="checkbox" :value="a.id" />
                                    <span>{{ a.action }} · {{ a.auditable_type }} #{{ a.auditable_id }}</span>
                                </label>
                                <span class="font-mono text-slate-600">{{ a.occurred_at }}</span>
                            </div>
                            <p class="text-slate-600">Actor: <strong>{{ a.actor_name || 'System' }}</strong> ({{ a.actor_email || 'n/a' }}) · IP: <span class="font-mono">{{ a.ip_address || 'n/a' }}</span></p>
                            <p v-if="a.new_values" class="text-[11px] text-slate-500 break-all">{{ a.new_values }}</p>
                        </div>
                        <p class="text-[11px] text-slate-500">Page {{ auditLogs.current_page }} of {{ auditLogs.last_page }}</p>
                    </div>
                    <div class="space-y-1.5">
                        <p class="font-semibold text-slate-800">Sensitive PII / Banking Access Logs</p>
                        <div v-for="d in dataAccessLogs.data" :key="d.id" class="p-2.5 rounded bg-amber-50/50 border flex justify-between gap-2">
                            <div>
                                <p><strong>{{ d.resource_type }}</strong> #{{ d.resource_id ?? '-' }} ({{ d.access_type }})</p>
                                <p class="text-slate-600">Actor: {{ d.actor_name || 'System' }} · IP: <span class="font-mono">{{ d.ip_address || 'n/a' }}</span></p>
                            </div>
                            <span class="font-mono">{{ d.accessed_at }}</span>
                        </div>
                    </div>
                </CardContent>
            </Card>

            <Card v-if="activeSection === 'login_security'">
                <CardHeader><CardTitle class="text-base">Authentication Login History ({{ loginLogs.total }}) & Security Events ({{ securityEvents.total }})</CardTitle></CardHeader>
                <CardContent class="grid grid-cols-1 lg:grid-cols-2 gap-4 text-xs">
                    <div class="space-y-1.5">
                        <p class="font-semibold text-slate-800">Login Telemetry</p>
                        <div v-for="l in loginLogs.data" :key="l.id" class="p-2.5 rounded bg-slate-50 border flex justify-between gap-2">
                            <div>
                                <p class="font-semibold">{{ l.email_attempted }} ({{ l.auth_method }})</p>
                                <p class="text-slate-600">IP: <span class="font-mono">{{ l.ip_address || 'n/a' }}</span> · {{ l.logged_at }}</p>
                                <p class="text-[11px] text-slate-500 truncate max-w-md">{{ l.user_agent || '' }}</p>
                            </div>
                            <Badge :variant="l.status === 'success' ? 'default' : 'destructive'">{{ l.status }}</Badge>
                        </div>
                    </div>
                    <div class="space-y-1.5">
                        <p class="font-semibold text-slate-800">Security Events</p>
                        <div v-for="e in securityEvents.data" :key="e.id" class="p-2.5 rounded bg-red-50/50 border flex justify-between gap-2">
                            <div>
                                <p class="font-semibold">{{ e.event_type }} · {{ e.actor_name || 'System' }}</p>
                                <p class="text-slate-600">IP: <span class="font-mono">{{ e.ip_address || 'n/a' }}</span> · {{ e.occurred_at }}</p>
                            </div>
                            <Badge variant="destructive">{{ e.severity }}</Badge>
                        </div>
                    </div>
                </CardContent>
            </Card>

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
                            <div v-for="nr in notificationRules" :key="nr.uuid" class="p-2 rounded bg-slate-50 border flex justify-between">
                                <span><strong>{{ nr.event_code }}</strong> ({{ nr.channel }})</span>
                                <Badge>{{ nr.lead_days }}d lead</Badge>
                            </div>
                        </div>
                        <div class="space-y-1.5">
                            <div v-for="bk in backupSnapshots" :key="bk.uuid" class="p-2 rounded bg-slate-50 border flex justify-between">
                                <span><strong>{{ bk.backup_label }}</strong> ({{ bk.checksum_sha256.slice(0, 12) }}...)</span>
                                <Badge variant="secondary">{{ bk.status }}</Badge>
                            </div>
                        </div>
                    </div>
                </CardContent>
            </Card>
        </div>
    </AppLayout>
</template>
