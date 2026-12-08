<script setup lang="ts">
import { computed, ref } from 'vue';
import { Link, router, usePage } from '@inertiajs/vue3';
import {
    Building2,
    Users,
    FileText,
    Landmark,
    Wallet,
    CalendarCheck,
    Clock,
    Briefcase,
    Award,
    GraduationCap,
    Receipt,
    BarChart3,
    ShieldCheck,
    LogOut,
    Globe,
    UserCheck,
    LayoutDashboard,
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
            { label: 'My Workspace', href: '/dashboard', icon: LayoutDashboard },
            { label: 'My Profile & Docs', href: '/dashboard', icon: FileText },
            { label: 'Leave & Attendance', href: '/dashboard', icon: CalendarCheck },
            { label: 'Payslips & Tax', href: '/dashboard', icon: Wallet },
            { label: 'Bank Details', href: '/dashboard', icon: Landmark },
            { label: 'Expense Claims', href: '/dashboard', icon: Receipt },
        ];
    }

    if (activePortal.value === 'manager') {
        return [
            { label: 'Team Overview', href: '/dashboard', icon: Users },
            { label: 'Approvals Inbox', href: '/dashboard', icon: UserCheck },
            { label: 'Team Leave Calendar', href: '/dashboard', icon: CalendarCheck },
            { label: 'Attendance & Overtime', href: '/dashboard', icon: Clock },
            { label: 'Performance Reviews', href: '/dashboard', icon: Award },
        ];
    }

    return [
        { label: 'Command Dashboard', href: '/dashboard', icon: LayoutDashboard },
        { label: 'Organization & Entities', href: '/dashboard', icon: Building2 },
        { label: 'Employee Directory', href: '/dashboard', icon: Users },
        { label: 'Documents & Visas', href: '/dashboard', icon: FileText },
        { label: 'Banking & Payments', href: '/dashboard', icon: Landmark },
        { label: 'Payroll & Statutory', href: '/dashboard', icon: Wallet },
        { label: 'Leave & Attendance', href: '/dashboard', icon: CalendarCheck },
        { label: 'Recruitment & Onboarding', href: '/dashboard', icon: Briefcase },
        { label: 'Performance & Training', href: '/dashboard', icon: GraduationCap },
        { label: 'Expenses', href: '/dashboard', icon: Receipt },
        { label: 'Reports & Analytics', href: '/dashboard', icon: BarChart3 },
        { label: 'Security, MFA & Audit', href: '/auth/mfa/setup', icon: ShieldCheck },
    ];
});

const logout = (): void => {
    router.post('/logout');
};
</script>

<template>
    <div class="min-h-screen flex bg-slate-50 text-slate-900">
        <!-- Sidebar -->
        <aside class="w-72 bg-slate-900 text-slate-100 flex flex-col shrink-0">
            <div class="p-5 border-b border-slate-800">
                <div class="flex items-center gap-2.5">
                    <Globe class="w-6 h-6 text-emerald-400" />
                    <div>
                        <p class="font-semibold text-sm tracking-tight">Noor Staffing Group</p>
                        <p class="text-xs text-slate-400">Enterprise HRMS</p>
                    </div>
                </div>

                <!-- 3-Portal Switcher (Section 6) -->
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

        <!-- Main Content -->
        <div class="flex-1 flex flex-col min-w-0">
            <header class="h-14 bg-white border-b border-slate-200 px-6 flex items-center justify-between">
                <div class="text-sm text-slate-500">
                    Active Portal:
                    <span class="font-semibold text-slate-900 capitalize">
                        {{ activePortal === 'admin' ? 'Global Administration Portal' : activePortal === 'manager' ? 'Manager Portal' : 'Employee Self-Service Portal' }}
                    </span>
                </div>
                <div class="text-xs text-slate-500">
                    Timezone: <span class="font-mono text-slate-800">{{ user?.timezone ?? 'UTC' }}</span>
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
