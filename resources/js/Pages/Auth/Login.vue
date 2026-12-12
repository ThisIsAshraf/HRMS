<script setup lang="ts">
import { computed } from "vue";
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
}>();

const page = usePage<{
    platformSettings?: Record<string, string>;
    flash?: { error?: string; success?: string };
}>();
const cfg = computed(() => page.props.platformSettings ?? {});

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
</script>

<template>
    <div
        class="min-h-screen w-full grid grid-cols-1 lg:grid-cols-2 bg-white text-slate-900"
    >
        <!-- LEFT 50%: Brand & Workforce Intelligence Panel -->
        <div
            class="relative flex flex-col justify-between p-8 sm:p-12 lg:p-14 text-white overflow-hidden"
            :style="{
                background: `linear-gradient(155deg, ${cfg.sidebar_color || '#6b1224'} 0%, #3b0d19 52%, #111827 100%)`,
            }"
        >
            <!-- Top Logo & Headline Content -->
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

            <!-- Bottom Feature Highlights -->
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

        <!-- RIGHT 50%: Crisp White Sign-In Form Panel -->
        <div
            class="flex flex-col items-center justify-center px-6 py-12 sm:px-12 bg-white"
        >
            <div class="w-full max-w-sm space-y-6">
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

                <div
                    v-if="page.props.flash?.error"
                    class="rounded-md border border-red-200 bg-red-50 px-3.5 py-2.5 text-xs text-red-700"
                >
                    {{ page.props.flash.error }}
                </div>

                <!-- Enterprise SSO Buttons -->
                <div
                    v-if="showGoogleSso || showMicrosoftSso"
                    class="space-y-2.5"
                >
                    <a
                        v-if="showGoogleSso"
                        href="/auth/sso/google/redirect"
                        class="w-full inline-flex items-center justify-center gap-2.5 rounded-md border border-slate-300 bg-white px-4 py-2.5 text-xs font-semibold text-slate-700 shadow-2xs hover:bg-slate-50 transition"
                    >
                        <svg
                            class="w-4 h-4 shrink-0"
                            viewBox="0 0 24 24"
                            aria-hidden="true"
                        >
                            <path
                                fill="#4285F4"
                                d="M23.745 12.27c0-.7-.06-1.4-.19-2.07H12v4.51h6.6c-.29 1.52-1.14 2.82-2.4 3.68v3.05h3.88c2.27-2.09 3.665-5.17 3.665-9.17Z"
                            />
                            <path
                                fill="#34A853"
                                d="M12 24c3.3 0 6.08-1.09 8.1-2.96l-3.88-3.05c-1.1.74-2.51 1.18-4.22 1.18-3.24 0-5.99-2.19-6.97-5.13H1.02v3.14C3.05 21.2 7.24 24 12 24Z"
                            />
                            <path
                                fill="#FBBC05"
                                d="M5.03 14.04c-.25-.74-.39-1.54-.39-2.36 0-.82.14-1.62.39-2.36V6.18H1.02C.37 7.47 0 8.91 0 10.44s.37 2.97 1.02 4.26l4.01-3.14Z"
                            />
                            <path
                                fill="#EA4335"
                                d="M12 4.75c1.79 0 3.41.62 4.68 1.82l3.51-3.51C18.07 1.19 15.3 0 12 0 7.24 0 3.05 2.8 1.02 6.82l4.01 3.14c.98-2.94 3.73-5.21 6.97-5.21Z"
                            />
                        </svg>
                        <span>Continue with Google</span>
                    </a>

                    <a
                        v-if="showMicrosoftSso"
                        href="/auth/sso/microsoft/redirect"
                        class="w-full inline-flex items-center justify-center gap-2.5 rounded-md border border-slate-300 bg-white px-4 py-2.5 text-xs font-semibold text-slate-700 shadow-2xs hover:bg-slate-50 transition"
                    >
                        <svg
                            class="w-4 h-4 shrink-0"
                            viewBox="0 0 21 21"
                            aria-hidden="true"
                        >
                            <rect
                                x="1"
                                y="1"
                                width="9"
                                height="9"
                                fill="#f25022"
                            />
                            <rect
                                x="1"
                                y="11"
                                width="9"
                                height="9"
                                fill="#00a4ef"
                            />
                            <rect
                                x="11"
                                y="1"
                                width="9"
                                height="9"
                                fill="#7fba00"
                            />
                            <rect
                                x="11"
                                y="11"
                                width="9"
                                height="9"
                                fill="#ffb900"
                            />
                        </svg>
                        <span>Continue with Microsoft</span>
                    </a>
                </div>

                <!-- Divider -->
                <div class="relative flex items-center justify-center">
                    <div class="w-full border-t border-slate-200"></div>
                    <span
                        class="bg-white px-3 text-[10px] font-semibold uppercase tracking-wider text-slate-400 whitespace-nowrap"
                    >
                        Or sign in with password
                    </span>
                </div>

                <!-- Email & Password Form -->
                <form class="space-y-4" @submit.prevent="submit">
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
                                class="w-full rounded-md border border-slate-300 bg-slate-50/70 pl-9 pr-3 py-2 text-xs text-slate-900 placeholder:text-slate-400 focus:border-blue-600 focus:bg-white focus:outline-hidden focus:ring-2 focus:ring-blue-600/20"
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
                                class="w-full rounded-md border border-slate-300 bg-slate-50/70 pl-9 pr-3 py-2 text-xs text-slate-900 placeholder:text-slate-400 focus:border-blue-600 focus:bg-white focus:outline-hidden focus:ring-2 focus:ring-blue-600/20"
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

                <!-- Security Footer -->
                <div
                    class="pt-2 flex items-center justify-center gap-1.5 text-[11px] text-slate-400 text-center"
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
