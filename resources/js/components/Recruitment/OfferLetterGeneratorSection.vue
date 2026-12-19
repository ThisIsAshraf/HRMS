<script setup lang="ts">
import { computed, onMounted, ref, watch } from "vue";
import { useDateTimeFormat } from "@/composables/useDateTimeFormat";
import { Link, router, useForm, usePage } from "@inertiajs/vue3";
import SearchableSelect from "@/components/SearchableSelect.vue";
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
    reporting_managers?: string | null;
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

const page = usePage();
const { formatDate } = useDateTimeFormat();
const isGlobalAdmin = computed(() => {
    const authUser = (page.props as Record<string, any>)?.auth?.user;
    const roles: Array<{ code?: string } | string> = authUser?.roles ?? [];
    return roles.some((r) => (typeof r === "string" ? r : r?.code) === "global_super_admin");
});
const showGeneratorForm = ref(true);

const deleteOfferLetter = (uuid: string, offerNumber?: string): void => {
    if (!confirm(`Permanently delete Offer Letter ${offerNumber || uuid}? This cannot be undone.`)) return;
    router.delete(`/recruitment/offer-letters/${uuid}`, { preserveScroll: true });
};

const selectedEmployeeId = ref<string | number>(
    props.preselectedEmploymentId && props.preselectedEmploymentId > 0
        ? props.preselectedEmploymentId
        : "",
);
const selectedCandidateId = ref<string | number>("");

const employeeOptions = computed(() =>
    (props.employments ?? []).map((emp) => ({
        value: emp.id,
        label: `${emp.employee_number} · ${emp.first_name} ${emp.last_name ?? ""} (${emp.personal_email || emp.work_email || "No email"})`
            .replace(/\s+/g, " ")
            .trim(),
    })),
);

const candidateOptions = computed(() =>
    props.candidates.map((c) => ({
        value: c.id,
        label: `${c.first_name} ${c.last_name ?? ""} (${c.primary_email})`
            .replace(/\s+/g, " ")
            .trim(),
    })),
);

// Searchable multi-select helpers for Reporting To, CC, and BCC
const allPeople = computed(() =>
    (props.employments ?? []).map((emp) => {
        const fullName = `${emp.first_name} ${emp.last_name ?? ""}`.trim();
        const email = (emp.work_email || emp.personal_email || "").trim();
        return {
            id: emp.id,
            name: fullName,
            email,
            position: emp.position_title || "",
            searchText: `${emp.employee_number} ${fullName} ${email} ${emp.position_title ?? ""}`.toLowerCase(),
        };
    }),
);

// Reporting To multi-select
const reportingSelected = ref<string[]>([]);
const reportingQuery = ref<string>("");
const reportingOpen = ref<boolean>(false);

const filteredReportingPeople = computed(() => {
    const q = reportingQuery.value.trim().toLowerCase();
    return allPeople.value
        .filter((p) => !q || p.searchText.includes(q))
        .slice(0, 20);
});

const syncReportingToForm = (): void => {
    offerDocForm.reporting_to = reportingSelected.value.join(", ");
};

const addReportingItem = (val: string): void => {
    const cleaned = val.trim();
    if (!cleaned || reportingSelected.value.includes(cleaned)) return;
    reportingSelected.value.push(cleaned);
    reportingQuery.value = "";
    syncReportingToForm();
};

const removeReportingItem = (val: string): void => {
    reportingSelected.value = reportingSelected.value.filter((v) => v !== val);
    syncReportingToForm();
};

// CC multi-select
const ccSelected = ref<string[]>([]);
const ccQuery = ref<string>("");
const ccOpen = ref<boolean>(false);

const filteredCcPeople = computed(() => {
    const q = ccQuery.value.trim().toLowerCase();
    return allPeople.value
        .filter((p) => p.email !== "" && (!q || p.searchText.includes(q)))
        .slice(0, 20);
});

const syncCcToForm = (): void => {
    offerDocForm.cc_emails = ccSelected.value.join(", ");
};

const addCcEmail = (val: string): void => {
    const cleaned = val.trim();
    if (!cleaned || ccSelected.value.includes(cleaned)) return;
    ccSelected.value.push(cleaned);
    ccQuery.value = "";
    syncCcToForm();
};

const removeCcEmail = (val: string): void => {
    ccSelected.value = ccSelected.value.filter((v) => v !== val);
    syncCcToForm();
};

// BCC multi-select
const bccSelected = ref<string[]>([]);
const bccQuery = ref<string>("");
const bccOpen = ref<boolean>(false);

const filteredBccPeople = computed(() => {
    const q = bccQuery.value.trim().toLowerCase();
    return allPeople.value
        .filter((p) => p.email !== "" && (!q || p.searchText.includes(q)))
        .slice(0, 20);
});

const syncBccToForm = (): void => {
    offerDocForm.bcc_emails = bccSelected.value.join(", ");
};

const addBccEmail = (val: string): void => {
    const cleaned = val.trim();
    if (!cleaned || bccSelected.value.includes(cleaned)) return;
    bccSelected.value.push(cleaned);
    bccQuery.value = "";
    syncBccToForm();
};

const removeBccEmail = (val: string): void => {
    bccSelected.value = bccSelected.value.filter((v) => v !== val);
    syncBccToForm();
};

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
    const mgrNames = (emp.reporting_managers || "")
        .split(",")
        .map((s) => s.trim())
        .filter((s) => s !== "");
    reportingSelected.value = Array.from(new Set(mgrNames));
    syncReportingToForm();
};

watch(selectedEmployeeId, (val) => {
    if (val !== "" && val !== null && val !== undefined) {
        prefillFromEmployee(String(val));
        selectedCandidateId.value = "";
    }
});

watch(selectedCandidateId, (val) => {
    if (val !== "" && val !== null && val !== undefined) {
        prefillFromCandidate(String(val));
        selectedEmployeeId.value = "";
    }
});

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

// Filters for Generated Offer Letters list
const offerSearchQuery = ref<string>("");
const offerStatusFilter = ref<string>("all");
const offerPositionFilter = ref<string>("all");

const parsedOfferList = computed(() =>
    (props.offerLetters?.data ?? [])
        .map((ol) => ({ ol, snap: parseOfferDoc(ol.new_values) }))
        .filter((row): row is { ol: { id: number; uuid: string; new_values: string; occurred_at: string }; snap: OfferDocSnapshot } => row.snap !== null),
);

const availablePositions = computed(() => {
    const set = new Set<string>();
    parsedOfferList.value.forEach(({ snap }) => {
        if (snap.position) set.add(snap.position);
    });
    return Array.from(set).sort();
});

const filteredOfferList = computed(() => {
    const q = offerSearchQuery.value.trim().toLowerCase();
    return parsedOfferList.value.filter(({ snap }) => {
        const status = (snap.signed_status || "pending").toLowerCase();
        if (offerStatusFilter.value !== "all" && status !== offerStatusFilter.value) {
            return false;
        }
        if (offerPositionFilter.value !== "all" && snap.position !== offerPositionFilter.value) {
            return false;
        }
        if (q) {
            const hay = `${snap.offer_number} ${snap.candidate_name} ${snap.candidate_email} ${snap.position}`.toLowerCase();
            if (!hay.includes(q)) return false;
        }
        return true;
    });
});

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

const submitOfferForm = (): void => {
    if (reportingQuery.value.trim()) {
        addReportingItem(reportingQuery.value);
    }
    if (ccQuery.value.trim()) {
        addCcEmail(ccQuery.value);
    }
    if (bccQuery.value.trim()) {
        addBccEmail(bccQuery.value);
    }
    offerDocForm.post("/recruitment/offer-letters", {
        forceFormData: true,
    });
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
            <form class="space-y-3" @submit.prevent="submitOfferForm">
                <div
                    class="grid grid-cols-1 md:grid-cols-2 gap-3 p-3 rounded-lg border bg-slate-50"
                >
                    <div>
                        <Label class="font-semibold"
                            >Quick-Fill from Registered Employee (Uses Personal
                            Email)</Label
                        >
                        <div class="mt-1">
                            <SearchableSelect
                                v-model="selectedEmployeeId"
                                :options="employeeOptions"
                                placeholder="Search employee #, name, or email..."
                            />
                        </div>
                    </div>
                    <div>
                        <Label class="font-semibold"
                            >Or Quick-Fill from ATS Candidate</Label
                        >
                        <div class="mt-1">
                            <SearchableSelect
                                v-model="selectedCandidateId"
                                :options="candidateOptions"
                                placeholder="Search ATS candidate name or email..."
                            />
                        </div>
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
                    <div class="relative">
                        <Label>Reporting To (Project Lead / Managers) *</Label>
                        <div
                            class="mt-1 min-h-9 w-full rounded-md border border-slate-300 bg-white px-2 py-1 flex flex-wrap items-center gap-1"
                        >
                            <span
                                v-for="item in reportingSelected"
                                :key="item"
                                class="inline-flex items-center gap-1 rounded bg-slate-900 text-white px-2 py-0.5 text-[11px]"
                            >
                                {{ item }}
                                <button
                                    type="button"
                                    class="hover:text-red-300"
                                    @click="removeReportingItem(item)"
                                >
                                    ×
                                </button>
                            </span>
                            <input
                                v-model="reportingQuery"
                                type="text"
                                placeholder="Search manager or type name & Enter..."
                                class="flex-1 min-w-[120px] outline-none bg-transparent text-xs py-0.5"
                                @focus="reportingOpen = true"
                                @keydown.enter.prevent="
                                    addReportingItem(reportingQuery)
                                "
                            />
                        </div>
                        <div
                            v-if="reportingOpen"
                            class="absolute z-30 mt-1 w-full max-h-48 overflow-y-auto rounded-md border bg-white shadow-lg"
                        >
                            <div class="flex justify-end px-2 py-1 border-b bg-slate-50">
                                <button
                                    type="button"
                                    class="text-[11px] text-slate-500 underline"
                                    @click="reportingOpen = false"
                                >
                                    Close
                                </button>
                            </div>
                            <button
                                v-for="p in filteredReportingPeople"
                                :key="p.id"
                                type="button"
                                class="w-full text-left px-3 py-1.5 hover:bg-slate-100 border-b last:border-b-0"
                                @click="
                                    addReportingItem(p.name);
                                    reportingOpen = false;
                                "
                            >
                                <span class="font-medium text-slate-900">{{
                                    p.name
                                }}</span>
                                <span
                                    v-if="p.position"
                                    class="text-slate-500 ml-1"
                                    >· {{ p.position }}</span
                                >
                            </button>
                            <div
                                v-if="filteredReportingPeople.length === 0"
                                class="px-3 py-2 text-slate-500"
                            >
                                Press Enter to add "{{ reportingQuery }}"
                            </div>
                        </div>
                    </div>
                    <div>
                        <Label>Offer Letter Issue Date *</Label>
                        <div class="mt-1 flex items-center gap-2">
                            <Input
                                :model-value="formatDate(offerDocForm.offer_date) || offerDocForm.offer_date"
                                readonly
                                class="bg-slate-50 font-mono text-xs"
                            />
                            <input
                                v-model="offerDocForm.offer_date"
                                type="date"
                                aria-label="Pick Offer Letter Issue Date"
                                class="h-9 rounded-md border border-slate-300 bg-white px-2 text-xs text-slate-700"
                            />
                        </div></div>
                </div>

                <div
                    class="grid grid-cols-1 md:grid-cols-3 gap-3 bg-slate-50 p-3 rounded-lg border"
                >
                    <div class="relative">
                        <Label>CC Recipients (Optional)</Label>
                        <div
                            class="mt-1 min-h-9 w-full rounded-md border border-slate-300 bg-white px-2 py-1 flex flex-wrap items-center gap-1"
                        >
                            <span
                                v-for="email in ccSelected"
                                :key="email"
                                class="inline-flex items-center gap-1 rounded bg-sky-100 text-sky-900 px-2 py-0.5 text-[11px]"
                            >
                                {{ email }}
                                <button
                                    type="button"
                                    class="hover:text-red-600"
                                    @click="removeCcEmail(email)"
                                >
                                    ×
                                </button>
                            </span>
                            <input
                                v-model="ccQuery"
                                type="text"
                                placeholder="Search user or type email & Enter..."
                                class="flex-1 min-w-[120px] outline-none bg-transparent text-xs py-0.5"
                                @focus="ccOpen = true"
                                @keydown.enter.prevent="addCcEmail(ccQuery)"
                            />
                        </div>
                        <div
                            v-if="ccOpen"
                            class="absolute z-30 mt-1 w-full max-h-48 overflow-y-auto rounded-md border bg-white shadow-lg"
                        >
                            <div class="flex justify-end px-2 py-1 border-b bg-slate-50">
                                <button
                                    type="button"
                                    class="text-[11px] text-slate-500 underline"
                                    @click="ccOpen = false"
                                >
                                    Close
                                </button>
                            </div>
                            <button
                                v-for="p in filteredCcPeople"
                                :key="p.id"
                                type="button"
                                class="w-full text-left px-3 py-1.5 hover:bg-slate-100 border-b last:border-b-0"
                                @click="
                                    addCcEmail(p.email);
                                    ccOpen = false;
                                "
                            >
                                <span class="font-medium text-slate-900">{{
                                    p.name
                                }}</span>
                                <span class="text-slate-500 ml-1"
                                    >({{ p.email }})</span
                                >
                            </button>
                        </div>
                    </div>

                    <div class="relative">
                        <Label>BCC Recipients (Optional)</Label>
                        <div
                            class="mt-1 min-h-9 w-full rounded-md border border-slate-300 bg-white px-2 py-1 flex flex-wrap items-center gap-1"
                        >
                            <span
                                v-for="email in bccSelected"
                                :key="email"
                                class="inline-flex items-center gap-1 rounded bg-slate-200 text-slate-900 px-2 py-0.5 text-[11px]"
                            >
                                {{ email }}
                                <button
                                    type="button"
                                    class="hover:text-red-600"
                                    @click="removeBccEmail(email)"
                                >
                                    ×
                                </button>
                            </span>
                            <input
                                v-model="bccQuery"
                                type="text"
                                placeholder="Search user or type email & Enter..."
                                class="flex-1 min-w-[120px] outline-none bg-transparent text-xs py-0.5"
                                @focus="bccOpen = true"
                                @keydown.enter.prevent="addBccEmail(bccQuery)"
                            />
                        </div>
                        <div
                            v-if="bccOpen"
                            class="absolute z-30 mt-1 w-full max-h-48 overflow-y-auto rounded-md border bg-white shadow-lg"
                        >
                            <div class="flex justify-end px-2 py-1 border-b bg-slate-50">
                                <button
                                    type="button"
                                    class="text-[11px] text-slate-500 underline"
                                    @click="bccOpen = false"
                                >
                                    Close
                                </button>
                            </div>
                            <button
                                v-for="p in filteredBccPeople"
                                :key="p.id"
                                type="button"
                                class="w-full text-left px-3 py-1.5 hover:bg-slate-100 border-b last:border-b-0"
                                @click="
                                    addBccEmail(p.email);
                                    bccOpen = false;
                                "
                            >
                                <span class="font-medium text-slate-900">{{
                                    p.name
                                }}</span>
                                <span class="text-slate-500 ml-1"
                                    >({{ p.email }})</span
                                >
                            </button>
                        </div>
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
                <div
                    class="flex flex-col md:flex-row md:items-center justify-between gap-2 pb-1"
                >
                    <p class="font-semibold text-slate-800">
                        Generated 4-Page Offer Letters ({{
                            filteredOfferList.length
                        }}
                        of {{ offerLetters?.total ?? 0 }})
                    </p>
                    <div class="flex flex-wrap items-center gap-2">
                        <Input
                            v-model="offerSearchQuery"
                            placeholder="Search name, email, offer #..."
                            class="h-8 w-52 text-xs"
                        />
                        <select
                            v-model="offerStatusFilter"
                            class="h-8 rounded-md border border-slate-300 bg-white px-2 text-xs"
                        >
                            <option value="all">All Statuses</option>
                            <option value="pending">Pending E-Sign</option>
                            <option value="signed">Signed</option>
                            <option value="accepted">Accepted</option>
                            <option value="denied">Denied</option>
                        </select>
                        <select
                            v-model="offerPositionFilter"
                            class="h-8 rounded-md border border-slate-300 bg-white px-2 text-xs"
                        >
                            <option value="all">All Positions</option>
                            <option
                                v-for="pos in availablePositions"
                                :key="pos"
                                :value="pos"
                            >
                                {{ pos }}
                            </option>
                        </select>
                    </div>
                </div>

                <div
                    v-if="filteredOfferList.length === 0"
                    class="p-4 rounded bg-slate-50 border text-center text-slate-500"
                >
                    No offer letters match the current filters.
                </div>

                <div
                    v-for="{ ol, snap } in filteredOfferList"
                    :key="ol.uuid"
                    class="p-3 rounded bg-slate-50 border flex flex-col lg:flex-row lg:items-center justify-between gap-2"
                >
                    <div>
                        <p class="font-semibold text-slate-900">
                            {{ snap.offer_number }} · {{ snap.candidate_name }}
                            — {{ snap.position }}
                            <Badge
                                :variant="
                                    snap.signed_status === 'signed' ||
                                    snap.signed_status === 'accepted'
                                        ? 'default'
                                        : 'secondary'
                                "
                                class="ml-1.5 text-[10px]"
                            >
                                {{
                                    snap.signed_status === "signed"
                                        ? `Signed (${snap.signed_at})`
                                        : snap.signed_status === "accepted"
                                          ? "Accepted"
                                          : snap.signed_status === "denied"
                                            ? "Denied"
                                            : "Pending E-Sign"
                                }}
                            </Badge>
                        </p>
                        <p class="text-slate-600">
                            Rate: <strong>{{ snap.monthly_rate }}</strong> ·
                            Start: {{ snap.start_date }} · Email:
                            <span class="font-mono">{{
                                snap.candidate_email
                            }}</span>
                        </p>
                    </div>
                    <div class="flex flex-wrap items-center gap-1.5 shrink-0">
                        <Button
                            size="sm"
                            variant="outline"
                            @click="copySignLink(snap)"
                        >
                            {{
                                copiedSignUuid === ol.uuid
                                    ? "Copied Sign Link!"
                                    : "Copy E-Sign Link"
                            }}
                        </Button>
                        <a
                            :href="`/offer/sign/${snap.sign_token || ol.uuid}`"
                            target="_blank"
                        >
                            <Button size="sm" variant="outline"
                                >Open Sign Page</Button
                            >
                        </a>
                        <a :href="`/recruitment/offer-letters/${ol.uuid}/pdf`">
                            <Button size="sm" variant="outline"
                                >Download 4-Page PDF</Button
                            >
                        </a>
                        <Button size="sm" @click="openEmailDrawer(snap)"
                            >Email (CC/BCC/Attach)</Button
                        >
                        <Button
                            v-if="isGlobalAdmin"
                            size="sm"
                            variant="destructive"
                            @click="deleteOfferLetter(ol.uuid, snap.offer_number)"
                            >Delete</Button
                        >
                    </div>
                </div>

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
