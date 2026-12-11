<script setup lang="ts">
import { computed, ref } from "vue";
import { Link, router, useForm } from "@inertiajs/vue3";
import AppLayout from "@/Layouts/AppLayout.vue";
import ModuleSectionSwitcher from "@/components/ModuleSectionSwitcher.vue";
import CostCentresProjectsSection from "@/components/Organization/CostCentresProjectsSection.vue";
import CountriesCurrenciesSection from "@/components/Organization/CountriesCurrenciesSection.vue";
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

interface Paginated<T> {
    data: T[];
    current_page: number;
    last_page: number;
    total: number;
    links: Array<{ url: string | null; label: string; active: boolean }>;
}

const props = defineProps<{
    countries?: Array<{ id: number; iso2: string; name: string }>;
    currencies?: Array<{
        id: number;
        code: string;
        name: string;
        symbol?: string;
    }>;
    paginatedCountries?: Paginated<{
        id: number;
        iso2: string;
        iso3: string;
        name: string;
        phone_code: string;
        default_currency_id: number | null;
        default_timezone: string;
        currency_code: string | null;
    }>;
    paginatedCurrencies?: Paginated<{
        id: number;
        code: string;
        name: string;
        symbol: string;
        decimal_places: number;
    }>;
    allLegalEntities: Array<{
        id: number;
        code: string;
        legal_name: string;
        country_name: string;
        currency_code: string;
        timezone: string;
    }>;
    allDepartments: Array<{
        id: number;
        legal_entity_id: number;
        code: string;
        name: string;
        legal_entity_code: string;
    }>;
    allCostCentres: Array<{
        id: number;
        legal_entity_id: number;
        code: string;
        name: string;
    }>;
    legalEntities: Paginated<{
        id: number;
        code: string;
        legal_name: string;
        country_name: string;
        currency_code: string;
        timezone: string;
        registration_number?: string | null;
    }>;
    branches: Paginated<{
        id: number;
        legal_entity_id: number;
        code: string;
        name: string;
        timezone: string;
        is_head_office: boolean;
        legal_entity_code: string;
    }>;
    departments: Paginated<{
        id: number;
        legal_entity_id: number;
        code: string;
        name: string;
        legal_entity_code: string;
    }>;
    teams: Paginated<{
        id: number;
        department_id: number;
        code: string;
        name: string;
        department_name: string;
        legal_entity_code: string;
    }>;
    costCentres: Paginated<{
        id: number;
        legal_entity_id: number;
        code: string;
        name: string;
        legal_entity_code: string;
    }>;
    projects: Paginated<{
        id: number;
        legal_entity_id: number;
        code: string;
        name: string;
        status: string;
        legal_entity_code: string;
        cost_centre_code: string | null;
    }>;
    projectAssignments: Paginated<{
        id: number;
        role_name: string;
        allocation_percentage: number;
        project_code: string;
        project_name: string;
        employee_number: string;
        first_name: string;
        last_name: string | null;
    }>;
    employments: Array<{
        id: number;
        employee_number: string;
        first_name: string;
        last_name: string | null;
    }>;
    jobGrades: Array<{
        id: number;
        code: string;
        name: string;
        rank_order: number;
    }>;
    positions: Paginated<{
        id: number;
        legal_entity_id: number;
        department_id: number | null;
        code: string;
        title: string;
        budgeted_headcount: number;
        legal_entity_code: string;
        department_name: string | null;
        grade_code: string | null;
    }>;
}>();

const activeSection = ref("departments");

const sections = computed(() => [
    {
        key: "departments",
        label: "Departments",
        count: props.departments.total,
    },
    {
        key: "branches",
        label: "Branches & Locations",
        count: props.branches.total,
    },
    {
        key: "entities",
        label: "Legal Entities / Subsidiaries",
        count: props.legalEntities.total,
    },
    { key: "teams", label: "Teams & Squads", count: props.teams.total },
    {
        key: "positions",
        label: "Job Positions & Grades",
        count: props.positions.total,
    },
    {
        key: "projects",
        label: "Cost Centres & Projects",
        count: props.projects.total,
    },
    {
        key: "geo",
        label: "Countries & Currencies",
        count: props.paginatedCountries?.total ?? props.countries?.length ?? 0,
    },
]);

const editingEntityId = ref<number | null>(null);
const editEntityCode = ref("");
const editEntityName = ref("");
const editEntityTz = ref("");

const editingBranchId = ref<number | null>(null);
const editBranchCode = ref("");
const editBranchName = ref("");
const editBranchTz = ref("");

const editingDeptId = ref<number | null>(null);
const editDeptCode = ref("");
const editDeptName = ref("");

const editingTeamId = ref<number | null>(null);
const editTeamCode = ref("");
const editTeamName = ref("");

const editingPosId = ref<number | null>(null);
const editPosCode = ref("");
const editPosTitle = ref("");

const editingGradeId = ref<number | null>(null);
const editGradeCode = ref("");
const editGradeName = ref("");
const editGradeRank = ref(1);

const leForm = useForm({
    country_id: props.countries?.[0]?.id ?? 1,
    base_currency_id: props.currencies?.[0]?.id ?? 1,
    code: "",
    legal_name: "",
    timezone: "UTC",
    registration_number: "",
});

const branchForm = useForm({
    legal_entity_id: props.allLegalEntities[0]?.id ?? "",
    code: "",
    name: "",
    timezone: "",
});
const deptForm = useForm({
    legal_entity_id: props.allLegalEntities[0]?.id ?? "",
    code: "",
    name: "",
});
const teamForm = useForm({
    department_id: props.allDepartments[0]?.id ?? "",
    code: "",
    name: "",
});
const gradeForm = useForm({ code: "", name: "", rank_order: 1 });
const posForm = useForm({
    legal_entity_id: props.allLegalEntities[0]?.id ?? "",
    department_id: props.allDepartments[0]?.id ?? "",
    job_grade_id: "",
    code: "",
    title: "",
    budgeted_headcount: 1,
});
</script>

<template>
    <AppLayout>
        <div class="space-y-5">
            <div>
                <h1 class="text-2xl font-bold tracking-tight text-slate-900">
                    Organization Hierarchy, Cost Centres & Projects
                </h1>
                <p class="text-sm text-slate-500">
                    Leave any Code field blank to auto-generate cleanly, or
                    enter a custom code. Every table supports inline Edit,
                    Delete, and Pagination.
                </p>
            </div>

            <ModuleSectionSwitcher
                v-model="activeSection"
                title="Select Organization Module"
                :sections="sections"
            />

            <!-- 1. DEPARTMENTS -->
            <Card v-if="activeSection === 'departments'">
                <CardHeader>
                    <CardTitle class="text-base"
                        >Departments / Operating Brands ({{
                            departments.total
                        }})</CardTitle
                    >
                    <CardDescription
                        >Page {{ departments.current_page }} of
                        {{ departments.last_page }} · Leave Code blank to
                        auto-generate from Department Name.</CardDescription
                    >
                </CardHeader>
                <CardContent class="space-y-4">
                    <form
                        class="grid grid-cols-1 md:grid-cols-4 gap-2.5 border-b pb-4"
                        @submit.prevent="
                            deptForm.post('/organization/departments', {
                                onSuccess: () => deptForm.reset('code', 'name'),
                            })
                        "
                    >
                        <select
                            v-model="deptForm.legal_entity_id"
                            class="rounded-md border border-slate-300 px-3 py-2 text-sm"
                            required
                        >
                            <option
                                v-for="le in allLegalEntities"
                                :key="le.id"
                                :value="le.id"
                            >
                                {{ le.code }} - {{ le.legal_name }}
                            </option>
                        </select>
                        <Input
                            v-model="deptForm.code"
                            placeholder="Code (Auto if blank)"
                        />
                        <Input
                            v-model="deptForm.name"
                            placeholder="Brand / Department Name (e.g. Choice Staffing) *"
                            required
                        />
                        <Button
                            type="submit"
                            :disabled="allLegalEntities.length === 0"
                            >Create Department</Button
                        >
                    </form>

                    <div class="overflow-x-auto">
                        <table class="w-full text-left text-xs">
                            <thead class="border-b bg-slate-50 text-slate-600">
                                <tr>
                                    <th class="p-2.5">Code</th>
                                    <th class="p-2.5">Department Name</th>
                                    <th class="p-2.5">Legal Entity</th>
                                    <th class="p-2.5 text-right">Actions</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y">
                                <tr v-for="d in departments.data" :key="d.id">
                                    <td class="p-2.5 font-mono font-semibold">
                                        <Input
                                            v-if="editingDeptId === d.id"
                                            v-model="editDeptCode"
                                            class="h-7 text-xs"
                                        />
                                        <span v-else>{{ d.code }}</span>
                                    </td>
                                    <td class="p-2.5">
                                        <Input
                                            v-if="editingDeptId === d.id"
                                            v-model="editDeptName"
                                            class="h-7 text-xs"
                                        />
                                        <span v-else>{{ d.name }}</span>
                                    </td>
                                    <td class="p-2.5">
                                        <Badge variant="outline">{{
                                            d.legal_entity_code
                                        }}</Badge>
                                    </td>
                                    <td class="p-2.5 text-right space-x-2">
                                        <template v-if="editingDeptId === d.id">
                                            <Button
                                                size="sm"
                                                @click="
                                                    router.patch(
                                                        `/organization/departments/${d.id}`,
                                                        {
                                                            code: editDeptCode,
                                                            name: editDeptName,
                                                        },
                                                        {
                                                            onSuccess: () => {
                                                                editingDeptId =
                                                                    null;
                                                            },
                                                        },
                                                    )
                                                "
                                                >Save</Button
                                            >
                                            <Button
                                                size="sm"
                                                variant="ghost"
                                                @click="editingDeptId = null"
                                                >Cancel</Button
                                            >
                                        </template>
                                        <template v-else>
                                            <button
                                                type="button"
                                                class="text-emerald-700 font-medium underline"
                                                @click="
                                                    () => {
                                                        editingDeptId = d.id;
                                                        editDeptCode = d.code;
                                                        editDeptName = d.name;
                                                    }
                                                "
                                            >
                                                Edit
                                            </button>
                                            <button
                                                type="button"
                                                class="text-red-600 font-medium underline"
                                                @click="
                                                    router.delete(
                                                        `/organization/departments/${d.id}`,
                                                    )
                                                "
                                            >
                                                Delete
                                            </button>
                                        </template>
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                    </div>

                    <div
                        v-if="departments.last_page > 1"
                        class="flex flex-wrap gap-1 pt-2 text-xs"
                    >
                        <template
                            v-for="(lnk, i) in departments.links"
                            :key="i"
                        >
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

            <!-- 2. BRANCHES -->
            <Card v-if="activeSection === 'branches'">
                <CardHeader>
                    <CardTitle class="text-base"
                        >Branches & Locations ({{ branches.total }})</CardTitle
                    >
                    <CardDescription
                        >Page {{ branches.current_page }} of
                        {{ branches.last_page }}</CardDescription
                    >
                </CardHeader>
                <CardContent class="space-y-4">
                    <form
                        class="grid grid-cols-1 md:grid-cols-5 gap-2.5 border-b pb-4"
                        @submit.prevent="
                            branchForm.post('/organization/branches', {
                                onSuccess: () =>
                                    branchForm.reset(
                                        'code',
                                        'name',
                                        'timezone',
                                    ),
                            })
                        "
                    >
                        <select
                            v-model="branchForm.legal_entity_id"
                            class="rounded-md border border-slate-300 px-3 py-2 text-sm"
                            required
                        >
                            <option
                                v-for="le in allLegalEntities"
                                :key="le.id"
                                :value="le.id"
                            >
                                {{ le.code }} - {{ le.legal_name }}
                            </option>
                        </select>
                        <Input
                            v-model="branchForm.code"
                            placeholder="Code (Auto if blank)"
                        />
                        <Input
                            v-model="branchForm.name"
                            placeholder="Branch Name (e.g. New York HQ) *"
                            required
                        />
                        <Input
                            v-model="branchForm.timezone"
                            placeholder="Timezone (Auto from Entity if blank)"
                        />
                        <Button
                            type="submit"
                            :disabled="allLegalEntities.length === 0"
                            >Create Branch</Button
                        >
                    </form>

                    <div class="overflow-x-auto">
                        <table class="w-full text-left text-xs">
                            <thead class="border-b bg-slate-50 text-slate-600">
                                <tr>
                                    <th class="p-2.5">Code</th>
                                    <th class="p-2.5">Branch Name</th>
                                    <th class="p-2.5">Legal Entity</th>
                                    <th class="p-2.5">Timezone</th>
                                    <th class="p-2.5 text-right">Actions</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y">
                                <tr v-for="b in branches.data" :key="b.id">
                                    <td class="p-2.5 font-mono font-semibold">
                                        <Input
                                            v-if="editingBranchId === b.id"
                                            v-model="editBranchCode"
                                            class="h-7 text-xs"
                                        />
                                        <span v-else>{{ b.code }}</span>
                                    </td>
                                    <td class="p-2.5">
                                        <Input
                                            v-if="editingBranchId === b.id"
                                            v-model="editBranchName"
                                            class="h-7 text-xs"
                                        />
                                        <span v-else>{{ b.name }}</span>
                                    </td>
                                    <td class="p-2.5">
                                        <Badge variant="outline">{{
                                            b.legal_entity_code
                                        }}</Badge>
                                    </td>
                                    <td class="p-2.5 font-mono">
                                        <Input
                                            v-if="editingBranchId === b.id"
                                            v-model="editBranchTz"
                                            class="h-7 text-xs"
                                        />
                                        <span v-else>{{ b.timezone }}</span>
                                    </td>
                                    <td class="p-2.5 text-right space-x-2">
                                        <template
                                            v-if="editingBranchId === b.id"
                                        >
                                            <Button
                                                size="sm"
                                                @click="
                                                    router.patch(
                                                        `/organization/branches/${b.id}`,
                                                        {
                                                            code: editBranchCode,
                                                            name: editBranchName,
                                                            timezone:
                                                                editBranchTz,
                                                        },
                                                        {
                                                            onSuccess: () => {
                                                                editingBranchId =
                                                                    null;
                                                            },
                                                        },
                                                    )
                                                "
                                                >Save</Button
                                            >
                                            <Button
                                                size="sm"
                                                variant="ghost"
                                                @click="editingBranchId = null"
                                                >Cancel</Button
                                            >
                                        </template>
                                        <template v-else>
                                            <button
                                                type="button"
                                                class="text-emerald-700 font-medium underline"
                                                @click="
                                                    () => {
                                                        editingBranchId = b.id;
                                                        editBranchCode = b.code;
                                                        editBranchName = b.name;
                                                        editBranchTz =
                                                            b.timezone;
                                                    }
                                                "
                                            >
                                                Edit
                                            </button>
                                            <button
                                                type="button"
                                                class="text-red-600 font-medium underline"
                                                @click="
                                                    router.delete(
                                                        `/organization/branches/${b.id}`,
                                                    )
                                                "
                                            >
                                                Delete
                                            </button>
                                        </template>
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                    </div>

                    <div
                        v-if="branches.last_page > 1"
                        class="flex flex-wrap gap-1 pt-2 text-xs"
                    >
                        <template v-for="(lnk, i) in branches.links" :key="i">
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

            <!-- 3. LEGAL ENTITIES -->
            <Card v-if="activeSection === 'entities'">
                <CardHeader>
                    <CardTitle class="text-base"
                        >Country Legal Entities & Subsidiaries ({{
                            legalEntities.total
                        }})</CardTitle
                    >
                    <CardDescription
                        >Page {{ legalEntities.current_page }} of
                        {{ legalEntities.last_page }} · Leave Entity Code blank
                        to auto-generate (e.g. LE-US-001).</CardDescription
                    >
                </CardHeader>
                <CardContent class="space-y-4">
                    <form
                        class="grid grid-cols-1 md:grid-cols-6 gap-2 text-xs border-b pb-4"
                        @submit.prevent="
                            leForm.post('/organization/legal-entities', {
                                onSuccess: () =>
                                    leForm.reset(
                                        'code',
                                        'legal_name',
                                        'registration_number',
                                    ),
                            })
                        "
                    >
                        <select
                            v-model="leForm.country_id"
                            class="rounded-md border border-slate-300 px-2 py-2"
                        >
                            <option
                                v-for="c in countries ?? []"
                                :key="c.id"
                                :value="c.id"
                            >
                                {{ c.name }}
                            </option>
                        </select>
                        <select
                            v-model="leForm.base_currency_id"
                            class="rounded-md border border-slate-300 px-2 py-2"
                        >
                            <option
                                v-for="cur in currencies ?? []"
                                :key="cur.id"
                                :value="cur.id"
                            >
                                {{ cur.code }}
                            </option>
                        </select>
                        <Input
                            v-model="leForm.code"
                            placeholder="Code (Auto if blank)"
                        />
                        <Input
                            v-model="leForm.legal_name"
                            placeholder="Legal Entity Name *"
                            required
                        />
                        <Input
                            v-model="leForm.timezone"
                            placeholder="Asia/Dhaka"
                            required
                        />
                        <Button type="submit">Create Entity</Button>
                    </form>

                    <div class="grid grid-cols-1 md:grid-cols-2 gap-3 text-xs">
                        <div
                            v-for="le in legalEntities.data"
                            :key="le.id"
                            class="p-3.5 rounded-lg border bg-slate-50 flex items-center justify-between gap-2"
                        >
                            <div
                                v-if="editingEntityId === le.id"
                                class="flex-1 space-y-1.5"
                            >
                                <Input
                                    v-model="editEntityCode"
                                    class="h-7 text-xs font-mono"
                                />
                                <Input
                                    v-model="editEntityName"
                                    class="h-7 text-xs"
                                />
                                <Input
                                    v-model="editEntityTz"
                                    class="h-7 text-xs"
                                />
                                <div class="flex gap-1.5">
                                    <Button
                                        size="sm"
                                        @click="
                                            router.patch(
                                                `/organization/legal-entities/${le.id}`,
                                                {
                                                    code: editEntityCode,
                                                    legal_name: editEntityName,
                                                    timezone: editEntityTz,
                                                },
                                                {
                                                    onSuccess: () => {
                                                        editingEntityId = null;
                                                    },
                                                },
                                            )
                                        "
                                        >Save</Button
                                    >
                                    <Button
                                        size="sm"
                                        variant="ghost"
                                        @click="editingEntityId = null"
                                        >Cancel</Button
                                    >
                                </div>
                            </div>
                            <template v-else>
                                <div>
                                    <p class="font-bold text-sm text-slate-900">
                                        {{ le.legal_name }}
                                    </p>
                                    <p class="text-slate-500">
                                        {{ le.code }} · {{ le.country_name }} ·
                                        {{ le.currency_code }} ({{
                                            le.timezone
                                        }})
                                    </p>
                                </div>
                                <div class="space-x-2 shrink-0">
                                    <button
                                        type="button"
                                        class="text-emerald-700 font-medium underline"
                                        @click="
                                            () => {
                                                editingEntityId = le.id;
                                                editEntityCode = le.code;
                                                editEntityName = le.legal_name;
                                                editEntityTz = le.timezone;
                                            }
                                        "
                                    >
                                        Edit
                                    </button>
                                    <button
                                        type="button"
                                        class="text-red-600 font-medium underline"
                                        @click="
                                            router.delete(
                                                `/organization/legal-entities/${le.id}`,
                                            )
                                        "
                                    >
                                        Delete
                                    </button>
                                </div>
                            </template>
                        </div>
                    </div>

                    <div
                        v-if="legalEntities.last_page > 1"
                        class="flex flex-wrap gap-1 pt-2 text-xs"
                    >
                        <template
                            v-for="(lnk, i) in legalEntities.links"
                            :key="i"
                        >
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

            <!-- 4. TEAMS & SQUADS -->
            <Card v-if="activeSection === 'teams'">
                <CardHeader>
                    <CardTitle class="text-base"
                        >Teams & Squads ({{ teams.total }})</CardTitle
                    >
                    <CardDescription
                        >Page {{ teams.current_page }} of
                        {{ teams.last_page }}</CardDescription
                    >
                </CardHeader>
                <CardContent class="space-y-4">
                    <form
                        class="grid grid-cols-1 md:grid-cols-4 gap-2.5 border-b pb-4"
                        @submit.prevent="
                            teamForm.post('/organization/teams', {
                                onSuccess: () => teamForm.reset('code', 'name'),
                            })
                        "
                    >
                        <select
                            v-model="teamForm.department_id"
                            class="rounded-md border border-slate-300 px-3 py-2 text-sm"
                            required
                        >
                            <option
                                v-for="d in allDepartments"
                                :key="d.id"
                                :value="d.id"
                            >
                                {{ d.legal_entity_code }} · {{ d.name }}
                            </option>
                        </select>
                        <Input
                            v-model="teamForm.code"
                            placeholder="Code (Auto if blank)"
                        />
                        <Input
                            v-model="teamForm.name"
                            placeholder="Team / Squad Name *"
                            required
                        />
                        <Button
                            type="submit"
                            :disabled="allDepartments.length === 0"
                            >Create Team</Button
                        >
                    </form>

                    <div class="space-y-2 text-xs">
                        <div
                            v-for="t in teams.data"
                            :key="t.id"
                            class="p-2.5 rounded bg-slate-50 border flex justify-between items-center gap-2"
                        >
                            <div
                                v-if="editingTeamId === t.id"
                                class="flex-1 flex gap-2"
                            >
                                <Input
                                    v-model="editTeamCode"
                                    class="h-7 w-28 text-xs font-mono"
                                />
                                <Input
                                    v-model="editTeamName"
                                    class="h-7 text-xs"
                                />
                            </div>
                            <span v-else
                                ><strong>{{ t.code }}</strong> · {{ t.name }}
                                <span class="text-slate-500"
                                    >({{ t.legal_entity_code }} ·
                                    {{ t.department_name }})</span
                                ></span
                            >
                            <div class="space-x-2 shrink-0">
                                <template v-if="editingTeamId === t.id">
                                    <Button
                                        size="sm"
                                        @click="
                                            router.patch(
                                                `/organization/teams/${t.id}`,
                                                {
                                                    code: editTeamCode,
                                                    name: editTeamName,
                                                },
                                                {
                                                    onSuccess: () => {
                                                        editingTeamId = null;
                                                    },
                                                },
                                            )
                                        "
                                        >Save</Button
                                    >
                                    <Button
                                        size="sm"
                                        variant="ghost"
                                        @click="editingTeamId = null"
                                        >Cancel</Button
                                    >
                                </template>
                                <template v-else>
                                    <button
                                        type="button"
                                        class="text-emerald-700 font-medium underline"
                                        @click="
                                            () => {
                                                editingTeamId = t.id;
                                                editTeamCode = t.code;
                                                editTeamName = t.name;
                                            }
                                        "
                                    >
                                        Edit
                                    </button>
                                    <button
                                        type="button"
                                        class="text-red-600 font-medium underline"
                                        @click="
                                            router.delete(
                                                `/organization/teams/${t.id}`,
                                            )
                                        "
                                    >
                                        Delete
                                    </button>
                                </template>
                            </div>
                        </div>
                    </div>

                    <div
                        v-if="teams.last_page > 1"
                        class="flex flex-wrap gap-1 pt-2 text-xs"
                    >
                        <template v-for="(lnk, i) in teams.links" :key="i">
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

            <!-- 5. JOB POSITIONS & GRADES -->
            <Card v-if="activeSection === 'positions'">
                <CardHeader>
                    <CardTitle class="text-base"
                        >Job Positions ({{ positions.total }}) & Job Grades ({{
                            jobGrades.length
                        }})</CardTitle
                    >
                    <CardDescription
                        >Page {{ positions.current_page }} of
                        {{ positions.last_page }}</CardDescription
                    >
                </CardHeader>
                <CardContent class="space-y-4">
                    <div
                        class="grid grid-cols-1 lg:grid-cols-2 gap-4 border-b pb-4"
                    >
                        <form
                            class="space-y-2"
                            @submit.prevent="
                                posForm.post('/organization/job-positions', {
                                    onSuccess: () =>
                                        posForm.reset('code', 'title'),
                                })
                            "
                        >
                            <p class="text-xs font-semibold text-slate-700">
                                Create Job Position
                            </p>
                            <div class="grid grid-cols-3 gap-2">
                                <select
                                    v-model="posForm.legal_entity_id"
                                    class="rounded-md border border-slate-300 px-2 py-1.5 text-xs"
                                    required
                                >
                                    <option
                                        v-for="le in allLegalEntities"
                                        :key="le.id"
                                        :value="le.id"
                                    >
                                        {{ le.code }}
                                    </option>
                                </select>
                                <select
                                    v-model="posForm.department_id"
                                    class="rounded-md border border-slate-300 px-2 py-1.5 text-xs"
                                >
                                    <option value="">No Dept</option>
                                    <option
                                        v-for="d in allDepartments"
                                        :key="d.id"
                                        :value="d.id"
                                    >
                                        {{ d.name }}
                                    </option>
                                </select>
                                <select
                                    v-model="posForm.job_grade_id"
                                    class="rounded-md border border-slate-300 px-2 py-1.5 text-xs"
                                >
                                    <option value="">No Grade</option>
                                    <option
                                        v-for="g in jobGrades"
                                        :key="g.id"
                                        :value="g.id"
                                    >
                                        {{ g.code }} - {{ g.name }}
                                    </option>
                                </select>
                            </div>
                            <div class="grid grid-cols-2 gap-2">
                                <Input
                                    v-model="posForm.code"
                                    placeholder="Code (Auto if blank)"
                                    class="text-xs"
                                />
                                <Input
                                    v-model="posForm.title"
                                    placeholder="Position Title (e.g. Credentialer) *"
                                    class="text-xs"
                                    required
                                />
                            </div>
                            <Button
                                type="submit"
                                size="sm"
                                :disabled="allLegalEntities.length === 0"
                                >Create Position</Button
                            >
                        </form>

                        <form
                            class="space-y-2"
                            @submit.prevent="
                                gradeForm.post('/organization/job-grades', {
                                    onSuccess: () =>
                                        gradeForm.reset('code', 'name'),
                                })
                            "
                        >
                            <p class="text-xs font-semibold text-slate-700">
                                Create Job Grade / Band
                            </p>
                            <div class="grid grid-cols-3 gap-2">
                                <Input
                                    v-model="gradeForm.code"
                                    placeholder="Code (Auto L1..)"
                                    class="text-xs"
                                />
                                <Input
                                    v-model="gradeForm.name"
                                    placeholder="Senior Band *"
                                    class="text-xs"
                                    required
                                />
                                <Input
                                    v-model="gradeForm.rank_order"
                                    type="number"
                                    min="1"
                                    class="text-xs"
                                    required
                                />
                            </div>
                            <Button type="submit" size="sm" variant="secondary"
                                >Save Grade</Button
                            >
                            <div
                                class="flex flex-wrap gap-1.5 pt-1 text-[11px]"
                            >
                                <div
                                    v-for="g in jobGrades"
                                    :key="g.id"
                                    class="px-2 py-1 rounded border bg-slate-50 flex items-center gap-1.5"
                                >
                                    <template v-if="editingGradeId === g.id">
                                        <Input
                                            v-model="editGradeCode"
                                            class="h-6 w-14 text-[11px]"
                                        />
                                        <Input
                                            v-model="editGradeName"
                                            class="h-6 w-24 text-[11px]"
                                        />
                                        <Input
                                            v-model="editGradeRank"
                                            type="number"
                                            class="h-6 w-12 text-[11px]"
                                        />
                                        <button
                                            type="button"
                                            class="text-emerald-700 font-bold"
                                            @click="
                                                router.patch(
                                                    `/organization/job-grades/${g.id}`,
                                                    {
                                                        code: editGradeCode,
                                                        name: editGradeName,
                                                        rank_order:
                                                            editGradeRank,
                                                    },
                                                    {
                                                        onSuccess: () => {
                                                            editingGradeId =
                                                                null;
                                                        },
                                                    },
                                                )
                                            "
                                        >
                                            Save
                                        </button>
                                    </template>
                                    <template v-else>
                                        <span
                                            ><strong>{{ g.code }}</strong> ({{
                                                g.name
                                            }})</span
                                        >
                                        <button
                                            type="button"
                                            class="text-emerald-700 underline"
                                            @click="
                                                () => {
                                                    editingGradeId = g.id;
                                                    editGradeCode = g.code;
                                                    editGradeName = g.name;
                                                    editGradeRank =
                                                        g.rank_order;
                                                }
                                            "
                                        >
                                            Edit
                                        </button>
                                        <button
                                            type="button"
                                            class="text-red-600 underline"
                                            @click="
                                                router.delete(
                                                    `/organization/job-grades/${g.id}`,
                                                )
                                            "
                                        >
                                            ×
                                        </button>
                                    </template>
                                </div>
                            </div>
                        </form>
                    </div>

                    <div class="overflow-x-auto">
                        <table class="w-full text-left text-xs">
                            <thead class="border-b bg-slate-50 text-slate-600">
                                <tr>
                                    <th class="p-2.5">Code</th>
                                    <th class="p-2.5">Position Title</th>
                                    <th class="p-2.5">Entity</th>
                                    <th class="p-2.5">Department</th>
                                    <th class="p-2.5">Grade</th>
                                    <th class="p-2.5 text-right">Actions</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y">
                                <tr v-for="p in positions.data" :key="p.id">
                                    <td class="p-2.5 font-mono font-semibold">
                                        <Input
                                            v-if="editingPosId === p.id"
                                            v-model="editPosCode"
                                            class="h-7 text-xs"
                                        />
                                        <span v-else>{{ p.code }}</span>
                                    </td>
                                    <td class="p-2.5">
                                        <Input
                                            v-if="editingPosId === p.id"
                                            v-model="editPosTitle"
                                            class="h-7 text-xs"
                                        />
                                        <span v-else>{{ p.title }}</span>
                                    </td>
                                    <td class="p-2.5">
                                        <Badge variant="outline">{{
                                            p.legal_entity_code
                                        }}</Badge>
                                    </td>
                                    <td class="p-2.5">
                                        {{ p.department_name ?? "—" }}
                                    </td>
                                    <td class="p-2.5 font-mono">
                                        {{ p.grade_code ?? "—" }}
                                    </td>
                                    <td class="p-2.5 text-right space-x-2">
                                        <template v-if="editingPosId === p.id">
                                            <Button
                                                size="sm"
                                                @click="
                                                    router.patch(
                                                        `/organization/job-positions/${p.id}`,
                                                        {
                                                            code: editPosCode,
                                                            title: editPosTitle,
                                                        },
                                                        {
                                                            onSuccess: () => {
                                                                editingPosId =
                                                                    null;
                                                            },
                                                        },
                                                    )
                                                "
                                                >Save</Button
                                            >
                                            <Button
                                                size="sm"
                                                variant="ghost"
                                                @click="editingPosId = null"
                                                >Cancel</Button
                                            >
                                        </template>
                                        <template v-else>
                                            <button
                                                type="button"
                                                class="text-emerald-700 font-medium underline"
                                                @click="
                                                    () => {
                                                        editingPosId = p.id;
                                                        editPosCode = p.code;
                                                        editPosTitle = p.title;
                                                    }
                                                "
                                            >
                                                Edit
                                            </button>
                                            <button
                                                type="button"
                                                class="text-red-600 font-medium underline"
                                                @click="
                                                    router.delete(
                                                        `/organization/job-positions/${p.id}`,
                                                    )
                                                "
                                            >
                                                Delete
                                            </button>
                                        </template>
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                    </div>

                    <div
                        v-if="positions.last_page > 1"
                        class="flex flex-wrap gap-1 pt-2 text-xs"
                    >
                        <template v-for="(lnk, i) in positions.links" :key="i">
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

            <!-- 6. COST CENTRES & PROJECTS -->
            <CostCentresProjectsSection
                v-if="activeSection === 'projects'"
                :all-legal-entities="allLegalEntities"
                :all-cost-centres="allCostCentres"
                :cost-centres="costCentres"
                :projects="projects"
                :project-assignments="projectAssignments"
                :employments="employments"
            />

            <!-- 7. COUNTRIES & CURRENCIES -->
            <CountriesCurrenciesSection
                v-if="
                    activeSection === 'geo' &&
                    paginatedCountries &&
                    paginatedCurrencies
                "
                :currencies="currencies ?? []"
                :paginated-countries="paginatedCountries"
                :paginated-currencies="paginatedCurrencies"
            />
        </div>
    </AppLayout>
</template>
