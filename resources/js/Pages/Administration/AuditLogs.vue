<script setup lang="ts">
import { computed, ref , watch } from "vue";
import { useForm , usePage } from "@inertiajs/vue3";
import AppLayout from '@/Layouts/AppLayout.vue';
import ModuleSectionSwitcher from '@/components/ModuleSectionSwitcher.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { Badge } from '@/components/ui/badge';

const props = defineProps<{
    loginLogs: Array<{ id: number; email_attempted: string; status: string; ip_address: string | null; logged_at: string }>;
    securityEvents: Array<{ id: number; event_type: string; severity: string; description: string; occurred_at: string }>;
    dataAccessLogs: Array<{ id: number; target_table: string; access_type: string; accessed_at: string }>;
    auditLogs: Array<{ id: number; event_type: string; auditable_type: string; auditable_id: number; occurred_at: string }>;
    retentionPolicies: Array<{ id: number; country_name: string | null; data_category: string; retention_months: number; action_on_expiry: string }>;
    privacyControls: Array<{ id: number; country_name: string; iso2: string; regulation_name: string; data_residency_region: string }>;
    notificationRules: Array<{ id: number; uuid: string; event_code: string; channel: string; lead_days: number }>;
    backupSnapshots: Array<{ id: number; uuid: string; backup_label: string; checksum_sha256: string; status: string; completed_at: string }>;
    countries: Array<{ id: number; iso2: string; name: string }>;
}>();

const activeSection = ref('audit_trail');

const _cfgPage = usePage<{ platformSettings?: Record<string, string> }>();
const _cfg = computed(() => _cfgPage.props.platformSettings ?? {});
const _rawSections = computed(() => [
    { key: 'audit_trail', label: 'Immutable Audit & PII Access Logs', count: props.auditLogs.length + props.dataAccessLogs.length },
    { key: 'login_security', label: 'Login History & Security Events', count: props.loginLogs.length + props.securityEvents.length },
    { key: 'privacy_retention', label: 'Data Retention & Country Privacy', count: props.retentionPolicies.length + props.privacyControls.length },
    { key: 'notifications_backups', label: 'Notification Rules & Snapshots', count: props.notificationRules.length + props.backupSnapshots.length },
]);
const sections = computed(() => _rawSections.value.filter((item) => {
    const req: string[] = [];
    if (req.includes(item.key)) return true;
    return (_cfg.value['audit_tab_' + item.key] ?? '1') === '1';
}));
watch(sections, (list) => {
    if (list.length > 0 && !list.some((item) => item.key === activeSection.value)) {
        activeSection.value = list[0].key;
    }
}, { immediate: true });

const retentionForm = useForm({
    country_id: '',
    data_category: 'terminated_employee_records',
    retention_months: 84,
    action_on_expiry: 'anonymize',
});

const privacyForm = useForm({
    country_id: props.countries[0]?.id ?? '',
    regulation_name: 'GDPR / Country Data Protection',
    data_residency_region: 'eu-west-1',
});

const notifForm = useForm({
    event_code: 'document_expiry',
    channel: 'in_app_email',
    lead_days: 30,
});

const backupForm = useForm({
    backup_label: `HRMS-SNAPSHOT-${new Date().toISOString().slice(0, 10)}`,
});
</script>

<template>
    <AppLayout>
        <div class="space-y-5">
            <div>
                <h1 class="text-2xl font-bold tracking-tight text-slate-900">Security Governance, Privacy Controls & Audit Logs</h1>
                <p class="text-sm text-slate-500">Select a compliance or audit log module below to inspect trails or configure retention, privacy, and alert rules.</p>
            </div>

            <ModuleSectionSwitcher v-model="activeSection" title="Select Governance / Audit Module" :sections="sections" />

            <!-- 1. IMMUTABLE AUDIT & PII ACCESS LOGS -->
            <Card v-if="activeSection === 'audit_trail'">
                <CardHeader><CardTitle class="text-base">Immutable Audit Trail ({{ auditLogs.length }}) & PII Access Logs ({{ dataAccessLogs.length }})</CardTitle></CardHeader>
                <CardContent class="grid grid-cols-1 lg:grid-cols-2 gap-4 text-xs">
                    <div class="space-y-1.5">
                        <p class="font-semibold text-slate-800">System Mutation Audit Trail</p>
                        <div v-for="a in auditLogs" :key="a.id" class="p-2 rounded bg-slate-50 border flex justify-between">
                            <span><strong>{{ a.event_type }}</strong> · {{ a.auditable_type }} #{{ a.auditable_id }}</span>
                            <span class="font-mono">{{ a.occurred_at }}</span>
                        </div>
                    </div>
                    <div class="space-y-1.5">
                        <p class="font-semibold text-slate-800">Sensitive PII / Banking Access Logs</p>
                        <div v-for="d in dataAccessLogs" :key="d.id" class="p-2 rounded bg-amber-50/50 border flex justify-between">
                            <span>PII Read: <strong>{{ d.target_table }}</strong> ({{ d.access_type }})</span>
                            <span class="font-mono">{{ d.accessed_at }}</span>
                        </div>
                    </div>
                </CardContent>
            </Card>

            <!-- 2. LOGIN HISTORY & SECURITY EVENTS -->
            <Card v-if="activeSection === 'login_security'">
                <CardHeader><CardTitle class="text-base">Authentication Login History ({{ loginLogs.length }}) & Security Events ({{ securityEvents.length }})</CardTitle></CardHeader>
                <CardContent class="grid grid-cols-1 lg:grid-cols-2 gap-4 text-xs">
                    <div class="space-y-1.5">
                        <p class="font-semibold text-slate-800">Login Attempts</p>
                        <div v-for="l in loginLogs" :key="l.id" class="p-2 rounded bg-slate-50 border flex justify-between">
                            <span>{{ l.email_attempted }} ({{ l.ip_address ?? '127.0.0.1' }})</span>
                            <Badge :variant="l.status === 'success' ? 'default' : 'destructive'">{{ l.status }}</Badge>
                        </div>
                    </div>
                    <div class="space-y-1.5">
                        <p class="font-semibold text-slate-800">Security Events</p>
                        <div v-for="e in securityEvents" :key="e.id" class="p-2 rounded bg-red-50/50 border flex justify-between">
                            <span><strong>{{ e.event_type }}</strong>: {{ e.description }}</span>
                            <Badge variant="destructive">{{ e.severity }}</Badge>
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
