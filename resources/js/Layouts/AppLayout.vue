<script setup lang="ts">
import { computed, ref, watch, onMounted, onUnmounted } from "vue";
import { Link, router, usePage } from "@inertiajs/vue3";
import {
    Building2,
    Users,
    FileText,
    Wallet,
    CalendarCheck,
    Briefcase,
    GraduationCap,
    BarChart3,
    ShieldCheck,
    LogOut,
    ArrowUp,
    Globe,
    UserCheck,
    LayoutDashboard,
    Sliders,
    FileSearch,
    KeyRound,
    Inbox,
    Settings,
    Palette,
    Clock,
    Coins,
    Mail,
    Key,
    DatabaseBackup,
    ChevronDown,
    ChevronUp,
    Layers,
    Menu,
    X,
} from "@lucide/vue";
import { Button } from "@/components/ui/button";
import { Badge } from "@/components/ui/badge";
import {
    useSessionHistoryLock,
    markSessionLoggingOut,
} from "@/composables/useSessionHistoryLock";
import type { PageProps } from "@/types";

useSessionHistoryLock();

const page = usePage<
    PageProps & { platformSettings?: Record<string, string> }
>();
const user = computed(() => page.props.auth.user);
const cfg = computed(() => page.props.platformSettings ?? {});

type PortalMode = "admin" | "manager" | "ess";

const userRoles = computed<string[]>(
    () => (page.props.auth.user as { roles?: string[] } | null)?.roles ?? [],
);

const userPermissions = computed<string[]>(
    () =>
        (page.props.auth.user as { permissions?: string[] } | null)
            ?.permissions ?? [],
);

const isGlobalSuperAdmin = computed<boolean>(() =>
    userRoles.value.includes("global_super_admin"),
);

const hasPermission = (perm: string | string[]): boolean => {
    if (isGlobalSuperAdmin.value) return true;
    const list = Array.isArray(perm) ? perm : [perm];
    return list.some((p) => userPermissions.value.includes(p));
};

const canManageSettings = computed<boolean>(() =>
    hasPermission("settings.manage"),
);

const ADMIN_ROLES = [
    "global_super_admin",
    "global_hr_admin",
    "regional_hr_manager",
    "country_hr_manager",
    "branch_hr_manager",
    "payroll_admin",
    "finance_officer",
    "it_admin",
    "auditor",
];

const MANAGER_ROLES = ["department_manager", "reporting_manager"];

const canAccessAdminPortal = computed(() =>
    userRoles.value.some((r) => ADMIN_ROLES.includes(r)),
);

const canAccessManagerPortal = computed(
    () =>
        canAccessAdminPortal.value ||
        userRoles.value.some((r) => MANAGER_ROLES.includes(r)),
);

const isEssOnlyUser = computed(
    () => !canAccessAdminPortal.value && !canAccessManagerPortal.value,
);

const isManagerOnlyUser = computed(
    () => !canAccessAdminPortal.value && canAccessManagerPortal.value,
);

const isEssAllowedUrl = (url: string): boolean =>
    url.startsWith("/ess") ||
    url.startsWith("/auth/mfa") ||
    url.startsWith("/payroll/payslips/");

const resolveInitialPortal = (): PortalMode => {
    if (isEssOnlyUser.value) {
        return "ess";
    }
    if (page.url.startsWith("/dashboard") && canAccessAdminPortal.value) {
        return "admin";
    }
    if (page.url.startsWith("/ess")) {
        return "ess";
    }
    try {
        const saved = window.sessionStorage.getItem("hrms_active_portal");
        if (saved === "admin" && canAccessAdminPortal.value) {
            return "admin";
        }
        if (saved === "manager" && canAccessManagerPortal.value) {
            return "manager";
        }
        if (saved === "ess") {
            return "ess";
        }
    } catch {
        // Ignore storage restrictions
    }
    if (isManagerOnlyUser.value) {
        return "manager";
    }
    return "admin";
};

const activePortal = ref<PortalMode>(resolveInitialPortal());
const switchingPortal = ref(false);
const settingsMenuOpen = ref(page.url.startsWith("/administration/settings"));
const mobileMenuOpen = ref(false);

const closeMobileMenu = (): void => {
    mobileMenuOpen.value = false;
};

watch(mobileMenuOpen, (open) => {
    if (typeof document === "undefined") return;
    document.body.style.overflow = open ? "hidden" : "";
});

watch(activePortal, (mode) => {
    if (isEssOnlyUser.value && mode !== "ess") {
        activePortal.value = "ess";
        return;
    }
    if (isManagerOnlyUser.value && mode === "admin") {
        activePortal.value = "manager";
        return;
    }
    try {
        window.sessionStorage.setItem("hrms_active_portal", mode);
    } catch {
        // Ignore storage restrictions
    }
});

watch(
    [() => page.url, isEssOnlyUser, isManagerOnlyUser],
    ([url]) => {
        mobileMenuOpen.value = false;
        if (isEssOnlyUser.value) {
            activePortal.value = "ess";
            if (!isEssAllowedUrl(url)) {
                router.visit("/ess", { replace: true });
            }
            return;
        }
        if (isManagerOnlyUser.value && activePortal.value === "admin") {
            activePortal.value = "manager";
        }
        if (!switchingPortal.value) {
            if (url.startsWith("/dashboard") && canAccessAdminPortal.value) {
                activePortal.value = "admin";
            } else if (url.startsWith("/ess")) {
                activePortal.value = "ess";
            }
        }
        if (url.startsWith("/administration/settings")) {
            settingsMenuOpen.value = true;
        }
    },
    { immediate: true },
);

const selectPortal = (mode: PortalMode): void => {
    if (mode === "admin" && !canAccessAdminPortal.value) {
        return;
    }
    if (mode === "manager" && !canAccessManagerPortal.value) {
        return;
    }
    switchingPortal.value = true;
    activePortal.value = mode;
    try {
        window.sessionStorage.setItem("hrms_active_portal", mode);
    } catch {
        // Ignore storage restrictions
    }
    const finishSwitch = (): void => {
        switchingPortal.value = false;
    };
    if (mode === "ess" && !page.url.startsWith("/ess")) {
        router.visit("/ess", { onFinish: finishSwitch });
    } else if (mode === "manager" && page.url.startsWith("/ess")) {
        router.visit("/approvals", { onFinish: finishSwitch });
    } else if (mode === "admin" && page.url.startsWith("/ess")) {
        router.visit("/dashboard", { onFinish: finishSwitch });
    } else {
        switchingPortal.value = false;
    }
};

const settingsSubItems = [
    { label: "Command Dashboard", tab: "command-dashboard", icon: Layers },
    { label: "Branding & Theme", tab: "branding", icon: Palette },
    { label: "Org Chart", tab: "org_chart", icon: Building2 },
    { label: "Date & Timezone", tab: "datetime", icon: Clock },
    { label: "Currency & Rates", tab: "currency", icon: Coins },
    { label: "Forms & Certificates", tab: "forms", icon: FileText },
    { label: "Onboarding Packet", tab: "onboarding-packet", icon: FileText },
    { label: "Document Types", tab: "document-types", icon: FileText },
    { label: "Gender Options", tab: "gender-options", icon: Users },
    { label: "Emergency & Dependents", tab: "family-settings", icon: Users },
    {
        label: "Reference Types & Rules",
        tab: "reference-types",
        icon: Settings,
    },
    { label: "Milestone & Alerts", tab: "milestone-alerts", icon: Inbox },
    { label: "Email Templates", tab: "email-templates", icon: Mail },
    { label: "Pages & Pagination", tab: "pages", icon: Layers },
    { label: "Outgoing SMTP Mail", tab: "smtp", icon: Mail },
    { label: "Google & Microsoft SSO", tab: "sso", icon: ShieldCheck },
    { label: "API Keys & RBAC", tab: "api", icon: Key },
    { label: "Backup & Recovery", tab: "backup", icon: DatabaseBackup },
    { label: "Server & Upload Limits", tab: "server-limits", icon: Settings },
    { label: "Maintenance & Errors", tab: "maintenance", icon: ShieldCheck },
    { label: "Demo Sandbox", tab: "demo-sandbox", icon: UserCheck },
];

const canViewApprovals = computed(() =>
    hasPermission([
        "leave.approve",
        "attendance.approve",
        "expenses.approve.manager",
        "expenses.approve.finance",
        "payroll.approve",
        "workflows.manage",
        "employee.update",
    ]),
);

const navItems = computed(() => {
    const s = cfg.value;
    if (activePortal.value === "ess") {
        return [
            {
                label: "My Self-Service Hub",
                href: "/ess",
                icon: LayoutDashboard,
                enabled: true,
            },
            {
                label: "Leave & Attendance",
                href: "/leave-attendance",
                icon: CalendarCheck,
                enabled: hasPermission(["leave.view", "attendance.view"]),
            },
            {
                label: "Payslips & Compensation",
                href: "/payroll",
                icon: Wallet,
                enabled: hasPermission([
                    "compensation.view",
                    "payroll.process",
                ]),
            },
            {
                label: "Goals & Expense Claims",
                href: "/talent-expenses",
                icon: GraduationCap,
                enabled: hasPermission([
                    "performance.manage",
                    "training.manage",
                    "expenses.approve.manager",
                    "expenses.approve.finance",
                ]),
            },
            {
                label: "My Approvals & Alerts",
                href: "/approvals",
                icon: Inbox,
                enabled: canViewApprovals.value,
            },
            {
                label: "Two-Factor Security",
                href: "/auth/mfa/setup",
                icon: ShieldCheck,
                enabled: true,
            },
        ].filter((i) => i.enabled);
    }

    if (activePortal.value === "manager") {
        return [
            {
                label: "Unified Approvals Inbox",
                href: "/approvals",
                icon: Inbox,
                enabled: canViewApprovals.value,
            },
            {
                label: "Team Directory",
                href: "/employees",
                icon: Users,
                enabled: hasPermission("employee.view"),
            },
            {
                label: "Leave & Attendance",
                href: "/leave-attendance",
                icon: UserCheck,
                enabled: hasPermission(["leave.view", "attendance.view"]),
            },
            {
                label: "Hiring Pipeline",
                href: "/recruitment",
                icon: Briefcase,
                enabled: hasPermission("recruitment.manage"),
            },
            {
                label: "KPIs & Expenses",
                href: "/talent-expenses",
                icon: GraduationCap,
                enabled: hasPermission([
                    "performance.manage",
                    "training.manage",
                    "expenses.approve.manager",
                ]),
            },
            {
                label: "Team Reports",
                href: "/reports",
                icon: BarChart3,
                enabled: hasPermission("reports.view"),
            },
            {
                label: "Employee Self-Service (ESS)",
                href: "/ess",
                icon: LayoutDashboard,
                enabled: true,
            },
        ].filter((i) => i.enabled);
    }

    const items = [
        {
            label: "Command Dashboard",
            href: "/dashboard",
            icon: LayoutDashboard,
            enabled: canAccessAdminPortal.value,
        },
        {
            label: "Employee Self-Service (ESS)",
            href: "/ess",
            icon: UserCheck,
            enabled: (s.module_ess ?? "1") === "1",
        },
        {
            label: "Unified Approvals Inbox",
            href: "/approvals",
            icon: Inbox,
            enabled: canViewApprovals.value,
        },
        {
            label: s.label_organization ?? "Organization & Entities",
            href: "/organization",
            icon: Building2,
            enabled:
                (s.module_organization ?? "1") === "1" &&
                hasPermission("org.view"),
        },
        {
            label: "Org Chart & Hierarchy",
            href: "/organization/org-chart",
            icon: Building2,
            enabled:
                (s.module_organization ?? "1") === "1" &&
                hasPermission("org.view"),
        },
        {
            label: s.label_employees ?? "Employees, Docs & Banking",
            href: "/employees",
            icon: Users,
            enabled:
                (s.module_employees ?? "1") === "1" &&
                hasPermission("employee.view"),
        },
        {
            label: s.label_leave_attendance ?? "Leave & Attendance",
            href: "/leave-attendance",
            icon: CalendarCheck,
            enabled:
                (s.module_leave_attendance ?? "1") === "1" &&
                hasPermission(["leave.view", "attendance.view"]),
        },
        {
            label: s.label_payroll ?? "Compensation & Payroll",
            href: "/payroll",
            icon: Wallet,
            enabled:
                (s.module_payroll ?? "1") === "1" &&
                hasPermission(["compensation.view", "payroll.process"]),
        },
        {
            label: s.label_recruitment ?? "Recruitment & Lifecycle",
            href: "/recruitment",
            icon: Briefcase,
            enabled:
                (s.module_recruitment ?? "1") === "1" &&
                hasPermission("recruitment.manage"),
        },
        {
            label:
                s.label_talent_expenses ?? "Performance, Training & Expenses",
            href: "/talent-expenses",
            icon: GraduationCap,
            enabled:
                (s.module_talent_expenses ?? "1") === "1" &&
                hasPermission([
                    "performance.manage",
                    "training.manage",
                    "expenses.approve.manager",
                    "expenses.approve.finance",
                ]),
        },
        {
            label: s.label_reports ?? "Reports & Analytics",
            href: "/reports",
            icon: BarChart3,
            enabled:
                (s.module_reports ?? "1") === "1" &&
                hasPermission("reports.view"),
        },
        {
            label: "Users, Roles & Entity Scopes",
            href: "/administration/users",
            icon: KeyRound,
            enabled: hasPermission("rbac.manage"),
        },
        {
            label: s.label_workflows ?? "Workflows, Delegations & Fields",
            href: "/administration/config",
            icon: Sliders,
            enabled:
                (s.module_workflows ?? "1") === "1" &&
                hasPermission(["workflows.manage", "forms.manage"]),
        },
        {
            label: "Immutable Security & Audit",
            href: "/administration/audit",
            icon: FileSearch,
            enabled: hasPermission("audit.view"),
        },
        {
            label: "TOTP MFA Setup",
            href: "/auth/mfa/setup",
            icon: ShieldCheck,
            enabled: true,
        },
    ];

    return items.filter((i) => i.enabled);
});

const showBackToTop = ref(false);
const onWindowScroll = (): void => {
    showBackToTop.value = window.scrollY > 300;
};
const onWindowKeydown = (e: KeyboardEvent): void => {
    if (e.key === "Escape" && mobileMenuOpen.value) {
        closeMobileMenu();
    }
};
const onWindowResize = (): void => {
    if (window.innerWidth >= 1024 && mobileMenuOpen.value) {
        closeMobileMenu();
    }
};
const scrollToTop = (): void => {
    window.scrollTo({ top: 0, behavior: "smooth" });
};

onMounted(() => {
    window.addEventListener("scroll", onWindowScroll, { passive: true });
    window.addEventListener("keydown", onWindowKeydown);
    window.addEventListener("resize", onWindowResize, { passive: true });
});
onUnmounted(() => {
    window.removeEventListener("scroll", onWindowScroll);
    window.removeEventListener("keydown", onWindowKeydown);
    window.removeEventListener("resize", onWindowResize);
    if (typeof document !== "undefined") {
        document.body.style.overflow = "";
    }
});

const logout = (): void => {
    closeMobileMenu();
    if (typeof document !== "undefined") {
        document.body.style.overflow = "";
    }
    markSessionLoggingOut();
    try {
        window.sessionStorage.removeItem("hrms_active_portal");
    } catch {
        // Ignore storage restrictions
    }
    router.post("/logout", {}, { replace: true });
};
</script>

<template>
    <div
        class="min-h-[100dvh] w-full overflow-x-clip flex bg-slate-50 text-slate-900"
    >
        <!-- Mobile / Tablet Drawer Backdrop -->
        <Transition
            enter-active-class="transition-opacity duration-200 ease-out"
            enter-from-class="opacity-0"
            enter-to-class="opacity-100"
            leave-active-class="transition-opacity duration-150 ease-in"
            leave-from-class="opacity-100"
            leave-to-class="opacity-0"
        >
            <div
                v-if="mobileMenuOpen"
                class="fixed inset-0 z-40 bg-slate-900/55 backdrop-blur-[1px] lg:hidden"
                aria-hidden="true"
                @click="closeMobileMenu"
            />
        </Transition>

        <!-- Sidebar (Off-canvas drawer on < lg, sticky sidebar on >= lg) -->
        <aside
            class="fixed inset-y-0 left-0 z-50 w-72 max-w-[85vw] flex flex-col h-[100dvh] overflow-hidden shadow-2xl transition-transform duration-200 ease-out lg:sticky lg:top-0 lg:bottom-auto lg:left-auto lg:z-auto lg:w-60 xl:w-64 2xl:w-72 lg:max-w-none lg:h-screen lg:shrink-0 lg:shadow-none lg:translate-x-0"
            :class="mobileMenuOpen ? 'translate-x-0' : '-translate-x-full'"
            :style="{
                backgroundColor: cfg.sidebar_color || '#7d1c2f',
                color: cfg.sidebar_text_color || '#e2e8f0',
            }"
        >
            <div class="p-4 sm:p-5 border-b border-white/15 shrink-0">
                <div class="flex items-center justify-between gap-2">
                    <div class="flex items-center gap-2.5 min-w-0 flex-1">
                        <img
                            v-if="
                                cfg.logo_url && (cfg.show_logo ?? '1') === '1'
                            "
                            :src="cfg.logo_url"
                            alt="Logo"
                            :style="{
                                maxHeight: `${cfg.logo_max_height || 38}px`,
                                maxWidth: `${cfg.logo_max_width || 170}px`,
                            }"
                            class="rounded object-contain bg-white p-0.5 max-w-full shrink-0"
                        />
                        <Globe
                            v-else
                            class="w-6 h-6 shrink-0"
                            :style="{ color: cfg.accent_color || '#0284c7' }"
                        />
                        <div class="min-w-0">
                            <p
                                class="font-semibold text-sm tracking-tight text-white truncate"
                            >
                                {{ cfg.site_title || "Noor Staffing Group" }}
                            </p>
                            <p class="text-xs opacity-80 truncate">
                                {{ cfg.site_subtitle || "Enterprise HRMS" }}
                            </p>
                        </div>
                    </div>
                    <button
                        type="button"
                        aria-label="Close navigation menu"
                        class="lg:hidden shrink-0 rounded-md p-1.5 text-white/85 hover:text-white hover:bg-white/10 transition cursor-pointer"
                        @click="closeMobileMenu"
                    >
                        <X class="w-5 h-5" />
                    </button>
                </div>

                <div
                    v-if="!isEssOnlyUser"
                    class="mt-4 grid gap-1 bg-black/25 p-1 rounded-lg text-xs"
                    :class="
                        canAccessAdminPortal ? 'grid-cols-3' : 'grid-cols-2'
                    "
                >
                    <button
                        v-if="canAccessAdminPortal"
                        type="button"
                        class="py-1.5 rounded-md font-medium transition cursor-pointer"
                        :style="
                            activePortal === 'admin'
                                ? {
                                      backgroundColor:
                                          cfg.primary_color || '#0284c7',
                                      color: '#ffffff',
                                  }
                                : {}
                        "
                        @click="selectPortal('admin')"
                    >
                        Global HR
                    </button>
                    <button
                        v-if="canAccessManagerPortal"
                        type="button"
                        class="py-1.5 rounded-md font-medium transition cursor-pointer"
                        :style="
                            activePortal === 'manager'
                                ? {
                                      backgroundColor:
                                          cfg.primary_color || '#0284c7',
                                      color: '#ffffff',
                                  }
                                : {}
                        "
                        @click="selectPortal('manager')"
                    >
                        Manager
                    </button>
                    <button
                        type="button"
                        class="py-1.5 rounded-md font-medium transition cursor-pointer"
                        :style="
                            activePortal === 'ess'
                                ? {
                                      backgroundColor:
                                          cfg.primary_color || '#0284c7',
                                      color: '#ffffff',
                                  }
                                : {}
                        "
                        @click="selectPortal('ess')"
                    >
                        My ESS
                    </button>
                </div>
            </div>

            <nav
                class="flex-1 p-3 space-y-1 min-h-0 overflow-y-auto overscroll-contain scrollbar-thin"
            >
                <Link
                    v-for="item in navItems"
                    :key="item.label"
                    :href="item.href"
                    class="flex items-center gap-3 px-3 py-2.5 lg:py-2 rounded-md text-sm hover:bg-white/10 transition"
                    :style="
                        page.url === item.href
                            ? {
                                  backgroundColor:
                                      cfg.primary_color || '#0284c7',
                                  color: '#ffffff',
                              }
                            : {}
                    "
                    @click="closeMobileMenu"
                >
                    <component
                        :is="item.icon"
                        class="w-4 h-4 shrink-0 opacity-90"
                    />
                    <span class="truncate">{{ item.label }}</span>
                </Link>

                <!-- Collapsible Site Settings Sub-Menu (Admin Portal Only) -->
                <div
                    v-if="
                        activePortal === 'admin' &&
                        canAccessAdminPortal &&
                        canManageSettings
                    "
                    class="pt-2 border-t border-white/15"
                >
                    <button
                        type="button"
                        class="w-full flex items-center justify-between px-3 py-2.5 lg:py-2 rounded-md text-sm font-medium hover:bg-white/10 transition cursor-pointer"
                        :style="
                            page.url.startsWith('/administration/settings')
                                ? {
                                      backgroundColor:
                                          cfg.primary_color || '#0284c7',
                                      color: '#ffffff',
                                  }
                                : {}
                        "
                        @click="settingsMenuOpen = !settingsMenuOpen"
                    >
                        <span class="flex items-center gap-3">
                            <Settings class="w-4 h-4 shrink-0" />
                            <span>Site Settings</span>
                        </span>
                        <component
                            :is="settingsMenuOpen ? ChevronUp : ChevronDown"
                            class="w-4 h-4"
                        />
                    </button>

                    <div v-if="settingsMenuOpen" class="mt-1 space-y-0.5 pl-3">
                        <Link
                            v-for="sub in settingsSubItems"
                            :key="sub.tab"
                            :href="`/administration/settings?tab=${sub.tab}`"
                            class="flex items-center gap-2.5 px-3 py-2 lg:py-1.5 rounded-md text-xs hover:bg-white/10 transition"
                            :style="
                                page.url.includes(`tab=${sub.tab}`)
                                    ? {
                                          backgroundColor:
                                              cfg.primary_color || '#0284c7',
                                          color: '#ffffff',
                                          fontWeight: '600',
                                      }
                                    : {}
                            "
                            @click="closeMobileMenu"
                        >
                            <component
                                :is="sub.icon"
                                class="w-3.5 h-3.5 shrink-0"
                            />
                            <span class="truncate">{{ sub.label }}</span>
                        </Link>
                    </div>
                </div>
            </nav>

            <div
                class="p-4 pb-[max(1rem,env(safe-area-inset-bottom))] border-t border-white/15 space-y-3 shrink-0"
            >
                <div class="text-xs">
                    <p class="font-medium text-white truncate">
                        {{ user?.name }}
                    </p>
                    <p class="opacity-80 truncate">{{ user?.email }}</p>
                    <div class="mt-1.5 flex flex-wrap gap-1">
                        <Badge variant="secondary" class="text-[10px]">
                            {{
                                user?.has_global_scope
                                    ? "Global Scope"
                                    : "Entity Scoped"
                            }}
                        </Badge>
                        <Badge
                            :variant="
                                user?.mfa_enabled ? 'default' : 'destructive'
                            "
                            class="text-[10px]"
                        >
                            {{ user?.mfa_enabled ? "MFA Active" : "MFA Off" }}
                        </Badge>
                    </div>
                </div>
                <Button
                    variant="outline"
                    size="sm"
                    class="w-full text-slate-900 bg-white"
                    @click="logout"
                >
                    <LogOut class="w-4 h-4 mr-2" />
                    Sign Out
                </Button>
            </div>
        </aside>

        <div class="flex-1 min-w-0 flex flex-col overflow-x-clip">
            <header
                class="sticky top-0 z-30 lg:static min-h-14 bg-white/95 backdrop-blur-sm border-b border-slate-200 px-3 sm:px-6 py-2 flex flex-wrap items-center justify-between gap-2"
            >
                <div class="flex items-center gap-2.5 min-w-0 flex-1">
                    <button
                        type="button"
                        aria-label="Open navigation menu"
                        class="lg:hidden shrink-0 inline-flex items-center justify-center rounded-md border border-slate-200 bg-white p-2 text-slate-700 hover:bg-slate-100 active:scale-95 transition cursor-pointer"
                        @click="mobileMenuOpen = true"
                    >
                        <Menu class="w-5 h-5" />
                    </button>
                    <div
                        class="text-xs sm:text-sm text-slate-500 min-w-0 truncate"
                    >
                        <span class="hidden sm:inline">Active Portal: </span>
                        <span class="font-semibold text-slate-900">
                            {{
                                activePortal === "admin"
                                    ? "Global Administration Portal"
                                    : activePortal === "manager"
                                      ? "Manager Portal"
                                      : "Employee Self-Service Portal"
                            }}
                        </span>
                    </div>
                </div>
                <div
                    class="flex flex-wrap items-center gap-x-3 gap-y-1 text-[11px] sm:text-xs text-slate-500 shrink-0"
                >
                    <Link
                        v-if="canAccessAdminPortal && canManageSettings"
                        href="/administration/settings?tab=branding"
                        class="font-medium hover:underline whitespace-nowrap"
                        :style="{ color: cfg.primary_color || '#0284c7' }"
                        >Site Settings</Link
                    >
                    <Link
                        v-if="canViewApprovals"
                        href="/approvals"
                        class="font-medium hover:underline whitespace-nowrap"
                        :style="{ color: cfg.primary_color || '#0284c7' }"
                        >Approvals Inbox</Link
                    >
                    <span class="hidden sm:inline whitespace-nowrap"
                        >TZ:
                        <span class="font-mono text-slate-800">{{
                            cfg.default_timezone || user?.timezone || "UTC"
                        }}</span></span
                    >
                    <span class="hidden md:inline whitespace-nowrap"
                        >Prefix:
                        <span class="font-mono font-semibold text-slate-800">{{
                            cfg.org_prefix || "NSG"
                        }}</span></span
                    >
                </div>
            </header>

            <div
                v-if="cfg.ess_banner_text"
                class="bg-amber-50 border-b border-amber-200 px-3 sm:px-6 py-2 text-xs text-amber-900 font-medium break-words"
            >
                {{ cfg.ess_banner_text }}
            </div>

            <main
                class="flex-1 min-w-0 w-full max-w-full p-3 sm:p-4 lg:p-5 2xl:p-6 overflow-x-hidden"
            >
                <div
                    v-if="page.props.flash.success"
                    class="mb-4 rounded-md bg-emerald-50 border border-emerald-200 px-3 sm:px-4 py-3 text-xs sm:text-sm text-emerald-800 break-words"
                >
                    {{ page.props.flash.success }}
                </div>
                <div
                    v-if="page.props.flash.error"
                    class="mb-4 rounded-md bg-red-50 border border-red-200 px-3 sm:px-4 py-3 text-xs sm:text-sm text-red-800 break-words"
                >
                    {{ page.props.flash.error }}
                </div>

                <slot />
            </main>

            <footer
                class="border-t bg-white px-3 sm:px-6 py-3 pb-[max(0.75rem,env(safe-area-inset-bottom))] text-[11px] sm:text-xs text-slate-400 flex flex-wrap justify-between gap-2"
            >
                <span>{{
                    cfg.footer_text || "Enterprise Multi-Country HRMS"
                }}</span>
                <span
                    >Format: {{ cfg.date_format || "Y-m-d" }} · Pagination:
                    {{ cfg.per_page || "15" }} rows/page</span
                >
            </footer>
            <Transition
                enter-active-class="transition duration-200 ease-out"
                enter-from-class="opacity-0 translate-y-2"
                enter-to-class="opacity-100 translate-y-0"
                leave-active-class="transition duration-150 ease-in"
                leave-from-class="opacity-100 translate-y-0"
                leave-to-class="opacity-0 translate-y-2"
            >
                <button
                    v-if="showBackToTop && !mobileMenuOpen"
                    type="button"
                    aria-label="Back to top"
                    title="Back to top"
                    class="fixed bottom-5 right-5 z-30 h-10 w-10 rounded-full shadow-lg border border-white/20 text-white flex items-center justify-center hover:brightness-110 active:scale-95 transition cursor-pointer"
                    :style="{ backgroundColor: cfg.primary_color || '#0284c7' }"
                    @click="scrollToTop"
                >
                    <ArrowUp class="w-5 h-5" />
                </button>
            </Transition>
        </div>
    </div>
</template>
