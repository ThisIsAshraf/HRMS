<script setup lang="ts">
import { ref } from 'vue';
import { Link, router } from '@inertiajs/vue3';
import { Plus, Search } from '@lucide/vue';
import AppLayout from '@/Layouts/AppLayout.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { Badge } from '@/components/ui/badge';

const props = defineProps<{
    employments: {
        data: Array<{
            id: number;
            uuid: string;
            employee_number: string;
            hire_date: string;
            first_name: string;
            last_name: string | null;
            legal_entity_code: string;
            legal_entity_name: string;
            country_name: string;
            status_code: string;
            status_name: string;
            branch_name: string | null;
            department_name: string | null;
            position_title: string | null;
        }>;
    };
    filters: { search: string };
}>();

const search = ref(props.filters.search ?? '');

const runSearch = (): void => {
    router.get('/employees', { search: search.value }, { preserveState: true, replace: true });
};
</script>

<template>
    <AppLayout>
        <div class="space-y-6">
            <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
                <div>
                    <h1 class="text-2xl font-bold tracking-tight text-slate-900">Employee Directory</h1>
                    <p class="text-sm text-slate-500">Scoped legal-entity employments linked to global employee identities.</p>
                </div>
                <Link href="/employees/create">
                    <Button>
                        <Plus class="w-4 h-4 mr-2" />
                        Onboard / Hire Employee
                    </Button>
                </Link>
            </div>

            <Card>
                <CardHeader class="flex flex-row items-center justify-between gap-4">
                    <CardTitle class="text-base">Active & Historical Employments</CardTitle>
                    <form class="flex items-center gap-2" @submit.prevent="runSearch">
                        <Input v-model="search" placeholder="Search name or employee #..." class="w-64" />
                        <Button type="submit" variant="secondary" size="sm">
                            <Search class="w-4 h-4" />
                        </Button>
                    </form>
                </CardHeader>
                <CardContent>
                    <div class="overflow-x-auto">
                        <table class="w-full text-sm text-left">
                            <thead class="border-b text-xs uppercase text-slate-500">
                                <tr>
                                    <th class="py-3 px-3">Emp #</th>
                                    <th class="py-3 px-3">Employee Name</th>
                                    <th class="py-3 px-3">Legal Entity / Country</th>
                                    <th class="py-3 px-3">Branch & Dept</th>
                                    <th class="py-3 px-3">Position</th>
                                    <th class="py-3 px-3">Status</th>
                                    <th class="py-3 px-3 text-right">Action</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y">
                                <tr v-for="emp in employments.data" :key="emp.id" class="hover:bg-slate-50">
                                    <td class="py-3 px-3 font-mono text-xs">{{ emp.employee_number }}</td>
                                    <td class="py-3 px-3 font-medium">{{ emp.first_name }} {{ emp.last_name }}</td>
                                    <td class="py-3 px-3">
                                        <div>{{ emp.legal_entity_name }}</div>
                                        <div class="text-xs text-slate-500">{{ emp.country_name }}</div>
                                    </td>
                                    <td class="py-3 px-3 text-xs">
                                        <div>{{ emp.branch_name ?? '—' }}</div>
                                        <div class="text-slate-500">{{ emp.department_name ?? '—' }}</div>
                                    </td>
                                    <td class="py-3 px-3">{{ emp.position_title ?? '—' }}</td>
                                    <td class="py-3 px-3">
                                        <Badge :variant="emp.status_code === 'active' ? 'default' : 'secondary'">
                                            {{ emp.status_name }}
                                        </Badge>
                                    </td>
                                    <td class="py-3 px-3 text-right">
                                        <Link :href="`/employees/${emp.uuid}`" class="text-emerald-600 hover:underline font-medium">
                                            Manage 360°
                                        </Link>
                                    </td>
                                </tr>
                                <tr v-if="employments.data.length === 0">
                                    <td colspan="7" class="py-8 text-center text-slate-500">
                                        No employments found in your authorized scope.
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </CardContent>
            </Card>
        </div>
    </AppLayout>
</template>
