<script setup lang="ts">
import { ref } from 'vue';
import { Link, router, useForm } from '@inertiajs/vue3';
import { Plus, Search, Download, Upload } from '@lucide/vue';
import AppLayout from '@/Layouts/AppLayout.vue';
import FileDropzone from '@/components/FileDropzone.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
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
        current_page: number;
        last_page: number;
        total: number;
        links: Array<{ url: string | null; label: string; active: boolean }>;
    };
    filters: { search: string };
}>();

const search = ref(props.filters.search ?? '');

const bulkForm = useForm<{ file: File | null }>({
    file: null,
});

const runSearch = (): void => {
    router.get('/employees', { search: search.value }, { preserveState: true, replace: true });
};

const submitBulk = (): void => {
    if (!bulkForm.file) return;
    bulkForm.post('/employees/bulk-import', {
        forceFormData: true,
        onSuccess: () => bulkForm.reset('file'),
    });
};

const deleteEmployee = (uuid: string, empNum: string): void => {
    if (confirm(`Archive / delete employee ${empNum}?`)) {
        router.delete(`/employees/${uuid}`);
    }
};
</script>

<template>
    <AppLayout>
        <div class="space-y-6">
            <div class="flex flex-wrap items-center justify-between gap-3">
                <div>
                    <h1 class="text-2xl font-bold tracking-tight text-slate-900">Employee Directory & Bulk Onboarding</h1>
                    <p class="text-sm text-slate-500">Scoped legal-entity employments, bulk CSV import, 360° management, and lifecycle actions.</p>
                </div>
                <div class="flex flex-wrap items-center gap-2">
                    <a href="/employees/bulk-template">
                        <Button variant="outline" size="sm">
                            <Download class="w-4 h-4 mr-1.5" />
                            Download CSV Template
                        </Button>
                    </a>
                    <Link href="/employees/create">
                        <Button size="sm">
                            <Plus class="w-4 h-4 mr-1.5" />
                            Onboard / Hire Employee
                        </Button>
                    </Link>
                </div>
            </div>

            <!-- Bulk Employee Import Card with Styled Dropzone -->
            <Card>
                <CardHeader class="pb-3">
                    <CardTitle class="text-base">Bulk Employee Import (CSV / Excel)</CardTitle>
                    <CardDescription>Upload a CSV with personal bio, contacts, legal entity, branch, department, position, salary, emergency contact, and dependent details.</CardDescription>
                </CardHeader>
                <CardContent>
                    <form class="flex flex-col sm:flex-row sm:items-center gap-4" @submit.prevent="submitBulk">
                        <div class="flex-1 max-w-xl">
                            <FileDropzone
                                v-model="bulkForm.file"
                                accept=".csv,text/csv"
                                label="Upload Employee Onboarding CSV File"
                                hint="Accepted format: .csv (UTF-8) · Download the sample template above first"
                                compact
                                required
                            />
                        </div>
                        <Button type="submit" :disabled="bulkForm.processing || !bulkForm.file">
                            <Upload class="w-4 h-4 mr-2" />
                            {{ bulkForm.processing ? 'Importing...' : 'Import Employees in Bulk' }}
                        </Button>
                    </form>
                </CardContent>
            </Card>

            <!-- Paginated Employee Directory -->
            <Card>
                <CardHeader class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
                    <div>
                        <CardTitle class="text-base">Employments ({{ employments.total }} total)</CardTitle>
                        <p class="text-xs text-slate-500">Page {{ employments.current_page }} of {{ employments.last_page }}</p>
                    </div>
                    <form class="flex items-center gap-2" @submit.prevent="runSearch">
                        <Input v-model="search" placeholder="Search name or employee #..." class="w-60" />
                        <Button type="submit" variant="secondary" size="sm">
                            <Search class="w-4 h-4" />
                        </Button>
                    </form>
                </CardHeader>
                <CardContent class="space-y-4">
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
                                    <th class="py-3 px-3 text-right">Actions</th>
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
                                    <td class="py-3 px-3 text-right space-x-2 whitespace-nowrap">
                                        <Link :href="`/employees/${emp.uuid}`" class="text-emerald-600 hover:underline font-medium">
                                            Edit / 360°
                                        </Link>
                                        <button type="button" class="text-red-600 hover:underline text-xs" @click="deleteEmployee(emp.uuid, emp.employee_number)">
                                            Delete
                                        </button>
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

                    <div v-if="employments.last_page > 1" class="flex flex-wrap gap-1 pt-2">
                        <template v-for="(lnk, idx) in employments.links" :key="idx">
                            <Link
                                v-if="lnk.url"
                                :href="lnk.url"
                                class="px-2.5 py-1 rounded border text-xs"
                                :class="lnk.active ? 'bg-slate-900 text-white' : 'bg-white text-slate-700 hover:bg-slate-100'"
                                v-html="lnk.label"
                            />
                        </template>
                    </div>
                </CardContent>
            </Card>
        </div>
    </AppLayout>
</template>
