<script setup lang="ts">
import { useForm } from "@inertiajs/vue3";
import { Button } from "@/components/ui/button";
import { Input } from "@/components/ui/input";
import { Label } from "@/components/ui/label";
import {
    Card,
    CardContent,
    CardDescription,
    CardHeader,
    CardTitle,
} from "@/components/ui/card";

const props = defineProps<{ settings: Record<string, string> }>();

const form = useForm({
    maintenance_mode_enabled: props.settings.maintenance_mode_enabled ?? "0",
    maintenance_title: props.settings.maintenance_title ?? "Scheduled Maintenance Window",
    maintenance_message:
        props.settings.maintenance_message ??
        "We are performing scheduled system upgrades. Please check back shortly.",
    maintenance_eta: props.settings.maintenance_eta ?? "",
    maintenance_allowed_ips: props.settings.maintenance_allowed_ips ?? "",
    maintenance_bypass_token: props.settings.maintenance_bypass_token ?? "",
    maintenance_retry_after: props.settings.maintenance_retry_after ?? "300",
    error_page_title: props.settings.error_page_title ?? "Unable to Complete Request",
    error_page_message:
        props.settings.error_page_message ??
        "A temporary system issue occurred. Raw diagnostics are hidden for security.",
    error_redirect_on_forbidden: props.settings.error_redirect_on_forbidden ?? "1",
});
</script>

<template>
    <form
        class="space-y-5"
        @submit.prevent="form.post('/administration/settings/maintenance')"
    >
        <Card>
            <CardHeader class="flex flex-row items-center justify-between">
                <div>
                    <CardTitle class="text-base">Maintenance Window & Error Page Controls</CardTitle>
                    <CardDescription>
                        Manage scheduled downtime, bypass tokens, and user-friendly error pages without exposing PHP or SQL traces.
                    </CardDescription>
                </div>
                <Button :disabled="form.processing" type="submit">Save Maintenance & Error Settings</Button>
            </CardHeader>
            <CardContent class="space-y-4 text-xs">
                <label class="flex items-center gap-2 rounded-lg border bg-amber-50/60 p-3 cursor-pointer">
                    <input
                        type="checkbox"
                        :checked="form.maintenance_mode_enabled === '1'"
                        @change="form.maintenance_mode_enabled = ($event.target as HTMLInputElement).checked ? '1' : '0'"
                    />
                    <span><strong class="text-slate-900">Enable Maintenance Window</strong> — Global super admins and allowlisted IPs retain access.</span>
                </label>

                <div class="grid grid-cols-1 md:grid-cols-3 gap-3">
                    <div>
                        <Label>Maintenance Title</Label>
                        <Input class="mt-1" v-model="form.maintenance_title" />
                    </div>
                    <div>
                        <Label>Estimated Return (ETA)</Label>
                        <Input class="mt-1" placeholder="e.g. 2026-12-20 18:00 UTC" v-model="form.maintenance_eta" />
                    </div>
                    <div>
                        <Label>Retry-After (seconds)</Label>
                        <Input class="mt-1" type="number" min="60" max="86400" v-model="form.maintenance_retry_after" />
                    </div>
                </div>

                <div>
                    <Label>Maintenance Message</Label>
                    <textarea
                        v-model="form.maintenance_message"
                        rows="2"
                        class="mt-1 w-full rounded-md border border-slate-300 px-3 py-2 text-xs"
                    ></textarea>
                </div>

                <div class="grid grid-cols-1 md:grid-cols-2 gap-3">
                    <div>
                        <Label>Allowlisted IP Addresses (comma-separated)</Label>
                        <Input class="mt-1 font-mono" placeholder="203.0.113.10, 198.51.100.4" v-model="form.maintenance_allowed_ips" />
                    </div>
                    <div>
                        <Label>Emergency Bypass Token (?maintenance_bypass=...)</Label>
                        <Input class="mt-1 font-mono" placeholder="optional secret token" v-model="form.maintenance_bypass_token" />
                    </div>
                </div>

                <div class="border-t pt-4 space-y-3">
                    <p class="font-semibold text-sm text-slate-900">Auto-Generated Error Page & Access Control</p>
                    <label class="flex items-center gap-2 rounded-lg border bg-slate-50 p-3 cursor-pointer">
                        <input
                            type="checkbox"
                            :checked="form.error_redirect_on_forbidden === '1'"
                            @change="form.error_redirect_on_forbidden = ($event.target as HTMLInputElement).checked ? '1' : '0'"
                        />
                        <span><strong class="text-slate-900">Redirect Unauthorized (403) Visits</strong> — Redirect users without permission to their dashboard/portal with a warning banner.</span>
                    </label>
                    <div class="grid grid-cols-1 md:grid-cols-2 gap-3">
                        <div>
                            <Label>Error Page Title</Label>
                            <Input class="mt-1" v-model="form.error_page_title" />
                        </div>
                        <div>
                            <Label>Error Page Message</Label>
                            <Input class="mt-1" v-model="form.error_page_message" />
                        </div>
                    </div>
                </div>
            </CardContent>
        </Card>
    </form>
</template>
