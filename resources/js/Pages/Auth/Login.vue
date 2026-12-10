<script setup lang="ts">
import { computed } from 'vue';
import { useForm, usePage } from '@inertiajs/vue3';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';

const page = usePage<{ platformSettings?: Record<string, string> }>();
const cfg = computed(() => page.props.platformSettings ?? {});

const form = useForm({
    email: 'admin@noorstaffing.com',
    password: 'Password@12345',
    remember: false,
});

const submit = (): void => {
    form.post('/login', {
        onFinish: () => form.reset('password'),
    });
};
</script>

<template>
    <div class="min-h-screen flex items-center justify-center bg-slate-950 px-4" :style="{ backgroundColor: cfg.sidebar_color || '#0f172a' }">
        <Card class="w-full max-w-md border-slate-800 bg-white shadow-2xl">
            <CardHeader class="space-y-2 text-center">
                <div class="flex justify-center">
                    <img
                        v-if="cfg.logo_url && (cfg.show_logo ?? '1') === '1'"
                        :src="cfg.logo_url"
                        alt="Logo"
                        :style="{ maxHeight: `${cfg.logo_max_height || 48}px`, maxWidth: `${cfg.logo_max_width || 200}px` }"
                        class="object-contain"
                    />
                    <div v-else class="inline-flex items-center justify-center px-3 py-1 rounded-full bg-slate-100 text-slate-900 font-bold text-xs tracking-wider">
                        {{ cfg.org_prefix || 'NSG' }} · {{ cfg.site_title || 'Noor Staffing Group' }}
                    </div>
                </div>
                <CardTitle class="text-2xl font-bold tracking-tight">
                    {{ cfg.login_headline || 'Enterprise Workforce Intelligence' }}
                </CardTitle>
                <CardDescription>
                    {{ cfg.login_subtitle || 'Secure multi-country HR, payroll, attendance, and compliance management.' }}
                </CardDescription>
            </CardHeader>
            <CardContent>
                <form class="space-y-4" @submit.prevent="submit">
                    <div>
                        <Label for="email">Corporate Email</Label>
                        <Input id="email" v-model="form.email" type="email" required autofocus class="mt-1" />
                        <p v-if="form.errors.email" class="mt-1 text-xs text-red-600">{{ form.errors.email }}</p>
                    </div>
                    <div>
                        <Label for="password">Password</Label>
                        <Input id="password" v-model="form.password" type="password" required class="mt-1" />
                    </div>
                    <Button type="submit" class="w-full" :style="{ backgroundColor: cfg.primary_color || '#0284c7' }" :disabled="form.processing">
                        {{ form.processing ? 'Authenticating...' : 'Sign In to Workspace' }}
                    </Button>
                </form>

                <div class="mt-5 pt-4 border-t text-center space-y-2">
                    <p class="text-[11px] text-slate-500">
                        {{ cfg.login_footer || 'Authorized Personnel Only. All activities are monitored and audited.' }}
                    </p>
                    <div class="flex justify-center gap-3 text-xs">
                        <a href="/auth/sso/google/redirect" class="text-blue-600 hover:underline">Google Workspace SSO</a>
                        <span>·</span>
                        <a href="/auth/sso/microsoft/redirect" class="text-blue-600 hover:underline">Microsoft Entra SSO</a>
                    </div>
                </div>
            </CardContent>
        </Card>
    </div>
</template>
