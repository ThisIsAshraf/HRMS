<script setup lang="ts">
import { computed, watch } from "vue";
import { Link, router, useForm } from "@inertiajs/vue3";
import { useDateTimeFormat } from "@/composables/useDateTimeFormat";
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

interface Paginated<T> {
    data: T[];
    current_page: number;
    last_page: number;
    per_page: number;
    total: number;
    links: Array<{ url: string | null; label: string; active: boolean }>;
}

interface DemoEmployeeRow {
    uuid: string;
    demo_ref: string;
    employee_number: string;
    employment_id: number;
    employment_uuid: string | null;
    user_id: number | null;
    full_name: string;
    email: string;
    has_login: boolean;
    is_login_active: boolean;
    signin_mode: string;
    is_manager: boolean;
    legal_entity_code: string;
    created_by_name: string;
    created_at: string;
    exists_in_db: boolean;
}

interface SandboxProps {
    policy: {
        enabled: boolean;
        emp_prefix: string;
        email_domain: string;
        default_name: string;
        default_role: "employee" | "department_manager";
        default_signin_mode: "password_sso" | "password_only" | "sso_only";
        default_create_login: boolean;
        seed_sample_data: boolean;
        default_legal_entity_id: number | null;
        default_branch_id: number | null;
        default_department_id: number | null;
        default_job_position_id: number | null;
        default_employment_type_id: number | null;
        org_prefix: string;
        next_ref_preview: string;
    };
    activeCount: number;
    demoEmployees: Paginated<DemoEmployeeRow>;
    recentLogs: Paginated<{
        id: number;
        action: string;
        auditable_type: string;
        auditable_id: number;
        new_values: string | null;
        occurred_at: string;
    }>;
    options: {
        legalEntities: Array<{ id: number; code: string; legal_name: string }>;
        branches: Array<{ id: number; legal_entity_id: number; name: string }>;
        departments: Array<{
            id: number;
            legal_entity_id: number;
            name: string;
        }>;
        jobPositions: Array<{
            id: number;
            legal_entity_id: number;
            title: string;
        }>;
        employmentTypes: Array<{ id: number; code: string; name: string }>;
    };
}

const props = defineProps<{
    demoSandbox?: SandboxProps;
    settings: Record<string, string>;
}>();

const { formatDateTime } = useDateTimeFormat();

const p = computed(() => props.demoSandbox?.policy);
const opts = computed(
    () =>
        props.demoSandbox?.options ?? {
            legalEntities: [],
            branches: [],
            departments: [],
            jobPositions: [],
            employmentTypes: [],
        },
);

const firstEntityId = computed(
    () =>
        p.value?.default_legal_entity_id ??
        opts.value.legalEntities[0]?.id ??
        "",
);

const policyForm = useForm({
    enabled: p.value?.enabled ?? true,
    emp_prefix: p.value?.emp_prefix ?? "DEMO",
    email_domain: p.value?.email_domain ?? "noorstaffing.com",
    default_name: p.value?.default_name ?? "Demo Employee",
    default_role: p.value?.default_role ?? "employee",
    default_signin_mode: p.value?.default_signin_mode ?? "password_sso",
    default_create_login: p.value?.default_create_login ?? true,
    seed_sample_data: p.value?.seed_sample_data ?? true,
    default_legal_entity_id: p.value?.default_legal_entity_id ?? "",
    default_branch_id: p.value?.default_branch_id ?? "",
    default_department_id: p.value?.default_department_id ?? "",
    default_job_position_id: p.value?.default_job_position_id ?? "",
    default_employment_type_id: p.value?.default_employment_type_id ?? "",
});

const createForm = useForm({
    full_name: p.value?.default_name ?? "Demo Employee",
    email: "",
    password: "",
    role_code: p.value?.default_role ?? "employee",
    signin_mode: p.value?.default_signin_mode ?? "password_sso",
    create_login: p.value?.default_create_login ?? true,
    seed_sample_data: p.value?.seed_sample_data ?? true,
    legal_entity_id: firstEntityId.value,
    branch_id: p.value?.default_branch_id ?? "",
    department_id: p.value?.default_department_id ?? "",
    job_position_id: p.value?.default_job_position_id ?? "",
    employment_type_id:
        p.value?.default_employment_type_id ??
        opts.value.employmentTypes[0]?.id ??
        "",
});

watch(
    () => props.demoSandbox?.policy,
    (next) => {
        if (!next) return;
        policyForm.enabled = next.enabled;
        policyForm.emp_prefix = next.emp_prefix;
        policyForm.email_domain = next.email_domain;
        policyForm.default_name = next.default_name;
        policyForm.default_role = next.default_role;
        policyForm.default_signin_mode = next.default_signin_mode;
        policyForm.default_create_login = next.default_create_login;
        policyForm.seed_sample_data = next.seed_sample_data;
        policyForm.default_legal_entity_id =
            next.default_legal_entity_id ?? "";
        policyForm.default_branch_id = next.default_branch_id ?? "";
        policyForm.default_department_id = next.default_department_id ?? "";
        policyForm.default_job_position_id = next.default_job_position_id ?? "";
        policyForm.default_employment_type_id =
            next.default_employment_type_id ?? "";
    },
);

const filteredBranches = (entityId: number | string) => {
    const id = Number(entityId || 0);
    const list = id
        ? opts.value.branches.filter((b) => b.legal_entity_id === id)
        : opts.value.branches;
    return list.length > 0 ? list : opts.value.branches;
};

const filteredDepartments = (entityId: number | string) => {
    const id = Number(entityId || 0);
    const list = id
        ? opts.value.departments.filter((d) => d.legal_entity_id === id)
        : opts.value.departments;
    return list.length > 0 ? list : opts.value.departments;
};

const filteredPositions = (entityId: number | string) => {
    const id = Number(entityId || 0);
    const list = id
        ? opts.value.jobPositions.filter((jp) => jp.legal_entity_id === id)
        : opts.value.jobPositions;
    return list.length > 0 ? list : opts.value.jobPositions;
};

const savePolicy = (): void => {
    policyForm.post("/administration/settings/demo-sandbox/policy", {
        preserveScroll: true,
    });
};

const createDemo = (): void => {
    createForm.post("/administration/settings/demo-sandbox/employees", {
        preserveScroll: true,
        onSuccess: () => {
            createForm.reset("email", "password");
        },
    });
};

const destroyOne = (row: DemoEmployeeRow): void => {
    if (
        !confirm(
            `Permanently destroy demo employee ${row.full_name} (${row.demo_ref}) and all associated profile/login/uploaded files? Real employees are unaffected.`,
        )
    ) {
        return;
    }
    router.delete(`/administration/settings/demo-sandbox/employees/${row.uuid}`, {
        preserveScroll: true,
    });
};

const destroyAll = (): void => {
    const count = props.demoSandbox?.activeCount ?? 0;
    if (count === 0) return;
    if (
        !confirm(
            `Permanently destroy ALL ${count} tracked demo employee(s) and their uploaded files? Real employees and admins are never touched.`,
        )
    ) {
        return;
    }
    router.post(
        "/administration/settings/demo-sandbox/destroy-all",
        {},
        { preserveScroll: true },
    );
};

const formatMode = (mode: string): string => {
    if (mode === "sso_only") return "SSO Only";
    if (mode === "password_only") return "Password Only";
    return "Password + SSO";
};
</script>

<template>
    <div class="space-y-5 min-w-0">
        <!-- Safety Banner -->
        <div
            class="rounded-lg border p-3.5 text-xs flex flex-col sm:flex-row sm:items-center justify-between gap-3"
            :class="
                (demoSandbox?.activeCount ?? 0) > 0
                    ? 'bg-amber-50 border-amber-300 text-amber-900'
                    : 'bg-slate-50 border-slate-200 text-slate-700'
            "
        >
            <div class="space-y-0.5 min-w-0">
                <p class="font-semibold">
                    Sandbox Status:
                    <span v-if="p?.enabled" class="text-emerald-700"
                        >Enabled</span
                    >
                    <span v-else class="text-slate-600">Disabled</span>
                    · Next ID:
                    <span class="font-mono">{{
                        p?.next_ref_preview ?? "NSG-DEMO-0001"
                    }}</span>
                    · Active Demo(s):
                    <span class="font-mono font-bold">{{
                        demoSandbox?.activeCount ?? 0
                    }}</span>
                </p>
                <p class="text-[11px] opacity-90">
                    Registry-locked cleanup: Destroy actions can only wipe demo
                    employees created here. Protected admin accounts, real
                    employees, and immutable audit logs are never deleted.
                    Disable after demos to prevent accidental headcount impact.
                </p>
            </div>
            <Button
                v-if="(demoSandbox?.activeCount ?? 0) > 0"
                type="button"
                size="sm"
                variant="destructive"
                class="w-full sm:w-auto shrink-0"
                @click="destroyAll"
            >
                Destroy All ({{ demoSandbox?.activeCount }})
            </Button>
        </div>

        <!-- 1. Create Demo Employee Card -->
        <Card class="min-w-0 overflow-hidden">
            <CardHeader class="pb-3">
                <CardTitle class="text-base">
                    Create Demo / Test Employee
                </CardTitle>
                <CardDescription class="text-xs">
                    Spins up a tracked sandbox employee using your Admin org
                    prefix ({{ p?.org_prefix ?? "NSG" }}) for management demos.
                    Destroy it anytime from the list below.
                </CardDescription>
            </CardHeader>
            <CardContent class="text-xs">
                <form
                    class="space-y-3"
                    autocomplete="off"
                    @submit.prevent="createDemo"
                >
                    <div
                        class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-3"
                    >
                        <div class="min-w-0">
                            <Label>Full Name</Label>
                            <Input
                                v-model="createForm.full_name"
                                placeholder="Demo Employee"
                                class="mt-1"
                                autocomplete="off"
                            />
                        </div>
                        <div class="min-w-0">
                            <Label>Login / Work Email (Optional)</Label>
                            <Input
                                v-model="createForm.email"
                                type="email"
                                :placeholder="`Auto: ${(p?.emp_prefix ?? 'DEMO').toLowerCase()}xxxx@${p?.email_domain ?? 'noorstaffing.com'}`"
                                class="mt-1"
                                autocomplete="new-password"
                            />
                        </div>
                        <div class="min-w-0">
                            <Label>Temporary Password (Optional)</Label>
                            <Input
                                v-model="createForm.password"
                                type="password"
                                placeholder="Leave blank for system default"
                                class="mt-1"
                                autocomplete="new-password"
                            />
                        </div>
                        <div class="min-w-0">
                            <Label>Portal Role</Label>
                            <select
                                v-model="createForm.role_code"
                                class="mt-1 w-full rounded-md border border-slate-300 px-2.5 py-2 bg-white"
                            >
                                <option value="employee">
                                    Employee (ESS Portal)
                                </option>
                                <option value="department_manager">
                                    Department Manager (Manager + ESS)
                                </option>
                            </select>
                        </div>
                        <div class="min-w-0">
                            <Label>Sign-In Mode</Label>
                            <select
                                v-model="createForm.signin_mode"
                                class="mt-1 w-full rounded-md border border-slate-300 px-2.5 py-2 bg-white"
                            >
                                <option value="password_sso">
                                    Password + SSO
                                </option>
                                <option value="sso_only">
                                    Google / Microsoft SSO Only
                                </option>
                                <option value="password_only">
                                    Password Only
                                </option>
                            </select>
                        </div>
                        <div class="min-w-0">
                            <Label>Legal Entity *</Label>
                            <select
                                v-model="createForm.legal_entity_id"
                                class="mt-1 w-full rounded-md border border-slate-300 px-2.5 py-2 bg-white"
                                required
                            >
                                <option
                                    v-for="le in opts.legalEntities"
                                    :key="le.id"
                                    :value="le.id"
                                >
                                    {{ le.code }} - {{ le.legal_name }}
                                </option>
                            </select>
                        </div>
                        <div class="min-w-0">
                            <Label>Branch</Label>
                            <select
                                v-model="createForm.branch_id"
                                class="mt-1 w-full rounded-md border border-slate-300 px-2.5 py-2 bg-white"
                            >
                                <option value="">Auto (First in Entity)</option>
                                <option
                                    v-for="b in filteredBranches(
                                        createForm.legal_entity_id,
                                    )"
                                    :key="b.id"
                                    :value="b.id"
                                >
                                    {{ b.name }}
                                </option>
                            </select>
                        </div>
                        <div class="min-w-0">
                            <Label>Department</Label>
                            <select
                                v-model="createForm.department_id"
                                class="mt-1 w-full rounded-md border border-slate-300 px-2.5 py-2 bg-white"
                            >
                                <option value="">Auto (First in Entity)</option>
                                <option
                                    v-for="d in filteredDepartments(
                                        createForm.legal_entity_id,
                                    )"
                                    :key="d.id"
                                    :value="d.id"
                                >
                                    {{ d.name }}
                                </option>
                            </select>
                        </div>
                        <div class="min-w-0">
                            <Label>Job Position</Label>
                            <select
                                v-model="createForm.job_position_id"
                                class="mt-1 w-full rounded-md border border-slate-300 px-2.5 py-2 bg-white"
                            >
                                <option value="">Auto (First in Entity)</option>
                                <option
                                    v-for="jp in filteredPositions(
                                        createForm.legal_entity_id,
                                    )"
                                    :key="jp.id"
                                    :value="jp.id"
                                >
                                    {{ jp.title }}
                                </option>
                            </select>
                        </div>
                    </div>

                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-2.5 pt-1">
                        <label
                            class="flex items-start gap-2 rounded-lg border p-2.5 bg-slate-50 cursor-pointer"
                        >
                            <input
                                v-model="createForm.create_login"
                                type="checkbox"
                                class="mt-0.5"
                            />
                            <span>
                                <strong class="block text-slate-900"
                                    >Create Login Account</strong
                                >
                                <span class="text-slate-500"
                                    >Provisions a sign-in account immediately
                                    for testing ESS/Manager portals.</span
                                >
                            </span>
                        </label>
                        <label
                            class="flex items-start gap-2 rounded-lg border p-2.5 bg-slate-50 cursor-pointer"
                        >
                            <input
                                v-model="createForm.seed_sample_data"
                                type="checkbox"
                                class="mt-0.5"
                            />
                            <span>
                                <strong class="block text-slate-900"
                                    >Pre-fill Sample Profile Data</strong
                                >
                                <span class="text-slate-500"
                                    >Adds phone, address, bank account,
                                    emergency contact &amp; reference using
                                    existing master records.</span
                                >
                            </span>
                        </label>
                    </div>

                    <Button
                        type="submit"
                        class="w-full sm:w-auto"
                        :disabled="createForm.processing || !p?.enabled"
                    >
                        Create Demo Employee ({{
                            p?.next_ref_preview ?? "NSG-DEMO"
                        }})
                    </Button>
                </form>
            </CardContent>
        </Card>

        <!-- 2. Active Tracked Demo Employees (Paginated) -->
        <Card class="min-w-0 overflow-hidden">
            <CardHeader class="pb-3">
                <CardTitle class="text-base">
                    Active Sandbox Demo Employees ({{
                        demoSandbox?.demoEmployees.total ?? 0
                    }})
                </CardTitle>
                <CardDescription class="text-xs">
                    Only employees listed here are eligible for one-click
                    permanent destruction.
                </CardDescription>
            </CardHeader>
            <CardContent class="space-y-3 text-xs">
                <div
                    v-if="
                        !demoSandbox ||
                        demoSandbox.demoEmployees.data.length === 0
                    "
                    class="p-5 text-center rounded-lg border bg-slate-50 text-slate-500"
                >
                    No active demo employees right now.
                </div>

                <div v-else class="overflow-x-auto rounded-lg border">
                    <table class="w-full text-left border-collapse min-w-[680px]">
                        <thead>
                            <tr class="bg-slate-50 border-b text-slate-600">
                                <th class="px-3 py-2 font-semibold">
                                    ID / Ref
                                </th>
                                <th class="px-3 py-2 font-semibold">
                                    Name &amp; Email
                                </th>
                                <th class="px-3 py-2 font-semibold">
                                    Role &amp; Entity
                                </th>
                                <th class="px-3 py-2 font-semibold">
                                    Login Mode
                                </th>
                                <th class="px-3 py-2 font-semibold">Created</th>
                                <th
                                    class="px-3 py-2 font-semibold text-right"
                                >
                                    Actions
                                </th>
                            </tr>
                        </thead>
                        <tbody class="divide-y">
                            <tr
                                v-for="row in demoSandbox.demoEmployees.data"
                                :key="row.uuid"
                                class="hover:bg-slate-50/70"
                            >
                                <td class="px-3 py-2.5 font-mono font-semibold">
                                    {{ row.demo_ref }}
                                </td>
                                <td class="px-3 py-2.5">
                                    <p class="font-semibold text-slate-900">
                                        {{ row.full_name }}
                                    </p>
                                    <p class="text-slate-500 break-all">
                                        {{ row.email }}
                                    </p>
                                </td>
                                <td class="px-3 py-2.5">
                                    <Badge variant="secondary">
                                        {{
                                            row.is_manager
                                                ? "Manager"
                                                : "Employee"
                                        }}
                                        · {{ row.legal_entity_code }}
                                    </Badge>
                                </td>
                                <td class="px-3 py-2.5">
                                    <Badge
                                        v-if="row.has_login"
                                        variant="outline"
                                    >
                                        {{ formatMode(row.signin_mode) }}
                                    </Badge>
                                    <span v-else class="text-slate-400"
                                        >No Login</span
                                    >
                                </td>
                                <td class="px-3 py-2.5 text-slate-500">
                                    {{
                                        row.created_at
                                            ? formatDateTime(row.created_at)
                                            : "—"
                                    }}
                                </td>
                                <td class="px-3 py-2.5 text-right">
                                    <div
                                        class="inline-flex items-center gap-1.5"
                                    >
                                        <Link
                                            v-if="row.employment_uuid"
                                            :href="`/employees/${row.employment_uuid}`"
                                        >
                                            <Button
                                                size="sm"
                                                variant="outline"
                                                class="h-7 px-2 text-[11px]"
                                                >View</Button
                                            >
                                        </Link>
                                        <Button
                                            size="sm"
                                            variant="destructive"
                                            class="h-7 px-2 text-[11px]"
                                            @click="destroyOne(row)"
                                        >
                                            Destroy
                                        </Button>
                                    </div>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>

                <div
                    v-if="
                        demoSandbox && demoSandbox.demoEmployees.last_page > 1
                    "
                    class="flex flex-wrap items-center justify-between gap-2 pt-1"
                >
                    <span class="text-slate-500">
                        Page {{ demoSandbox.demoEmployees.current_page }} of
                        {{ demoSandbox.demoEmployees.last_page }}
                    </span>
                    <div class="flex flex-wrap gap-1">
                        <template
                            v-for="(lnk, i) in demoSandbox.demoEmployees.links"
                            :key="i"
                        >
                            <Link
                                v-if="lnk.url"
                                :href="lnk.url"
                                class="px-2.5 py-1 rounded border"
                                :class="
                                    lnk.active
                                        ? 'bg-slate-900 text-white'
                                        : 'bg-white text-slate-700 hover:bg-slate-100'
                                "
                                v-html="lnk.label"
                            />
                        </template>
                    </div>
                </div>
            </CardContent>
        </Card>

        <!-- 3. Admin-Managed Sandbox Policy & Defaults -->
        <Card class="min-w-0 overflow-hidden">
            <CardHeader class="pb-3">
                <CardTitle class="text-base">
                    Sandbox Policy &amp; Prefix Settings
                </CardTitle>
                <CardDescription class="text-xs">
                    Manage default values and the document prefix segment paired
                    with your global Org Prefix ({{ p?.org_prefix ?? "NSG" }}).
                </CardDescription>
            </CardHeader>
            <CardContent class="text-xs">
                <form class="space-y-3" @submit.prevent="savePolicy">
                    <label
                        class="flex items-start gap-2 rounded-lg border p-2.5 bg-slate-50 cursor-pointer"
                    >
                        <input
                            v-model="policyForm.enabled"
                            type="checkbox"
                            class="mt-0.5"
                        />
                        <span>
                            <strong class="block text-slate-900"
                                >Enable Demo Employee Sandbox</strong
                            >
                            <span class="text-slate-500"
                                >Uncheck after demos to block creating new demo
                                employees (existing demos can still be
                                destroyed).</span
                            >
                        </span>
                    </label>

                    <div
                        class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-3"
                    >
                        <div class="min-w-0">
                            <Label>Demo ID Prefix Segment *</Label>
                            <Input
                                v-model="policyForm.emp_prefix"
                                placeholder="DEMO"
                                maxlength="10"
                                class="mt-1 font-mono uppercase"
                                required
                            />
                            <p class="text-[11px] text-slate-500 mt-0.5">
                                Format: {{ p?.org_prefix ?? "NSG" }}-{{
                                    (policyForm.emp_prefix || "DEMO").toUpperCase()
                                }}-YEAR-0001
                            </p>
                        </div>
                        <div class="min-w-0">
                            <Label>Default Email Domain *</Label>
                            <Input
                                v-model="policyForm.email_domain"
                                placeholder="noorstaffing.com"
                                class="mt-1"
                                required
                            />
                        </div>
                        <div class="min-w-0">
                            <Label>Default Display Name *</Label>
                            <Input
                                v-model="policyForm.default_name"
                                placeholder="Demo Employee"
                                class="mt-1"
                                required
                            />
                        </div>
                        <div class="min-w-0">
                            <Label>Default Portal Role</Label>
                            <select
                                v-model="policyForm.default_role"
                                class="mt-1 w-full rounded-md border border-slate-300 px-2.5 py-2 bg-white"
                            >
                                <option value="employee">Employee (ESS)</option>
                                <option value="department_manager">
                                    Department Manager
                                </option>
                            </select>
                        </div>
                        <div class="min-w-0">
                            <Label>Default Sign-In Mode</Label>
                            <select
                                v-model="policyForm.default_signin_mode"
                                class="mt-1 w-full rounded-md border border-slate-300 px-2.5 py-2 bg-white"
                            >
                                <option value="password_sso">
                                    Password + SSO
                                </option>
                                <option value="sso_only">SSO Only</option>
                                <option value="password_only">
                                    Password Only
                                </option>
                            </select>
                        </div>
                        <div class="min-w-0">
                            <Label>Default Employment Type</Label>
                            <select
                                v-model="policyForm.default_employment_type_id"
                                class="mt-1 w-full rounded-md border border-slate-300 px-2.5 py-2 bg-white"
                            >
                                <option value="">Auto (Full Time)</option>
                                <option
                                    v-for="et in opts.employmentTypes"
                                    :key="et.id"
                                    :value="et.id"
                                >
                                    {{ et.name }}
                                </option>
                            </select>
                        </div>
                    </div>

                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-2.5">
                        <label
                            class="flex items-center gap-2 rounded-lg border p-2.5 bg-slate-50 cursor-pointer"
                        >
                            <input
                                v-model="policyForm.default_create_login"
                                type="checkbox"
                            />
                            <span
                                >Default: Create Login Account automatically</span
                            >
                        </label>
                        <label
                            class="flex items-center gap-2 rounded-lg border p-2.5 bg-slate-50 cursor-pointer"
                        >
                            <input
                                v-model="policyForm.seed_sample_data"
                                type="checkbox"
                            />
                            <span>Default: Pre-fill Sample Profile Data</span>
                        </label>
                    </div>

                    <Button
                        type="submit"
                        size="sm"
                        class="w-full sm:w-auto"
                        :disabled="policyForm.processing"
                    >
                        Save Sandbox Settings
                    </Button>
                </form>
            </CardContent>
        </Card>

        <!-- 4. Paginated Sandbox Audit Log -->
        <Card class="min-w-0 overflow-hidden">
            <CardHeader class="pb-3">
                <CardTitle class="text-base">
                    Sandbox Activity Audit Log ({{
                        demoSandbox?.recentLogs.total ?? 0
                    }})
                </CardTitle>
                <CardDescription class="text-xs">
                    Immutable history of demo creation, destruction, and policy
                    changes.
                </CardDescription>
            </CardHeader>
            <CardContent class="space-y-3 text-xs">
                <div
                    v-if="
                        !demoSandbox || demoSandbox.recentLogs.data.length === 0
                    "
                    class="p-4 text-center rounded-lg border bg-slate-50 text-slate-500"
                >
                    No sandbox activity recorded yet.
                </div>
                <div v-else class="overflow-x-auto rounded-lg border">
                    <table class="w-full text-left border-collapse min-w-[540px]">
                        <thead>
                            <tr class="bg-slate-50 border-b text-slate-600">
                                <th class="px-3 py-2 font-semibold">Action</th>
                                <th class="px-3 py-2 font-semibold">Details</th>
                                <th class="px-3 py-2 font-semibold">Time</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y">
                            <tr
                                v-for="log in demoSandbox.recentLogs.data"
                                :key="log.id"
                            >
                                <td class="px-3 py-2 font-mono font-semibold">
                                    {{ log.action }}
                                </td>
                                <td
                                    class="px-3 py-2 text-slate-600 break-all font-mono text-[11px]"
                                >
                                    {{ log.new_values || "—" }}
                                </td>
                                <td
                                    class="px-3 py-2 text-slate-500 whitespace-nowrap"
                                >
                                    {{
                                        log.occurred_at
                                            ? formatDateTime(log.occurred_at)
                                            : "—"
                                    }}
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
                <div
                    v-if="demoSandbox && demoSandbox.recentLogs.last_page > 1"
                    class="flex flex-wrap items-center justify-between gap-2 pt-1"
                >
                    <span class="text-slate-500">
                        Page {{ demoSandbox.recentLogs.current_page }} of
                        {{ demoSandbox.recentLogs.last_page }}
                    </span>
                    <div class="flex flex-wrap gap-1">
                        <template
                            v-for="(lnk, i) in demoSandbox.recentLogs.links"
                            :key="i"
                        >
                            <Link
                                v-if="lnk.url"
                                :href="lnk.url"
                                class="px-2.5 py-1 rounded border"
                                :class="
                                    lnk.active
                                        ? 'bg-slate-900 text-white'
                                        : 'bg-white text-slate-700 hover:bg-slate-100'
                                "
                                v-html="lnk.label"
                            />
                        </template>
                    </div>
                </div>
            </CardContent>
        </Card>
    </div>
</template>
