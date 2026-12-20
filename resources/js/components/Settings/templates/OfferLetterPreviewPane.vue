<script setup lang="ts">
import { computed, ref } from "vue";
import { Badge } from "@/components/ui/badge";

const props = defineProps<{
    settings: Record<string, string>;
    form: Record<string, string>;
}>();

const previewPage = ref<1 | 2 | 3 | 4>(1);

const orgPrefix = computed(() =>
    (props.settings.org_prefix || "NSG").toUpperCase(),
);
const sampleRef = computed(
    () => `${orgPrefix.value}-OFR-${new Date().getFullYear()}-0001`,
);

const interpolate = (text: string): string =>
    (text || "")
        .replace(/\{\{candidate_name\}\}/g, "{{EMP_NAME}}")
        .replace(/\{\{position\}\}/g, "{{EMP_POSITION}}")
        .replace(/\{\{start_date\}\}/g, "{{START_DATE_TIME}}")
        .replace(/\{\{reporting_to\}\}/g, "{{REPORTING_LEADS}}")
        .replace(/\{\{monthly_rate\}\}/g, "{{MONTHLY_RATE}}")
        .replace(/\{\{offer_number\}\}/g, sampleRef.value)
        .replace(
            /\{\{company_name\}\}/g,
            props.settings.site_title || "{{COMPANY_NAME}}",
        );

const logoAlignClass = computed(() => {
    if (props.form.offer_logo_alignment === "left") return "text-left";
    if (props.form.offer_logo_alignment === "right") return "text-right";
    return "text-center";
});

const fontStack = (key?: string): string => {
    if (key === "sans") return "Arial, Helvetica, sans-serif";
    if (key === "mono") return "Courier New, Courier, monospace";
    return "Times New Roman, Times, Georgia, serif";
};

const bodyStyle = computed(() => ({
    fontFamily: fontStack(props.form.offer_body_font_family),
    fontSize: `${Number(props.form.offer_body_font_size || 10.5) * 1.1}px`,
}));

const headingStyle = computed(() => ({
    fontFamily: fontStack(props.form.offer_heading_font_family),
    fontSize: `${Number(props.form.offer_heading_font_size || 11.5) * 1.1}px`,
}));

const listStyle = computed(() => ({
    fontFamily: fontStack(props.form.offer_list_font_family),
    fontSize: `${Number(props.form.offer_list_font_size || 10.5) * 1.1}px`,
}));

const signatureStyle = computed(() => ({
    fontFamily: fontStack(props.form.offer_signature_font_family),
    fontSize: `${Number(props.form.offer_signature_font_size || 10.5) * 1.1}px`,
}));
</script>

<template>
    <div
        class="xl:col-span-5 rounded-xl border border-slate-300 bg-slate-200/80 p-4 space-y-3"
    >
        <div class="flex flex-wrap items-center justify-between gap-2 text-xs">
            <Badge class="bg-slate-900 text-white"
                >Live 4-Page Preview — Page {{ previewPage }} of 4</Badge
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
            class="bg-white shadow-md rounded border border-slate-300 px-10 py-8 leading-[1.45] text-black space-y-3 min-h-[760px] flex flex-col justify-between"
            :style="bodyStyle"
        >
            <div class="space-y-2.5">
                <div :class="logoAlignClass" class="pb-1">
                    <img
                        v-if="form.offer_show_logo === '1' && ((form.offer_logo_mode === 'custom_upload' && (settings.offer_logo_url || settings.logo_url)) || (form.offer_logo_mode === 'branding_logo' && settings.logo_url))"
                        :src="form.offer_logo_mode === 'branding_logo' ? settings.logo_url : (settings.offer_logo_url || settings.logo_url)"
                        alt="Logo"
                        :style="{
                            maxHeight: `${form.offer_logo_height}px`,
                            maxWidth: `${form.offer_logo_width}px`,
                        }"
                        class="inline-block object-contain"
                    />
                    <div
                        v-else-if="form.offer_show_logo === '1'"
                        class="inline-block px-5 py-1.5 rounded text-white font-sans text-center"
                        :style="{ backgroundColor: form.offer_heading_color }"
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
                        <span>&#123;&#123;OFFER_DATE&#125;&#125;</span>
                    </div>
                    <div class="leading-snug pb-1 font-mono text-[10.5px]">
                        <p class="font-bold">
                            &#123;&#123;EMP_NAME&#125;&#125;
                        </p>
                        <p>&#123;&#123;EMP_ADDRESS&#125;&#125;</p>
                        <p>&#123;&#123;EMP_EMAIL&#125;&#125;</p>
                        <p>&#123;&#123;EMP_PHONE&#125;&#125;</p>
                    </div>
                    <p>
                        Dear <strong>&#123;&#123;EMP_NAME&#125;&#125;</strong>,
                    </p>
                    <p>{{ interpolate(form.offer_intro_p1) }}</p>
                    <p>{{ interpolate(form.offer_intro_p2) }}</p>
                    <p>
                        <strong :style="headingStyle">{{
                            form.offer_clause_a_label
                        }}</strong>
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
                        <strong :style="headingStyle">{{
                            form.offer_clause_b_label
                        }}</strong>
                        {{ interpolate(form.offer_clause_b_body) }}
                    </p>
                    <p>
                        <strong :style="headingStyle">{{
                            form.offer_clause_c_label
                        }}</strong>
                        {{ interpolate(form.offer_clause_c_body) }}
                    </p>
                    <p>
                        <strong :style="headingStyle">{{
                            form.offer_clause_d_label
                        }}</strong>
                        {{ interpolate(form.offer_clause_d_body) }}
                    </p>
                    <p>
                        <strong :style="headingStyle">{{
                            form.offer_clause_e_label
                        }}</strong>
                        {{ interpolate(form.offer_clause_e_body) }}
                    </p>
                    <p
                        class="pl-5 font-bold underline pt-1"
                        :style="headingStyle"
                    >
                        {{ form.offer_holidays_heading }}
                    </p>
                    <p class="pl-5" :style="listStyle">
                        <strong>New Year's Day:</strong> January 1, 2025
                    </p>
                </template>

                <!-- PAGE 2 -->
                <template v-if="previewPage === 2">
                    <div class="pl-5 space-y-0.5" :style="listStyle">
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
                            <template v-else-if="form.offer_show_logo === '1'">{{ line }}</template>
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
                        <strong :style="headingStyle">{{
                            form.offer_clause_f_label
                        }}</strong>
                        {{ interpolate(form.offer_clause_f_body) }}
                    </p>
                    <p>
                        <strong :style="headingStyle">{{
                            form.offer_clause_g_label
                        }}</strong>
                        {{ interpolate(form.offer_clause_g_body) }}
                    </p>
                    <p class="pl-5">
                        {{ interpolate(form.offer_clause_g_sub1) }}
                    </p>
                    <p>
                        <strong :style="headingStyle">{{
                            form.offer_clause_h_label
                        }}</strong>
                        {{ interpolate(form.offer_clause_h_body) }}
                    </p>
                </template>

                <!-- PAGE 3 -->
                <template v-if="previewPage === 3">
                    <p>
                        <strong :style="headingStyle">{{
                            form.offer_clause_i_label
                        }}</strong>
                        {{ interpolate(form.offer_clause_i_body) }}
                    </p>
                    <p>
                        <strong :style="headingStyle">{{
                            form.offer_clause_j_label
                        }}</strong>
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
                    <div :style="signatureStyle" class="space-y-2 pt-1">
                        <p>{{ form.offer_signer_closing }}</p>
                        <p>
                            {{ form.offer_signer_name }}
                            <em>{{ form.offer_signer_title }}</em>
                        </p>
                        <p class="pt-2">
                            Accepted by:
                            <strong>&#123;&#123;EMP_NAME&#125;&#125;</strong>
                        </p>
                        <div class="grid grid-cols-12 gap-3 pt-4">
                            <div class="col-span-5">
                                <div
                                    class="border-b border-black h-8 flex items-end italic text-blue-700 text-sm"
                                >
                                    &#123;&#123;EMP_SIGN&#125;&#125;
                                </div>
                                <p class="pt-0.5">Signature</p>
                            </div>
                            <div class="col-span-4">
                                <div
                                    class="border-b border-black h-8 flex items-end font-mono text-[10px]"
                                >
                                    &#123;&#123;EMP_NAME&#125;&#125;
                                </div>
                                <p class="pt-0.5">Print Name</p>
                            </div>
                            <div class="col-span-3">
                                <div
                                    class="border-b border-black h-8 flex items-end font-mono text-[10px]"
                                >
                                    &#123;&#123;SIGN_DATE&#125;&#125;
                                </div>
                                <p class="pt-0.5">Date</p>
                            </div>
                        </div>
                    </div>
                </template>

                <!-- PAGE 4 -->
                <template v-if="previewPage === 4">
                    <p class="font-bold text-center pb-1" :style="headingStyle">
                        {{ form.offer_it_title }}
                    </p>
                    <p>{{ form.offer_it_intro }}</p>
                    <p>{{ form.offer_it_criteria_intro }}</p>
                    <ul class="pl-5 space-y-1" :style="listStyle">
                        <li
                            v-for="(line, idx) in form.offer_it_criteria_list
                                .split('\n')
                                .filter(Boolean)"
                            :key="idx"
                            class="flex gap-2"
                        >
                            <span>&#10003;</span>
                            <span>{{ line }}</span>
                        </li>
                    </ul>
                    <p class="pt-1">{{ form.offer_it_standards_intro }}</p>
                    <ul class="pl-5 space-y-1" :style="listStyle">
                        <li
                            v-for="(line, idx) in form.offer_it_standards_list
                                .split('\n')
                                .filter(Boolean)"
                            :key="idx"
                            class="flex gap-2"
                        >
                            <span>&#9642;</span>
                            <span>{{ line }}</span>
                        </li>
                    </ul>
                    <p class="pt-1">{{ form.offer_it_ack_closing }}</p>
                    <div :style="signatureStyle">
                        <p class="pt-2">
                            Acknowledged by:
                            <strong>&#123;&#123;EMP_NAME&#125;&#125;</strong>
                        </p>
                        <div class="grid grid-cols-12 gap-3 pt-4">
                            <div class="col-span-5">
                                <div
                                    class="border-b border-black h-8 flex items-end italic text-blue-700 text-sm"
                                >
                                    &#123;&#123;EMP_SIGN&#125;&#125;
                                </div>
                                <p class="pt-0.5">Signature</p>
                            </div>
                            <div class="col-span-4">
                                <div
                                    class="border-b border-black h-8 flex items-end font-mono text-[10px]"
                                >
                                    &#123;&#123;EMP_NAME&#125;&#125;
                                </div>
                                <p class="pt-0.5">Print Name</p>
                            </div>
                            <div class="col-span-3">
                                <div
                                    class="border-b border-black h-8 flex items-end font-mono text-[10px]"
                                >
                                    &#123;&#123;SIGN_DATE&#125;&#125;
                                </div>
                                <p class="pt-0.5">Date</p>
                            </div>
                        </div>
                    </div>
                </template>
            </div>

            <div class="text-center text-[10px] pt-4">{{ previewPage }}</div>
        </div>
    </div>
</template>
