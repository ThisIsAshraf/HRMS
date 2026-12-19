<script setup lang="ts">
import { useForm } from "@inertiajs/vue3";
import { Card, CardContent, CardHeader, CardTitle } from "@/components/ui/card";
import { Button } from "@/components/ui/button";
import { Input } from "@/components/ui/input";
import { Label } from "@/components/ui/label";

export interface EmailTemplateItem {
    key: string;
    label: string;
    audience: string;
    placeholders: string[];
    subject: string;
    body: string;
    default_subject: string;
    default_body: string;
}

const props = defineProps<{
    emailTemplates?: EmailTemplateItem[];
}>();

const initialMap: Record<string, { subject: string; body: string }> = {};
for (const tpl of props.emailTemplates ?? []) {
    initialMap[tpl.key] = {
        subject: tpl.subject,
        body: tpl.body,
    };
}

const form = useForm({
    templates: initialMap,
});

const resetOne = (tpl: EmailTemplateItem): void => {
    form.templates[tpl.key] = {
        subject: tpl.default_subject,
        body: tpl.default_body,
    };
};

const saveAll = (): void => {
    form.post("/administration/settings/email-templates", {
        preserveScroll: true,
    });
};
</script>

<template>
    <div class="space-y-5">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <p class="text-xs text-slate-600">
                Customize outgoing HRMS notification email subjects and bodies. Use the listed placeholders—they are replaced automatically when each email is sent.
            </p>
            <Button type="button" :disabled="form.processing" @click="saveAll">
                Save All Email Templates
            </Button>
        </div>

        <Card v-for="tpl in emailTemplates ?? []" :key="tpl.key">
            <CardHeader class="flex flex-row items-center justify-between gap-2 pb-3">
                <div>
                    <CardTitle class="text-base">{{ tpl.label }}</CardTitle>
                    <p class="text-xs text-slate-500 mt-0.5">
                        Recipient: {{ tpl.audience }}
                    </p>
                </div>
                <Button type="button" size="sm" variant="outline" class="text-xs h-7" @click="resetOne(tpl)">
                    Reset to Default
                </Button>
            </CardHeader>
            <CardContent class="space-y-3 text-xs">
                <div class="flex flex-wrap items-center gap-1.5">
                    <span class="text-slate-500 font-medium">Available Placeholders:</span>
                    <code
                        v-for="ph in tpl.placeholders"
                        :key="ph"
                        class="px-1.5 py-0.5 rounded bg-slate-100 border text-slate-800 text-[11px]"
                    >
                        {{ ph }}
                    </code>
                </div>

                <div>
                    <Label class="text-xs">Email Subject</Label>
                    <Input v-model="form.templates[tpl.key].subject" class="mt-1 text-xs" />
                </div>

                <div>
                    <Label class="text-xs">Email Body</Label>
                    <textarea
                        v-model="form.templates[tpl.key].body"
                        rows="6"
                        class="mt-1 w-full rounded-md border border-slate-300 p-2.5 text-xs font-mono"
                    />
                </div>
            </CardContent>
        </Card>
    </div>
</template>
