<script setup lang="ts">
import { onMounted, ref } from "vue";
import { useForm, usePage } from "@inertiajs/vue3";
import { Button } from "@/components/ui/button";
import { Input } from "@/components/ui/input";
import { Label } from "@/components/ui/label";
import { Badge } from "@/components/ui/badge";

const props = defineProps<{
    token: string;
    record: Record<string, string>;
    tpl: Record<string, any>;
}>();

const page = usePage();
const sigMode = ref<"drawn" | "typed">("drawn");
const canvasRef = ref<HTMLCanvasElement | null>(null);
const isDrawing = ref(false);
const hasDrawn = ref(false);

const serifPaperStyle = {
    fontFamily: "Times New Roman, Times, Georgia, serif",
};

const signForm = useForm({
    print_name: props.record.candidate_name || "",
    signature_type: "drawn" as "drawn" | "typed",
    signature_data: props.record.candidate_name || "",
});

onMounted(() => {
    const canvas = canvasRef.value;
    if (!canvas) return;
    const ctx = canvas.getContext("2d");
    if (!ctx) return;
    ctx.strokeStyle = "#1d4ed8";
    ctx.lineWidth = 2.4;
    ctx.lineCap = "round";
    ctx.lineJoin = "round";
});

const getCoords = (e: MouseEvent | TouchEvent): { x: number; y: number } => {
    const canvas = canvasRef.value!;
    const rect = canvas.getBoundingClientRect();
    const clientX = "touches" in e ? e.touches[0].clientX : e.clientX;
    const clientY = "touches" in e ? e.touches[0].clientY : e.clientY;
    return {
        x: ((clientX - rect.left) / rect.width) * canvas.width,
        y: ((clientY - rect.top) / rect.height) * canvas.height,
    };
};

const startDraw = (e: MouseEvent | TouchEvent): void => {
    isDrawing.value = true;
    hasDrawn.value = true;
    const ctx = canvasRef.value?.getContext("2d");
    if (!ctx) return;
    const { x, y } = getCoords(e);
    ctx.beginPath();
    ctx.moveTo(x, y);
};

const draw = (e: MouseEvent | TouchEvent): void => {
    if (!isDrawing.value) return;
    const ctx = canvasRef.value?.getContext("2d");
    if (!ctx) return;
    const { x, y } = getCoords(e);
    ctx.lineTo(x, y);
    ctx.stroke();
};

const endDraw = (): void => {
    isDrawing.value = false;
};

const clearCanvas = (): void => {
    const canvas = canvasRef.value;
    if (!canvas) return;
    const ctx = canvas.getContext("2d");
    ctx?.clearRect(0, 0, canvas.width, canvas.height);
    hasDrawn.value = false;
};

const submitSignature = (): void => {
    signForm.signature_type = sigMode.value;
    if (sigMode.value === "drawn" && canvasRef.value && hasDrawn.value) {
        signForm.signature_data = canvasRef.value.toDataURL("image/png");
    } else {
        signForm.signature_type = "typed";
        signForm.signature_data = signForm.print_name;
    }
    signForm.post(`/offer/sign/${props.token}`);
};
</script>

<template>
    <div class="min-h-screen bg-slate-100 py-8 px-4">
        <div class="max-w-4xl mx-auto space-y-6">
            <div
                class="bg-white rounded-xl border border-slate-200 shadow-sm p-4 flex flex-wrap items-center justify-between gap-3"
            >
                <div>
                    <p class="text-xs font-mono text-slate-500">
                        Offer Reference: {{ record.offer_number }}
                    </p>
                    <h1 class="text-lg font-bold text-slate-900">
                        Employment Offer Letter & Remote Employee IT Policy
                    </h1>
                </div>
                <div class="flex items-center gap-2">
                    <Badge
                        :variant="
                            record.signed_status === 'signed'
                                ? 'default'
                                : 'secondary'
                        "
                    >
                        {{
                            record.signed_status === "signed"
                                ? `Signed on ${record.signed_at}`
                                : "Awaiting Candidate Signature"
                        }}
                    </Badge>
                    <a :href="`/offer/sign/${token}/pdf`">
                        <Button size="sm" variant="outline"
                            >Download PDF Copy</Button
                        >
                    </a>
                </div>
            </div>

            <div
                v-if="(page.props.flash as any)?.success"
                class="rounded-lg bg-emerald-50 border border-emerald-300 px-4 py-3 text-sm text-emerald-900 font-medium"
            >
                {{ (page.props.flash as any).success }}
            </div>

            <div
                class="bg-white rounded-xl border border-slate-300 shadow-md p-8 sm:p-12 space-y-4 text-sm leading-relaxed text-black"
                :style="serifPaperStyle"
            >
                <div
                    :class="
                        tpl.logo_alignment === 'left'
                            ? 'text-left'
                            : tpl.logo_alignment === 'right'
                              ? 'text-right'
                              : 'text-center'
                    "
                >
                    <div
                        class="inline-block px-6 py-2 rounded text-white font-sans text-center"
                        :style="{ backgroundColor: tpl.heading_color }"
                    >
                        <div
                            class="text-xl font-extrabold tracking-wider leading-none"
                        >
                            NOOR
                        </div>
                        <div
                            class="text-[9px] font-bold tracking-widest mt-0.5"
                        >
                            STAFFING GROUP
                        </div>
                    </div>
                </div>

                <div class="flex justify-between font-bold pt-2">
                    <span>{{ tpl.confidential_label }}</span>
                    <span>{{ record.offer_date }}</span>
                </div>

                <div class="leading-snug">
                    <p class="font-bold">{{ record.candidate_name }}</p>
                    <p class="whitespace-pre-line">
                        {{ record.candidate_address }}
                    </p>
                    <p>{{ record.candidate_email }}</p>
                    <p>{{ record.candidate_phone }}</p>
                </div>

                <p>
                    Dear <strong>{{ record.candidate_name }}</strong
                    >,
                </p>
                <p>{{ tpl.intro_p1 }}</p>
                <p>{{ tpl.intro_p2 }}</p>
                <p>
                    <strong>{{ tpl.clause_a_label }}</strong>
                    {{ tpl.clause_a_body }}
                </p>
                <p class="pl-6">{{ tpl.clause_a_sub1 }}</p>
                <p class="pl-6">{{ tpl.clause_a_sub2 }}</p>
                <p class="pl-6">{{ tpl.clause_a_sub3 }}</p>
                <p>
                    <strong>{{ tpl.clause_b_label }}</strong>
                    {{ tpl.clause_b_body }}
                </p>
                <p>
                    <strong>{{ tpl.clause_c_label }}</strong>
                    {{ tpl.clause_c_body }}
                </p>
                <p>
                    <strong>{{ tpl.clause_d_label }}</strong>
                    {{ tpl.clause_d_body }}
                </p>
                <p>
                    <strong>{{ tpl.clause_e_label }}</strong>
                    {{ tpl.clause_e_body }}
                </p>

                <p class="pl-6 font-bold underline">
                    {{ tpl.holidays_heading }}
                </p>
                <div class="pl-6 space-y-0.5">
                    <p
                        v-for="(h, i) in [
                            ...(tpl.holidays_page1 || []),
                            ...(tpl.holidays_page2 || []),
                        ]"
                        :key="i"
                    >
                        <strong v-if="h.bold">{{ h.bold }}</strong
                        >{{ h.rest }}
                    </p>
                    <p class="font-bold">{{ tpl.holidays_extra_pto }}</p>
                </div>

                <p class="pl-6">{{ tpl.clause_e_probation }}</p>
                <p
                    v-for="(nLine, i) in (tpl.clause_e_notice || '')
                        .split('\n')
                        .filter(Boolean)"
                    :key="i"
                    class="pl-6"
                >
                    {{ nLine }}
                </p>

                <p>
                    <strong>{{ tpl.clause_f_label }}</strong>
                    {{ tpl.clause_f_body }}
                </p>
                <p>
                    <strong>{{ tpl.clause_g_label }}</strong>
                    {{ tpl.clause_g_body }}
                </p>
                <p class="pl-6">{{ tpl.clause_g_sub1 }}</p>
                <p>
                    <strong>{{ tpl.clause_h_label }}</strong>
                    {{ tpl.clause_h_body }}
                </p>
                <p>
                    <strong>{{ tpl.clause_i_label }}</strong>
                    {{ tpl.clause_i_body }}
                </p>
                <p>
                    <strong>{{ tpl.clause_j_label }}</strong>
                    {{ tpl.clause_j_body }}
                </p>
                <p class="pl-6">{{ tpl.clause_j_sub1 }}</p>
                <p class="pl-6">{{ tpl.clause_j_sub2 }}</p>

                <p>{{ tpl.closing_legal }}</p>
                <p>{{ tpl.closing_welcome }}</p>
                <p>
                    {{ tpl.signer_closing }}<br /><br />{{ tpl.signer_name }}
                    <em>{{ tpl.signer_title }}</em>
                </p>

                <hr class="my-6 border-slate-300" />

                <h2 class="font-bold text-base">{{ tpl.it_title }}</h2>
                <p>{{ tpl.it_intro }}</p>
                <p class="font-bold">{{ tpl.it_criteria_intro }}</p>
                <ul class="list-disc pl-8 space-y-1">
                    <li v-for="(c, i) in tpl.it_criteria_lines" :key="i">
                        {{ c }}
                    </li>
                </ul>
                <p class="font-bold">{{ tpl.it_standards_intro }}</p>
                <ul class="list-disc pl-8 space-y-1">
                    <li v-for="(s, i) in tpl.it_standards_lines" :key="i">
                        {{ s }}
                    </li>
                </ul>
                <p>{{ tpl.it_ack_closing }}</p>
            </div>

            <div
                v-if="record.signed_status !== 'signed'"
                class="bg-white rounded-xl border-2 border-sky-600 shadow-md p-6 space-y-4"
            >
                <div>
                    <h2 class="text-base font-bold text-slate-900">
                        Electronic Acceptance & Remote IT Policy Acknowledgment
                    </h2>
                    <p class="text-xs text-slate-500">
                        Your signature below applies to both Page 3 (Employment
                        Offer Letter) and Page 4 (Remote Employee IT Policy).
                    </p>
                </div>

                <form class="space-y-4" @submit.prevent="submitSignature">
                    <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                        <div>
                            <Label>Full Legal Print Name *</Label>
                            <Input
                                v-model="signForm.print_name"
                                class="mt-1"
                                required
                            />
                        </div>
                        <div>
                            <Label>Signature Mode</Label>
                            <div class="mt-1 flex gap-2">
                                <Button
                                    type="button"
                                    size="sm"
                                    :variant="
                                        sigMode === 'drawn'
                                            ? 'default'
                                            : 'outline'
                                    "
                                    @click="sigMode = 'drawn'"
                                    >Draw Signature</Button
                                >
                                <Button
                                    type="button"
                                    size="sm"
                                    :variant="
                                        sigMode === 'typed'
                                            ? 'default'
                                            : 'outline'
                                    "
                                    @click="sigMode = 'typed'"
                                    >Type Signature</Button
                                >
                            </div>
                        </div>
                    </div>

                    <div v-if="sigMode === 'drawn'" class="space-y-1.5">
                        <div class="flex items-center justify-between text-xs">
                            <Label
                                >Draw Your Signature Inside the Box Below</Label
                            >
                            <button
                                type="button"
                                class="text-rose-600 underline"
                                @click="clearCanvas"
                            >
                                Clear Pad
                            </button>
                        </div>
                        <canvas
                            ref="canvasRef"
                            width="600"
                            height="130"
                            class="w-full h-32 rounded-lg border-2 border-dashed border-slate-400 bg-slate-50 cursor-crosshair touch-none"
                            @mousedown="startDraw"
                            @mousemove="draw"
                            @mouseup="endDraw"
                            @mouseleave="endDraw"
                            @touchstart.prevent="startDraw"
                            @touchmove.prevent="draw"
                            @touchend.prevent="endDraw"
                        ></canvas>
                    </div>

                    <div v-else class="p-4 rounded-lg border bg-slate-50">
                        <p class="text-xs text-slate-500 mb-1">
                            Cursive Signature Preview:
                        </p>
                        <p
                            class="text-3xl italic text-blue-700"
                            style="font-family: Georgia, serif"
                        >
                            {{ signForm.print_name }}
                        </p>
                    </div>

                    <Button
                        type="submit"
                        class="w-full"
                        :disabled="signForm.processing"
                    >
                        Accept & Digitally Sign Offer Letter + IT Policy
                    </Button>
                </form>
            </div>

            <div
                v-else
                class="bg-emerald-50 border border-emerald-300 rounded-xl p-5 text-xs text-emerald-950 space-y-1"
            >
                <p class="font-bold text-sm">
                    Document Digitally Executed & Locked
                </p>
                <p>
                    Signed by: <strong>{{ record.signed_print_name }}</strong> ·
                    Timestamp:
                    <span class="font-mono">{{ record.signed_at }}</span>
                </p>
                <p class="font-mono text-[11px] break-all">
                    SHA-256 Verification Hash: {{ record.signature_hash }}
                </p>
            </div>
        </div>
    </div>
</template>
