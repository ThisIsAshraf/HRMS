<script setup lang="ts">
import { router, useForm } from "@inertiajs/vue3";
import { Button } from "@/components/ui/button";
import { Input } from "@/components/ui/input";
import { Label } from "@/components/ui/label";
import {
    Card,
    CardContent,
    CardDescription,
    CardHeader,
    CardTitle,
} from "@/components/ui/card";

const props = defineProps<{
    mode: "smtp" | "sso";
    settings: Record<string, string>;
    ssoProviders: Array<{
        id: number;
        uuid: string;
        provider_key: string;
        display_name: string;
        client_id: string;
        issuer_or_tenant_url: string | null;
        is_active: boolean;
    }>;
}>();

const parsedSigModules = (): string[] => {
    try {
        const arr = JSON.parse(props.settings.email_signature_modules || "[]");
        return Array.isArray(arr)
            ? arr
            : ["offer_letters", "payslips", "smtp_test"];
    } catch {
        return ["offer_letters", "payslips", "smtp_test"];
    }
};

const smtpForm = useForm({
    smtp_host: props.settings.smtp_host ?? "smtp.mailtrap.io",
    smtp_port: props.settings.smtp_port ?? "587",
    smtp_encryption: props.settings.smtp_encryption ?? "tls",
    smtp_username: props.settings.smtp_username ?? "",
    smtp_password: props.settings.smtp_password ?? "",
    smtp_from_address:
        props.settings.smtp_from_address ?? "noreply@noorstaffing.com",
    smtp_from_name: props.settings.smtp_from_name ?? "Noor Staffing HR Desk",
    offer_signed_to_emails: props.settings.offer_signed_to_emails ?? props.settings.admin_notification_emails ?? "admin@noorstaffing.com",
    offer_signed_cc_emails: props.settings.offer_signed_cc_emails ?? "",
    offer_signed_bcc_emails: props.settings.offer_signed_bcc_emails ?? "",
    admin_notification_emails:
        props.settings.admin_notification_emails ?? "admin@noorstaffing.com",
    admin_alert_subject_prefix:
        props.settings.admin_alert_subject_prefix ?? "[HRMS Employee Update]",
    notify_admin_on_bank_change:
        props.settings.notify_admin_on_bank_change ?? "1",
    notify_admin_on_emergency_change:
        props.settings.notify_admin_on_emergency_change ?? "1",
    ess_require_approval_bank: props.settings.ess_require_approval_bank ?? "1",
    ess_require_approval_emergency: props.settings.ess_require_approval_emergency ?? "1",
    ess_require_approval_profile: props.settings.ess_require_approval_profile ?? "1",
    ess_notify_manager_on_change: props.settings.ess_notify_manager_on_change ?? "1",
    notify_admin_on_profile_change:
        props.settings.notify_admin_on_profile_change ?? "1",
    email_signature_enabled: props.settings.email_signature_enabled ?? "1",
    email_signature_modules: parsedSigModules(),
    email_signature_closing:
        props.settings.email_signature_closing ??
        "Should you have any questions, please let me know.",
    email_signature_name:
        props.settings.email_signature_name ?? "HR Operations Desk",
    email_signature_title:
        props.settings.email_signature_title ??
        "Global People & Compliance Team",
    email_signature_company:
        props.settings.email_signature_company ?? "NOOR STAFFING GROUP",
    email_signature_color: props.settings.email_signature_color ?? "#cc0000",
    email_signature_email:
        props.settings.email_signature_email ?? "hr@noorstaffing.com",
    email_signature_phone:
        props.settings.email_signature_phone ?? "+1 (212) 878-2020",
    email_signature_footer: props.settings.email_signature_footer ?? "",
});
const testEmailForm = useForm({ test_recipient: "admin@noorstaffing.com" });

const ssoForm = useForm({
    provider_key: "google",
    display_name: "Google Workspace SSO",
    client_id: "",
    client_secret: "",
    issuer_or_tenant_url: "https://accounts.google.com",
});
</script>

<template>
    <div v-if="mode === 'smtp'" class="grid grid-cols-1 lg:grid-cols-3 gap-6">
        <form
            class="lg:col-span-2 space-y-5"
            @submit.prevent="smtpForm.post('/administration/settings/smtp')"
        >
            <Card>
                <CardHeader class="flex flex-row items-center justify-between"
                    ><CardTitle class="text-base"
                        >Outgoing SMTP Mail Configuration</CardTitle
                    ><Button type="submit"
                        >Save SMTP, Alerts & Signature</Button
                    ></CardHeader
                >
                <CardContent class="space-y-3">
                    <div class="grid grid-cols-2 gap-3">
                        <div>
                            <Label>SMTP Host *</Label
                            ><Input
                                class="mt-1"
                                required
                                v-model="smtpForm.smtp_host"
                            />
                        </div>
                        <div>
                            <Label>Port *</Label
                            ><Input
                                class="mt-1"
                                required
                                type="number"
                                v-model="smtpForm.smtp_port"
                            />
                        </div>
                    </div>
                    <div class="grid grid-cols-3 gap-3">
                        <div>
                            <Label>Encryption</Label>
                            <select
                                v-model="smtpForm.smtp_encryption"
                                class="mt-1 w-full rounded-md border border-slate-300 px-3 py-2 text-sm"
                            >
                                <option value="tls">TLS (587)</option>
                                <option value="ssl">SSL (465)</option>
                                <option value="none">None</option>
                            </select>
                        </div>
                        <div>
                            <Label>SMTP Username</Label
                            ><Input
                                class="mt-1"
                                v-model="smtpForm.smtp_username"
                            />
                        </div>
                        <div>
                            <Label>SMTP Password</Label
                            ><Input
                                class="mt-1"
                                type="password"
                                v-model="smtpForm.smtp_password"
                            />
                        </div>
                    </div>
                    <div class="grid grid-cols-2 gap-3">
                        <div>
                            <Label>From Email Address *</Label
                            ><Input
                                class="mt-1"
                                required
                                type="email"
                                v-model="smtpForm.smtp_from_address"
                            />
                        </div>
                        <div>
                            <Label>From Display Name *</Label
                            ><Input
                                class="mt-1"
                                required
                                v-model="smtpForm.smtp_from_name"
                            />
                        </div>
                    </div>
                </CardContent>
            </Card>


            <!-- SIGNED OFFER LETTER NOTIFICATION RECIPIENTS -->
            <Card>
                <CardHeader>
                    <CardTitle class="text-base">Signed Offer Letter Notification Recipients</CardTitle>
                    <CardDescription>
                        When a candidate digitally signs an offer letter, the team notification and executed 4-page PDF are sent ONLY to these recipients (never to the candidate).
                    </CardDescription>
                </CardHeader>
                <CardContent class="space-y-3 text-xs">
                    <div class="grid grid-cols-1 md:grid-cols-3 gap-3">
                        <div>
                            <Label>To Recipient(s) *</Label>
                            <Input class="mt-1" placeholder="hr@noorstaffing.com, admin@noorstaffing.com" v-model="smtpForm.offer_signed_to_emails" />
                            <p class="text-[11px] text-slate-500 mt-1">Comma-separated emails.</p>
                        </div>
                        <div>
                            <Label>CC Recipient(s) (Optional)</Label>
                            <Input class="mt-1" placeholder="manager@noorstaffing.com" v-model="smtpForm.offer_signed_cc_emails" />
                        </div>
                        <div>
                            <Label>BCC Recipient(s) (Optional)</Label>
                            <Input class="mt-1" placeholder="legal@noorstaffing.com" v-model="smtpForm.offer_signed_bcc_emails" />
                        </div>
                    </div>
                </CardContent>
            </Card>


            <!-- ESS MAKER-CHECKER APPROVAL CONTROLS -->
            <Card>
                <CardHeader>
                    <CardTitle class="text-base">ESS Change Approval Controls (Maker-Checker)</CardTitle>
                    <CardDescription>
                        Choose which employee self-service updates require Manager/Admin approval before taking effect. Photo, Password, and Name remain direct updates.
                    </CardDescription>
                </CardHeader>
                <CardContent class="grid grid-cols-1 md:grid-cols-2 gap-2.5 text-xs">
                    <label class="flex items-start gap-2 rounded-lg border p-2.5 bg-slate-50 cursor-pointer">
                        <input type="checkbox" class="mt-0.5" :checked="smtpForm.ess_require_approval_bank === '1'" @change="smtpForm.ess_require_approval_bank = ($event.target as HTMLInputElement).checked ? '1' : '0'" />
                        <span><strong class="block text-slate-900">Require Approval: Bank Details</strong><span class="text-slate-500">Hold bank add/edit/delete until approved.</span></span>
                    </label>
                    <label class="flex items-start gap-2 rounded-lg border p-2.5 bg-slate-50 cursor-pointer">
                        <input type="checkbox" class="mt-0.5" :checked="smtpForm.ess_require_approval_emergency === '1'" @change="smtpForm.ess_require_approval_emergency = ($event.target as HTMLInputElement).checked ? '1' : '0'" />
                        <span><strong class="block text-slate-900">Require Approval: Emergency & Family</strong><span class="text-slate-500">Hold emergency contact & dependent changes until approved.</span></span>
                    </label>
                    <label class="flex items-start gap-2 rounded-lg border p-2.5 bg-slate-50 cursor-pointer">
                        <input type="checkbox" class="mt-0.5" :checked="smtpForm.ess_require_approval_profile === '1'" @change="smtpForm.ess_require_approval_profile = ($event.target as HTMLInputElement).checked ? '1' : '0'" />
                        <span><strong class="block text-slate-900">Require Approval: Personal Contact & Address</strong><span class="text-slate-500">Hold phone, email, and address updates until approved.</span></span>
                    </label>
                    <label class="flex items-start gap-2 rounded-lg border p-2.5 bg-slate-50 cursor-pointer">
                        <input type="checkbox" class="mt-0.5" :checked="smtpForm.ess_notify_manager_on_change === '1'" @change="smtpForm.ess_notify_manager_on_change = ($event.target as HTMLInputElement).checked ? '1' : '0'" />
                        <span><strong class="block text-slate-900">Also Email Employee's Manager</strong><span class="text-slate-500">Notify the reporting manager alongside Admin/HR recipients.</span></span>
                    </label>
                </CardContent>
            </Card>

            <!-- ADMIN / HR EMAIL NOTIFICATION RECIPIENTS & TRIGGERS -->
            <Card>
                <CardHeader>
                    <CardTitle class="text-base"
                        >Admin & HR Email Notification Recipients</CardTitle
                    >
                    <CardDescription>
                        Configure which HR/Admin email address(es) receive
                        instant alerts whenever an employee updates their bank
                        account, emergency contacts, or personal profile in ESS.
                    </CardDescription>
                </CardHeader>
                <CardContent class="space-y-3 text-xs">
                    <div class="grid grid-cols-1 md:grid-cols-3 gap-3">
                        <div class="md:col-span-2">
                            <Label
                                >Admin / HR Notification Recipient Email(s)
                                *</Label
                            >
                            <Input
                                class="mt-1"
                                placeholder="admin@noorstaffing.com, hr@noorstaffing.com"
                                v-model="smtpForm.admin_notification_emails"
                            />
                            <p class="text-[11px] text-slate-500 mt-1">
                                Separate multiple email addresses with commas.
                            </p>
                        </div>
                        <div>
                            <Label>Email Alert Subject Prefix</Label>
                            <Input
                                class="mt-1"
                                placeholder="[HRMS Employee Update]"
                                v-model="smtpForm.admin_alert_subject_prefix"
                            />
                        </div>
                    </div>

                    <div class="grid grid-cols-1 md:grid-cols-3 gap-2.5 pt-1">
                        <label
                            class="flex items-start gap-2 rounded-lg border p-2.5 bg-slate-50 cursor-pointer"
                        >
                            <input
                                type="checkbox"
                                class="mt-0.5"
                                :checked="
                                    smtpForm.notify_admin_on_bank_change === '1'
                                "
                                @change="
                                    smtpForm.notify_admin_on_bank_change = (
                                        $event.target as HTMLInputElement
                                    ).checked
                                        ? '1'
                                        : '0'
                                "
                            />
                            <span>
                                <strong class="block text-slate-900"
                                    >Bank Account Updates</strong
                                >
                                <span class="text-slate-500"
                                    >Notify HR/Payroll when bank details are
                                    added or changed</span
                                >
                            </span>
                        </label>

                        <label
                            class="flex items-start gap-2 rounded-lg border p-2.5 bg-slate-50 cursor-pointer"
                        >
                            <input
                                type="checkbox"
                                class="mt-0.5"
                                :checked="
                                    smtpForm.notify_admin_on_emergency_change ===
                                    '1'
                                "
                                @change="
                                    smtpForm.notify_admin_on_emergency_change =
                                        ($event.target as HTMLInputElement)
                                            .checked
                                            ? '1'
                                            : '0'
                                "
                            />
                            <span>
                                <strong class="block text-slate-900"
                                    >Emergency & Family</strong
                                >
                                <span class="text-slate-500"
                                    >Notify HR when emergency contacts or
                                    dependents change</span
                                >
                            </span>
                        </label>

                        <label
                            class="flex items-start gap-2 rounded-lg border p-2.5 bg-slate-50 cursor-pointer"
                        >
                            <input
                                type="checkbox"
                                class="mt-0.5"
                                :checked="
                                    smtpForm.notify_admin_on_profile_change ===
                                    '1'
                                "
                                @change="
                                    smtpForm.notify_admin_on_profile_change = (
                                        $event.target as HTMLInputElement
                                    ).checked
                                        ? '1'
                                        : '0'
                                "
                            />
                            <span>
                                <strong class="block text-slate-900"
                                    >Profile, Photo & Docs</strong
                                >
                                <span class="text-slate-500"
                                    >Notify HR on address, email, phone, photo,
                                    or document updates</span
                                >
                            </span>
                        </label>
                    </div>
                </CardContent>
            </Card>

            <Card>
                <CardHeader>
                    <div class="flex items-center justify-between">
                        <CardTitle class="text-base"
                            >Global Outgoing Email Signature</CardTitle
                        >
                        <label
                            class="flex items-center gap-2 text-xs font-medium"
                            ><input
                                type="checkbox"
                                :checked="
                                    smtpForm.email_signature_enabled === '1'
                                "
                                @change="
                                    smtpForm.email_signature_enabled = (
                                        $event.target as HTMLInputElement
                                    ).checked
                                        ? '1'
                                        : '0'
                                "
                            />
                            Enable Globally</label
                        >
                    </div>
                </CardHeader>
                <CardContent class="space-y-3 text-xs">
                    <div>
                        <Label>Closing Line</Label
                        ><Input
                            class="mt-1"
                            v-model="smtpForm.email_signature_closing"
                        />
                    </div>
                    <div class="grid grid-cols-2 gap-3">
                        <div>
                            <Label>Sender Full Name</Label
                            ><Input
                                class="mt-1"
                                v-model="smtpForm.email_signature_name"
                            />
                        </div>
                        <div>
                            <Label>Job Title</Label
                            ><Input
                                class="mt-1"
                                v-model="smtpForm.email_signature_title"
                            />
                        </div>
                    </div>
                    <div class="grid grid-cols-2 gap-3">
                        <div>
                            <Label>Company Header</Label
                            ><Input
                                class="mt-1"
                                v-model="smtpForm.email_signature_company"
                            />
                        </div>
                        <div>
                            <Label>Company Color</Label>
                            <div class="mt-1 flex items-center gap-2">
                                <input
                                    v-model="smtpForm.email_signature_color"
                                    type="color"
                                    class="h-8 w-14 rounded border"
                                /><Input
                                    class="font-mono"
                                    v-model="smtpForm.email_signature_color"
                                />
                            </div>
                        </div>
                    </div>
                    <div class="grid grid-cols-2 gap-3">
                        <div>
                            <Label>Signature Email</Label
                            ><Input
                                class="mt-1"
                                v-model="smtpForm.email_signature_email"
                            />
                        </div>
                        <div>
                            <Label>Direct Phone</Label
                            ><Input
                                class="mt-1"
                                v-model="smtpForm.email_signature_phone"
                            />
                        </div>
                    </div>
                    <div>
                        <Label>Footer Address</Label
                        ><Input
                            class="mt-1"
                            v-model="smtpForm.email_signature_footer"
                        />
                    </div>
                </CardContent>
            </Card>
        </form>
        <div class="space-y-5">
            <Card>
                <CardHeader
                    ><CardTitle class="text-base"
                        >Send Live Test Email</CardTitle
                    ></CardHeader
                >
                <CardContent>
                    <form
                        class="space-y-3"
                        @submit.prevent="
                            testEmailForm.post(
                                '/administration/settings/smtp/test',
                            )
                        "
                    >
                        <div>
                            <Label>Recipient Email</Label
                            ><Input
                                class="mt-1"
                                required
                                type="email"
                                v-model="testEmailForm.test_recipient"
                            />
                        </div>
                        <Button class="w-full" type="submit" variant="outline"
                            >Send Real Test Email</Button
                        >
                    </form>
                </CardContent>
            </Card>
            <Card>
                <CardHeader
                    ><CardTitle
                        class="text-xs font-bold uppercase tracking-wider text-slate-500"
                        >Live Signature Preview</CardTitle
                    ></CardHeader
                >
                <CardContent class="text-xs space-y-1 border-t pt-3">
                    <p class="text-slate-500">--</p>
                    <p v-if="smtpForm.email_signature_closing">
                        {{ smtpForm.email_signature_closing }}
                    </p>
                    <p class="font-bold text-slate-900 pt-1">
                        {{ smtpForm.email_signature_name }}
                    </p>
                    <p class="text-slate-600">
                        {{ smtpForm.email_signature_title }}
                    </p>
                    <p
                        class="font-bold"
                        :style="{ color: smtpForm.email_signature_color }"
                    >
                        {{ smtpForm.email_signature_company }}
                    </p>
                    <p>
                        Email |
                        <span class="text-blue-600 underline">{{
                            smtpForm.email_signature_email
                        }}</span>
                    </p>
                    <p>Direct Line | {{ smtpForm.email_signature_phone }}</p>
                </CardContent>
            </Card>
        </div>
    </div>

    <Card v-else>
        <CardHeader
            ><CardTitle class="text-base"
                >Enterprise OAuth2 / OIDC Single Sign-On Providers</CardTitle
            ></CardHeader
        >
        <CardContent class="space-y-4 text-xs">
            <form
                class="grid grid-cols-1 md:grid-cols-5 gap-2 border-b pb-4"
                @submit.prevent="
                    ssoForm.post('/administration/settings/sso', {
                        onSuccess: () =>
                            ssoForm.reset('client_id', 'client_secret'),
                    })
                "
            >
                <select
                    v-model="ssoForm.provider_key"
                    class="rounded-md border border-slate-300 px-2 py-2"
                >
                    <option value="google">Google Workspace</option>
                    <option value="microsoft">Microsoft Entra ID</option>
                    <option value="okta">Okta OIDC</option>
                </select>
                <Input
                    placeholder="Display Name"
                    required
                    v-model="ssoForm.display_name"
                />
                <Input
                    placeholder="Client ID"
                    required
                    v-model="ssoForm.client_id"
                />
                <Input
                    placeholder="Client Secret"
                    required
                    type="password"
                    v-model="ssoForm.client_secret"
                />
                <Button type="submit">Save SSO Provider</Button>
            </form>
            <div class="space-y-2">
                <div
                    v-for="p in ssoProviders"
                    :key="p.uuid"
                    class="p-2.5 rounded bg-slate-50 border flex justify-between items-center"
                >
                    <span
                        ><strong>{{ p.display_name }}</strong> ({{
                            p.provider_key
                        }}) · Client ID: <code>{{ p.client_id }}</code></span
                    >
                    <button
                        type="button"
                        class="text-red-600 font-medium underline"
                        @click="
                            router.delete(
                                `/administration/settings/sso/${p.uuid}`,
                            )
                        "
                    >
                        Remove
                    </button>
                </div>
            </div>
        </CardContent>
    </Card>
</template>
