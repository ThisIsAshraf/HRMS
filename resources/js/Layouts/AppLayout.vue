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
} from '@lucide/vue';
import { Button } from '@/components/ui/button';
import { Badge } from '@/components/ui/badge';
import type { PageProps } from '@/types';

const page = usePage<PageProps>();
const user = computed(() => page.props.auth.user);

type PortalMode = 'admin' | 'manager' | 'ess';
const activePortal = ref<PortalMode>('admin');

const navItems = computed(() => {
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

    return [
        { label: 'Command Dashboard', href: '/dashboard', icon: LayoutDashboard },
        { label: 'Unified Approvals Inbox', href: '/approvals', icon: Inbox },
        { label: 'Organization & Entities', href: '/organization', icon: Building2 },
        { label: 'Employees, Docs & Banking', href: '/employees', icon: Users },
        { label: 'Leave & Attendance', href: '/leave-attendance', icon: CalendarCheck },
        { label: 'Compensation & Payroll', href: '/payroll', icon: Wallet },
        { label: 'Recruitment & Lifecycle', href: '/recruitment', icon: Briefcase },
        { label: 'Performance, Training & Expenses', href: '/talent-expenses', icon: GraduationCap },
        { label: 'Reports & CSV Exports', href: '/reports', icon: BarChart3 },
        { label: 'Users, Roles & Entity Scopes', href: '/administration/users', icon: KeyRound },
        { label: 'Workflows, Delegations & Fields', href: '/administration/config', icon: Sliders },
        { label: 'Immutable Security & Audit', href: '/administration/audit', icon: FileSearch },
        { label: 'TOTP MFA Setup', href: '/auth/mfa/setup', icon: ShieldCheck },
    ];
});

const logout = (): void => {
    router.post('/logout');
};
</script>

<template>
    <div class="min-h-screen flex bg-slate-50 text-slate-900">
        <aside class="w-72 bg-slate-900 text-slate-100 flex flex-col shrink-0">
            <div class="p-5 border-b border-slate-800">
                <div class="flex items-center gap-2.5">
                    <Globe class="w-6 h-6 text-emerald-400" />
                    <div>
                        <p class="font-semibold text-sm tracking-tight">Noor Staffing Group</p>
                        <p class="text-xs text-slate-400">Enterprise HRMS</p>
                    </div>
                </div>

                <div class="mt-4 grid grid-cols-3 gap-1 bg-slate-800 p-1 rounded-lg text-xs">
                    <button
                        type="button"
                        class="py-1.5 rounded-md font-medium transition"
                        :class="activePortal === 'admin' ? 'bg-emerald-600 text-white' : 'text-slate-300 hover:text-white'"
                        @click="activePortal = 'admin'"
                    >
                        Global HR
                    </button>
                    <button
                        type="button"
                        class="py-1.5 rounded-md font-medium transition"
                        :class="activePortal === 'manager' ? 'bg-emerald-600 text-white' : 'text-slate-300 hover:text-white'"
                        @click="activePortal = 'manager'"
                    >
                        Manager
                    </button>
                    <button
                        type="button"
                        class="py-1.5 rounded-md font-medium transition"
                        :class="activePortal === 'ess' ? 'bg-emerald-600 text-white' : 'text-slate-300 hover:text-white'"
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
                    class="flex items-center gap-3 px-3 py-2 rounded-md text-sm text-slate-300 hover:bg-slate-800 hover:text-white transition"
                >
                    <component :is="item.icon" class="w-4 h-4 text-slate-400" />
                    <span>{{ item.label }}</span>
                </Link>
            </nav>

            <div class="p-4 border-t border-slate-800 space-y-3">
                <div class="text-xs">
                    <p class="font-medium text-white truncate">{{ user?.name }}</p>
                    <p class="text-slate-400 truncate">{{ user?.email }}</p>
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

        <div class="flex-1 flex flex-col min-w-0">
            <header class="h-14 bg-white border-b border-slate-200 px-6 flex items-center justify-between">
                <div class="text-sm text-slate-500">
                    Active Portal:
                    <span class="font-semibold text-slate-900 capitalize">
                        {{ activePortal === 'admin' ? 'Global Administration Portal' : activePortal === 'manager' ? 'Manager Portal' : 'Employee Self-Service Portal' }}
                    </span>
                </div>
                <div class="flex items-center gap-4 text-xs text-slate-500">
                    <Link href="/approvals" class="text-emerald-700 font-medium hover:underline">Approvals Inbox</Link>
                    <span>Timezone: <span class="font-mono text-slate-800">{{ user?.timezone ?? 'UTC' }}</span></span>
                </div>
            </header>

            <main class="flex-1 p-6">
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
        </div>
    </div>
</template>
