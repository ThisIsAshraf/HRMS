<script setup lang="ts">
import { ref, watch } from "vue";
import AppLayout from "@/Layouts/AppLayout.vue";
import CommandDashboardSettingsTab from "@/Pages/Administration/Settings/CommandDashboardSettingsTab.vue";
import DocumentTypesTab from "@/Pages/Administration/Settings/DocumentTypesTab.vue";
import FamilySettingsTab from "@/Pages/Administration/Settings/FamilySettingsTab.vue";
import GenderOptionsTab from "@/Pages/Administration/Settings/GenderOptionsTab.vue";
import MilestoneAlertsTab from "@/Pages/Administration/Settings/MilestoneAlertsTab.vue";
import ReferenceSettingsTab from "@/Pages/Administration/Settings/ReferenceSettingsTab.vue";
import ServerLimitsTab from "@/Pages/Administration/Settings/ServerLimitsTab.vue";
import BrandingTab from "@/components/Settings/tabs/BrandingTab.vue";
import OrgChartTab from "@/components/Settings/tabs/OrgChartTab.vue";
import DateTimeCurrencyPagesTab from "@/components/Settings/tabs/DateTimeCurrencyPagesTab.vue";
import FormsAndCertificatesTab from "@/components/Settings/FormsAndCertificatesTab.vue";
import OnboardingPacketSettingsTab from "@/components/Settings/tabs/OnboardingPacketSettingsTab.vue";
import EmailTemplatesSettingsTab from "@/components/Settings/tabs/EmailTemplatesSettingsTab.vue";
import SmtpSsoTab from "@/components/Settings/tabs/SmtpSsoTab.vue";
import ApiBackupTab from "@/components/Settings/tabs/ApiBackupTab.vue";
import MaintenanceErrorTab from "@/components/Settings/tabs/MaintenanceErrorTab.vue";
import DemoSandboxTab from "@/components/Settings/tabs/DemoSandboxTab.vue";

const props = defineProps<{
    initialTab?: string;
    settings: Record<string, string>;
    dashboardSettings?: any;
    dashboardLogs?: any[];
    emailTemplates?: any[];
    documentTypes?: any[];
    genderOptions?: any[];
    milestoneSettings?: Record<string, string>;
    milestonePreview?: any;
    milestoneLogs?: any[];
    referenceSettings?: any;
    referenceLogs?: any[];
    familySettings?: any;
    hireFormPolicy?: any;
    onboardingDocMapping?: any;
    familyLogs?: any[];
    serverRuntime?: any;
    serverLimitLogs?: any[];
    companies?: Array<{
        id: number;
        code: string;
        name: string;
        company_type: string;
    }>;
    legalEntities?: Array<{
        id: number;
        code: string;
        legal_name: string;
        timezone: string;
        country_name: string;
        currency_code: string;
    }>;
    branches?: Array<{
        id: number;
        code: string;
        name: string;
        timezone: string;
        legal_entity_code: string;
    }>;
    departments?: Array<{
        id: number;
        code: string;
        name: string;
        legal_entity_code: string;
        company_name?: string;
    }>;
    currencies?: Array<{
        id: number;
        code: string;
        name: string;
        symbol: string;
    }>;
    roles?: Array<{ id: number; code: string; name: string }>;
    apiClients: Array<{
        id: number;
        uuid: string;
        name: string;
        system_type?: string | null;
        key_prefix: string;
        scopes: string;
        legal_entity_ids?: string | null;
        webhook_url?: string | null;
        last_webhook_status?: string | null;
        expires_at: string | null;
        is_active: boolean;
        created_at: string;
    }>;
    apiLogs?: Array<{
        id: number;
        action: string;
        auditable_type: string;
        occurred_at: string;
    }>;
    ssoProviders: Array<{
        id: number;
        uuid: string;
        provider_key: string;
        display_name: string;
        client_id: string;
        issuer_or_tenant_url: string | null;
        is_active: boolean;
    }>;
    backups: any;
    demoSandbox?: any;
}>();

const activeTab = ref<string>(props.initialTab || "branding");
watch(
    () => props.initialTab,
    (val) => {
        if (val) activeTab.value = val;
    },
);

const tabTitles: Record<string, string> = {
    "command-dashboard":
        "Settings: Command Dashboard (Theme, Widgets & Quick-Action Launchpad)",
    "document-types": "Document Types",
    "gender-options": "Settings: Gender Options",
    "family-settings":
        "Settings: Emergency Contacts & Dependents (Fields, ID Types & Relationships)",
    "reference-types": "Settings: Employee Reference Types & Rules",
    "milestone-alerts":
        "Settings: Milestone & Alert Rules (Anniversaries & Birthdays)",
    "server-limits": "Settings: Server, Nginx & PHP-FPM Upload Limits",
    branding: "Settings: Branding & Theme",
    org_chart: "Settings: Org Chart & Hierarchy",
    datetime: "Settings: Date & Multi-Timezone",
    currency: "Settings: Currency & Exchange Rates",
    forms: "Settings: Forms & Certificates",
    "onboarding-packet": "Settings: Onboarding Packet & Checkbook",
    "email-templates": "Settings: Email Notification Templates",
    pages: "Settings: Pages, Sequences & Pagination Manager",
    smtp: "Settings: Outgoing SMTP & Corporate Signature",
    sso: "Settings: Google & Microsoft SSO",
    api: "Settings: API Keys & RBAC",
    backup: "Settings: Backup & Recovery",
    maintenance: "Settings: Maintenance & Error Pages",
    "demo-sandbox": "Settings: Demo / Test Employee Sandbox",
};
</script>

<template>
    <AppLayout>
        <div class="space-y-6">
            <div>
                <h1 class="text-2xl font-bold tracking-tight text-slate-900">
                    {{ tabTitles[activeTab] || "Site Settings" }}
                </h1>
                <p class="text-sm text-slate-500">
                    Global configuration changes apply immediately across all
                    modules, portals, documents, and countries.
                </p>
            </div>

            <CommandDashboardSettingsTab
                v-if="activeTab === 'command-dashboard'"
                :dashboard-settings="dashboardSettings"
                :dashboard-logs="dashboardLogs ?? []"
                :per-page="
                    Number(
                        settings.per_page || settings.pagination_per_page || 15,
                    )
                "
            />
            <MaintenanceErrorTab
                v-else-if="activeTab === 'maintenance'"
                :settings="settings"
            />
            <DemoSandboxTab
                v-else-if="activeTab === 'demo-sandbox'"
                :demo-sandbox="demoSandbox"
                :settings="settings"
            />
            <ServerLimitsTab
                v-else-if="activeTab === 'server-limits'"
                :settings="settings"
                :server-runtime="serverRuntime"
                :server-limit-logs="serverLimitLogs ?? []"
                :per-page="
                    Number(
                        settings.per_page || settings.pagination_per_page || 15,
                    )
                "
            />
            <FamilySettingsTab
                v-else-if="activeTab === 'family-settings'"
                :family-settings="familySettings"
                :family-logs="familyLogs ?? []"
                :per-page="
                    Number(
                        settings.per_page || settings.pagination_per_page || 15,
                    )
                "
            />
            <ReferenceSettingsTab
                v-else-if="activeTab === 'reference-types'"
                :reference-settings="referenceSettings"
                :reference-logs="referenceLogs ?? []"
                :per-page="
                    Number(
                        settings.per_page || settings.pagination_per_page || 15,
                    )
                "
            />
            <BrandingTab
                v-else-if="activeTab === 'branding'"
                :settings="settings"
            />
            <DocumentTypesTab
                v-else-if="activeTab === 'document-types'"
                :document-types="documentTypes ?? []"
                :per-page="
                    Number(
                        settings.per_page || settings.pagination_per_page || 15,
                    )
                "
            />
            <GenderOptionsTab
                v-else-if="activeTab === 'gender-options'"
                :gender-options="genderOptions ?? []"
                :per-page="
                    Number(
                        settings.per_page || settings.pagination_per_page || 15,
                    )
                "
            />
            <MilestoneAlertsTab
                v-else-if="activeTab === 'milestone-alerts'"
                :milestone-settings="milestoneSettings ?? {}"
                :milestone-preview="
                    milestonePreview ?? {
                        lead_days: 14,
                        counts: {
                            anniversary: 0,
                            birthday: 0,
                            probation: 0,
                            contract: 0,
                            total: 0,
                        },
                        items: [],
                    }
                "
                :milestone-logs="milestoneLogs ?? []"
                :per-page="
                    Number(
                        settings.per_page || settings.pagination_per_page || 15,
                    )
                "
            />
            <OrgChartTab
                v-else-if="activeTab === 'org_chart'"
                :settings="settings"
                :departments="departments"
            />
            <DateTimeCurrencyPagesTab
                v-else-if="
                    activeTab === 'datetime' ||
                    activeTab === 'currency' ||
                    activeTab === 'pages'
                "
                :mode="activeTab"
                :settings="settings"
                :companies="companies"
                :legal-entities="legalEntities"
                :branches="branches"
                :departments="departments"
                :currencies="currencies"
            />
            <FormsAndCertificatesTab
                v-else-if="activeTab === 'forms'"
                :settings="settings"
            />
            <OnboardingPacketSettingsTab
                v-else-if="activeTab === 'onboarding-packet'"
                :settings="settings"
                :hire-form-policy="hireFormPolicy"
                :document-types="documentTypes ?? []"
                :onboarding-doc-mapping="onboardingDocMapping"
            />
            <EmailTemplatesSettingsTab
                v-else-if="activeTab === 'email-templates'"
                :email-templates="emailTemplates"
            />
            <SmtpSsoTab
                v-else-if="activeTab === 'smtp' || activeTab === 'sso'"
                :mode="activeTab"
                :settings="settings"
                :sso-providers="ssoProviders"
            />
            <ApiBackupTab
                v-else-if="activeTab === 'api' || activeTab === 'backup'"
                :mode="activeTab"
                :settings="settings"
                :legal-entities="legalEntities"
                :roles="roles"
                :api-clients="apiClients"
                :api-logs="apiLogs"
                :backups="backups"
            />
        </div>
    </AppLayout>
</template>
