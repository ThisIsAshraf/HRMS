<script setup lang="ts">
import { computed, ref, watch } from "vue";
import { router, useForm, usePage } from "@inertiajs/vue3";
import GenderSelect, {
    type GenderOptionItem,
} from "@/components/Employees/GenderSelect.vue";
import EmployeeReferencesCard, {
    type EmployeeReferenceItem,
} from "@/components/Employees/EmployeeReferencesCard.vue";
import type { EditableRecordKind } from "@/Pages/Employees/EmployeeSubRecordEditModal.vue";
import { useDateTimeFormat } from "@/composables/useDateTimeFormat";
import { Button } from "@/components/ui/button";
import { Input } from "@/components/ui/input";
import { Label } from "@/components/ui/label";
import { Badge } from "@/components/ui/badge";
import { Card, CardContent, CardHeader, CardTitle } from "@/components/ui/card";

const props = defineProps<{
    employmentUuid: string;
    person: {
        preferred_name: string | null;
        date_of_birth: string | null;
        gender_code: string | null;
        marital_status: string | null;
        blood_group: string | null;
    };
    personalForm: any;
    contactForm: any;
    addressForm: any;
    ecForm: any;
    depForm: any;
    contacts: Array<{
        id: number;
        contact_type: string;
        value: string;
        is_primary: boolean;
    }>;
    addresses: Array<{
        id: number;
        address_type: string;
        address_line_1: string;
        postal_code: string | null;
        country_name: string | null;
    }>;
    emergencyContacts: Array<{
        id: number;
        full_name: string;
        relationship: string;
        phone_masked: string;
    }>;
    dependents: Array<{
        id: number;
        full_name: string;
        relationship: string;
        date_of_birth: string | null;
        is_beneficiary: boolean;
    }>;
    references?: EmployeeReferenceItem[];
    countries: Array<{ id: number; iso2: string; name: string }>;
    perPage?: number;
}>();

const emit = defineEmits<{
    (
        e: "editSubRecord",
        kind: EditableRecordKind,
        record: Record<string, any>,
    ): void;
}>();

const inertiaPage = usePage();
const { formatDate } = useDateTimeFormat();
const siteSettings = computed(
    () => ((inertiaPage.props as any)?.siteSettings ?? {}) as Record<string, any>,
);
const configuredPerPage = computed(() => {
    const shared = Number(siteSettings.value.pagination_per_page || 0);
    return props.perPage || (shared > 0 ? shared : 15);
});

const genderOptions = computed<GenderOptionItem[]>(() => {
    const list = siteSettings.value.gender_options;
    return Array.isArray(list) && list.length > 0
        ? list
        : [
              { code: "male", name: "Male" },
              { code: "female", name: "Female" },
              { code: "non_binary", name: "Non-Binary" },
              { code: "prefer_not_to_say", name: "Prefer Not to Say" },
          ];
});

const currentGenderLabel = computed(() => {
    const code = String(props.person.gender_code ?? "").trim();
    if (!code) return null;
    const found = genderOptions.value.find((o) => o.code === code);
    return found ? found.name : code;
});

const editingGenderInline = ref(false);
const genderQuickForm = useForm({
    gender_code: String(props.person.gender_code ?? ""),
});

watch(
    () => props.person.gender_code,
    (val) => {
        genderQuickForm.gender_code = String(val ?? "");
    },
);

const submitQuickGender = (): void => {
    genderQuickForm.patch(`/employees/${props.employmentUuid}/gender`, {
        preserveScroll: true,
        onSuccess: () => {
            editingGenderInline.value = false;
        },
    });
};

const clearEmployeeGender = (): void => {
    if (!confirm("Delete / clear gender from this employee record?")) return;
    router.delete(`/employees/${props.employmentUuid}/gender`, {
        preserveScroll: true,
        onSuccess: () => {
            editingGenderInline.value = false;
        },
    });
};

// Left Card Pagination: Contacts + Addresses
const leftSearch = ref("");
const leftPage = ref(1);
const leftPageSize = ref<number>(configuredPerPage.value);

// Right Card Pagination: Emergency Contacts + Dependents
const rightSearch = ref("");
const rightPage = ref(1);
const rightPageSize = ref<number>(configuredPerPage.value);

watch(configuredPerPage, (val) => {
    if (val > 0) {
        leftPageSize.value = val;
        rightPageSize.value = val;
    }
});

const combinedContactAddressRows = computed(() => {
    const cRows = (props.contacts ?? []).map((c) => ({
        rowKey: `contact-${c.id}`,
        kind: "contact" as const,
        raw: c,
        searchText: `${c.contact_type} ${c.value}`.toLowerCase(),
    }));
    const aRows = (props.addresses ?? []).map((ad) => ({
        rowKey: `address-${ad.id}`,
        kind: "address" as const,
        raw: ad,
        searchText:
            `${ad.address_type ?? ""} ${ad.address_line_1} ${ad.country_name ?? ""} ${ad.postal_code ?? ""}`.toLowerCase(),
    }));
    const all = [...cRows, ...aRows];
    const q = leftSearch.value.trim().toLowerCase();
    return q ? all.filter((r) => r.searchText.includes(q)) : all;
});

const leftTotalPages = computed(() =>
    Math.max(
        1,
        Math.ceil(combinedContactAddressRows.value.length / leftPageSize.value),
    ),
);
const pagedLeftRows = computed(() => {
    const safe = Math.min(Math.max(1, leftPage.value), leftTotalPages.value);
    const start = (safe - 1) * leftPageSize.value;
    return combinedContactAddressRows.value.slice(
        start,
        start + leftPageSize.value,
    );
});
const leftRangeStart = computed(() =>
    combinedContactAddressRows.value.length === 0
        ? 0
        : (leftPage.value - 1) * leftPageSize.value + 1,
);
const leftRangeEnd = computed(() =>
    Math.min(
        combinedContactAddressRows.value.length,
        leftPage.value * leftPageSize.value,
    ),
);

const combinedFamilyRows = computed(() => {
    const ecRows = (props.emergencyContacts ?? []).map((ec) => ({
        rowKey: `ec-${ec.id}`,
        kind: "emergency" as const,
        raw: ec,
        searchText:
            `${ec.full_name} ${ec.relationship} ${ec.phone_masked}`.toLowerCase(),
    }));
    const depRows = (props.dependents ?? []).map((d) => ({
        rowKey: `dep-${d.id}`,
        kind: "dependent" as const,
        raw: d,
        searchText:
            `${d.full_name} ${d.relationship} ${d.date_of_birth ?? ""}`.toLowerCase(),
    }));
    const all = [...ecRows, ...depRows];
    const q = rightSearch.value.trim().toLowerCase();
    return q ? all.filter((r) => r.searchText.includes(q)) : all;
});

const rightTotalPages = computed(() =>
    Math.max(
        1,
        Math.ceil(combinedFamilyRows.value.length / rightPageSize.value),
    ),
);
const pagedRightRows = computed(() => {
    const safe = Math.min(Math.max(1, rightPage.value), rightTotalPages.value);
    const start = (safe - 1) * rightPageSize.value;
    return combinedFamilyRows.value.slice(start, start + rightPageSize.value);
});
const rightRangeStart = computed(() =>
    combinedFamilyRows.value.length === 0
        ? 0
        : (rightPage.value - 1) * rightPageSize.value + 1,
);
const rightRangeEnd = computed(() =>
    Math.min(
        combinedFamilyRows.value.length,
        rightPage.value * rightPageSize.value,
    ),
);
</script>

<template>
    <div class="space-y-6">
        <div class="grid grid-cols-1 lg:grid-cols-2 gap-6 items-start">
            <!-- Left Card: Personal Bio, Gender, Contacts & Addresses -->
            <Card>
                <CardHeader>
                    <CardTitle class="text-base">
                        Personal Bio, Gender &amp; Contact Details
                    </CardTitle>
                </CardHeader>
                <CardContent class="space-y-4">
                    <!-- Dedicated Gender Record Row with Inline Edit & Delete -->
                    <div
                        class="p-3 rounded-lg border border-slate-200 bg-slate-50/90 space-y-2 text-xs"
                    >
                        <div class="flex flex-wrap items-center justify-between gap-2">
                            <div class="flex items-center gap-2">
                                <span class="font-semibold text-slate-800">
                                    Gender:
                                </span>
                                <Badge v-if="currentGenderLabel" variant="default">
                                    {{ currentGenderLabel }}
                                </Badge>
                                <Badge v-else variant="outline" class="text-slate-500">
                                    Not Set
                                </Badge>
                            </div>
                            <div class="flex items-center gap-1.5 shrink-0">
                                <button
                                    type="button"
                                    class="px-2.5 py-1 text-xs font-medium rounded-md border border-slate-300 bg-white text-slate-700 hover:bg-slate-50 transition-colors"
                                    @click="
                                        editingGenderInline = !editingGenderInline
                                    "
                                >
                                    {{
                                        editingGenderInline
                                            ? "Close"
                                            : currentGenderLabel
                                              ? "Edit"
                                              : "Set Gender"
                                    }}
                                </button>
                                <button
                                    v-if="currentGenderLabel"
                                    type="button"
                                    class="px-2.5 py-1 text-xs font-medium rounded-md border border-red-200 bg-white text-red-600 hover:bg-red-50 transition-colors"
                                    @click="clearEmployeeGender"
                                >
                                    Delete
                                </button>
                            </div>
                        </div>

                        <form
                            v-if="editingGenderInline"
                            class="flex flex-wrap items-center gap-2 pt-2 border-t border-slate-200"
                            @submit.prevent="submitQuickGender"
                        >
                            <div class="flex-1 min-w-[12rem]">
                                <GenderSelect
                                    v-model="genderQuickForm.gender_code"
                                    select-class="h-8 w-full rounded-md border border-slate-300 px-2.5 text-xs bg-white"
                                />
                            </div>
                            <Button
                                type="submit"
                                size="sm"
                                class="h-8 text-xs"
                                :disabled="genderQuickForm.processing"
                            >
                                Save Gender
                            </Button>
                            <Button
                                type="button"
                                size="sm"
                                variant="outline"
                                class="h-8 text-xs"
                                @click="editingGenderInline = false"
                            >
                                Cancel
                            </Button>
                            <p
                                v-if="genderQuickForm.errors.gender_code"
                                class="w-full text-red-600"
                            >
                                {{ genderQuickForm.errors.gender_code }}
                            </p>
                        </form>
                    </div>

                    <!-- Full Personal Bio Details Form (Includes Gender & Date of Birth) -->
                    <form
                        class="space-y-2.5 border-b pb-3"
                        @submit.prevent="
                            personalForm.post(
                                `/employees/${employmentUuid}/personal`,
                                { preserveScroll: true },
                            )
                        "
                    >
                        <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-2">
                            <div>
                                <Label class="text-[11px] text-slate-600">
                                    Preferred Name
                                </Label>
                                <Input
                                    v-model="personalForm.preferred_name"
                                    placeholder="Preferred Name"
                                    class="mt-0.5 h-8 text-xs"
                                />
                            </div>
                            <div>
                                <Label class="text-[11px] text-slate-600">
                                    Gender
                                </Label>
                                <GenderSelect
                                    v-model="personalForm.gender_code"
                                    select-class="mt-0.5 h-8 w-full rounded-md border border-slate-300 px-2 text-xs bg-white"
                                />
                            </div>
                            <div>
                                <Label class="text-[11px] text-slate-600">
                                    Date of Birth
                                </Label>
                                <Input
                                    v-model="personalForm.date_of_birth"
                                    type="date"
                                    class="mt-0.5 h-8 text-xs"
                                />
                            </div>
                            <div>
                                <Label class="text-[11px] text-slate-600">
                                    Blood Group
                                </Label>
                                <Input
                                    v-model="personalForm.blood_group"
                                    placeholder="e.g. O+ / B+"
                                    class="mt-0.5 h-8 text-xs"
                                />
                            </div>
                            <div>
                                <Label class="text-[11px] text-slate-600">
                                    Marital Status
                                </Label>
                                <Input
                                    v-model="personalForm.marital_status"
                                    placeholder="single / married"
                                    class="mt-0.5 h-8 text-xs"
                                />
                            </div>
                        </div>
                        <Button
                            type="submit"
                            size="sm"
                            :disabled="personalForm.processing"
                        >
                            Save Bio Details
                        </Button>
                    </form>

                    <!-- Add Contact -->
                    <form
                        class="space-y-2 border-b pb-3"
                        @submit.prevent="
                            contactForm.post(
                                `/employees/${employmentUuid}/contacts`,
                                {
                                    preserveScroll: true,
                                    onSuccess: () => contactForm.reset('value'),
                                },
                            )
                        "
                    >
                        <div class="grid grid-cols-2 gap-2">
                            <select
                                v-model="contactForm.contact_type"
                                class="rounded-md border border-slate-300 px-2 py-1.5 text-xs bg-white"
                            >
                                <option value="personal_email">
                                    Personal Email
                                </option>
                                <option value="work_email">Work Email</option>
                                <option value="mobile_phone">Mobile Phone</option>
                                <option value="whatsapp">WhatsApp</option>
                            </select>
                            <Input
                                v-model="contactForm.value"
                                placeholder="+1 555 0100 / user@mail.com"
                                class="text-xs"
                                required
                            />
                        </div>
                        <Button type="submit" size="sm" variant="secondary">
                            Add Contact
                        </Button>
                    </form>

                    <!-- Add Address -->
                    <form
                        class="space-y-2"
                        @submit.prevent="
                            addressForm.post(
                                `/employees/${employmentUuid}/addresses`,
                                {
                                    preserveScroll: true,
                                    onSuccess: () =>
                                        addressForm.reset(
                                            'address_line_1',
                                            'postal_code',
                                        ),
                                },
                            )
                        "
                    >
                        <div class="grid grid-cols-2 gap-2">
                            <select
                                v-model="addressForm.country_id"
                                class="rounded-md border border-slate-300 px-2 py-1.5 text-xs bg-white"
                            >
                                <option
                                    v-for="c in countries"
                                    :key="c.id"
                                    :value="c.id"
                                >
                                    {{ c.name }}
                                </option>
                            </select>
                            <Input
                                v-model="addressForm.postal_code"
                                placeholder="Postal / ZIP Code"
                                class="text-xs"
                            />
                        </div>
                        <Input
                            v-model="addressForm.address_line_1"
                            placeholder="Street Address"
                            class="text-xs"
                            required
                        />
                        <Button type="submit" size="sm" variant="secondary">
                            Add Address
                        </Button>
                    </form>

                    <!-- Paginated Contacts & Addresses List -->
                    <div class="text-xs space-y-2 pt-2 border-t">
                        <div
                            v-if="contacts.length + addresses.length > 3"
                            class="flex justify-end"
                        >
                            <Input
                                v-model="leftSearch"
                                placeholder="Filter contacts & addresses..."
                                class="h-7 w-52 text-xs"
                                @input="leftPage = 1"
                            />
                        </div>

                        <div
                            v-for="item in pagedLeftRows"
                            :key="item.rowKey"
                            class="px-3 py-2 rounded-lg bg-slate-50/80 border border-slate-200 flex justify-between items-center gap-3 hover:bg-slate-50 transition-colors"
                        >
                            <span v-if="item.kind === 'contact'">
                                <strong class="font-medium">{{
                                    item.raw.contact_type
                                }}</strong
                                >: {{ item.raw.value }}
                            </span>
                            <span v-else>
                                {{ item.raw.address_line_1 }} ({{
                                    item.raw.country_name
                                }}
                                {{ item.raw.postal_code }})
                            </span>
                            <div class="flex items-center gap-1.5 shrink-0">
                                <button
                                    type="button"
                                    class="px-2.5 py-1 text-xs font-medium rounded-md border border-slate-300 bg-white text-slate-700 hover:bg-slate-50 transition-colors"
                                    @click="
                                        emit('editSubRecord', item.kind, item.raw)
                                    "
                                >
                                    Edit
                                </button>
                                <button
                                    type="button"
                                    class="px-2.5 py-1 text-xs font-medium rounded-md border border-red-200 bg-white text-red-600 hover:bg-red-50 transition-colors"
                                    @click="
                                        router.delete(
                                            `/employees/${employmentUuid}/sub/${item.kind}/${item.raw.id}`,
                                            { preserveScroll: true },
                                        )
                                    "
                                >
                                    Delete
                                </button>
                            </div>
                        </div>

                        <div
                            v-if="combinedContactAddressRows.length > 0"
                            class="flex flex-wrap items-center justify-between gap-2 pt-2 border-t border-slate-200 text-slate-600"
                        >
                            <span>
                                Showing
                                <strong
                                    >{{ leftRangeStart }}–{{ leftRangeEnd }}</strong
                                >
                                of
                                <strong>{{
                                    combinedContactAddressRows.length
                                }}</strong>
                                · Page <strong>{{ leftPage }}</strong> of
                                <strong>{{ leftTotalPages }}</strong>
                            </span>
                            <div class="flex items-center gap-1.5">
                                <select
                                    v-model.number="leftPageSize"
                                    class="h-7 rounded border border-slate-300 px-1.5 text-xs bg-white"
                                    @change="leftPage = 1"
                                >
                                    <option :value="5">5 / page</option>
                                    <option :value="10">10 / page</option>
                                    <option :value="15">15 / page</option>
                                    <option :value="25">25 / page</option>
                                    <option :value="50">50 / page</option>
                                </select>
                                <Button
                                    size="sm"
                                    variant="outline"
                                    class="h-7 px-2.5 text-xs"
                                    :disabled="leftPage <= 1"
                                    @click="leftPage--"
                                >
                                    Prev
                                </Button>
                                <Button
                                    size="sm"
                                    variant="outline"
                                    class="h-7 px-2.5 text-xs"
                                    :disabled="leftPage >= leftTotalPages"
                                    @click="leftPage++"
                                >
                                    Next
                                </Button>
                            </div>
                        </div>
                    </div>
                </CardContent>
            </Card>

            <!-- Right Card: Emergency Contacts & Dependents -->
            <Card>
                <CardHeader>
                    <CardTitle class="text-base">
                        Emergency Contacts &amp; Dependents
                    </CardTitle>
                </CardHeader>
                <CardContent class="space-y-4">
                    <form
                        class="space-y-2 border-b pb-3"
                        @submit.prevent="
                            ecForm.post(
                                `/employees/${employmentUuid}/emergency-contacts`,
                                {
                                    preserveScroll: true,
                                    onSuccess: () =>
                                        ecForm.reset('full_name', 'phone'),
                                },
                            )
                        "
                    >
                        <div class="grid grid-cols-3 gap-2">
                            <Input
                                v-model="ecForm.full_name"
                                placeholder="Emergency Name"
                                class="text-xs"
                                required
                            />
                            <Input
                                v-model="ecForm.relationship"
                                placeholder="Relationship"
                                class="text-xs"
                                required
                            />
                            <Input
                                v-model="ecForm.phone"
                                placeholder="Phone"
                                class="text-xs"
                                required
                            />
                        </div>
                        <Button type="submit" size="sm">
                            Add Emergency Contact
                        </Button>
                    </form>

                    <form
                        class="space-y-2"
                        @submit.prevent="
                            depForm.post(
                                `/employees/${employmentUuid}/dependents`,
                                {
                                    preserveScroll: true,
                                    onSuccess: () => depForm.reset('full_name'),
                                },
                            )
                        "
                    >
                        <div class="grid grid-cols-3 gap-2">
                            <Input
                                v-model="depForm.full_name"
                                placeholder="Dependent Name"
                                class="text-xs"
                                required
                            />
                            <Input
                                v-model="depForm.relationship"
                                placeholder="Child / Spouse"
                                class="text-xs"
                                required
                            />
                            <Input
                                v-model="depForm.date_of_birth"
                                type="date"
                                class="text-xs"
                            />
                        </div>
                        <Button type="submit" size="sm" variant="secondary">
                            Add Dependent
                        </Button>
                    </form>

                    <!-- Paginated Emergency Contacts & Dependents List -->
                    <div class="text-xs space-y-2 pt-2 border-t">
                        <div
                            v-if="emergencyContacts.length + dependents.length > 3"
                            class="flex justify-end"
                        >
                            <Input
                                v-model="rightSearch"
                                placeholder="Filter family records..."
                                class="h-7 w-48 text-xs"
                                @input="rightPage = 1"
                            />
                        </div>

                        <div
                            v-for="item in pagedRightRows"
                            :key="item.rowKey"
                            class="px-3 py-2 rounded-lg bg-slate-50/80 border border-slate-200 flex justify-between items-center gap-3 hover:bg-slate-50 transition-colors"
                        >
                            <span v-if="item.kind === 'emergency'">
                                <strong>{{ item.raw.full_name }}</strong> ({{
                                    item.raw.relationship
                                }}) ·
                                <span class="font-mono">{{
                                    item.raw.phone_masked
                                }}</span>
                            </span>
                            <span v-else>
                                <strong>{{ item.raw.full_name }}</strong> ({{
                                    item.raw.relationship
                                }})<span
                                    v-if="item.raw.date_of_birth"
                                    class="text-slate-500"
                                >
                                    · DOB:
                                    {{
                                        formatDate(item.raw.date_of_birth)
                                    }}</span
                                >
                            </span>
                            <div class="flex items-center gap-1.5 shrink-0">
                                <button
                                    type="button"
                                    class="px-2.5 py-1 text-xs font-medium rounded-md border border-slate-300 bg-white text-slate-700 hover:bg-slate-50 transition-colors"
                                    @click="
                                        emit('editSubRecord', item.kind, item.raw)
                                    "
                                >
                                    Edit
                                </button>
                                <button
                                    type="button"
                                    class="px-2.5 py-1 text-xs font-medium rounded-md border border-red-200 bg-white text-red-600 hover:bg-red-50 transition-colors"
                                    @click="
                                        router.delete(
                                            `/employees/${employmentUuid}/sub/${item.kind}/${item.raw.id}`,
                                            { preserveScroll: true },
                                        )
                                    "
                                >
                                    Delete
                                </button>
                            </div>
                        </div>

                        <div
                            v-if="combinedFamilyRows.length > 0"
                            class="flex flex-wrap items-center justify-between gap-2 pt-2 border-t border-slate-200 text-slate-600"
                        >
                            <span>
                                Showing
                                <strong
                                    >{{ rightRangeStart }}–{{
                                        rightRangeEnd
                                    }}</strong
                                >
                                of
                                <strong>{{ combinedFamilyRows.length }}</strong> ·
                                Page <strong>{{ rightPage }}</strong> of
                                <strong>{{ rightTotalPages }}</strong>
                            </span>
                            <div class="flex items-center gap-1.5">
                                <select
                                    v-model.number="rightPageSize"
                                    class="h-7 rounded border border-slate-300 px-1.5 text-xs bg-white"
                                    @change="rightPage = 1"
                                >
                                    <option :value="5">5 / page</option>
                                    <option :value="10">10 / page</option>
                                    <option :value="15">15 / page</option>
                                    <option :value="25">25 / page</option>
                                    <option :value="50">50 / page</option>
                                </select>
                                <Button
                                    size="sm"
                                    variant="outline"
                                    class="h-7 px-2.5 text-xs"
                                    :disabled="rightPage <= 1"
                                    @click="rightPage--"
                                >
                                    Prev
                                </Button>
                                <Button
                                    size="sm"
                                    variant="outline"
                                    class="h-7 px-2.5 text-xs"
                                    :disabled="rightPage >= rightTotalPages"
                                    @click="rightPage++"
                                >
                                    Next
                                </Button>
                            </div>
                        </div>
                    </div>
                </CardContent>
            </Card>
        </div>

        <!-- Full-Width Card: Employee References (Add / Edit / Update / Delete + Paginated) -->
        <EmployeeReferencesCard
            :employment-uuid="employmentUuid"
            :references="references"
            :per-page="configuredPerPage"
        />
    </div>
</template>
