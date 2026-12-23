<script setup lang="ts">
import { computed, ref } from "vue";
import { useForm, usePage } from "@inertiajs/vue3";
import {
    Globe,
    Lock,
    LogIn,
    Mail,
    ShieldCheck,
    Users,
    Wallet,
} from "@lucide/vue";

const props = defineProps<{
    ssoEnabled?: {
        google?: boolean;
        microsoft?: boolean;
    };
    passwordLoginEnabled?: boolean;
}>();

const page = usePage<{
    platformSettings?: Record<string, string>;
    flash?: { error?: string; success?: string };
}>();
const cfg = computed(() => page.props.platformSettings ?? {});

const isTransparentCard = ref((cfg.value.login_card_transparent ?? "0") === "1");
const cardOpacity = computed(() => {
    const raw = Number(cfg.value.login_card_opacity ?? 95);
    const clamped = Number.isFinite(raw) ? Math.max(20, Math.min(100, raw)) : 95;
    return isTransparentCard.value ? Math.min(clamped / 100, 0.72) : clamped / 100;
});
const loginCardStyle = computed(() => ({
    backgroundColor: `rgba(255, 255, 255, ${cardOpacity.value})`,
    backdropFilter: isTransparentCard.value ? "blur(12px)" : "none",
}));
const loginBgStyle = computed(() => {
    const bgUrl = cfg.value.login_bg_url || "";
    if (!bgUrl) {
        return {
            background: `linear-gradient(155deg, ${cfg.value.sidebar_color || "#6b1224"} 0%, #3b0d19 52%, #111827 100%)`,
        };
    }
    return {
        backgroundImage: `linear-gradient(155deg, rgba(17, 24, 39, 0.72), rgba(59, 13, 25, 0.72)), url(${bgUrl})`,
        backgroundSize: "cover",
        backgroundPosition: "center",
    };
});

const form = useForm({
    email: "",
    password: "",
    remember: false,
});

const submit = (): void => {
    form.post("/login", {
        onFinish: () => form.reset("password"),
    });
};

const showGoogleSso = computed(() => props.ssoEnabled?.google !== false);
const showMicrosoftSso = computed(() => props.ssoEnabled?.microsoft !== false);
const showPasswordLogin = computed(() => props.passwordLoginEnabled !== false);
</script>

<template>
    <div
        class="min-h-screen w-full grid grid-cols-1 lg:grid-cols-2 bg-white text-slate-900"
        :style="cfg.login_bg_url ? loginBgStyle : undefined"
    >
        <!-- LEFT 50%: Brand & Workforce Intelligence Panel -->
        <div
            class="relative flex flex-col justify-between p-8 sm:p-12 lg:p-14 text-white overflow-hidden"
            :style="loginBgStyle"
        >
            <div class="space-y-8 max-w-lg">
                <div>
                    <div
                        v-if="cfg.logo_url && (cfg.show_logo ?? '1') === '1'"
                        class="inline-flex items-center bg-white rounded-md px-3 py-2 shadow-sm"
                    >
                        <img
                            :src="cfg.logo_url"
                            alt="Organization Logo"
                            :style="{
                                maxHeight: `${cfg.logo_max_height || 40}px`,
                                maxWidth: `${cfg.logo_max_width || 160}px`,
                            }"
                            class="object-contain"
                        />
                    </div>
                    <div
                        v-else
                        class="inline-flex items-center gap-2 bg-white text-slate-900 rounded-md px-3.5 py-2 font-extrabold text-sm tracking-tight shadow-sm"
                    >
                        <Globe class="w-4 h-4 text-rose-700" />
                        <span>{{
                            cfg.site_title || "Noor Staffing Group"
                        }}</span>
                    </div>
                </div>

                <div class="space-y-4 pt-2">
                    <div
                        class="inline-flex items-center gap-2 rounded-full border border-white/15 bg-white/10 px-3.5 py-1.5 text-xs font-medium text-white/90 backdrop-blur-xs"
                    >
                        <ShieldCheck class="w-3.5 h-3.5 text-sky-300" />
                        <span>{{
                            cfg.site_subtitle || "Enterprise HRMS"
                        }}</span>
                    </div>

                    <h1
                        class="text-3xl sm:text-4xl font-bold tracking-tight text-white leading-tight"
                    >
                        {{
                            cfg.login_headline ||
                            "Enterprise Workforce Intelligence"
                        }}
                    </h1>

                    <p
                        class="text-sm sm:text-base text-white/75 leading-relaxed"
                    >
                        {{
                            cfg.login_subtitle ||
                            "Secure multi-country HR, payroll, attendance, and audit compliance for Noor Staffing Group."
                        }}
                    </p>
                </div>
            </div>

            <div
                class="pt-10 flex flex-wrap items-center gap-x-6 gap-y-2 text-xs text-white/70"
            >
                <span class="inline-flex items-center gap-1.5">
                    <Users class="w-3.5 h-3.5 text-white/80" />
                    <span>Multi-Country HRIS</span>
                </span>
                <span class="inline-flex items-center gap-1.5">
                    <Wallet class="w-3.5 h-3.5 text-white/80" />
                    <span>Statutory Payroll</span>
                </span>
                <span class="inline-flex items-center gap-1.5">
                    <ShieldCheck class="w-3.5 h-3.5 text-white/80" />
                    <span>Audit Trail</span>
                </span>
            </div>
        </div>

        <!-- RIGHT 50%: Dynamic Sign-In Form Panel -->
        <div
            class="flex flex-col items-center justify-center px-6 py-12 sm:px-12"
            :style="cfg.login_bg_url ? { backgroundColor: 'rgba(15, 23, 42, 0.25)' } : { backgroundColor: '#ffffff' }"
        >
            <div
                class="w-full max-w-sm space-y-6 rounded-xl border border-slate-200/80 p-6 shadow-lg"
                :style="loginCardStyle"
            >
                <div class="flex items-start justify-between gap-2">
                    <div class="space-y-1.5">
                        <h2
                            class="text-2xl font-bold tracking-tight text-slate-900"
                        >
                            Sign In
                        </h2>
                        <p class="text-xs text-slate-500">
                            Sign in with your approved account to access the console
                        </p>
                    </div>
                    <button
                        type="button"
                        class="rounded-md border border-slate-300 bg-white/80 px-2.5 py-1 text-[11px] font-medium text-slate-700 hover:bg-white cursor-pointer"
                        @click="isTransparentCard = !isTransparentCard"
                    >
                        {{ isTransparentCard ? "Solid Card" : "Transparent" }}
                    </button>
                </div>

                <div
                    v-if="page.props.flash?.error"
                    class="rounded-md border border-red-200 bg-red-50 px-3.5 py-2.5 text-xs text-red-700"
                >
                    {{ page.props.flash.error }}
                </div>

                <div
                    v-if="showGoogleSso || showMicrosoftSso"
                    class="space-y-2.5"
                >
                    <a
                        v-if="showGoogleSso"
                        href="/auth/sso/google/redirect"
                        class="w-full inline-flex items-center justify-center gap-2.5 rounded-md border border-slate-300 bg-white px-4 py-2.5 text-xs font-semibold text-slate-700 shadow-2xs hover:bg-slate-50 transition"
                    >
                        <span>Continue with Google</span>
                    </a>

                    <a
                        v-if="showMicrosoftSso"
                        href="/auth/sso/microsoft/redirect"
                        class="w-full inline-flex items-center justify-center gap-2.5 rounded-md border border-slate-300 bg-white px-4 py-2.5 text-xs font-semibold text-slate-700 shadow-2xs hover:bg-slate-50 transition"
                    >
                        <span>Continue with Microsoft</span>
                    </a>
                </div>

                <div
                    v-if="showPasswordLogin && (showGoogleSso || showMicrosoftSso)"
                    class="relative flex items-center justify-center"
                >
                    <div class="w-full border-t border-slate-200"></div>
                    <span
                        class="bg-white/90 px-3 text-[10px] font-semibold uppercase tracking-wider text-slate-400 whitespace-nowrap"
                    >
                        Or sign in with password
                    </span>
                </div>

                <div
                    v-if="!showPasswordLogin && !showGoogleSso && !showMicrosoftSso"
                    class="rounded-md border border-amber-200 bg-amber-50 px-3.5 py-2.5 text-xs text-amber-800"
                >
                    Sign-in is currently unavailable. Contact your administrator.
                </div>

                <form
                    v-if="showPasswordLogin"
                    class="space-y-4"
                    @submit.prevent="submit"
                >
                    <div class="space-y-1.5">
                        <label
                            for="email"
                            class="block text-xs font-medium text-slate-700"
                            >Email Address</label
                        >
                        <div class="relative flex items-center">
                            <span
                                class="pointer-events-none absolute left-3 text-slate-400"
                            >
                                <Mail class="w-4 h-4" />
                            </span>
                            <input
                                id="email"
                                v-model="form.email"
                                type="email"
                                required
                                autofocus
                                autocomplete="off"
                                placeholder="admin@noorstaffing.com"
                                class="w-full rounded-md border border-slate-300 bg-white/90 pl-9 pr-3 py-2 text-xs text-slate-900 placeholder:text-slate-400 focus:border-blue-600 focus:bg-white focus:outline-hidden focus:ring-2 focus:ring-blue-600/20"
                            />
                        </div>
                        <p
                            v-if="form.errors.email"
                            class="text-xs text-red-600"
                        >
                            {{ form.errors.email }}
                        </p>
                    </div>

                    <div class="space-y-1.5">
                        <label
                            for="password"
                            class="block text-xs font-medium text-slate-700"
                            >Password</label
                        >
                        <div class="relative flex items-center">
                            <span
                                class="pointer-events-none absolute left-3 text-slate-400"
                            >
                                <Lock class="w-4 h-4" />
                            </span>
                            <input
                                id="password"
                                v-model="form.password"
                                type="password"
                                required
                                autocomplete="current-password"
                                placeholder="Enter your password"
                                class="w-full rounded-md border border-slate-300 bg-white/90 pl-9 pr-3 py-2 text-xs text-slate-900 placeholder:text-slate-400 focus:border-blue-600 focus:bg-white focus:outline-hidden focus:ring-2 focus:ring-blue-600/20"
                            />
                        </div>
                        <p
                            v-if="form.errors.password"
                            class="text-xs text-red-600"
                        >
                            {{ form.errors.password }}
                        </p>
                    </div>

                    <button
                        type="submit"
                        :disabled="form.processing"
                        :style="{
                            backgroundColor: cfg.primary_color || '#0b5ed7',
                        }"
                        class="w-full inline-flex items-center justify-center gap-2 rounded-md px-4 py-2.5 text-xs font-semibold text-white shadow-xs hover:opacity-95 disabled:opacity-60 transition cursor-pointer"
                    >
                        <LogIn class="w-4 h-4" />
                        <span>{{
                            form.processing
                                ? "Signing In..."
                                : "Sign In to Portal"
                        }}</span>
                    </button>
                </form>

                <div
                    class="pt-2 flex items-center justify-center gap-1.5 text-[11px] text-slate-500 text-center"
                >
                    <ShieldCheck class="w-3.5 h-3.5 shrink-0 text-slate-400" />
                    <span>{{
                        cfg.login_footer ||
                        "Authorized Personnel Only. All activities are monitored and audited."
                    }}</span>
                </div>
            </div>
        </div>
    </div>
</template>
