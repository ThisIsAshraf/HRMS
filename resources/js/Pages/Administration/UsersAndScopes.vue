<script setup lang="ts">
import { computed, ref, watch } from "vue";
import { router, useForm } from "@inertiajs/vue3";
import AppLayout from "@/Layouts/AppLayout.vue";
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
import { Badge } from "@/components/ui/badge";

const props = defineProps<{
    users: Array<{
        id: number;
        person_id?: number | null;
        employee_number?: string | null;
        name: string;
        email: string;
        timezone: string;
        is_active: boolean;
        signin_mode?: string;
        roles?: Array<{ id: number; code: string; name: string }>;
        scopes: Array<{
            id: number;
            role_id?: number | null;
            role_name?: string | null;
            scope_type: string;
            scope_id?: number | null;
            legal_entity_code: string | null;
        }>;
    }>;
    paginatedUsers?: {
        total?: number;
        current_page?: number;
        last_page?: number;
        prev_page_url?: string | null;
        next_page_url?: string | null;
    };
    roles: Array<{
        id: number;
        code: string;
        name: string;
        description?: string;
        is_system?: boolean;
        permission_ids?: number[];
    }>;
    permissions?: Array<{
        id: number;
        code: string;
        module: string;
        name: string;
        description?: string;
    }>;
    employees?: Array<{
        employment_id: number;
        person_id: number;
        employee_number: string;
        first_name: string;
        last_name: string | null;
        work_email: string | null;
        legal_entity_id: number;
        legal_entity_code: string;
        work_timezone: string | null;
    }>;
    legalEntities: Array<{
        id: number;
        code: string;
        legal_name: string;
        timezone: string;
    }>;
}>();

const form = useForm({
    person_id: "" as number | string,
    name: "",
    email: "",
    password: "",
    timezone: "Asia/Dhaka",
    role_id: props.roles[0]?.id ?? 1,
    scope_type: "global",
    scope_id: props.legalEntities[0]?.id ?? "",
    signin_mode: "password_sso",
    include_children: true,
});

const onSelectEmployee = (): void => {
    if (!form.person_id) return;
    const emp = (props.employees ?? []).find(
        (e) => Number(e.person_id) === Number(form.person_id),
    );
    if (!emp) return;
    form.name = `${emp.first_name} ${emp.last_name ?? ""}`.trim();
    if (emp.work_email) {
        form.email = emp.work_email;
    }
    if (emp.work_timezone) {
        form.timezone = emp.work_timezone;
    }
    if (emp.legal_entity_id) {
        form.scope_type = "legal_entity";
        form.scope_id = emp.legal_entity_id;
    }
    const essRole = props.roles.find((r) => r.code === "employee");
    if (essRole) {
        form.role_id = essRole.id;
    }
};

// Inline Access & Password modals/panels per user
const editingAccessUserId = ref<number | null>(null);
const accessRoleId = ref<number>(props.roles[0]?.id ?? 1);
const accessScopeType = ref<string>("global");
const accessScopeId = ref<number | string>(props.legalEntities[0]?.id ?? "");
const accessSigninMode = ref<string>("password_sso");
const accessTimezone = ref<string>("UTC");

const openAccessEditor = (u: (typeof props.users)[number]): void => {
    editingPasswordUserId.value = null;
    editingAccessUserId.value = u.id;
    accessRoleId.value =
        u.scopes[0]?.role_id ?? u.roles?.[0]?.id ?? props.roles[0]?.id ?? 1;
    accessScopeType.value =
        u.scopes[0]?.scope_type === "legal_entity" ? "legal_entity" : "global";
    accessScopeId.value =
        u.scopes[0]?.scope_id ?? props.legalEntities[0]?.id ?? "";
    accessSigninMode.value = u.signin_mode ?? "password_sso";
    accessTimezone.value = u.timezone || "UTC";
};

const saveAccessEditor = (userId: number): void => {
    router.patch(
        `/administration/users/${userId}/access`,
        {
            role_id: accessRoleId.value,
            scope_type: accessScopeType.value,
            scope_id:
                accessScopeType.value === "legal_entity"
                    ? accessScopeId.value
                    : null,
            signin_mode: accessSigninMode.value,
            timezone: accessTimezone.value,
        },
        {
            onSuccess: () => {
                editingAccessUserId.value = null;
            },
        },
    );
};

const editingPasswordUserId = ref<number | null>(null);
const newPasswordValue = ref<string>("");

const saveNewPassword = (userId: number): void => {
    if (newPasswordValue.value.length < 6) return;
    router.patch(
        `/administration/users/${userId}/password`,
        {
            new_password: newPasswordValue.value,
        },
        {
            onSuccess: () => {
                editingPasswordUserId.value = null;
                newPasswordValue.value = "";
            },
        },
    );
};

const formatScopeBadge = (
    u: (typeof props.users)[number],
    s: (typeof props.users)[number]["scopes"][number],
): string => {
    const roleLabel = s.role_name || u.roles?.[0]?.name || "Employee";
    const scopeLabel =
        s.scope_type === "global"
            ? "Global"
            : s.legal_entity_code || s.scope_type;
    return `${roleLabel} · ${scopeLabel}`;
};

// Role Permission Matrix (RBAC)
const showNewRoleForm = ref(false);
const newRoleForm = useForm({ name: "", description: "" });

const activeRoleId = ref<number>(props.roles[0]?.id ?? 1);
const activeRole = computed(
    () =>
        props.roles.find((r) => r.id === activeRoleId.value) ?? props.roles[0],
);

const selectedPermIds = ref<number[]>([
    ...(activeRole.value?.permission_ids ?? []),
]);
watch(activeRole, (role) => {
    selectedPermIds.value = [...(role?.permission_ids ?? [])];
});

const togglePerm = (permId: number): void => {
    if (selectedPermIds.value.includes(permId)) {
        selectedPermIds.value = selectedPermIds.value.filter(
            (id) => id !== permId,
        );
    } else {
        selectedPermIds.value.push(permId);
    }
};

const saveRolePermissions = (): void => {
    if (!activeRole.value) return;
    router.post(`/administration/roles/${activeRole.value.id}/permissions`, {
        permission_ids: selectedPermIds.value,
    });
};
</script>

<template>
    <AppLayout>
        <div class="space-y-6">
            <div>
                <h1 class="text-2xl font-bold tracking-tight text-slate-900">
                    User & Access Management
                </h1>
                <p class="text-sm text-slate-500">
                    Provision Administrators, Managers, and Employee ESS logins,
                    link employee profiles, and manage granular RBAC role
                    permissions.
                </p>
            </div>

            <!-- TOP ROW: Create User Account (Left 1/3) + System Operators & Administrators (Right 2/3) -->
            <div class="grid grid-cols-1 lg:grid-cols-3 gap-6">
                <Card>
                    <CardHeader>
                        <CardTitle class="text-base"
                            >Create User Account</CardTitle
                        >
                        <CardDescription
                            >Link an existing employee/manager profile or create
                            a standalone operator login.</CardDescription
                        >
                    </CardHeader>
                    <CardContent>
                        <form
                            class="space-y-3 text-xs"
                            @submit.prevent="
                                form.post('/administration/users', {
                                    onSuccess: () =>
                                        form.reset(
                                            'person_id',
                                            'name',
                                            'email',
                                            'password',
                                        ),
                                })
                            "
                        >
                            <div>
                                <Label
                                    >Link Employee / Manager Profile
                                    (Optional)</Label
                                >
                                <select
                                    v-model="form.person_id"
                                    class="mt-1 w-full rounded-md border border-slate-300 px-3 py-2 text-xs"
                                    @change="onSelectEmployee"
                                >
                                    <option value="">
                                        -- Standalone / Admin User (No Employee
                                        Link) --
                                    </option>
                                    <option
                                        v-for="emp in employees ?? []"
                                        :key="emp.employment_id"
                                        :value="emp.person_id"
                                    >
                                        {{ emp.employee_number }} —
                                        {{ emp.first_name }}
                                        {{ emp.last_name ?? "" }} ({{
                                            emp.legal_entity_code
                                        }})
                                    </option>
                                </select>
                            </div>
                            <div>
                                <Label>Full Name *</Label>
                                <Input
                                    v-model="form.name"
                                    placeholder="e.g. Alex Johnson"
                                    class="mt-1"
                                    required
                                />
                            </div>
                            <div>
                                <Label>Email Address (Login ID) *</Label>
                                <Input
                                    v-model="form.email"
                                    type="email"
                                    autocomplete="off"
                                    placeholder="operator@noorstaffing.com"
                                    class="mt-1"
                                    required
                                />
                            </div>
                            <div>
                                <Label>Allowed Sign-In Method</Label>
                                <select
                                    v-model="form.signin_mode"
                                    class="mt-1 w-full rounded-md border border-slate-300 px-3 py-2 text-xs"
                                >
                                    <option value="password_sso">
                                        Password + Google / Microsoft SSO
                                    </option>
                                    <option value="password_only">
                                        Password Only
                                    </option>
                                    <option value="sso_only">
                                        Google / Microsoft SSO Only
                                    </option>
                                </select>
                            </div>
                            <div>
                                <Label>Password *</Label>
                                <Input
                                    v-model="form.password"
                                    type="password"
                                    autocomplete="new-password"
                                    class="mt-1"
                                    required
                                />
                            </div>
                            <div>
                                <Label>Role Permission *</Label>
                                <select
                                    v-model="form.role_id"
                                    class="mt-1 w-full rounded-md border border-slate-300 px-3 py-2 text-xs"
                                >
                                    <option
                                        v-for="r in roles"
                                        :key="r.id"
                                        :value="r.id"
                                    >
                                        {{ r.name }}
                                    </option>
                                </select>
                            </div>
                            <div class="grid grid-cols-2 gap-2">
                                <div>
                                    <Label>Access Scope</Label>
                                    <select
                                        v-model="form.scope_type"
                                        class="mt-1 w-full rounded-md border border-slate-300 px-2 py-2 text-xs"
                                    >
                                        <option value="global">
                                            Global Scope
                                        </option>
                                        <option value="legal_entity">
                                            Country Entity
                                        </option>
                                    </select>
                                </div>
                                <div>
                                    <Label>Timezone</Label>
                                    <Input
                                        v-model="form.timezone"
                                        placeholder="Asia/Dhaka"
                                        class="mt-1"
                                        required
                                    />
                                </div>
                            </div>
                            <div v-if="form.scope_type === 'legal_entity'">
                                <Label>Authorized Legal Entity</Label>
                                <select
                                    v-model="form.scope_id"
                                    class="mt-1 w-full rounded-md border border-slate-300 px-3 py-2 text-xs"
                                >
                                    <option
                                        v-for="le in legalEntities"
                                        :key="le.id"
                                        :value="le.id"
                                    >
                                        {{ le.code }} - {{ le.legal_name }}
                                    </option>
                                </select>
                            </div>
                            <Button
                                type="submit"
                                class="w-full"
                                :disabled="form.processing"
                                >Create & Enable Account</Button
                            >
                        </form>
                    </CardContent>
                </Card>

                <Card class="lg:col-span-2">
                    <CardHeader
                        class="flex flex-row items-center justify-between"
                    >
                        <CardTitle class="text-base"
                            >System Operators, Managers & ESS Logins</CardTitle
                        >
                        <Badge variant="secondary"
                            >{{
                                paginatedUsers?.total ?? users.length
                            }}
                            Account(s)</Badge
                        >
                    </CardHeader>
                    <CardContent class="overflow-x-auto space-y-3">
                        <table class="w-full text-left text-xs">
                            <thead class="border-b bg-slate-50 text-slate-500">
                                <tr>
                                    <th class="p-2.5">Name & Email</th>
                                    <th class="p-2.5">Role & Scope</th>
                                    <th class="p-2.5">Sign-In Access</th>
                                    <th class="p-2.5">Status</th>
                                    <th class="p-2.5 text-right">Actions</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y">
                                <template v-for="u in users" :key="u.id">
                                    <tr>
                                        <td class="p-2.5">
                                            <p class="font-bold text-slate-900">
                                                {{ u.name }}
                                                <Badge
                                                    v-if="u.employee_number"
                                                    variant="outline"
                                                    class="ml-1 font-mono text-[10px]"
                                                    >{{
                                                        u.employee_number
                                                    }}</Badge
                                                >
                                            </p>
                                            <p class="text-slate-500">
                                                {{ u.email }}
                                            </p>
                                        </td>
                                        <td class="p-2.5">
                                            <div class="flex flex-wrap gap-1">
                                                <template
                                                    v-if="
                                                        u.scopes &&
                                                        u.scopes.length > 0
                                                    "
                                                >
                                                    <Badge
                                                        v-for="s in u.scopes.filter(
                                                            (sc) =>
                                                                sc.scope_type ===
                                                                    'global' ||
                                                                !u.scopes.some(
                                                                    (g) =>
                                                                        g.scope_type ===
                                                                        'global',
                                                                ),
                                                        )"
                                                        :key="s.id"
                                                        class="bg-rose-700 text-white"
                                                    >
                                                        {{
                                                            formatScopeBadge(
                                                                u,
                                                                s,
                                                            )
                                                        }}
                                                    </Badge>
                                                </template>
                                                <template
                                                    v-else-if="
                                                        u.roles &&
                                                        u.roles.length > 0
                                                    "
                                                >
                                                    <Badge
                                                        v-for="r in u.roles"
                                                        :key="r.id"
                                                        class="bg-rose-700 text-white"
                                                    >
                                                        {{ r.name }} · Unscoped
                                                    </Badge>
                                                </template>
                                                <span
                                                    v-else
                                                    class="text-slate-400 italic"
                                                    >No Role Assigned</span
                                                >
                                            </div>
                                        </td>
                                        <td class="p-2.5">
                                            <div class="flex flex-wrap gap-1">
                                                <Badge
                                                    v-if="
                                                        (u.signin_mode ??
                                                            'password_sso') !==
                                                        'sso_only'
                                                    "
                                                    variant="outline"
                                                    >Password</Badge
                                                >
                                                <Badge
                                                    v-if="
                                                        (u.signin_mode ??
                                                            'password_sso') !==
                                                        'password_only'
                                                    "
                                                    variant="outline"
                                                    class="text-rose-700 border-rose-200"
                                                    >Google</Badge
                                                >
                                                <Badge
                                                    v-if="
                                                        (u.signin_mode ??
                                                            'password_sso') !==
                                                        'password_only'
                                                    "
                                                    variant="outline"
                                                    class="text-blue-700 border-blue-200"
                                                    >Microsoft</Badge
                                                >
                                            </div>
                                        </td>
                                        <td class="p-2.5">
                                            <Badge
                                                :class="
                                                    u.is_active
                                                        ? 'bg-emerald-600 text-white'
                                                        : 'bg-slate-400 text-white'
                                                "
                                            >
                                                {{
                                                    u.is_active
                                                        ? "Active"
                                                        : "Disabled"
                                                }}
                                            </Badge>
                                        </td>
                                        <td
                                            class="p-2.5 text-right whitespace-nowrap space-x-1.5"
                                        >
                                            <Button
                                                size="sm"
                                                variant="outline"
                                                @click="openAccessEditor(u)"
                                                >Access</Button
                                            >
                                            <Button
                                                size="sm"
                                                variant="outline"
                                                @click="
                                                    () => {
                                                        editingAccessUserId =
                                                            null;
                                                        editingPasswordUserId =
                                                            u.id;
                                                        newPasswordValue = '';
                                                    }
                                                "
                                                >Password</Button
                                            >
                                            <Button
                                                v-if="u.id !== 1"
                                                size="sm"
                                                variant="destructive"
                                                @click="
                                                    router.post(
                                                        `/administration/users/${u.id}/toggle`,
                                                    )
                                                "
                                            >
                                                {{
                                                    u.is_active
                                                        ? "Disable"
                                                        : "Enable"
                                                }}
                                            </Button>
                                        </td>
                                    </tr>

                                    <!-- Inline Access Editor Row -->
                                    <tr
                                        v-if="editingAccessUserId === u.id"
                                        class="bg-blue-50/50"
                                    >
                                        <td colspan="5" class="p-3">
                                            <div
                                                class="grid grid-cols-1 md:grid-cols-5 gap-2 items-end"
                                            >
                                                <div>
                                                    <Label class="text-[11px]"
                                                        >Role</Label
                                                    >
                                                    <select
                                                        v-model="accessRoleId"
                                                        class="mt-1 w-full rounded border bg-white px-2 py-1.5 text-xs"
                                                    >
                                                        <option
                                                            v-for="r in roles"
                                                            :key="r.id"
                                                            :value="r.id"
                                                        >
                                                            {{ r.name }}
                                                        </option>
                                                    </select>
                                                </div>
                                                <div>
                                                    <Label class="text-[11px]"
                                                        >Scope</Label
                                                    >
                                                    <select
                                                        v-model="
                                                            accessScopeType
                                                        "
                                                        class="mt-1 w-full rounded border bg-white px-2 py-1.5 text-xs"
                                                    >
                                                        <option value="global">
                                                            Global
                                                        </option>
                                                        <option
                                                            value="legal_entity"
                                                        >
                                                            Country Entity
                                                        </option>
                                                    </select>
                                                </div>
                                                <div
                                                    v-if="
                                                        accessScopeType ===
                                                        'legal_entity'
                                                    "
                                                >
                                                    <Label class="text-[11px]"
                                                        >Entity</Label
                                                    >
                                                    <select
                                                        v-model="accessScopeId"
                                                        class="mt-1 w-full rounded border bg-white px-2 py-1.5 text-xs"
                                                    >
                                                        <option
                                                            v-for="le in legalEntities"
                                                            :key="le.id"
                                                            :value="le.id"
                                                        >
                                                            {{ le.code }}
                                                        </option>
                                                    </select>
                                                </div>
                                                <div>
                                                    <Label class="text-[11px]"
                                                        >Sign-In Policy</Label
                                                    >
                                                    <select
                                                        v-model="
                                                            accessSigninMode
                                                        "
                                                        class="mt-1 w-full rounded border bg-white px-2 py-1.5 text-xs"
                                                    >
                                                        <option
                                                            value="password_sso"
                                                        >
                                                            Password + SSO
                                                        </option>
                                                        <option
                                                            value="password_only"
                                                        >
                                                            Password Only
                                                        </option>
                                                        <option
                                                            value="sso_only"
                                                        >
                                                            SSO Only
                                                        </option>
                                                    </select>
                                                </div>
                                                <div class="flex gap-1.5">
                                                    <Button
                                                        size="sm"
                                                        @click="
                                                            saveAccessEditor(
                                                                u.id,
                                                            )
                                                        "
                                                        >Save</Button
                                                    >
                                                    <Button
                                                        size="sm"
                                                        variant="ghost"
                                                        @click="
                                                            editingAccessUserId =
                                                                null
                                                        "
                                                        >Cancel</Button
                                                    >
                                                </div>
                                            </div>
                                        </td>
                                    </tr>

                                    <!-- Inline Password Reset Row -->
                                    <tr
                                        v-if="editingPasswordUserId === u.id"
                                        class="bg-amber-50/60"
                                    >
                                        <td colspan="5" class="p-3">
                                            <div
                                                class="flex flex-wrap items-center gap-2"
                                            >
                                                <span class="font-semibold"
                                                    >Reset Password for
                                                    {{ u.name }}:</span
                                                >
                                                <Input
                                                    v-model="newPasswordValue"
                                                    type="password"
                                                    placeholder="New password (min 6 chars)"
                                                    class="w-64 h-8 text-xs bg-white"
                                                />
                                                <Button
                                                    size="sm"
                                                    @click="
                                                        saveNewPassword(u.id)
                                                    "
                                                    >Update Password</Button
                                                >
                                                <Button
                                                    size="sm"
                                                    variant="ghost"
                                                    @click="
                                                        editingPasswordUserId =
                                                            null
                                                    "
                                                    >Cancel</Button
                                                >
                                            </div>
                                        </td>
                                    </tr>
                                </template>
                            </tbody>
                        </table>

                        <div
                            v-if="
                                paginatedUsers &&
                                (paginatedUsers.last_page ?? 1) > 1
                            "
                            class="flex items-center justify-between pt-2 border-t text-xs text-slate-600"
                        >
                            <span
                                >Page {{ paginatedUsers.current_page ?? 1 }} of
                                {{ paginatedUsers.last_page ?? 1 }}</span
                            >
                            <div class="flex gap-2">
                                <Button
                                    size="sm"
                                    variant="outline"
                                    :disabled="!paginatedUsers.prev_page_url"
                                    @click="
                                        paginatedUsers.prev_page_url &&
                                        router.visit(
                                            paginatedUsers.prev_page_url,
                                        )
                                    "
                                >
                                    Previous
                                </Button>
                                <Button
                                    size="sm"
                                    variant="outline"
                                    :disabled="!paginatedUsers.next_page_url"
                                    @click="
                                        paginatedUsers.next_page_url &&
                                        router.visit(
                                            paginatedUsers.next_page_url,
                                        )
                                    "
                                >
                                    Next
                                </Button>
                            </div>
                        </div>
                    </CardContent>
                </Card>
            </div>

            <!-- BOTTOM FULL-WIDTH CARD: ROLE PERMISSION MATRIX (RBAC) -->
            <Card>
                <CardHeader
                    class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-2"
                >
                    <div>
                        <CardTitle class="text-base"
                            >Role Permission Matrix (RBAC)</CardTitle
                        >
                        <CardDescription
                            >Create custom roles and configure granular module
                            permissions in
                            <code>role_permissions</code>.</CardDescription
                        >
                    </div>
                    <div class="flex items-center gap-2">
                        <Badge variant="outline"
                            >{{ roles.length }} Roles ·
                            {{ permissions?.length ?? 0 }} Permissions</Badge
                        >
                        <Button
                            size="sm"
                            @click="showNewRoleForm = !showNewRoleForm"
                            >+ Create New Role</Button
                        >
                    </div>
                </CardHeader>

                <CardContent class="space-y-4 text-xs">
                    <!-- Inline Create Custom Role Form -->
                    <form
                        v-if="showNewRoleForm"
                        class="p-3 rounded-lg border bg-slate-50 flex flex-wrap gap-2 items-end"
                        @submit.prevent="
                            newRoleForm.post('/administration/roles', {
                                onSuccess: () => {
                                    newRoleForm.reset();
                                    showNewRoleForm = false;
                                },
                            })
                        "
                    >
                        <div>
                            <Label class="text-[11px]"
                                >Custom Role Name *</Label
                            >
                            <Input
                                v-model="newRoleForm.name"
                                placeholder="e.g. Regional Payroll Auditor"
                                class="mt-1 h-8 text-xs bg-white"
                                required
                            />
                        </div>
                        <div class="flex-1 min-w-48">
                            <Label class="text-[11px]">Description</Label>
                            <Input
                                v-model="newRoleForm.description"
                                placeholder="Read-only payroll & compliance access"
                                class="mt-1 h-8 text-xs bg-white"
                            />
                        </div>
                        <Button type="submit" size="sm">Create Role</Button>
                        <Button
                            type="button"
                            size="sm"
                            variant="ghost"
                            @click="showNewRoleForm = false"
                            >Cancel</Button
                        >
                    </form>

                    <!-- Role Tabs with Assigned Permission Counts -->
                    <div class="flex flex-wrap gap-2 border-b pb-3">
                        <button
                            v-for="r in roles"
                            :key="r.id"
                            type="button"
                            class="px-3 py-2 rounded-t-md border font-semibold transition flex items-center gap-2"
                            :class="
                                activeRoleId === r.id
                                    ? 'bg-white border-b-white text-blue-700 shadow-2xs'
                                    : 'bg-slate-50 text-slate-600 hover:bg-slate-100'
                            "
                            @click="activeRoleId = r.id"
                        >
                            <span>{{ r.name }}</span>
                            <Badge variant="secondary" class="text-[10px]">
                                {{ r.permission_ids?.length ?? 0 }}/{{
                                    permissions?.length ?? 0
                                }}
                            </Badge>
                        </button>
                    </div>

                    <div v-if="activeRole" class="space-y-4">
                        <div class="flex items-center gap-2">
                            <span class="text-slate-500">Role:</span>
                            <strong class="text-sm text-slate-900">{{
                                activeRole.name
                            }}</strong>
                            <Badge variant="outline">{{
                                activeRole.is_system
                                    ? "System Role"
                                    : "Custom Role"
                            }}</Badge>
                        </div>

                        <!-- 3-Column Granular Permission Checkbox Grid -->
                        <div
                            class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-3"
                        >
                            <label
                                v-for="perm in permissions ?? []"
                                :key="perm.id"
                                class="flex items-start gap-2.5 p-3 rounded-lg border bg-white hover:bg-slate-50 cursor-pointer transition"
                                :class="
                                    selectedPermIds.includes(perm.id)
                                        ? 'border-blue-300 bg-blue-50/20'
                                        : ''
                                "
                            >
                                <input
                                    type="checkbox"
                                    class="mt-0.5"
                                    :checked="selectedPermIds.includes(perm.id)"
                                    @change="togglePerm(perm.id)"
                                />
                                <div class="min-w-0">
                                    <p class="font-semibold text-slate-900">
                                        {{ perm.name }}
                                    </p>
                                    <p
                                        class="font-mono text-[11px] text-slate-500"
                                    >
                                        {{ perm.code }}
                                    </p>
                                </div>
                            </label>
                        </div>

                        <Button type="button" @click="saveRolePermissions">
                            Save Permissions for {{ activeRole.name }}
                        </Button>
                    </div>
                </CardContent>
            </Card>
        </div>
    </AppLayout>
</template>
