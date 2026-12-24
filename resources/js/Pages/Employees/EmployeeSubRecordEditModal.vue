<script setup lang="ts">
import { watch } from 'vue';
import { useForm } from '@inertiajs/vue3';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';

export type EditableRecordKind = 'contact' | 'address' | 'emergency' | 'dependent' | 'bank';

const props = defineProps<{
    open: boolean;
    kind: EditableRecordKind | null;
    employmentUuid: string;
    record: Record<string, any> | null;
    countries?: Array<{ id: number; name: string }>;
}>();

const emit = defineEmits<{
    (e: 'close'): void;
}>();

const form = useForm<Record<string, any>>({});

watch(
    () => [props.open, props.kind, props.record],
    () => {
        if (!props.open || !props.kind || !props.record) return;
        form.clearErrors();
        if (props.kind === 'contact') {
            form.defaults({ value: String(props.record.value ?? ''), is_primary: Boolean(props.record.is_primary) });
        } else if (props.kind === 'address') {
            form.defaults({
                country_id: Number(props.record.country_id ?? props.countries?.[0]?.id ?? 1),
                postal_code: String(props.record.postal_code ?? ''),
                address_line_1: String(props.record.address_line_1 ?? ''),
            });
        } else if (props.kind === 'emergency') {
            form.defaults({
                name: String(props.record.name ?? ''),
                relationship: String(props.record.relationship ?? ''),
                phone: String(props.record.phone ?? ''),
            });
        } else if (props.kind === 'dependent') {
            form.defaults({
                full_name: String(props.record.full_name ?? ''),
                date_of_birth: String(props.record.date_of_birth ?? '').slice(0, 10),
            });
        } else if (props.kind === 'bank') {
            const rawNum = String(props.record.account_number_masked ?? '').replace(/^s:\d+:"(.*)";$/s, '$1');
            form.defaults({
                account_holder_name: String(props.record.account_holder_name ?? ''),
                account_number: rawNum.replace(/^•+/, ''),
                iban: String(props.record.iban ?? ''),
                swift_bic: String(props.record.swift_bic ?? ''),
                routing_number: String(props.record.routing_number ?? ''),
                is_primary: Boolean(props.record.is_primary),
            });
        }
        form.reset();
    },
    { immediate: true },
);

const submit = (): void => {
    if (!props.kind || !props.record) return;
    const url =
        props.kind === 'bank'
            ? `/bank-accounts/${props.record.uuid}`
            : `/employees/${props.employmentUuid}/sub/${props.kind}/${props.record.id}`;

    form.patch(url, {
        preserveScroll: true,
        onSuccess: () => emit('close'),
    });
};
</script>

<template>
    <div v-if="open && kind && record" class="fixed inset-0 z-50 flex items-center justify-center bg-slate-950/60 p-4">
        <div class="w-full max-w-lg rounded-xl border bg-white p-5 shadow-xl space-y-4 text-xs">
            <div class="flex items-center justify-between border-b pb-2.5">
                <h3 class="text-sm font-bold text-slate-900 capitalize">Edit {{ kind }} Record</h3>
                <button type="button" class="text-slate-500 hover:text-slate-900 font-bold" @click="emit('close')">×</button>
            </div>

            <form class="space-y-3" @submit.prevent="submit">
                <template v-if="kind === 'contact'">
                    <div>
                        <Label class="text-xs">Contact Value ({{ record.contact_type }})</Label>
                        <Input v-model="form.value" class="mt-1 text-xs" required />
                    </div>
                </template>

                <template v-else-if="kind === 'address'">
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-2">
                        <div>
                            <Label class="text-xs">Country</Label>
                            <select v-model="form.country_id" class="mt-1 w-full rounded-md border border-slate-300 px-2 py-1.5 text-xs">
                                <option v-for="c in countries ?? []" :key="c.id" :value="c.id">{{ c.name }}</option>
                            </select>
                        </div>
                        <div>
                            <Label class="text-xs">Postal / ZIP Code</Label>
                            <Input v-model="form.postal_code" class="mt-1 text-xs" />
                        </div>
                    </div>
                    <div>
                        <Label class="text-xs">Street Address</Label>
                        <Input v-model="form.address_line_1" class="mt-1 text-xs" required />
                    </div>
                </template>

                <template v-else-if="kind === 'emergency'">
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-2">
                        <div>
                            <Label class="text-xs">Name</Label>
                            <Input v-model="form.name" class="mt-1 text-xs" required />
                        </div>
                        <div>
                            <Label class="text-xs">Relationship</Label>
                            <Input v-model="form.relationship" class="mt-1 text-xs" />
                        </div>
                    </div>
                    <div>
                        <Label class="text-xs">Phone</Label>
                        <Input v-model="form.phone" class="mt-1 text-xs" required />
                    </div>
                </template>

                <template v-else-if="kind === 'dependent'">
                    <div>
                        <Label class="text-xs">Full Name</Label>
                        <Input v-model="form.full_name" class="mt-1 text-xs" required />
                    </div>
                    <div>
                        <Label class="text-xs">Date of Birth</Label>
                        <Input v-model="form.date_of_birth" type="date" class="mt-1 text-xs" />
                    </div>
                </template>

                <template v-else-if="kind === 'bank'">
                    <div>
                        <Label class="text-xs">Account Holder Name</Label>
                        <Input v-model="form.account_holder_name" class="mt-1 text-xs" required />
                    </div>
                    <div>
                        <Label class="text-xs">Account Number</Label>
                        <Input v-model="form.account_number" class="mt-1 text-xs" required />
                    </div>
                    <div class="grid grid-cols-1 sm:grid-cols-3 gap-2">
                        <div>
                            <Label class="text-xs">Routing</Label>
                            <Input v-model="form.routing_number" class="mt-1 text-xs" />
                        </div>
                        <div>
                            <Label class="text-xs">IBAN</Label>
                            <Input v-model="form.iban" class="mt-1 text-xs" />
                        </div>
                        <div>
                            <Label class="text-xs">SWIFT / BIC</Label>
                            <Input v-model="form.swift_bic" class="mt-1 text-xs" />
                        </div>
                    </div>
                </template>

                <div class="flex justify-end gap-2 pt-2 border-t">
                    <Button type="button" size="sm" variant="outline" @click="emit('close')">Cancel</Button>
                    <Button type="submit" size="sm" :disabled="form.processing">Save Changes</Button>
                </div>
            </form>
        </div>
    </div>
</template>
