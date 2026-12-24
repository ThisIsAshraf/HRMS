<script setup lang="ts">
import { computed, ref, watch } from "vue";
import { Link, router, useForm, usePage } from "@inertiajs/vue3";
import { Button } from "@/components/ui/button";
import { Input } from "@/components/ui/input";
import { Label } from "@/components/ui/label";
import { Badge } from "@/components/ui/badge";
import OnboardingDocTypeMappingCard from "@/components/Settings/tabs/OnboardingDocTypeMappingCard.vue";

interface CustomFieldItem {
    key: string;
    label: string;
    type: "text" | "textarea" | "file";
    required: boolean;
}

const props = defineProps<{
    settings: Record<string, any>;
    hireFormPolicy?: {
        org_prefix: string;
        allow_link_existing_person: boolean;
        require_active_workforce: boolean;
        per_page: number;
        show_auto_create_login?: boolean;
        default_auto_create_login?: boolean;
        orphaned_deleted_persons_count: number;
    } | null;
    documentTypes?: Array<{ id: number; code?: string; name: string }>;
    onboardingDocMapping?: {
        nid_id: number | null;
        passport_id: number | null;
        birth_certificate_id: number | null;
        checkbook_id: number | null;
        fallback_id: number | null;
    } | null;
}>();

const page = usePage();

const defaultFieldFlags = (): Record<
    string,
    { enabled: boolean; required: boolean }
> => {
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
        "employee_references",
        "banking_details",
        "checkbook_page",
    ];

    const out: Record<string, { enabled: boolean; required: boolean }> = {};
    for (const key of keys) {
        const current = parsed[key] || {};
        out[key] = {
            enabled:
                current.enabled !== undefined ? Boolean(current.enabled) : true,
            required:
                current.required !== undefined
                    ? Boolean(current.required)
                    : true,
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
                type:
                    item.type === "textarea" || item.type === "file"
                        ? item.type
                        : "text",
                required: Boolean(item.required),
            }));
    } catch {
        return [];
    }
};

const fieldFlags = ref(defaultFieldFlags());
const customFields = ref<CustomFieldItem[]>(parseCustomFields());

const fieldRows: Array<{ key: string; label: string; hint: string }> = [
    {
        key: "full_legal_name",
        label: "Full Legal Name (as per Govt ID)",
        hint: "Matches Passport / NID / Birth Certificate",
    },
    {
        key: "address",
        label: "Residential Address",
        hint: "Current mailing / home address",
    },
    { key: "phone", label: "Phone Number", hint: "Candidate mobile number" },
    {
        key: "personal_email",
        label: "Personal Email",
        hint: "Candidate personal email",
    },
    {
        key: "id_details",
        label: "NID / Birth Certificate / Passport No.",
        hint: "Identifier type & number",
    },
    { key: "photo", label: "Recent Photo", hint: "JPG / PNG / WEBP" },
    {
        key: "gov_id",
        label: "Government ID Copy",
        hint: "PDF / PNG, max 2 MB",
    },
    {
        key: "emergency_contact",
        label: "Emergency Contact Details (2+ Contacts)",
        hint: "Full name, relation, phone, address, NID/ID & photo -> syncs to Employee 360°",
    },
    {
        key: "employee_references",
        label: "Employee References (2+ References)",
        hint: "Full name, reference type, company, title, email/phone & duration -> syncs to Employee 360°",
    },
    {
        key: "banking_details",
        label: "Salary Banking Details",
        hint: "Bank, holder, account, SWIFT/routing",
    },
    {
        key: "checkbook_page",
        label: "Blank Checkbook Page Copy",
        hint: "PDF / PNG, max 2 MB",
    },
];

const form = useForm({
    intake_enabled: String(props.settings.intake_enabled ?? "1"),
    intake_auto_send_on_offer: String(
        props.settings.intake_auto_send_on_offer ?? "1",
    ),
    intake_require_checkbook: String(
        props.settings.intake_require_checkbook ?? "1",
    ),
    intake_max_upload_kb: String(props.settings.intake_max_upload_kb ?? "2048"),
    intake_emergency_contacts_count: String(
        props.settings.intake_emergency_contacts_count ?? "2",
    ),
    intake_references_count: String(
        props.settings.intake_references_count ?? "2",
    ),
    intake_require_ec_nid: String(props.settings.intake_require_ec_nid ?? "1"),
    intake_require_ec_photo: String(
        props.settings.intake_require_ec_photo ?? "0",
    ),
    intake_reviewer_emails: String(props.settings.intake_reviewer_emails ?? ""),
    intake_field_flags_json: JSON.stringify(fieldFlags.value),
    intake_custom_fields_json: JSON.stringify(customFields.value),
});

const hirePolicyForm = useForm({
    hire_allow_link_existing_person: Boolean(
        props.hireFormPolicy?.allow_link_existing_person ??
        (props.settings.hire_allow_link_existing_person ?? "1") === "1",
    ),
    hire_existing_person_require_active: Boolean(
        props.hireFormPolicy?.require_active_workforce ??
        (props.settings.hire_existing_person_require_active ?? "1") === "1",
    ),
    hire_existing_person_per_page: Number(
        props.hireFormPolicy?.per_page ??
            props.settings.hire_existing_person_per_page ??
            10,
    ),
    hire_show_auto_create_login: Boolean(
        props.hireFormPolicy?.show_auto_create_login ??
        (props.settings.hire_show_auto_create_login ?? "0") === "1",
    ),
    hire_default_auto_create_login: Boolean(
        props.hireFormPolicy?.default_auto_create_login ??
        (props.settings.hire_default_auto_create_login ?? "0") === "1",
    ),
});

watch(
    () => hirePolicyForm.hire_show_auto_create_login,
    (enabled) => {
        if (!enabled) {
            hirePolicyForm.hire_default_auto_create_login = false;
        }
    },
);

const submitHirePolicy = (): void => {
    hirePolicyForm.post("/administration/settings/hire-form-policy", {
        preserveScroll: true,
    });
};

const runOrphanCleanup = (): void => {
    router.post(
        "/administration/settings/hire-form-policy/cleanup-orphans",
        {},
        { preserveScroll: true },
    );
};

const orgPrefix = computed(() =>
    String(props.settings.org_prefix || "NSG").toUpperCase(),
);

const defaultPerPage = Math.max(
    5,
    Number(props.settings.per_page || props.settings.pagination_per_page || 15),
);
const fieldPage = ref(1);
const fieldPageSize = ref(defaultPerPage);
const fieldTotalPages = computed(() =>
    Math.max(1, Math.ceil(fieldRows.length / fieldPageSize.value)),
);
const pagedFieldRows = computed(() => {
    const start = (fieldPage.value - 1) * fieldPageSize.value;
    return fieldRows.slice(start, start + fieldPageSize.value);
});

const customPage = ref(1);
const customPageSize = ref(defaultPerPage);
const customTotalPages = computed(() =>
    Math.max(1, Math.ceil(customFields.value.length / customPageSize.value)),
);
const pagedCustomFields = computed(() => {
    const start = (customPage.value - 1) * customPageSize.value;
    return customFields.value
        .map((item, idx) => ({ item, idx }))
        .slice(start, start + customPageSize.value);
});

const addCustomField = (): void => {
    const idx = customFields.value.length + 1;
    customFields.value.push({
        key: `custom_field_${idx}`,
        label: `Custom Field ${idx}`,
        type: "text",
        required: false,
    });
    customPage.value = customTotalPages.value;
};

const removeCustomField = (index: number): void => {
    customFields.value.splice(index, 1);
    if (customPage.value > customTotalPages.value) {
        customPage.value = customTotalPages.value;
    }
};

const submit = (): void => {
    fieldFlags.value.checkbook_page.enabled =
        form.intake_require_checkbook === "1"
            ? true
            : fieldFlags.value.checkbook_page.enabled;
    fieldFlags.value.checkbook_page.required =
        form.intake_require_checkbook === "1";
    form.intake_field_flags_json = JSON.stringify(fieldFlags.value);
    form.intake_custom_fields_json = JSON.stringify(customFields.value);
    form.post("/administration/settings/onboarding-packet", {
        preserveScroll: true,
    });
};
</script>

<template>
    <div class="space-y-5">
        <form class="space-y-5" @submit.prevent="submit">
            <div class="rounded-xl border bg-white p-5 space-y-4">
                <div class="flex flex-wrap items-center justify-between gap-3">
                    <div>
                        <p class="text-xs font-mono text-slate-500">
                            Prefix: {{ orgPrefix }}-ONB · Emergency:
                            {{ orgPrefix }}-EC-#### · References:
                            {{ orgPrefix }}-REF-####
                        </p>
                        <h2 class="text-base font-bold text-slate-900">
                            Onboarding Packet Dispatch &amp; Policy
                        </h2>
                        <p class="text-xs text-slate-500">
                            Decide whether to send the onboarding packet with
                            offer letters, configure required emergency contacts
                            &amp; references, and set reviewer emails.
                        </p>
                    </div>
                    <Button type="submit" :disabled="form.processing">
                        Save Onboarding Packet Settings
                    </Button>
                </div>

                <div
                    v-if="(page.props.flash as any)?.success"
                    class="rounded-lg bg-emerald-50 border border-emerald-300 px-3 py-2 text-xs text-emerald-900"
                >
                    {{ (page.props.flash as any).success }}
                </div>

                <div
                    class="grid grid-cols-1 md:grid-cols-4 gap-4 border-t pt-4"
                >
                    <label class="flex items-center gap-2 text-xs font-medium">
                        <input
                            v-model="form.intake_enabled"
                            type="checkbox"
                            true-value="1"
                            false-value="0"
                        />
                        Enable Onboarding Packet
                    </label>
                    <label class="flex items-center gap-2 text-xs font-medium">
                        <input
                            v-model="form.intake_auto_send_on_offer"
                            type="checkbox"
                            true-value="1"
                            false-value="0"
                        />
                        Auto-Send Link With Offer Letter
                    </label>
                    <label class="flex items-center gap-2 text-xs font-medium">
                        <input
                            v-model="form.intake_require_checkbook"
                            type="checkbox"
                            true-value="1"
                            false-value="0"
                        />
                        Require Blank Checkbook Copy
                    </label>
                    <div>
                        <Label>Max Upload Size (KB, max 2048)</Label>
                        <Input
                            v-model="form.intake_max_upload_kb"
                            type="number"
                            min="256"
                            max="2048"
                            class="mt-1"
                        />
                    </div>
                </div>

                <div
                    class="grid grid-cols-1 md:grid-cols-4 gap-4 rounded-lg border border-slate-200 bg-slate-50 p-3.5 text-xs"
                >
                    <div>
                        <Label class="text-xs">
                            Required Emergency Contacts (1–5)
                        </Label>
                        <Input
                            v-model="form.intake_emergency_contacts_count"
                            type="number"
                            min="1"
                            max="5"
                            class="mt-1 h-8 bg-white font-mono"
                        />
                        <Link
                            href="/administration/settings?tab=family-settings"
                            class="text-[11px] text-blue-700 hover:underline inline-block mt-1"
                        >
                            Manage ID Types &amp; Relationships →
                        </Link>
                    </div>

                    <div>
                        <Label class="text-xs">
                            Required Employee References (1–5)
                        </Label>
                        <Input
                            v-model="form.intake_references_count"
                            type="number"
                            min="1"
                            max="5"
                            class="mt-1 h-8 bg-white font-mono"
                        />
                        <Link
                            href="/administration/settings?tab=reference-types"
                            class="text-[11px] text-blue-700 hover:underline inline-block mt-1"
                        >
                            Manage Reference Types →
                        </Link>
                    </div>

                    <label class="flex items-center gap-2 font-medium pt-3">
                        <input
                            v-model="form.intake_require_ec_nid"
                            type="checkbox"
                            true-value="1"
                            false-value="0"
                        />
                        Require NID / Govt ID on Emergency Contacts
                    </label>

                    <label class="flex items-center gap-2 font-medium pt-3">
                        <input
                            v-model="form.intake_require_ec_photo"
                            type="checkbox"
                            true-value="1"
                            false-value="0"
                        />
                        Require Photo Upload on Emergency Contacts
                    </label>
                </div>

                <div>
                    <Label
                        >Reviewer Notification Emails (comma-separated)</Label
                    >
                    <Input
                        v-model="form.intake_reviewer_emails"
                        placeholder="hr@noorstaffing.com, payroll@noorstaffing.com"
                        class="mt-1"
                    />
                </div>
            </div>

            <div class="rounded-xl border bg-white p-5 space-y-3">
                <h3 class="text-sm font-bold text-slate-900">
                    Packet Fields (Enable / Required Control)
                </h3>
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
                            <tr
                                v-for="row in pagedFieldRows"
                                :key="row.key"
                                class="border-b"
                            >
                                <td
                                    class="py-2 pr-3 font-medium text-slate-900"
                                >
                                    {{ row.label }}
                                </td>
                                <td class="py-2 pr-3 text-slate-500">
                                    {{ row.hint }}
                                </td>
                                <td class="py-2 px-2">
                                    <input
                                        v-model="fieldFlags[row.key].enabled"
                                        type="checkbox"
                                    />
                                </td>
                                <td class="py-2 px-2">
                                    <input
                                        v-model="fieldFlags[row.key].required"
                                        type="checkbox"
                                        :disabled="!fieldFlags[row.key].enabled"
                                    />
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
                <div
                    class="flex flex-wrap items-center justify-between gap-2 pt-2 text-xs text-slate-600"
                >
                    <span>
                        Page <strong>{{ fieldPage }}</strong> of
                        <strong>{{ fieldTotalPages }}</strong> ({{
                            fieldRows.length
                        }}
                        fields)
                    </span>
                    <div class="flex items-center gap-1.5">
                        <select
                            v-model.number="fieldPageSize"
                            class="h-7 rounded border border-slate-300 px-1.5 text-xs bg-white"
                            @change="fieldPage = 1"
                        >
                            <option :value="5">5 / page</option>
                            <option :value="15">15 / page</option>
                            <option :value="25">25 / page</option>
                        </select>
                        <Button
                            type="button"
                            size="sm"
                            variant="outline"
                            class="h-7 px-2.5 text-xs"
                            :disabled="fieldPage <= 1"
                            @click="fieldPage--"
                        >
                            Prev
                        </Button>
                        <Button
                            type="button"
                            size="sm"
                            variant="outline"
                            class="h-7 px-2.5 text-xs"
                            :disabled="fieldPage >= fieldTotalPages"
                            @click="fieldPage++"
                        >
                            Next
                        </Button>
                    </div>
                </div>
            </div>

            <div class="rounded-xl border bg-white p-5 space-y-3">
                <div class="flex items-center justify-between">
                    <h3 class="text-sm font-bold text-slate-900">
                        Custom Onboarding Fields ({{ customFields.length }})
                    </h3>
                    <Button
                        type="button"
                        size="sm"
                        variant="outline"
                        @click="addCustomField"
                    >
                        Add Custom Field
                    </Button>
                </div>
                <div
                    v-for="{ item: cf, idx } in pagedCustomFields"
                    :key="idx"
                    class="grid grid-cols-1 md:grid-cols-12 gap-2 items-center border rounded-lg p-3"
                >
                    <Input
                        v-model="cf.label"
                        placeholder="Field Label"
                        class="md:col-span-4"
                    />
                    <Input
                        v-model="cf.key"
                        placeholder="field_key"
                        class="md:col-span-3 font-mono text-xs"
                    />
                    <select
                        v-model="cf.type"
                        class="md:col-span-2 h-9 rounded-md border px-2 text-xs bg-white"
                    >
                        <option value="text">Text</option>
                        <option value="textarea">Textarea</option>
                        <option value="file">File</option>
                    </select>
                    <label
                        class="md:col-span-2 flex items-center gap-1.5 text-xs"
                    >
                        <input v-model="cf.required" type="checkbox" /> Required
                    </label>
                    <Button
                        type="button"
                        size="sm"
                        variant="destructive"
                        class="md:col-span-1"
                        @click="removeCustomField(idx)"
                    >
                        X
                    </Button>
                </div>
                <div
                    v-if="customFields.length > customPageSize"
                    class="flex items-center justify-end gap-1.5 text-xs"
                >
                    <Button
                        type="button"
                        size="sm"
                        variant="outline"
                        class="h-7 px-2.5 text-xs"
                        :disabled="customPage <= 1"
                        @click="customPage--"
                    >
                        Prev
                    </Button>
                    <Button
                        type="button"
                        size="sm"
                        variant="outline"
                        class="h-7 px-2.5 text-xs"
                        :disabled="customPage >= customTotalPages"
                        @click="customPage++"
                    >
                        Next
                    </Button>
                </div>
                <div>
                    <Label>Serialized Custom Fields JSON</Label>
                    <textarea
                        :value="JSON.stringify(customFields, null, 2)"
                        readonly
                        rows="3"
                        class="mt-1 w-full rounded-md border bg-slate-50 p-2 font-mono text-xs"
                    />
                </div>
            </div>
        </form>

        <!-- Full 360° Hire Form: Existing Person Linking, Auto-Login Visibility & Hygiene Policy -->
        <form
            class="rounded-xl border bg-white p-5 space-y-4 text-xs"
            @submit.prevent="submitHirePolicy"
        >
            <div class="flex flex-wrap items-center justify-between gap-2">
                <div>
                    <p class="font-mono text-[11px] text-slate-500">
                        Person ID Prefix: {{ orgPrefix }}-PER-####
                    </p>
                    <h3 class="text-sm font-bold text-slate-900">
                        Full 360° Hire Form — Existing Person Linking &amp;
                        Login Policy
                    </h3>
                    <p class="text-slate-500">
                        Control cross-entity person linking and whether HR can
                        auto-create local password logins on
                        <code>/employees/create</code>.
                    </p>
                </div>
                <div class="flex items-center gap-2">
                    <Button
                        type="button"
                        size="sm"
                        variant="outline"
                        @click="runOrphanCleanup"
                    >
                        Clean Up Deleted Persons
                        <Badge
                            v-if="
                                (hireFormPolicy?.orphaned_deleted_persons_count ??
                                    0) > 0
                            "
                            variant="destructive"
                            class="ml-1.5 text-[10px]"
                        >
                            {{ hireFormPolicy?.orphaned_deleted_persons_count }}
                        </Badge>
                    </Button>
                    <Button
                        type="submit"
                        size="sm"
                        :disabled="hirePolicyForm.processing"
                    >
                        Save Hire Form Policy
                    </Button>
                </div>
            </div>

            <div class="grid grid-cols-1 md:grid-cols-3 gap-4 border-t pt-3">
                <label
                    class="flex items-start gap-2 rounded-lg border bg-slate-50 p-3 cursor-pointer"
                >
                    <input
                        v-model="hirePolicyForm.hire_allow_link_existing_person"
                        type="checkbox"
                        class="mt-0.5"
                    />
                    <span>
                        <strong class="block text-slate-900"
                            >Enable "Link Existing Employee" on Hire
                            Form</strong
                        >
                        <span class="text-slate-500"
                            >Uncheck to hide the cross-entity person picker
                            completely for simpler single-hire workflows.</span
                        >
                    </span>
                </label>

                <label
                    class="flex items-start gap-2 rounded-lg border bg-slate-50 p-3 cursor-pointer"
                >
                    <input
                        v-model="
                            hirePolicyForm.hire_existing_person_require_active
                        "
                        type="checkbox"
                        class="mt-0.5"
                    />
                    <span>
                        <strong class="block text-slate-900"
                            >Active Workforce Only</strong
                        >
                        <span class="text-slate-500"
                            >Exclude terminated/resigned and deleted employees
                            from the searchable picker.</span
                        >
                    </span>
                </label>

                <div class="rounded-lg border bg-slate-50 p-3">
                    <Label class="text-xs">Picker Results Per Page</Label>
                    <Input
                        v-model.number="
                            hirePolicyForm.hire_existing_person_per_page
                        "
                        type="number"
                        min="5"
                        max="50"
                        class="mt-1 h-8 bg-white font-mono"
                        required
                    />
                </div>
            </div>

            <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                <label
                    class="flex items-start gap-2 rounded-lg border bg-slate-50 p-3 cursor-pointer"
                >
                    <input
                        v-model="hirePolicyForm.hire_show_auto_create_login"
                        type="checkbox"
                        class="mt-0.5"
                    />
                    <span>
                        <strong class="block text-slate-900"
                            >Show "Auto-create Dashboard Login Account" on Hire
                            Form</strong
                        >
                        <span class="text-slate-500"
                            >Keep unchecked for Google SSO-only onboarding.
                            Hides the password login box and blocks automatic
                            local password account creation during hiring.</span
                        >
                    </span>
                </label>

                <label
                    class="flex items-start gap-2 rounded-lg border bg-slate-50 p-3"
                    :class="
                        hirePolicyForm.hire_show_auto_create_login
                            ? 'cursor-pointer'
                            : 'opacity-60 cursor-not-allowed'
                    "
                >
                    <input
                        v-model="hirePolicyForm.hire_default_auto_create_login"
                        type="checkbox"
                        class="mt-0.5"
                        :disabled="!hirePolicyForm.hire_show_auto_create_login"
                    />
                    <span>
                        <strong class="block text-slate-900"
                            >Pre-check "Auto-create Dashboard Login" by
                            Default</strong
                        >
                        <span class="text-slate-500"
                            >Only applies when the login option above is
                            visible.</span
                        >
                    </span>
                </label>
            </div>
        </form>

        <OnboardingDocTypeMappingCard
            :document-types="documentTypes ?? []"
            :onboarding-doc-mapping="onboardingDocMapping"
        />
    </div>
</template>
