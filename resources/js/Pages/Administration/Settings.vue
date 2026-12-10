<script setup lang="ts">
import { computed, ref, watch } from 'vue';
import { router, useForm } from '@inertiajs/vue3';
import AppLayout from '@/Layouts/AppLayout.vue';
import FileDropzone from '@/components/FileDropzone.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import { Badge } from '@/components/ui/badge';

const props = defineProps<{
    initialTab?: string;
    settings: Record<string, string>;
    legalEntities?: Array<{ id: number; code: string; legal_name: string; timezone: string; country_name: string; currency_code: string }>;
    branches?: Array<{ id: number; code: string; name: string; timezone: string; legal_entity_code: string }>;
    currencies?: Array<{ id: number; code: string; name: string; symbol: string }>;
    roles?: Array<{ id: number; code: string; name: string }>;
    apiClients: Array<{ id: number; uuid: string; name: string; key_prefix: string; scopes: string; expires_at: string | null; is_active: boolean; created_at: string }>;
    apiLogs?: Array<{ id: number; action: string; auditable_type: string; occurred_at: string }>;
    ssoProviders: Array<{ id: number; uuid: string; provider_key: string; display_name: string; client_id: string; issuer_or_tenant_url: string | null; is_active: boolean }>;
    backups: Array<{ id: number; uuid: string; backup_label: string; checksum_sha256: string; status: string; completed_at: string }>;
}>();

const activeTab = ref<string>(props.initialTab || 'branding');
watch(() => props.initialTab, (val) => {
    if (val) activeTab.value = val;
});

const tabTitles: Record<string, string> = {
    branding: 'Settings: Branding & Theme',
    datetime: 'Settings: Date & Multi-Timezone',
    currency: 'Settings: Currency & Exchange Rates',
    pages: 'Settings: Pages & Pagination Manager',
    smtp: 'Settings: Outgoing SMTP & Corporate Signature',
    sso: 'Settings: Google & Microsoft SSO',
    api: 'Settings: API Keys & RBAC',
    backup: 'Settings: Backup & Recovery',
};

// 1. BRANDING & THEME
const brandingForm = useForm<{
    site_title: string;
    site_subtitle: string;
    org_prefix: string;
    login_headline: string;
    login_subtitle: string;
    login_footer: string;
    footer_text: string;
    show_logo: string;
    logo_max_height: string;
    logo_max_width: string;
    remove_logo: boolean;
    primary_color: string;
    sidebar_color: string;
    sidebar_text_color: string;
    accent_color: string;
    ess_banner_text: string;
    logo: File | null;
}>({
    site_title: props.settings.site_title ?? 'Noor Staffing Group',
    site_subtitle: props.settings.site_subtitle ?? 'Enterprise HRMS',
    org_prefix: props.settings.org_prefix ?? 'NSG',
    login_headline: props.settings.login_headline ?? 'Enterprise Workforce Intelligence',
    login_subtitle: props.settings.login_subtitle ?? '',
    login_footer: props.settings.login_footer ?? 'Authorized Personnel Only. All activities are monitored and audited.',
    footer_text: props.settings.footer_text ?? 'Enterprise Multi-Country HRMS',
    show_logo: props.settings.show_logo ?? '1',
    logo_max_height: props.settings.logo_max_height ?? '38',
    logo_max_width: props.settings.logo_max_width ?? '170',
    remove_logo: false,
    primary_color: props.settings.primary_color ?? '#0284c7',
    sidebar_color: props.settings.sidebar_color ?? '#7d1c2f',
    sidebar_text_color: props.settings.sidebar_text_color ?? '#e2e8f0',
    accent_color: props.settings.accent_color ?? '#0284c7',
    ess_banner_text: props.settings.ess_banner_text ?? '',
    logo: null,
});

// 2. DATE & MULTI-TIMEZONE
const entityTzMap = ref<Record<string, string>>(
    Object.fromEntries((props.legalEntities ?? []).map((le) => [String(le.id), le.timezone]))
);
const branchTzMap = ref<Record<string, string>>(
    Object.fromEntries((props.branches ?? []).map((b) => [String(b.id), b.timezone]))
);

const dtForm = useForm({
    default_timezone: props.settings.default_timezone ?? 'UTC',
    date_format: props.settings.date_format ?? 'Y-m-d',
    time_format: props.settings.time_format ?? 'h:i:s A',
    entity_timezones: entityTzMap.value,
    branch_timezones: branchTzMap.value,
});

const livePreviewTime = computed(() => {
    try {
        return new Intl.DateTimeFormat('en-CA', {
            timeZone: dtForm.default_timezone || 'UTC',
            year: 'numeric',
            month: '2-digit',
            day: '2-digit',
            hour: '2-digit',
            minute: '2-digit',
            second: '2-digit',
            hour12: dtForm.time_format.includes('A'),
        }).format(new Date()) + ` (${dtForm.default_timezone})`;
    } catch {
        return new Date().toISOString();
    }
});

// 3. CURRENCY & EXCHANGE RATES
const parsedRates = (): Record<string, string> => {
    try {
        const obj = JSON.parse(props.settings.exchange_rates || '{}') as Record<string, number | string>;
        return Object.fromEntries(Object.entries(obj).map(([k, v]) => [k, String(v)]));
    } catch {
        return { USD: '1', BDT: '119.5', PHP: '58.2', INR: '84.1', PEN: '3.75', COP: '4250' };
    }
};

const currencyForm = useForm({
    base_reporting_currency: props.settings.base_reporting_currency ?? 'USD',
    exchange_rates: parsedRates(),
});

// 4. PAGES & PAGINATION
const modulesForm = useForm({
    per_page: Number(props.settings.per_page ?? 15),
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

// 5. SMTP & CORPORATE EMAIL SIGNATURE
const parsedSigModules = (): string[] => {
    try {
        const arr = JSON.parse(props.settings.email_signature_modules || '[]');
        return Array.isArray(arr) ? arr : ['offer_letters', 'payslips', 'smtp_test'];
    } catch {
        return ['offer_letters', 'payslips', 'smtp_test'];
    }
};

const smtpForm = useForm({
    smtp_host: props.settings.smtp_host ?? 'smtp.mailtrap.io',
    smtp_port: props.settings.smtp_port ?? '587',
    smtp_encryption: props.settings.smtp_encryption ?? 'tls',
    smtp_username: props.settings.smtp_username ?? '',
    smtp_password: props.settings.smtp_password ?? '',
    smtp_from_address: props.settings.smtp_from_address ?? 'noreply@noorstaffing.com',
    smtp_from_name: props.settings.smtp_from_name ?? 'Noor Staffing HR Desk',
    email_signature_enabled: props.settings.email_signature_enabled ?? '1',
    email_signature_modules: parsedSigModules(),
    email_signature_closing: props.settings.email_signature_closing ?? 'Should you have any questions, please let me know.',
    email_signature_name: props.settings.email_signature_name ?? 'HR Operations Desk',
    email_signature_title: props.settings.email_signature_title ?? 'Global People & Compliance Team',
    email_signature_company: props.settings.email_signature_company ?? 'NOOR STAFFING GROUP',
    email_signature_color: props.settings.email_signature_color ?? '#cc0000',
    email_signature_email: props.settings.email_signature_email ?? 'hr@noorstaffing.com',
    email_signature_phone: props.settings.email_signature_phone ?? '+1 (212) 878-2020',
    email_signature_footer: props.settings.email_signature_footer ?? '',
});
const testEmailForm = useForm({ test_recipient: 'admin@noorstaffing.com' });

// 6. API KEYS & RBAC
const availableScopes = [
    { key: 'employees:read', desc: 'Read Employee, Branch & Department Directory' },
    { key: 'employees:write', desc: 'Create & Update Employees' },
    { key: 'payroll:read', desc: 'Read Compensation, Runs & Payslips' },
    { key: 'payroll:write', desc: 'Calculate & Finalize Payroll Runs' },
    { key: 'leave:approve', desc: 'Read & Approve Leave and Attendance' },
    { key: 'recruitment:write', desc: 'Manage Job Requisitions, Candidates & Offers' },
    { key: 'expenses:approve', desc: 'Approve Expense Reimbursements' },
    { key: 'reports:export', desc: 'Export Workforce Analytics & Compliance Reports' },
];
const selectedScopes = ref<string[]>(['employees:read', 'payroll:read', 'reports:export']);

const apiForm = useForm({
    name: '',
    role_name: props.roles?.[0]?.name ?? 'Global Super Admin',
    rate_limit: 120,
    ip_allowlist: '',
    expires_at: '',
    scopes: 'employees:read,payroll:read,reports:export',
});

const submitApiForm = (): void => {
    apiForm.scopes = selectedScopes.value.join(',');
    apiForm.post('/administration/settings/api-clients', {
        onSuccess: () => apiForm.reset('name', 'ip_allowlist', 'expires_at'),
    });
};

const parseClientMeta = (raw: string): { role: string; rate_limit: number; count: number } => {
    try {
        const parsed = JSON.parse(raw);
        if (Array.isArray(parsed)) {
            return { role: 'Scoped Token', rate_limit: 120, count: parsed.length };
        }
        return {
            role: parsed.role || 'Super Admin',
            rate_limit: parsed.rate_limit || 120,
            count: Array.isArray(parsed.scopes) ? parsed.scopes.length : 0,
        };
    } catch {
        return { role: 'API Client', rate_limit: 120, count: 0 };
    }
};

// 7. SSO
const ssoForm = useForm({
    provider_key: 'google',
    display_name: 'Google Workspace SSO',
    client_id: '',
    client_secret: '',
    issuer_or_tenant_url: 'https://accounts.google.com',
});

// 8. BACKUP & RECOVERY
const backupForm = useForm({
    backup_label: `nsg_hrms_backup_${new Date().toISOString().slice(0, 10).replace(/-/g, '')}`,
});
const restoreUploadForm = useForm<{ backup_file: File | null; restore_attachments: boolean }>({
    backup_file: null,
    restore_attachments: true,
});
const scheduleForm = useForm({
    backup_frequency: props.settings.backup_frequency ?? 'daily',
    backup_hour: props.settings.backup_hour ?? '02:00',
    backup_retention_days: Number(props.settings.backup_retention_days ?? 30),
});
</script>

<template>
    <AppLayout>
        <div class="space-y-6">
            <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-2">
                <div>
                    <h1 class="text-2xl font-bold tracking-tight text-slate-900">{{ tabTitles[activeTab] || 'Site Settings' }}</h1>
                    <p class="text-sm text-slate-500">Global configuration changes apply immediately across all modules, portals, documents, and countries.</p>
                </div>
            </div>

            <!-- 1. BRANDING & THEME -->
            <form v-if="activeTab === 'branding'" class="space-y-5" @submit.prevent="brandingForm.post('/administration/settings/branding', { forceFormData: true })">
                <Card>
                    <CardHeader class="flex flex-row items-center justify-between">
                        <div>
                            <CardTitle class="text-base">Branding, Global ID Prefix & Sidebar Theme</CardTitle>
                            <CardDescription>Controls sidebar identity, login screen copy, and generated Employee/Document ID prefixes.</CardDescription>
                        </div>
                        <Button type="submit" :disabled="brandingForm.processing">Save Branding & Theme</Button>
                    </CardHeader>
                    <CardContent class="space-y-4">
                        <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
                            <div>
                                <Label>Application Title *</Label>
                                <Input v-model="brandingForm.site_title" class="mt-1" required />
                            </div>
                            <div>
                                <Label>Subtitle / Tagline *</Label>
                                <Input v-model="brandingForm.site_subtitle" class="mt-1" required />
                            </div>
                            <div>
                                <Label>Global Organization ID & Document Prefix</Label>
                                <Input v-model="brandingForm.org_prefix" class="mt-1 font-mono uppercase" placeholder="NSG" />
                                <p class="mt-1 text-[11px] font-mono text-rose-700">
                                    {{ brandingForm.org_prefix || 'NSG' }}-EMP-10001 · {{ brandingForm.org_prefix || 'NSG' }}-PAY-2026-0001 · {{ brandingForm.org_prefix || 'NSG' }}-REQ-2026-0001
                                </p>
                            </div>
                        </div>

                        <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                            <div>
                                <Label>Login Page Headline</Label>
                                <Input v-model="brandingForm.login_headline" class="mt-1" />
                            </div>
                            <div>
                                <Label>Login Security Footer Note</Label>
                                <Input v-model="brandingForm.login_footer" class="mt-1" />
                            </div>
                        </div>

                        <div>
                            <Label>Login Page Subtitle / Description</Label>
                            <textarea v-model="brandingForm.login_subtitle" rows="2" class="mt-1 w-full rounded-md border border-slate-300 px-3 py-2 text-sm"></textarea>
                        </div>

                        <!-- Logo Display & Dimensions -->
                        <div class="rounded-lg border p-4 space-y-3 bg-slate-50/50">
                            <div class="flex items-center justify-between">
                                <div>
                                    <p class="font-semibold text-sm">Application & Login Logo Display</p>
                                    <p class="text-xs text-slate-500">Control whether your uploaded logo appears in the sidebar and login screen, along with its max dimensions.</p>
                                </div>
                                <label class="flex items-center gap-2 text-xs font-medium">
                                    <input
                                        type="checkbox"
                                        :checked="brandingForm.show_logo === '1'"
                                        @change="brandingForm.show_logo = ($event.target as HTMLInputElement).checked ? '1' : '0'"
                                    />
                                    Show Company Logo
                                </label>
                            </div>

                            <div class="grid grid-cols-1 md:grid-cols-4 gap-4 items-end">
                                <div>
                                    <Label>Logo Max Height (px)</Label>
                                    <Input v-model="brandingForm.logo_max_height" type="number" min="16" max="160" class="mt-1" />
                                </div>
                                <div>
                                    <Label>Logo Max Width (px)</Label>
                                    <Input v-model="brandingForm.logo_max_width" type="number" min="24" max="400" class="mt-1" />
                                </div>
                                <div v-if="settings.logo_url" class="flex items-center gap-2">
                                    <img :src="settings.logo_url" alt="Current Logo" class="h-10 rounded border bg-white p-1" />
                                    <label class="text-xs text-red-600 flex items-center gap-1">
                                        <input v-model="brandingForm.remove_logo" type="checkbox" /> Remove logo
                                    </label>
                                </div>
                                <div>
                                    <Label>Upload New Logo (PNG, SVG, JPG)</Label>
                                    <FileDropzone v-model="brandingForm.logo" accept="image/*" label="Upload Company Logo" hint="PNG, SVG, JPG, WebP" compact />
                                </div>
                            </div>
                        </div>

                        <!-- Sidebar & Active Theme Colors -->
                        <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
                            <div>
                                <Label>Sidebar Background</Label>
                                <div class="mt-1 flex items-center gap-2">
                                    <input v-model="brandingForm.sidebar_color" type="color" class="h-9 w-16 rounded border cursor-pointer" />
                                    <Input v-model="brandingForm.sidebar_color" class="font-mono text-xs" />
                                </div>
                            </div>
                            <div>
                                <Label>Text & Icon Color</Label>
                                <div class="mt-1 flex items-center gap-2">
                                    <input v-model="brandingForm.sidebar_text_color" type="color" class="h-9 w-16 rounded border cursor-pointer" />
                                    <Input v-model="brandingForm.sidebar_text_color" class="font-mono text-xs" />
                                </div>
                            </div>
                            <div>
                                <Label>Active Link Highlight</Label>
                                <div class="mt-1 flex items-center gap-2">
                                    <input v-model="brandingForm.primary_color" type="color" class="h-9 w-16 rounded border cursor-pointer" />
                                    <Input v-model="brandingForm.primary_color" class="font-mono text-xs" />
                                </div>
                            </div>
                        </div>

                        <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                            <div>
                                <Label>Global Top Announcement Banner (Optional)</Label>
                                <Input v-model="brandingForm.ess_banner_text" class="mt-1" placeholder="e.g. Year-end payroll cutoff is Dec 24 at 5:00 PM." />
                            </div>
                            <div>
                                <Label>Footer Text</Label>
                                <Input v-model="brandingForm.footer_text" class="mt-1" />
                            </div>
                        </div>
                    </CardContent>
                </Card>
            </form>

            <!-- 2. DATE & MULTI-TIMEZONE -->
            <form v-if="activeTab === 'datetime'" class="space-y-5" @submit.prevent="dtForm.post('/administration/settings/datetime')">
                <Card>
                    <CardHeader class="flex flex-row items-center justify-between">
                        <div>
                            <CardTitle class="text-base">Global Date, Time & Multi-Country / Branch Timezones</CardTitle>
                            <CardDescription>Configure system default timezone, display formats, and per-country/branch local timezones across logs, attendance, and payslips.</CardDescription>
                        </div>
                        <Button type="submit">Save Date & Timezone</Button>
                    </CardHeader>
                    <CardContent class="space-y-5">
                        <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
                            <div>
                                <Label>System Default Timezone</Label>
                                <select v-model="dtForm.default_timezone" class="mt-1 w-full rounded-md border border-slate-300 px-3 py-2 text-sm">
                                    <option value="UTC">UTC (Coordinated Universal Time)</option>
                                    <option value="Asia/Dhaka">Asia/Dhaka (Bangladesh, UTC+06:00)</option>
                                    <option value="America/New_York">America/New_York (USA Eastern)</option>
                                    <option value="Asia/Manila">Asia/Manila (Philippines, UTC+08:00)</option>
                                    <option value="Asia/Kolkata">Asia/Kolkata (India, UTC+05:30)</option>
                                    <option value="America/Lima">America/Lima (Peru, UTC-05:00)</option>
                                    <option value="America/Bogota">America/Bogota (Colombia, UTC-05:00)</option>
                                    <option value="Europe/London">Europe/London (UK)</option>
                                </select>
                            </div>
                            <div>
                                <Label>Date Format</Label>
                                <select v-model="dtForm.date_format" class="mt-1 w-full rounded-md border border-slate-300 px-3 py-2 text-sm">
                                    <option value="Y-m-d">YYYY-MM-DD (e.g. 2026-12-11)</option>
                                    <option value="d/m/Y">DD/MM/YYYY (e.g. 11/12/2026)</option>
                                    <option value="m/d/Y">MM/DD/YYYY (e.g. 12/11/2026)</option>
                                    <option value="d M Y">DD MMM YYYY (e.g. 11 Dec 2026)</option>
                                </select>
                            </div>
                            <div>
                                <Label>Time Format</Label>
                                <select v-model="dtForm.time_format" class="mt-1 w-full rounded-md border border-slate-300 px-3 py-2 text-sm">
                                    <option value="h:i:s A">12-Hour AM/PM with Seconds (12:14:22 AM)</option>
                                    <option value="h:i A">12-Hour AM/PM (12:14 AM)</option>
                                    <option value="H:i:s">24-Hour with Seconds (00:14:22)</option>
                                    <option value="H:i">24-Hour (00:14)</option>
                                </select>
                            </div>
                        </div>

                        <div class="rounded-lg border bg-slate-50 px-4 py-2.5 text-xs text-slate-700">
                            <strong>Current Active Preview:</strong> <span class="font-mono">{{ livePreviewTime }}</span>
                        </div>

                        <!-- Multi-Country Legal Entity Timezones -->
                        <div class="grid grid-cols-1 lg:grid-cols-2 gap-6 pt-2">
                            <div class="space-y-2">
                                <p class="text-xs font-bold uppercase tracking-wider text-slate-600">Country Legal Entity Timezones</p>
                                <div v-for="le in legalEntities ?? []" :key="le.id" class="flex items-center justify-between gap-2 p-2.5 rounded border bg-white text-xs">
                                    <span><strong>{{ le.code }}</strong> · {{ le.legal_name }} ({{ le.country_name }})</span>
                                    <Input v-model="dtForm.entity_timezones[String(le.id)]" class="w-48 h-7 text-xs font-mono" />
                                </div>
                            </div>

                            <div class="space-y-2">
                                <p class="text-xs font-bold uppercase tracking-wider text-slate-600">Branch Office Timezones</p>
                                <div v-for="br in branches ?? []" :key="br.id" class="flex items-center justify-between gap-2 p-2.5 rounded border bg-white text-xs">
                                    <span><strong>{{ br.code }}</strong> · {{ br.name }} ({{ br.legal_entity_code }})</span>
                                    <Input v-model="dtForm.branch_timezones[String(br.id)]" class="w-48 h-7 text-xs font-mono" />
                                </div>
                            </div>
                        </div>
                    </CardContent>
                </Card>
            </form>

            <!-- 3. CURRENCY & EXCHANGE RATES -->
            <form v-if="activeTab === 'currency'" class="space-y-5" @submit.prevent="currencyForm.post('/administration/settings/currency')">
                <Card>
                    <CardHeader class="flex flex-row items-center justify-between">
                        <div>
                            <CardTitle class="text-base">Base Reporting Currency & Multi-Country FX Exchange Rates</CardTitle>
                            <CardDescription>Used for consolidated executive analytics, payroll cost rollups, and multi-currency expense reports.</CardDescription>
                        </div>
                        <Button type="submit">Save Currency & Rates</Button>
                    </CardHeader>
                    <CardContent class="space-y-4">
                        <div class="max-w-xs">
                            <Label>Base Consolidated Reporting Currency</Label>
                            <select v-model="currencyForm.base_reporting_currency" class="mt-1 w-full rounded-md border border-slate-300 px-3 py-2 text-sm">
                                <option v-for="c in currencies ?? []" :key="c.id" :value="c.code">{{ c.code }} — {{ c.name }}</option>
                            </select>
                        </div>

                        <div class="grid grid-cols-1 md:grid-cols-3 gap-3 text-xs">
                            <div v-for="(rate, code) in currencyForm.exchange_rates" :key="code" class="p-3 rounded border bg-slate-50 flex items-center justify-between">
                                <span class="font-bold">1 {{ currencyForm.base_reporting_currency }} = {{ code }}</span>
                                <Input v-model="currencyForm.exchange_rates[code]" type="number" step="0.0001" class="w-32 h-8 text-xs font-mono" />
                            </div>
                        </div>
                    </CardContent>
                </Card>
            </form>

            <!-- 4. PAGES & PAGINATION MANAGER -->
            <Card v-if="activeTab === 'pages'">
                <CardHeader>
                    <CardTitle class="text-base">Page Visibility, Navigation Labels & Global Pagination</CardTitle>
                    <CardDescription>Set rows per page across Employees, Organization, Training, Leave, Payroll, and Reports, and toggle sidebar pages.</CardDescription>
                </CardHeader>
                <CardContent>
                    <form class="space-y-4" @submit.prevent="modulesForm.post('/administration/settings/modules')">
                        <div class="max-w-xs">
                            <Label>Global Rows Per Page (Pagination Size)</Label>
                            <Input v-model="modulesForm.per_page" type="number" min="5" max="100" class="mt-1" required />
                        </div>

                        <div class="grid grid-cols-1 md:grid-cols-2 gap-3 text-xs">
                            <div class="p-3 rounded border bg-slate-50 flex items-center justify-between gap-2">
                                <label class="flex items-center gap-2 font-semibold"><input type="checkbox" :checked="modulesForm.module_organization === '1'" @change="modulesForm.module_organization = ($event.target as HTMLInputElement).checked ? '1' : '0'" /> Organization</label>
                                <Input v-model="modulesForm.label_organization" class="w-56 h-8 text-xs" />
                            </div>
                            <div class="p-3 rounded border bg-slate-50 flex items-center justify-between gap-2">
                                <label class="flex items-center gap-2 font-semibold"><input type="checkbox" :checked="modulesForm.module_employees === '1'" @change="modulesForm.module_employees = ($event.target as HTMLInputElement).checked ? '1' : '0'" /> Employees</label>
                                <Input v-model="modulesForm.label_employees" class="w-56 h-8 text-xs" />
                            </div>
                            <div class="p-3 rounded border bg-slate-50 flex items-center justify-between gap-2">
                                <label class="flex items-center gap-2 font-semibold"><input type="checkbox" :checked="modulesForm.module_leave_attendance === '1'" @change="modulesForm.module_leave_attendance = ($event.target as HTMLInputElement).checked ? '1' : '0'" /> Leave & Attendance</label>
                                <Input v-model="modulesForm.label_leave_attendance" class="w-56 h-8 text-xs" />
                            </div>
                            <div class="p-3 rounded border bg-slate-50 flex items-center justify-between gap-2">
                                <label class="flex items-center gap-2 font-semibold"><input type="checkbox" :checked="modulesForm.module_payroll === '1'" @change="modulesForm.module_payroll = ($event.target as HTMLInputElement).checked ? '1' : '0'" /> Payroll</label>
                                <Input v-model="modulesForm.label_payroll" class="w-56 h-8 text-xs" />
                            </div>
                            <div class="p-3 rounded border bg-slate-50 flex items-center justify-between gap-2">
                                <label class="flex items-center gap-2 font-semibold"><input type="checkbox" :checked="modulesForm.module_recruitment === '1'" @change="modulesForm.module_recruitment = ($event.target as HTMLInputElement).checked ? '1' : '0'" /> Recruitment</label>
                                <Input v-model="modulesForm.label_recruitment" class="w-56 h-8 text-xs" />
                            </div>
                            <div class="p-3 rounded border bg-slate-50 flex items-center justify-between gap-2">
                                <label class="flex items-center gap-2 font-semibold"><input type="checkbox" :checked="modulesForm.module_talent_expenses === '1'" @change="modulesForm.module_talent_expenses = ($event.target as HTMLInputElement).checked ? '1' : '0'" /> Talent & Expenses</label>
                                <Input v-model="modulesForm.label_talent_expenses" class="w-56 h-8 text-xs" />
                            </div>
                        </div>
                        <Button type="submit">Save Page & Pagination Settings</Button>
                    </form>
                </CardContent>
            </Card>

            <!-- 5. OUTGOING SMTP & CORPORATE EMAIL SIGNATURE -->
            <div v-if="activeTab === 'smtp'" class="grid grid-cols-1 lg:grid-cols-3 gap-6">
                <form class="lg:col-span-2 space-y-5" @submit.prevent="smtpForm.post('/administration/settings/smtp')">
                    <Card>
                        <CardHeader class="flex flex-row items-center justify-between">
                            <CardTitle class="text-base">Outgoing SMTP Mail Configuration</CardTitle>
                            <Button type="submit">Save SMTP & Signature</Button>
                        </CardHeader>
                        <CardContent class="space-y-3">
                            <div class="grid grid-cols-2 gap-3">
                                <div><Label>SMTP Host *</Label><Input v-model="smtpForm.smtp_host" class="mt-1" required /></div>
                                <div><Label>Port *</Label><Input v-model="smtpForm.smtp_port" type="number" class="mt-1" required /></div>
                            </div>
                            <div class="grid grid-cols-3 gap-3">
                                <div>
                                    <Label>Encryption</Label>
                                    <select v-model="smtpForm.smtp_encryption" class="mt-1 w-full rounded-md border border-slate-300 px-3 py-2 text-sm">
                                        <option value="tls">TLS (Port 587)</option>
                                        <option value="ssl">SSL (Port 465)</option>
                                        <option value="none">None</option>
                                    </select>
                                </div>
                                <div><Label>SMTP Username</Label><Input v-model="smtpForm.smtp_username" class="mt-1" /></div>
                                <div><Label>SMTP Password / App Password</Label><Input v-model="smtpForm.smtp_password" type="password" class="mt-1" /></div>
                            </div>
                            <div class="grid grid-cols-2 gap-3">
                                <div><Label>From Email Address *</Label><Input v-model="smtpForm.smtp_from_address" type="email" class="mt-1" required /></div>
                                <div><Label>From Display Name *</Label><Input v-model="smtpForm.smtp_from_name" class="mt-1" required /></div>
                            </div>
                        </CardContent>
                    </Card>

                    <Card>
                        <CardHeader>
                            <div class="flex items-center justify-between">
                                <CardTitle class="text-base">Global Outgoing Email Signature</CardTitle>
                                <label class="flex items-center gap-2 text-xs font-medium">
                                    <input
                                        type="checkbox"
                                        :checked="smtpForm.email_signature_enabled === '1'"
                                        @change="smtpForm.email_signature_enabled = ($event.target as HTMLInputElement).checked ? '1' : '0'"
                                    />
                                    Enable Corporate Signature Globally
                                </label>
                            </div>
                        </CardHeader>
                        <CardContent class="space-y-3 text-xs">
                            <div>
                                <Label>Closing Line (Optional)</Label>
                                <Input v-model="smtpForm.email_signature_closing" class="mt-1" />
                            </div>
                            <div class="grid grid-cols-2 gap-3">
                                <div><Label>Sender Full Name</Label><Input v-model="smtpForm.email_signature_name" class="mt-1" /></div>
                                <div><Label>Job Title / Designation</Label><Input v-model="smtpForm.email_signature_title" class="mt-1" /></div>
                            </div>
                            <div class="grid grid-cols-2 gap-3">
                                <div><Label>Company / Entity Header</Label><Input v-model="smtpForm.email_signature_company" class="mt-1" /></div>
                                <div>
                                    <Label>Company Text Color</Label>
                                    <div class="mt-1 flex items-center gap-2">
                                        <input v-model="smtpForm.email_signature_color" type="color" class="h-8 w-14 rounded border" />
                                        <Input v-model="smtpForm.email_signature_color" class="font-mono" />
                                    </div>
                                </div>
                            </div>
                            <div class="grid grid-cols-2 gap-3">
                                <div><Label>Signature Email</Label><Input v-model="smtpForm.email_signature_email" class="mt-1" /></div>
                                <div><Label>Direct Line / Phone</Label><Input v-model="smtpForm.email_signature_phone" class="mt-1" /></div>
                            </div>
                            <div>
                                <Label>Additional Footer Note / Address (Optional)</Label>
                                <Input v-model="smtpForm.email_signature_footer" class="mt-1" />
                            </div>
                        </CardContent>
                    </Card>
                </form>

                <div class="space-y-5">
                    <Card>
                        <CardHeader><CardTitle class="text-base">Send Live Test Email</CardTitle></CardHeader>
                        <CardContent>
                            <form class="space-y-3" @submit.prevent="testEmailForm.post('/administration/settings/smtp/test')">
                                <div>
                                    <Label>Recipient Email for Testing</Label>
                                    <Input v-model="testEmailForm.test_recipient" type="email" class="mt-1" required />
                                </div>
                                <Button type="submit" variant="outline" class="w-full">Send Real Test Email</Button>
                            </form>
                        </CardContent>
                    </Card>

                    <Card>
                        <CardHeader><CardTitle class="text-xs font-bold uppercase tracking-wider text-slate-500">Live Signature Preview</CardTitle></CardHeader>
                        <CardContent class="text-xs space-y-1 border-t pt-3">
                            <p class="text-slate-500">--</p>
                            <p v-if="smtpForm.email_signature_closing">{{ smtpForm.email_signature_closing }}</p>
                            <p class="font-bold text-slate-900 pt-1">{{ smtpForm.email_signature_name }}</p>
                            <p class="text-slate-600">{{ smtpForm.email_signature_title }}</p>
                            <p class="font-bold" :style="{ color: smtpForm.email_signature_color }">{{ smtpForm.email_signature_company }}</p>
                            <p>Email | <span class="text-blue-600 underline">{{ smtpForm.email_signature_email }}</span></p>
                            <p>Direct Line | {{ smtpForm.email_signature_phone }}</p>
                            <p v-if="smtpForm.email_signature_footer" class="text-slate-400 pt-1">{{ smtpForm.email_signature_footer }}</p>
                        </CardContent>
                    </Card>
                </div>
            </div>

            <!-- 6. GOOGLE & MICROSOFT SSO -->
            <Card v-if="activeTab === 'sso'">
                <CardHeader><CardTitle class="text-base">Enterprise OAuth2 / OIDC Single Sign-On Providers</CardTitle></CardHeader>
                <CardContent class="space-y-4 text-xs">
                    <form class="grid grid-cols-1 md:grid-cols-5 gap-2 border-b pb-4" @submit.prevent="ssoForm.post('/administration/settings/sso', { onSuccess: () => ssoForm.reset('client_id', 'client_secret') })">
                        <select v-model="ssoForm.provider_key" class="rounded-md border border-slate-300 px-2 py-2">
                            <option value="google">Google Workspace</option>
                            <option value="microsoft">Microsoft Entra ID</option>
                            <option value="okta">Okta OIDC</option>
                        </select>
                        <Input v-model="ssoForm.display_name" placeholder="Display Name" required />
                        <Input v-model="ssoForm.client_id" placeholder="Client ID" required />
                        <Input v-model="ssoForm.client_secret" type="password" placeholder="Client Secret" required />
                        <Button type="submit">Save SSO Provider</Button>
                    </form>

                    <div class="space-y-2">
                        <div v-for="p in ssoProviders" :key="p.uuid" class="p-2.5 rounded bg-slate-50 border flex justify-between items-center">
                            <span><strong>{{ p.display_name }}</strong> ({{ p.provider_key }}) · Client ID: <code>{{ p.client_id }}</code></span>
                            <button type="button" class="text-red-600 font-medium underline" @click="router.delete(`/administration/settings/sso/${p.uuid}`)">Remove</button>
                        </div>
                    </div>
                </CardContent>
            </Card>

            <!-- 7. API KEYS & RBAC + TELEMETRY -->
            <div v-if="activeTab === 'api'" class="space-y-6">
                <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
                    <Card>
                        <CardHeader><CardTitle class="text-base">Generate New API Key</CardTitle></CardHeader>
                        <CardContent>
                            <form class="space-y-3 text-xs" @submit.prevent="submitApiForm">
                                <div>
                                    <Label>Integration / Client Name *</Label>
                                    <Input v-model="apiForm.name" class="mt-1" placeholder="e.g., SAP ERP Sync, Mobile Attendance App" required />
                                </div>
                                <div class="grid grid-cols-2 gap-3">
                                    <div>
                                        <Label>RBAC Role *</Label>
                                        <select v-model="apiForm.role_name" class="mt-1 w-full rounded-md border border-slate-300 px-2 py-2">
                                            <option v-for="r in roles ?? []" :key="r.id" :value="r.name">{{ r.name }}</option>
                                        </select>
                                    </div>
                                    <div>
                                        <Label>Rate Limit (Req / Min)</Label>
                                        <Input v-model="apiForm.rate_limit" type="number" min="10" max="10000" class="mt-1" />
                                    </div>
                                </div>
                                <div>
                                    <Label>Granular Permission Scopes</Label>
                                    <div class="mt-1 max-h-44 overflow-y-auto rounded border p-2.5 space-y-1.5 bg-slate-50">
                                        <label v-for="sc in availableScopes" :key="sc.key" class="flex items-center gap-2 cursor-pointer">
                                            <input v-model="selectedScopes" type="checkbox" :value="sc.key" />
                                            <span><strong>{{ sc.key }}</strong> — {{ sc.desc }}</span>
                                        </label>
                                    </div>
                                </div>
                                <div class="grid grid-cols-2 gap-3">
                                    <div><Label>Allowed IP Allowlist (Optional)</Label><Input v-model="apiForm.ip_allowlist" class="mt-1" placeholder="e.g., 192.168.1.10" /></div>
                                    <div><Label>Expiry Date (Optional)</Label><Input v-model="apiForm.expires_at" type="date" class="mt-1" /></div>
                                </div>
                                <Button type="submit" class="w-full">Generate API Key</Button>
                            </form>
                        </CardContent>
                    </Card>

                    <div class="space-y-6">
                        <Card>
                            <CardHeader><CardTitle class="text-base">Issued API Keys & RBAC Policies ({{ apiClients.length }})</CardTitle></CardHeader>
                            <CardContent class="space-y-2 text-xs">
                                <div v-for="c in apiClients" :key="c.uuid" class="p-2.5 rounded bg-slate-50 border flex items-center justify-between">
                                    <div>
                                        <p class="font-bold">{{ c.name }} <span class="font-mono font-normal text-slate-500">({{ c.key_prefix }}...)</span></p>
                                        <p class="text-slate-500">{{ parseClientMeta(c.scopes).role }} · {{ parseClientMeta(c.scopes).count }} scope(s) · {{ parseClientMeta(c.scopes).rate_limit }}/min</p>
                                    </div>
                                    <div class="flex items-center gap-2">
                                        <Badge :variant="c.is_active ? 'default' : 'secondary'">{{ c.is_active ? 'Active' : 'Paused' }}</Badge>
                                        <button type="button" class="text-amber-700 underline" @click="router.post(`/administration/settings/api-clients/${c.uuid}/toggle`)">{{ c.is_active ? 'Pause' : 'Enable' }}</button>
                                        <button type="button" class="text-red-600 underline" @click="router.delete(`/administration/settings/api-clients/${c.uuid}`)">Revoke</button>
                                    </div>
                                </div>
                            </CardContent>
                        </Card>

                        <Card>
                            <CardHeader class="flex flex-row items-center justify-between">
                                <CardTitle class="text-base">API Request Telemetry ({{ apiLogs?.length ?? 0 }})</CardTitle>
                                <a href="/administration/settings/api-logs/export" class="text-xs text-blue-700 underline font-medium">Export CSV</a>
                            </CardHeader>
                            <CardContent class="space-y-1.5 text-xs">
                                <div v-for="al in apiLogs ?? []" :key="al.id" class="p-2 rounded bg-slate-50 border flex justify-between">
                                    <span><strong>{{ al.action }}</strong> · {{ al.auditable_type }}</span>
                                    <span class="font-mono">{{ al.occurred_at }}</span>
                                </div>
                                <p v-if="(apiLogs?.length ?? 0) === 0" class="text-slate-500">No external REST API requests logged yet.</p>
                            </CardContent>
                        </Card>
                    </div>
                </div>

                <Card>
                    <CardHeader><CardTitle class="text-base">REST API v1 Quick Reference</CardTitle></CardHeader>
                    <CardContent class="space-y-2 text-xs">
                        <p class="text-slate-500">Base URL:</p>
                        <pre class="rounded bg-slate-100 p-2.5 font-mono text-rose-700">/api/v1</pre>
                        <p class="text-slate-500">Example cURL Request:</p>
                        <pre class="rounded bg-slate-900 text-slate-100 p-3 font-mono overflow-x-auto">curl -H "Authorization: Bearer YOUR_TOKEN" "http://localhost:8000/api/v1/employees?per_page=25"</pre>
                    </CardContent>
                </Card>
            </div>

            <!-- 8. BACKUP & RECOVERY -->
            <div v-if="activeTab === 'backup'" class="grid grid-cols-1 lg:grid-cols-2 gap-6">
                <div class="space-y-6">
                    <Card>
                        <CardHeader><CardTitle class="text-base">On-Demand Snapshot</CardTitle></CardHeader>
                        <CardContent class="space-y-3 text-xs">
                            <p class="text-slate-600">Generates a complete JSON archive containing organization entities, branches, departments, employees, and system settings inside <code>storage/app/backups/</code>.</p>
                            <form class="flex gap-2" @submit.prevent="backupForm.post('/administration/settings/backups')">
                                <Input v-model="backupForm.backup_label" required />
                                <Button type="submit">Create Backup Now</Button>
                            </form>
                        </CardContent>
                    </Card>

                    <Card>
                        <CardHeader><CardTitle class="text-base">Upload & Restore Snapshot</CardTitle></CardHeader>
                        <CardContent>
                            <form class="space-y-3 text-xs" @submit.prevent="restoreUploadForm.post('/administration/settings/backups/upload-restore', { forceFormData: true })">
                                <div>
                                    <Label>Select Backup File (.json)</Label>
                                    <FileDropzone v-model="restoreUploadForm.backup_file" accept=".json" label="Upload Backup Snapshot (.json)" hint="Select a previously exported HRMS JSON backup file" compact required />
                                </div>
                                <label class="flex items-center gap-2">
                                    <input v-model="restoreUploadForm.restore_attachments" type="checkbox" />
                                    Also restore uploaded branding & configuration keys
                                </label>
                                <Button type="submit" variant="secondary">Upload & Restore Database</Button>
                            </form>
                        </CardContent>
                    </Card>

                    <Card>
                        <CardHeader><CardTitle class="text-base">Automated Schedule & Retention</CardTitle></CardHeader>
                        <CardContent>
                            <form class="grid grid-cols-3 gap-2 text-xs" @submit.prevent="scheduleForm.post('/administration/settings/backups/schedule')">
                                <div>
                                    <Label>Frequency</Label>
                                    <select v-model="scheduleForm.backup_frequency" class="mt-1 w-full rounded-md border border-slate-300 px-2 py-1.5">
                                        <option value="hourly">Hourly</option>
                                        <option value="daily">Daily</option>
                                        <option value="weekly">Weekly</option>
                                    </select>
                                </div>
                                <div>
                                    <Label>Preferred Hour (UTC)</Label>
                                    <Input v-model="scheduleForm.backup_hour" class="mt-1" required />
                                </div>
                                <div>
                                    <Label>Retention (Days)</Label>
                                    <Input v-model="scheduleForm.backup_retention_days" type="number" class="mt-1" required />
                                </div>
                                <div class="col-span-3 pt-1">
                                    <Button type="submit" size="sm">Save Backup Schedule</Button>
                                </div>
                            </form>
                        </CardContent>
                    </Card>
                </div>

                <Card>
                    <CardHeader><CardTitle class="text-base">Stored Backup Archives ({{ backups.length }})</CardTitle></CardHeader>
                    <CardContent class="space-y-2 text-xs">
                        <div v-for="b in backups" :key="b.uuid" class="p-3 rounded bg-slate-50 border flex items-center justify-between">
                            <div>
                                <p class="font-bold">{{ b.backup_label }}</p>
                                <p class="text-slate-500 font-mono">{{ b.completed_at }} · SHA256: {{ b.checksum_sha256.slice(0, 12) }}...</p>
                            </div>
                            <div class="flex items-center gap-2">
                                <Button size="sm" variant="outline" @click="router.post(`/administration/settings/backups/${b.uuid}/restore`)">Restore</Button>
                                <a :href="`/administration/settings/backups/${b.uuid}/download`" class="text-blue-700 underline font-medium">Download</a>
                                <button type="button" class="text-red-600 underline" @click="router.delete(`/administration/settings/backups/${b.uuid}`)">Delete</button>
                            </div>
                        </div>
                    </CardContent>
                </Card>
            </div>
        </div>
    </AppLayout>
</template>
