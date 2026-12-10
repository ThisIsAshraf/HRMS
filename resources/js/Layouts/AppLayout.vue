<script setup lang="ts">
import { computed, ref } from 'vue';
import { Link, router, usePage } from '@inertiajs/vue3';
import {
    Building2,
    Users,
    FileText,
    Wallet,
    CalendarCheck,
    Briefcase,
    GraduationCap,
    Receipt,
    BarChart3,
    ShieldCheck,
    LogOut,
    Globe,
    UserCheck,
    LayoutDashboard,
    Sliders,
    FileSearch,
    KeyRound,
    Inbox,
    Settings,
} from '@lucide/vue';
import { Button } from '@/components/ui/button';
import { Badge } from '@/components/ui/badge';
import type { PageProps } from '@/types';

const page = usePage<PageProps & { platformSettings?: Record<string, string> }>();
const user = computed(() => page.props.auth.user);
const cfg = computed(() => page.props.platformSettings ?? {});

type PortalMode = 'admin' | 'manager' | 'ess';
const activePortal = ref<PortalMode>('admin');

const navItems = computed(() => {
    const s = cfg.value;
    if (activePortal.value === 'ess') {
        return [
            { label: 'My Self-Service Hub', href: '/ess', icon: LayoutDashboard },
            { label: 'My Profile, Docs & Bank', href: '/employees', icon: FileText },
            { label: 'Leave & Attendance', href: '/leave-attendance', icon: CalendarCheck },
            { label: 'Payslips & Compensation', href: '/payroll', icon: Wallet },
            { label: 'Goals & Expense Claims', href: '/talent-expenses', icon: Receipt },
            { label: 'Two-Factor Security', href: '/auth/mfa/setup', icon: ShieldCheck },
        ];
    }

    if (activePortal.value === 'manager') {
        return [
            { label: 'Unified Approvals Inbox', href: '/approvals', icon: Inbox },
            { label: 'Team Directory', href: '/employees', icon: Users },
            { label: 'Leave & Attendance', href: '/leave-attendance', icon: UserCheck },
            { label: 'Hiring Pipeline', href: '/recruitment', icon: Briefcase },
            { label: 'KPIs & Expenses', href: '/talent-expenses', icon: GraduationCap },
            { label: 'Team Reports', href: '/reports', icon: BarChart3 },
        ];
    }

    const items = [
        { label: 'Command Dashboard', href: '/dashboard', icon: LayoutDashboard, enabled: true },
        { label: 'Employee Self-Service (ESS)', href: '/ess', icon: UserCheck, enabled: (s.module_ess ?? '1') === '1' },
        { label: 'Unified Approvals Inbox', href: '/approvals', icon: Inbox, enabled: true },
        { label: s.label_organization ?? 'Organization & Entities', href: '/organization', icon: Building2, enabled: (s.module_organization ?? '1') === '1' },
        { label: s.label_employees ?? 'Employees, Docs & Banking', href: '/employees', icon: Users, enabled: (s.module_employees ?? '1') === '1' },
        { label: s.label_leave_attendance ?? 'Leave & Attendance', href: '/leave-attendance', icon: CalendarCheck, enabled: (s.module_leave_attendance ?? '1') === '1' },
        { label: s.label_payroll ?? 'Compensation & Payroll', href: '/payroll', icon: Wallet, enabled: (s.module_payroll ?? '1') === '1' },
        { label: s.label_recruitment ?? 'Recruitment & Lifecycle', href: '/recruitment', icon: Briefcase, enabled: (s.module_recruitment ?? '1') === '1' },
        { label: s.label_talent_expenses ?? 'Performance, Training & Expenses', href: '/talent-expenses', icon: GraduationCap, enabled: (s.module_talent_expenses ?? '1') === '1' },
        { label: s.label_reports ?? 'Reports & Analytics', href: '/reports', icon: BarChart3, enabled: (s.module_reports ?? '1') === '1' },
        { label: 'Users, Roles & Entity Scopes', href: '/administration/users', icon: KeyRound, enabled: true },
        { label: 'Workflows, Delegations & Fields', href: '/administration/config', icon: Sliders, enabled: true },
        { label: 'Immutable Security & Audit', href: '/administration/audit', icon: FileSearch, enabled: true },
        { label: 'System Settings & Branding', href: '/administration/settings', icon: Settings, enabled: true },
        { label: 'TOTP MFA Setup', href: '/auth/mfa/setup', icon: ShieldCheck, enabled: true },
    ];

    return items.filter((i) => i.enabled);
});

const logout = (): void => {
    router.post('/logout');
};
</script>

<template>
    <div class="min-h-screen flex bg-slate-50 text-slate-900">
        <aside
            class="w-72 text-slate-100 flex flex-col shrink-0"
            :style="{ backgroundColor: cfg.sidebar_color || '#0f172a' }"
        >
            <div class="p-5 border-b border-white/10">
                <div class="flex items-center gap-2.5">
                    <img v-if="cfg.logo_url" :src="cfg.logo_url" alt="Logo" class="h-8 w-8 rounded object-contain bg-white p-0.5" />
                    <Globe v-else class="w-6 h-6" :style="{ color: cfg.accent_color || '#10b981' }" />
                    <div>
                        <p class="font-semibold text-sm tracking-tight">{{ cfg.site_title || 'Noor Staffing Group' }}</p>
                        <p class="text-xs text-slate-300">{{ cfg.site_subtitle || 'Enterprise HRMS' }}</p>
                    </div>
                </div>

                <div class="mt-4 grid grid-cols-3 gap-1 bg-black/25 p-1 rounded-lg text-xs">
                    <button
                        type="button"
                        class="py-1.5 rounded-md font-medium transition"
                        :style="activePortal === 'admin' ? { backgroundColor: cfg.primary_color || '#059669', color: '#ffffff' } : {}"
                        :class="activePortal !== 'admin' ? 'text-slate-300 hover:text-white' : ''"
                        @click="activePortal = 'admin'"
                    >
                        Global HR
                    </button>
                    <button
                        type="button"
                        class="py-1.5 rounded-md font-medium transition"
                        :style="activePortal === 'manager' ? { backgroundColor: cfg.primary_color || '#059669', color: '#ffffff' } : {}"
                        :class="activePortal !== 'manager' ? 'text-slate-300 hover:text-white' : ''"
                        @click="activePortal = 'manager'"
                    >
                        Manager
                    </button>
                    <button
                        type="button"
                        class="py-1.5 rounded-md font-medium transition"
                        :style="activePortal === 'ess' ? { backgroundColor: cfg.primary_color || '#059669', color: '#ffffff' } : {}"
                        :class="activePortal !== 'ess' ? 'text-slate-300 hover:text-white' : ''"
                        @click="activePortal = 'ess'"
                    >
                        My ESS
                    </button>
                </div>
            </div>

            <nav class="flex-1 p-3 space-y-1 overflow-y-auto">
                <Link
                    v-for="item in navItems"
                    :key="item.label"
                    :href="item.href"
                    class="flex items-center gap-3 px-3 py-2 rounded-md text-sm text-slate-200 hover:bg-white/10 hover:text-white transition"
                >
                    <component :is="item.icon" class="w-4 h-4 text-slate-300 shrink-0" />
                    <span class="truncate">{{ item.label }}</span>
                </Link>
            </nav>

            <div class="p-4 border-t border-white/10 space-y-3">
                <div class="text-xs">
                    <p class="font-medium text-white truncate">{{ user?.name }}</p>
                    <p class="text-slate-300 truncate">{{ user?.email }}</p>
                    <div class="mt-1.5 flex flex-wrap gap-1">
                        <Badge variant="secondary" class="text-[10px]">
                            {{ user?.has_global_scope ? 'Global Scope' : 'Entity Scoped' }}
                        </Badge>
                        <Badge :variant="user?.mfa_enabled ? 'default' : 'destructive'" class="text-[10px]">
                            {{ user?.mfa_enabled ? 'MFA Active' : 'MFA Off' }}
                        </Badge>
                    </div>
                </div>
                <Button variant="outline" size="sm" class="w-full text-slate-900" @click="logout">
                    <LogOut class="w-4 h-4 mr-2" />
                    Sign Out
                </Button>
            </div>
        </aside>

        <div class="flex-1 min-w-0 flex flex-col min-w-0">
            <header class="h-14 bg-white border-b border-slate-200 px-6 flex items-center justify-between">
                <div class="text-sm text-slate-500">
                    Active Portal:
                    <span class="font-semibold text-slate-900 capitalize">
                        {{ activePortal === 'admin' ? 'Global Administration Portal' : activePortal === 'manager' ? 'Manager Portal' : 'Employee Self-Service Portal' }}
                    </span>
                </div>
                <div class="flex items-center gap-4 text-xs text-slate-500">
                    <Link href="/administration/settings" class="font-medium hover:underline" :style="{ color: cfg.primary_color || '#059669' }">Settings</Link>
                    <Link href="/approvals" class="font-medium hover:underline" :style="{ color: cfg.primary_color || '#059669' }">Approvals Inbox</Link>
                    <span>Timezone: <span class="font-mono text-slate-800">{{ user?.timezone ?? 'UTC' }}</span></span>
                </div>
            </header>

            <div v-if="cfg.ess_banner_text" class="bg-amber-50 border-b border-amber-200 px-6 py-2 text-xs text-amber-900 font-medium">
                {{ cfg.ess_banner_text }}
            </div>

            <main class="flex-1 min-w-0 p-6">
                <div
                    v-if="page.props.flash.success"
                    class="mb-4 rounded-md bg-emerald-50 border border-emerald-200 px-4 py-3 text-sm text-emerald-800"
                >
                    {{ page.props.flash.success }}
                </div>
                <div
                    v-if="page.props.flash.error"
                    class="mb-4 rounded-md bg-red-50 border border-red-200 px-4 py-3 text-sm text-red-800"
                >
                    {{ page.props.flash.error }}
                </div>

                <slot />
            </main>

            <footer class="border-t bg-white px-6 py-3 text-xs text-slate-400 flex justify-between">
                <span>{{ cfg.footer_text || 'Enterprise Multi-Country HRMS' }}</span>
                <span>Pagination: {{ cfg.per_page || '15' }} rows/page</span>
            </footer>
        </div>
    </div>
</template>
