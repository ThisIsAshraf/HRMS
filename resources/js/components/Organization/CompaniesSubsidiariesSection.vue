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
    allCompanies: Array<{
        id: number;
        code: string;
        name: string;
        company_type: string;
    }>;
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

const createForm = useForm({
    code: "",
    name: "",
    company_type: "subsidiary",
    parent_company_id:
        props.allCompanies.find((c) => c.company_type === "parent")?.id ?? "",
});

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
                Define Noor Staffing Group HQ (Parent) and all Operating
                Subsidiaries (Choice Staffing, Global Health Care, Noor Locums,
                Star Hospitality, NSGDOe, Flatrate, etc.).
            </CardDescription>
        </CardHeader>
        <CardContent class="space-y-4 text-xs">
            <form
                class="grid grid-cols-1 md:grid-cols-5 gap-2.5 border-b pb-4"
                @submit.prevent="
                    createForm.post('/organization/companies', {
                        onSuccess: () => createForm.reset('code', 'name'),
                    })
                "
            >
                <select
                    v-model="createForm.company_type"
                    class="rounded-md border border-slate-300 px-3 py-2 text-xs"
                >
                    <option value="parent">Head Office (Parent Company)</option>
                    <option value="subsidiary">
                        Subsidiary / Operating Brand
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
                    placeholder="Company Name (e.g. Choice Staffing) *"
                    required
                />
                <Button type="submit" :disabled="createForm.processing"
                    >Add Company / Subsidiary</Button
                >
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
                        <tr v-for="c in companies.data" :key="c.id">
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
                                        editData.company_type === 'subsidiary'
                                    "
                                    v-model="editData.parent_company_id"
                                    class="h-7 rounded border px-1.5 text-xs"
                                >
                                    <option value="">None</option>
                                    <option
                                        v-for="pc in allCompanies.filter(
                                            (x) =>
                                                x.company_type === 'parent' &&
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
                                {{ c.legal_entities_count }}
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
