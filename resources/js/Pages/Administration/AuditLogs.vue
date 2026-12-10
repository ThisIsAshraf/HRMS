<script setup lang="ts">
import { useForm } from '@inertiajs/vue3';
import AppLayout from '@/Layouts/AppLayout.vue';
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
        <div class="space-y-6">
            <div>
                <h1 class="text-2xl font-bold tracking-tight text-slate-900">Security Governance, Privacy Controls, Retention, Backups & Audit Logs</h1>
                <p class="text-sm text-slate-500">Data retention policies, country privacy regulations, configurable notifications, encrypted backup verification, and immutable audit trails.</p>
            </div>

            <!-- Governance Controls Grid -->
            <div class="grid grid-cols-1 lg:grid-cols-2 gap-6 text-xs">
                <Card>
                    <CardHeader><CardTitle class="text-base">Data Retention Policies & Country Privacy Controls</CardTitle></CardHeader>
                    <CardContent class="space-y-3">
                        <form class="space-y-2 border-b pb-3" @submit.prevent="retentionForm.post('/administration/retention-policies')">
                            <div class="grid grid-cols-3 gap-2">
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

                        <form class="space-y-2 border-b pb-3" @submit.prevent="privacyForm.post('/administration/privacy-controls')">
                            <div class="grid grid-cols-3 gap-2">
                                <select v-model="privacyForm.country_id" class="rounded-md border border-slate-300 px-2 py-1.5">
                                    <option v-for="c in countries" :key="c.id" :value="c.id">{{ c.name }}</option>
                                </select>
                                <Input v-model="privacyForm.regulation_name" placeholder="GDPR / DPDP / CCPA" required />
                                <Input v-model="privacyForm.data_residency_region" placeholder="Region" required />
                            </div>
                            <Button type="submit" size="sm" variant="secondary">Save Privacy Control</Button>
                        </form>

                        <div v-for="rp in retentionPolicies" :key="rp.id" class="p-2 rounded bg-slate-50 border flex justify-between">
                            <span><strong>{{ rp.data_category }}</strong> · {{ rp.retention_months }} months</span>
                            <Badge variant="outline">{{ rp.action_on_expiry }}</Badge>
                        </div>
                        <div v-for="pc in privacyControls" :key="pc.id" class="p-2 rounded bg-emerald-50/50 border flex justify-between">
                            <span><strong>{{ pc.country_name }}</strong> · {{ pc.regulation_name }}</span>
                            <span class="font-mono">{{ pc.data_residency_region }}</span>
                        </div>
                    </CardContent>
                </Card>

                <Card>
                    <CardHeader><CardTitle class="text-base">Configurable Notifications & Backup / Recovery Verification</CardTitle></CardHeader>
                    <CardContent class="space-y-3">
                        <form class="space-y-2 border-b pb-3" @submit.prevent="notifForm.post('/administration/notification-rules')">
                            <div class="grid grid-cols-3 gap-2">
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

                        <form class="flex gap-2 border-b pb-3" @submit.prevent="backupForm.post('/administration/backups')">
                            <Input v-model="backupForm.backup_label" placeholder="Snapshot Label" required />
                            <Button type="submit" size="sm" variant="secondary">Verify Backup Snapshot</Button>
                        </form>

                        <div v-for="nr in notificationRules" :key="nr.uuid" class="p-2 rounded bg-slate-50 border flex justify-between">
                            <span><strong>{{ nr.event_code }}</strong> ({{ nr.channel }})</span>
                            <Badge>{{ nr.lead_days }}d lead</Badge>
                        </div>
                        <div v-for="bk in backupSnapshots" :key="bk.uuid" class="p-2 rounded bg-slate-50 border flex justify-between">
                            <span><strong>{{ bk.backup_label }}</strong> ({{ bk.checksum_sha256.slice(0, 12) }}...)</span>
                            <Badge variant="secondary">{{ bk.status }}</Badge>
                        </div>
                    </CardContent>
                </Card>
            </div>

            <!-- Login History, Security Events, PII Access & Immutable Audit Logs -->
            <div class="grid grid-cols-1 lg:grid-cols-2 gap-6 text-xs">
                <Card>
                    <CardHeader><CardTitle class="text-base">Authentication Login History ({{ loginLogs.length }}) & Security Events</CardTitle></CardHeader>
                    <CardContent class="space-y-2 max-h-80 overflow-y-auto">
                        <div v-for="l in loginLogs" :key="l.id" class="p-2 rounded bg-slate-50 border flex justify-between">
                            <span>{{ l.email_attempted }} ({{ l.ip_address ?? '127.0.0.1' }})</span>
                            <Badge :variant="l.status === 'success' ? 'default' : 'destructive'">{{ l.status }}</Badge>
                        </div>
                        <div v-for="e in securityEvents" :key="e.id" class="p-2 rounded bg-red-50/50 border flex justify-between">
                            <span><strong>{{ e.event_type }}</strong>: {{ e.description }}</span>
                            <Badge variant="destructive">{{ e.severity }}</Badge>
                        </div>
                    </CardContent>
                </Card>

                <Card>
                    <CardHeader><CardTitle class="text-base">Sensitive PII Access & Immutable Audit Trail</CardTitle></CardHeader>
                    <CardContent class="space-y-2 max-h-80 overflow-y-auto">
                        <div v-for="d in dataAccessLogs" :key="d.id" class="p-2 rounded bg-amber-50/50 border flex justify-between">
                            <span>PII Read: <strong>{{ d.target_table }}</strong> ({{ d.access_type }})</span>
                            <span class="font-mono">{{ d.accessed_at }}</span>
                        </div>
                        <div v-for="a in auditLogs" :key="a.id" class="p-2 rounded bg-slate-50 border flex justify-between">
                            <span><strong>{{ a.event_type }}</strong> · {{ a.auditable_type }} #{{ a.auditable_id }}</span>
                            <span class="font-mono">{{ a.occurred_at }}</span>
                        </div>
                    </CardContent>
                </Card>
            </div>
        </div>
    </AppLayout>
</template>
