<script setup lang="ts">
import AppLayout from '@/Layouts/AppLayout.vue';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { Badge } from '@/components/ui/badge';

defineProps<{
    loginLogs: Array<{ id: number; email_attempted: string | null; auth_method: string; status: string; ip_address: string | null; logged_at: string }>;
    securityEvents: Array<{ id: number; event_type: string; severity: string; ip_address: string | null; occurred_at: string }>;
    dataAccessLogs: Array<{ id: number; user_id: number; resource_type: string; access_type: string; accessed_at: string }>;
    auditLogs: Array<{ id: number; event: string; auditable_type: string; auditable_id: number; occurred_at: string }>;
}>();
</script>

<template>
    <AppLayout>
        <div class="space-y-6">
            <div>
                <h1 class="text-2xl font-bold tracking-tight text-slate-900">Immutable Security & Audit Trail</h1>
                <p class="text-sm text-slate-500">Append-only authentication logs, scope violation events, sensitive PII reads, and model mutations.</p>
            </div>

            <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
                <Card>
                    <CardHeader><CardTitle class="text-base">Security Events ({{ securityEvents.length }})</CardTitle></CardHeader>
                    <CardContent class="space-y-2 text-xs">
                        <div v-for="ev in securityEvents" :key="ev.id" class="p-2 rounded border flex justify-between">
                            <span><strong>{{ ev.event_type }}</strong> · {{ ev.occurred_at }}</span>
                            <Badge variant="destructive">{{ ev.severity }}</Badge>
                        </div>
                    </CardContent>
                </Card>

                <Card>
                    <CardHeader><CardTitle class="text-base">Authentication & MFA Logs ({{ loginLogs.length }})</CardTitle></CardHeader>
                    <CardContent class="space-y-2 text-xs">
                        <div v-for="lg in loginLogs" :key="lg.id" class="p-2 rounded border flex justify-between">
                            <span>{{ lg.email_attempted }} ({{ lg.auth_method }})</span>
                            <Badge :variant="lg.status === 'success' ? 'default' : 'secondary'">{{ lg.status }}</Badge>
                        </div>
                    </CardContent>
                </Card>

                <Card>
                    <CardHeader><CardTitle class="text-base">Sensitive PII & Report Access Logs ({{ dataAccessLogs.length }})</CardTitle></CardHeader>
                    <CardContent class="space-y-2 text-xs">
                        <div v-for="da in dataAccessLogs" :key="da.id" class="p-2 rounded border flex justify-between">
                            <span>User #{{ da.user_id }} · {{ da.resource_type }} ({{ da.access_type }})</span>
                            <span class="text-slate-500">{{ da.accessed_at }}</span>
                        </div>
                    </CardContent>
                </Card>

                <Card>
                    <CardHeader><CardTitle class="text-base">Database Mutation Audit Logs ({{ auditLogs.length }})</CardTitle></CardHeader>
                    <CardContent class="space-y-2 text-xs">
                        <div v-for="al in auditLogs" :key="al.id" class="p-2 rounded border flex justify-between">
                            <span><strong>{{ al.event }}</strong> · {{ al.auditable_type }} #{{ al.auditable_id }}</span>
                            <span class="text-slate-500">{{ al.occurred_at }}</span>
                        </div>
                    </CardContent>
                </Card>
            </div>
        </div>
    </AppLayout>
</template>
