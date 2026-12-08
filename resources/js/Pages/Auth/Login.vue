<script setup lang="ts">
import { useForm, usePage } from '@inertiajs/vue3';
import { Globe, Lock } from '@lucide/vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import { Separator } from '@/components/ui/separator';
import type { PageProps } from '@/types';

defineProps<{
    ssoEnabled: {
        google: boolean;
        microsoft: boolean;
    };
}>();

const page = usePage<PageProps>();

const form = useForm({
    email: 'admin@noorstaffing.com',
    password: '',
    remember: false,
});

const submit = (): void => {
    form.post('/login', {
        onFinish: () => form.reset('password'),
    });
};
</script>

<template>
    <div class="min-h-screen flex items-center justify-center bg-slate-100 p-4">
        <Card class="w-full max-w-md shadow-lg">
            <CardHeader class="space-y-1 text-center">
                <div class="mx-auto w-11 h-11 rounded-xl bg-slate-900 text-emerald-400 flex items-center justify-center mb-2">
                    <Globe class="w-6 h-6" />
                </div>
                <CardTitle class="text-xl font-bold">Enterprise HRMS</CardTitle>
                <CardDescription>Noor Staffing Group — Multi-Country Workforce Platform</CardDescription>
            </CardHeader>

            <CardContent class="space-y-4">
                <div
                    v-if="page.props.flash.error"
                    class="rounded-md bg-red-50 border border-red-200 p-3 text-xs text-red-700"
                >
                    {{ page.props.flash.error }}
                </div>

                <form class="space-y-4" @submit.prevent="submit">
                    <div class="space-y-1.5">
                        <Label for="email">Corporate Email</Label>
                        <Input id="email" v-model="form.email" type="email" required autofocus />
                        <p v-if="form.errors.email" class="text-xs text-red-600">{{ form.errors.email }}</p>
                    </div>

                    <div class="space-y-1.5">
                        <Label for="password">Password</Label>
                        <Input id="password" v-model="form.password" type="password" required />
                        <p v-if="form.errors.password" class="text-xs text-red-600">{{ form.errors.password }}</p>
                    </div>

                    <Button type="submit" class="w-full" :disabled="form.processing">
                        <Lock class="w-4 h-4 mr-2" />
                        {{ form.processing ? 'Signing in...' : 'Sign In' }}
                    </Button>
                </form>

                <div class="relative my-2">
                    <Separator />
                    <span class="absolute left-1/2 top-1/2 -translate-x-1/2 -translate-y-1/2 bg-white px-2 text-xs text-slate-400">
                        Corporate SSO
                    </span>
                </div>

                <div class="grid grid-cols-2 gap-2">
                    <a
                        href="/auth/sso/google/redirect"
                        class="inline-flex items-center justify-center rounded-md border border-slate-200 bg-white px-3 py-2 text-xs font-medium text-slate-700 hover:bg-slate-50"
                    >
                        Google Workspace
                    </a>
                    <a
                        href="/auth/sso/microsoft/redirect"
                        class="inline-flex items-center justify-center rounded-md border border-slate-200 bg-white px-3 py-2 text-xs font-medium text-slate-700 hover:bg-slate-50"
                    >
                        Microsoft Entra ID
                    </a>
                </div>
            </CardContent>
        </Card>
    </div>
</template>
