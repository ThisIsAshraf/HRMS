<script setup lang="ts">
import { useForm } from '@inertiajs/vue3';
import AppLayout from '@/Layouts/AppLayout.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import { Badge } from '@/components/ui/badge';

defineProps<{
    secret: string;
    qrCodeSvg: string;
    mfaEnabled: boolean;
}>();

const form = useForm({
    code: '',
});

const disableForm = useForm({
    current_password: '',
});

const submit = (): void => {
    form.post('/auth/mfa/setup', {
        onSuccess: () => form.reset('code'),
    });
};

const disableMfa = (): void => {
    if (!confirm('Disable Two-Factor Authentication (TOTP MFA) for your account?')) return;
    disableForm.post('/auth/mfa/disable', {
        onSuccess: () => disableForm.reset('current_password'),
    });
};
</script>

<template>
    <AppLayout>
        <div class="max-w-xl space-y-6">
            <Card>
                <CardHeader>
                    <div class="flex items-center justify-between">
                        <CardTitle>Two-Factor Authentication (TOTP MFA)</CardTitle>
                        <Badge :variant="mfaEnabled ? 'default' : 'secondary'">
                            {{ mfaEnabled ? 'Enabled' : 'Not Configured' }}
                        </Badge>
                    </div>
                    <CardDescription>
                        Scan this QR code with Google Authenticator, Microsoft Authenticator, or 1Password.
                    </CardDescription>
                </CardHeader>
                <CardContent class="space-y-5">
                    <div class="flex flex-col sm:flex-row items-center gap-6 p-4 rounded-lg border bg-white">
                        <!-- eslint-disable-next-line vue/no-v-html -->
                        <div class="shrink-0" v-html="qrCodeSvg" />
                        <div class="space-y-2 text-sm">
                            <p class="font-medium text-slate-900">Manual Setup Key</p>
                            <code class="block px-3 py-1.5 rounded bg-slate-100 font-mono text-xs break-all">
                                {{ secret }}
                            </code>
                            <p class="text-xs text-slate-500">
                                Required for HR Administrators, Payroll Officers, and Finance Officers.
                            </p>
                        </div>
                    </div>

                    <form class="space-y-4" @submit.prevent="submit">
                        <div class="space-y-1.5">
                            <Label for="code">Confirm 6-Digit Code</Label>
                            <Input id="code" v-model="form.code" maxlength="6" placeholder="123456" class="font-mono max-w-xs" required />
                            <p v-if="form.errors.code" class="text-xs text-red-600">{{ form.errors.code }}</p>
                        </div>
                        <Button type="submit" :disabled="form.processing">
                            {{ mfaEnabled ? 'Re-Enroll / Update TOTP MFA' : 'Activate TOTP MFA' }}
                        </Button>
                    </form>
                </CardContent>
            </Card>

            <!-- Disable MFA Section (Shown when enabled) -->
            <Card v-if="mfaEnabled" class="border-red-200">
                <CardHeader>
                    <CardTitle class="text-base text-red-700">Disable Two-Factor Authentication</CardTitle>
                    <CardDescription>
                        Changing phones or need to turn off MFA? Confirm your current password to disable TOTP MFA. You can re-enable it anytime above.
                    </CardDescription>
                </CardHeader>
                <CardContent>
                    <form class="space-y-4" @submit.prevent="disableMfa">
                        <div class="space-y-1.5">
                            <Label for="current_password">Current Password</Label>
                            <Input
                                id="current_password"
                                v-model="disableForm.current_password"
                                type="password"
                                placeholder="Enter your current password"
                                class="max-w-xs"
                                required
                            />
                            <p v-if="disableForm.errors.current_password" class="text-xs text-red-600">
                                {{ disableForm.errors.current_password }}
                            </p>
                        </div>
                        <Button type="submit" variant="destructive" :disabled="disableForm.processing">
                            {{ disableForm.processing ? 'Disabling...' : 'Disable TOTP MFA' }}
                        </Button>
                    </form>
                </CardContent>
            </Card>
        </div>
    </AppLayout>
</template>
