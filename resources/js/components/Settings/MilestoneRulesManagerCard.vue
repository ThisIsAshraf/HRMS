<script setup lang="ts">
import { computed, reactive, ref, watch } from "vue";
import { router } from "@inertiajs/vue3";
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

export interface MilestoneRule {
    code: string;
    title: string;
    badge_label: string;
    category: "probation" | "anniversary" | "birthday" | "contract";
    trigger_type:
        | "hire_date_months"
        | "hire_date_days"
        | "probation_table"
        | "annual_hire_date"
        | "annual_dob"
        | "contracts_table";
    offset_value: number;
    lead_days: number;
    overdue_days: number;
    status_scope: "all_active" | "probation_only" | "active_only";
    legal_entity_code: string;
    respect_probation_table: boolean;
    skip_if_confirmed: boolean;
    color_theme: "amber" | "orange" | "emerald" | "sky" | "rose" | "violet" | "slate";
    delivery_mode: "digest" | "standalone" | "both" | "dashboard_only";
    custom_subject_prefix: string;
    custom_recipients: string;
    is_enabled: boolean;
}

const props = defineProps<{
    rulesJson: string;
    entitiesJson: string;
    ruleCounts: Record<string, number>;
    orgPrefix: string;
    perPage: number;
    testRecipient: string;
}>();

const rules = computed<MilestoneRule[]>(() => {
    try {
        const parsed = JSON.parse(props.rulesJson || "[]");
        return Array.isArray(parsed) ? parsed : [];
    } catch {
        return [];
    }
});

const entities = computed<Array<{ code: string; country: string }>>(() => {
    try {
        const parsed = JSON.parse(props.entitiesJson || "[]");
        return Array.isArray(parsed) ? parsed : [];
    } catch {
        return [];
    }
});

const search = ref("");
const currentPage = ref(1);
const pageSize = ref<number>(Math.max(5, props.perPage || 15));
const busyCode = ref<string | null>(null);
const editorOpen = ref(false);
const isEditing = ref(false);

watch(
    () => props.perPage,
    (val) => {
        if (val && val >= 5) pageSize.value = val;
    },
);

const emptyForm = (): MilestoneRule => ({
    code: "",
    title: "",
    badge_label: "",
    category: "probation",
    trigger_type: "hire_date_months",
    offset_value: 3,
    lead_days: 14,
    overdue_days: 5,
    status_scope: "all_active",
    legal_entity_code: "",
    respect_probation_table: true,
    skip_if_confirmed: true,
    color_theme: "orange",
    delivery_mode: "digest",
    custom_subject_prefix: "",
    custom_recipients: "",
    is_enabled: true,
});

const ruleForm = reactive<MilestoneRule>(emptyForm());

const applyPreset = (preset: "3m" | "6m" | "30d" | "90d" | "180d"): void => {
    Object.assign(ruleForm, emptyForm());
    isEditing.value = false;
    if (preset === "3m") {
        ruleForm.title = "3-Month Probation Completions";
        ruleForm.badge_label = "3-Month Probation Completing";
        ruleForm.trigger_type = "hire_date_months";
        ruleForm.offset_value = 3;
        ruleForm.lead_days = 14;
        ruleForm.color_theme = "orange";
    } else if (preset === "6m") {
        ruleForm.title = "6-Month Probation Completions";
        ruleForm.badge_label = "6-Month Probation Completing";
        ruleForm.trigger_type = "hire_date_months";
        ruleForm.offset_value = 6;
        ruleForm.lead_days = 21;
        ruleForm.color_theme = "amber";
    } else if (preset === "30d") {
        ruleForm.title = "30-Day New Hire Check-In";
        ruleForm.badge_label = "30-Day Check-In Due";
        ruleForm.trigger_type = "hire_date_days";
        ruleForm.offset_value = 30;
        ruleForm.lead_days = 7;
        ruleForm.color_theme = "sky";
    } else if (preset === "90d") {
        ruleForm.title = "90-Day Probation Review";
        ruleForm.badge_label = "90-Day Probation Completing";
        ruleForm.trigger_type = "hire_date_days";
        ruleForm.offset_value = 90;
        ruleForm.lead_days = 14;
        ruleForm.color_theme = "orange";
    } else if (preset === "180d") {
        ruleForm.title = "180-Day Probation Review";
        ruleForm.badge_label = "180-Day Probation Completing";
        ruleForm.trigger_type = "hire_date_days";
        ruleForm.offset_value = 180;
        ruleForm.lead_days = 21;
        ruleForm.color_theme = "amber";
    }
    editorOpen.value = true;
};

const openCreate = (): void => {
    Object.assign(ruleForm, emptyForm());
    isEditing.value = false;
    editorOpen.value = true;
};

const openEdit = (r: MilestoneRule): void => {
    Object.assign(ruleForm, { ...r });
    isEditing.value = true;
    editorOpen.value = true;
};

const onTriggerChange = (): void => {
    if (ruleForm.trigger_type === "annual_hire_date") {
        ruleForm.category = "anniversary";
        ruleForm.color_theme = "emerald";
    } else if (ruleForm.trigger_type === "annual_dob") {
        ruleForm.category = "birthday";
        ruleForm.color_theme = "sky";
    } else if (ruleForm.trigger_type === "contracts_table") {
        ruleForm.category = "contract";
        ruleForm.color_theme = "rose";
    } else {
        ruleForm.category = "probation";
    }
};

const submitRule = (): void => {
    busyCode.value = "saving";
    router.post(
        "/administration/settings/milestone-alerts",
        {
            rule_intent: "upsert_rule",
            ...ruleForm,
        },
        {
            preserveScroll: true,
            onSuccess: () => {
                editorOpen.value = false;
            },
            onFinish: () => {
                busyCode.value = null;
            },
        },
    );
};

const toggleRule = (r: MilestoneRule): void => {
    busyCode.value = r.code;
    router.post(
        "/administration/settings/milestone-alerts",
        { rule_intent: "toggle_rule", code: r.code },
        {
            preserveScroll: true,
            onFinish: () => {
                busyCode.value = null;
            },
        },
    );
};

const deleteRule = (r: MilestoneRule): void => {
    if (!window.confirm(`Delete milestone rule "${r.title}"?`)) return;
    busyCode.value = r.code;
    router.post(
        "/administration/settings/milestone-alerts",
        { rule_intent: "delete_rule", code: r.code },
        {
            preserveScroll: true,
            onFinish: () => {
                busyCode.value = null;
            },
        },
    );
};

const resetDefaults = (): void => {
    if (
        !window.confirm(
            "Restore the default 3-Month Probation, 6-Month Probation, Anniversary, Birthday, and Contract rules?",
        )
    ) {
        return;
    }
    busyCode.value = "reset";
    router.post(
        "/administration/settings/milestone-alerts",
        { rule_intent: "reset_defaults" },
        {
            preserveScroll: true,
            onFinish: () => {
                busyCode.value = null;
            },
        },
    );
};

const sendSingleRuleNow = (r: MilestoneRule): void => {
    busyCode.value = `send-${r.code}`;
    router.post(
        "/administration/settings/milestone-alerts/send-now",
        {
            rule_code: r.code,
            test_recipient: props.testRecipient || "",
        },
        {
            preserveScroll: true,
            onFinish: () => {
                busyCode.value = null;
            },
        },
    );
};

const filteredRules = computed(() => {
    const q = search.value.trim().toLowerCase();
    if (!q) return rules.value;
    return rules.value.filter((r) =>
        `${r.title} ${r.badge_label} ${r.code} ${r.category} ${r.trigger_type} ${r.legal_entity_code}`
            .toLowerCase()
            .includes(q),
    );
});

const totalPages = computed(() =>
    Math.max(1, Math.ceil(filteredRules.value.length / pageSize.value)),
);

const pagedRules = computed(() => {
    const safe = Math.min(Math.max(1, currentPage.value), totalPages.value);
    const start = (safe - 1) * pageSize.value;
    return filteredRules.value.slice(start, start + pageSize.value);
});

const triggerSummary = (r: MilestoneRule): string => {
    if (r.trigger_type === "hire_date_months") return `Hire Date + ${r.offset_value} Month(s)`;
    if (r.trigger_type === "hire_date_days") return `Hire Date + ${r.offset_value} Day(s)`;
    if (r.trigger_type === "probation_table") return "Probation Periods Table (Initial & Extended)";
    if (r.trigger_type === "annual_hire_date") return "Annual Hire Date";
    if (r.trigger_type === "annual_dob") return "Annual Date of Birth";
    return "Active Employment Contracts End Date";
};

const deliveryLabel = (mode: MilestoneRule["delivery_mode"]): string => {
    if (mode === "standalone") return "Standalone Email Only";
    if (mode === "both") return "Main Digest + Standalone";
    if (mode === "dashboard_only") return "Dashboard Only";
    return "Main Digest Email";
};

const themeClasses = (theme: string): string => {
    if (theme === "orange") return "bg-orange-50 text-orange-800 border-orange-200";
    if (theme === "amber") return "bg-amber-50 text-amber-800 border-amber-200";
    if (theme === "emerald") return "bg-emerald-50 text-emerald-800 border-emerald-200";
    if (theme === "sky") return "bg-sky-50 text-sky-800 border-sky-200";
    if (theme === "rose") return "bg-rose-50 text-rose-800 border-rose-200";
    if (theme === "violet") return "bg-violet-50 text-violet-800 border-violet-200";
    return "bg-slate-100 text-slate-800 border-slate-300";
};

const needsOffset = computed(
    () =>
        ruleForm.trigger_type === "hire_date_months" ||
        ruleForm.trigger_type === "hire_date_days",
);
</script>

<template>
    <Card>
        <CardHeader class="pb-3 border-b bg-slate-50/70">
            <div class="flex flex-wrap items-center justify-between gap-3">
                <div>
                    <CardTitle class="text-base">
                        Independent Probation (3-Month / 6-Month) &amp; Custom Milestone Rules ({{ rules.length }})
                    </CardTitle>
                    <CardDescription>
                        Add, edit, pause, test-send, or delete independent rules. Each rule can appear as its own section in the daily digest or send as a separate standalone email using prefix
                        <code class="font-mono font-semibold">{{ orgPrefix }}-MLST-####</code>.
                    </CardDescription>
                </div>

                <div class="flex flex-wrap items-center gap-2">
                    <Input
                        v-model="search"
                        placeholder="Filter rules..."
                        class="w-44 h-8 text-xs bg-white"
                        @input="currentPage = 1"
                    />
                    <Button
                        type="button"
                        size="sm"
                        variant="outline"
                        class="h-8 text-xs"
                        :disabled="busyCode !== null"
                        @click="resetDefaults"
                    >
                        Reset Defaults
                    </Button>
                    <Button
                        type="button"
                        size="sm"
                        class="h-8 text-xs"
                        @click="editorOpen ? (editorOpen = false) : openCreate()"
                    >
                        {{ editorOpen ? "Close Rule Editor" : "+ Add Alert Rule" }}
                    </Button>
                </div>
            </div>

            <!-- Quick 1-Click Presets -->
            <div class="flex flex-wrap items-center gap-1.5 pt-2 text-[11px]">
                <span class="text-slate-500 font-medium">Quick Add Preset:</span>
                <button
                    type="button"
                    class="px-2 py-0.5 rounded border border-orange-200 bg-orange-50 text-orange-800 hover:bg-orange-100 font-medium cursor-pointer"
                    @click="applyPreset('3m')"
                >
                    + 3-Month Probation
                </button>
                <button
                    type="button"
                    class="px-2 py-0.5 rounded border border-amber-200 bg-amber-50 text-amber-800 hover:bg-amber-100 font-medium cursor-pointer"
                    @click="applyPreset('6m')"
                >
                    + 6-Month Probation
                </button>
                <button
                    type="button"
                    class="px-2 py-0.5 rounded border border-sky-200 bg-sky-50 text-sky-800 hover:bg-sky-100 font-medium cursor-pointer"
                    @click="applyPreset('30d')"
                >
                    + 30-Day Check-In
                </button>
                <button
                    type="button"
                    class="px-2 py-0.5 rounded border border-orange-200 bg-orange-50 text-orange-800 hover:bg-orange-100 font-medium cursor-pointer"
                    @click="applyPreset('90d')"
                >
                    + 90-Day Probation
                </button>
                <button
                    type="button"
                    class="px-2 py-0.5 rounded border border-amber-200 bg-amber-50 text-amber-800 hover:bg-amber-100 font-medium cursor-pointer"
                    @click="applyPreset('180d')"
                >
                    + 180-Day Probation
                </button>
            </div>
        </CardHeader>

        <CardContent class="pt-4 space-y-4 text-xs">
            <!-- Add / Edit Rule Form -->
            <form
                v-if="editorOpen"
                class="rounded-xl border border-slate-300 bg-slate-50/90 p-4 space-y-3.5"
                @submit.prevent="submitRule"
            >
                <div class="flex items-center justify-between border-b pb-2">
                    <p class="font-bold text-sm text-slate-900">
                        {{ isEditing ? `Edit Rule: ${ruleForm.title}` : "Create New Independent Milestone / Probation Rule" }}
                    </p>
                    <Badge variant="outline" class="font-mono text-[10px]">
                        {{ ruleForm.code || "auto-code" }}
                    </Badge>
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-3">
                    <div>
                        <Label class="text-xs">Section / Rule Title *</Label>
                        <Input
                            v-model="ruleForm.title"
                            required
                            placeholder="e.g. 6-Month Probation Completions"
                            class="mt-1 h-8 text-xs bg-white"
                        />
                    </div>
                    <div>
                        <Label class="text-xs">Employee Row Badge Label *</Label>
                        <Input
                            v-model="ruleForm.badge_label"
                            required
                            placeholder="e.g. 6-Month Probation Completing"
                            class="mt-1 h-8 text-xs bg-white"
                        />
                    </div>
                    <div>
                        <Label class="text-xs">Trigger Source *</Label>
                        <select
                            v-model="ruleForm.trigger_type"
                            class="mt-1 h-8 w-full rounded-md border border-slate-300 px-2 bg-white text-xs"
                            @change="onTriggerChange"
                        >
                            <option value="hire_date_months">Months After Hire Date (3M / 6M Probation)</option>
                            <option value="hire_date_days">Days After Hire Date (30 / 90 / 180 Days)</option>
                            <option value="probation_table">Probation Periods Table (Initial &amp; Extended)</option>
                            <option value="annual_hire_date">Annual Work Anniversary (Hire Date)</option>
                            <option value="annual_dob">Annual Birthday (Date of Birth)</option>
                            <option value="contracts_table">Active Contracts End Date</option>
                        </select>
                    </div>
                    <div v-if="needsOffset">
                        <Label class="text-xs">
                            {{ ruleForm.trigger_type === "hire_date_months" ? "Probation / Milestone Months *" : "Duration in Days *" }}
                        </Label>
                        <Input
                            v-model.number="ruleForm.offset_value"
                            type="number"
                            min="1"
                            max="1200"
                            required
                            class="mt-1 h-8 text-xs font-mono bg-white"
                        />
                    </div>
                    <div v-else>
                        <Label class="text-xs">Dashboard Category Bucket</Label>
                        <select
                            v-model="ruleForm.category"
                            class="mt-1 h-8 w-full rounded-md border border-slate-300 px-2 bg-white text-xs"
                        >
                            <option value="probation">Probation Reviews</option>
                            <option value="anniversary">Work Anniversaries</option>
                            <option value="birthday">Birthdays</option>
                            <option value="contract">Contracts Ending</option>
                        </select>
                    </div>
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-5 gap-3">
                    <div>
                        <Label class="text-xs">Lead Window (Days Ahead) *</Label>
                        <Input
                            v-model.number="ruleForm.lead_days"
                            type="number"
                            min="1"
                            max="120"
                            required
                            class="mt-1 h-8 text-xs font-mono bg-white"
                        />
                    </div>
                    <div>
                        <Label class="text-xs">Include Overdue (Days Past)</Label>
                        <Input
                            v-model.number="ruleForm.overdue_days"
                            type="number"
                            min="0"
                            max="60"
                            class="mt-1 h-8 text-xs font-mono bg-white"
                        />
                    </div>
                    <div>
                        <Label class="text-xs">Employee Status Scope</Label>
                        <select
                            v-model="ruleForm.status_scope"
                            class="mt-1 h-8 w-full rounded-md border border-slate-300 px-2 bg-white text-xs"
                        >
                            <option value="all_active">Active + Probation Staff</option>
                            <option value="probation_only">Probation Status Only</option>
                            <option value="active_only">Active Status Only</option>
                        </select>
                    </div>
                    <div>
                        <Label class="text-xs">Legal Entity Filter</Label>
                        <select
                            v-model="ruleForm.legal_entity_code"
                            class="mt-1 h-8 w-full rounded-md border border-slate-300 px-2 bg-white text-xs"
                        >
                            <option value="">All Authorized Entities</option>
                            <option v-for="ent in entities" :key="ent.code" :value="ent.code">
                                {{ ent.code }}{{ ent.country ? ` (${ent.country})` : "" }}
                            </option>
                        </select>
                    </div>
                    <div>
                        <Label class="text-xs">Badge Color Theme</Label>
                        <select
                            v-model="ruleForm.color_theme"
                            class="mt-1 h-8 w-full rounded-md border border-slate-300 px-2 bg-white text-xs"
                        >
                            <option value="orange">Orange (3M Probation)</option>
                            <option value="amber">Amber (6M Probation)</option>
                            <option value="emerald">Emerald (Anniversary)</option>
                            <option value="sky">Sky Blue (Birthday)</option>
                            <option value="rose">Rose Red (Contract)</option>
                            <option value="violet">Violet</option>
                            <option value="slate">Executive Slate</option>
                        </select>
                    </div>
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-3 gap-3">
                    <div>
                        <Label class="text-xs">Email Delivery Mode *</Label>
                        <select
                            v-model="ruleForm.delivery_mode"
                            class="mt-1 h-8 w-full rounded-md border border-slate-300 px-2 bg-white text-xs"
                        >
                            <option value="digest">Include in Main Daily Digest Email</option>
                            <option value="standalone">Send as Separate Standalone Email Only</option>
                            <option value="both">Both (Main Digest + Standalone Email)</option>
                            <option value="dashboard_only">Dashboard Widget &amp; Popup Only</option>
                        </select>
                    </div>
                    <div>
                        <Label class="text-xs">Standalone Subject Prefix (Optional)</Label>
                        <Input
                            v-model="ruleForm.custom_subject_prefix"
                            :placeholder="`[${orgPrefix} ${ruleForm.title || 'Probation Alert'}]`"
                            class="mt-1 h-8 text-xs bg-white"
                        />
                    </div>
                    <div>
                        <Label class="text-xs">Standalone Recipient Override (Optional CSV)</Label>
                        <Input
                            v-model="ruleForm.custom_recipients"
                            placeholder="Uses global HR/Admin list if blank"
                            class="mt-1 h-8 text-xs bg-white"
                        />
                    </div>
                </div>

                <div class="flex flex-wrap items-center justify-between gap-3 pt-2 border-t">
                    <div class="flex flex-wrap items-center gap-4">
                        <label class="inline-flex items-center gap-2 font-semibold text-slate-900 cursor-pointer">
                            <input v-model="ruleForm.is_enabled" type="checkbox" />
                            <span>Rule Enabled</span>
                        </label>
                        <label
                            v-if="needsOffset || ruleForm.trigger_type === 'probation_table'"
                            class="inline-flex items-center gap-2 text-slate-700 cursor-pointer"
                        >
                            <input v-model="ruleForm.skip_if_confirmed" type="checkbox" />
                            <span>Skip employees already confirmed in Probation Periods</span>
                        </label>
                        <label
                            v-if="needsOffset"
                            class="inline-flex items-center gap-2 text-slate-700 cursor-pointer"
                        >
                            <input v-model="ruleForm.respect_probation_table" type="checkbox" />
                            <span>Match pending Probation Periods table date when present</span>
                        </label>
                    </div>

                    <div class="flex items-center gap-2">
                        <Button
                            type="button"
                            size="sm"
                            variant="outline"
                            class="h-8 text-xs"
                            @click="editorOpen = false"
                        >
                            Cancel
                        </Button>
                        <Button
                            type="submit"
                            size="sm"
                            class="h-8 text-xs"
                            :disabled="busyCode === 'saving'"
                        >
                            {{ busyCode === "saving" ? "Saving..." : isEditing ? "Update Rule" : "Create Rule" }}
                        </Button>
                    </div>
                </div>
            </form>

            <!-- Paginated Independent Rules Table -->
            <div class="overflow-x-auto rounded-lg border border-slate-200">
                <table class="w-full text-left border-collapse">
                    <thead class="border-b bg-slate-50 text-slate-600 uppercase text-[11px]">
                        <tr>
                            <th class="p-2.5">Rule &amp; Email Badge</th>
                            <th class="p-2.5">Trigger &amp; Window</th>
                            <th class="p-2.5">Delivery Mode</th>
                            <th class="p-2.5 text-center">Matching Now</th>
                            <th class="p-2.5 text-center">Status</th>
                            <th class="p-2.5 text-right">Actions</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y bg-white">
                        <tr v-if="pagedRules.length === 0">
                            <td colspan="6" class="p-4 text-center text-slate-500">
                                No milestone rules match your search. Click "+ Add Alert Rule" or "Reset Defaults".
                            </td>
                        </tr>
                        <tr v-for="r in pagedRules" :key="r.code" class="hover:bg-slate-50/80">
                            <td class="p-2.5">
                                <div class="font-bold text-slate-900">{{ r.title }}</div>
                                <div class="flex flex-wrap items-center gap-1.5 mt-1">
                                    <span
                                        class="inline-block px-2 py-0.5 rounded border text-[10px] font-semibold"
                                        :class="themeClasses(r.color_theme)"
                                    >
                                        {{ r.badge_label }}
                                    </span>
                                    <span class="font-mono text-[10px] text-slate-400">{{ r.code }}</span>
                                </div>
                            </td>
                            <td class="p-2.5 text-slate-700">
                                <div class="font-medium">{{ triggerSummary(r) }}</div>
                                <div class="text-[11px] text-slate-500 mt-0.5">
                                    Lead: <strong>{{ r.lead_days }}d</strong> &middot; Overdue:
                                    <strong>{{ r.overdue_days }}d</strong>
                                    <span v-if="r.legal_entity_code"> &middot; Entity: <strong>{{ r.legal_entity_code }}</strong></span>
                                    <span v-if="r.status_scope !== 'all_active'"> &middot; {{ r.status_scope }}</span>
                                </div>
                            </td>
                            <td class="p-2.5">
                                <Badge variant="outline" class="text-[10px]">
                                    {{ deliveryLabel(r.delivery_mode) }}
                                </Badge>
                                <div v-if="r.custom_recipients" class="text-[10px] text-slate-500 font-mono mt-0.5 truncate max-w-44">
                                    To: {{ r.custom_recipients }}
                                </div>
                            </td>
                            <td class="p-2.5 text-center font-mono">
                                <Badge :variant="(ruleCounts[r.code] ?? 0) > 0 ? 'default' : 'secondary'">
                                    {{ ruleCounts[r.code] ?? 0 }}
                                </Badge>
                            </td>
                            <td class="p-2.5 text-center">
                                <Badge :variant="r.is_enabled ? 'default' : 'outline'">
                                    {{ r.is_enabled ? "Enabled" : "Paused" }}
                                </Badge>
                            </td>
                            <td class="p-2.5 text-right whitespace-nowrap">
                                <div class="inline-flex items-center gap-1">
                                    <Button
                                        type="button"
                                        size="sm"
                                        variant="outline"
                                        class="h-7 px-2 text-[11px]"
                                        :disabled="busyCode !== null"
                                        title="Send an immediate email for this specific rule only"
                                        @click="sendSingleRuleNow(r)"
                                    >
                                        {{ busyCode === `send-${r.code}` ? "Sending..." : "Send Rule" }}
                                    </Button>
                                    <Button
                                        type="button"
                                        size="sm"
                                        variant="outline"
                                        class="h-7 px-2 text-[11px]"
                                        @click="openEdit(r)"
                                    >
                                        Edit
                                    </Button>
                                    <Button
                                        type="button"
                                        size="sm"
                                        variant="outline"
                                        class="h-7 px-2 text-[11px]"
                                        :disabled="busyCode !== null"
                                        @click="toggleRule(r)"
                                    >
                                        {{ r.is_enabled ? "Pause" : "Enable" }}
                                    </Button>
                                    <Button
                                        type="button"
                                        size="sm"
                                        variant="outline"
                                        class="h-7 px-2 text-[11px] text-rose-700 hover:bg-rose-50"
                                        :disabled="busyCode !== null"
                                        @click="deleteRule(r)"
                                    >
                                        Delete
                                    </Button>
                                </div>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>

            <!-- Rules Pagination Bar -->
            <div class="flex flex-wrap items-center justify-between gap-2 pt-1 text-slate-600">
                <span>
                    Page <strong>{{ currentPage }}</strong> of <strong>{{ totalPages }}</strong> ({{ filteredRules.length }} rules)
                </span>
                <div class="flex items-center gap-1.5">
                    <select
                        v-model.number="pageSize"
                        class="h-7 rounded border border-slate-300 px-1.5 text-xs bg-white"
                        @change="currentPage = 1"
                    >
                        <option :value="5">5 / page</option>
                        <option :value="10">10 / page</option>
                        <option :value="15">15 / page</option>
                        <option :value="25">25 / page</option>
                    </select>
                    <Button
                        type="button"
                        size="sm"
                        variant="outline"
                        class="h-7 px-2.5 text-xs"
                        :disabled="currentPage <= 1"
                        @click="currentPage--"
                    >
                        Prev
                    </Button>
                    <Button
                        type="button"
                        size="sm"
                        variant="outline"
                        class="h-7 px-2.5 text-xs"
                        :disabled="currentPage >= totalPages"
                        @click="currentPage++"
                    >
                        Next
                    </Button>
                </div>
            </div>
        </CardContent>
    </Card>
</template>
