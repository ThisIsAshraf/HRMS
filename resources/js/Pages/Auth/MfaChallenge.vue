<script setup lang="ts">
import { useForm } from '@inertiajs/vue3';
import { ShieldCheck } from '@lucide/vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';

const form = useForm({
    code: '',
});

const submit = (): void => {
    form.post('/auth/mfa/challenge', {
        onFinish: () => form.reset('code'),
    });
};
</script>

<template>
    <div class="min-h-screen flex items-center justify-center bg-slate-100 p-4">
        <Card class="w-full max-w-md">
            <CardHeader class="text-center">
                <div class="mx-auto w-11 h-11 rounded-xl bg-emerald-600 text-white flex items-center justify-center mb-2">
                    <ShieldCheck class="w-6 h-6" />
                </div>
                <CardTitle>Two-Factor Verification</CardTitle>
                <CardDescription>Enter the 6-digit code from your authenticator app.</CardDescription>
            </CardHeader>
            <CardContent>
                <form class="space-y-4" @submit.prevent="submit">
                    <div class="space-y-1.5">
                        <Label for="code">Authenticator Code</Label>
                        <Input
                            id="code"
                            v-model="form.code"
                            type="text"
                            inputmode="numeric"
                            maxlength="6"
                            placeholder="000000"
                            class="text-center tracking-widest text-lg font-mono"
                            required
                            autofocus
                        />
                        <p v-if="form.errors.code" class="text-xs text-red-600">{{ form.errors.code }}</p>
                    </div>
                    <Button type="submit" class="w-full" :disabled="form.processing">
                        Verify & Continue
                    </Button>
                </form>
            </CardContent>
        </Card>
    </div>
</template>
