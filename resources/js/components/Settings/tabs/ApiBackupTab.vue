<script setup lang="ts">
import { computed, onBeforeUnmount, onMounted, ref } from "vue";
import { Link, router, useForm, usePage } from "@inertiajs/vue3";
import FileDropzone from "@/components/FileDropzone.vue";
import { Button } from "@/components/ui/button";
import { Input } from "@/components/ui/input";
import { Label } from "@/components/ui/label";
import {
    Card,
    CardContent,
    CardDescription,
    CardHeader,
    CardTitle,
} from "@/components/ui/card";
import { Badge } from "@/components/ui/badge";

interface BackupRow {
    id: number;
    uuid: string;
    backup_label: string;
    checksum_sha256: string;
    status: string;
    completed_at: string;
    file_exists?: boolean;
    size_human?: string;
}

interface Paginated<T> {
    data: T[];
    current_page: number;
    last_page: number;
    total: number;
    links: Array<{ url: string | null; label: string; active: boolean }>;
}

const props = defineProps<{
    mode: "api" | "backup";
    settings: Record<string, string>;
    legalEntities?: Array<{ id: number; code: string; legal_name: string }>;
    roles?: Array<{ id: number; code: string; name: string }>;
    apiClients: Array<{
        id: number;
        uuid: string;
        name: string;
        system_type?: string | null;
        key_prefix: string;
        scopes: string;
        webhook_url?: string | null;
        last_webhook_status?: string | null;
        is_active: boolean;
    }>;
    apiLogs?: Array<{
        id: number;
        action: string;
        auditable_type: string;
        occurred_at: string;
    }>;
    backups: Paginated<BackupRow> | BackupRow[];
}>();

const backupRows = computed<BackupRow[]>(() =>
    Array.isArray(props.backups) ? props.backups : (props.backups?.data ?? []),
);
const backupTotal = computed<number>(() =>
    Array.isArray(props.backups)
        ? props.backups.length
        : (props.backups?.total ?? 0),
);
const backupPagination = computed<Paginated<BackupRow> | null>(() =>
    Array.isArray(props.backups) ? null : props.backups,
);

const apiClientPage = ref(1);
const apiClientsPerPage = computed(() =>
    Math.max(5, Math.min(100, Number(props.settings?.per_page ?? 15))),
);
const apiClientTotalPages = computed(() =>
    Math.max(1, Math.ceil(props.apiClients.length / apiClientsPerPage.value)),
);
const paginatedApiClients = computed(() => {
    const start = (apiClientPage.value - 1) * apiClientsPerPage.value;
    return props.apiClients.slice(start, start + apiClientsPerPage.value);
});

const page = usePage();
const flashSuccess = computed(
    () => (page.props.flash as { success?: string } | undefined)?.success ?? "",
);
const copiedBanner = ref(false);
const copyBannerText = async (): Promise<void> => {
    if (!flashSuccess.value) return;
    await navigator.clipboard?.writeText(flashSuccess.value);
    copiedBanner.value = true;
    setTimeout(() => {
        copiedBanner.value = false;
    }, 2500);
};

const availableScopes = [
    {
        key: "org:read",
        desc: "Read Entities, Branches, Departments & Cost Centres",
    },
    { key: "employees:read", desc: "Read Employee Directory" },
    { key: "employees:write", desc: "Create & Update Employees" },
    { key: "attendance:read", desc: "Read Attendance Punches" },
    { key: "attendance:write", desc: "Submit Clock-In/Out & Bulk Punches" },
    { key: "leave:read", desc: "Read Leave Balances & Requests" },
    { key: "leave:write", desc: "Submit Leave Requests" },
    { key: "payroll:read", desc: "Read Runs & Payslips" },
    { key: "expenses:read", desc: "Read Expense Claims" },
    { key: "expenses:write", desc: "Submit Expense Claims" },
];
const selectedScopes = ref<string[]>([
    "org:read",
    "employees:read",
    "attendance:read",
    "attendance:write",
    "leave:read",
    "payroll:read",
]);
const selectedEntityIds = ref<number[]>([]);
const selectedWebhookEvents = ref<string[]>(["*"]);

const apiForm = useForm({
    name: "",
    system_type: "universal",
    role_name: props.roles?.[0]?.name ?? "Global Super Admin",
    rate_limit: 120,
    ip_allowlist: "",
    expires_at: "",
    webhook_url: "",
    legal_entity_ids: [] as number[],
    webhook_events: [] as string[],
    scopes: "",
});

const submitApiForm = (): void => {
    apiForm.scopes = selectedScopes.value.join(",");
    apiForm.legal_entity_ids = selectedEntityIds.value;
    apiForm.webhook_events = selectedWebhookEvents.value;
    apiForm.post("/administration/settings/api-clients", {
        onSuccess: () => {
            apiForm.reset("name", "ip_allowlist", "expires_at", "webhook_url");
            selectedEntityIds.value = [];
        },
    });
};

const parseClientMeta = (
    raw: string,
): { role: string; rate_limit: number; count: number } => {
    try {
        const parsed = JSON.parse(raw);
        if (Array.isArray(parsed))
            return {
                role: "Scoped Token",
                rate_limit: 120,
                count: parsed.length,
            };
        return {
            role: parsed.role || "Super Admin",
            rate_limit: parsed.rate_limit || 120,
            count: Array.isArray(parsed.scopes) ? parsed.scopes.length : 0,
        };
    } catch {
        return { role: "API Client", rate_limit: 120, count: 0 };
    }
};

/**
 * Format: hrms_backup_YYYY_MM_DD_DayName_HH_MM_SS (24-hour clock in configured timezone)
 */
const buildDefaultBackupLabel = (now: Date = new Date()): string => {
    const tz = (props.settings?.default_timezone || "UTC").trim() || "UTC";
    try {
        const parts = new Intl.DateTimeFormat("en-US", {
            timeZone: tz,
            year: "numeric",
            month: "2-digit",
            day: "2-digit",
            weekday: "long",
            hour: "2-digit",
            minute: "2-digit",
            second: "2-digit",
            hourCycle: "h23",
        }).formatToParts(now);

        const get = (type: string): string =>
            parts.find((p) => p.type === type)?.value ?? "";

        const year = get("year");
        const month = get("month");
        const day = get("day");
        const weekday = get("weekday");
        const hour = get("hour");
        const minute = get("minute");
        const second = get("second");

        if (year && month && day && weekday && hour && minute && second) {
            return `hrms_backup_${year}_${month}_${day}_${weekday}_${hour}_${minute}_${second}`;
        }
    } catch {
        // Fallback to UTC if custom timezone identifier is unsupported in browser Intl
    }

    const pad = (n: number): string => String(n).padStart(2, "0");
    const days = [
        "Sunday",
        "Monday",
        "Tuesday",
        "Wednesday",
        "Thursday",
        "Friday",
        "Saturday",
    ];
    return `hrms_backup_${now.getUTCFullYear()}_${pad(now.getUTCMonth() + 1)}_${pad(now.getUTCDate())}_${days[now.getUTCDay()]}_${pad(now.getUTCHours())}_${pad(now.getUTCMinutes())}_${pad(now.getUTCSeconds())}`;
};

const hasCustomBackupLabel = ref(false);
const isLabelInputFocused = ref(false);
let labelTicker: ReturnType<typeof setInterval> | null = null;

const backupForm = useForm({
    backup_label: buildDefaultBackupLabel(),
});

const resetToLiveBackupLabel = (): void => {
    hasCustomBackupLabel.value = false;
    backupForm.backup_label = buildDefaultBackupLabel();
};

const submitBackupSnapshot = (): void => {
    if (!hasCustomBackupLabel.value || !backupForm.backup_label.trim()) {
        backupForm.backup_label = buildDefaultBackupLabel();
    }

    backupForm.post("/administration/settings/backups", {
        preserveScroll: true,
        onSuccess: () => {
            hasCustomBackupLabel.value = false;
            backupForm.backup_label = buildDefaultBackupLabel();
        },
    });
};

onMounted(() => {
    labelTicker = setInterval(() => {
        if (
            props.mode === "backup" &&
            !hasCustomBackupLabel.value &&
            !isLabelInputFocused.value &&
            !backupForm.processing
        ) {
            backupForm.backup_label = buildDefaultBackupLabel();
        }
    }, 1000);
});

onBeforeUnmount(() => {
    if (labelTicker !== null) {
        clearInterval(labelTicker);
        labelTicker = null;
    }
});

// 768 KB per chunk stays under even default 1 MB Nginx client_max_body_size & 2 MB PHP limits
const chunkSizeBytes = computed(() => Math.max(256, Math.min(16384, Number(props.settings?.server_backup_chunk_kb || 768))) * 1024);

const restoreUploadForm = useForm<{
    backup_file: File | null;
    restore_attachments: boolean;
}>({
    backup_file: null,
    restore_attachments: true,
});

const isChunkUploading = ref(false);
const isFinalizingRestore = ref(false);
const uploadProgressPct = ref(0);
const uploadStatusText = ref("");
const uploadErrorText = ref("");

const isRestoreBusy = computed(
    () =>
        isChunkUploading.value ||
        isFinalizingRestore.value ||
        restoreUploadForm.processing,
);

const formatMegabytes = (bytes: number): string =>
    `${(bytes / (1024 * 1024)).toFixed(1)} MB`;

/**
 * Works across both HTTP LAN IPs (http://192.168.x.x where crypto.randomUUID is unavailable) and HTTPS.
 */
const generateSafeUploadId = (): string => {
    const stamp = Date.now().toString(36);
    const r1 = Math.random().toString(36).slice(2, 12);
    const r2 = Math.random().toString(36).slice(2, 12);
    return `bkp_${stamp}_${r1}${r2}`;
};

const readXsrfCookieToken = (): string => {
    const match = document.cookie.match(/(?:^|;\s*)XSRF-TOKEN=([^;]+)/);
    return match ? decodeURIComponent(match[1]) : "";
};

const uploadSingleChunkWithRetry = async (
    uploadId: string,
    chunkIndex: number,
    totalChunks: number,
    originalName: string,
    blob: Blob,
): Promise<void> => {
    let lastErr = "Chunk upload failed.";

    for (let attempt = 1; attempt <= 3; attempt++) {
        try {
            const fd = new FormData();
            fd.append("upload_id", uploadId);
            fd.append("chunk_index", String(chunkIndex));
            fd.append("total_chunks", String(totalChunks));
            fd.append("original_name", originalName);
            fd.append("chunk", blob, `part_${chunkIndex}.bin`);

            const headers: Record<string, string> = {
                Accept: "application/json",
                "X-Requested-With": "XMLHttpRequest",
            };
            const xsrf = readXsrfCookieToken();
            if (xsrf) {
                headers["X-XSRF-TOKEN"] = xsrf;
            } else {
                const meta = document
                    .querySelector('meta[name="csrf-token"]')
                    ?.getAttribute("content");
                if (meta) {
                    headers["X-CSRF-TOKEN"] = meta;
                }
            }

            const resp = await fetch(
                "/administration/settings/backups/upload-chunk",
                {
                    method: "POST",
                    credentials: "same-origin",
                    headers,
                    body: fd,
                },
            );

            if (resp.ok) {
                return;
            }

            let errDetail = `HTTP ${resp.status}`;
            try {
                const errJson = await resp.json();
                errDetail = errJson?.message || errDetail;
            } catch {
                // Keep HTTP status code message
            }
            lastErr = `Chunk ${chunkIndex + 1}/${totalChunks} rejected (${errDetail}).`;
        } catch (err) {
            lastErr =
                err instanceof Error
                    ? err.message
                    : "Network interruption during chunk upload.";
        }

        if (attempt < 3) {
            await new Promise((r) => setTimeout(r, 400 * attempt));
        }
    }

    throw new Error(lastErr);
};

const submitChunkedUploadRestore = async (): Promise<void> => {
    const file = restoreUploadForm.backup_file;
    if (!file || isRestoreBusy.value) {
        return;
    }

    uploadErrorText.value = "";
    uploadProgressPct.value = 0;
    isChunkUploading.value = true;

    const totalSize = file.size;
    const totalChunks = Math.max(1, Math.ceil(totalSize / chunkSizeBytes.value));
    const uploadId = generateSafeUploadId();

    try {
        for (let idx = 0; idx < totalChunks; idx++) {
            const start = idx * chunkSizeBytes.value;
            const end = Math.min(totalSize, start + chunkSizeBytes.value);
            const slice = file.slice(start, end);

            uploadStatusText.value = `Uploading archive (${formatMegabytes(end)} / ${formatMegabytes(totalSize)}) · Part ${idx + 1} of ${totalChunks}...`;

            await uploadSingleChunkWithRetry(
                uploadId,
                idx,
                totalChunks,
                file.name,
                slice,
            );

            uploadProgressPct.value = Math.round(
                ((idx + 1) / totalChunks) * 100,
            );
        }

        isChunkUploading.value = false;
        isFinalizingRestore.value = true;
        uploadStatusText.value =
            "Archive uploaded (100%). Restoring all database tables, settings & storage attachments...";

        router.post(
            "/administration/settings/backups/finalize-chunked-restore",
            {
                upload_id: uploadId,
                total_chunks: totalChunks,
                original_name: file.name,
                restore_attachments: restoreUploadForm.restore_attachments,
            },
            {
                preserveScroll: true,
                onSuccess: () => {
                    restoreUploadForm.reset("backup_file");
                    uploadProgressPct.value = 0;
                    uploadStatusText.value = "";
                },
                onError: (errors) => {
                    const firstMsg = Object.values(errors)[0];
                    uploadErrorText.value =
                        typeof firstMsg === "string"
                            ? firstMsg
                            : "Failed to finalize backup restore.";
                },
                onFinish: () => {
                    isFinalizingRestore.value = false;
                },
            },
        );
    } catch (err) {
        isChunkUploading.value = false;
        isFinalizingRestore.value = false;
        uploadStatusText.value = "";
        uploadErrorText.value =
            err instanceof Error
                ? err.message
                : "Backup upload failed before restore could start.";
    }
};

const scheduleForm = useForm({
    backup_frequency: props.settings.backup_frequency ?? "daily",
    backup_hour: props.settings.backup_hour ?? "02:00",
    backup_retention_days: Number(props.settings.backup_retention_days ?? 30),
});

const confirmRestore = (uuid: string, label: string): void => {
    if (
        !window.confirm(
            `Restore all database tables and user attachments from '${label}'? Current database rows will be replaced with the snapshot data.`,
        )
    ) {
        return;
    }
    router.post(`/administration/settings/backups/${uuid}/restore`);
};
</script>

<template>
    <div v-if="mode === 'api'" class="space-y-6">
        <div
            v-if="flashSuccess"
            class="rounded-lg border border-emerald-300 bg-emerald-50 p-3 text-xs text-emerald-950 flex items-center justify-between gap-3"
        >
            <span class="font-mono break-all">{{ flashSuccess }}</span>
            <Button
                type="button"
                size="sm"
                variant="outline"
                @click="copyBannerText"
                >{{ copiedBanner ? "Copied!" : "Copy" }}</Button
            >
        </div>
        <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
            <Card>
                <CardHeader
                    ><CardTitle class="text-base"
                        >Generate New API &amp; Integration Client
                        Key</CardTitle
                    ></CardHeader
                >
                <CardContent>
                    <form
                        class="space-y-3 text-xs"
                        @submit.prevent="submitApiForm"
                    >
                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                            <div>
                                <Label>Client Name *</Label
                                ><Input
                                    class="mt-1"
                                    required
                                    v-model="apiForm.name"
                                />
                            </div>
                            <div>
                                <Label>Rate Limit (Req/Min)</Label
                                ><Input
                                    class="mt-1"
                                    type="number"
                                    v-model="apiForm.rate_limit"
                                />
                            </div>
                        </div>
                        <div>
                            <Label>Permission Scopes</Label>
                            <div
                                class="mt-1 max-h-40 overflow-y-auto rounded border p-2 space-y-1 bg-slate-50"
                            >
                                <label
                                    v-for="sc in availableScopes"
                                    :key="sc.key"
                                    class="flex items-center gap-2"
                                    ><input
                                        v-model="selectedScopes"
                                        type="checkbox"
                                        :value="sc.key"
                                    /><span
                                        ><strong>{{ sc.key }}</strong> —
                                        {{ sc.desc }}</span
                                    ></label
                                >
                            </div>
                        </div>
                        <div>
                            <Label>Webhook URL (Optional)</Label
                            ><Input
                                class="mt-1"
                                placeholder="https://erp.example.com/webhooks/hrms"
                                v-model="apiForm.webhook_url"
                            />
                        </div>
                        <Button class="w-full" type="submit"
                            >Generate API Key</Button
                        >
                    </form>
                </CardContent>
            </Card>
            <Card>
                <CardHeader
                    ><CardTitle class="text-base"
                        >Issued API Keys ({{ apiClients.length }})</CardTitle
                    ></CardHeader
                >
                <CardContent class="space-y-2 text-xs">
                    <div
                        v-for="c in paginatedApiClients"
                        :key="c.uuid"
                        class="p-2.5 rounded bg-slate-50 border flex items-center justify-between gap-2"
                    >
                        <div>
                            <p class="font-bold">
                                {{ c.name }}
                                <span
                                    class="font-mono font-normal text-slate-500"
                                    >({{ c.key_prefix }}...)</span
                                >
                            </p>
                            <p class="text-slate-500">
                                {{ parseClientMeta(c.scopes).role }} ·
                                {{ parseClientMeta(c.scopes).count }} scope(s)
                            </p>
                        </div>
                        <div class="flex items-center gap-2">
                            <Badge
                                :variant="c.is_active ? 'default' : 'secondary'"
                                >{{ c.is_active ? "Active" : "Paused" }}</Badge
                            >
                            <button
                                type="button"
                                class="text-amber-700 underline"
                                @click="
                                    router.post(
                                        `/administration/settings/api-clients/${c.uuid}/toggle`,
                                    )
                                "
                            >
                                {{ c.is_active ? "Pause" : "Enable" }}
                            </button>
                            <button
                                type="button"
                                class="text-red-600 underline"
                                @click="
                                    router.delete(
                                        `/administration/settings/api-clients/${c.uuid}`,
                                    )
                                "
                            >
                                Revoke
                            </button>
                        </div>
                    </div>
                    <div
                        v-if="apiClientTotalPages > 1"
                        class="flex items-center justify-between pt-2 text-[11px] text-slate-500"
                    >
                        <span>
                            Page {{ apiClientPage }} of {{ apiClientTotalPages }}
                        </span>
                        <div class="flex gap-1.5">
                            <Button
                                type="button"
                                size="sm"
                                variant="outline"
                                class="h-6 px-2"
                                :disabled="apiClientPage <= 1"
                                @click="apiClientPage--"
                            >
                                Prev
                            </Button>
                            <Button
                                type="button"
                                size="sm"
                                variant="outline"
                                class="h-6 px-2"
                                :disabled="apiClientPage >= apiClientTotalPages"
                                @click="apiClientPage++"
                            >
                                Next
                            </Button>
                        </div>
                    </div>
                </CardContent>
            </Card>
        </div>
    </div>

    <div v-else class="grid grid-cols-1 lg:grid-cols-2 gap-6">
        <div class="space-y-6">
            <Card>
                <CardHeader>
                    <CardTitle class="text-base"
                        >On-Demand Full System Snapshot</CardTitle
                    >
                    <CardDescription
                        >Captures 100% of database tables, settings, users,
                        private employee documents/avatars, and branding files
                        into a SHA-256 verified ZIP archive.</CardDescription
                    >
                </CardHeader>
                <CardContent class="space-y-2">
                    <form
                        class="flex gap-2"
                        @submit.prevent="submitBackupSnapshot"
                    >
                        <Input
                            v-model="backupForm.backup_label"
                            required
                            class="font-mono text-xs"
                            @focus="isLabelInputFocused = true"
                            @blur="isLabelInputFocused = false"
                            @input="hasCustomBackupLabel = true"
                        />
                        <Button
                            type="submit"
                            :disabled="backupForm.processing"
                            >{{
                                backupForm.processing
                                    ? "Creating..."
                                    : "Create Full Backup"
                            }}</Button
                        >
                    </form>
                    <div
                        class="flex items-center justify-between text-[11px] text-slate-500"
                    >
                        <span>
                            Auto-named with year, month, date, weekday &amp;
                            24-hour timestamp.
                        </span>
                        <button
                            v-if="hasCustomBackupLabel"
                            type="button"
                            class="text-blue-700 hover:underline font-medium"
                            @click="resetToLiveBackupLabel"
                        >
                            Reset to live timestamp
                        </button>
                    </div>
                </CardContent>
            </Card>

            <Card>
                <CardHeader>
                    <div class="flex flex-wrap items-center justify-between gap-2">
                        <CardTitle class="text-base">Upload &amp; Restore Snapshot</CardTitle>
                        <Link href="/administration/settings?tab=server-limits" class="text-[11px] font-medium text-blue-700 hover:underline">Configure Upload &amp; Timeout Limits →</Link>
                    </div>
                    <CardDescription
                        >Upload a previously exported HRMS `.zip` or `.json`
                        archive of any size (chunked upload bypasses server upload
                        size caps) to restore database tables and user
                        attachments.</CardDescription
                    >
                </CardHeader>
                <CardContent>
                    <form
                        class="space-y-3 text-xs"
                        @submit.prevent="submitChunkedUploadRestore"
                    >
                        <FileDropzone
                            accept=".zip,.json"
                            compact
                            hint="Select HRMS backup archive (.zip or .json)"
                            label="Upload Backup Snapshot (.zip / .json)"
                            required
                            v-model="restoreUploadForm.backup_file"
                        />

                        <div
                            v-if="isRestoreBusy || uploadProgressPct > 0"
                            class="rounded-lg border border-blue-200 bg-blue-50/70 p-2.5 space-y-1.5"
                        >
                            <div
                                class="flex items-center justify-between text-[11px] font-medium text-blue-950"
                            >
                                <span>{{ uploadStatusText }}</span>
                                <span class="font-mono"
                                    >{{ uploadProgressPct }}%</span
                                >
                            </div>
                            <div
                                class="h-2 w-full overflow-hidden rounded-full bg-blue-200"
                            >
                                <div
                                    class="h-full bg-blue-700 transition-all duration-150"
                                    :style="{ width: `${uploadProgressPct}%` }"
                                />
                            </div>
                        </div>

                        <div
                            v-if="uploadErrorText"
                            class="rounded-lg border border-red-200 bg-red-50 p-2.5 text-[11px] text-red-800"
                        >
                            {{ uploadErrorText }}
                        </div>

                        <label
                            class="flex items-center gap-2 font-medium text-slate-700 cursor-pointer"
                        >
                            <input
                                v-model="restoreUploadForm.restore_attachments"
                                type="checkbox"
                                :disabled="isRestoreBusy"
                            />
                            Also restore all user documents, avatars, branding
                            logos &amp; storage attachments
                        </label>
                        <Button
                            type="submit"
                            variant="secondary"
                            :disabled="
                                isRestoreBusy || !restoreUploadForm.backup_file
                            "
                        >
                            {{
                                isChunkUploading
                                    ? `Uploading (${uploadProgressPct}%)...`
                                    : isFinalizingRestore
                                      ? "Restoring Database & Files..."
                                      : "Upload & Restore Everything"
                            }}
                        </Button>
                    </form>
                </CardContent>
            </Card>

            <Card>
                <CardHeader>
                    <CardTitle class="text-base"
                        >Automated Schedule &amp; Retention</CardTitle
                    >
                    <CardDescription
                        >Runs via Laravel Scheduler (`php artisan
                        hrms:backup-scheduled`) and automatically prunes expired
                        archives.</CardDescription
                    >
                </CardHeader>
                <CardContent>
                    <form
                        class="grid grid-cols-1 sm:grid-cols-3 gap-2 text-xs"
                        @submit.prevent="
                            scheduleForm.post(
                                '/administration/settings/backups/schedule',
                            )
                        "
                    >
                        <div>
                            <Label>Frequency</Label>
                            <select
                                v-model="scheduleForm.backup_frequency"
                                class="mt-1 w-full rounded-md border border-slate-300 px-2 py-1.5"
                            >
                                <option value="hourly">Hourly</option>
                                <option value="daily">Daily</option>
                                <option value="weekly">Weekly (Sunday)</option>
                            </select>
                        </div>
                        <div>
                            <Label>Hour (UTC)</Label
                            ><Input
                                class="mt-1"
                                required
                                v-model="scheduleForm.backup_hour"
                            />
                        </div>
                        <div>
                            <Label>Retention (Days)</Label
                            ><Input
                                class="mt-1"
                                required
                                type="number"
                                min="1"
                                v-model="scheduleForm.backup_retention_days"
                            />
                        </div>
                        <div class="col-span-3 pt-1">
                            <Button
                                size="sm"
                                type="submit"
                                :disabled="scheduleForm.processing"
                                >Save Schedule</Button
                            >
                        </div>
                    </form>
                </CardContent>
            </Card>
        </div>

        <Card>
            <CardHeader>
                <CardTitle class="text-base"
                    >Stored Backup Archives ({{ backupTotal }})</CardTitle
                >
                <CardDescription
                    >Page {{ backupPagination?.current_page ?? 1 }} of
                    {{ backupPagination?.last_page ?? 1 }} · Every archive is
                    SHA-256 checksum verified prior to restore.</CardDescription
                >
            </CardHeader>
            <CardContent class="space-y-2.5 text-xs">
                <div
                    v-for="b in backupRows"
                    :key="b.uuid"
                    class="p-3 rounded bg-slate-50 border flex flex-col sm:flex-row sm:items-center justify-between gap-2"
                >
                    <div class="min-w-0">
                        <div class="flex flex-wrap items-center gap-2">
                            <p class="font-bold font-mono text-xs break-all">
                                {{ b.backup_label }}
                            </p>
                            <Badge variant="outline" class="text-[10px]">{{
                                b.size_human || "Verified"
                            }}</Badge>
                            <Badge
                                :variant="
                                    b.status === 'missing_file'
                                        ? 'destructive'
                                        : 'secondary'
                                "
                                class="text-[10px]"
                                >{{ b.status }}</Badge
                            >
                        </div>
                        <p class="text-slate-500 font-mono text-[11px] mt-0.5">
                            {{ b.completed_at }} · SHA256:
                            {{ b.checksum_sha256.slice(0, 14) }}...
                        </p>
                    </div>
                    <div class="flex items-center gap-2 shrink-0">
                        <Button
                            :disabled="b.status === 'missing_file'"
                            size="sm"
                            variant="outline"
                            @click="confirmRestore(b.uuid, b.backup_label)"
                            >Restore</Button
                        >
                        <a
                            v-if="b.status !== 'missing_file'"
                            :href="`/administration/settings/backups/${b.uuid}/download`"
                            class="text-blue-700 underline font-medium"
                            >Download</a
                        >
                        <button
                            type="button"
                            class="text-red-600 underline"
                            @click="
                                router.delete(
                                    `/administration/settings/backups/${b.uuid}`,
                                )
                            "
                        >
                            Delete
                        </button>
                    </div>
                </div>
                <p
                    v-if="backupRows.length === 0"
                    class="text-slate-500 py-4 text-center"
                >
                    No backup snapshots stored yet. Click
                    <strong>Create Full Backup</strong> to generate your first
                    archive.
                </p>
                <div
                    v-if="backupPagination && backupPagination.last_page > 1"
                    class="flex flex-wrap gap-1 pt-2"
                >
                    <template
                        v-for="(lnk, i) in backupPagination.links"
                        :key="i"
                    >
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
</template>
