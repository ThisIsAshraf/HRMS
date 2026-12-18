<script setup lang="ts">
import { computed, ref } from "vue";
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
    allCompanies: Array<{
        id: number;
        code: string;
        name: string;
        company_type: string;
    }>;
    countries?: Array<{ id: number; iso2: string; name: string }>;
    companies: Paginated<{
        id: number;
        code: string;
        name: string;
        company_type: string;
        parent_company_id: number | null;
        parent_company_name: string | null;
        legal_entities_count: number;
    }>;
}>();

const emit = defineEmits<{ (e: "navigate", key: string): void }>();

const hasCountries = computed(() => (props.countries ?? []).length > 0);

const createForm = useForm({
    code: "",
    name: "",
    company_type: "subsidiary",
    parent_company_id:
        props.allCompanies.find((c) => c.company_type === "parent")?.id ?? "",
    country_ids: [] as number[],
    starter_departments: "",
});

const toggleCreateCountry = (id: number): void => {
    const idx = createForm.country_ids.indexOf(id);
    if (idx >= 0) {
        createForm.country_ids.splice(idx, 1);
    } else {
        createForm.country_ids.push(id);
    }
};

const provisioningId = ref<number | null>(null);
const provisionForm = useForm({
    country_ids: [] as number[],
    starter_departments: "",
});

const openProvision = (company: { id: number; company_type: string }): void => {
    provisioningId.value = company.id;
    provisionForm.country_ids = [];
    provisionForm.starter_departments = "";
};

const toggleProvisionCountry = (id: number): void => {
    const idx = provisionForm.country_ids.indexOf(id);
    if (idx >= 0) {
        provisionForm.country_ids.splice(idx, 1);
    } else {
        provisionForm.country_ids.push(id);
    }
};

const editingId = ref<number | null>(null);
const editData = ref({
    code: "",
    name: "",
    company_type: "subsidiary",
    parent_company_id: "" as number | string,
});
</script>

<template>
    <Card>
        <CardHeader>
            <CardTitle class="text-base"
                >Head Office &amp; Group Subsidiaries ({{
                    companies.total
                }})</CardTitle
            >
            <CardDescription>
                Page {{ companies.current_page }} of {{ companies.last_page }} ·
                Create your Head Office or Subsidiary and optionally provision
                Country Legal Entities, Offices, and Starter Departments from
                your configured Countries &amp; Currencies.
            </CardDescription>
        </CardHeader>
        <CardContent class="space-y-4 text-xs">
            <!-- Guided Setup Prerequisite Banner -->
            <div
                v-if="!hasCountries"
                class="rounded-lg border border-amber-300 bg-amber-50 p-4 space-y-2"
            >
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <p class="font-bold text-amber-900">
                        Setup Prerequisite Required: Start with Countries &amp;
                        Currencies
                    </p>
                    <button
                        type="button"
                        class="inline-flex items-center rounded-md bg-amber-900 px-3 py-1.5 text-xs font-semibold text-white hover:bg-amber-800"
                        @click="emit('navigate', 'geo')"
                    >
                        Go to Countries &amp; Currencies →
                    </button>
                </div>
                <p class="text-amber-800">
                    Before creating your Head Office or Subsidiaries, follow
                    this setup order:
                </p>
                <ol
                    class="list-decimal list-inside space-y-0.5 text-amber-900 font-medium"
                >
                    <li>
                        <strong>Countries &amp; Currencies:</strong> Add your
                        currencies (e.g., USD, BDT) and countries (e.g., US, BD).
                    </li>
                    <li>
                        <strong>HQ &amp; Subsidiaries:</strong> Create your
                        parent Head Office first, then add subsidiary brands.
                    </li>
                    <li>
                        <strong>Legal Entities &amp; Branches:</strong> Link
                        country entities and branch offices under each company.
                    </li>
                    <li>
                        <strong>Departments:</strong> Create departments (e.g.,
                        HR, Payroll, Backoffice, IT, Legal, Accounts).
                    </li>
                </ol>
            </div>

            <form
                class="space-y-3 border-b pb-4"
                @submit.prevent="
                    createForm.post('/organization/companies', {
                        onSuccess: () => createForm.reset('code', 'name'),
                    })
                "
            >
                <div class="grid grid-cols-1 md:grid-cols-5 gap-2.5">
                    <select
                        v-model="createForm.company_type"
                        class="rounded-md border border-slate-300 px-3 py-2 text-xs"
                    >
                        <option value="subsidiary">
                            Subsidiary / Operating Brand
                        </option>
                        <option value="parent">
                            Head Office (Parent Company)
                        </option>
                    </select>
                    <select
                        v-model="createForm.parent_company_id"
                        :disabled="createForm.company_type === 'parent'"
                        class="rounded-md border border-slate-300 px-3 py-2 text-xs disabled:bg-slate-100"
                    >
                        <option value="">-- Reports to HQ (Auto) --</option>
                        <option
                            v-for="pc in allCompanies.filter(
                                (c) => c.company_type === 'parent',
                            )"
                            :key="pc.id"
                            :value="pc.id"
                        >
                            Parent: {{ pc.code }} · {{ pc.name }}
                        </option>
                    </select>
                    <Input
                        v-model="createForm.code"
                        placeholder="Code (Auto if blank)"
                    />
                    <Input
                        v-model="createForm.name"
                        placeholder="Company / Brand Name *"
                        required
                    />
                    <Button
                        type="submit"
                        :disabled="createForm.processing || !hasCountries"
                        >Add &amp; Setup</Button
                    >
                </div>

                <div
                    class="flex flex-wrap items-center gap-4 bg-slate-50 p-2.5 rounded border"
                >
                    <span class="font-semibold text-slate-700"
                        >Auto-Create Entities in:</span
                    >
                    <span
                        v-if="!hasCountries"
                        class="text-amber-700 font-medium"
                    >
                        No countries configured yet — complete Step 1 in
                        <strong>Countries &amp; Currencies</strong> first.
                    </span>
                    <label
                        v-for="c in countries ?? []"
                        :key="c.id"
                        class="inline-flex items-center gap-1.5 cursor-pointer"
                    >
                        <input
                            type="checkbox"
                            :checked="createForm.country_ids.includes(c.id)"
                            @change="toggleCreateCountry(c.id)"
                        />
                        <span>{{ c.name }} ({{ c.iso2 }})</span>
                    </label>
                    <div class="flex items-center gap-1.5 flex-1 min-w-[240px]">
                        <span class="font-semibold text-slate-700 shrink-0"
                            >Starter Depts:</span
                        >
                        <Input
                            v-model="createForm.starter_departments"
                            class="h-7 text-xs bg-white"
                            placeholder="Optional comma-separated departments"
                        />
                    </div>
                </div>
            </form>

            <div class="overflow-x-auto">
                <table class="w-full text-left">
                    <thead class="border-b bg-slate-50 text-slate-600">
                        <tr>
                            <th class="p-2.5">Code</th>
                            <th class="p-2.5">Company / Subsidiary Name</th>
                            <th class="p-2.5">Tier / Type</th>
                            <th class="p-2.5">Controlling HQ</th>
                            <th class="p-2.5">Legal Entities</th>
                            <th class="p-2.5 text-right">Actions</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y">
                        <template v-for="c in companies.data" :key="c.id">
                            <tr>
                                <td class="p-2.5 font-mono font-semibold">
                                    <Input
                                        v-if="editingId === c.id"
                                        v-model="editData.code"
                                        class="h-7 w-28 text-xs"
                                    />
                                    <span v-else>{{ c.code }}</span>
                                </td>
                                <td class="p-2.5 font-medium">
                                    <Input
                                        v-if="editingId === c.id"
                                        v-model="editData.name"
                                        class="h-7 text-xs"
                                    />
                                    <span v-else>{{ c.name }}</span>
                                </td>
                                <td class="p-2.5">
                                    <select
                                        v-if="editingId === c.id"
                                        v-model="editData.company_type"
                                        class="h-7 rounded border px-1.5 text-xs"
                                    >
                                        <option value="parent">
                                            Head Office (Parent)
                                        </option>
                                        <option value="subsidiary">
                                            Subsidiary
                                        </option>
                                    </select>
                                    <Badge
                                        v-else
                                        :variant="
                                            c.company_type === 'parent'
                                                ? 'default'
                                                : 'outline'
                                        "
                                    >
                                        {{
                                            c.company_type === "parent"
                                                ? "Head Office (HQ)"
                                                : "Subsidiary"
                                        }}
                                    </Badge>
                                </td>
                                <td class="p-2.5 text-slate-500">
                                    <select
                                        v-if="
                                            editingId === c.id &&
                                            editData.company_type ===
                                                'subsidiary'
                                        "
                                        v-model="editData.parent_company_id"
                                        class="h-7 rounded border px-1.5 text-xs"
                                    >
                                        <option value="">None</option>
                                        <option
                                            v-for="pc in allCompanies.filter(
                                                (x) =>
                                                    x.company_type ===
                                                        'parent' &&
                                                    x.id !== c.id,
                                            )"
                                            :key="pc.id"
                                            :value="pc.id"
                                        >
                                            {{ pc.name }}
                                        </option>
                                    </select>
                                    <span v-else>{{
                                        c.parent_company_name ??
                                        (c.company_type === "parent"
                                            ? "Top-Level Group HQ"
                                            : "—")
                                    }}</span>
                                </td>
                                <td class="p-2.5 font-mono">
                                    <Badge
                                        :variant="
                                            c.legal_entities_count > 0
                                                ? 'secondary'
                                                : 'destructive'
                                        "
                                    >
                                        {{ c.legal_entities_count }}
                                    </Badge>
                                </td>
                                <td
                                    class="p-2.5 text-right space-x-2 whitespace-nowrap"
                                >
                                    <template v-if="editingId === c.id">
                                        <Button
                                            size="sm"
                                            @click="
                                                router.patch(
                                                    `/organization/companies/${c.id}`,
                                                    editData,
                                                    {
                                                        onSuccess: () => {
                                                            editingId = null;
                                                        },
                                                    },
                                                )
                                            "
                                            >Save</Button
                                        >
                                        <Button
                                            size="sm"
                                            variant="ghost"
                                            @click="editingId = null"
                                            >Cancel</Button
                                        >
                                    </template>
                                    <template v-else>
                                        <button
                                            type="button"
                                            class="text-sky-700 font-semibold underline"
                                            @click="openProvision(c)"
                                        >
                                            Setup Countries &amp; Depts
                                        </button>
                                        <button
                                            type="button"
                                            class="text-emerald-700 font-medium underline"
                                            @click="
                                                () => {
                                                    editingId = c.id;
                                                    editData = {
                                                        code: c.code,
                                                        name: c.name,
                                                        company_type:
                                                            c.company_type,
                                                        parent_company_id:
                                                            c.parent_company_id ??
                                                            '',
                                                    };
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
                                                    `/organization/companies/${c.id}`,
                                                )
                                            "
                                        >
                                            Delete
                                        </button>
                                    </template>
                                </td>
                            </tr>
                            <tr
                                v-if="provisioningId === c.id"
                                class="bg-sky-50/70"
                            >
                                <td colspan="6" class="p-3">
                                    <form
                                        class="flex flex-wrap items-center gap-3"
                                        @submit.prevent="
                                            provisionForm.post(
                                                `/organization/companies/${c.id}/provision`,
                                                {
                                                    onSuccess: () => {
                                                        provisioningId = null;
                                                    },
                                                },
                                            )
                                        "
                                    >
                                        <span class="font-bold text-slate-900"
                                            >Setup {{ c.name }}:</span
                                        >
                                        <span
                                            v-if="!hasCountries"
                                            class="text-slate-500"
                                        >
                                            Configure countries in Countries
                                            &amp; Currencies first.
                                        </span>
                                        <label
                                            v-for="cnt in countries ?? []"
                                            :key="cnt.id"
                                            class="inline-flex items-center gap-1 cursor-pointer"
                                        >
                                            <input
                                                type="checkbox"
                                                :checked="
                                                    provisionForm.country_ids.includes(
                                                        cnt.id,
                                                    )
                                                "
                                                @change="
                                                    toggleProvisionCountry(
                                                        cnt.id,
                                                    )
                                                "
                                            />
                                            <span>{{ cnt.name }}</span>
                                        </label>
                                        <Input
                                            v-model="
                                                provisionForm.starter_departments
                                            "
                                            class="h-7 w-72 text-xs bg-white"
                                            placeholder="Optional comma-separated departments"
                                        />
                                        <Button
                                            type="submit"
                                            size="sm"
                                            :disabled="provisionForm.processing"
                                            >Create Entities &amp; Depts</Button
                                        >
                                        <Button
                                            type="button"
                                            size="sm"
                                            variant="ghost"
                                            @click="provisioningId = null"
                                            >Close</Button
                                        >
                                    </form>
                                </td>
                            </tr>
                        </template>
                    </tbody>
                </table>
            </div>

            <div
                v-if="companies.last_page > 1"
                class="flex flex-wrap gap-1 pt-2"
            >
                <template v-for="(lnk, i) in companies.links" :key="i">
                    <Link
                        v-if="lnk.url"
                        :href="lnk.url"
                        class="px-2.5 py-1 rounded border"
                        :class="
                            lnk.active ? 'bg-slate-900 text-white' : 'bg-white'
                        "
                        v-html="lnk.label"
                    />
                </template>
            </div>
        </CardContent>
    </Card>
</template>
