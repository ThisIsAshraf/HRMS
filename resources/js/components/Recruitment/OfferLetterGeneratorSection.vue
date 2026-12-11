<script setup lang="ts">
import { onMounted, ref } from "vue";
import { Link, useForm } from "@inertiajs/vue3";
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
import { Badge } from "@/components/ui/badge";

interface Paginated<T> {
    data: T[];
    current_page: number;
    last_page: number;
    total: number;
    links: Array<{ url: string | null; label: string; active: boolean }>;
}

interface EmployeeQuickFill {
    id: number;
    employee_number: string;
    hire_date?: string;
    first_name: string;
    last_name: string | null;
    position_title?: string | null;
    gross_salary_amount?: string | null;
    currency_code?: string | null;
    personal_email?: string | null;
    work_email?: string | null;
    mobile_phone?: string | null;
    residential_address?: string | null;
}

const props = defineProps<{
    candidates: Array<{
        id: number;
        first_name: string;
        last_name: string | null;
        primary_email: string;
    }>;
    employments?: EmployeeQuickFill[];
    preselectedEmploymentId?: number;
    offerLetters?: Paginated<{
        id: number;
        uuid: string;
        new_values: string;
        occurred_at: string;
    }>;
}>();

const offerDocForm = useForm<{
    candidate_name: string;
    candidate_address: string;
    candidate_email: string;
    candidate_phone: string;
    position: string;
    start_date: string;
    reporting_to: string;
    monthly_rate: string;
    offer_date: string;
    cc_emails: string;
    bcc_emails: string;
    send_email_immediately: boolean;
    extra_attachments: File[];
}>({
    candidate_name: "",
    candidate_address: "",
    candidate_email: "",
    candidate_phone: "",
    position: "",
    start_date: "",
    reporting_to: "",
    monthly_rate: "",
    offer_date: new Date().toISOString().slice(0, 10),
    cc_emails: "",
    bcc_emails: "",
    send_email_immediately: true,
    extra_attachments: [],
});

const handleCreateExtraFiles = (e: Event): void => {
    const files = (e.target as HTMLInputElement).files;
    offerDocForm.extra_attachments = files ? Array.from(files) : [];
};

const prefillFromCandidate = (candId: string): void => {
    const found = props.candidates.find((c) => String(c.id) === candId);
    if (!found) return;
    offerDocForm.candidate_name =
        `${found.first_name} ${found.last_name ?? ""}`.trim();
    offerDocForm.candidate_email = found.primary_email;
};

const prefillFromEmployee = (empId: string): void => {
    const emp = (props.employments ?? []).find((e) => String(e.id) === empId);
    if (!emp) return;
    offerDocForm.candidate_name =
        `${emp.first_name} ${emp.last_name ?? ""}`.trim();
    offerDocForm.candidate_email = emp.personal_email || emp.work_email || "";
    offerDocForm.candidate_phone = emp.mobile_phone || "";
    offerDocForm.candidate_address = emp.residential_address || "";
    offerDocForm.position = emp.position_title || "";
    if (emp.hire_date) {
        offerDocForm.start_date = emp.hire_date;
    }
    if (emp.gross_salary_amount) {
        offerDocForm.monthly_rate = `${emp.currency_code || "USD"} ${Number(emp.gross_salary_amount).toFixed(2)}/month`;
    }
};

onMounted(() => {
    if (props.preselectedEmploymentId && props.preselectedEmploymentId > 0) {
        prefillFromEmployee(String(props.preselectedEmploymentId));
    }
});

interface OfferDocSnapshot {
    uuid: string;
    sign_token?: string;
    offer_number: string;
    candidate_name: string;
    candidate_email: string;
    position: string;
    start_date: string;
    monthly_rate: string;
    offer_date: string;
    signed_status?: string;
    signed_at?: string;
    cc_emails?: string;
    bcc_emails?: string;
}

const parseOfferDoc = (raw: string): OfferDocSnapshot | null => {
    try {
        return JSON.parse(raw) as OfferDocSnapshot;
    } catch {
        return null;
    }
};

const copiedSignUuid = ref<string>("");
const copySignLink = async (snap: OfferDocSnapshot): Promise<void> => {
    const token = snap.sign_token || snap.uuid;
    const url = `${window.location.origin}/offer/sign/${token}`;
    await navigator.clipboard?.writeText(url);
    copiedSignUuid.value = snap.uuid;
    setTimeout(() => {
        copiedSignUuid.value = "";
    }, 2500);
};

const emailModalSnap = ref<OfferDocSnapshot | null>(null);
const emailDispatchForm = useForm<{
    to_email: string;
    cc_emails: string;
    bcc_emails: string;
    subject: string;
    body: string;
    extra_attachments: File[];
}>({
    to_email: "",
    cc_emails: "",
    bcc_emails: "",
    subject: "",
    body: "",
    extra_attachments: [],
});

const openEmailDrawer = (snap: OfferDocSnapshot): void => {
    emailModalSnap.value = snap;
    emailDispatchForm.to_email = snap.candidate_email;
    emailDispatchForm.cc_emails = snap.cc_emails || "";
    emailDispatchForm.bcc_emails = snap.bcc_emails || "";
    emailDispatchForm.subject = "";
    emailDispatchForm.body = "";
    emailDispatchForm.extra_attachments = [];
};

const handleDispatchExtraFiles = (e: Event): void => {
    const files = (e.target as HTMLInputElement).files;
    emailDispatchForm.extra_attachments = files ? Array.from(files) : [];
};

const submitEmailDrawer = (): void => {
    if (!emailModalSnap.value) return;
    emailDispatchForm.post(
        `/recruitment/offer-letters/${emailModalSnap.value.uuid}/email`,
        {
            forceFormData: true,
            onSuccess: () => {
                emailModalSnap.value = null;
            },
        },
    );
};
</script>

<template>
    <Card>
        <CardHeader>
            <CardTitle class="text-base"
                >Generate 4-Page Offer Letter & Remote IT Policy (PDF +
                E-Signature Link + Email)</CardTitle
            >
            <CardDescription>
                Quick-fill from an Onboarded Employee (uses their Personal
                Email) or an ATS Candidate, and dispatch the 4-page PDF + E-Sign
                URL.
            </CardDescription>
        </CardHeader>
        <CardContent class="space-y-4 text-xs">
            <form
                class="space-y-3"
                @submit.prevent="
                    offerDocForm.post('/recruitment/offer-letters', {
                        forceFormData: true,
                    })
                "
            >
                <div
                    class="grid grid-cols-1 md:grid-cols-2 gap-3 p-3 rounded-lg border bg-slate-50"
                >
                    <div>
                        <Label class="font-semibold"
                            >Quick-Fill from Registered Employee (Uses Personal
                            Email)</Label
                        >
                        <select
                            :value="preselectedEmploymentId || ''"
                            class="mt-1 w-full rounded-md border border-slate-300 bg-white px-2.5 py-2"
                            @change="
                                prefillFromEmployee(
                                    ($event.target as HTMLSelectElement).value,
                                )
                            "
                        >
                            <option value="">
                                -- Select Onboarded Employee --
                            </option>
                            <option
                                v-for="emp in employments ?? []"
                                :key="emp.id"
                                :value="emp.id"
                            >
                                {{ emp.employee_number }} · {{ emp.first_name }}
                                {{ emp.last_name }} ({{
                                    emp.personal_email ||
                                    emp.work_email ||
                                    "No email"
                                }})
                            </option>
                        </select>
                    </div>
                    <div>
                        <Label class="font-semibold"
                            >Or Quick-Fill from ATS Candidate</Label
                        >
                        <select
                            class="mt-1 w-full rounded-md border border-slate-300 bg-white px-2.5 py-2"
                            @change="
                                prefillFromCandidate(
                                    ($event.target as HTMLSelectElement).value,
                                )
                            "
                        >
                            <option value="">-- Select ATS Candidate --</option>
                            <option
                                v-for="c in candidates"
                                :key="c.id"
                                :value="c.id"
                            >
                                {{ c.first_name }} {{ c.last_name }} ({{
                                    c.primary_email
                                }})
                            </option>
                        </select>
                    </div>
                </div>

                <div class="grid grid-cols-1 md:grid-cols-3 gap-3">
                    <div>
                        <Label>Employee / Candidate Full Name *</Label>
                        <Input
                            v-model="offerDocForm.candidate_name"
                            placeholder="{{EMP_NAME}}"
                            class="mt-1"
                            required
                        />
                    </div>
                    <div>
                        <Label
                            >Personal Email (Receives Offer Letter & E-Sign
                            Link) *</Label
                        >
                        <Input
                            v-model="offerDocForm.candidate_email"
                            type="email"
                            placeholder="{{EMP_EMAIL}}"
                            class="mt-1"
                            required
                        />
                    </div>
                    <div>
                        <Label>Mobile Phone *</Label>
                        <Input
                            v-model="offerDocForm.candidate_phone"
                            placeholder="{{EMP_PHONE}}"
                            class="mt-1"
                            required
                        />
                    </div>
                </div>

                <div class="grid grid-cols-1 md:grid-cols-4 gap-3">
                    <div class="md:col-span-2">
                        <Label>Residential Address *</Label>
                        <Input
                            v-model="offerDocForm.candidate_address"
                            placeholder="{{EMP_ADDRESS}}"
                            class="mt-1"
                            required
                        />
                    </div>
                    <div>
                        <Label>Position / Role Title *</Label>
                        <Input
                            v-model="offerDocForm.position"
                            placeholder="{{EMP_POSITION}}"
                            class="mt-1"
                            required
                        />
                    </div>
                    <div>
                        <Label>Monthly Rate *</Label>
                        <Input
                            v-model="offerDocForm.monthly_rate"
                            placeholder="{{MONTHLY_RATE}}"
                            class="mt-1"
                            required
                        />
                    </div>
                </div>

                <div class="grid grid-cols-1 md:grid-cols-3 gap-3">
                    <div>
                        <Label>Start Date & Timezone *</Label>
                        <Input
                            v-model="offerDocForm.start_date"
                            placeholder="Day, Month DD, YYYY at HH:MM am/pm TZ"
                            class="mt-1"
                            required
                        />
                    </div>
                    <div>
                        <Label>Reporting To (Project Lead / Managers) *</Label>
                        <Input
                            v-model="offerDocForm.reporting_to"
                            placeholder="Project Lead / Supervisor Name(s)"
                            class="mt-1"
                            required
                        />
                    </div>
                    <div>
                        <Label>Offer Letter Issue Date *</Label>
                        <Input
                            v-model="offerDocForm.offer_date"
                            type="date"
                            class="mt-1"
                            required
                        />
                    </div>
                </div>

                <div
                    class="grid grid-cols-1 md:grid-cols-3 gap-3 bg-slate-50 p-3 rounded-lg border"
                >
                    <div>
                        <Label>CC Recipients (Optional)</Label>
                        <Input
                            v-model="offerDocForm.cc_emails"
                            placeholder="cc1@company.com, cc2@company.com"
                            class="mt-1"
                        />
                    </div>
                    <div>
                        <Label>BCC Recipients (Optional)</Label>
                        <Input
                            v-model="offerDocForm.bcc_emails"
                            placeholder="bcc@company.com"
                            class="mt-1"
                        />
                    </div>
                    <div>
                        <Label
                            >Additional Attachments (Optional, Multiple)</Label
                        >
                        <input
                            type="file"
                            multiple
                            class="mt-1 block w-full text-xs text-slate-600"
                            @change="handleCreateExtraFiles"
                        />
                    </div>
                </div>

                <div
                    class="flex flex-wrap items-center justify-between gap-3 pt-1"
                >
                    <label
                        class="flex items-center gap-2 font-medium text-slate-800 cursor-pointer"
                    >
                        <input
                            v-model="offerDocForm.send_email_immediately"
                            type="checkbox"
                        />
                        Email Offer Letter PDF + E-Sign Link immediately to
                        personal email (with CC/BCC & attachments)
                    </label>
                    <Button type="submit" :disabled="offerDocForm.processing"
                        >Generate 4-Page Offer Letter & E-Sign Link</Button
                    >
                </div>
            </form>

            <!-- Email / CC / BCC / Extra Attachments Composer Drawer -->
            <div
                v-if="emailModalSnap"
                class="rounded-xl border-2 border-sky-600 bg-sky-50/40 p-4 space-y-3"
            >
                <div class="flex items-center justify-between">
                    <p class="font-bold text-sm text-slate-900">
                        Send Offer Letter Email ({{
                            emailModalSnap.offer_number
                        }}
                        · {{ emailModalSnap.candidate_name }})
                    </p>
                    <button
                        type="button"
                        class="text-xs text-slate-500 underline"
                        @click="emailModalSnap = null"
                    >
                        Close
                    </button>
                </div>
                <form class="space-y-3" @submit.prevent="submitEmailDrawer">
                    <div class="grid grid-cols-1 md:grid-cols-3 gap-3">
                        <div>
                            <Label>To *</Label
                            ><Input
                                v-model="emailDispatchForm.to_email"
                                type="email"
                                class="mt-1 bg-white"
                                required
                            />
                        </div>
                        <div>
                            <Label>CC (Comma-separated)</Label
                            ><Input
                                v-model="emailDispatchForm.cc_emails"
                                placeholder="cc@company.com"
                                class="mt-1 bg-white"
                            />
                        </div>
                        <div>
                            <Label>BCC (Comma-separated)</Label
                            ><Input
                                v-model="emailDispatchForm.bcc_emails"
                                placeholder="bcc@company.com"
                                class="mt-1 bg-white"
                            />
                        </div>
                    </div>
                    <div class="grid grid-cols-1 md:grid-cols-2 gap-3">
                        <div>
                            <Label>Subject Override (Optional)</Label
                            ><Input
                                v-model="emailDispatchForm.subject"
                                placeholder="Uses Admin Panel subject template if blank"
                                class="mt-1 bg-white"
                            />
                        </div>
                        <div>
                            <Label
                                >Additional Attachments (Optional,
                                Multiple)</Label
                            ><input
                                type="file"
                                multiple
                                class="mt-1 block w-full text-xs text-slate-700 bg-white border rounded p-1.5"
                                @change="handleDispatchExtraFiles"
                            />
                        </div>
                    </div>
                    <div>
                        <Label>Body Override (Optional)</Label>
                        <textarea
                            v-model="emailDispatchForm.body"
                            rows="2"
                            placeholder="Uses Admin Panel email body template (with {{sign_url}}) if blank"
                            class="mt-1 w-full rounded-md border border-slate-300 bg-white px-3 py-1.5 text-xs"
                        ></textarea>
                    </div>
                    <div class="flex justify-end gap-2">
                        <Button
                            type="button"
                            size="sm"
                            variant="outline"
                            @click="emailModalSnap = null"
                            >Cancel</Button
                        >
                        <Button
                            type="submit"
                            size="sm"
                            :disabled="emailDispatchForm.processing"
                            >Send Offer Letter + Attachments</Button
                        >
                    </div>
                </form>
            </div>

            <div
                v-if="(offerLetters?.data?.length ?? 0) > 0"
                class="border-t pt-3 space-y-2"
            >
                <p class="font-semibold text-slate-800">
                    Generated 4-Page Offer Letters ({{
                        offerLetters?.total ?? 0
                    }})
                </p>
                <template v-for="ol in offerLetters?.data ?? []" :key="ol.uuid">
                    <div
                        v-if="parseOfferDoc(ol.new_values)"
                        class="p-3 rounded bg-slate-50 border flex flex-col lg:flex-row lg:items-center justify-between gap-2"
                    >
                        <div>
                            <p class="font-semibold text-slate-900">
                                {{
                                    parseOfferDoc(ol.new_values)?.offer_number
                                }}
                                ·
                                {{
                                    parseOfferDoc(ol.new_values)?.candidate_name
                                }}
                                — {{ parseOfferDoc(ol.new_values)?.position }}
                                <Badge
                                    :variant="
                                        parseOfferDoc(ol.new_values)
                                            ?.signed_status === 'signed'
                                            ? 'default'
                                            : 'secondary'
                                    "
                                    class="ml-1.5 text-[10px]"
                                >
                                    {{
                                        parseOfferDoc(ol.new_values)
                                            ?.signed_status === "signed"
                                            ? `Signed (${parseOfferDoc(ol.new_values)?.signed_at})`
                                            : "Pending E-Sign"
                                    }}
                                </Badge>
                            </p>
                            <p class="text-slate-600">
                                Rate:
                                <strong>{{
                                    parseOfferDoc(ol.new_values)?.monthly_rate
                                }}</strong>
                                · Start:
                                {{ parseOfferDoc(ol.new_values)?.start_date }} ·
                                Email:
                                <span class="font-mono">{{
                                    parseOfferDoc(ol.new_values)
                                        ?.candidate_email
                                }}</span>
                            </p>
                        </div>
                        <div
                            class="flex flex-wrap items-center gap-1.5 shrink-0"
                        >
                            <Button
                                size="sm"
                                variant="outline"
                                @click="
                                    copySignLink(parseOfferDoc(ol.new_values)!)
                                "
                            >
                                {{
                                    copiedSignUuid === ol.uuid
                                        ? "Copied Sign Link!"
                                        : "Copy E-Sign Link"
                                }}
                            </Button>
                            <a
                                :href="`/offer/sign/${parseOfferDoc(ol.new_values)?.sign_token || ol.uuid}`"
                                target="_blank"
                            >
                                <Button size="sm" variant="outline"
                                    >Open Sign Page</Button
                                >
                            </a>
                            <a
                                :href="`/recruitment/offer-letters/${ol.uuid}/pdf`"
                            >
                                <Button size="sm" variant="outline"
                                    >Download 4-Page PDF</Button
                                >
                            </a>
                            <Button
                                size="sm"
                                @click="
                                    openEmailDrawer(
                                        parseOfferDoc(ol.new_values)!,
                                    )
                                "
                                >Email (CC/BCC/Attach)</Button
                            >
                        </div>
                    </div>
                </template>

                <div
                    v-if="(offerLetters?.last_page ?? 1) > 1"
                    class="flex flex-wrap gap-1 pt-2"
                >
                    <template
                        v-for="(lnk, i) in offerLetters?.links ?? []"
                        :key="i"
                    >
                        <Link
                            v-if="lnk.url"
                            :href="lnk.url"
                            class="px-2.5 py-1 rounded border"
                            :class="
                                lnk.active
                                    ? 'bg-slate-900 text-white'
                                    : 'bg-white'
                            "
                            v-html="lnk.label"
                        />
                    </template>
                </div>
            </div>
        </CardContent>
    </Card>
</template>
