<script setup lang="ts">
import { ref } from "vue";
import { Link, router, useForm } from "@inertiajs/vue3";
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
    allLegalEntities: Array<{ id: number; code: string; legal_name: string }>;
    allCostCentres: Array<{
        id: number;
        legal_entity_id: number;
        code: string;
        name: string;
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
}>();

const editingCcId = ref<number | null>(null);
const editCcCode = ref("");
const editCcName = ref("");

const editingProjId = ref<number | null>(null);
const editProjCode = ref("");
const editProjName = ref("");

const ccForm = useForm({
    legal_entity_id: props.allLegalEntities[0]?.id ?? "",
    code: "",
    name: "",
});
const projectForm = useForm({
    legal_entity_id: props.allLegalEntities[0]?.id ?? "",
    cost_centre_id: "",
    code: "",
    name: "",
});
const assignProjectForm = useForm({
    project_id: props.projects.data[0]?.id ?? "",
    employment_id: props.employments[0]?.id ?? "",
    role_name: "Lead Engineer",
    allocation_percentage: 50,
    effective_from: new Date().toISOString().slice(0, 10),
});
</script>

<template>
    <Card>
        <CardHeader>
            <CardTitle class="text-base"
                >Cost Centres ({{ costCentres.total }}), Projects ({{
                    projects.total
                }}) & Employee Allocations ({{
                    projectAssignments.total
                }})</CardTitle
            >
            <CardDescription
                >Full Create, Edit, Delete, and paginated browsing for Cost
                Centres, Projects, and Staff Allocations.</CardDescription
            >
        </CardHeader>
        <CardContent class="space-y-5 text-xs">
            <div class="grid grid-cols-1 lg:grid-cols-3 gap-4 border-b pb-4">
                <form
                    class="space-y-2"
                    @submit.prevent="
                        ccForm.post('/organization/cost-centres', {
                            onSuccess: () => ccForm.reset('code', 'name'),
                        })
                    "
                >
                    <p class="font-semibold text-slate-700">
                        1. Add Cost Centre
                    </p>
                    <select
                        v-model="ccForm.legal_entity_id"
                        class="w-full rounded-md border border-slate-300 px-2 py-1.5"
                        required
                    >
                        <option
                            v-for="le in allLegalEntities"
                            :key="le.id"
                            :value="le.id"
                        >
                            {{ le.code }} — {{ le.legal_name }}
                        </option>
                    </select>
                    <div class="grid grid-cols-2 gap-1.5">
                        <Input
                            v-model="ccForm.code"
                            placeholder="CC-400"
                            required
                        />
                        <Input
                            v-model="ccForm.name"
                            placeholder="R&D Cost Centre"
                            required
                        />
                    </div>
                    <Button
                        type="submit"
                        size="sm"
                        :disabled="allLegalEntities.length === 0"
                        >Create Cost Centre</Button
                    >
                </form>

                <form
                    class="space-y-2"
                    @submit.prevent="
                        projectForm.post('/organization/projects', {
                            onSuccess: () => projectForm.reset('code', 'name'),
                        })
                    "
                >
                    <p class="font-semibold text-slate-700">
                        2. Create Project
                    </p>
                    <div class="grid grid-cols-2 gap-1.5">
                        <select
                            v-model="projectForm.legal_entity_id"
                            class="rounded-md border border-slate-300 px-2 py-1.5"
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
                            v-model="projectForm.cost_centre_id"
                            class="rounded-md border border-slate-300 px-2 py-1.5"
                        >
                            <option value="">No Cost Centre</option>
                            <option
                                v-for="cc in allCostCentres"
                                :key="cc.id"
                                :value="cc.id"
                            >
                                {{ cc.code }}
                            </option>
                        </select>
                    </div>
                    <div class="grid grid-cols-2 gap-1.5">
                        <Input
                            v-model="projectForm.code"
                            placeholder="PRJ-ERP"
                            required
                        />
                        <Input
                            v-model="projectForm.name"
                            placeholder="Global ERP Rollout"
                            required
                        />
                    </div>
                    <Button
                        type="submit"
                        size="sm"
                        :disabled="allLegalEntities.length === 0"
                        >Create Project</Button
                    >
                </form>

                <form
                    class="space-y-2"
                    @submit.prevent="
                        assignProjectForm.post('/organization/projects/assign')
                    "
                >
                    <p class="font-semibold text-slate-700">
                        3. Assign Employee to Project
                    </p>
                    <select
                        v-model="assignProjectForm.project_id"
                        class="w-full rounded-md border border-slate-300 px-2 py-1.5"
                        required
                    >
                        <option
                            v-for="pr in projects.data"
                            :key="pr.id"
                            :value="pr.id"
                        >
                            {{ pr.code }} - {{ pr.name }}
                        </option>
                    </select>
                    <div class="grid grid-cols-2 gap-1.5">
                        <select
                            v-model="assignProjectForm.employment_id"
                            class="rounded-md border border-slate-300 px-2 py-1.5"
                            required
                        >
                            <option
                                v-for="e in employments"
                                :key="e.id"
                                :value="e.id"
                            >
                                {{ e.employee_number }} - {{ e.first_name }}
                            </option>
                        </select>
                        <Input
                            v-model="assignProjectForm.role_name"
                            placeholder="Role"
                            required
                        />
                    </div>
                    <Button
                        type="submit"
                        size="sm"
                        :disabled="
                            projects.data.length === 0 ||
                            employments.length === 0
                        "
                        >Assign Staff</Button
                    >
                </form>
            </div>

            <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                <!-- Paginated Projects -->
                <div class="space-y-2">
                    <p class="font-semibold text-slate-800">
                        Projects (Page {{ projects.current_page }} of
                        {{ projects.last_page }})
                    </p>
                    <div
                        v-for="pr in projects.data"
                        :key="pr.id"
                        class="p-2.5 rounded bg-slate-50 border flex justify-between items-center gap-2"
                    >
                        <div
                            v-if="editingProjId === pr.id"
                            class="flex-1 flex gap-1.5"
                        >
                            <Input
                                v-model="editProjCode"
                                class="h-7 w-24 text-xs"
                            />
                            <Input v-model="editProjName" class="h-7 text-xs" />
                        </div>
                        <span v-else>
                            <strong>{{ pr.code }}</strong> — {{ pr.name }}
                            <Badge variant="outline" class="ml-1 text-[10px]">{{
                                pr.legal_entity_code
                            }}</Badge>
                        </span>
                        <div class="space-x-2 shrink-0">
                            <template v-if="editingProjId === pr.id">
                                <Button
                                    size="sm"
                                    @click="
                                        router.patch(
                                            `/organization/projects/${pr.id}`,
                                            {
                                                code: editProjCode,
                                                name: editProjName,
                                            },
                                            {
                                                onSuccess: () => {
                                                    editingProjId = null;
                                                },
                                            },
                                        )
                                    "
                                    >Save</Button
                                >
                                <Button
                                    size="sm"
                                    variant="ghost"
                                    @click="editingProjId = null"
                                    >Cancel</Button
                                >
                            </template>
                            <template v-else>
                                <button
                                    type="button"
                                    class="text-emerald-700 font-medium underline"
                                    @click="
                                        () => {
                                            editingProjId = pr.id;
                                            editProjCode = pr.code;
                                            editProjName = pr.name;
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
                                            `/organization/projects/${pr.id}`,
                                        )
                                    "
                                >
                                    Delete
                                </button>
                            </template>
                        </div>
                    </div>
                    <div
                        v-if="projects.last_page > 1"
                        class="flex flex-wrap gap-1 pt-1"
                    >
                        <template v-for="(lnk, i) in projects.links" :key="i">
                            <Link
                                v-if="lnk.url"
                                :href="lnk.url"
                                class="px-2 py-0.5 rounded border"
                                :class="
                                    lnk.active
                                        ? 'bg-slate-900 text-white'
                                        : 'bg-white'
                                "
                                v-html="lnk.label"
                            />
                        </template>
                    </div>
                </div>

                <!-- Paginated Cost Centres -->
                <div class="space-y-2">
                    <p class="font-semibold text-slate-800">
                        Cost Centres (Page {{ costCentres.current_page }} of
                        {{ costCentres.last_page }})
                    </p>
                    <div
                        v-for="cc in costCentres.data"
                        :key="cc.id"
                        class="p-2.5 rounded bg-slate-50 border flex justify-between items-center gap-2"
                    >
                        <div
                            v-if="editingCcId === cc.id"
                            class="flex-1 flex gap-1.5"
                        >
                            <Input
                                v-model="editCcCode"
                                class="h-7 w-24 text-xs"
                            />
                            <Input v-model="editCcName" class="h-7 text-xs" />
                        </div>
                        <span v-else>
                            <strong>{{ cc.code }}</strong> — {{ cc.name }}
                            <Badge variant="outline" class="ml-1 text-[10px]">{{
                                cc.legal_entity_code
                            }}</Badge>
                        </span>
                        <div class="space-x-2 shrink-0">
                            <template v-if="editingCcId === cc.id">
                                <Button
                                    size="sm"
                                    @click="
                                        router.patch(
                                            `/organization/cost-centres/${cc.id}`,
                                            {
                                                code: editCcCode,
                                                name: editCcName,
                                            },
                                            {
                                                onSuccess: () => {
                                                    editingCcId = null;
                                                },
                                            },
                                        )
                                    "
                                    >Save</Button
                                >
                                <Button
                                    size="sm"
                                    variant="ghost"
                                    @click="editingCcId = null"
                                    >Cancel</Button
                                >
                            </template>
                            <template v-else>
                                <button
                                    type="button"
                                    class="text-emerald-700 font-medium underline"
                                    @click="
                                        () => {
                                            editingCcId = cc.id;
                                            editCcCode = cc.code;
                                            editCcName = cc.name;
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
                                            `/organization/cost-centres/${cc.id}`,
                                        )
                                    "
                                >
                                    Delete
                                </button>
                            </template>
                        </div>
                    </div>
                    <div
                        v-if="costCentres.last_page > 1"
                        class="flex flex-wrap gap-1 pt-1"
                    >
                        <template
                            v-for="(lnk, i) in costCentres.links"
                            :key="i"
                        >
                            <Link
                                v-if="lnk.url"
                                :href="lnk.url"
                                class="px-2 py-0.5 rounded border"
                                :class="
                                    lnk.active
                                        ? 'bg-slate-900 text-white'
                                        : 'bg-white'
                                "
                                v-html="lnk.label"
                            />
                        </template>
                    </div>
                </div>
            </div>

            <!-- Paginated Employee Project Allocations -->
            <div
                v-if="projectAssignments.data.length > 0"
                class="border-t pt-3 space-y-2"
            >
                <p class="font-semibold text-slate-800">
                    Employee Project Allocations (Page
                    {{ projectAssignments.current_page }} of
                    {{ projectAssignments.last_page }})
                </p>
                <div class="grid grid-cols-1 md:grid-cols-2 gap-2">
                    <div
                        v-for="pa in projectAssignments.data"
                        :key="pa.id"
                        class="p-2 rounded bg-blue-50/50 border flex justify-between items-center"
                    >
                        <span
                            ><strong>{{ pa.employee_number }}</strong> ({{
                                pa.first_name
                            }}) → <strong>{{ pa.project_code }}</strong> ·
                            {{ pa.role_name }} ({{
                                pa.allocation_percentage
                            }}%)</span
                        >
                        <button
                            type="button"
                            class="text-red-600 underline"
                            @click="
                                router.delete(
                                    `/organization/projects/assignments/${pa.id}`,
                                )
                            "
                        >
                            Remove
                        </button>
                    </div>
                </div>
            </div>
        </CardContent>
    </Card>
</template>
