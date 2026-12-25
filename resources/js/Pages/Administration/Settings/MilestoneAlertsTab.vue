<script setup lang="ts">
import { computed, ref, watch } from "vue";
import { Link, useForm, usePage } from "@inertiajs/vue3";
import { useDateTimeFormat } from "@/composables/useDateTimeFormat";
import MilestoneRulesManagerCard from "@/components/Settings/MilestoneRulesManagerCard.vue";
import MilestoneEmailDesignerPanel from "@/components/Settings/MilestoneEmailDesignerPanel.vue";
import { Button } from "@/components/ui/button";
import { Input } from "@/components/ui/input";
import { Label } from "@/components/ui/label";
import { Badge } from "@/components/ui/badge";
import {
    Card,
    CardContent,
    CardDescription,
    CardHeader,
    CardTitle,
} from "@/components/ui/card";

const props = defineProps<{
    milestoneSettings: Record<string, string>;
    milestonePreview: {
        lead_days: number;
        counts: {
            anniversary: number;
            birthday: number;
            probation: number;
            contract: number;
            total: number;
        };
        rule_counts?: Record<string, number>;
        items: Array<Record<string, any>>;
    };
    milestoneLogs: Array<{
        id: number;
        reference: string;
        title: string;
        scope?: string;
        recipients: string[];
        items_count: number;
        lead_days: number;
        sent_at: string;
    }>;
    perPage?: number;
}>();

const page = usePage();
const { formatDate } = useDateTimeFormat();

const configuredPerPage = computed(() => {
    const shared = Number(
        (page.props as Record<string, any>)?.siteSettings?.per_page ||
            (page.props as Record<string, any>)?.siteSettings?.pagination_per_page ||
            props.milestoneSettings?.default_per_page ||
            0,
    );
    return props.perPage || (shared > 0 ? shared : 15);
});

const orgPrefix = computed(
    () => props.milestoneSettings?.org_prefix || "NSG",
);

const cfgForm = useForm({
    milestone_alerts_enabled:
        (props.milestoneSettings?.milestone_alerts_enabled ?? "1") === "1",
    milestone_anniversary_email_enabled:
        (props.milestoneSettings?.milestone_anniversary_email_enabled ?? "1") === "1",
    milestone_birthday_email_enabled:
        (props.milestoneSettings?.milestone_birthday_email_enabled ?? "1") === "1",
    milestone_probation_email_enabled:
        (props.milestoneSettings?.milestone_probation_email_enabled ?? "1") === "1",
    milestone_contract_email_enabled:
        (props.milestoneSettings?.milestone_contract_email_enabled ?? "1") === "1",
    milestone_dashboard_popup_enabled:
        (props.milestoneSettings?.milestone_dashboard_popup_enabled ?? "1") === "1",
    milestone_lead_days: Number(
        props.milestoneSettings?.milestone_lead_days ?? 14,
    ),
    milestone_send_hour: props.milestoneSettings?.milestone_send_hour ?? "08:00",
    milestone_recipient_emails:
        props.milestoneSettings?.milestone_recipient_emails ?? "",
    milestone_include_global_admins:
        (props.milestoneSettings?.milestone_include_global_admins ?? "1") === "1",
    milestone_email_subject_prefix:
        props.milestoneSettings?.milestone_email_subject_prefix ??
        `[${orgPrefix.value} HR Milestone Alert]`,
    milestone_email_intro:
        props.milestoneSettings?.milestone_email_intro ??
        "Below is your upcoming employee Probation Completion, Work Anniversary, Birthday, and HR Compliance alert summary.",

    milestone_email_format:
        props.milestoneSettings?.milestone_email_format ?? "html",
    milestone_email_grouping:
        props.milestoneSettings?.milestone_email_grouping ?? "category",
    milestone_email_header_title:
        props.milestoneSettings?.milestone_email_header_title ??
        "Upcoming HR Milestones & Alerts",
    milestone_email_subject_template:
        props.milestoneSettings?.milestone_email_subject_template ??
        "{{prefix}} {{ref_no}} - {{count}} Upcoming Event(s) ({{date}})",
    milestone_email_header_color:
        props.milestoneSettings?.milestone_email_header_color ?? "#7d1c2f",
    milestone_email_accent_color:
        props.milestoneSettings?.milestone_email_accent_color ?? "#0284c7",
    milestone_email_table_header_bg:
        props.milestoneSettings?.milestone_email_table_header_bg ?? "#f1f5f9",
    milestone_email_show_logo:
        (props.milestoneSettings?.milestone_email_show_logo ?? "1") === "1",
    milestone_email_logo_max_height: Number(
        props.milestoneSettings?.milestone_email_logo_max_height ?? 44,
    ),
    milestone_email_logo_max_width: Number(
        props.milestoneSettings?.milestone_email_logo_max_width ?? 180,
    ),
    milestone_email_show_kpi_summary:
        (props.milestoneSettings?.milestone_email_show_kpi_summary ?? "1") === "1",
    milestone_email_show_emp_id:
        (props.milestoneSettings?.milestone_email_show_emp_id ?? "1") === "1",
    milestone_email_show_department:
        (props.milestoneSettings?.milestone_email_show_department ?? "1") === "1",
    milestone_email_show_entity:
        (props.milestoneSettings?.milestone_email_show_entity ?? "1") === "1",
    milestone_email_show_countdown:
        (props.milestoneSettings?.milestone_email_show_countdown ?? "1") === "1",
    milestone_email_show_profile_link:
        (props.milestoneSettings?.milestone_email_show_profile_link ?? "1") === "1",
    milestone_email_show_signature:
        (props.milestoneSettings?.milestone_email_show_signature ?? "1") === "1",
    milestone_email_max_rows_per_section: Number(
        props.milestoneSettings?.milestone_email_max_rows_per_section ?? 25,
    ),
    milestone_email_profile_btn_label:
        props.milestoneSettings?.milestone_email_profile_btn_label ?? "View Profile",
    milestone_email_cta_label:
        props.milestoneSettings?.milestone_email_cta_label ?? "Open Command Dashboard",
    milestone_email_footer_note:
        props.milestoneSettings?.milestone_email_footer_note ??
        "Automated HR digest generated by Enterprise HRMS. Please review dates and approvals in the portal.",

    milestone_widget_title:
        props.milestoneSettings?.milestone_widget_title ??
        "Upcoming Anniversaries, Birthdays & HR Alerts",
    milestone_widget_subtitle:
        props.milestoneSettings?.milestone_widget_subtitle ??
        "Automated celebrations, probation completions, work milestones & compliance alerts across your authorized scope.",
    milestone_widget_default_view:
        props.milestoneSettings?.milestone_widget_default_view ?? "cards",
    milestone_widget_show_today_spotlight:
        (props.milestoneSettings?.milestone_widget_show_today_spotlight ?? "1") === "1",
    milestone_widget_per_page: Number(
        props.milestoneSettings?.milestone_widget_per_page ?? 9,
    ),
});

watch(
    () => props.milestoneSettings,
    (next) => {
        if (!next) return;
        cfgForm.milestone_anniversary_email_enabled =
            (next.milestone_anniversary_email_enabled ?? "1") === "1";
        cfgForm.milestone_birthday_email_enabled =
            (next.milestone_birthday_email_enabled ?? "1") === "1";
        cfgForm.milestone_probation_email_enabled =
            (next.milestone_probation_email_enabled ?? "1") === "1";
        cfgForm.milestone_contract_email_enabled =
            (next.milestone_contract_email_enabled ?? "1") === "1";
    },
);

const sendNowForm = useForm({
    test_recipient: "",
});

const saveSettings = (): void => {
    cfgForm.post("/administration/settings/milestone-alerts", {
        preserveScroll: true,
    });
};

const triggerSendNow = (): void => {
    sendNowForm.post("/administration/settings/milestone-alerts/send-now", {
        preserveScroll: true,
    });
};

const previewSearch = ref("");
const previewPage = ref(1);
const logsPage = ref(1);
const pageSize = ref<number>(configuredPerPage.value);

watch(configuredPerPage, (val) => {
    if (val > 0) pageSize.value = val;
});

const filteredPreview = computed(() => {
    const q = previewSearch.value.trim().toLowerCase();
    const list = props.milestonePreview?.items ?? [];
    if (!q) return list;
    return list.filter((i) =>
        `${i.employee_name} ${i.employee_number} ${i.rule_title || ""} ${i.category_label} ${i.milestone_detail} ${i.department} ${i.legal_entity}`
            .toLowerCase()
            .includes(q),
    );
});
const previewTotalPages = computed(() =>
    Math.max(1, Math.ceil(filteredPreview.value.length / pageSize.value)),
);
const pagedPreview = computed(() => {
    const safe = Math.min(Math.max(1, previewPage.value), previewTotalPages.value);
    const start = (safe - 1) * pageSize.value;
    return filteredPreview.value.slice(start, start + pageSize.value);
});

const logsTotalPages = computed(() =>
    Math.max(1, Math.ceil((props.milestoneLogs?.length ?? 0) / pageSize.value)),
);
const pagedLogs = computed(() => {
    const safe = Math.min(Math.max(1, logsPage.value), logsTotalPages.value);
    const start = (safe - 1) * pageSize.value;
    return (props.milestoneLogs ?? []).slice(start, start + pageSize.value);
});
</script>

<template>
    <div class="space-y-6 text-xs">
        <div class="grid grid-cols-1 lg:grid-cols-3 gap-6 items-start">
            <!-- Global Schedule, Recipients & Dashboard Widget Appearance -->
            <Card class="lg:col-span-2">
                <CardHeader>
                    <div class="flex flex-wrap items-center justify-between gap-2">
                        <div>
                            <CardTitle class="text-base">
                                Global Schedule, Recipients &amp; Dashboard Widget Settings
                            </CardTitle>
                            <CardDescription>
                                Alert Ref Prefix:
                                <code class="font-mono font-semibold">{{ orgPrefix }}-MLST-####</code>
                                &middot; Configure daily send hour, HR recipients, and Command Dashboard widget defaults.
                            </CardDescription>
                        </div>
                        <Link
                            href="/dashboard"
                            class="text-xs font-semibold text-blue-700 hover:underline"
                        >
                            View on Dashboard &rarr;
                        </Link>
                    </div>
                </CardHeader>
                <CardContent>
                    <form class="space-y-4" @submit.prevent="saveSettings">
                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-2.5 p-3 rounded-lg border bg-slate-50">
                            <label class="inline-flex items-center gap-2 font-semibold text-slate-900 cursor-pointer">
                                <input v-model="cfgForm.milestone_alerts_enabled" type="checkbox" />
                                <span>Enable Scheduled Milestone &amp; Probation Email Alerts</span>
                            </label>
                            <label class="inline-flex items-center gap-2 font-semibold text-slate-900 cursor-pointer">
                                <input v-model="cfgForm.milestone_dashboard_popup_enabled" type="checkbox" />
                                <span>Show Dashboard Notification Popup</span>
                            </label>
                        </div>

                        <div class="rounded-lg border border-slate-200 bg-slate-50/70 p-3.5 space-y-3">
                            <p class="font-bold text-slate-900">
                                Dashboard Milestone Widget Display &amp; Defaults
                            </p>
                            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                                <div>
                                    <Label class="text-xs">Widget Heading Title</Label>
                                    <Input
                                        v-model="cfgForm.milestone_widget_title"
                                        class="mt-1 h-8 text-xs bg-white"
                                    />
                                </div>
                                <div>
                                    <Label class="text-xs">Widget Subtitle</Label>
                                    <Input
                                        v-model="cfgForm.milestone_widget_subtitle"
                                        class="mt-1 h-8 text-xs bg-white"
                                    />
                                </div>
                            </div>
                            <div class="grid grid-cols-1 sm:grid-cols-3 gap-3 items-end">
                                <div>
                                    <Label class="text-xs">Default Display Style</Label>
                                    <select
                                        v-model="cfgForm.milestone_widget_default_view"
                                        class="mt-1 h-8 w-full rounded-md border border-slate-300 px-2 bg-white text-xs"
                                    >
                                        <option value="cards">Visual Cards Grid</option>
                                        <option value="timeline">Grouped Date Timeline</option>
                                        <option value="table">Executive Table</option>
                                    </select>
                                </div>
                                <div>
                                    <Label class="text-xs">Default Items / Page (3&ndash;50)</Label>
                                    <Input
                                        v-model.number="cfgForm.milestone_widget_per_page"
                                        type="number"
                                        min="3"
                                        max="50"
                                        class="mt-1 h-8 text-xs bg-white font-mono"
                                    />
                                </div>
                                <label class="inline-flex items-center gap-2 font-medium text-slate-800 pb-1.5 cursor-pointer">
                                    <input v-model="cfgForm.milestone_widget_show_today_spotlight" type="checkbox" />
                                    <span>Show "Happening Today" Spotlight</span>
                                </label>
                            </div>
                        </div>

                        <div class="grid grid-cols-1 sm:grid-cols-3 gap-3">
                            <div>
                                <Label class="text-xs">Default Lead Window (Days) *</Label>
                                <Input
                                    v-model.number="cfgForm.milestone_lead_days"
                                    type="number"
                                    min="1"
                                    max="90"
                                    class="mt-1 h-9 text-xs font-mono"
                                    required
                                />
                            </div>
                            <div>
                                <Label class="text-xs">Daily Send Time (UTC HH:MM) *</Label>
                                <Input
                                    v-model="cfgForm.milestone_send_hour"
                                    placeholder="08:00"
                                    class="mt-1 h-9 text-xs font-mono"
                                    required
                                />
                            </div>
                            <div>
                                <Label class="text-xs">Default Email Subject Prefix</Label>
                                <Input
                                    v-model="cfgForm.milestone_email_subject_prefix"
                                    class="mt-1 h-9 text-xs"
                                />
                            </div>
                        </div>

                        <div>
                            <Label class="text-xs">
                                Default HR / Global Admin Recipient Emails (comma or line separated)
                            </Label>
                            <textarea
                                v-model="cfgForm.milestone_recipient_emails"
                                rows="2"
                                placeholder="hr@noorstaffing.com, admin@noorstaffing.com"
                                class="mt-1 w-full rounded-md border border-slate-300 px-3 py-2 text-xs"
                            />
                            <label class="mt-1.5 inline-flex items-center gap-2 text-slate-700 cursor-pointer">
                                <input v-model="cfgForm.milestone_include_global_admins" type="checkbox" />
                                <span>
                                    Automatically include all active Global Super Admin &amp; Global HR Admin account emails
                                </span>
                            </label>
                        </div>

                        <div>
                            <Label class="text-xs">Email Intro Message</Label>
                            <textarea
                                v-model="cfgForm.milestone_email_intro"
                                rows="2"
                                class="mt-1 w-full rounded-md border border-slate-300 px-3 py-2 text-xs"
                            />
                        </div>

                        <Button type="submit" size="sm" :disabled="cfgForm.processing">
                            {{ cfgForm.processing ? "Saving..." : "Save Global Schedule & Widget Rules" }}
                        </Button>
                    </form>
                </CardContent>
            </Card>

            <!-- Right Column: Send Digest / Test Email Now -->
            <Card>
                <CardHeader>
                    <CardTitle class="text-base">Send Digest Now / Test SMTP</CardTitle>
                    <CardDescription>
                        Manually dispatch all enabled digest &amp; standalone rules immediately (or enter an email below before clicking "Send Rule" on any row).
                    </CardDescription>
                </CardHeader>
                <CardContent class="space-y-4">
                    <div class="grid grid-cols-2 gap-2">
                        <div class="p-2.5 rounded-lg border bg-amber-50/70">
                            <p class="text-[11px] text-amber-800">Probation (3M / 6M / Reviews)</p>
                            <p class="text-lg font-bold text-amber-900">
                                {{ milestonePreview?.counts?.probation ?? 0 }}
                            </p>
                        </div>
                        <div class="p-2.5 rounded-lg border bg-emerald-50/70">
                            <p class="text-[11px] text-emerald-800">Anniversaries</p>
                            <p class="text-lg font-bold text-emerald-800">
                                {{ milestonePreview?.counts?.anniversary ?? 0 }}
                            </p>
                        </div>
                        <div class="p-2.5 rounded-lg border bg-blue-50/70">
                            <p class="text-[11px] text-blue-800">Birthdays</p>
                            <p class="text-lg font-bold text-blue-800">
                                {{ milestonePreview?.counts?.birthday ?? 0 }}
                            </p>
                        </div>
                        <div class="p-2.5 rounded-lg border bg-red-50/70">
                            <p class="text-[11px] text-red-800">Contracts</p>
                            <p class="text-lg font-bold text-red-800">
                                {{ milestonePreview?.counts?.contract ?? 0 }}
                            </p>
                        </div>
                    </div>

                    <form class="space-y-2.5 border-t pt-3" @submit.prevent="triggerSendNow">
                        <div>
                            <Label class="text-xs">
                                Optional Test Email Override (leave blank to email configured HR/Admins)
                            </Label>
                            <Input
                                v-model="sendNowForm.test_recipient"
                                type="email"
                                placeholder="you@noorstaffing.com"
                                class="mt-1 h-8 text-xs"
                            />
                        </div>
                        <Button
                            type="submit"
                            size="sm"
                            variant="secondary"
                            class="w-full"
                            :disabled="sendNowForm.processing"
                        >
                            {{
                                sendNowForm.processing
                                    ? "Sending Alerts..."
                                    : "Send All Enabled Alerts Now"
                            }}
                        </Button>
                    </form>
                </CardContent>
            </Card>
        </div>

        <!-- Independent 3-Month / 6-Month Probation & Custom Rules CRUD Manager -->
        <MilestoneRulesManagerCard
            :rules-json="milestoneSettings?.milestone_rules_json || '[]'"
            :entities-json="milestoneSettings?.available_entities_json || '[]'"
            :rule-counts="milestonePreview?.rule_counts ?? {}"
            :org-prefix="orgPrefix"
            :per-page="pageSize"
            :test-recipient="sendNowForm.test_recipient"
        />

        <!-- HTML Email Designer & Live Preview -->
        <MilestoneEmailDesignerPanel
            :form="cfgForm"
            :settings="milestoneSettings"
            :preview-items="milestonePreview?.items ?? []"
            :lead-days="milestonePreview?.lead_days ?? 14"
            :send-now-form="sendNowForm"
            @save="saveSettings"
            @send-test="triggerSendNow"
        />

        <!-- Live Paginated Preview of Upcoming Milestones -->
        <Card>
            <CardHeader class="pb-3">
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <CardTitle class="text-base">
                        Live Upcoming Milestones &amp; Probation Completions (Max {{ milestonePreview?.lead_days ?? 14 }} Days &middot;
                        {{ filteredPreview.length }})
                    </CardTitle>
                    <Input
                        v-model="previewSearch"
                        placeholder="Search employee, rule, or entity..."
                        class="w-60 h-8 text-xs"
                        @input="previewPage = 1"
                    />
                </div>
            </CardHeader>
            <CardContent class="space-y-3 overflow-x-auto">
                <table class="w-full text-left border-collapse">
                    <thead class="border-b bg-slate-50 text-slate-600 uppercase text-[11px]">
                        <tr>
                            <th class="p-2">Rule Section</th>
                            <th class="p-2">Employee</th>
                            <th class="p-2">Dept / Entity</th>
                            <th class="p-2">Milestone</th>
                            <th class="p-2">Event Date</th>
                            <th class="p-2 text-right">Days Until</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y">
                        <tr v-if="pagedPreview.length === 0">
                            <td colspan="6" class="p-4 text-center text-slate-500">
                                No upcoming milestones in the current lead window.
                            </td>
                        </tr>
                        <tr
                            v-for="item in pagedPreview"
                            :key="item.id_key"
                            class="hover:bg-slate-50"
                        >
                            <td class="p-2">
                                <Badge variant="outline">{{ item.rule_title || item.category_label }}</Badge>
                            </td>
                            <td class="p-2">
                                <Link
                                    :href="`/employees/${item.employment_uuid}`"
                                    class="font-semibold text-blue-700 hover:underline"
                                >
                                    {{ item.employee_name }}
                                </Link>
                                <span class="font-mono text-slate-500 ml-1">
                                    ({{ item.employee_number }})
                                </span>
                            </td>
                            <td class="p-2">
                                {{ item.department }} ({{ item.legal_entity }})
                            </td>
                            <td class="p-2 font-medium">{{ item.milestone_detail }}</td>
                            <td class="p-2 font-mono">{{ formatDate(item.event_date) }}</td>
                            <td class="p-2 text-right font-mono">{{ item.days_until }}d</td>
                        </tr>
                    </tbody>
                </table>

                <div
                    v-if="filteredPreview.length > 0"
                    class="flex items-center justify-between pt-2 border-t text-slate-600"
                >
                    <span>Page {{ previewPage }} of {{ previewTotalPages }} ({{ filteredPreview.length }} items)</span>
                    <div class="flex gap-1.5">
                        <Button size="sm" variant="outline" class="h-7 px-2.5 text-xs" :disabled="previewPage <= 1" @click="previewPage--">
                            Prev
                        </Button>
                        <Button size="sm" variant="outline" class="h-7 px-2.5 text-xs" :disabled="previewPage >= previewTotalPages" @click="previewPage++">
                            Next
                        </Button>
                    </div>
                </div>
            </CardContent>
        </Card>

        <!-- Paginated Email Dispatch Audit Log -->
        <Card>
            <CardHeader class="pb-3">
                <CardTitle class="text-base">
                    Milestone Email Dispatch History ({{ milestoneLogs?.length ?? 0 }})
                </CardTitle>
            </CardHeader>
            <CardContent class="space-y-3 overflow-x-auto">
                <table class="w-full text-left border-collapse">
                    <thead class="border-b bg-slate-50 text-slate-600 uppercase text-[11px]">
                        <tr>
                            <th class="p-2">Reference</th>
                            <th class="p-2">Scope</th>
                            <th class="p-2">Subject</th>
                            <th class="p-2">Recipients</th>
                            <th class="p-2 text-right">Events</th>
                            <th class="p-2 text-right">Sent At</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y">
                        <tr v-if="pagedLogs.length === 0">
                            <td colspan="6" class="p-4 text-center text-slate-500">
                                No milestone alert emails have been dispatched yet.
                            </td>
                        </tr>
                        <tr v-for="log in pagedLogs" :key="log.id" class="hover:bg-slate-50">
                            <td class="p-2 font-mono font-semibold">{{ log.reference }}</td>
                            <td class="p-2">
                                <Badge variant="outline" class="font-mono text-[10px]">
                                    {{ log.scope || "digest" }}
                                </Badge>
                            </td>
                            <td class="p-2">{{ log.title }}</td>
                            <td class="p-2 font-mono text-[11px] text-slate-600">
                                {{ (log.recipients ?? []).join(", ") }}
                            </td>
                            <td class="p-2 text-right font-mono">{{ log.items_count }}</td>
                            <td class="p-2 text-right font-mono whitespace-nowrap">
                                {{ log.sent_at }}
                            </td>
                        </tr>
                    </tbody>
                </table>

                <div
                    v-if="(milestoneLogs?.length ?? 0) > 0"
                    class="flex items-center justify-between pt-2 border-t text-slate-600"
                >
                    <span>Page {{ logsPage }} of {{ logsTotalPages }} ({{ milestoneLogs.length }} logs)</span>
                    <div class="flex gap-1.5">
                        <Button size="sm" variant="outline" class="h-7 px-2.5 text-xs" :disabled="logsPage <= 1" @click="logsPage--">
                            Prev
                        </Button>
                        <Button size="sm" variant="outline" class="h-7 px-2.5 text-xs" :disabled="logsPage >= logsTotalPages" @click="logsPage++">
                            Next
                        </Button>
                    </div>
                </div>
            </CardContent>
        </Card>
    </div>
</template>
