<script setup lang="ts">
import { ref } from 'vue';
import { router, useForm } from '@inertiajs/vue3';
import AppLayout from '@/Layouts/AppLayout.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import { Badge } from '@/components/ui/badge';

const props = defineProps<{
    settings: Record<string, string>;
    apiClients: Array<{ id: number; uuid: string; name: string; key_prefix: string; scopes: string; is_active: boolean }>;
    ssoProviders: Array<{ id: number; uuid: string; provider_key: string; display_name: string; client_id: string; issuer_or_tenant_url: string | null; is_active: boolean }>;
    backups: Array<{ id: number; uuid: string; backup_label: string; checksum_sha256: string; status: string; completed_at: string }>;
}>();

const activeTab = ref<'branding' | 'pages' | 'smtp' | 'api_sso' | 'backup'>('branding');

const brandingForm = useForm<{
    site_title: string;
    site_subtitle: string;
    footer_text: string;
    primary_color: string;
    sidebar_color: string;
    accent_color: string;
    ess_banner_text: string;
    logo: File | null;
}>({
    site_title: props.settings.site_title ?? 'Noor Staffing Group',
    site_subtitle: props.settings.site_subtitle ?? 'Enterprise HRMS',
    footer_text: props.settings.footer_text ?? '',
    primary_color: props.settings.primary_color ?? '#059669',
    sidebar_color: props.settings.sidebar_color ?? '#0f172a',
    accent_color: props.settings.accent_color ?? '#10b981',
    ess_banner_text: props.settings.ess_banner_text ?? '',
    logo: null,
});

const moduleForm = useForm({
    per_page: Number(props.settings.per_page ?? 15),
    date_format: props.settings.date_format ?? 'Y-m-d',
    default_timezone: props.settings.default_timezone ?? 'UTC',
    module_organization: props.settings.module_organization ?? '1',
    module_employees: props.settings.module_employees ?? '1',
    module_leave_attendance: props.settings.module_leave_attendance ?? '1',
    module_payroll: props.settings.module_payroll ?? '1',
    module_recruitment: props.settings.module_recruitment ?? '1',
    module_talent_expenses: props.settings.module_talent_expenses ?? '1',
    module_reports: props.settings.module_reports ?? '1',
    module_ess: props.settings.module_ess ?? '1',
    label_organization: props.settings.label_organization ?? 'Organization & Entities',
    label_employees: props.settings.label_employees ?? 'Employees, Docs & Banking',
    label_leave_attendance: props.settings.label_leave_attendance ?? 'Leave & Attendance',
    label_payroll: props.settings.label_payroll ?? 'Compensation & Payroll',
    label_recruitment: props.settings.label_recruitment ?? 'Recruitment & Lifecycle',
    label_talent_expenses: props.settings.label_talent_expenses ?? 'Performance, Training & Expenses',
    label_reports: props.settings.label_reports ?? 'Reports & Analytics',
});

const smtpForm = useForm({
    smtp_host: props.settings.smtp_host ?? 'smtp.mailtrap.io',
    smtp_port: Number(props.settings.smtp_port ?? 587),
    smtp_encryption: props.settings.smtp_encryption ?? 'tls',
    smtp_username: props.settings.smtp_username ?? '',
    smtp_password: props.settings.smtp_password ?? '',
    smtp_from_address: props.settings.smtp_from_address ?? 'noreply@noorstaffing.com',
    smtp_from_name: props.settings.smtp_from_name ?? 'Enterprise HRMS',
});

const testEmailForm = useForm({
    test_recipient: 'admin@noorstaffing.com',
});

const apiForm = useForm({
    name: 'ERP / Payroll Webhook Sync',
    scopes: 'employees:read,payroll:export,attendance:write',
});

const ssoForm = useForm({
    provider_key: 'google',
    display_name: 'Google Workspace SSO',
    client_id: '',
    client_secret: '',
    issuer_or_tenant_url: 'https://accounts.google.com',
});

const backupForm = useForm({
    backup_label: `FULL-DB-SNAPSHOT-${new Date().toISOString().slice(0, 10)}`,
});
</script>

<template>
    <AppLayout>
        <div class="space-y-6">
            <div>
                <h1 class="text-2xl font-bold tracking-tight text-slate-900">System Settings, Branding, Page Manager, SMTP, API & Backup/Restore</h1>
                <p class="text-sm text-slate-500">Dynamically manage theme colors, logo, titles, page visibility, global pagination, SMTP mailer, API keys, SSO, and database backups.</p>
            </div>

            <div class="flex flex-wrap gap-2 border-b pb-2">
                <Button size="sm" :variant="activeTab === 'branding' ? 'default' : 'ghost'" @click="activeTab = 'branding'">Branding & Theme</Button>
                <Button size="sm" :variant="activeTab === 'pages' ? 'default' : 'ghost'" @click="activeTab = 'pages'">Page & Pagination Manager</Button>
                <Button size="sm" :variant="activeTab === 'smtp' ? 'default' : 'ghost'" @click="activeTab = 'smtp'">SMTP & Email</Button>
                <Button size="sm" :variant="activeTab === 'api_sso' ? 'default' : 'ghost'" @click="activeTab = 'api_sso'">API Keys & SSO Config</Button>
                <Button size="sm" :variant="activeTab === 'backup' ? 'default' : 'ghost'" @click="activeTab = 'backup'">Backup & Restore</Button>
            </div>

            <!-- Tab 1: Branding & Theme -->
            <Card v-if="activeTab === 'branding'">
                <CardHeader>
                    <CardTitle class="text-base">Brand Identity, Theme Colors, Title & Global Banner</CardTitle>
                    <CardDescription>Changes apply immediately across the entire navigation shell and all portals.</CardDescription>
                </CardHeader>
                <CardContent>
                    <form class="space-y-4 max-w-2xl" @submit.prevent="brandingForm.post('/administration/settings/branding', { forceFormData: true })">
                        <div class="grid grid-cols-2 gap-3">
                            <div><Label>Platform Title *</Label><Input v-model="brandingForm.site_title" required /></div>
                            <div><Label>Subtitle / Tagline *</Label><Input v-model="brandingForm.site_subtitle" required /></div>
                        </div>
                        <div class="grid grid-cols-3 gap-3">
                            <div><Label>Primary Color</Label><Input v-model="brandingForm.primary_color" type="color" class="h-10" /></div>
                            <div><Label>Sidebar Color</Label><Input v-model="brandingForm.sidebar_color" type="color" class="h-10" /></div>
                            <div><Label>Accent Color</Label><Input v-model="brandingForm.accent_color" type="color" class="h-10" /></div>
                        </div>
                        <div>
                            <Label>Upload Organization Logo (PNG/SVG/JPG)</Label>
                            <input type="file" accept="image/*" class="mt-1 block text-xs" @change="(e: Event) => { brandingForm.logo = (e.target as HTMLInputElement).files?.[0] ?? null; }" />
                        </div>
                        <div><Label>Global Top Announcement Banner (Optional)</Label><Input v-model="brandingForm.ess_banner_text" placeholder="e.g. Year-end payroll cutoff is Dec 24 at 5:00 PM." /></div>
                        <div><Label>Footer Text</Label><Input v-model="brandingForm.footer_text" /></div>
                        <Button type="submit">Save Branding & Theme</Button>
                    </form>
                </CardContent>
            </Card>

            <!-- Tab 2: Page & Pagination Management -->
            <Card v-if="activeTab === 'pages'">
                <CardHeader>
                    <CardTitle class="text-base">Dynamic Page / Module Management & Global Pagination</CardTitle>
                    <CardDescription>Control rows per page across paginated views, enable/disable modules, and customize navigation labels.</CardDescription>
                </CardHeader>
                <CardContent>
                    <form class="space-y-4 max-w-3xl text-xs" @submit.prevent="moduleForm.post('/administration/settings/modules')">
                        <div class="grid grid-cols-3 gap-3 border-b pb-4">
                            <div>
                                <Label>Rows Per Page (Pagination) *</Label>
                                <select v-model="moduleForm.per_page" class="mt-1 w-full rounded-md border border-slate-300 px-2 py-2 text-sm">
                                    <option :value="5">5 rows / page</option>
                                    <option :value="10">10 rows / page</option>
                                    <option :value="15">15 rows / page</option>
                                    <option :value="25">25 rows / page</option>
                                    <option :value="50">50 rows / page</option>
                                </select>
                            </div>
                            <div><Label>Default Date Format</Label><Input v-model="moduleForm.date_format" /></div>
                            <div><Label>Default System Timezone</Label><Input v-model="moduleForm.default_timezone" /></div>
                        </div>

                        <div class="grid grid-cols-2 gap-3">
                            <div class="flex items-center gap-2">
                                <select v-model="moduleForm.module_organization" class="rounded border px-2 py-1.5"><option value="1">Enabled</option><option value="0">Hidden</option></select>
                                <Input v-model="moduleForm.label_organization" />
                            </div>
                            <div class="flex items-center gap-2">
                                <select v-model="moduleForm.module_employees" class="rounded border px-2 py-1.5"><option value="1">Enabled</option><option value="0">Hidden</option></select>
                                <Input v-model="moduleForm.label_employees" />
                            </div>
                            <div class="flex items-center gap-2">
                                <select v-model="moduleForm.module_leave_attendance" class="rounded border px-2 py-1.5"><option value="1">Enabled</option><option value="0">Hidden</option></select>
                                <Input v-model="moduleForm.label_leave_attendance" />
                            </div>
                            <div class="flex items-center gap-2">
                                <select v-model="moduleForm.module_payroll" class="rounded border px-2 py-1.5"><option value="1">Enabled</option><option value="0">Hidden</option></select>
                                <Input v-model="moduleForm.label_payroll" />
                            </div>
                            <div class="flex items-center gap-2">
                                <select v-model="moduleForm.module_recruitment" class="rounded border px-2 py-1.5"><option value="1">Enabled</option><option value="0">Hidden</option></select>
                                <Input v-model="moduleForm.label_recruitment" />
                            </div>
                            <div class="flex items-center gap-2">
                                <select v-model="moduleForm.module_talent_expenses" class="rounded border px-2 py-1.5"><option value="1">Enabled</option><option value="0">Hidden</option></select>
                                <Input v-model="moduleForm.label_talent_expenses" />
                            </div>
                            <div class="flex items-center gap-2">
                                <select v-model="moduleForm.module_reports" class="rounded border px-2 py-1.5"><option value="1">Enabled</option><option value="0">Hidden</option></select>
                                <Input v-model="moduleForm.label_reports" />
                            </div>
                            <div class="flex items-center gap-2">
                                <select v-model="moduleForm.module_ess" class="rounded border px-2 py-1.5"><option value="1">Enabled</option><option value="0">Hidden</option></select>
                                <span class="font-medium">Employee Self-Service (ESS) Portal</span>
                            </div>
                        </div>

                        <Button type="submit">Save Page & Pagination Configuration</Button>
                    </form>
                </CardContent>
            </Card>

            <!-- Tab 3: SMTP & Email -->
            <div v-if="activeTab === 'smtp'" class="grid grid-cols-1 lg:grid-cols-2 gap-6">
                <Card>
                    <CardHeader><CardTitle class="text-base">SMTP Mail Server Configuration</CardTitle></CardHeader>
                    <CardContent>
                        <form class="space-y-3" @submit.prevent="smtpForm.post('/administration/settings/smtp')">
                            <div class="grid grid-cols-3 gap-2">
                                <div class="col-span-2"><Label>SMTP Host *</Label><Input v-model="smtpForm.smtp_host" required /></div>
                                <div><Label>Port *</Label><Input v-model="smtpForm.smtp_port" type="number" required /></div>
                            </div>
                            <div class="grid grid-cols-3 gap-2">
                                <div>
                                    <Label>Encryption</Label>
                                    <select v-model="smtpForm.smtp_encryption" class="mt-1 w-full rounded-md border border-slate-300 px-2 py-2 text-sm">
                                        <option value="tls">TLS</option>
                                        <option value="ssl">SSL</option>
                                        <option value="none">None</option>
                                    </select>
                                </div>
                                <div><Label>Username</Label><Input v-model="smtpForm.smtp_username" /></div>
                                <div><Label>Password (Encrypted)</Label><Input v-model="smtpForm.smtp_password" type="password" /></div>
                            </div>
                            <div class="grid grid-cols-2 gap-2">
                                <div><Label>From Email *</Label><Input v-model="smtpForm.smtp_from_address" type="email" required /></div>
                                <div><Label>From Name *</Label><Input v-model="smtpForm.smtp_from_name" required /></div>
                            </div>
                            <Button type="submit">Save SMTP Settings</Button>
                        </form>
                    </CardContent>
                </Card>

                <Card>
                    <CardHeader><CardTitle class="text-base">Send Verification Test Email</CardTitle></CardHeader>
                    <CardContent>
                        <form class="space-y-3" @submit.prevent="testEmailForm.post('/administration/settings/smtp/test')">
                            <div><Label>Recipient Email Address</Label><Input v-model="testEmailForm.test_recipient" type="email" required /></div>
                            <Button type="submit" variant="secondary">Dispatch Test Email</Button>
                        </form>
                    </CardContent>
                </Card>
            </div>

            <!-- Tab 4: API Configuration & SSO Management -->
            <div v-if="activeTab === 'api_sso'" class="grid grid-cols-1 lg:grid-cols-2 gap-6 text-xs">
                <Card>
                    <CardHeader><CardTitle class="text-base">Scoped REST API Keys ({{ apiClients.length }})</CardTitle></CardHeader>
                    <CardContent class="space-y-3">
                        <form class="space-y-2 border-b pb-3" @submit.prevent="apiForm.post('/administration/settings/api-clients')">
                            <Input v-model="apiForm.name" placeholder="Client Integration Name" required />
                            <Input v-model="apiForm.scopes" placeholder="employees:read,payroll:export" required />
                            <Button type="submit" size="sm">Generate API Key</Button>
                        </form>
                        <div v-for="api in apiClients" :key="api.uuid" class="p-2.5 rounded bg-slate-50 border flex items-center justify-between">
                            <div>
                                <p class="font-semibold">{{ api.name }} (<span class="font-mono">{{ api.key_prefix }}...</span>)</p>
                                <p class="text-slate-500">Scopes: {{ api.scopes }}</p>
                            </div>
                            <Button size="sm" variant="destructive" @click="router.delete(`/administration/settings/api-clients/${api.uuid}`)">Revoke</Button>
                        </div>
                    </CardContent>
                </Card>

                <Card>
                    <CardHeader><CardTitle class="text-base">Enterprise SSO Providers ({{ ssoProviders.length }})</CardTitle></CardHeader>
                    <CardContent class="space-y-3">
                        <form class="space-y-2 border-b pb-3" @submit.prevent="ssoForm.post('/administration/settings/sso', { onSuccess: () => ssoForm.reset('client_id', 'client_secret') })">
                            <div class="grid grid-cols-2 gap-2">
                                <select v-model="ssoForm.provider_key" class="rounded-md border border-slate-300 px-2 py-1.5">
                                    <option value="google">Google Workspace</option>
                                    <option value="azure">Microsoft Entra ID (Azure AD)</option>
                                    <option value="okta">Okta OIDC</option>
                                    <option value="saml">Custom SAML 2.0</option>
                                </select>
                                <Input v-model="ssoForm.display_name" placeholder="Display Name" required />
                            </div>
                            <div class="grid grid-cols-2 gap-2">
                                <Input v-model="ssoForm.client_id" placeholder="OAuth Client ID" required />
                                <Input v-model="ssoForm.client_secret" type="password" placeholder="Client Secret" required />
                            </div>
                            <Input v-model="ssoForm.issuer_or_tenant_url" placeholder="Issuer / Tenant Discovery URL" />
                            <Button type="submit" size="sm" variant="secondary">Save SSO Provider</Button>
                        </form>
                        <div v-for="sso in ssoProviders" :key="sso.uuid" class="p-2.5 rounded bg-slate-50 border flex items-center justify-between">
                            <div>
                                <p class="font-semibold">{{ sso.display_name }} ({{ sso.provider_key.toUpperCase() }})</p>
                                <p class="text-slate-500 font-mono">Client ID: {{ sso.client_id }}</p>
                            </div>
                            <Button size="sm" variant="destructive" @click="router.delete(`/administration/settings/sso/${sso.uuid}`)">Delete</Button>
                        </div>
                    </CardContent>
                </Card>
            </div>

            <!-- Tab 5: Backup & Restore -->
            <Card v-if="activeTab === 'backup'">
                <CardHeader>
                    <CardTitle class="text-base">Database Backup Snapshots & One-Click Restore ({{ backups.length }})</CardTitle>
                    <CardDescription>Create SHA-256 verified JSON/DB snapshots, download archives, or restore system configuration state.</CardDescription>
                </CardHeader>
                <CardContent class="space-y-4 text-xs">
                    <form class="flex gap-2 max-w-lg" @submit.prevent="backupForm.post('/administration/settings/backups')">
                        <Input v-model="backupForm.backup_label" placeholder="Backup Snapshot Label" required />
                        <Button type="submit" size="sm">Create Full Backup</Button>
                    </form>
                    <div class="space-y-2">
                        <div v-for="bk in backups" :key="bk.uuid" class="p-3 rounded bg-slate-50 border flex items-center justify-between">
                            <div>
                                <p class="font-semibold text-sm">{{ bk.backup_label }}</p>
                                <p class="text-slate-500 font-mono">SHA-256: {{ bk.checksum_sha256.slice(0, 20) }}... · {{ bk.completed_at }}</p>
                            </div>
                            <div class="flex items-center gap-2">
                                <Badge :variant="bk.status === 'restored' ? 'default' : 'secondary'">{{ bk.status }}</Badge>
                                <a :href="`/administration/settings/backups/${bk.uuid}/download`" class="text-emerald-700 font-medium underline">Download</a>
                                <Button size="sm" variant="outline" @click="router.post(`/administration/settings/backups/${bk.uuid}/restore`)">Restore Snapshot</Button>
                            </div>
                        </div>
                    </div>
                </CardContent>
            </Card>
        </div>
    </AppLayout>
</template>
