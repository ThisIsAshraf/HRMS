<script setup lang="ts">
import { computed } from "vue";
import { Link } from "@inertiajs/vue3";
import { ShieldCheck } from "@lucide/vue";

const props = defineProps<{
    createUserAccount: boolean;
    isManager: boolean;
    workEmail: string;
    personalEmail: string;
    policy?: {
        show_auto_create_login?: boolean;
        default_auto_create_login?: boolean;
    } | null;
}>();

const emit = defineEmits<{
    "update:createUserAccount": [value: boolean];
    "update:isManager": [value: boolean];
}>();

const showAutoCreateLogin = computed(() =>
    Boolean(props.policy?.show_auto_create_login),
);

const previewLoginEmail = computed(() =>
    (
        props.workEmail ||
        props.personalEmail ||
        "office.email@noorstaffing.com"
    ).trim(),
);

const previewDefaultPassword = computed(() =>
    props.isManager ? "654321" : "123456",
);
</script>

<template>
    <!-- Shown only when enabled in Site Settings -> Onboarding Packet -> Hire Form Policy -->
    <div
        v-if="showAutoCreateLogin"
        class="rounded-lg border border-emerald-200 bg-emerald-50/70 p-3 space-y-2 text-xs"
    >
        <div class="flex flex-wrap items-center justify-between gap-2">
            <label
                class="inline-flex items-center gap-2 font-semibold text-emerald-950 cursor-pointer"
            >
                <input
                    :checked="createUserAccount"
                    type="checkbox"
                    @change="
                        emit(
                            'update:createUserAccount',
                            ($event.target as HTMLInputElement).checked,
                        )
                    "
                />
                <ShieldCheck class="w-4 h-4 text-emerald-700" />
                <span>Auto-create Dashboard Login Account</span>
            </label>
            <label
                class="inline-flex items-center gap-2 font-bold text-slate-900 cursor-pointer bg-white px-2.5 py-1 rounded border border-emerald-300"
            >
                <input
                    :checked="isManager"
                    type="checkbox"
                    @change="
                        emit(
                            'update:isManager',
                            ($event.target as HTMLInputElement).checked,
                        )
                    "
                />
                <span>Onboard as Manager (Manager Portal Access)</span>
            </label>
        </div>
        <p v-if="createUserAccount" class="text-emerald-900 font-mono">
            Login Username:
            <strong>{{ previewLoginEmail }}</strong> · Default Password:
            <strong>{{ previewDefaultPassword }}</strong>
            <span class="font-sans text-emerald-800 block mt-0.5">
                (Employee/Manager can change their password anytime inside
                <strong>My ESS → Security &amp; Password</strong> after logging
                in.)
            </span>
        </p>
    </div>

    <!-- Default SSO-Only mode -->
    <div
        v-else
        class="rounded-lg border border-slate-200 bg-slate-50/80 p-3 text-xs space-y-1.5"
    >
        <div class="flex flex-wrap items-center justify-between gap-2">
            <div
                class="inline-flex items-center gap-2 font-semibold text-slate-900"
            >
                <ShieldCheck class="w-4 h-4 text-emerald-700 shrink-0" />
                <span>Google SSO-Only Sign-In Active</span>
            </div>
            <div class="flex items-center gap-3 text-[11px]">
                <Link
                    href="/administration/users"
                    class="text-blue-700 hover:underline font-medium"
                >
                    Users &amp; Roles →
                </Link>
                <Link
                    href="/administration/settings?tab=onboarding-packet"
                    class="text-slate-600 hover:text-slate-900 hover:underline font-medium"
                >
                    Form Settings →
                </Link>
            </div>
        </div>
        <p class="text-slate-600 leading-relaxed">
            No local password login will be created. Employees authenticate via
            <strong>Google SSO</strong> using their corporate email; grant
            Manager or Admin roles anytime in
            <strong>Users, Roles &amp; Entity Scopes</strong>.
        </p>
        <p
            v-if="!workEmail.trim()"
            class="text-[11px] text-amber-700 font-medium"
        >
            Tip: Enter <strong>Office / Work Email</strong> so Google SSO links
            automatically to this employee&rsquo;s profile.
        </p>
    </div>
</template>
