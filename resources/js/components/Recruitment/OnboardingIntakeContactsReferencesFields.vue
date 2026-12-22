<script setup lang="ts">
import { computed } from "vue";
import { Button } from "@/components/ui/button";
import { Input } from "@/components/ui/input";
import { Label } from "@/components/ui/label";
import { Badge } from "@/components/ui/badge";

export interface EmergencyContactDraft {
    full_name: string;
    relationship: string;
    phone: string;
    address: string;
    identifier_type: string;
    identifier_number: string;
}

export interface ReferenceDraft {
    full_name: string;
    relationship_type: string;
    company_organization: string;
    job_title: string;
    email: string;
    phone: string;
    known_duration: string;
    notes: string;
}

const props = defineProps<{
    mode: "edit" | "readonly";
    emergencyContacts: EmergencyContactDraft[];
    references: ReferenceDraft[];
    ecPhotos: Record<string, File>;
    existingFiles: Array<{
        uuid: string;
        file_category: string;
        original_name: string;
        size_bytes: number;
    }>;
    policy: {
        max_upload_kb?: number;
        emergency_contacts_enabled?: boolean;
        emergency_contacts_required?: boolean;
        emergency_contacts_count?: number;
        require_ec_nid?: boolean;
        require_ec_photo?: boolean;
        references_enabled?: boolean;
        references_required?: boolean;
        references_count?: number;
        require_reference_contact?: boolean;
        family_relationships?: Array<{ id: number; code: string; name: string }>;
        family_identifier_types?: Array<{ code: string; name: string }>;
        reference_types?: Array<{ code: string; name: string }>;
    };
}>();

const emit = defineEmits<{
    (e: "clientError", message: string | null): void;
}>();

const ecEnabled = computed(
    () => props.policy.emergency_contacts_enabled !== false,
);
const ecRequired = computed(
    () => props.policy.emergency_contacts_required !== false,
);
const ecMinCount = computed(() =>
    Math.max(1, Number(props.policy.emergency_contacts_count ?? 2)),
);

const refEnabled = computed(() => props.policy.references_enabled !== false);
const refRequired = computed(() => props.policy.references_required !== false);
const refMinCount = computed(() =>
    Math.max(1, Number(props.policy.references_count ?? 2)),
);

const relationshipOptions = computed(() =>
    props.policy.family_relationships?.length
        ? props.policy.family_relationships
        : [
              { id: 1, code: "spouse", name: "Spouse" },
              { id: 2, code: "parent", name: "Parent" },
              { id: 3, code: "sibling", name: "Sibling" },
              { id: 4, code: "guardian", name: "Legal Guardian" },
              { id: 5, code: "other", name: "Other" },
          ],
);

const idTypeOptions = computed(() =>
    props.policy.family_identifier_types?.length
        ? props.policy.family_identifier_types
        : [
              { code: "nid", name: "National ID (NID)" },
              { code: "smart_nid", name: "Smart NID Card" },
              { code: "birth_certificate", name: "Birth Certificate" },
              { code: "passport", name: "Passport" },
              { code: "driving_license", name: "Driving License" },
          ],
);

const referenceTypeOptions = computed(() =>
    props.policy.reference_types?.length
        ? props.policy.reference_types
        : [
              { code: "former_manager", name: "Former Manager / Supervisor" },
              { code: "colleague", name: "Professional / Colleague" },
              { code: "client", name: "Client / Stakeholder" },
              { code: "academic", name: "Academic / Professor" },
              { code: "personal", name: "Personal / Character" },
          ],
);

const existingEcPhotoFor = (idx: number) =>
    props.existingFiles.find((f) => f.file_category === `ec_photo_${idx}`);

const addEmergencyContactSlot = (): void => {
    if (props.emergencyContacts.length >= 5) return;
    props.emergencyContacts.push({
        full_name: "",
        relationship: relationshipOptions.value[0]?.name ?? "Spouse",
        phone: "",
        address: "",
        identifier_type: idTypeOptions.value[0]?.code ?? "nid",
        identifier_number: "",
    });
};

const removeEmergencyContactSlot = (idx: number): void => {
    if (props.emergencyContacts.length <= ecMinCount.value) return;
    props.emergencyContacts.splice(idx, 1);
    delete props.ecPhotos[`ec_photo_${idx}`];
};

const onEcPhotoSelected = (idx: number, event: Event): void => {
    emit("clientError", null);
    const file = (event.target as HTMLInputElement).files?.[0];
    const key = `ec_photo_${idx}`;
    if (!file) {
        delete props.ecPhotos[key];
        return;
    }
    const maxBytes = (props.policy.max_upload_kb || 2048) * 1024;
    if (file.size > maxBytes) {
        emit(
            "clientError",
            `Emergency Contact #${idx + 1} photo exceeds ${props.policy.max_upload_kb || 2048} KB.`,
        );
        return;
    }
    props.ecPhotos[key] = file;
};

const addReferenceSlot = (): void => {
    if (props.references.length >= 5) return;
    props.references.push({
        full_name: "",
        relationship_type:
            referenceTypeOptions.value[0]?.code ?? "former_manager",
        company_organization: "",
        job_title: "",
        email: "",
        phone: "",
        known_duration: "",
        notes: "",
    });
};

const removeReferenceSlot = (idx: number): void => {
    if (props.references.length <= refMinCount.value) return;
    props.references.splice(idx, 1);
};

const isEcRowRequired = (idx: number): boolean =>
    ecRequired.value && idx < ecMinCount.value;

const isRefRowRequired = (idx: number): boolean =>
    refRequired.value && idx < refMinCount.value;
</script>

<template>
    <template v-if="mode === 'edit'">
        <!-- 1. Emergency Contacts Section (Default: 2 Contacts) -->
        <div v-if="ecEnabled" class="border-t pt-4 space-y-3">
            <div class="flex flex-wrap items-center justify-between gap-2">
                <div>
                    <h2 class="text-sm font-bold text-slate-900">
                        Emergency Contacts ({{
                            ecRequired
                                ? `${ecMinCount} Required`
                                : "Optional"
                        }})
                    </h2>
                    <p class="text-xs text-slate-500">
                        Provide full name, relationship, phone number,
                        residential address, NID / ID details, and photo for
                        each emergency contact.
                    </p>
                </div>
                <Button
                    v-if="emergencyContacts.length < 5"
                    type="button"
                    size="sm"
                    variant="outline"
                    class="h-7 text-xs"
                    @click="addEmergencyContactSlot"
                >
                    + Add Another Contact
                </Button>
            </div>

            <div
                v-for="(ec, idx) in emergencyContacts"
                :key="`ec-${idx}`"
                class="rounded-lg border border-slate-200 bg-slate-50/70 p-4 space-y-3"
            >
                <div class="flex items-center justify-between">
                    <Badge variant="outline" class="bg-white text-xs">
                        Emergency Contact #{{ idx + 1 }}
                        <span
                            v-if="idx === 0"
                            class="ml-1 text-emerald-700 font-semibold"
                            >(Primary)</span
                        >
                    </Badge>
                    <button
                        v-if="idx >= ecMinCount"
                        type="button"
                        class="text-xs text-red-600 hover:underline"
                        @click="removeEmergencyContactSlot(idx)"
                    >
                        Remove
                    </button>
                </div>

                <div class="grid grid-cols-1 md:grid-cols-3 gap-3">
                    <div>
                        <Label class="text-xs">
                            Full Name {{ isEcRowRequired(idx) ? "*" : "" }}
                        </Label>
                        <Input
                            v-model="ec.full_name"
                            placeholder="Full legal name"
                            class="mt-1 bg-white"
                            :required="isEcRowRequired(idx)"
                        />
                    </div>

                    <div>
                        <Label class="text-xs">
                            Relationship {{ isEcRowRequired(idx) ? "*" : "" }}
                        </Label>
                        <select
                            v-model="ec.relationship"
                            class="mt-1 w-full h-9 rounded-md border px-2.5 text-sm bg-white"
                        >
                            <option
                                v-for="rel in relationshipOptions"
                                :key="rel.code"
                                :value="rel.name"
                            >
                                {{ rel.name }}
                            </option>
                        </select>
                    </div>

                    <div>
                        <Label class="text-xs">
                            Phone Number {{ isEcRowRequired(idx) ? "*" : "" }}
                        </Label>
                        <Input
                            v-model="ec.phone"
                            placeholder="+880 17XX XXXXXX / +1..."
                            class="mt-1 bg-white"
                            :required="isEcRowRequired(idx)"
                        />
                    </div>

                    <div>
                        <Label class="text-xs">ID Document Type</Label>
                        <select
                            v-model="ec.identifier_type"
                            class="mt-1 w-full h-9 rounded-md border px-2.5 text-sm bg-white"
                        >
                            <option
                                v-for="idOpt in idTypeOptions"
                                :key="idOpt.code"
                                :value="idOpt.code"
                            >
                                {{ idOpt.name }}
                            </option>
                        </select>
                    </div>

                    <div>
                        <Label class="text-xs">
                            NID / ID Number
                            {{
                                isEcRowRequired(idx) && policy.require_ec_nid
                                    ? "*"
                                    : ""
                            }}
                        </Label>
                        <Input
                            v-model="ec.identifier_number"
                            placeholder="Enter NID / Passport / Birth Cert #"
                            class="mt-1 bg-white font-mono text-xs"
                            :required="
                                isEcRowRequired(idx) &&
                                Boolean(policy.require_ec_nid)
                            "
                        />
                    </div>

                    <div class="text-xs">
                        <Label class="text-xs">
                            Photo (JPG/PNG/WEBP)
                            {{
                                isEcRowRequired(idx) &&
                                policy.require_ec_photo &&
                                !existingEcPhotoFor(idx)
                                    ? "*"
                                    : ""
                            }}
                        </Label>
                        <input
                            type="file"
                            accept="image/jpeg,image/png,image/webp"
                            class="mt-1.5 block w-full text-xs"
                            :required="
                                isEcRowRequired(idx) &&
                                Boolean(policy.require_ec_photo) &&
                                !existingEcPhotoFor(idx)
                            "
                            @change="(ev) => onEcPhotoSelected(idx, ev)"
                        />
                        <p
                            v-if="existingEcPhotoFor(idx)"
                            class="text-[11px] text-emerald-700 mt-0.5 truncate"
                        >
                            Saved: {{ existingEcPhotoFor(idx)?.original_name }}
                        </p>
                    </div>

                    <div class="md:col-span-3">
                        <Label class="text-xs">
                            Residential Address
                            {{ isEcRowRequired(idx) ? "*" : "" }}
                        </Label>
                        <Input
                            v-model="ec.address"
                            placeholder="House / Street, Area, City, Postal Code"
                            class="mt-1 bg-white"
                            :required="isEcRowRequired(idx)"
                        />
                    </div>
                </div>
            </div>
        </div>

        <!-- 2. Employee References Section (Default: 2 References) -->
        <div v-if="refEnabled" class="border-t pt-4 space-y-3">
            <div class="flex flex-wrap items-center justify-between gap-2">
                <div>
                    <h2 class="text-sm font-bold text-slate-900">
                        Professional / Personal References ({{
                            refRequired
                                ? `${refMinCount} Required`
                                : "Optional"
                        }})
                    </h2>
                    <p class="text-xs text-slate-500">
                        Provide {{ refMinCount }} references (e.g., former
                        managers, supervisors, or colleagues) with their
                        organization and email or phone number.
                    </p>
                </div>
                <Button
                    v-if="references.length < 5"
                    type="button"
                    size="sm"
                    variant="outline"
                    class="h-7 text-xs"
                    @click="addReferenceSlot"
                >
                    + Add Another Reference
                </Button>
            </div>

            <div
                v-for="(refItem, idx) in references"
                :key="`ref-${idx}`"
                class="rounded-lg border border-slate-200 bg-slate-50/70 p-4 space-y-3"
            >
                <div class="flex items-center justify-between">
                    <Badge variant="outline" class="bg-white text-xs">
                        Reference #{{ idx + 1 }}
                    </Badge>
                    <button
                        v-if="idx >= refMinCount"
                        type="button"
                        class="text-xs text-red-600 hover:underline"
                        @click="removeReferenceSlot(idx)"
                    >
                        Remove
                    </button>
                </div>

                <div class="grid grid-cols-1 md:grid-cols-2 gap-3">
                    <div>
                        <Label class="text-xs">
                            Reference Full Name
                            {{ isRefRowRequired(idx) ? "*" : "" }}
                        </Label>
                        <Input
                            v-model="refItem.full_name"
                            placeholder="e.g. Sarah Jenkins"
                            class="mt-1 bg-white"
                            :required="isRefRowRequired(idx)"
                        />
                    </div>

                    <div>
                        <Label class="text-xs">
                            Reference Type
                            {{ isRefRowRequired(idx) ? "*" : "" }}
                        </Label>
                        <select
                            v-model="refItem.relationship_type"
                            class="mt-1 w-full h-9 rounded-md border px-2.5 text-sm bg-white"
                        >
                            <option
                                v-for="rt in referenceTypeOptions"
                                :key="rt.code"
                                :value="rt.code"
                            >
                                {{ rt.name }}
                            </option>
                        </select>
                    </div>

                    <div>
                        <Label class="text-xs">Company / Organization</Label>
                        <Input
                            v-model="refItem.company_organization"
                            placeholder="e.g. Acme Staffing Ltd"
                            class="mt-1 bg-white"
                        />
                    </div>

                    <div>
                        <Label class="text-xs">Job Title / Position</Label>
                        <Input
                            v-model="refItem.job_title"
                            placeholder="e.g. Operations Manager"
                            class="mt-1 bg-white"
                        />
                    </div>

                    <div>
                        <Label class="text-xs">
                            Email Address
                            <span class="text-slate-400">(or phone)</span>
                        </Label>
                        <Input
                            v-model="refItem.email"
                            type="email"
                            placeholder="reference@company.com"
                            class="mt-1 bg-white"
                        />
                    </div>

                    <div>
                        <Label class="text-xs">
                            Phone Number
                            <span class="text-slate-400">(or email)</span>
                        </Label>
                        <Input
                            v-model="refItem.phone"
                            placeholder="+880 17XX XXXXXX / +1..."
                            class="mt-1 bg-white"
                        />
                    </div>

                    <div>
                        <Label class="text-xs">Duration Known</Label>
                        <Input
                            v-model="refItem.known_duration"
                            placeholder="e.g. 3 years"
                            class="mt-1 bg-white"
                        />
                    </div>

                    <div>
                        <Label class="text-xs">Notes (Optional)</Label>
                        <Input
                            v-model="refItem.notes"
                            placeholder="Working context / department"
                            class="mt-1 bg-white"
                        />
                    </div>
                </div>
            </div>
        </div>
    </template>

    <!-- Read-Only Summary When Locked Under HR Review -->
    <template v-else>
        <div
            v-if="emergencyContacts.some((e) => e.full_name)"
            class="border-t pt-3 space-y-2 text-xs"
        >
            <p class="font-semibold text-slate-900">
                Submitted Emergency Contacts ({{
                    emergencyContacts.filter((e) => e.full_name).length
                }})
            </p>
            <div class="grid grid-cols-1 md:grid-cols-2 gap-2">
                <div
                    v-for="(ec, idx) in emergencyContacts.filter(
                        (e) => e.full_name,
                    )"
                    :key="`ro-ec-${idx}`"
                    class="rounded border bg-slate-50 p-2.5 space-y-0.5"
                >
                    <p class="font-semibold text-slate-900">
                        #{{ idx + 1 }} {{ ec.full_name }} ({{
                            ec.relationship
                        }})
                    </p>
                    <p class="text-slate-600">Phone: {{ ec.phone }}</p>
                    <p v-if="ec.identifier_number" class="font-mono text-[11px]">
                        {{ ec.identifier_type.toUpperCase() }}:
                        {{ ec.identifier_number }}
                    </p>
                    <p v-if="ec.address" class="text-slate-600">
                        Address: {{ ec.address }}
                    </p>
                </div>
            </div>
        </div>

        <div
            v-if="references.some((r) => r.full_name)"
            class="border-t pt-3 space-y-2 text-xs"
        >
            <p class="font-semibold text-slate-900">
                Submitted References ({{
                    references.filter((r) => r.full_name).length
                }})
            </p>
            <div class="grid grid-cols-1 md:grid-cols-2 gap-2">
                <div
                    v-for="(rf, idx) in references.filter((r) => r.full_name)"
                    :key="`ro-ref-${idx}`"
                    class="rounded border bg-slate-50 p-2.5 space-y-0.5"
                >
                    <p class="font-semibold text-slate-900">
                        #{{ idx + 1 }} {{ rf.full_name }}
                    </p>
                    <p
                        v-if="rf.job_title || rf.company_organization"
                        class="text-slate-600"
                    >
                        {{ rf.job_title }}
                        <span v-if="rf.company_organization"
                            >@ {{ rf.company_organization }}</span
                        >
                    </p>
                    <p class="text-slate-600">
                        {{ [rf.email, rf.phone].filter(Boolean).join(" · ") }}
                    </p>
                </div>
            </div>
        </div>
    </template>
</template>
