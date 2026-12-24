<script setup lang="ts">
import { computed, watch } from "vue";
import { Link, useForm } from "@inertiajs/vue3";
import { Button } from "@/components/ui/button";
import { Label } from "@/components/ui/label";
import {
    Card,
    CardContent,
    CardDescription,
    CardHeader,
    CardTitle,
} from "@/components/ui/card";

interface DocTypeOption {
    id: number;
    code?: string;
    name: string;
}

interface MappingConfig {
    nid_id: number | null;
    passport_id: number | null;
    birth_certificate_id: number | null;
    checkbook_id: number | null;
    fallback_id: number | null;
}

const props = defineProps<{
    documentTypes?: DocTypeOption[];
    onboardingDocMapping?: MappingConfig | null;
}>();

const sortedTypes = computed<DocTypeOption[]>(() => {
    const list = [...(props.documentTypes ?? [])];
    return list.sort((a, b) => a.name.localeCompare(b.name));
});

const defaultTypeId = computed(() => sortedTypes.value[0]?.id ?? "");

const form = useForm({
    nid_id: props.onboardingDocMapping?.nid_id ?? defaultTypeId.value,
    passport_id: props.onboardingDocMapping?.passport_id ?? defaultTypeId.value,
    birth_certificate_id:
        props.onboardingDocMapping?.birth_certificate_id ?? defaultTypeId.value,
    checkbook_id:
        props.onboardingDocMapping?.checkbook_id ?? defaultTypeId.value,
    fallback_id: props.onboardingDocMapping?.fallback_id ?? defaultTypeId.value,
});

watch(
    () => props.onboardingDocMapping,
    (next) => {
        if (!next) return;
        form.nid_id = next.nid_id ?? defaultTypeId.value;
        form.passport_id = next.passport_id ?? defaultTypeId.value;
        form.birth_certificate_id =
            next.birth_certificate_id ?? defaultTypeId.value;
        form.checkbook_id = next.checkbook_id ?? defaultTypeId.value;
        form.fallback_id = next.fallback_id ?? defaultTypeId.value;
    },
);

const submit = (): void => {
    form.post("/administration/settings/onboarding-packet/doc-types", {
        preserveScroll: true,
    });
};
</script>

<template>
    <Card class="min-w-0 overflow-hidden mt-6">
        <CardHeader class="pb-3">
            <CardTitle class="text-base">
                Approved Onboarding Document Type Mapping
            </CardTitle>
            <CardDescription class="text-xs">
                Controls which Vault Document Category each onboarding packet
                file is filed under when HR or Global Admin approves a
                submission. Need a custom category? Add it under
                <Link
                    href="/administration/settings?tab=document-types"
                    class="text-blue-700 font-medium underline"
                    >Site Settings → Document Types</Link
                >.
            </CardDescription>
        </CardHeader>
        <CardContent class="text-xs">
            <form class="space-y-3" @submit.prevent="submit">
                <div
                    class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-3"
                >
                    <div class="min-w-0">
                        <Label>Government ID — National ID (NID) *</Label>
                        <select
                            v-model="form.nid_id"
                            class="mt-1 w-full rounded-md border border-slate-300 px-2.5 py-2 bg-white"
                            required
                        >
                            <option
                                v-for="dt in sortedTypes"
                                :key="dt.id"
                                :value="dt.id"
                            >
                                {{ dt.name }}
                            </option>
                        </select>
                    </div>

                    <div class="min-w-0">
                        <Label>Government ID — Passport *</Label>
                        <select
                            v-model="form.passport_id"
                            class="mt-1 w-full rounded-md border border-slate-300 px-2.5 py-2 bg-white"
                            required
                        >
                            <option
                                v-for="dt in sortedTypes"
                                :key="dt.id"
                                :value="dt.id"
                            >
                                {{ dt.name }}
                            </option>
                        </select>
                    </div>

                    <div class="min-w-0">
                        <Label>Government ID — Birth Certificate *</Label>
                        <select
                            v-model="form.birth_certificate_id"
                            class="mt-1 w-full rounded-md border border-slate-300 px-2.5 py-2 bg-white"
                            required
                        >
                            <option
                                v-for="dt in sortedTypes"
                                :key="dt.id"
                                :value="dt.id"
                            >
                                {{ dt.name }}
                            </option>
                        </select>
                    </div>

                    <div class="min-w-0">
                        <Label>Blank Checkbook / Voided Check Copy *</Label>
                        <select
                            v-model="form.checkbook_id"
                            class="mt-1 w-full rounded-md border border-slate-300 px-2.5 py-2 bg-white"
                            required
                        >
                            <option
                                v-for="dt in sortedTypes"
                                :key="dt.id"
                                :value="dt.id"
                            >
                                {{ dt.name }}
                            </option>
                        </select>
                    </div>

                    <div class="min-w-0">
                        <Label>Other / Fallback Category *</Label>
                        <select
                            v-model="form.fallback_id"
                            class="mt-1 w-full rounded-md border border-slate-300 px-2.5 py-2 bg-white"
                            required
                        >
                            <option
                                v-for="dt in sortedTypes"
                                :key="dt.id"
                                :value="dt.id"
                            >
                                {{ dt.name }}
                            </option>
                        </select>
                    </div>
                </div>

                <Button
                    type="submit"
                    size="sm"
                    class="w-full sm:w-auto"
                    :disabled="form.processing || sortedTypes.length === 0"
                >
                    Save Document Type Mapping
                </Button>
            </form>
        </CardContent>
    </Card>
</template>
