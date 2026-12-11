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
    offer_heading_color: props.settings.offer_heading_color ?? "#7d1c2f",
    offer_logo_height: props.settings.offer_logo_height ?? "48",
    offer_logo_width: props.settings.offer_logo_width ?? "170",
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
    offer_clause_a:
        props.settings.offer_clause_a ??
        "(a) Monthly Rate: Your monthly rate will be {{monthly_rate}}, less all necessary taxes and exchange rates to your local currency, based on a 40-hour work week. No overtime will be paid unless you have received special approval in advance.\nFor partial months (e.g., if your employment starts in the middle of the month), your first months' salary will be pro-rated according to the number of days you worked in that month.\nYou will also be entitled for a performance bonus of $25 every three months subject to the standards are met.\nThis monthly rate will be covered by the Company for services rendered.",
    offer_clause_b:
        props.settings.offer_clause_b ??
        "(b) Working Hours: Monday through Friday, 9:00 am to 5:30 pm US Eastern Time (may be modified by your Project Lead as needed). Contractors are expected to be online and accessible for the entirety of their work shift, aside from the allotted 30-minute lunch break. Your hours will be tracked electronically in uAttend.",
    offer_clause_c:
        props.settings.offer_clause_c ??
        "(c) Payment Process: Monthly payment will be made via electronic transfer. Instructions for setting up the payment process will be provided on your first day of employment.",
    offer_clause_d:
        props.settings.offer_clause_d ??
        "(d) Performance Reviews: This position will have annual performance reviews. Your monthly rate will be evaluated at that time, based on the results of your performance review.",
    offer_clause_e_intro:
        props.settings.offer_clause_e_intro ??
        "(e) Paid Leave: All NSG Corporate Holidays, as announced by the HR Department, will be paid days off (10 days per year).",
    offer_holidays_heading:
        props.settings.offer_holidays_heading ?? "2026 Paid Company Holidays",
    offer_holidays_list:
        props.settings.offer_holidays_list ??
        "New Year's Day: January 1, 2026\nMartin Luther King, Jr. Day: January 19, 2026\nPresidents Day: February 16, 2026\nMemorial Day: May 25, 2026\nJuneteenth: June 19, 2026\nIndependence Day: July 3, 2026\nLabor Day: September 7, 2026\nThanksgiving: November 26, 2026\nDay after Thanksgiving: November 27, 2026\nChristmas: December 25, 2026\n3 Additional Holiday PTO days that will be announced via BD Operations Team.",
    offer_clause_e_outro:
        props.settings.offer_clause_e_outro ??
        "There is a 6 month probationary period. You will receive a salary review after the probation period ends along with additional 5 days of paid time off (PTO) to be used as sick or vacation leave.\nPaid time off must be approved by your Project Lead and the Bangladesh Team Lead, in writing, at least two weeks in advance. Emergency sick leave must be requested in writing to your Project Lead and the BD Team Lead at least two hours prior to the start of your shift.\nUnused PTO does not carry over from year to year.",
    offer_clause_f:
        props.settings.offer_clause_f ??
        "(f) Unpaid Leave: All other leave will be unpaid and must be requested in writing to your Manager and the BD Team Lead at least two weeks in advance. Emergency sick leave will be unpaid and must be requested in writing to your Manager and the BD Team Lead as soon as possible, but at least two hours prior to the start of your shift.",
    offer_clause_g:
        props.settings.offer_clause_g ??
        "(g) Work Environment: The Contractor must establish an approved and appropriate work environment within their home and have the resources to do their job effectively. This location should be a dedicated workstation and free from noise or distraction. Employees are responsible for maintaining a stable and reliable Internet connection that allows them to work virtually.\nIf you will be working from a location other than your approved workstation, your Manager and the BD Team Lead must be informed in writing at least two weeks in advance.",
    offer_clause_h:
        props.settings.offer_clause_h ??
        "(h) Outside Employment: An employee is required to obtain written supervisor approval before engaging in any outside employment or business relationship that interferes with the working hours of the project. Employees must disclose any second job and its working hours. The second job hours cannot overlap with our company work hours. Failure to disclose additional employment is grounds for termination. Any Updates to second job schedules must be reported promptly.",
    offer_clause_i:
        props.settings.offer_clause_i ??
        "(i) Festival Bonus: Contractors will be eligible for two festival bonuses per year. Each festival bonus will equate to 50% of your monthly salary (total of 1 month salary for the year).",
    offer_clause_j:
        props.settings.offer_clause_j ??
        "(j) Resignation & Termination: There is a 30 day notice period for resignation.\nThe company will provide a 30 day notice for terminations due to role elimination or budgeting reasons. The company will not provide advance notice if there is cause for immediate termination such as poor work performance.\nA Contractor who is either terminated or leaves the Company of their own volition will not collect any additional compensation packages and/or bonus or incentive payments.",
    offer_closing_legal:
        props.settings.offer_closing_legal ??
        "By signing, you acknowledge that this Offer Letter represents the contracted agreement between you and the Company. While contracted by the Company, it is understood that you agree to devote your best efforts to furthering the business and affairs of the Company and any affiliates to the exclusion of any other person or entity and you agree not to accept other employment or affiliation with any other entity without the express prior written consent of the Company.",
    offer_closing_welcome:
        props.settings.offer_closing_welcome ??
        "Noor Staffing Group looks forward to working together.",
    offer_signer_closing: props.settings.offer_signer_closing ?? "Sincerely,",
    offer_signer_name:
        props.settings.offer_signer_name ??
        "David L. Giampietro, General Counsel",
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
    offer_email_subject:
        props.settings.offer_email_subject ??
        "Offer Letter ({{offer_number}}) - {{position}} | {{company_name}}",
    offer_email_body:
        props.settings.offer_email_body ??
        "Dear {{candidate_name}},\n\nPlease find attached your formal Offer Letter ({{offer_number}}) for the position of {{position}} starting {{start_date}}.\n\nPlease review, sign, and return a signed copy at your earliest convenience.\n\nWelcome to {{company_name}}!",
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
                            >Offer Letter & Remote IT Policy Designer (4
                            Pages)</CardTitle
                        >
                        <CardDescription>
                            Every single line is editable. Document Ref Prefix:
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
                        class="rounded border bg-amber-50/70 p-2.5 text-[11px] font-mono text-amber-950"
                    >
                        Available Placeholders:
                        &#123;&#123;candidate_name&#125;&#125;,
                        &#123;&#123;position&#125;&#125;,
                        &#123;&#123;start_date&#125;&#125;,
                        &#123;&#123;reporting_to&#125;&#125;,
                        &#123;&#123;monthly_rate&#125;&#125;,
                        &#123;&#123;offer_number&#125;&#125;,
                        &#123;&#123;company_name&#125;&#125;
                    </div>

                    <div
                        class="grid grid-cols-1 md:grid-cols-4 gap-3 items-end"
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
                            <Label>Heading Color</Label>
                            <div class="mt-1 flex items-center gap-1.5">
                                <input
                                    v-model="form.offer_heading_color"
                                    type="color"
                                    class="h-8 w-12 rounded border"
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
                            <Label>Confidential Header Label</Label>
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
                        <Label>Opening Paragraph 1 (Role & Agreement)</Label>
                        <textarea
                            v-model="form.offer_intro_p1"
                            rows="2"
                            class="mt-1 w-full rounded-md border border-slate-300 px-3 py-2 text-xs"
                        ></textarea>
                    </div>
                    <div>
                        <Label
                            >Opening Paragraph 2 (Start Date & Reporting
                            Leads)</Label
                        >
                        <textarea
                            v-model="form.offer_intro_p2"
                            rows="2"
                            class="mt-1 w-full rounded-md border border-slate-300 px-3 py-2 text-xs"
                        ></textarea>
                    </div>

                    <div>
                        <Label
                            >Clause (a) Monthly Rate, Pro-Rata & Quarterly
                            Bonus</Label
                        >
                        <textarea
                            v-model="form.offer_clause_a"
                            rows="4"
                            class="mt-1 w-full rounded-md border border-slate-300 px-3 py-2 text-xs"
                        ></textarea>
                    </div>
                    <div>
                        <Label
                            >Clause (b) Working Hours & Electronic
                            Tracking</Label
                        >
                        <textarea
                            v-model="form.offer_clause_b"
                            rows="3"
                            class="mt-1 w-full rounded-md border border-slate-300 px-3 py-2 text-xs"
                        ></textarea>
                    </div>
                    <div>
                        <Label>Clause (c) Payment Process</Label>
                        <textarea
                            v-model="form.offer_clause_c"
                            rows="2"
                            class="mt-1 w-full rounded-md border border-slate-300 px-3 py-2 text-xs"
                        ></textarea>
                    </div>
                    <div>
                        <Label>Clause (d) Performance Reviews</Label>
                        <textarea
                            v-model="form.offer_clause_d"
                            rows="2"
                            class="mt-1 w-full rounded-md border border-slate-300 px-3 py-2 text-xs"
                        ></textarea>
                    </div>

                    <div class="border-t pt-3 space-y-3">
                        <p
                            class="font-bold uppercase tracking-wider text-[11px] text-slate-600"
                        >
                            Clause (e) Paid Leave & Company Holiday Schedule
                        </p>
                        <div>
                            <Label>Clause (e) Intro</Label>
                            <textarea
                                v-model="form.offer_clause_e_intro"
                                rows="2"
                                class="mt-1 w-full rounded-md border border-slate-300 px-3 py-2 text-xs"
                            ></textarea>
                        </div>
                        <div>
                            <Label>Holidays Section Heading</Label>
                            <Input
                                v-model="form.offer_holidays_heading"
                                class="mt-1"
                            />
                        </div>
                        <div>
                            <Label>Paid Company Holidays (One per line)</Label>
                            <textarea
                                v-model="form.offer_holidays_list"
                                rows="6"
                                class="mt-1 w-full rounded-md border border-slate-300 px-3 py-2 text-xs font-mono"
                            ></textarea>
                        </div>
                        <div>
                            <Label
                                >Clause (e) Probation, Additional 5 PTO Days &
                                Leave Notice Rules</Label
                            >
                            <textarea
                                v-model="form.offer_clause_e_outro"
                                rows="4"
                                class="mt-1 w-full rounded-md border border-slate-300 px-3 py-2 text-xs"
                            ></textarea>
                        </div>
                    </div>

                    <div>
                        <Label>Clause (f) Unpaid Leave</Label>
                        <textarea
                            v-model="form.offer_clause_f"
                            rows="3"
                            class="mt-1 w-full rounded-md border border-slate-300 px-3 py-2 text-xs"
                        ></textarea>
                    </div>
                    <div>
                        <Label>Clause (g) Work Environment</Label>
                        <textarea
                            v-model="form.offer_clause_g"
                            rows="4"
                            class="mt-1 w-full rounded-md border border-slate-300 px-3 py-2 text-xs"
                        ></textarea>
                    </div>
                    <div>
                        <Label>Clause (h) Outside Employment</Label>
                        <textarea
                            v-model="form.offer_clause_h"
                            rows="3"
                            class="mt-1 w-full rounded-md border border-slate-300 px-3 py-2 text-xs"
                        ></textarea>
                    </div>
                    <div>
                        <Label>Clause (i) Festival Bonus</Label>
                        <textarea
                            v-model="form.offer_clause_i"
                            rows="2"
                            class="mt-1 w-full rounded-md border border-slate-300 px-3 py-2 text-xs"
                        ></textarea>
                    </div>
                    <div>
                        <Label>Clause (j) Resignation & Termination</Label>
                        <textarea
                            v-model="form.offer_clause_j"
                            rows="4"
                            class="mt-1 w-full rounded-md border border-slate-300 px-3 py-2 text-xs"
                        ></textarea>
                    </div>

                    <div class="border-t pt-3 space-y-3">
                        <p
                            class="font-bold uppercase tracking-wider text-[11px] text-slate-600"
                        >
                            Page 3 Closing & Signatory Block
                        </p>
                        <div>
                            <Label>Legal Acknowledgment Paragraph</Label>
                            <textarea
                                v-model="form.offer_closing_legal"
                                rows="3"
                                class="mt-1 w-full rounded-md border border-slate-300 px-3 py-2 text-xs"
                            ></textarea>
                        </div>
                        <div class="grid grid-cols-1 md:grid-cols-3 gap-3">
                            <div>
                                <Label>Welcome Closing Line</Label>
                                <Input
                                    v-model="form.offer_closing_welcome"
                                    class="mt-1"
                                />
                            </div>
                            <div>
                                <Label>Salutation</Label>
                                <Input
                                    v-model="form.offer_signer_closing"
                                    class="mt-1"
                                />
                            </div>
                            <div>
                                <Label>Authorized Signer Name & Title</Label>
                                <Input
                                    v-model="form.offer_signer_name"
                                    class="mt-1"
                                />
                            </div>
                        </div>
                    </div>

                    <div class="border-t pt-3 space-y-3">
                        <p
                            class="font-bold uppercase tracking-wider text-[11px] text-slate-600"
                        >
                            Page 4: Information Technology Requirements for
                            Remote Employees
                        </p>
                        <div>
                            <Label>Page 4 Section Title</Label>
                            <Input v-model="form.offer_it_title" class="mt-1" />
                        </div>
                        <div>
                            <Label>IT Policy Intro Paragraph</Label>
                            <textarea
                                v-model="form.offer_it_intro"
                                rows="2"
                                class="mt-1 w-full rounded-md border border-slate-300 px-3 py-2 text-xs"
                            ></textarea>
                        </div>
                        <div>
                            <Label>Four Criteria Heading Line</Label>
                            <Input
                                v-model="form.offer_it_criteria_intro"
                                class="mt-1"
                            />
                        </div>
                        <div>
                            <Label
                                >Must-Have Criteria Bullet Points (One per
                                line)</Label
                            >
                            <textarea
                                v-model="form.offer_it_criteria_list"
                                rows="4"
                                class="mt-1 w-full rounded-md border border-slate-300 px-3 py-2 text-xs"
                            ></textarea>
                        </div>
                        <div>
                            <Label>IT Standards Heading Line</Label>
                            <Input
                                v-model="form.offer_it_standards_intro"
                                class="mt-1"
                            />
                        </div>
                        <div>
                            <Label
                                >Remote Working IT Standards Bullet Points (One
                                per line)</Label
                            >
                            <textarea
                                v-model="form.offer_it_standards_list"
                                rows="6"
                                class="mt-1 w-full rounded-md border border-slate-300 px-3 py-2 text-xs"
                            ></textarea>
                        </div>
                        <div>
                            <Label
                                >IT Policy Signature Acknowledgment
                                Paragraph</Label
                            >
                            <textarea
                                v-model="form.offer_it_ack_closing"
                                rows="2"
                                class="mt-1 w-full rounded-md border border-slate-300 px-3 py-2 text-xs"
                            ></textarea>
                        </div>
                    </div>

                    <div class="border-t pt-3 space-y-3">
                        <p
                            class="font-bold uppercase tracking-wider text-[11px] text-slate-600"
                        >
                            Offer Letter Email Delivery Template
                        </p>
                        <div>
                            <Label>Email Subject</Label>
                            <Input
                                v-model="form.offer_email_subject"
                                class="mt-1"
                            />
                        </div>
                        <div>
                            <Label>Email Body</Label>
                            <textarea
                                v-model="form.offer_email_body"
                                rows="3"
                                class="mt-1 w-full rounded-md border border-slate-300 px-3 py-2 text-xs font-mono"
                            ></textarea>
                        </div>
                    </div>
                </CardContent>
            </Card>
        </form>

        <!-- 4-Page A4 Live Preview -->
        <div
            class="xl:col-span-5 rounded-xl border border-slate-300 bg-slate-200/70 p-4 space-y-3"
        >
            <div
                class="flex flex-wrap items-center justify-between gap-2 text-xs"
            >
                <Badge class="bg-slate-900 text-white"
                    >A4 Live Preview - Page {{ previewPage }} of 4</Badge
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
                        P{{ p }}
                    </button>
                </div>
            </div>

            <div
                class="bg-white shadow-md rounded border border-slate-300 p-6 text-[10.5px] leading-relaxed text-slate-900 space-y-3 min-h-[680px]"
            >
                <div class="flex justify-between items-start">
                    <div>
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
                            class="object-contain"
                        />
                        <p
                            v-else
                            class="font-bold text-sm"
                            :style="{ color: form.offer_heading_color }"
                        >
                            {{
                                (
                                    settings.site_title || "NOOR STAFFING GROUP"
                                ).toUpperCase()
                            }}
                        </p>
                    </div>
                    <span v-if="previewPage === 1" class="text-[10px]"
                        >11/05/2025</span
                    >
                </div>

                <!-- PAGE 1 PREVIEW -->
                <template v-if="previewPage === 1">
                    <p class="font-bold">{{ form.offer_confidential_label }}</p>
                    <div class="text-[10px]">
                        <p class="font-bold">Aiatul Al-Amin Ador</p>
                        <p>60 Agasadek Road, Bangshal, Dhaka 1100</p>
                        <p>aiatulador75@gmail.com</p>
                        <p>+88 01799589913</p>
                    </div>
                    <p>{{ interpolate(form.offer_salutation) }}</p>
                    <p>{{ interpolate(form.offer_intro_p1) }}</p>
                    <p>{{ interpolate(form.offer_intro_p2) }}</p>
                    <p class="whitespace-pre-line">
                        {{ interpolate(form.offer_clause_a) }}
                    </p>
                    <p class="whitespace-pre-line">
                        {{ interpolate(form.offer_clause_b) }}
                    </p>
                    <p class="whitespace-pre-line">
                        {{ interpolate(form.offer_clause_c) }}
                    </p>
                    <p class="whitespace-pre-line">
                        {{ interpolate(form.offer_clause_d) }}
                    </p>
                    <p class="whitespace-pre-line">
                        {{ interpolate(form.offer_clause_e_intro) }}
                    </p>
                    <p class="font-bold">{{ form.offer_holidays_heading }}</p>
                </template>

                <!-- PAGE 2 PREVIEW -->
                <template v-if="previewPage === 2">
                    <ul class="list-disc pl-4 space-y-0.5 text-[10px]">
                        <li
                            v-for="(line, idx) in form.offer_holidays_list
                                .split('\n')
                                .filter(Boolean)"
                            :key="idx"
                        >
                            {{ line }}
                        </li>
                    </ul>
                    <p class="whitespace-pre-line">
                        {{ interpolate(form.offer_clause_e_outro) }}
                    </p>
                    <p class="whitespace-pre-line">
                        {{ interpolate(form.offer_clause_f) }}
                    </p>
                    <p class="whitespace-pre-line">
                        {{ interpolate(form.offer_clause_g) }}
                    </p>
                    <p class="whitespace-pre-line">
                        {{ interpolate(form.offer_clause_h) }}
                    </p>
                </template>

                <!-- PAGE 3 PREVIEW -->
                <template v-if="previewPage === 3">
                    <p class="whitespace-pre-line">
                        {{ interpolate(form.offer_clause_i) }}
                    </p>
                    <p class="whitespace-pre-line">
                        {{ interpolate(form.offer_clause_j) }}
                    </p>
                    <p class="whitespace-pre-line pt-1">
                        {{ interpolate(form.offer_closing_legal) }}
                    </p>
                    <p>{{ interpolate(form.offer_closing_welcome) }}</p>
                    <p class="pt-2">
                        {{ form.offer_signer_closing }}<br /><br /><strong>{{
                            form.offer_signer_name
                        }}</strong>
                    </p>
                    <p class="pt-3 font-bold">
                        Accepted by: Aiatul Al-Amin Ador
                    </p>
                    <div class="grid grid-cols-3 gap-4 pt-6 text-[9.5px]">
                        <div>
                            <div class="border-b border-slate-800 h-6"></div>
                            Signature
                        </div>
                        <div>
                            <div class="border-b border-slate-800 h-6 pt-2">
                                Aiatul Al-Amin Ador
                            </div>
                            Print Name
                        </div>
                        <div>
                            <div class="border-b border-slate-800 h-6 pt-2">
                                Nov-05-2025
                            </div>
                            Date
                        </div>
                    </div>
                </template>

                <!-- PAGE 4 PREVIEW -->
                <template v-if="previewPage === 4">
                    <p
                        class="font-bold text-xs"
                        :style="{ color: form.offer_heading_color }"
                    >
                        {{ form.offer_it_title }}
                    </p>
                    <p>{{ form.offer_it_intro }}</p>
                    <p class="font-bold">{{ form.offer_it_criteria_intro }}</p>
                    <ul class="list-disc pl-4 space-y-0.5 text-[10px]">
                        <li
                            v-for="(line, idx) in form.offer_it_criteria_list
                                .split('\n')
                                .filter(Boolean)"
                            :key="idx"
                        >
                            {{ line }}
                        </li>
                    </ul>
                    <p class="font-bold">{{ form.offer_it_standards_intro }}</p>
                    <ul class="list-disc pl-4 space-y-0.5 text-[10px]">
                        <li
                            v-for="(line, idx) in form.offer_it_standards_list
                                .split('\n')
                                .filter(Boolean)"
                            :key="idx"
                        >
                            {{ line }}
                        </li>
                    </ul>
                    <p>{{ form.offer_it_ack_closing }}</p>
                    <p class="pt-2 font-bold">
                        Acknowledged by: Aiatul Al-Amin Ador
                    </p>
                    <div class="grid grid-cols-3 gap-4 pt-6 text-[9.5px]">
                        <div>
                            <div class="border-b border-slate-800 h-6"></div>
                            Signature
                        </div>
                        <div>
                            <div class="border-b border-slate-800 h-6 pt-2">
                                Aiatul Al-Amin Ador
                            </div>
                            Print Name
                        </div>
                        <div>
                            <div class="border-b border-slate-800 h-6 pt-2">
                                Nov-05-2025
                            </div>
                            Date
                        </div>
                    </div>
                </template>
            </div>
        </div>
    </div>
</template>
