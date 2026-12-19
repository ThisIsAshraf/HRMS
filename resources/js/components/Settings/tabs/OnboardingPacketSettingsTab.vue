<script setup lang="ts">
import { computed, ref } from "vue";
import { useForm, usePage } from "@inertiajs/vue3";
import { Button } from "@/components/ui/button";
import { Input } from "@/components/ui/input";
import { Label } from "@/components/ui/label";

interface CustomFieldItem {
    key: string;
    label: string;
    type: "text" | "textarea" | "file";
    required: boolean;
}

const props = defineProps<{
    settings: Record<string, any>;
}>();

const page = usePage();

const defaultFieldFlags = (): Record<string, { enabled: boolean; required: boolean }> => {
    const raw = props.settings.intake_field_flags_json;
    let parsed: Record<string, any> = {};
    if (typeof raw === "string" && raw.trim() !== "") {
        try {
            parsed = JSON.parse(raw);
        } catch {
            parsed = {};
        }
    } else if (raw && typeof raw === "object") {
        parsed = raw;
    }

    const keys = [
        "full_legal_name",
        "address",
        "phone",
        "personal_email",
        "id_details",
        "photo",
        "gov_id",
        "emergency_contact",
        "banking_details",
        "checkbook_page",
    ];

    const out: Record<string, { enabled: boolean; required: boolean }> = {};
    for (const key of keys) {
        const current = parsed[key] || {};
        out[key] = {
            enabled: current.enabled !== undefined ? Boolean(current.enabled) : true,
            required: current.required !== undefined ? Boolean(current.required) : key !== "emergency_contact",
        };
    }
    return out;
};

const parseCustomFields = (): CustomFieldItem[] => {
    const raw = props.settings.intake_custom_fields_json;
    if (typeof raw !== "string" || raw.trim() === "") return [];
    try {
        const arr = JSON.parse(raw);
        if (!Array.isArray(arr)) return [];
        return arr
            .filter((item) => item && item.key && item.label)
            .map((item) => ({
                key: String(item.key),
                label: String(item.label),
                type: item.type === "textarea" || item.type === "file" ? item.type : "text",
                required: Boolean(item.required),
            }));
    } catch {
        return [];
    }
};

const fieldFlags = ref(defaultFieldFlags());
const customFields = ref<CustomFieldItem[]>(parseCustomFields());

const fieldRows: Array<{ key: string; label: string; hint: string }> = [
    { key: "full_legal_name", label: "Full Legal Name (as per Govt ID)", hint: "Matches Passport / NID / Birth Certificate" },
    { key: "address", label: "Residential Address", hint: "Current mailing / home address" },
    { key: "phone", label: "Phone Number", hint: "Candidate mobile number" },
    { key: "personal_email", label: "Personal Email", hint: "Candidate personal email" },
    { key: "id_details", label: "NID / Birth Certificate / Passport No.", hint: "Identifier type & number" },
    { key: "photo", label: "Recent Photo", hint: "JPG / PNG / WEBP" },
    { key: "gov_id", label: "Government ID Copy", hint: "PDF / PNG, max 2 MB" },
    { key: "emergency_contact", label: "Emergency Contact Details", hint: "Name, relation, phone" },
    { key: "banking_details", label: "Salary Banking Details", hint: "Bank, holder, account, SWIFT/routing" },
    { key: "checkbook_page", label: "Blank Checkbook Page Copy", hint: "PDF / PNG, max 2 MB" },
];

const form = useForm({
    intake_enabled: String(props.settings.intake_enabled ?? "1"),
    intake_auto_send_on_offer: String(props.settings.intake_auto_send_on_offer ?? "1"),
    intake_require_checkbook: String(props.settings.intake_require_checkbook ?? "1"),
    intake_max_upload_kb: String(props.settings.intake_max_upload_kb ?? "2048"),
    intake_reviewer_emails: String(props.settings.intake_reviewer_emails ?? ""),
    intake_field_flags_json: JSON.stringify(fieldFlags.value),
    intake_custom_fields_json: JSON.stringify(customFields.value),
});

const orgPrefix = computed(() => String(props.settings.org_prefix || "NSG").toUpperCase());

const addCustomField = (): void => {
    const idx = customFields.value.length + 1;
    customFields.value.push({
        key: `custom_field_${idx}`,
        label: `Custom Field ${idx}`,
        type: "text",
        required: false,
    });
};

const removeCustomField = (index: number): void => {
    customFields.value.splice(index, 1);
};

const submit = (): void => {
    fieldFlags.value.checkbook_page.enabled = form.intake_require_checkbook === "1" ? true : fieldFlags.value.checkbook_page.enabled;
    fieldFlags.value.checkbook_page.required = form.intake_require_checkbook === "1";
    form.intake_field_flags_json = JSON.stringify(fieldFlags.value);
    form.intake_custom_fields_json = JSON.stringify(customFields.value);
    form.post("/administration/settings/onboarding-packet", {
        preserveScroll: true,
    });
};
</script>

<template>
    <form class="space-y-5" @submit.prevent="submit">
        <div class="rounded-xl border bg-white p-5 space-y-4">
            <div class="flex flex-wrap items-center justify-between gap-3">
                <div>
                    <p class="text-xs font-mono text-slate-500">Prefix: {{ orgPrefix }}-ONB</p>
                    <h2 class="text-base font-bold text-slate-900">Onboarding Packet Dispatch & Policy</h2>
                    <p class="text-xs text-slate-500">Decide whether to send the onboarding packet, control upload limits, and configure reviewers.</p>
                </div>
                <Button type="submit" :disabled="form.processing">Save Onboarding Packet Settings</Button>
            </div>

            <div v-if="(page.props.flash as any)?.success" class="rounded-lg bg-emerald-50 border border-emerald-300 px-3 py-2 text-xs text-emerald-900">
                {{ (page.props.flash as any).success }}
            </div>

            <div class="grid grid-cols-1 md:grid-cols-4 gap-4 border-t pt-4">
                <label class="flex items-center gap-2 text-xs font-medium">
                    <input type="checkbox" true-value="1" false-value="0" v-model="form.intake_enabled" />
                    Enable Onboarding Packet
                </label>
                <label class="flex items-center gap-2 text-xs font-medium">
                    <input type="checkbox" true-value="1" false-value="0" v-model="form.intake_auto_send_on_offer" />
                    Auto-Send Link With Offer Letter
                </label>
                <label class="flex items-center gap-2 text-xs font-medium">
                    <input type="checkbox" true-value="1" false-value="0" v-model="form.intake_require_checkbook" />
                    Require Blank Checkbook Copy
                </label>
                <div>
                    <Label>Max Upload Size (KB, max 2048)</Label>
                    <Input type="number" min="256" max="2048" v-model="form.intake_max_upload_kb" class="mt-1" />
                </div>
            </div>

            <div>
                <Label>Reviewer Notification Emails (comma-separated)</Label>
                <Input v-model="form.intake_reviewer_emails" placeholder="hr@noorstaffing.com, payroll@noorstaffing.com" class="mt-1" />
            </div>
        </div>

        <div class="rounded-xl border bg-white p-5 space-y-3">
            <h3 class="text-sm font-bold text-slate-900">Packet Fields (Enable / Required Control)</h3>
            <div class="overflow-x-auto">
                <table class="w-full text-xs border-collapse">
                    <thead>
                        <tr class="border-b text-left text-slate-500">
                            <th class="py-2 pr-3">Field</th>
                            <th class="py-2 pr-3">Description</th>
                            <th class="py-2 px-2">Enabled</th>
                            <th class="py-2 px-2">Required</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr v-for="row in fieldRows" :key="row.key" class="border-b">
                            <td class="py-2 pr-3 font-medium text-slate-900">{{ row.label }}</td>
                            <td class="py-2 pr-3 text-slate-500">{{ row.hint }}</td>
                            <td class="py-2 px-2">
                                <input type="checkbox" v-model="fieldFlags[row.key].enabled" />
                            </td>
                            <td class="py-2 px-2">
                                <input type="checkbox" v-model="fieldFlags[row.key].required" :disabled="!fieldFlags[row.key].enabled" />
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </div>

        <div class="rounded-xl border bg-white p-5 space-y-3">
            <div class="flex items-center justify-between">
                <h3 class="text-sm font-bold text-slate-900">Custom Onboarding Fields</h3>
                <Button type="button" size="sm" variant="outline" @click="addCustomField">Add Custom Field</Button>
            </div>
            <div v-for="(cf, idx) in customFields" :key="idx" class="grid grid-cols-1 md:grid-cols-12 gap-2 items-center border rounded-lg p-3">
                <Input v-model="cf.label" placeholder="Field Label" class="md:col-span-4" />
                <Input v-model="cf.key" placeholder="field_key" class="md:col-span-3 font-mono text-xs" />
                <select v-model="cf.type" class="md:col-span-2 h-9 rounded-md border px-2 text-xs bg-white">
                    <option value="text">Text</option>
                    <option value="textarea">Textarea</option>
                    <option value="file">File</option>
                </select>
                <label class="md:col-span-2 flex items-center gap-1.5 text-xs">
                    <input type="checkbox" v-model="cf.required" /> Required
                </label>
                <Button type="button" size="sm" variant="destructive" class="md:col-span-1" @click="removeCustomField(idx)">X</Button>
            </div>
            <div>
                <Label>Serialized Custom Fields JSON</Label>
                <textarea :value="JSON.stringify(customFields, null, 2)" readonly rows="3" class="mt-1 w-full rounded-md border bg-slate-50 p-2 font-mono text-xs"></textarea>
            </div>
        </div>
    </form>
</template>
