<script setup lang="ts">
import { computed } from "vue";
import { useForm } from "@inertiajs/vue3";
import OfferLetterPreviewPane from "@/components/Settings/templates/OfferLetterPreviewPane.vue";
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

const props = defineProps<{
    settings: Record<string, string>;
}>();

const form = useForm({
    offer_show_logo: props.settings.offer_show_logo ?? "1",
    offer_logo_alignment: props.settings.offer_logo_alignment ?? "center",
    offer_heading_color: props.settings.offer_heading_color ?? "#8b0000",
    offer_logo_height: props.settings.offer_logo_height ?? "54",
    offer_logo_width: props.settings.offer_logo_width ?? "190",
    offer_body_font_family: props.settings.offer_body_font_family ?? "serif",
    offer_body_font_size: props.settings.offer_body_font_size ?? "10.5",
    offer_heading_font_family:
        props.settings.offer_heading_font_family ?? "serif",
    offer_heading_font_size: props.settings.offer_heading_font_size ?? "11.5",
    offer_list_font_family: props.settings.offer_list_font_family ?? "serif",
    offer_list_font_size: props.settings.offer_list_font_size ?? "10.5",
    offer_signature_font_family:
        props.settings.offer_signature_font_family ?? "serif",
    offer_signature_font_size:
        props.settings.offer_signature_font_size ?? "10.5",
    offer_confidential_label:
        props.settings.offer_confidential_label ?? "Private and Confidential",
    offer_salutation:
        props.settings.offer_salutation ?? "Dear {{candidate_name}},",
    offer_intro_p1:
        props.settings.offer_intro_p1 ??
        "This Contract is an agreement of the principal terms of your responsibilities and payment terms in your position as {{position}}.",
    offer_intro_p2:
        props.settings.offer_intro_p2 ??
        "Your start date is {{start_date}}. Upon your start date you will report directly to {{reporting_to}}.",
    offer_clause_a_label:
        props.settings.offer_clause_a_label ?? "(a) Monthly Rate:",
    offer_clause_a_body:
        props.settings.offer_clause_a_body ??
        "Your monthly rate will be {{monthly_rate}}, less all necessary taxes and exchange rates to your local currency, based on a 40-hour work week. No overtime will be paid unless you have received special approval in advance.",
    offer_clause_a_sub1:
        props.settings.offer_clause_a_sub1 ??
        "For partial months (e.g., if your employment starts in the middle of the month), your first months' salary will be pro-rated according to the number of days you worked in that month.",
    offer_clause_a_sub2:
        props.settings.offer_clause_a_sub2 ??
        "You will also be entitled for a performance bonus of $25 every three months subject to the standards are met.",
    offer_clause_a_sub3:
        props.settings.offer_clause_a_sub3 ??
        "This monthly rate will be covered by the Company for services rendered.",
    offer_clause_b_label:
        props.settings.offer_clause_b_label ?? "(b) Working Hours:",
    offer_clause_b_body:
        props.settings.offer_clause_b_body ??
        "Monday through Friday, 9:00 am to 5:30 pm US Eastern Time (may be modified by your Project Lead as needed). Contractors are expected to be online and accessible for the entirety of their work shift, aside from the allotted 30-minute lunch break. Your hours will be tracked electronically in uAttend.",
    offer_clause_c_label:
        props.settings.offer_clause_c_label ?? "(c) Payment Process:",
    offer_clause_c_body:
        props.settings.offer_clause_c_body ??
        "Monthly payment will be made via electronic transfer. Instructions for setting up the payment process will be provided on your first day of employment.",
    offer_clause_d_label:
        props.settings.offer_clause_d_label ?? "(d) Performance Reviews:",
    offer_clause_d_body:
        props.settings.offer_clause_d_body ??
        "This position will have annual performance reviews. Your monthly rate will be evaluated at that time, based on the results of your performance review.",
    offer_clause_e_label:
        props.settings.offer_clause_e_label ?? "(e) Paid Leave:",
    offer_clause_e_body:
        props.settings.offer_clause_e_body ??
        "All NSG Corporate Holidays, as announced by the HR Department, will be paid days off (10 days per year).",
    offer_holidays_heading:
        props.settings.offer_holidays_heading ?? "2025 Paid Company Holidays",
    offer_holidays_page1:
        props.settings.offer_holidays_page1 ??
        "New Year's Day: January 1, 2025",
    offer_holidays_page2:
        props.settings.offer_holidays_page2 ??
        "Martin Luther King, Jr. Day: January 20, 2025\nPresidents Day: February 17, 2025\nMemorial Day: May 26, 2025\nJuneteenth: June 19, 2025\nIndependence Day: July 4, 2025\nLabor Day: September 1, 2025\nThanksgiving: November 27, 2025\nDay after Thanksgiving: November 28, 2025\nChristmas: December 25, 2025",
    offer_holidays_extra_pto:
        props.settings.offer_holidays_extra_pto ??
        "3 Additional Holiday PTO days that will be announced via BD Operations Team.",
    offer_clause_e_probation:
        props.settings.offer_clause_e_probation ??
        "There is a 6 month probationary period. You will receive a salary review after the probation period ends along with additional 5 days of paid time off (PTO) to be used as sick or vacation leave.",
    offer_clause_e_notice:
        props.settings.offer_clause_e_notice ??
        "Paid time off must be approved by your Project Lead and the Bangladesh Team Lead, in writing, at least two weeks in advance. Emergency sick leave must be requested in writing to your Project Lead and the BD Team Lead at least two hours prior to the start of your shift.\nUnused PTO does not carry over from year to year.",
    offer_clause_f_label:
        props.settings.offer_clause_f_label ?? "(f) Unpaid Leave:",
    offer_clause_f_body:
        props.settings.offer_clause_f_body ??
        "All other leave will be unpaid and must be requested in writing to your Manager and the BD Team Lead at least two weeks in advance. Emergency sick leave will be unpaid and must be requested in writing to your Manager and the BD Team Lead as soon as possible, but at least two hours prior to the start of your shift.",
    offer_clause_g_label:
        props.settings.offer_clause_g_label ?? "(g) Work Environment:",
    offer_clause_g_body:
        props.settings.offer_clause_g_body ??
        "The Contractor must establish an approved and appropriate work environment within their home and have the resources to do their job effectively. This location should be a dedicated workstation and free from noise or distraction. Employees are responsible for maintaining a stable and reliable Internet connection that allows them to work virtually.",
    offer_clause_g_sub1:
        props.settings.offer_clause_g_sub1 ??
        "If you will be working from a location other than your approved workstation, your Manager and the BD Team Lead must be informed in writing at least two weeks in advance.",
    offer_clause_h_label:
        props.settings.offer_clause_h_label ?? "(h) Outside Employment:",
    offer_clause_h_body:
        props.settings.offer_clause_h_body ??
        "An employee is required to obtain written supervisor approval before engaging in any outside employment or business relationship that interferes with the working hours of the project. Employees must disclose any second job and its working hours. The second job hours cannot overlap with our company work hours. Failure to disclose additional employment is grounds for termination. Any Updates to second job schedules must be reported promptly.",
    offer_clause_i_label:
        props.settings.offer_clause_i_label ?? "(i) Festival Bonus:",
    offer_clause_i_body:
        props.settings.offer_clause_i_body ??
        "Contractors will be eligible for two festival bonuses per year. Each festival bonus will equate to 50% of your monthly salary (total of 1 month salary for the year).",
    offer_clause_j_label:
        props.settings.offer_clause_j_label ?? "(j) Resignation & Termination:",
    offer_clause_j_body:
        props.settings.offer_clause_j_body ??
        "There is a 30 day notice period for resignation.",
    offer_clause_j_sub1:
        props.settings.offer_clause_j_sub1 ??
        "The company will provide a 30 day notice for terminations due to role elimination or budgeting reasons. The company will not provide advance notice if there is cause for immediate termination such as poor work performance.",
    offer_clause_j_sub2:
        props.settings.offer_clause_j_sub2 ??
        "A Contractor who is either terminated or leaves the Company of their own volition will not collect any additional compensation packages and/or bonus or incentive payments.",
    offer_closing_legal:
        props.settings.offer_closing_legal ??
        "By signing, you acknowledge that this Offer Letter represents the contracted agreement between you and the Company. While contracted by the Company, it is understood that you agree to devote your best efforts to furthering the business and affairs of the Company and any affiliates to the exclusion of any other person or entity and you agree not to accept other employment or affiliation with any other entity without the express prior written consent of the Company.",
    offer_closing_welcome:
        props.settings.offer_closing_welcome ??
        "Noor Staffing Group looks forward to working together.",
    offer_signer_closing: props.settings.offer_signer_closing ?? "Sincerely,",
    offer_signer_name:
        props.settings.offer_signer_name ?? "David L. Giampietro,",
    offer_signer_title: props.settings.offer_signer_title ?? "General Counsel",
    offer_it_title:
        props.settings.offer_it_title ??
        "Information Technology Requirements for Remote Employees",
    offer_it_intro:
        props.settings.offer_it_intro ??
        "NSG employees working in a remote, home office setting are required to adhere to the following Information Technology (IT) requirements and remote work standards.",
    offer_it_criteria_intro:
        props.settings.offer_it_criteria_intro ??
        "The following four criteria are must-have requirements to be eligible for a remote position with NSG:",
    offer_it_criteria_list:
        props.settings.offer_it_criteria_list ??
        "Stable and reliable internet service in the employee's home.\nEthernet connection required. No Wifi or shared connections.\nSecure, fully functioning personal computer. No shared, public or other devices where security might be compromised.\nBackup power supply/internet access in the case of power outages.",
    offer_it_standards_intro:
        props.settings.offer_it_standards_intro ??
        "In addition to the above criteria, all NSG employees must adhere to the following remote working IT standards.",
    offer_it_standards_list:
        props.settings.offer_it_standards_list ??
        "The remote employee agrees to work from a secure, home-based location with secure and reliable wired internet access.\nThe remote employee will not use company programs or data for purposes other than company business.\nThe remote employee will implement the steps for good information security in the home-office setting and will check with his/her manager when security matters are an issue.\nThe remote employee will log off from computer when not present to ensure confidentiality and data is securely stored.\nThe remote employee will safeguard confidential information and ensure that there are security controls in place on their personal device to protect data and prevent unauthorized disclosure.\nThe remote employee will ensure that company's electronic sensitive data is stored only in approved locations.",
    offer_it_ack_closing:
        props.settings.offer_it_ack_closing ??
        "Your signature below confirms that your remote office setup, computer and internet access are in adherence with the NSG IT policy for remote employees.",
    offer_default_cc: props.settings.offer_default_cc ?? "",
    offer_default_bcc: props.settings.offer_default_bcc ?? "",
    intake_enabled: props.settings.intake_enabled ?? "1",
    intake_max_upload_kb: props.settings.intake_max_upload_kb ?? "2048",
    intake_require_checkbook: props.settings.intake_require_checkbook ?? "1",
    intake_reviewer_emails: props.settings.intake_reviewer_emails ?? "",
    intake_custom_fields_json: props.settings.intake_custom_fields_json ?? "[]",
    offer_email_subject:
        props.settings.offer_email_subject ??
        "Offer Letter ({{offer_number}}) - {{position}} | {{company_name}}",
    offer_email_body:
        props.settings.offer_email_body ??
        "Hello {{candidate_name}},\n\nPlease review and digitally sign your Offer Letter ({{offer_number}}) for the position of {{position}} starting {{start_date}}.\n\nDirect E-Sign Link:\n{{sign_url}}\n\nA copy of your 4-page Offer Letter PDF is also attached for your records.",
    offer_signed_email_subject:
        props.settings.offer_signed_email_subject ??
        "Re: Offer Letter ({{offer_number}}) - Signed by {{candidate_name}}",
    offer_signed_email_body:
        props.settings.offer_signed_email_body ??
        "Hello Team,\n\n{{candidate_name}} has digitally signed Offer Letter {{offer_number}} ({{position}}) on {{signed_at}}.\n\nPrint Name: {{print_name}}\nVerification Hash: {{signature_hash}}\n\nThe executed 4-page PDF is attached.",
});

const orgPrefix = computed(() =>
    (props.settings.org_prefix || "NSG").toUpperCase(),
);
const sampleRef = computed(
    () => `${orgPrefix.value}-OFR-${new Date().getFullYear()}-0001`,
);
const placeholderHint =
    "Placeholders: {{candidate_name}}, {{position}}, {{start_date}}, {{offer_number}}, {{monthly_rate}}, {{sign_url}}, {{company_name}}";
</script>

<template>
    <div class="grid grid-cols-1 xl:grid-cols-12 gap-6 items-start">
        <form
            class="xl:col-span-7 space-y-5"
            @submit.prevent="
                form.post('/administration/settings/forms/offer-letter')
            "
        >
            <Card>
                <CardHeader
                    class="flex flex-row items-center justify-between border-b pb-4"
                >
                    <div>
                        <CardTitle class="text-base"
                            >Offer Letter & Remote IT Policy Designer (Exact
                            4-Page Replica)</CardTitle
                        >
                        <CardDescription>
                            Customize every line, logo alignment, and
                            per-section font family/size. Prefix:
                            <span
                                class="font-mono font-semibold text-rose-700"
                                >{{ sampleRef }}</span
                            >
                        </CardDescription>
                    </div>
                    <Button type="submit" :disabled="form.processing"
                        >Save Offer Letter Template</Button
                    >
                </CardHeader>

                <CardContent class="pt-5 space-y-4 text-xs">
                    <!-- Logo & Color Controls -->
                    <div
                        class="grid grid-cols-1 md:grid-cols-5 gap-3 items-end p-3 rounded-lg border bg-slate-50"
                    >
                        <label
                            class="flex items-center gap-2 font-semibold pb-2"
                        >
                            <input
                                type="checkbox"
                                :checked="form.offer_show_logo === '1'"
                                @change="
                                    form.offer_show_logo = (
                                        $event.target as HTMLInputElement
                                    ).checked
                                        ? '1'
                                        : '0'
                                "
                            />
                            Show Logo
                        </label>
                        <div>
                            <Label>Logo Position</Label>
                            <select
                                v-model="form.offer_logo_alignment"
                                class="mt-1 w-full rounded-md border border-slate-300 bg-white px-2 py-1.5 text-xs font-medium"
                            >
                                <option value="center">Center (Middle)</option>
                                <option value="left">Left Aligned</option>
                                <option value="right">Right Aligned</option>
                            </select>
                        </div>
                        <div>
                            <Label>Brand Accent Color</Label>
                            <div class="mt-1 flex items-center gap-1.5">
                                <input
                                    v-model="form.offer_heading_color"
                                    type="color"
                                    class="h-8 w-10 rounded border"
                                />
                                <Input
                                    v-model="form.offer_heading_color"
                                    class="font-mono text-xs"
                                />
                            </div>
                        </div>
                        <div>
                            <Label>Logo H (px)</Label
                            ><Input
                                v-model="form.offer_logo_height"
                                type="number"
                                class="mt-1"
                            />
                        </div>
                        <div>
                            <Label>Logo W (px)</Label
                            ><Input
                                v-model="form.offer_logo_width"
                                type="number"
                                class="mt-1"
                            />
                        </div>
                    </div>

                    <!-- Per-Section Font Family & Font Size Controls -->
                    <div
                        class="rounded-lg border border-sky-200 bg-sky-50/40 p-3 space-y-3"
                    >
                        <p
                            class="font-bold uppercase tracking-wider text-[11px] text-sky-950"
                        >
                            Section Typography (Font Style & Size in pt)
                        </p>
                        <div class="grid grid-cols-1 md:grid-cols-4 gap-3">
                            <div class="space-y-1 bg-white p-2 rounded border">
                                <Label class="font-semibold"
                                    >1. Body Paragraphs</Label
                                >
                                <select
                                    v-model="form.offer_body_font_family"
                                    class="w-full rounded border border-slate-300 px-2 py-1 text-xs"
                                >
                                    <option value="serif">
                                        Serif (Times New Roman)
                                    </option>
                                    <option value="sans">
                                        Sans-Serif (Arial)
                                    </option>
                                    <option value="mono">
                                        Monospace (Courier)
                                    </option>
                                </select>
                                <Input
                                    v-model="form.offer_body_font_size"
                                    type="number"
                                    step="0.5"
                                    min="8"
                                    max="16"
                                    class="h-7 text-xs"
                                />
                            </div>

                            <div class="space-y-1 bg-white p-2 rounded border">
                                <Label class="font-semibold"
                                    >2. Section Headings</Label
                                >
                                <select
                                    v-model="form.offer_heading_font_family"
                                    class="w-full rounded border border-slate-300 px-2 py-1 text-xs"
                                >
                                    <option value="serif">
                                        Serif (Times New Roman)
                                    </option>
                                    <option value="sans">
                                        Sans-Serif (Arial)
                                    </option>
                                    <option value="mono">
                                        Monospace (Courier)
                                    </option>
                                </select>
                                <Input
                                    v-model="form.offer_heading_font_size"
                                    type="number"
                                    step="0.5"
                                    min="9"
                                    max="20"
                                    class="h-7 text-xs"
                                />
                            </div>

                            <div class="space-y-1 bg-white p-2 rounded border">
                                <Label class="font-semibold"
                                    >3. Holiday & IT Bullets</Label
                                >
                                <select
                                    v-model="form.offer_list_font_family"
                                    class="w-full rounded border border-slate-300 px-2 py-1 text-xs"
                                >
                                    <option value="serif">
                                        Serif (Times New Roman)
                                    </option>
                                    <option value="sans">
                                        Sans-Serif (Arial)
                                    </option>
                                    <option value="mono">
                                        Monospace (Courier)
                                    </option>
                                </select>
                                <Input
                                    v-model="form.offer_list_font_size"
                                    type="number"
                                    step="0.5"
                                    min="8"
                                    max="16"
                                    class="h-7 text-xs"
                                />
                            </div>

                            <div class="space-y-1 bg-white p-2 rounded border">
                                <Label class="font-semibold"
                                    >4. Signature Block</Label
                                >
                                <select
                                    v-model="form.offer_signature_font_family"
                                    class="w-full rounded border border-slate-300 px-2 py-1 text-xs"
                                >
                                    <option value="serif">
                                        Serif (Times New Roman)
                                    </option>
                                    <option value="sans">
                                        Sans-Serif (Arial)
                                    </option>
                                    <option value="mono">
                                        Monospace (Courier)
                                    </option>
                                </select>
                                <Input
                                    v-model="form.offer_signature_font_size"
                                    type="number"
                                    step="0.5"
                                    min="8"
                                    max="16"
                                    class="h-7 text-xs"
                                />
                            </div>
                        </div>
                    </div>

                    <div class="grid grid-cols-1 md:grid-cols-2 gap-3">
                        <div>
                            <Label>Top Left Header Label</Label
                            ><Input
                                v-model="form.offer_confidential_label"
                                class="mt-1"
                            />
                        </div>
                        <div>
                            <Label>Salutation Line</Label
                            ><Input
                                v-model="form.offer_salutation"
                                class="mt-1"
                            />
                        </div>
                    </div>

                    <div>
                        <Label>Opening Paragraph 1</Label
                        ><textarea
                            v-model="form.offer_intro_p1"
                            rows="2"
                            class="mt-1 w-full rounded-md border border-slate-300 px-3 py-2 text-xs"
                        ></textarea>
                    </div>
                    <div>
                        <Label>Opening Paragraph 2</Label
                        ><textarea
                            v-model="form.offer_intro_p2"
                            rows="2"
                            class="mt-1 w-full rounded-md border border-slate-300 px-3 py-2 text-xs"
                        ></textarea>
                    </div>

                    <div class="border-t pt-3 space-y-2">
                        <div class="grid grid-cols-1 md:grid-cols-3 gap-2">
                            <div>
                                <Label>Clause (a) Heading</Label
                                ><Input
                                    v-model="form.offer_clause_a_label"
                                    class="mt-1 font-bold"
                                />
                            </div>
                            <div class="md:col-span-2">
                                <Label>Clause (a) Main Text</Label
                                ><textarea
                                    v-model="form.offer_clause_a_body"
                                    rows="2"
                                    class="mt-1 w-full rounded-md border border-slate-300 px-3 py-1.5 text-xs"
                                ></textarea>
                            </div>
                        </div>
                        <div>
                            <Label>Clause (a) Indented Paragraph 1</Label
                            ><textarea
                                v-model="form.offer_clause_a_sub1"
                                rows="2"
                                class="mt-1 w-full rounded-md border border-slate-300 px-3 py-1.5 text-xs"
                            ></textarea>
                        </div>
                        <div>
                            <Label>Clause (a) Indented Paragraph 2</Label
                            ><textarea
                                v-model="form.offer_clause_a_sub2"
                                rows="2"
                                class="mt-1 w-full rounded-md border border-slate-300 px-3 py-1.5 text-xs"
                            ></textarea>
                        </div>
                        <div>
                            <Label>Clause (a) Indented Paragraph 3</Label
                            ><Input
                                v-model="form.offer_clause_a_sub3"
                                class="mt-1"
                            />
                        </div>
                    </div>

                    <div
                        class="grid grid-cols-1 md:grid-cols-3 gap-2 border-t pt-3"
                    >
                        <div>
                            <Label>Clause (b) Heading</Label
                            ><Input
                                v-model="form.offer_clause_b_label"
                                class="mt-1 font-bold"
                            />
                        </div>
                        <div class="md:col-span-2">
                            <Label>Clause (b) Working Hours</Label
                            ><textarea
                                v-model="form.offer_clause_b_body"
                                rows="3"
                                class="mt-1 w-full rounded-md border border-slate-300 px-3 py-1.5 text-xs"
                            ></textarea>
                        </div>
                    </div>
                    <div class="grid grid-cols-1 md:grid-cols-3 gap-2">
                        <div>
                            <Label>Clause (c) Heading</Label
                            ><Input
                                v-model="form.offer_clause_c_label"
                                class="mt-1 font-bold"
                            />
                        </div>
                        <div class="md:col-span-2">
                            <Label>Clause (c) Payment Process</Label
                            ><textarea
                                v-model="form.offer_clause_c_body"
                                rows="2"
                                class="mt-1 w-full rounded-md border border-slate-300 px-3 py-1.5 text-xs"
                            ></textarea>
                        </div>
                    </div>
                    <div class="grid grid-cols-1 md:grid-cols-3 gap-2">
                        <div>
                            <Label>Clause (d) Heading</Label
                            ><Input
                                v-model="form.offer_clause_d_label"
                                class="mt-1 font-bold"
                            />
                        </div>
                        <div class="md:col-span-2">
                            <Label>Clause (d) Performance Reviews</Label
                            ><textarea
                                v-model="form.offer_clause_d_body"
                                rows="2"
                                class="mt-1 w-full rounded-md border border-slate-300 px-3 py-1.5 text-xs"
                            ></textarea>
                        </div>
                    </div>

                    <div class="border-t pt-3 space-y-2">
                        <div class="grid grid-cols-1 md:grid-cols-3 gap-2">
                            <div>
                                <Label>Clause (e) Heading</Label
                                ><Input
                                    v-model="form.offer_clause_e_label"
                                    class="mt-1 font-bold"
                                />
                            </div>
                            <div class="md:col-span-2">
                                <Label>Clause (e) Intro Text</Label
                                ><textarea
                                    v-model="form.offer_clause_e_body"
                                    rows="2"
                                    class="mt-1 w-full rounded-md border border-slate-300 px-3 py-1.5 text-xs"
                                ></textarea>
                            </div>
                        </div>
                        <div class="grid grid-cols-1 md:grid-cols-2 gap-2">
                            <div>
                                <Label>Underlined Holiday Heading</Label
                                ><Input
                                    v-model="form.offer_holidays_heading"
                                    class="mt-1 font-bold underline"
                                />
                            </div>
                            <div>
                                <Label>Page 1 Holiday Line(s)</Label
                                ><Input
                                    v-model="form.offer_holidays_page1"
                                    class="mt-1"
                                />
                            </div>
                        </div>
                        <div>
                            <Label>Page 2 Paid Company Holidays</Label
                            ><textarea
                                v-model="form.offer_holidays_page2"
                                rows="5"
                                class="mt-1 w-full rounded-md border border-slate-300 px-3 py-1.5 text-xs font-mono"
                            ></textarea>
                        </div>
                        <div>
                            <Label>Additional Holiday PTO Line</Label
                            ><Input
                                v-model="form.offer_holidays_extra_pto"
                                class="mt-1 font-semibold"
                            />
                        </div>
                        <div>
                            <Label>6-Month Probation Paragraph</Label
                            ><textarea
                                v-model="form.offer_clause_e_probation"
                                rows="2"
                                class="mt-1 w-full rounded-md border border-slate-300 px-3 py-1.5 text-xs"
                            ></textarea>
                        </div>
                        <div>
                            <Label>PTO & Sick Leave Notice Paragraphs</Label
                            ><textarea
                                v-model="form.offer_clause_e_notice"
                                rows="3"
                                class="mt-1 w-full rounded-md border border-slate-300 px-3 py-1.5 text-xs"
                            ></textarea>
                        </div>
                    </div>

                    <div class="border-t pt-3 space-y-2">
                        <div class="grid grid-cols-1 md:grid-cols-3 gap-2">
                            <div>
                                <Label>Clause (f) Heading</Label
                                ><Input
                                    v-model="form.offer_clause_f_label"
                                    class="mt-1 font-bold"
                                />
                            </div>
                            <div class="md:col-span-2">
                                <Label>Clause (f) Unpaid Leave</Label
                                ><textarea
                                    v-model="form.offer_clause_f_body"
                                    rows="2"
                                    class="mt-1 w-full rounded-md border border-slate-300 px-3 py-1.5 text-xs"
                                ></textarea>
                            </div>
                        </div>
                        <div class="grid grid-cols-1 md:grid-cols-3 gap-2">
                            <div>
                                <Label>Clause (g) Heading</Label
                                ><Input
                                    v-model="form.offer_clause_g_label"
                                    class="mt-1 font-bold"
                                />
                            </div>
                            <div class="md:col-span-2">
                                <Label>Clause (g) Work Environment</Label
                                ><textarea
                                    v-model="form.offer_clause_g_body"
                                    rows="2"
                                    class="mt-1 w-full rounded-md border border-slate-300 px-3 py-1.5 text-xs"
                                ></textarea>
                            </div>
                        </div>
                        <div>
                            <Label
                                >Clause (g) Indented Relocation Paragraph</Label
                            ><textarea
                                v-model="form.offer_clause_g_sub1"
                                rows="2"
                                class="mt-1 w-full rounded-md border border-slate-300 px-3 py-1.5 text-xs"
                            ></textarea>
                        </div>
                        <div class="grid grid-cols-1 md:grid-cols-3 gap-2">
                            <div>
                                <Label>Clause (h) Heading</Label
                                ><Input
                                    v-model="form.offer_clause_h_label"
                                    class="mt-1 font-bold"
                                />
                            </div>
                            <div class="md:col-span-2">
                                <Label>Clause (h) Outside Employment</Label
                                ><textarea
                                    v-model="form.offer_clause_h_body"
                                    rows="3"
                                    class="mt-1 w-full rounded-md border border-slate-300 px-3 py-1.5 text-xs"
                                ></textarea>
                            </div>
                        </div>
                        <div class="grid grid-cols-1 md:grid-cols-3 gap-2">
                            <div>
                                <Label>Clause (i) Heading</Label
                                ><Input
                                    v-model="form.offer_clause_i_label"
                                    class="mt-1 font-bold"
                                />
                            </div>
                            <div class="md:col-span-2">
                                <Label>Clause (i) Festival Bonus</Label
                                ><textarea
                                    v-model="form.offer_clause_i_body"
                                    rows="2"
                                    class="mt-1 w-full rounded-md border border-slate-300 px-3 py-1.5 text-xs"
                                ></textarea>
                            </div>
                        </div>
                        <div class="grid grid-cols-1 md:grid-cols-3 gap-2">
                            <div>
                                <Label>Clause (j) Heading</Label
                                ><Input
                                    v-model="form.offer_clause_j_label"
                                    class="mt-1 font-bold"
                                />
                            </div>
                            <div class="md:col-span-2">
                                <Label>Clause (j) Notice Line</Label
                                ><Input
                                    v-model="form.offer_clause_j_body"
                                    class="mt-1"
                                />
                            </div>
                        </div>
                        <div>
                            <Label
                                >Clause (j) Indented Termination
                                Paragraph</Label
                            ><textarea
                                v-model="form.offer_clause_j_sub1"
                                rows="2"
                                class="mt-1 w-full rounded-md border border-slate-300 px-3 py-1.5 text-xs"
                            ></textarea>
                        </div>
                        <div>
                            <Label
                                >Clause (j) Indented Bonus Forfeiture
                                Paragraph</Label
                            ><textarea
                                v-model="form.offer_clause_j_sub2"
                                rows="2"
                                class="mt-1 w-full rounded-md border border-slate-300 px-3 py-1.5 text-xs"
                            ></textarea>
                        </div>
                    </div>

                    <div class="border-t pt-3 space-y-2">
                        <p
                            class="font-bold uppercase tracking-wider text-[11px] text-slate-600"
                        >
                            Page 3 Legal Closing & Signatory Block
                        </p>
                        <textarea
                            v-model="form.offer_closing_legal"
                            rows="3"
                            class="w-full rounded-md border border-slate-300 px-3 py-1.5 text-xs"
                        ></textarea>
                        <div class="grid grid-cols-1 md:grid-cols-4 gap-2">
                            <div>
                                <Label>Welcome Line</Label
                                ><Input
                                    v-model="form.offer_closing_welcome"
                                    class="mt-1"
                                />
                            </div>
                            <div>
                                <Label>Closing</Label
                                ><Input
                                    v-model="form.offer_signer_closing"
                                    class="mt-1"
                                />
                            </div>
                            <div>
                                <Label>Signer Name</Label
                                ><Input
                                    v-model="form.offer_signer_name"
                                    class="mt-1"
                                />
                            </div>
                            <div>
                                <Label>Signer Title (Italic)</Label
                                ><Input
                                    v-model="form.offer_signer_title"
                                    class="mt-1 italic"
                                />
                            </div>
                        </div>
                    </div>

                    <div class="border-t pt-3 space-y-2">
                        <p
                            class="font-bold uppercase tracking-wider text-[11px] text-slate-600"
                        >
                            Page 4: Information Technology Requirements for
                            Remote Employees
                        </p>
                        <Input
                            v-model="form.offer_it_title"
                            class="font-bold"
                        />
                        <textarea
                            v-model="form.offer_it_intro"
                            rows="2"
                            class="w-full rounded-md border border-slate-300 px-3 py-1.5 text-xs"
                        ></textarea>
                        <Input
                            v-model="form.offer_it_criteria_intro"
                            class="font-semibold"
                        />
                        <textarea
                            v-model="form.offer_it_criteria_list"
                            rows="4"
                            class="w-full rounded-md border border-slate-300 px-3 py-1.5 text-xs"
                        ></textarea>
                        <Input
                            v-model="form.offer_it_standards_intro"
                            class="font-semibold"
                        />
                        <textarea
                            v-model="form.offer_it_standards_list"
                            rows="5"
                            class="w-full rounded-md border border-slate-300 px-3 py-1.5 text-xs"
                        ></textarea>
                        <textarea
                            v-model="form.offer_it_ack_closing"
                            rows="2"
                            class="w-full rounded-md border border-slate-300 px-3 py-1.5 text-xs"
                        ></textarea>
                    </div>

                    <div class="border-t pt-3 space-y-3">
                        <p
                            class="font-bold uppercase tracking-wider text-[11px] text-slate-600"
                        >
                            Offer Letter E-Sign Request & Signed Confirmation
                            Email Settings
                        </p>
                        <div class="grid grid-cols-1 md:grid-cols-2 gap-3">
                            <div>
                                <Label>Default CC Recipients</Label
                                ><Input
                                    v-model="form.offer_default_cc"
                                    placeholder="hr@noorstaffing.com"
                                    class="mt-1"
                                />
                            </div>
                            <div>
                                <Label>Default BCC Recipients</Label
                                ><Input
                                    v-model="form.offer_default_bcc"
                                    placeholder="legal@noorstaffing.com"
                                    class="mt-1"
                                />
                            </div>
                        </div>
                        <div>
                            <Label>1. Initial E-Sign Request Subject</Label
                            ><Input
                                v-model="form.offer_email_subject"
                                class="mt-1"
                            />
                        </div>
                        <div>
                            <Label>1. Initial E-Sign Request Body</Label>
                            <textarea
                                v-model="form.offer_email_body"
                                rows="3"
                                class="mt-1 w-full rounded-md border border-slate-300 px-3 py-1.5 text-xs font-mono"
                            ></textarea>
                            <p class="mt-1 text-[11px] font-mono text-rose-700">
                                {{ placeholderHint }}
                            </p>
                        </div>
                        <div>
                            <Label>2. Signed Copy Confirmation Subject</Label
                            ><Input
                                v-model="form.offer_signed_email_subject"
                                class="mt-1"
                            />
                        </div>
                        <div>
                            <Label>2. Signed Copy Confirmation Body</Label
                            ><textarea
                                v-model="form.offer_signed_email_body"
                                rows="3"
                                class="mt-1 w-full rounded-md border border-slate-300 px-3 py-1.5 text-xs font-mono"
                            ></textarea>
                        </div>
                    </div>

                    <div class="border-t pt-3 space-y-3">
                        <p class="font-bold uppercase tracking-wider text-[11px] text-slate-600">
                            Candidate Onboarding Intake & Checkbook Settings
                        </p>
                        <div class="grid grid-cols-1 md:grid-cols-3 gap-3">
                            <label class="flex items-center gap-2 text-xs font-medium">
                                <input type="checkbox" true-value="1" false-value="0" v-model="form.intake_enabled" />
                                Enable Onboarding Intake Link
                            </label>
                            <label class="flex items-center gap-2 text-xs font-medium">
                                <input type="checkbox" true-value="1" false-value="0" v-model="form.intake_require_checkbook" />
                                Require Blank Checkbook Copy
                            </label>
                            <div>
                                <Label>Max Upload Size (KB, max 2048)</Label>
                                <Input type="number" min="256" max="2048" v-model="form.intake_max_upload_kb" class="mt-1" />
                            </div>
                        </div>
                        <div>
                            <Label>Reviewer Notification Emails (comma-separated)</Label>
                            <Input v-model="form.intake_reviewer_emails" placeholder="hr@noorstaffing.com, payroll@noorstaffing.com" class="mt-1" />
                        </div>
                        <div>
                            <Label>Custom Intake Fields (JSON array)</Label>
                            <textarea
                                v-model="form.intake_custom_fields_json"
                                rows="4"
                                class="mt-1 w-full rounded-md border border-slate-300 px-3 py-1.5 text-xs font-mono"
                            ></textarea>
                        </div>
                    </div>
                </CardContent>
            </Card>
        </form>

        <OfferLetterPreviewPane :settings="settings" :form="form.data()" />
    </div>
</template>
