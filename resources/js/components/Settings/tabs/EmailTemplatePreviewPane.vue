<script setup lang="ts">
import { computed, ref } from "vue";
import { Badge } from "@/components/ui/badge";
import type { EmailTemplateItem } from "@/components/Settings/tabs/EmailTemplatesSettingsTab.vue";

const props = defineProps<{
    template: EmailTemplateItem;
    subject: string;
    body: string;
    orgPrefix?: string;
    companyName?: string;
}>();

const viewMode = ref<"branded" | "raw">("branded");

const prefix = computed(() => (props.orgPrefix || "NSG").toUpperCase());
const company = computed(() => props.companyName || "Noor Staffing Group");

const sampleValues = computed<Record<string, string>>(() => ({
    "{{prefix}}": `[${prefix.value}]`,
    "{{priority_tag}}": "[ALERT]",
    "{{summary_title}}": "Profile Details Updated",
    "{{category}}": "Bank Account",
    "{{summary}}": "Update primary payout account",
    "{{candidate_name}}": "Ashraful Alam Shihab",
    "{{employee_name}}": "Ashraful Alam Shihab",
    "{{employee_number}}": `${prefix.value}-EMP-100109`,
    "{{account_email}}": "alamshihab526@gmail.com",
    "{{offer_number}}": `${prefix.value}-OFR-2026-0001`,
    "{{position}}": "Senior Desktop and Product Support Specialist",
    "{{start_date}}": "Monday, December 21, 2026",
    "{{signed_at}}": "2026-12-20 12:00 UTC",
    "{{print_name}}": "Ashraful Alam Shihab",
    "{{signature_hash}}": "9f86d081884c7d659a2feaa0c55ad015",
    "{{timestamp}}": "2026-12-20 12:00 UTC",
    "{{hr_remarks}}": "Please attach a clearer scan of your bank routing header.",
    "{{details_block}}": "Field: Routing / Branch\nStatus: Pending HR verification",
    "{{review_url}}": "https://hr.example.test/administration/onboarding/review",
    "{{login_url}}": "https://hr.example.test/login",
    "{{portal_url}}": "https://hr.example.test/ess",
    "{{profile_url}}": "https://hr.example.test/ess/profile",
    "{{sign_url}}": "https://hr.example.test/offer/sign/demo-token",
    "{{company_name}}": company.value,
    "{{month}}": "December 2026",
}));

const interpolate = (text: string): string => {
    let out = text || "";
    for (const [token, value] of Object.entries(sampleValues.value)) {
        out = out.split(token).join(value);
    }
    return out;
};

const renderedSubject = computed(() => interpolate(props.subject));
const renderedBody = computed(() => interpolate(props.body));
</script>

<template>
    <div class="rounded-xl border border-slate-300 bg-slate-200/80 p-4 space-y-3 xl:sticky xl:top-4">
        <div class="flex flex-wrap items-center justify-between gap-2 text-xs">
            <Badge class="bg-slate-900 text-white">Live Email Preview</Badge>
            <div class="flex gap-1">
                <button
                    type="button"
                    class="px-2.5 py-1 rounded border font-semibold"
                    :class="viewMode === 'branded' ? 'bg-sky-600 text-white border-sky-600' : 'bg-white text-slate-700'"
                    @click="viewMode = 'branded'"
                >
                    Branded
                </button>
                <button
                    type="button"
                    class="px-2.5 py-1 rounded border font-semibold"
                    :class="viewMode === 'raw' ? 'bg-sky-600 text-white border-sky-600' : 'bg-white text-slate-700'"
                    @click="viewMode = 'raw'"
                >
                    Plain Text
                </button>
            </div>
        </div>

        <div class="bg-white shadow-md rounded-lg border border-slate-300 overflow-hidden text-xs text-slate-900">
            <div v-if="viewMode === 'branded'" class="bg-[#8b0000] px-5 py-3 text-white flex items-center justify-between">
                <div>
                    <div class="font-bold tracking-wide text-sm">{{ company }}</div>
                    <div class="text-[10px] text-rose-100">Recipient: {{ template.audience }}</div>
                </div>
                <span class="rounded bg-white/15 px-2 py-0.5 font-mono text-[10px]">{{ prefix }}</span>
            </div>

            <div class="border-b border-slate-200 bg-slate-50 px-5 py-3 space-y-1">
                <div class="text-[10px] uppercase tracking-wider text-slate-400 font-semibold">Subject Preview</div>
                <div class="font-semibold text-slate-900 break-words">{{ renderedSubject || "(Empty subject)" }}</div>
            </div>

            <div class="px-5 py-4 whitespace-pre-wrap leading-relaxed font-mono text-[11px] text-slate-800 min-h-[260px]">{{ renderedBody || "(Empty body)" }}</div>

            <div v-if="viewMode === 'branded'" class="border-t border-slate-200 bg-slate-50 px-5 py-2.5 text-[10px] text-slate-500 flex items-center justify-between">
                <span>Sample placeholders applied for preview</span>
                <span class="font-mono">{{ template.key }}</span>
            </div>
        </div>
    </div>
</template>
