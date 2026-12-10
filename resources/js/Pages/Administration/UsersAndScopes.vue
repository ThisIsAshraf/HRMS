<script setup lang="ts">
import { useForm } from '@inertiajs/vue3';
import AppLayout from '@/Layouts/AppLayout.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import { Badge } from '@/components/ui/badge';

const props = defineProps<{
    users: Array<{
        id: number;
        name: string;
        email: string;
        timezone: string;
        is_active: boolean;
        scopes: Array<{ id: number; role_name: string; scope_type: string; legal_entity_code: string | null }>;
    }>;
    roles: Array<{ id: number; code: string; name: string }>;
    legalEntities: Array<{ id: number; code: string; legal_name: string; timezone: string }>;
}>();

const form = useForm({
    name: '',
    email: '',
    password: '',
    timezone: 'Asia/Dhaka',
    role_id: props.roles[0]?.id ?? 1,
    scope_type: 'legal_entity',
    scope_id: props.legalEntities[0]?.id ?? '',
    include_children: true,
});
</script>

<template>
    <AppLayout>
        <div class="space-y-6">
            <div>
                <h1 class="text-2xl font-bold tracking-tight text-slate-900">Users, Roles & Organizational Scopes</h1>
                <p class="text-sm text-slate-500">Provision regional HR managers, payroll admins, and managers with strict legal-entity isolation.</p>
            </div>

            <div class="grid grid-cols-1 lg:grid-cols-3 gap-6">
                <Card>
                    <CardHeader>
                        <CardTitle class="text-base">Provision Scoped User</CardTitle>
                        <CardDescription>Creates an Argon2id account bound to a role and organizational boundary.</CardDescription>
                    </CardHeader>
                    <CardContent>
                        <form class="space-y-3" @submit.prevent="form.post('/administration/users', { onSuccess: () => form.reset('name', 'email', 'password') })">
                            <div>
                                <Label>Full Name</Label>
                                <Input v-model="form.name" placeholder="Tahmid Rahman" required />
                            </div>
                            <div>
                                <Label>Corporate Email</Label>
                                <Input v-model="form.email" type="email" placeholder="hr.bd@noorstaffing.com" required />
                            </div>
                            <div>
                                <Label>Temporary Password (min 10 chars)</Label>
                                <Input v-model="form.password" type="password" required />
                            </div>
                            <div>
                                <Label>System Role</Label>
                                <select v-model="form.role_id" class="mt-1 w-full rounded-md border border-slate-300 px-3 py-2 text-sm">
                                    <option v-for="r in roles" :key="r.id" :value="r.id">{{ r.name }}</option>
                                </select>
                            </div>
                            <div>
                                <Label>Access Scope Level</Label>
                                <select v-model="form.scope_type" class="mt-1 w-full rounded-md border border-slate-300 px-3 py-2 text-sm">
                                    <option value="global">Global (All Countries & Entities)</option>
                                    <option value="legal_entity">Specific Legal Entity (Country)</option>
                                </select>
                            </div>
                            <div v-if="form.scope_type === 'legal_entity'">
                                <Label>Authorized Legal Entity</Label>
                                <select v-model="form.scope_id" class="mt-1 w-full rounded-md border border-slate-300 px-3 py-2 text-sm">
                                    <option v-for="le in legalEntities" :key="le.id" :value="le.id">{{ le.code }} - {{ le.legal_name }}</option>
                                </select>
                            </div>
                            <div>
                                <Label>IANA Timezone</Label>
                                <Input v-model="form.timezone" placeholder="Asia/Dhaka" required />
                            </div>
                            <Button type="submit" size="sm" :disabled="form.processing">Create Scoped User</Button>
                        </form>
                    </CardContent>
                </Card>

                <Card class="lg:col-span-2">
                    <CardHeader><CardTitle class="text-base">Active Platform Users & Scope Bindings ({{ users.length }})</CardTitle></CardHeader>
                    <CardContent class="space-y-3 text-xs">
                        <div v-for="u in users" :key="u.id" class="p-3 rounded border bg-slate-50 flex flex-col sm:flex-row sm:items-center sm:justify-between gap-2">
                            <div>
                                <p class="font-semibold text-sm text-slate-900">{{ u.name }} <span class="font-normal text-slate-500">({{ u.email }})</span></p>
                                <p class="text-slate-500">Timezone: {{ u.timezone }}</p>
                            </div>
                            <div class="flex flex-wrap gap-1.5">
                                <Badge v-for="s in u.scopes" :key="s.id" variant="secondary">
                                    {{ s.role_name }} · {{ s.scope_type === 'global' ? 'Global' : (s.legal_entity_code ?? s.scope_type) }}
                                </Badge>
                            </div>
                        </div>
                    </CardContent>
                </Card>
            </div>
        </div>
    </AppLayout>
</template>
