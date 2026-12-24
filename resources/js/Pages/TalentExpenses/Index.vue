<script setup lang="ts">
import { computed, ref , watch } from "vue";
import { Link, router, useForm , usePage } from "@inertiajs/vue3";
import { Search } from "@lucide/vue";
import AppLayout from "@/Layouts/AppLayout.vue";
import ModuleSectionSwitcher from "@/components/ModuleSectionSwitcher.vue";
import SearchableSelect from "@/components/SearchableSelect.vue";
import { Button } from "@/components/ui/button";
import { Input } from "@/components/ui/input";
import {
    Card,
    CardContent,
    CardDescription,
    CardHeader,
    CardTitle,
} from "@/components/ui/card";
import { Badge } from "@/components/ui/badge";

interface Paginated<T> {
    data: T[];
    current_page: number;
    last_page: number;
    total: number;
    links: Array<{ url: string | null; label: string; active: boolean }>;
}

const props = defineProps<{
    employments: Array<{
        id: number;
        employee_number: string;
        first_name: string;
        last_name: string | null;
    }>;
    expenseCategories: Array<{ id: number; code: string; name: string }>;
    reviewCycles: Array<{
        id: number;
        name: string;
        period_start_date: string;
        period_end_date: string;
        status: string;
    }>;
    reviews: Array<{
        id: number;
        uuid: string;
        cycle_name: string;
        employee_number: string;
        first_name: string;
        final_rating: string | null;
        status: string;
    }>;
    goals: Array<{
        id: number;
        employee_number: string;
        first_name: string;
        title: string;
        weight_percentage: string;
    }>;
    pips: Array<{
        id: number;
        uuid: string;
        employee_number: string;
        first_name: string;
        title: string;
        start_date: string;
        end_date: string;
        status: string;
    }>;
    devPlans: Array<{
        id: number;
        uuid: string;
        employee_number: string;
        first_name: string;
        target_role_or_skill: string;
        status: string;
    }>;
    employeeSkills: Array<{
        id: number;
        employee_number: string;
        first_name: string;
        skill_code: string;
        skill_name: string;
        category: string;
        proficiency_level: number;
    }>;
    courses: Paginated<{
        id: number;
        code: string;
        title: string;
        duration_hours: string;
        is_mandatory: boolean;
    }>;
    sessions: Array<{ id: number; course_title: string; start_utc: string }>;
    certifications: Array<{
        id: number;
        employee_number: string;
        first_name: string;
        certification_name: string;
        issuing_authority: string;
        expiry_date: string | null;
    }>;
    claims: Paginated<{
        id: number;
        uuid: string;
        claim_number: string;
        employee_number: string;
        first_name: string;
        title: string;
        total_claimed_amount: string;
        total_approved_amount: string | null;
        currency_code: string;
        status: string;
    }>;
}>();

const activeSection = ref("training");

const employmentOptions = computed(() =>
    props.employments.map((e) => ({
        value: e.id,
        label: `${e.employee_number} — ${e.first_name} ${e.last_name ?? ""}`.trim(),
    })),
);

const sessionOptions = computed(() =>
    props.sessions.map((s) => ({
        value: s.id,
        label: s.course_title,
        sublabel: s.start_utc,
    })),
);

const _cfgPage = usePage<{ platformSettings?: Record<string, string> }>();
const _cfg = computed(() => _cfgPage.props.platformSettings ?? {});
const _rawSections = computed(() => [
    {
        key: "training",
        label: "Training Courses & Enrolments",
        count: props.courses.total,
    },
    {
        key: "certifications",
        label: "Certifications & Skills Matrix",
        count: props.certifications.length + props.employeeSkills.length,
    },
    {
        key: "appraisals",
        label: "Appraisal Cycles & Ratings",
        count: props.reviews.length,
    },
    {
        key: "kpis_pips",
        label: "KPIs, PIPs & Development Plans",
        count: props.goals.length + props.pips.length,
    },
    {
        key: "expenses",
        label: "Expense Claims & Reimbursements",
        count: props.claims.total,
    },
]);
const sections = computed(() => _rawSections.value.filter((item) => {
    const req: string[] = [];
    if (req.includes(item.key)) return true;
    return (_cfg.value['talent_tab_' + item.key] ?? '1') === '1';
}));
watch(sections, (list) => {
    if (list.length > 0 && !list.some((item) => item.key === activeSection.value)) {
        activeSection.value = list[0].key;
    }
}, { immediate: true });

// Search filters
const courseSearch = ref("");
const filteredCourses = computed(() => {
    const q = courseSearch.value.trim().toLowerCase();
    if (!q) return props.courses.data;
    return props.courses.data.filter(
        (c) =>
            c.code.toLowerCase().includes(q) ||
            c.title.toLowerCase().includes(q),
    );
});

const claimSearch = ref("");
const filteredClaims = computed(() => {
    const q = claimSearch.value.trim().toLowerCase();
    if (!q) return props.claims.data;
    return props.claims.data.filter(
        (c) =>
            c.claim_number.toLowerCase().includes(q) ||
            c.first_name.toLowerCase().includes(q) ||
            c.title.toLowerCase().includes(q),
    );
});

const editingCourseId = ref<number | null>(null);
const editCourseCode = ref("");
const editCourseTitle = ref("");
const editCourseHours = ref("4");

const reviewRatings = ref<Record<string, { self: number; manager: number }>>(
    Object.fromEntries(
        props.reviews.map((r) => [r.uuid, { self: 4.5, manager: 4.5 }]),
    ),
);

const cycleForm = useForm({
    name: "2026 Annual Appraisal Cycle",
    period_start_date: "2026-01-01",
    period_end_date: "2026-12-31",
});
const goalForm = useForm({
    employment_id: props.employments[0]?.id ?? "",
    title: "99.95% System Uptime SLA",
    weight_percentage: 40,
    due_date: "2026-12-31",
});
const pipForm = useForm({
    employment_id: props.employments[0]?.id ?? "",
    title: "60-Day Delivery & Quality PIP",
    improvement_areas: "Code review turnaround & test coverage",
    success_criteria: "Zero Sev-1 regressions and 100% PR SLA",
    start_date: "2026-12-01",
    end_date: "2027-01-31",
});
const devPlanForm = useForm({
    employment_id: props.employments[0]?.id ?? "",
    target_role_or_skill: "Staff Engineering Lead",
    action_plan: "Lead cross-entity architecture guild & mentor 3 engineers",
    target_date: "2027-06-30",
});
const skillForm = useForm({
    employment_id: props.employments[0]?.id ?? "",
    skill_code: "LARAVEL",
    skill_name: "Laravel & Distributed Systems",
    category: "Backend Architecture",
    proficiency_level: 5,
});
const courseForm = useForm({
    code: "",
    title: "",
    duration_hours: 4,
    is_mandatory: true,
    start_utc: "2026-12-18 10:00:00",
    end_utc: "2026-12-18 14:00:00",
});

// Multi-select employees for Training Enrollment
const selectedEnrollEmployeeIds = ref<Array<string | number>>(
    props.employments[0]?.id ? [props.employments[0].id] : [],
);
const savingMultiEnroll = ref(false);
const enrollForm = useForm({
    training_session_id: props.sessions[0]?.id ?? "",
    employment_id: props.employments[0]?.id ?? "",
});

const submitSelectedEnrollments = (): void => {
    const ids = selectedEnrollEmployeeIds.value
        .map(Number)
        .filter((id) => id > 0);
    if (ids.length === 0 || !enrollForm.training_session_id) return;
    if (ids.length === 1) {
        enrollForm.employment_id = ids[0];
        enrollForm.post("/talent-expenses/enrollments");
        return;
    }
    savingMultiEnroll.value = true;
    const next = (idx: number): void => {
        if (idx >= ids.length) {
            savingMultiEnroll.value = false;
            return;
        }
        router.post(
            "/talent-expenses/enrollments",
            {
                training_session_id: enrollForm.training_session_id,
                employment_id: ids[idx],
            },
            { preserveScroll: true, onFinish: () => next(idx + 1) },
        );
    };
    next(0);
};

const certForm = useForm({
    employment_id: props.employments[0]?.id ?? "",
    certification_name: "",
    issuing_authority: "",
    issued_date: "2026-06-01",
    expiry_date: "2027-06-01",
});
const claimForm = useForm<{
    employment_id: number | string;
    title: string;
    expense_category_id: number | string;
    expense_date: string;
    description: string;
    claimed_amount: number;
    second_description: string;
    second_amount: number;
    receipt: File | null;
}>({
    employment_id: props.employments[0]?.id ?? "",
    title: "Client On-Site Travel & Meals",
    expense_category_id: props.expenseCategories[0]?.id ?? "",
    expense_date: "2026-12-10",
    description: "Flight & Airport Transfer",
    claimed_amount: 320,
    second_description: "",
    second_amount: 0,
    receipt: null,
});
</script>

<template>
    <AppLayout>
        <div class="space-y-5">
            <div>
                <h1 class="text-2xl font-bold tracking-tight text-slate-900">
                    Performance, Training & Expenses Management
                </h1>
                <p class="text-sm text-slate-500">
                    Use the dropdown selector to switch cleanly between
                    Training, Certifications/Skills, Appraisals, KPIs/PIPs, and
                    Expenses.
                </p>
            </div>

            <ModuleSectionSwitcher
                v-model="activeSection"
                title="Select Talent / Training / Expense Module"
                :sections="sections"
            />

            <!-- 1. TRAINING COURSES & ENROLMENTS (MULTI-SELECT EMPLOYEES) -->
            <Card v-if="activeSection === 'training'">
                <CardHeader
                    class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-2"
                >
                    <div>
                        <CardTitle class="text-base"
                            >Training Programmes & Course Enrolment ({{
                                courses.total
                            }})</CardTitle
                        >
                        <CardDescription
                            >Page {{ courses.current_page }} of
                            {{ courses.last_page }} · Newly published courses
                            appear immediately in the table
                            below.</CardDescription
                        >
                    </div>
                    <div class="relative w-64">
                        <Search
                            class="w-3.5 h-3.5 text-slate-400 absolute left-2.5 top-2"
                        />
                        <Input
                            v-model="courseSearch"
                            placeholder="Search courses..."
                            class="pl-8 h-8 text-xs"
                        />
                    </div>
                </CardHeader>
                <CardContent class="space-y-4">
                    <div
                        class="grid grid-cols-1 lg:grid-cols-2 gap-4 border-b pb-4"
                    >
                        <form
                            class="space-y-2"
                            @submit.prevent="
                                courseForm.post('/talent-expenses/courses', {
                                    onSuccess: () =>
                                        courseForm.reset('code', 'title'),
                                })
                            "
                        >
                            <p class="text-xs font-semibold text-slate-700">
                                1. Publish New Training Course & Session
                            </p>
                            <div class="grid grid-cols-1 sm:grid-cols-3 gap-2">
                                <Input
                                    v-model="courseForm.code"
                                    placeholder="Code (SEC-101)"
                                    required
                                />
                                <Input
                                    v-model="courseForm.title"
                                    placeholder="Course Title"
                                    class="col-span-2"
                                    required
                                />
                            </div>
                            <div class="grid grid-cols-1 sm:grid-cols-3 gap-2">
                                <Input
                                    v-model="courseForm.duration_hours"
                                    type="number"
                                    step="0.5"
                                    placeholder="Hours"
                                    required
                                />
                                <Input
                                    v-model="courseForm.start_utc"
                                    placeholder="YYYY-MM-DD HH:MM:SS"
                                    required
                                />
                                <Button type="submit">Publish Course</Button>
                            </div>
                        </form>

                        <form
                            class="space-y-2"
                            @submit.prevent="submitSelectedEnrollments"
                        >
                            <p class="text-xs font-semibold text-slate-700">
                                2. Enroll Employee(s) in Training Session
                                (Single or Multi-Select)
                            </p>
                            <SearchableSelect
                                v-model="enrollForm.training_session_id"
                                :options="sessionOptions"
                                placeholder="Search training session..."
                            />
                            <div class="flex gap-2 items-start">
                                <div class="flex-1">
                                    <SearchableSelect
                                        v-model="selectedEnrollEmployeeIds"
                                        :options="employmentOptions"
                                        multiple
                                        placeholder="Search & select 1 or more employees..."
                                    />
                                </div>
                                <Button
                                    type="submit"
                                    variant="secondary"
                                    :disabled="
                                        sessions.length === 0 ||
                                        selectedEnrollEmployeeIds.length ===
                                            0 ||
                                        savingMultiEnroll
                                    "
                                >
                                    {{
                                        savingMultiEnroll
                                            ? "Enrolling..."
                                            : `Enroll (${selectedEnrollEmployeeIds.length})`
                                    }}
                                </Button>
                            </div>
                        </form>
                    </div>

                    <div class="overflow-x-auto">
                        <table class="w-full text-left text-xs">
                            <thead class="border-b bg-slate-50 text-slate-600">
                                <tr>
                                    <th class="p-2.5">Course Code</th>
                                    <th class="p-2.5">Title</th>
                                    <th class="p-2.5">Duration (Hrs)</th>
                                    <th class="p-2.5 text-right">Actions</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y">
                                <tr v-for="c in filteredCourses" :key="c.id">
                                    <td class="p-2.5 font-mono font-semibold">
                                        <Input
                                            v-if="editingCourseId === c.id"
                                            v-model="editCourseCode"
                                            class="h-7 text-xs"
                                        />
                                        <span v-else>{{ c.code }}</span>
                                    </td>
                                    <td class="p-2.5">
                                        <Input
                                            v-if="editingCourseId === c.id"
                                            v-model="editCourseTitle"
                                            class="h-7 text-xs"
                                        />
                                        <span v-else>{{ c.title }}</span>
                                    </td>
                                    <td class="p-2.5">
                                        <Input
                                            v-if="editingCourseId === c.id"
                                            v-model="editCourseHours"
                                            type="number"
                                            step="0.5"
                                            class="h-7 w-20 text-xs"
                                        />
                                        <span v-else
                                            >{{ c.duration_hours }}h</span
                                        >
                                    </td>
                                    <td class="p-2.5 text-right space-x-2">
                                        <template
                                            v-if="editingCourseId === c.id"
                                        >
                                            <Button
                                                size="sm"
                                                @click="
                                                    router.patch(
                                                        `/talent-expenses/courses/${c.id}`,
                                                        {
                                                            code: editCourseCode,
                                                            title: editCourseTitle,
                                                            duration_hours:
                                                                editCourseHours,
                                                        },
                                                        {
                                                            onSuccess: () => {
                                                                editingCourseId =
                                                                    null;
                                                            },
                                                        },
                                                    )
                                                "
                                                >Save</Button
                                            >
                                            <Button
                                                size="sm"
                                                variant="ghost"
                                                @click="editingCourseId = null"
                                                >Cancel</Button
                                            >
                                        </template>
                                        <template v-else>
                                            <button
                                                type="button"
                                                class="text-emerald-700 font-medium underline"
                                                @click="
                                                    () => {
                                                        editingCourseId = c.id;
                                                        editCourseCode = c.code;
                                                        editCourseTitle =
                                                            c.title;
                                                        editCourseHours =
                                                            String(
                                                                c.duration_hours,
                                                            );
                                                    }
                                                "
                                            >
                                                Edit
                                            </button>
                                            <button
                                                type="button"
                                                class="text-red-600 font-medium underline"
                                                @click="
                                                    router.delete(
                                                        `/talent-expenses/courses/${c.id}`,
                                                    )
                                                "
                                            >
                                                Delete
                                            </button>
                                        </template>
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                    </div>

                    <div
                        v-if="courses.last_page > 1"
                        class="flex flex-wrap gap-1 pt-2 text-xs"
                    >
                        <template v-for="(lnk, i) in courses.links" :key="i">
                            <Link
                                v-if="lnk.url"
                                :href="lnk.url"
                                class="px-2.5 py-1 rounded border"
                                :class="
                                    lnk.active
                                        ? 'bg-slate-900 text-white'
                                        : 'bg-white'
                                "
                                v-html="lnk.label"
                            />
                        </template>
                    </div>
                </CardContent>
            </Card>

            <!-- 2. CERTIFICATIONS & SKILLS MATRIX -->
            <Card v-if="activeSection === 'certifications'">
                <CardHeader
                    ><CardTitle class="text-base"
                        >Employee Certifications ({{ certifications.length }}) &
                        Skills Matrix ({{ employeeSkills.length }})</CardTitle
                    ></CardHeader
                >
                <CardContent class="space-y-4 text-xs">
                    <div
                        class="grid grid-cols-1 lg:grid-cols-2 gap-4 border-b pb-4"
                    >
                        <form
                            class="space-y-2"
                            @submit.prevent="
                                certForm.post(
                                    '/talent-expenses/certifications',
                                    {
                                        onSuccess: () =>
                                            certForm.reset(
                                                'certification_name',
                                                'issuing_authority',
                                            ),
                                    },
                                )
                            "
                        >
                            <p class="font-semibold text-slate-700">
                                Log Employee Certification
                            </p>
                            <SearchableSelect
                                v-model="certForm.employment_id"
                                :options="employmentOptions"
                                placeholder="Search employee..."
                            />
                            <div class="grid grid-cols-1 sm:grid-cols-2 gap-2">
                                <Input
                                    v-model="certForm.certification_name"
                                    placeholder="AWS Solutions Architect"
                                    required
                                />
                                <Input
                                    v-model="certForm.issuing_authority"
                                    placeholder="Issuing Authority"
                                    required
                                />
                            </div>
                            <Button type="submit" size="sm"
                                >Log Certification</Button
                            >
                        </form>

                        <form
                            class="space-y-2"
                            @submit.prevent="
                                skillForm.post('/talent-expenses/skills')
                            "
                        >
                            <p class="font-semibold text-slate-700">
                                Log Skills Matrix Proficiency (1–5)
                            </p>
                            <SearchableSelect
                                v-model="skillForm.employment_id"
                                :options="employmentOptions"
                                placeholder="Search employee..."
                            />
                            <div class="grid grid-cols-1 sm:grid-cols-3 gap-1.5">
                                <Input
                                    v-model="skillForm.skill_code"
                                    placeholder="LARAVEL"
                                    required
                                />
                                <Input
                                    v-model="skillForm.skill_name"
                                    placeholder="Skill Name"
                                    required
                                />
                                <Input
                                    v-model="skillForm.proficiency_level"
                                    type="number"
                                    min="1"
                                    max="5"
                                    required
                                />
                            </div>
                            <Button type="submit" size="sm" variant="secondary"
                                >Save Skill Level</Button
                            >
                        </form>
                    </div>

                    <div class="grid grid-cols-1 md:grid-cols-2 gap-3">
                        <div class="space-y-1.5">
                            <p class="font-semibold text-slate-800">
                                Recorded Certifications
                            </p>
                            <div
                                v-for="cert in certifications"
                                :key="cert.id"
                                class="p-2 rounded bg-slate-50 border flex justify-between items-center"
                            >
                                <span
                                    ><strong>{{ cert.first_name }}</strong
                                    >: {{ cert.certification_name }} ({{
                                        cert.issuing_authority
                                    }})</span
                                >
                                <button
                                    type="button"
                                    class="text-red-600 underline"
                                    @click="
                                        router.delete(
                                            `/talent-expenses/certifications/${cert.id}`,
                                        )
                                    "
                                >
                                    Delete
                                </button>
                            </div>
                        </div>
                        <div class="space-y-1.5">
                            <p class="font-semibold text-slate-800">
                                Verified Employee Skills
                            </p>
                            <div
                                v-for="sk in employeeSkills"
                                :key="sk.id"
                                class="p-2 rounded bg-slate-50 border flex justify-between items-center"
                            >
                                <span
                                    ><strong>{{ sk.first_name }}</strong> ·
                                    {{ sk.skill_name }} (Lvl
                                    {{ sk.proficiency_level }}/5)</span
                                >
                                <button
                                    type="button"
                                    class="text-red-600 underline"
                                    @click="
                                        router.delete(
                                            `/talent-expenses/skills/${sk.id}`,
                                        )
                                    "
                                >
                                    Delete
                                </button>
                            </div>
                        </div>
                    </div>
                </CardContent>
            </Card>

            <!-- 3. APPRAISAL CYCLES & RATINGS -->
            <Card v-if="activeSection === 'appraisals'">
                <CardHeader
                    ><CardTitle class="text-base"
                        >Performance Appraisal Cycles & Evaluations ({{
                            reviews.length
                        }})</CardTitle
                    ></CardHeader
                >
                <CardContent class="space-y-4 text-xs">
                    <form
                        class="flex flex-col sm:flex-row gap-2 border-b pb-4"
                        @submit.prevent="
                            cycleForm.post('/talent-expenses/review-cycles')
                        "
                    >
                        <Input
                            v-model="cycleForm.name"
                            placeholder="Appraisal Cycle Name"
                            required
                        />
                        <Input
                            v-model="cycleForm.period_start_date"
                            type="date"
                            required
                        />
                        <Input
                            v-model="cycleForm.period_end_date"
                            type="date"
                            required
                        />
                        <Button type="submit">Launch Appraisal Cycle</Button>
                    </form>

                    <div class="space-y-2">
                        <div
                            v-for="rev in reviews"
                            :key="rev.uuid"
                            class="p-2.5 rounded bg-slate-50 border flex flex-wrap items-center justify-between gap-2"
                        >
                            <div>
                                <p class="font-semibold">
                                    {{ rev.first_name }} ({{
                                        rev.employee_number
                                    }}) · {{ rev.cycle_name }}
                                </p>
                                <p class="text-slate-500">
                                    Status: {{ rev.status }} · Final Score:
                                    <strong>{{
                                        rev.final_rating ?? "Pending"
                                    }}</strong>
                                </p>
                            </div>
                            <div class="flex items-center gap-1.5">
                                <input
                                    v-if="reviewRatings[rev.uuid]"
                                    v-model.number="
                                        reviewRatings[rev.uuid].self
                                    "
                                    type="number"
                                    step="0.1"
                                    min="1"
                                    max="5"
                                    class="w-14 rounded border px-1.5 py-1"
                                />
                                <input
                                    v-if="reviewRatings[rev.uuid]"
                                    v-model.number="
                                        reviewRatings[rev.uuid].manager
                                    "
                                    type="number"
                                    step="0.1"
                                    min="1"
                                    max="5"
                                    class="w-14 rounded border px-1.5 py-1"
                                />
                                <Button
                                    size="sm"
                                    variant="outline"
                                    @click="
                                        router.post(
                                            `/talent-expenses/reviews/${rev.uuid}/rate`,
                                            {
                                                self_rating:
                                                    reviewRatings[rev.uuid]
                                                        ?.self ?? 4.5,
                                                manager_rating:
                                                    reviewRatings[rev.uuid]
                                                        ?.manager ?? 4.5,
                                            },
                                        )
                                    "
                                >
                                    Submit Rating
                                </Button>
                            </div>
                        </div>
                    </div>
                </CardContent>
            </Card>

            <!-- 4. KPIS, PIPS & DEVELOPMENT PLANS -->
            <Card v-if="activeSection === 'kpis_pips'">
                <CardHeader
                    ><CardTitle class="text-base"
                        >KPI Goals ({{ goals.length }}), PIPs ({{
                            pips.length
                        }}) & Development Plans ({{
                            devPlans.length
                        }})</CardTitle
                    ></CardHeader
                >
                <CardContent class="space-y-4 text-xs">
                    <div
                        class="grid grid-cols-1 lg:grid-cols-3 gap-4 border-b pb-4"
                    >
                        <form
                            class="space-y-2"
                            @submit.prevent="
                                goalForm.post('/talent-expenses/goals')
                            "
                        >
                            <p class="font-semibold text-slate-700">
                                Assign KPI Goal
                            </p>
                            <SearchableSelect
                                v-model="goalForm.employment_id"
                                :options="employmentOptions"
                                placeholder="Search employee..."
                            />
                            <Input
                                v-model="goalForm.title"
                                placeholder="KPI Goal Title"
                                required
                            />
                            <Button type="submit" size="sm">Assign KPI</Button>
                        </form>

                        <form
                            class="space-y-2"
                            @submit.prevent="
                                pipForm.post('/talent-expenses/pips')
                            "
                        >
                            <p class="font-semibold text-slate-700">
                                Create PIP
                            </p>
                            <SearchableSelect
                                v-model="pipForm.employment_id"
                                :options="employmentOptions"
                                placeholder="Search employee..."
                            />
                            <Input
                                v-model="pipForm.title"
                                placeholder="PIP Title"
                                required
                            />
                            <Button
                                type="submit"
                                size="sm"
                                variant="destructive"
                                >Create PIP</Button
                            >
                        </form>

                        <form
                            class="space-y-2"
                            @submit.prevent="
                                devPlanForm.post(
                                    '/talent-expenses/development-plans',
                                )
                            "
                        >
                            <p class="font-semibold text-slate-700">
                                Development Plan
                            </p>
                            <SearchableSelect
                                v-model="devPlanForm.employment_id"
                                :options="employmentOptions"
                                placeholder="Search employee..."
                            />
                            <Input
                                v-model="devPlanForm.target_role_or_skill"
                                placeholder="Target Role / Skill"
                                required
                            />
                            <Button type="submit" size="sm" variant="secondary"
                                >Save Plan</Button
                            >
                        </form>
                    </div>

                    <div class="space-y-1.5">
                        <div
                            v-for="g in goals"
                            :key="g.id"
                            class="p-2 rounded bg-slate-50 border flex justify-between items-center"
                        >
                            <span
                                >KPI: <strong>{{ g.first_name }}</strong> —
                                {{ g.title }} ({{ g.weight_percentage }}%)</span
                            >
                            <button
                                type="button"
                                class="text-red-600 underline"
                                @click="
                                    router.delete(
                                        `/talent-expenses/goals/${g.id}`,
                                    )
                                "
                            >
                                Delete
                            </button>
                        </div>
                        <div
                            v-for="pip in pips"
                            :key="pip.uuid"
                            class="p-2 rounded bg-red-50/50 border flex justify-between items-center"
                        >
                            <span
                                >PIP: <strong>{{ pip.first_name }}</strong> —
                                {{ pip.title }}</span
                            >
                            <button
                                type="button"
                                class="text-red-600 underline"
                                @click="
                                    router.delete(
                                        `/talent-expenses/pips/${pip.uuid}`,
                                    )
                                "
                            >
                                Delete
                            </button>
                        </div>
                        <div
                            v-for="dp in devPlans"
                            :key="dp.uuid"
                            class="p-2 rounded bg-emerald-50/50 border flex justify-between items-center"
                        >
                            <span
                                >Dev Plan:
                                <strong>{{ dp.first_name }}</strong> →
                                {{ dp.target_role_or_skill }}</span
                            >
                            <button
                                type="button"
                                class="text-red-600 underline"
                                @click="
                                    router.delete(
                                        `/talent-expenses/development-plans/${dp.uuid}`,
                                    )
                                "
                            >
                                Delete
                            </button>
                        </div>
                    </div>
                </CardContent>
            </Card>

            <!-- 5. EXPENSE CLAIMS & REIMBURSEMENTS -->
            <Card v-if="activeSection === 'expenses'">
                <CardHeader
                    class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-2"
                >
                    <div>
                        <CardTitle class="text-base"
                            >Expense Claims, Receipt Uploads & Reimbursements
                            ({{ claims.total }})</CardTitle
                        >
                        <CardDescription
                            >Page {{ claims.current_page }} of
                            {{ claims.last_page }}</CardDescription
                        >
                    </div>
                    <div class="relative w-64">
                        <Search
                            class="w-3.5 h-3.5 text-slate-400 absolute left-2.5 top-2"
                        />
                        <Input
                            v-model="claimSearch"
                            placeholder="Search claims or employee..."
                            class="pl-8 h-8 text-xs"
                        />
                    </div>
                </CardHeader>
                <CardContent class="space-y-4 text-xs">
                    <form
                        class="grid grid-cols-1 md:grid-cols-12 gap-2 border-b pb-4 items-center"
                        @submit.prevent="
                            claimForm.post('/talent-expenses/claims', {
                                forceFormData: true,
                            })
                        "
                    >
                        <div class="md:col-span-3">
                            <SearchableSelect
                                v-model="claimForm.employment_id"
                                :options="employmentOptions"
                                placeholder="Search employee..."
                            />
                        </div>
                        <Input
                            v-model="claimForm.title"
                            placeholder="Claim Title"
                            class="md:col-span-3"
                            required
                        />
                        <Input
                            v-model="claimForm.description"
                            placeholder="Expense Item"
                            class="md:col-span-2"
                            required
                        />
                        <Input
                            v-model="claimForm.claimed_amount"
                            type="number"
                            step="0.01"
                            class="md:col-span-2"
                            required
                        />
                        <div class="md:col-span-2 flex items-center gap-2">
                            <input
                                type="file"
                                class="w-24 text-[11px]"
                                @change="
                                    (e: Event) => {
                                        claimForm.receipt =
                                            (e.target as HTMLInputElement)
                                                .files?.[0] ?? null;
                                    }
                                "
                            />
                            <Button type="submit" size="sm">Submit</Button>
                        </div>
                    </form>

                    <div class="space-y-2">
                        <div
                            v-for="c in filteredClaims"
                            :key="c.uuid"
                            class="p-2.5 rounded bg-slate-50 border flex items-center justify-between"
                        >
                            <div>
                                <p class="font-semibold">
                                    {{ c.claim_number }} · {{ c.title }} ({{
                                        c.first_name
                                    }})
                                </p>
                                <p class="text-slate-600">
                                    Claimed:
                                    <strong
                                        >{{ c.currency_code }}
                                        {{ c.total_claimed_amount }}</strong
                                    >
                                    · Approved:
                                    {{ c.total_approved_amount ?? "Pending" }}
                                </p>
                            </div>
                            <div class="flex items-center gap-1.5">
                                <Badge>{{ c.status }}</Badge>
                                <Button
                                    v-if="c.status === 'submitted'"
                                    size="sm"
                                    variant="outline"
                                    @click="
                                        router.post(
                                            `/talent-expenses/claims/${c.uuid}/manager-approve`,
                                        )
                                    "
                                    >Manager Approve</Button
                                >
                                <Button
                                    v-if="
                                        c.status === 'submitted' ||
                                        c.status === 'manager_approved'
                                    "
                                    size="sm"
                                    @click="
                                        router.post(
                                            `/talent-expenses/claims/${c.uuid}/approve`,
                                        )
                                    "
                                    >Finance Approve</Button
                                >
                            </div>
                        </div>
                    </div>

                    <div
                        v-if="claims.last_page > 1"
                        class="flex flex-wrap gap-1 pt-2"
                    >
                        <template v-for="(lnk, i) in claims.links" :key="i">
                            <Link
                                v-if="lnk.url"
                                :href="lnk.url"
                                class="px-2.5 py-1 rounded border"
                                :class="
                                    lnk.active
                                        ? 'bg-slate-900 text-white'
                                        : 'bg-white'
                                "
                                v-html="lnk.label"
                            />
                        </template>
                    </div>
                </CardContent>
            </Card>
        </div>
    </AppLayout>
</template>
