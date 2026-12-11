<script setup lang="ts">
import { computed, ref } from "vue";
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
import { Badge } from "@/components/ui/badge";

const props = defineProps<{
    settings: Record<string, string>;
}>();

const previewPage = ref<1 | 2 | 3 | 4>(1);

const form = useForm({
    offer_show_logo: props.settings.offer_show_logo ?? "1",
    offer_logo_alignment: props.settings.offer_logo_alignment ?? "center",
    offer_heading_color: props.settings.offer_heading_color ?? "#8b0000",
    offer_logo_height: props.settings.offer_logo_height ?? "54",
    offer_logo_width: props.settings.offer_logo_width ?? "190",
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

const interpolate = (text: string): string =>
    text
        .replace(/\{\{candidate_name\}\}/g, "Aiatul Al-Amin Ador")
        .replace(/\{\{position\}\}/g, "Credentialer")
        .replace(
            /\{\{start_date\}\}/g,
            "Monday, November 10, 2025 at 9:00 am EST (New York)",
        )
        .replace(
            /\{\{reporting_to\}\}/g,
            "Project Lead, Min Filban and Yeiner Atehortua",
        )
        .replace(/\{\{monthly_rate\}\}/g, "USD 350/month")
        .replace(/\{\{offer_number\}\}/g, sampleRef.value)
        .replace(
            /\{\{company_name\}\}/g,
            props.settings.site_title || "Noor Staffing Group",
        );

const logoAlignClass = computed(() => {
    if (form.offer_logo_alignment === "left") return "text-left";
    if (form.offer_logo_alignment === "right") return "text-right";
    return "text-center";
});

const serifPaperStyle = {
    fontFamily: "Times New Roman, Times, Georgia, serif",
};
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
                            Every single line, indent, logo alignment, and email
                            template is configurable. Prefix:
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
                            <Label>Logo H (px)</Label>
                            <Input
                                v-model="form.offer_logo_height"
                                type="number"
                                class="mt-1"
                            />
                        </div>
                        <div>
                            <Label>Logo W (px)</Label>
                            <Input
                                v-model="form.offer_logo_width"
                                type="number"
                                class="mt-1"
                            />
                        </div>
                    </div>

                    <div class="grid grid-cols-1 md:grid-cols-2 gap-3">
                        <div>
                            <Label>Top Left Header Label</Label>
                            <Input
                                v-model="form.offer_confidential_label"
                                class="mt-1"
                            />
                        </div>
                        <div>
                            <Label>Salutation Line</Label>
                            <Input
                                v-model="form.offer_salutation"
                                class="mt-1"
                            />
                        </div>
                    </div>

                    <div>
                        <Label>Opening Paragraph 1</Label>
                        <textarea
                            v-model="form.offer_intro_p1"
                            rows="2"
                            class="mt-1 w-full rounded-md border border-slate-300 px-3 py-2 text-xs"
                        ></textarea>
                    </div>
                    <div>
                        <Label>Opening Paragraph 2</Label>
                        <textarea
                            v-model="form.offer_intro_p2"
                            rows="2"
                            class="mt-1 w-full rounded-md border border-slate-300 px-3 py-2 text-xs"
                        ></textarea>
                    </div>

                    <div class="border-t pt-3 space-y-2">
                        <div class="grid grid-cols-1 md:grid-cols-3 gap-2">
                            <div>
                                <Label>Clause (a) Bold Heading</Label>
                                <Input
                                    v-model="form.offer_clause_a_label"
                                    class="mt-1 font-bold"
                                />
                            </div>
                            <div class="md:col-span-2">
                                <Label>Clause (a) Main Text</Label>
                                <textarea
                                    v-model="form.offer_clause_a_body"
                                    rows="2"
                                    class="mt-1 w-full rounded-md border border-slate-300 px-3 py-1.5 text-xs"
                                ></textarea>
                            </div>
                        </div>
                        <div>
                            <Label
                                >Clause (a) Indented Paragraph 1 (Partial Months
                                Pro-Rata)</Label
                            >
                            <textarea
                                v-model="form.offer_clause_a_sub1"
                                rows="2"
                                class="mt-1 w-full rounded-md border border-slate-300 px-3 py-1.5 text-xs"
                            ></textarea>
                        </div>
                        <div>
                            <Label
                                >Clause (a) Indented Paragraph 2 ($25 Quarterly
                                Bonus)</Label
                            >
                            <textarea
                                v-model="form.offer_clause_a_sub2"
                                rows="2"
                                class="mt-1 w-full rounded-md border border-slate-300 px-3 py-1.5 text-xs"
                            ></textarea>
                        </div>
                        <div>
                            <Label>Clause (a) Indented Paragraph 3</Label>
                            <Input
                                v-model="form.offer_clause_a_sub3"
                                class="mt-1"
                            />
                        </div>
                    </div>

                    <div
                        class="grid grid-cols-1 md:grid-cols-3 gap-2 border-t pt-3"
                    >
                        <div>
                            <Label>Clause (b) Bold Heading</Label>
                            <Input
                                v-model="form.offer_clause_b_label"
                                class="mt-1 font-bold"
                            />
                        </div>
                        <div class="md:col-span-2">
                            <Label>Clause (b) Working Hours Text</Label>
                            <textarea
                                v-model="form.offer_clause_b_body"
                                rows="3"
                                class="mt-1 w-full rounded-md border border-slate-300 px-3 py-1.5 text-xs"
                            ></textarea>
                        </div>
                    </div>

                    <div class="grid grid-cols-1 md:grid-cols-3 gap-2">
                        <div>
                            <Label>Clause (c) Bold Heading</Label>
                            <Input
                                v-model="form.offer_clause_c_label"
                                class="mt-1 font-bold"
                            />
                        </div>
                        <div class="md:col-span-2">
                            <Label>Clause (c) Payment Process Text</Label>
                            <textarea
                                v-model="form.offer_clause_c_body"
                                rows="2"
                                class="mt-1 w-full rounded-md border border-slate-300 px-3 py-1.5 text-xs"
                            ></textarea>
                        </div>
                    </div>

                    <div class="grid grid-cols-1 md:grid-cols-3 gap-2">
                        <div>
                            <Label>Clause (d) Bold Heading</Label>
                            <Input
                                v-model="form.offer_clause_d_label"
                                class="mt-1 font-bold"
                            />
                        </div>
                        <div class="md:col-span-2">
                            <Label>Clause (d) Performance Reviews Text</Label>
                            <textarea
                                v-model="form.offer_clause_d_body"
                                rows="2"
                                class="mt-1 w-full rounded-md border border-slate-300 px-3 py-1.5 text-xs"
                            ></textarea>
                        </div>
                    </div>

                    <div class="border-t pt-3 space-y-2">
                        <div class="grid grid-cols-1 md:grid-cols-3 gap-2">
                            <div>
                                <Label>Clause (e) Bold Heading</Label>
                                <Input
                                    v-model="form.offer_clause_e_label"
                                    class="mt-1 font-bold"
                                />
                            </div>
                            <div class="md:col-span-2">
                                <Label>Clause (e) Intro Text</Label>
                                <textarea
                                    v-model="form.offer_clause_e_body"
                                    rows="2"
                                    class="mt-1 w-full rounded-md border border-slate-300 px-3 py-1.5 text-xs"
                                ></textarea>
                            </div>
                        </div>
                        <div class="grid grid-cols-1 md:grid-cols-2 gap-2">
                            <div>
                                <Label
                                    >Underlined Holiday Section Heading</Label
                                >
                                <Input
                                    v-model="form.offer_holidays_heading"
                                    class="mt-1 font-bold underline"
                                />
                            </div>
                            <div>
                                <Label>Page 1 Holiday Line(s)</Label>
                                <Input
                                    v-model="form.offer_holidays_page1"
                                    class="mt-1"
                                />
                            </div>
                        </div>
                        <div>
                            <Label
                                >Page 2 Paid Company Holidays (Format: Holiday
                                Name: Date)</Label
                            >
                            <textarea
                                v-model="form.offer_holidays_page2"
                                rows="5"
                                class="mt-1 w-full rounded-md border border-slate-300 px-3 py-1.5 text-xs font-mono"
                            ></textarea>
                        </div>
                        <div>
                            <Label>Additional Holiday PTO Line (Bold)</Label>
                            <Input
                                v-model="form.offer_holidays_extra_pto"
                                class="mt-1 font-semibold"
                            />
                        </div>
                        <div>
                            <Label
                                >6-Month Probation & Additional 5 PTO Days
                                Paragraph</Label
                            >
                            <textarea
                                v-model="form.offer_clause_e_probation"
                                rows="2"
                                class="mt-1 w-full rounded-md border border-slate-300 px-3 py-1.5 text-xs"
                            ></textarea>
                        </div>
                        <div>
                            <Label
                                >PTO & Emergency Sick Leave Notice
                                Paragraphs</Label
                            >
                            <textarea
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
                                >Clause (g) Indented Relocation Notice
                                Paragraph</Label
                            >
                            <textarea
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
                                <Label>Clause (j) Notice Period Line</Label
                                ><Input
                                    v-model="form.offer_clause_j_body"
                                    class="mt-1"
                                />
                            </div>
                        </div>
                        <div>
                            <Label
                                >Clause (j) Indented Termination Notice
                                Paragraph</Label
                            >
                            <textarea
                                v-model="form.offer_clause_j_sub1"
                                rows="2"
                                class="mt-1 w-full rounded-md border border-slate-300 px-3 py-1.5 text-xs"
                            ></textarea>
                        </div>
                        <div>
                            <Label
                                >Clause (j) Indented Bonus Forfeiture
                                Paragraph</Label
                            >
                            <textarea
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
                            Email Settings (CC / BCC Supported)
                        </p>
                        <div class="grid grid-cols-1 md:grid-cols-2 gap-3">
                            <div>
                                <Label
                                    >Default CC Recipients
                                    (Comma-separated)</Label
                                >
                                <Input
                                    v-model="form.offer_default_cc"
                                    placeholder="hr@noorstaffing.com, bdops@noorstaffing.com"
                                    class="mt-1"
                                />
                            </div>
                            <div>
                                <Label
                                    >Default BCC Recipients
                                    (Comma-separated)</Label
                                >
                                <Input
                                    v-model="form.offer_default_bcc"
                                    placeholder="legal@noorstaffing.com"
                                    class="mt-1"
                                />
                            </div>
                        </div>
                        <div>
                            <Label>1. Initial E-Sign Request Subject</Label>
                            <Input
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
                                Placeholders:
                                &#123;&#123;candidate_name&#125;&#125;,
                                &#123;&#123;position&#125;&#125;,
                                &#123;&#123;start_date&#125;&#125;,
                                &#123;&#123;offer_number&#125;&#125;,
                                &#123;&#123;monthly_rate&#125;&#125;,
                                &#123;&#123;sign_url&#125;&#125;,
                                &#123;&#123;company_name&#125;&#125;
                            </p>
                        </div>
                        <div>
                            <Label>2. Signed Copy Confirmation Subject</Label>
                            <Input
                                v-model="form.offer_signed_email_subject"
                                class="mt-1"
                            />
                        </div>
                        <div>
                            <Label>2. Signed Copy Confirmation Body</Label>
                            <textarea
                                v-model="form.offer_signed_email_body"
                                rows="3"
                                class="mt-1 w-full rounded-md border border-slate-300 px-3 py-1.5 text-xs font-mono"
                            ></textarea>
                        </div>
                    </div>
                </CardContent>
            </Card>
        </form>

        <!-- Exact Serif 4-Page A4 Live Preview -->
        <div
            class="xl:col-span-5 rounded-xl border border-slate-300 bg-slate-200/80 p-4 space-y-3"
        >
            <div
                class="flex flex-wrap items-center justify-between gap-2 text-xs"
            >
                <Badge class="bg-slate-900 text-white"
                    >Exact Serif Live Preview — Page {{ previewPage }} of
                    4</Badge
                >
                <div class="flex gap-1">
                    <button
                        v-for="p in [1, 2, 3, 4] as const"
                        :key="p"
                        type="button"
                        class="px-2.5 py-1 rounded border font-semibold"
                        :class="
                            previewPage === p
                                ? 'bg-sky-600 text-white border-sky-600'
                                : 'bg-white text-slate-700'
                        "
                        @click="previewPage = p"
                    >
                        Page {{ p }}
                    </button>
                </div>
            </div>

            <div
                class="bg-white shadow-md rounded border border-slate-300 px-8 py-7 text-[11.5px] leading-[1.45] text-black space-y-3 min-h-[760px] flex flex-col justify-between"
                :style="serifPaperStyle"
            >
                <div class="space-y-2.5">
                    <div :class="logoAlignClass" class="pb-1">
                        <img
                            v-if="
                                settings.logo_url &&
                                form.offer_show_logo === '1'
                            "
                            :src="settings.logo_url"
                            alt="Logo"
                            :style="{
                                maxHeight: `${form.offer_logo_height}px`,
                                maxWidth: `${form.offer_logo_width}px`,
                            }"
                            class="inline-block object-contain"
                        />
                        <div
                            v-else
                            class="inline-block px-5 py-1.5 rounded text-white font-sans text-center"
                            :style="{
                                backgroundColor: form.offer_heading_color,
                            }"
                        >
                            <div
                                class="text-lg font-extrabold tracking-wider leading-none"
                            >
                                NOOR
                            </div>
                            <div
                                class="text-[8px] font-bold tracking-widest mt-0.5"
                            >
                                STAFFING GROUP
                            </div>
                        </div>
                    </div>

                    <!-- PAGE 1 -->
                    <template v-if="previewPage === 1">
                        <div class="flex justify-between font-bold">
                            <span>{{ form.offer_confidential_label }}</span>
                            <span class="pr-8">11/05/2025</span>
                        </div>
                        <div class="leading-snug pb-1">
                            <p class="font-bold">Aiatul Al-Amin Ador</p>
                            <p>60 Agasadek Road, Bangshal, Dhaka 1100</p>
                            <p>aiatulador75@gmail.com</p>
                            <p>+88 01799589913</p>
                        </div>
                        <p>Dear <strong>Aiatul Al-Amin Ador</strong>,</p>
                        <p>{{ interpolate(form.offer_intro_p1) }}</p>
                        <p>{{ interpolate(form.offer_intro_p2) }}</p>
                        <p>
                            <strong>{{ form.offer_clause_a_label }}</strong>
                            {{ interpolate(form.offer_clause_a_body) }}
                        </p>
                        <p class="pl-5">
                            {{ interpolate(form.offer_clause_a_sub1) }}
                        </p>
                        <p class="pl-5">
                            {{ interpolate(form.offer_clause_a_sub2) }}
                        </p>
                        <p class="pl-5">
                            {{ interpolate(form.offer_clause_a_sub3) }}
                        </p>
                        <p>
                            <strong>{{ form.offer_clause_b_label }}</strong>
                            {{ interpolate(form.offer_clause_b_body) }}
                        </p>
                        <p>
                            <strong>{{ form.offer_clause_c_label }}</strong>
                            {{ interpolate(form.offer_clause_c_body) }}
                        </p>
                        <p>
                            <strong>{{ form.offer_clause_d_label }}</strong>
                            {{ interpolate(form.offer_clause_d_body) }}
                        </p>
                        <p>
                            <strong>{{ form.offer_clause_e_label }}</strong>
                            {{ interpolate(form.offer_clause_e_body) }}
                        </p>
                        <p class="pl-5 font-bold underline pt-1">
                            {{ form.offer_holidays_heading }}
                        </p>
                        <p class="pl-5">
                            <strong>New Year's Day:</strong> January 1, 2025
                        </p>
                    </template>

                    <!-- PAGE 2 -->
                    <template v-if="previewPage === 2">
                        <div class="pl-5 space-y-0.5">
                            <p
                                v-for="(line, idx) in form.offer_holidays_page2
                                    .split('\n')
                                    .filter(Boolean)"
                                :key="idx"
                            >
                                <template v-if="line.includes(':')">
                                    <strong>{{ line.split(":")[0] }}:</strong
                                    >{{ line.slice(line.indexOf(":") + 1) }}
                                </template>
                                <template v-else>{{ line }}</template>
                            </p>
                            <p class="font-bold">
                                {{ form.offer_holidays_extra_pto }}
                            </p>
                        </div>
                        <p class="pl-5 pt-1">
                            {{ interpolate(form.offer_clause_e_probation) }}
                        </p>
                        <p
                            v-for="(nLine, i) in form.offer_clause_e_notice
                                .split('\n')
                                .filter(Boolean)"
                            :key="i"
                            class="pl-5"
                        >
                            {{ nLine }}
                        </p>
                        <p>
                            <strong>{{ form.offer_clause_f_label }}</strong>
                            {{ interpolate(form.offer_clause_f_body) }}
                        </p>
                        <p>
                            <strong>{{ form.offer_clause_g_label }}</strong>
                            {{ interpolate(form.offer_clause_g_body) }}
                        </p>
                        <p class="pl-5">
                            {{ interpolate(form.offer_clause_g_sub1) }}
                        </p>
                        <p>
                            <strong>{{ form.offer_clause_h_label }}</strong>
                            {{ interpolate(form.offer_clause_h_body) }}
                        </p>
                    </template>

                    <!-- PAGE 3 -->
                    <template v-if="previewPage === 3">
                        <p>
                            <strong>{{ form.offer_clause_i_label }}</strong>
                            {{ interpolate(form.offer_clause_i_body) }}
                        </p>
                        <p>
                            <strong>{{ form.offer_clause_j_label }}</strong>
                            {{ interpolate(form.offer_clause_j_body) }}
                        </p>
                        <p class="pl-5">
                            {{ interpolate(form.offer_clause_j_sub1) }}
                        </p>
                        <p class="pl-5">
                            {{ interpolate(form.offer_clause_j_sub2) }}
                        </p>
                        <p class="pt-1">
                            {{ interpolate(form.offer_closing_legal) }}
                        </p>
                        <p>{{ interpolate(form.offer_closing_welcome) }}</p>
                        <p class="pt-1">{{ form.offer_signer_closing }}</p>
                        <p class="pt-1">
                            {{ form.offer_signer_name }}
                            <em>{{ form.offer_signer_title }}</em>
                        </p>
                        <p class="pt-2">
                            Accepted by: <strong>Aiatul Al-Amin Ador</strong>
                        </p>
                        <div class="grid grid-cols-12 gap-3 pt-4">
                            <div class="col-span-5">
                                <div
                                    class="border-b border-black h-8 flex items-end italic text-blue-700 text-lg"
                                >
                                    Aiatul Ador
                                </div>
                                <p class="pt-0.5">Signature</p>
                            </div>
                            <div class="col-span-4">
                                <div
                                    class="border-b border-black h-8 flex items-end font-mono text-[10px]"
                                >
                                    Aiatul Al-amin Ador
                                </div>
                                <p class="pt-0.5">Print Name</p>
                            </div>
                            <div class="col-span-3">
                                <div
                                    class="border-b border-black h-8 flex items-end font-mono text-[10px]"
                                >
                                    Nov-05-2025
                                </div>
                                <p class="pt-0.5">Date</p>
                            </div>
                        </div>
                    </template>

                    <!-- PAGE 4 -->
                    <template v-if="previewPage === 4">
                        <p class="font-bold text-xs">
                            {{ form.offer_it_title }}
                        </p>
                        <p>{{ form.offer_it_intro }}</p>
                        <p class="font-bold">
                            {{ form.offer_it_criteria_intro }}
                        </p>
                        <ul class="list-disc pl-7 space-y-0.5">
                            <li
                                v-for="(
                                    line, idx
                                ) in form.offer_it_criteria_list
                                    .split('\n')
                                    .filter(Boolean)"
                                :key="idx"
                            >
                                {{ line }}
                            </li>
                        </ul>
                        <p class="font-bold pt-1">
                            {{ form.offer_it_standards_intro }}
                        </p>
                        <ul class="list-disc pl-7 space-y-0.5">
                            <li
                                v-for="(
                                    line, idx
                                ) in form.offer_it_standards_list
                                    .split('\n')
                                    .filter(Boolean)"
                                :key="idx"
                            >
                                {{ line }}
                            </li>
                        </ul>
                        <p class="pt-1">{{ form.offer_it_ack_closing }}</p>
                        <p class="pt-2">
                            Acknowledged by:
                            <strong>Aiatul Al-Amin Ador</strong>
                        </p>
                        <div class="grid grid-cols-12 gap-3 pt-4">
                            <div class="col-span-5">
                                <div
                                    class="border-b border-black h-8 flex items-end italic text-blue-700 text-lg"
                                >
                                    Aiatul Ador
                                </div>
                                <p class="pt-0.5">Signature</p>
                            </div>
                            <div class="col-span-4">
                                <div
                                    class="border-b border-black h-8 flex items-end font-mono text-[10px]"
                                >
                                    Aiatul Al-amin Ador
                                </div>
                                <p class="pt-0.5">Print Name</p>
                            </div>
                            <div class="col-span-3">
                                <div
                                    class="border-b border-black h-8 flex items-end font-mono text-[10px]"
                                >
                                    Nov-05-2025
                                </div>
                                <p class="pt-0.5">Date</p>
                            </div>
                        </div>
                    </template>
                </div>

                <div class="text-center text-[10px] pt-4">
                    {{ previewPage }}
                </div>
            </div>
        </div>
    </div>
</template>
