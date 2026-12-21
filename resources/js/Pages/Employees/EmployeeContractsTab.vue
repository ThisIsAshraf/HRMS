<script setup lang="ts">
import { computed, ref } from "vue";
import { router } from "@inertiajs/vue3";
import SearchableSelect from "@/components/SearchableSelect.vue";
import { Button } from "@/components/ui/button";
import { Input } from "@/components/ui/input";
import { Badge } from "@/components/ui/badge";
import { Card, CardContent, CardHeader, CardTitle } from "@/components/ui/card";

const props = defineProps<{
    employmentUuid: string;
    contracts: any[];
    managers: any[];
    contractForm: any;
    mgrForm: any;
    managerSelectOptions: any[];
    availableManagers: any[];
    perPage?: number;
}>();

const pageSize = computed(() => props.perPage ?? 15);
const contractSearch = ref("");
const contractPage = ref(1);
const mgrSearch = ref("");
const mgrPage = ref(1);

const filteredContracts = computed(() => {
    const q = contractSearch.value.trim().toLowerCase();
    if (!q) return props.contracts ?? [];
    return (props.contracts ?? []).filter((c) =>
        `${c.contract_number} ${c.contract_type} ${c.status}`.toLowerCase().includes(q),
    );
});
const contractTotalPages = computed(() => Math.max(1, Math.ceil(filteredContracts.value.length / pageSize.value)));
const pagedContracts = computed(() => {
    const start = (Math.min(contractPage.value, contractTotalPages.value) - 1) * pageSize.value;
    return filteredContracts.value.slice(start, start + pageSize.value);
});

const filteredManagers = computed(() => {
    const q = mgrSearch.value.trim().toLowerCase();
    if (!q) return props.managers ?? [];
    return (props.managers ?? []).filter((m) =>
        `${m.first_name} ${m.last_name} ${m.employee_number} ${m.manager_type}`.toLowerCase().includes(q),
    );
});
const mgrTotalPages = computed(() => Math.max(1, Math.ceil(filteredManagers.value.length / pageSize.value)));
const pagedManagers = computed(() => {
    const start = (Math.min(mgrPage.value, mgrTotalPages.value) - 1) * pageSize.value;
    return filteredManagers.value.slice(start, start + pageSize.value);
});

const deleteContract = (id: number) => {
    if (!confirm("Delete this contract permanently?")) return;
    router.delete(`/employees/${employmentUuid}/contracts/${id}`, { preserveScroll: true });
};
const deleteManager = (id: number) => {
    if (!confirm("Remove this reporting manager?")) return;
    router.delete(`/employees/${employmentUuid}/managers/${id}`, { preserveScroll: true });
};
</script>

<template>
    <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
        <Card>
            <CardHeader class="pb-3">
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <CardTitle class="text-base">Employment Contracts ({{ filteredContracts.length }})</CardTitle>
                    <Input
                        v-model="contractSearch"
                        placeholder="Search contracts..."
                        class="w-44 h-8 text-xs"
                        @input="contractPage = 1"
                    />
                </div>
            </CardHeader>
            <CardContent class="space-y-3">
                <form
                    class="space-y-2"
                    @submit.prevent="contractForm.post(`/employees/${employmentUuid}/contracts`)"
                >
                    <div class="grid grid-cols-2 gap-2">
                        <Input v-model="contractForm.contract_number" placeholder="CTR-001" required />
                        <select v-model="contractForm.contract_type" class="rounded-md border border-slate-300 px-2 py-1.5 text-sm">
                            <option value="permanent">Permanent</option>
                            <option value="fixed_term">Fixed Term</option>
                            <option value="probationary">Probationary</option>
                        </select>
                    </div>
                    <div class="grid grid-cols-2 gap-2">
                        <Input v-model="contractForm.start_date" type="date" required />
                        <Input v-model="contractForm.notice_period_days" type="number" required />
                    </div>
                    <Button type="submit" size="sm">Issue Contract</Button>
                </form>

                <div class="border-t pt-3 space-y-1.5 text-xs">
                    <div v-if="pagedContracts.length === 0" class="p-3 text-center text-slate-500 border rounded-lg bg-slate-50">
                        No contracts found.
                    </div>
                    <div
                        v-for="c in pagedContracts"
                        :key="c.id"
                        class="px-3 py-2 rounded-lg bg-slate-50/80 border border-slate-200 flex items-center justify-between gap-2"
                    >
                        <span>
                            <strong>{{ c.contract_number }}</strong> ({{ c.contract_type }} · {{ c.notice_period_days }}d notice)
                        </span>
                        <div class="flex items-center gap-1.5 shrink-0">
                            <Badge>{{ c.status }}</Badge>
                            <button
                                type="button"
                                class="px-2.5 py-1 text-xs font-medium rounded-md border border-red-200 bg-white text-red-600 hover:bg-red-50"
                                @click="deleteContract(c.id)"
                            >
                                Delete
                            </button>
                        </div>
                    </div>
                    <div v-if="contractTotalPages > 1" class="flex items-center justify-between pt-2 text-slate-600">
                        <span>Page {{ contractPage }} of {{ contractTotalPages }}</span>
                        <div class="flex gap-1.5">
                            <Button size="sm" variant="outline" :disabled="contractPage <= 1" @click="contractPage--">Prev</Button>
                            <Button size="sm" variant="outline" :disabled="contractPage >= contractTotalPages" @click="contractPage++">Next</Button>
                        </div>
                    </div>
                </div>
            </CardContent>
        </Card>

        <Card>
            <CardHeader class="pb-3">
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <CardTitle class="text-base">Reporting Line & Managers ({{ filteredManagers.length }})</CardTitle>
                    <Input
                        v-model="mgrSearch"
                        placeholder="Search managers..."
                        class="w-44 h-8 text-xs"
                        @input="mgrPage = 1"
                    />
                </div>
            </CardHeader>
            <CardContent class="space-y-3">
                <form
                    class="space-y-2"
                    @submit.prevent="mgrForm.post(`/employees/${employmentUuid}/managers`)"
                >
                    <div class="grid grid-cols-2 gap-2">
                        <SearchableSelect
                            v-model="mgrForm.manager_employment_id"
                            :options="managerSelectOptions"
                            placeholder="Select reporting manager..."
                            search-placeholder="Search name or emp #..."
                        />
                        <select v-model="mgrForm.manager_type" class="rounded-md border border-slate-300 px-2 py-1.5 text-sm">
                            <option value="primary">Primary Line Manager</option>
                            <option value="dotted_line">Dotted-Line / Matrix</option>
                            <option value="functional">Functional Lead</option>
                        </select>
                    </div>
                    <Button type="submit" size="sm" :disabled="availableManagers.length === 0">Assign Manager</Button>
                </form>

                <div class="border-t pt-3 space-y-1.5 text-xs">
                    <div v-if="pagedManagers.length === 0" class="p-3 text-center text-slate-500 border rounded-lg bg-slate-50">
                        No managers assigned.
                    </div>
                    <div
                        v-for="m in pagedManagers"
                        :key="m.id"
                        class="px-3 py-2 rounded-lg bg-slate-50/80 border border-slate-200 flex items-center justify-between gap-2"
                    >
                        <span>
                            <strong>{{ m.first_name }} {{ m.last_name }}</strong> ({{ m.employee_number }})
                        </span>
                        <div class="flex items-center gap-1.5 shrink-0">
                            <Badge variant="outline">{{ m.manager_type }}</Badge>
                            <button
                                type="button"
                                class="px-2.5 py-1 text-xs font-medium rounded-md border border-red-200 bg-white text-red-600 hover:bg-red-50"
                                @click="deleteManager(m.id)"
                            >
                                Delete
                            </button>
                        </div>
                    </div>
                    <div v-if="mgrTotalPages > 1" class="flex items-center justify-between pt-2 text-slate-600">
                        <span>Page {{ mgrPage }} of {{ mgrTotalPages }}</span>
                        <div class="flex gap-1.5">
                            <Button size="sm" variant="outline" :disabled="mgrPage <= 1" @click="mgrPage--">Prev</Button>
                            <Button size="sm" variant="outline" :disabled="mgrPage >= mgrTotalPages" @click="mgrPage++">Next</Button>
                        </div>
                    </div>
                </div>
            </CardContent>
        </Card>
    </div>
</template>
