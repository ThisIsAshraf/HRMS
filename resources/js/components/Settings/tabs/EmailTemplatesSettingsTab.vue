<script setup lang="ts">
import { computed, ref, watch } from "vue";
import { router, useForm, usePage } from "@inertiajs/vue3";
import ModuleSectionSwitcher, { type SectionOption } from "@/components/ModuleSectionSwitcher.vue";
import EmailTemplatePreviewPane from "@/components/Settings/tabs/EmailTemplatePreviewPane.vue";
import { Badge } from "@/components/ui/badge";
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

const page = usePage<{ platformSettings?: Record<string, string> }>();
const settings = computed(() => page.props.platformSettings ?? {});

const templatesList = computed(() => props.emailTemplates ?? []);

const buildInitialMap = (items: EmailTemplateItem[]): Record<string, { subject: string; body: string }> => {
    const map: Record<string, { subject: string; body: string }> = {};
    for (const tpl of items) {
        map[tpl.key] = {
            subject: tpl.subject,
            body: tpl.body,
        };
    }
    return map;
};

const savedSnapshot = ref<Record<string, { subject: string; body: string }>>(buildInitialMap(templatesList.value));
const savingKey = ref<string | null>(null);

const form = useForm({
    templates: buildInitialMap(templatesList.value),
});

const selectedKey = ref<string>(templatesList.value[0]?.key ?? "");
const showAll = ref<boolean>(false);
const bodyRefs = ref<Record<string, HTMLTextAreaElement | null>>({});

watch(
    templatesList,
    (items) => {
        for (const tpl of items) {
            if (!form.templates[tpl.key]) {
                form.templates[tpl.key] = {
                    subject: tpl.subject,
                    body: tpl.body,
                };
            }
            savedSnapshot.value[tpl.key] = {
                subject: tpl.subject,
                body: tpl.body,
            };
        }
        if (!items.some((item) => item.key === selectedKey.value)) {
            selectedKey.value = items[0]?.key ?? "";
        }
    },
    { immediate: true },
);

const sectionOptions = computed<SectionOption[]>(() =>
    templatesList.value.map((tpl) => ({
        key: tpl.key,
        label: tpl.label,
    })),
);

const visibleTemplates = computed<EmailTemplateItem[]>(() => {
    if (showAll.value) {
        return templatesList.value;
    }
    const active = templatesList.value.find((tpl) => tpl.key === selectedKey.value);
    return active ? [active] : templatesList.value;
});

const activePreviewTemplate = computed<EmailTemplateItem | null>(() => {
    if (templatesList.value.length === 0) return null;
    return templatesList.value.find((tpl) => tpl.key === selectedKey.value) ?? templatesList.value[0];
});

const ensureTemplateEntry = (key: string): { subject: string; body: string } => {
    if (!form.templates[key]) {
        const match = templatesList.value.find((item) => item.key === key);
        form.templates[key] = {
            subject: match?.subject ?? "",
            body: match?.body ?? "",
        };
    }
    return form.templates[key];
};

const isDirty = (key: string): boolean => {
    const current = form.templates[key];
    const saved = savedSnapshot.value[key];
    if (!current || !saved) return false;
    return current.subject !== saved.subject || current.body !== saved.body;
};

const dirtyCount = computed(() =>
    templatesList.value.filter((tpl) => isDirty(tpl.key)).length,
);

const insertPlaceholder = (tplKey: string, token: string): void => {
    const entry = ensureTemplateEntry(tplKey);
    const el = bodyRefs.value[tplKey];
    if (!el) {
        entry.body = entry.body ? `${entry.body} ${token}` : token;
        return;
    }
    const start = el.selectionStart ?? entry.body.length;
    const end = el.selectionEnd ?? entry.body.length;
    entry.body = `${entry.body.slice(0, start)}${token}${entry.body.slice(end)}`;
    requestAnimationFrame(() => {
        el.focus();
        const cursor = start + token.length;
        el.setSelectionRange(cursor, cursor);
    });
};

const resetOne = (tpl: EmailTemplateItem): void => {
    form.templates[tpl.key] = {
        subject: tpl.default_subject,
        body: tpl.default_body,
    };
};

const saveOne = (tpl: EmailTemplateItem): void => {
    const entry = ensureTemplateEntry(tpl.key);
    savingKey.value = tpl.key;
    router.post(
        "/administration/settings/email-templates",
        {
            templates: {
                [tpl.key]: {
                    subject: entry.subject,
                    body: entry.body,
                },
            },
        },
        {
            preserveScroll: true,
            onSuccess: () => {
                savedSnapshot.value[tpl.key] = {
                    subject: entry.subject,
                    body: entry.body,
                };
            },
            onFinish: () => {
                savingKey.value = null;
            },
        },
    );
};

const saveAll = (): void => {
    form.post("/administration/settings/email-templates", {
        preserveScroll: true,
        onSuccess: () => {
            const nextSnap: Record<string, { subject: string; body: string }> = {};
            for (const tpl of templatesList.value) {
                const entry = ensureTemplateEntry(tpl.key);
                nextSnap[tpl.key] = {
                    subject: entry.subject,
                    body: entry.body,
                };
            }
            savedSnapshot.value = nextSnap;
        },
    });
};
</script>

<template>
    <div class="space-y-5">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <p class="text-xs text-slate-600">
                Customize outgoing HRMS notification email subjects and bodies. Save a single template safely or batch-save all changes.
            </p>
            <div class="flex items-center gap-2">
                <Button
                    type="button"
                    size="sm"
                    variant="outline"
                    class="text-xs"
                    @click="showAll = !showAll"
                >
                    {{ showAll ? "Single Template View" : "Show All Templates" }}
                </Button>
                <Button type="button" :disabled="form.processing || savingKey !== null" @click="saveAll">
                    Save All Email Templates<span v-if="dirtyCount > 0"> ({{ dirtyCount }})</span>
                </Button>
            </div>
        </div>

        <ModuleSectionSwitcher
            v-if="sectionOptions.length > 0"
            v-model="selectedKey"
            title="Select Email Notification Template"
            :sections="sectionOptions"
        />

        <div class="grid grid-cols-1 xl:grid-cols-12 gap-6 items-start">
            <div class="xl:col-span-7 space-y-4">
                <Card v-for="tpl in visibleTemplates" :key="tpl.key">
                    <CardHeader class="flex flex-row items-start justify-between gap-2 pb-3">
                        <div>
                            <div class="flex items-center gap-2">
                                <CardTitle class="text-base">{{ tpl.label }}</CardTitle>
                                <Badge v-if="isDirty(tpl.key)" variant="secondary" class="text-[10px]">
                                    Unsaved
                                </Badge>
                            </div>
                            <p class="text-xs text-slate-500 mt-0.5">
                                Recipient: {{ tpl.audience }}
                            </p>
                        </div>
                        <div class="flex flex-wrap items-center gap-2">
                            <Button
                                v-if="showAll"
                                type="button"
                                size="sm"
                                variant="ghost"
                                class="text-xs h-7"
                                @click="selectedKey = tpl.key; showAll = false"
                            >
                                Preview
                            </Button>
                            <Button type="button" size="sm" variant="outline" class="text-xs h-7" @click="resetOne(tpl)">
                                Reset to Default
                            </Button>
                            <Button
                                type="button"
                                size="sm"
                                class="text-xs h-7"
                                :disabled="savingKey === tpl.key || form.processing"
                                @click="saveOne(tpl)"
                            >
                                {{ savingKey === tpl.key ? "Saving..." : "Save Template" }}
                            </Button>
                        </div>
                    </CardHeader>
                    <CardContent class="space-y-3 text-xs">
                        <div class="flex flex-wrap items-center gap-1.5">
                            <span class="text-slate-500 font-medium">Insert Placeholder:</span>
                            <button
                                v-for="ph in tpl.placeholders"
                                :key="ph"
                                type="button"
                                class="px-1.5 py-0.5 rounded bg-slate-100 border text-slate-800 text-[11px] font-mono hover:bg-slate-200 transition-colors"
                                @click="insertPlaceholder(tpl.key, ph)"
                            >
                                {{ ph }}
                            </button>
                        </div>

                        <div>
                            <Label class="text-xs">Email Subject</Label>
                            <Input
                                :model-value="ensureTemplateEntry(tpl.key).subject"
                                class="mt-1 text-xs"
                                @update:model-value="ensureTemplateEntry(tpl.key).subject = String($event)"
                            />
                        </div>

                        <div>
                            <Label class="text-xs">Email Body</Label>
                            <textarea
                                :ref="(el) => { bodyRefs[tpl.key] = el as HTMLTextAreaElement | null; }"
                                :value="ensureTemplateEntry(tpl.key).body"
                                rows="8"
                                class="mt-1 w-full rounded-md border border-slate-300 p-2.5 text-xs font-mono"
                                @focus="selectedKey = tpl.key"
                                @input="ensureTemplateEntry(tpl.key).body = ($event.target as HTMLTextAreaElement).value"
                            />
                        </div>
                    </CardContent>
                </Card>
            </div>

            <div class="xl:col-span-5">
                <EmailTemplatePreviewPane
                    v-if="activePreviewTemplate"
                    :template="activePreviewTemplate"
                    :subject="ensureTemplateEntry(activePreviewTemplate.key).subject"
                    :body="ensureTemplateEntry(activePreviewTemplate.key).body"
                    :org-prefix="settings.org_prefix"
                    :company-name="settings.site_title"
                />
            </div>
        </div>
    </div>
</template>
