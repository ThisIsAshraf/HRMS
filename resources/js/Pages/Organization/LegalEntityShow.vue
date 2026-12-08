<script setup lang="ts">
import AppLayout from '@/Layouts/AppLayout.vue';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';

defineProps<{
    entity: {
        code: string;
        legal_name: string;
        country_name: string;
        currency_code: string;
        timezone: string;
        status: string;
    };
}>();
</script>

<template>
    <AppLayout>
        <Card>
            <CardHeader>
                <CardTitle>{{ entity.legal_name }} ({{ entity.code }})</CardTitle>
            </CardHeader>
            <CardContent class="text-sm space-y-2">
                <p><strong>Country:</strong> {{ entity.country_name }}</p>
                <p><strong>Base Currency:</strong> {{ entity.currency_code }}</p>
                <p><strong>Timezone:</strong> {{ entity.timezone }}</p>
                <p><strong>Status:</strong> {{ entity.status }}</p>
            </CardContent>
        </Card>
    </AppLayout>
</template>
