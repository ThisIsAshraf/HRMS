<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import AppLayout from '@/Layouts/AppLayout.vue';
import MilestoneAlertsWidget, { type MilestoneAlertItem } from '@/components/Dashboard/MilestoneAlertsWidget.vue';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import { Badge } from '@/components/ui/badge';

interface LegalEntitySummary {
    id: number;
    uuid: string;
    code: string;
    legal_name: string;
    timezone: string;
    status: string;
    country_name: string;
    country_iso2: string;
    currency_code: string;
    currency_symbol: string;
}

defineProps<{
    legalEntities: LegalEntitySummary[];
    metrics: {
        legal_entities_count: number;
        branches_count: number;
        active_employees_count: number;
    };
    milestoneAlerts?: {
        popup_enabled: boolean;
        dismissed_today: boolean;
        lead_days: number;
        counts: {
            anniversary: number;
            birthday: number;
            probation: number;
            contract: number;
            total: number;
        };
        items: MilestoneAlertItem[];
    };
}>();
</script>

<template>
    <AppLayout>
        <div class="space-y-6">
            <div>
                <h1 class="text-2xl font-bold tracking-tight text-slate-900">Global Workforce &amp; Legal Entities</h1>
                <p class="text-sm text-slate-500">
                    Centralized multi-company, multi-country operations with strict legal-entity isolation.
                </p>
            </div>

            <!-- KPI Cards -->
            <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
                <Card>
                    <CardHeader class="pb-2">
                        <CardDescription>Authorized Legal Entities</CardDescription>
                        <CardTitle class="text-3xl">{{ metrics.legal_entities_count }}</CardTitle>
                    </CardHeader>
                </Card>
                <Card>
                    <CardHeader class="pb-2">
                        <CardDescription>Operational Branches</CardDescription>
                        <CardTitle class="text-3xl">{{ metrics.branches_count }}</CardTitle>
                    </CardHeader>
                </Card>
                <Card>
                    <CardHeader class="pb-2">
                        <CardDescription>Active Employments</CardDescription>
                        <CardTitle class="text-3xl">{{ metrics.active_employees_count }}</CardTitle>
                    </CardHeader>
                </Card>
            </div>

            <!-- Upcoming Anniversaries, Birthdays & HR Alerts (Popup + Paginated Widget) -->
            <MilestoneAlertsWidget
                v-if="milestoneAlerts"
                :milestone-alerts="milestoneAlerts"
            />

            <!-- Legal Entities Grid -->
            <Card>
                <CardHeader>
                    <CardTitle>Registered Legal Entities in Your Scope</CardTitle>
                    <CardDescription>Each legal entity enforces isolated payroll, currency, timezone, and statutory policies.</CardDescription>
                </CardHeader>
                <CardContent>
                    <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-4">
                        <Link
                            v-for="entity in legalEntities"
                            :key="entity.id"
                            :href="`/organization/legal-entities/${entity.uuid}`"
                            class="block p-4 rounded-lg border border-slate-200 bg-white hover:border-emerald-500 transition"
                        >
                            <div class="flex items-center justify-between mb-2">
                                <Badge variant="outline">{{ entity.code }}</Badge>
                                <Badge>{{ entity.currency_code }} ({{ entity.currency_symbol }})</Badge>
                            </div>
                            <p class="font-semibold text-slate-900">{{ entity.legal_name }}</p>
                            <p class="text-xs text-slate-500 mt-1">{{ entity.country_name }} · {{ entity.timezone }}</p>
                        </Link>
                    </div>
                </CardContent>
            </Card>
        </div>
    </AppLayout>
</template>
