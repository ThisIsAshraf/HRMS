<script setup lang="ts">
import { computed, ref , watch } from "vue";
import { Link, router, useForm , usePage } from "@inertiajs/vue3";
import { Search } from "@lucide/vue";
import AppLayout from "@/Layouts/AppLayout.vue";
import ModuleSectionSwitcher from "@/components/ModuleSectionSwitcher.vue";
import SearchableSelect from "@/components/SearchableSelect.vue";
import { Button } from "@/components/ui/button";
import { Input } from "@/components/ui/input";
import {
    Card,
    CardContent,
    CardDescription,
    CardHeader,
    CardTitle,
} from "@/components/ui/card";
import { Badge } from "@/components/ui/badge";

const props = defineProps<{
    workflows: {
        data: Array<{
            id: number;
            code: string;
            name: string;
            module: string;
            is_active: boolean;
            versions: Array<{
                id: number;
                version_number: number;
                steps: Array<{
                    id: number;
                    step_order: number;
                    name: string;
                    conditions: Array<{
                        field_path: string;
                        operator: string;
                        comparison_value: string;
                    }>;
                }>;
            }>;
        }>;
        current_page: number;
        last_page: number;
        total: number;
        links: Array<{ url: string | null; label: string; active: boolean }>;
    };
    customFields: Array<{
        id: number;
        target_entity_type: string;
        field_key: string;
        label: string;
        data_type: string;
        is_required: boolean;
    }>;
    users: Array<{ id: number; name: string; email: string }>;
    delegations:
        | Array<{
              id: number;
              delegator_name: string;
              delegatee_name: string;
              module: string | null;
              start_date: string;
              end_date: string;
              is_active: boolean;
          }>
        | {
              data: Array<{
                  id: number;
                  delegator_name: string;
                  delegatee_name: string;
                  module: string | null;
                  start_date: string;
                  end_date: string;
                  is_active: boolean;
              }>;
          };
}>();

const activeSection = ref("workflows");

const delegationRows = computed(() =>
    Array.isArray(props.delegations)
        ? props.delegations
        : (props.delegations?.data ?? []),
);

const userOptions = computed(() =>
    props.users.map((u) => ({
        value: u.id,
        label: u.name,
        sublabel: u.email,
    })),
);

const workflowVersionOptions = computed(() =>
    props.workflows.data.map((wf) => ({
        value: wf.versions[0]?.id ?? "",
        label: `${wf.name} (${wf.code})`,
        sublabel: wf.module,
    })),
);

const _cfgPage = usePage<{ platformSettings?: Record<string, string> }>();
const _cfg = computed(() => _cfgPage.props.platformSettings ?? {});
const _rawSections = computed(() => [
    {
        key: "workflows",
        label: "Approval Workflows & Steps",
        count: props.workflows.total,
    },
    {
        key: "delegations",
        label: "Out-of-Office Delegations",
        count: delegationRows.value.length,
    },
    {
        key: "custom_fields",
        label: "Dynamic Custom Fields",
        count: props.customFields.length,
    },
]);
const sections = computed(() => _rawSections.value.filter((item) => {
    const req: string[] = [];
    if (req.includes(item.key)) return true;
    return (_cfg.value['wf_tab_' + item.key] ?? '1') === '1';
}));
watch(sections, (list) => {
    if (list.length > 0 && !list.some((item) => item.key === activeSection.value)) {
        activeSection.value = list[0].key;
    }
}, { immediate: true });

const workflowSearch = ref("");
const filteredWorkflows = computed(() => {
    const q = workflowSearch.value.trim().toLowerCase();
    if (!q) return props.workflows.data;
    return props.workflows.data.filter(
        (wf) =>
            wf.name.toLowerCase().includes(q) ||
            wf.code.toLowerCase().includes(q) ||
            wf.module.toLowerCase().includes(q),
    );
});

const fieldSearch = ref("");
const filteredFields = computed(() => {
    const q = fieldSearch.value.trim().toLowerCase();
    if (!q) return props.customFields;
    return props.customFields.filter(
        (cf) =>
            cf.label.toLowerCase().includes(q) ||
            cf.field_key.toLowerCase().includes(q) ||
            cf.target_entity_type.toLowerCase().includes(q),
    );
});

const wfForm = useForm({
    code: "",
    name: "",
    module: "leave",
    step_name: "Reporting Manager Approval",
    assignee_type: "reporting_manager",
    condition_field: "",
    condition_operator: ">",
    condition_value: "",
});

const stepForm = useForm({
    version_id: props.workflows.data[0]?.versions[0]?.id ?? "",
    name: "HR Director Escalation",
    assignee_type: "role",
    condition_field: "total_days",
    condition_operator: ">",
    condition_value: "3",
});

const delegationForm = useForm({
    delegator_user_id: "",
    delegatee_user_id: props.users[0]?.id ?? "",
    module: "",
    start_date: new Date().toISOString().slice(0, 10),
    end_date: new Date().toISOString().slice(0, 10),
});

const fieldForm = useForm({
    target_entity_type: "employment",
    field_key: "",
    label: "",
    data_type: "text",
    is_required: false,
    options_csv: "",
});

const submitStep = (): void => {
    if (!stepForm.version_id) return;
    stepForm.post(
        `/administration/workflows/versions/${stepForm.version_id}/steps`,
        {
            onSuccess: () => stepForm.reset("name", "condition_value"),
        },
    );
};
</script>

<template>
    <AppLayout>
        <div class="space-y-5">
            <div>
                <h1 class="text-2xl font-bold tracking-tight text-slate-900">
                    Dynamic Workflows, Delegations & Custom Fields
                </h1>
                <p class="text-sm text-slate-500">
                    Select a configuration module below to manage multi-step
                    approval workflows, delegations, and dynamic custom fields.
                </p>
            </div>

            <ModuleSectionSwitcher
                v-model="activeSection"
                title="Select Workflow / Schema Module"
                :sections="sections"
            />

            <!-- 1. MULTI-STEP WORKFLOWS -->
            <Card v-if="activeSection === 'workflows'">
                <CardHeader
                    class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-2"
                >
                    <div>
                        <CardTitle class="text-base"
                            >Multi-Step Approval Workflows ({{
                                workflows.total
                            }})</CardTitle
                        >
                        <CardDescription
                            >Page {{ workflows.current_page }} of
                            {{ workflows.last_page }}</CardDescription
                        >
                    </div>
                    <div class="relative w-64">
                        <Search
                            class="w-3.5 h-3.5 text-slate-400 absolute left-2.5 top-2"
                        />
                        <Input
                            v-model="workflowSearch"
                            placeholder="Search workflows..."
                            class="pl-8 h-8 text-xs"
                        />
                    </div>
                </CardHeader>
                <CardContent class="space-y-4 text-xs">
                    <div
                        class="grid grid-cols-1 lg:grid-cols-2 gap-4 border-b pb-4"
                    >
                        <form
                            class="space-y-2.5"
                            @submit.prevent="
                                wfForm.post('/administration/workflows', {
                                    onSuccess: () =>
                                        wfForm.reset('code', 'name'),
                                })
                            "
                        >
                            <p class="font-semibold text-slate-700">
                                1. Create New Approval Workflow
                            </p>
                            <div class="grid grid-cols-1 sm:grid-cols-2 gap-2">
                                <Input
                                    v-model="wfForm.code"
                                    placeholder="WF-LEAVE-01"
                                    required
                                />
                                <select
                                    v-model="wfForm.module"
                                    class="rounded-md border border-slate-300 px-2 py-1.5"
                                >
                                    <option value="leave">
                                        Leave Management
                                    </option>
                                    <option value="expense">
                                        Expense Claims
                                    </option>
                                    <option value="bank_change">
                                        Bank Account Change
                                    </option>
                                    <option value="salary_revision">
                                        Salary Revision
                                    </option>
                                </select>
                            </div>
                            <Input
                                v-model="wfForm.name"
                                placeholder="Workflow Name"
                                required
                            />
                            <div class="grid grid-cols-1 sm:grid-cols-2 gap-2">
                                <Input
                                    v-model="wfForm.step_name"
                                    placeholder="Initial Step Name"
                                    required
                                />
                                <select
                                    v-model="wfForm.assignee_type"
                                    class="rounded-md border border-slate-300 px-2 py-1.5"
                                >
                                    <option value="reporting_manager">
                                        Reporting Manager
                                    </option>
                                    <option value="department_manager">
                                        Department Manager
                                    </option>
                                    <option value="role">System Role</option>
                                </select>
                            </div>
                            <Button
                                type="submit"
                                size="sm"
                                :disabled="wfForm.processing"
                                >Create Workflow</Button
                            >
                        </form>

                        <form
                            v-if="workflows.data.length > 0"
                            class="space-y-2.5"
                            @submit.prevent="submitStep"
                        >
                            <p class="font-semibold text-slate-700">
                                2. Append Conditional Step
                            </p>
                            <div class="grid grid-cols-1 sm:grid-cols-2 gap-2">
                                <SearchableSelect
                                    v-model="stepForm.version_id"
                                    :options="workflowVersionOptions"
                                    placeholder="Search workflow..."
                                />
                                <Input
                                    v-model="stepForm.name"
                                    placeholder="Step Name"
                                    required
                                />
                            </div>
                            <div class="grid grid-cols-1 sm:grid-cols-3 gap-2">
                                <Input
                                    v-model="stepForm.condition_field"
                                    placeholder="Field (e.g. total_days)"
                                />
                                <select
                                    v-model="stepForm.condition_operator"
                                    class="rounded-md border border-slate-300 px-2 py-1.5"
                                >
                                    <option value=">">&gt;</option>
                                    <option value=">=">&gt;=</option>
                                    <option value="==">==</option>
                                </select>
                                <Input
                                    v-model="stepForm.condition_value"
                                    placeholder="Threshold (e.g. 3)"
                                />
                            </div>
                            <Button type="submit" size="sm" variant="secondary"
                                >Add Step</Button
                            >
                        </form>
                    </div>

                    <div class="space-y-2">
                        <div
                            v-for="wf in filteredWorkflows"
                            :key="wf.id"
                            class="p-3 rounded bg-slate-50 border space-y-1"
                        >
                            <div class="flex items-center justify-between">
                                <strong>{{ wf.name }} ({{ wf.code }})</strong>
                                <div class="flex items-center gap-2">
                                    <Badge
                                        :variant="
                                            wf.is_active
                                                ? 'default'
                                                : 'secondary'
                                        "
                                        >{{ wf.module }}</Badge
                                    >
                                    <button
                                        type="button"
                                        class="text-emerald-700 font-medium underline"
                                        @click="
                                            router.patch(
                                                `/administration/workflows/${wf.id}`,
                                                {
                                                    name: wf.name,
                                                    is_active: !wf.is_active,
                                                },
                                            )
                                        "
                                    >
                                        {{
                                            wf.is_active ? "Disable" : "Enable"
                                        }}
                                    </button>
                                    <button
                                        type="button"
                                        class="text-red-600 font-medium underline"
                                        @click="
                                            router.delete(
                                                `/administration/workflows/${wf.id}`,
                                            )
                                        "
                                    >
                                        Delete
                                    </button>
                                </div>
                            </div>
                            <div
                                v-for="st in wf.versions[0]?.steps ?? []"
                                :key="st.id"
                                class="text-slate-600 pl-2"
                            >
                                Step {{ st.step_order }}: {{ st.name }}
                                <span
                                    v-if="st.conditions[0]"
                                    class="font-mono text-[11px] text-emerald-700"
                                >
                                    [if {{ st.conditions[0].field_path }}
                                    {{ st.conditions[0].operator }}
                                    {{ st.conditions[0].comparison_value }}]
                                </span>
                            </div>
                        </div>
                    </div>

                    <div
                        v-if="workflows.last_page > 1"
                        class="flex flex-wrap gap-1 pt-2"
                    >
                        <template v-for="(lnk, i) in workflows.links" :key="i">
                            <Link
                                v-if="lnk.url"
                                :href="lnk.url"
                                class="px-2.5 py-1 rounded border"
                                :class="
                                    lnk.active
                                        ? 'bg-slate-900 text-white'
                                        : 'bg-white'
                                "
                                v-html="lnk.label"
                            />
                        </template>
                    </div>
                </CardContent>
            </Card>

            <!-- 2. APPROVAL DELEGATIONS -->
            <Card v-if="activeSection === 'delegations'">
                <CardHeader>
                    <CardTitle class="text-base"
                        >Out-of-Office Approval Delegations ({{
                            delegationRows.length
                        }})</CardTitle
                    >
                    <CardDescription
                        >Delegate approval authority temporarily with full audit
                        attribution.</CardDescription
                    >
                </CardHeader>
                <CardContent class="space-y-4 text-xs">
                    <form
                        class="grid grid-cols-1 md:grid-cols-12 gap-2 border-b pb-4 items-center"
                        @submit.prevent="
                            delegationForm.post('/administration/delegations')
                        "
                    >
                        <div class="md:col-span-4">
                            <SearchableSelect
                                v-model="delegationForm.delegatee_user_id"
                                :options="userOptions"
                                placeholder="Search delegatee user..."
                            />
                        </div>
                        <select
                            v-model="delegationForm.module"
                            class="md:col-span-2 rounded-md border border-slate-300 px-2 py-2"
                        >
                            <option value="">All Modules</option>
                            <option value="leave">Leave</option>
                            <option value="expense">Expense</option>
                        </select>
                        <Input
                            v-model="delegationForm.start_date"
                            type="date"
                            class="md:col-span-2"
                            required
                        />
                        <Input
                            v-model="delegationForm.end_date"
                            type="date"
                            class="md:col-span-2"
                            required
                        />
                        <Button type="submit" class="md:col-span-2"
                            >Activate</Button
                        >
                    </form>

                    <div class="space-y-2">
                        <div
                            v-for="d in delegationRows"
                            :key="d.id"
                            class="p-2.5 rounded bg-slate-50 border flex justify-between items-center"
                        >
                            <span
                                >{{ d.delegator_name }} →
                                <strong>{{ d.delegatee_name }}</strong> ({{
                                    d.module ?? "All"
                                }}) · {{ d.start_date }}..{{ d.end_date }}</span
                            >
                            <button
                                type="button"
                                class="text-red-600 font-medium underline"
                                @click="
                                    router.delete(
                                        `/administration/delegations/${d.id}`,
                                    )
                                "
                            >
                                Delete
                            </button>
                        </div>
                    </div>
                </CardContent>
            </Card>

            <!-- 3. DYNAMIC CUSTOM FIELDS -->
            <Card v-if="activeSection === 'custom_fields'">
                <CardHeader
                    class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-2"
                >
                    <CardTitle class="text-base"
                        >Dynamic Custom Field Builder ({{
                            customFields.length
                        }})</CardTitle
                    >
                    <div class="relative w-64">
                        <Search
                            class="w-3.5 h-3.5 text-slate-400 absolute left-2.5 top-2"
                        />
                        <Input
                            v-model="fieldSearch"
                            placeholder="Search custom fields..."
                            class="pl-8 h-8 text-xs"
                        />
                    </div>
                </CardHeader>
                <CardContent class="space-y-4 text-xs">
                    <form
                        class="grid grid-cols-1 md:grid-cols-5 gap-2 border-b pb-4"
                        @submit.prevent="
                            fieldForm.post('/administration/custom-fields', {
                                onSuccess: () =>
                                    fieldForm.reset(
                                        'field_key',
                                        'label',
                                        'options_csv',
                                    ),
                            })
                        "
                    >
                        <select
                            v-model="fieldForm.target_entity_type"
                            class="rounded-md border border-slate-300 px-2 py-2"
                        >
                            <option value="person">Person Profile</option>
                            <option value="employment">
                                Employment Record
                            </option>
                            <option value="job_position">Job Position</option>
                            <option value="expense_claim">Expense Claim</option>
                        </select>
                        <select
                            v-model="fieldForm.data_type"
                            class="rounded-md border border-slate-300 px-2 py-2"
                        >
                            <option value="text">Text</option>
                            <option value="number">Number</option>
                            <option value="date">Date</option>
                            <option value="select">Dropdown Select</option>
                        </select>
                        <Input
                            v-model="fieldForm.field_key"
                            placeholder="field_key"
                            required
                        />
                        <Input
                            v-model="fieldForm.label"
                            placeholder="Display Label"
                            required
                        />
                        <Button type="submit">Save Custom Field</Button>
                    </form>

                    <div class="space-y-1.5">
                        <div
                            v-for="cf in filteredFields"
                            :key="cf.id"
                            class="flex justify-between items-center p-2.5 bg-slate-50 rounded border"
                        >
                            <span
                                ><strong>{{ cf.label }}</strong> (<code>{{
                                    cf.field_key
                                }}</code
                                >) · {{ cf.target_entity_type }} ({{
                                    cf.data_type
                                }})</span
                            >
                            <button
                                type="button"
                                class="text-red-600 font-medium underline"
                                @click="
                                    router.delete(
                                        `/administration/custom-fields/${cf.id}`,
                                    )
                                "
                            >
                                Delete
                            </button>
                        </div>
                    </div>
                </CardContent>
            </Card>
        </div>
    </AppLayout>
</template>
