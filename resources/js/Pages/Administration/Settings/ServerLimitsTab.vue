<script setup lang="ts">
import { computed, ref, watch } from "vue";
import { Link, router, useForm } from "@inertiajs/vue3";
import { Button } from "@/components/ui/button";
import { Input } from "@/components/ui/input";
import { Label } from "@/components/ui/label";
import { Badge } from "@/components/ui/badge";
import {
    Card,
    CardContent,
    CardDescription,
    CardHeader,
    CardTitle,
} from "@/components/ui/card";

interface RuntimeSnapshot {
    os_family: string;
    is_linux: boolean;
    php_version: string;
    sapi: string;
    server_software: string;
    php_ini_loaded: string;
    php_dropin_path: string;
    php_dropin_exists: boolean;
    nginx_dropin_path: string;
    nginx_dropin_exists: boolean;
    nginx_vhost_path: string;
    watcher_installed: boolean;
    configured: {
        server_client_max_body_mb: number;
        server_upload_max_filesize_mb: number;
        server_post_max_size_mb: number;
        server_memory_limit_mb: number;
        server_max_execution_seconds: number;
        server_backup_chunk_kb: number;
    };
    live_php: {
        upload_max_filesize_raw: string;
        upload_max_filesize_mb: number;
        upload_synced: boolean;
        post_max_size_raw: string;
        post_max_size_mb: number;
        post_synced: boolean;
        memory_limit_raw: string;
        memory_limit_mb: number;
        memory_synced: boolean;
        max_execution_time_sec: number;
        max_input_time_sec: number;
    };
    live_nginx: {
        client_max_body_raw: string;
        client_max_body_mb: number | null;
        body_synced: boolean;
        fastcgi_read_timeout_sec: number | null;
        timeout_synced: boolean;
    };
    all_os_limits_synced: boolean;
    last_os_apply?: Record<string, any> | null;
}

interface LimitAuditRow {
    id: number;
    ref_code: string;
    actor_name: string;
    actor_email: string;
    ip_address: string;
    occurred_at: string;
    old_summary: string;
    new_summary: string;
    os_mode: string;
}

const props = defineProps<{
    settings: Record<string, string>;
    serverRuntime?: RuntimeSnapshot | null;
    serverLimitLogs?: LimitAuditRow[];
    perPage?: number;
}>();

const cfg = computed(() => props.serverRuntime?.configured);

const form = useForm({
    server_client_max_body_mb: Number(
        cfg.value?.server_client_max_body_mb ??
            props.settings.server_client_max_body_mb ??
            1024,
    ),
    server_upload_max_filesize_mb: Number(
        cfg.value?.server_upload_max_filesize_mb ??
            props.settings.server_upload_max_filesize_mb ??
            1024,
    ),
    server_post_max_size_mb: Number(
        cfg.value?.server_post_max_size_mb ??
            props.settings.server_post_max_size_mb ??
            1024,
    ),
    server_memory_limit_mb: Number(
        cfg.value?.server_memory_limit_mb ??
            props.settings.server_memory_limit_mb ??
            2048,
    ),
    server_max_execution_seconds: Number(
        cfg.value?.server_max_execution_seconds ??
            props.settings.server_max_execution_seconds ??
            600,
    ),
    server_backup_chunk_kb: Number(
        cfg.value?.server_backup_chunk_kb ??
            props.settings.server_backup_chunk_kb ??
            768,
    ),
    apply_os_config: true,
});

const applyPreset = (
    bodyMb: number,
    memMb: number,
    timeoutSec: number,
    chunkKb: number,
): void => {
    form.server_client_max_body_mb = bodyMb;
    form.server_upload_max_filesize_mb = bodyMb;
    form.server_post_max_size_mb = bodyMb;
    form.server_memory_limit_mb = memMb;
    form.server_max_execution_seconds = timeoutSec;
    form.server_backup_chunk_kb = chunkKb;
};

const estimatedChunksFor100Mb = computed(() => {
    const kb = Math.max(256, Number(form.server_backup_chunk_kb || 768));
    return Math.ceil((100 * 1024) / kb);
});

const refreshingStatus = ref(false);
const refreshLiveRuntime = (): void => {
    refreshingStatus.value = true;
    router.reload({
        only: ["serverRuntime", "serverLimitLogs", "settings"],
        onFinish: () => {
            refreshingStatus.value = false;
        },
    });
};

const submitLimits = (): void => {
    if (form.server_post_max_size_mb < form.server_upload_max_filesize_mb) {
        form.server_post_max_size_mb = form.server_upload_max_filesize_mb;
    }
    if (form.server_client_max_body_mb < form.server_post_max_size_mb) {
        form.server_client_max_body_mb = form.server_post_max_size_mb;
    }

    form.post("/administration/settings/server-limits", {
        preserveScroll: true,
        onSuccess: () => {
            // Re-fetch live PHP-FPM INI diagnostics after detached 1s php-fpm reload completes
            setTimeout(() => {
                router.reload({
                    only: ["serverRuntime", "serverLimitLogs", "settings"],
                });
            }, 1800);
        },
    });
};

// Paginated Audit Log state (respects Admin configured per_page)
const logSearch = ref("");
const logPage = ref(1);
const logPageSize = ref<number>(Math.max(5, Number(props.perPage || 15)));

watch(
    () => props.perPage,
    (val) => {
        if (val && val > 0) logPageSize.value = val;
    },
);

const filteredLogs = computed(() => {
    const list = props.serverLimitLogs ?? [];
    const q = logSearch.value.trim().toLowerCase();
    if (!q) return list;
    return list.filter((row) =>
        `${row.ref_code} ${row.actor_name} ${row.actor_email} ${row.new_summary} ${row.os_mode}`
            .toLowerCase()
            .includes(q),
    );
});

const logTotalPages = computed(() =>
    Math.max(1, Math.ceil(filteredLogs.value.length / logPageSize.value)),
);

watch(logTotalPages, (maxP) => {
    if (logPage.value > maxP) logPage.value = maxP;
});

const pagedLogs = computed(() => {
    const safePage = Math.min(Math.max(1, logPage.value), logTotalPages.value);
    const start = (safePage - 1) * logPageSize.value;
    return filteredLogs.value.slice(start, start + logPageSize.value);
});

const logRangeStart = computed(() =>
    filteredLogs.value.length === 0
        ? 0
        : (logPage.value - 1) * logPageSize.value + 1,
);
const logRangeEnd = computed(() =>
    Math.min(filteredLogs.value.length, logPage.value * logPageSize.value),
);
</script>

<template>
    <div class="space-y-6">
        <!-- Top Grid: Editable Controls + Live PHP-FPM / Nginx Inspector -->
        <div class="grid grid-cols-1 lg:grid-cols-12 gap-6 items-start">
            <Card class="lg:col-span-7">
                <CardHeader class="pb-3">
                    <div
                        class="flex flex-wrap items-center justify-between gap-2"
                    >
                        <div>
                            <CardTitle class="text-base">
                                Nginx, PHP-FPM &amp; Backup Upload Limits
                            </CardTitle>
                            <CardDescription class="text-xs">
                                Control maximum request body size, PHP file
                                upload &amp; POST limits, worker RAM, FastCGI
                                timeouts, and chunked backup slice size directly
                                from the Admin UI.
                            </CardDescription>
                        </div>
                        <Link
                            href="/administration/settings?tab=backup"
                            class="text-xs font-medium text-blue-700 hover:underline"
                        >
                            Go to Backup &amp; Recovery →
                        </Link>
                    </div>

                    <!-- Quick Presets -->
                    <div class="flex flex-wrap items-center gap-1.5 pt-2">
                        <span class="text-[11px] text-slate-500 mr-1"
                            >Presets:</span
                        >
                        <button
                            type="button"
                            class="px-2.5 py-1 rounded border border-slate-300 bg-slate-50 hover:bg-slate-100 text-[11px] font-medium text-slate-700"
                            @click="applyPreset(256, 1024, 300, 768)"
                        >
                            Standard (256 MB / 1 GB RAM / 300s)
                        </button>
                        <button
                            type="button"
                            class="px-2.5 py-1 rounded border border-blue-300 bg-blue-50 hover:bg-blue-100 text-[11px] font-semibold text-blue-900"
                            @click="applyPreset(1024, 2048, 600, 768)"
                        >
                            Recommended Production (1024 MB / 2 GB RAM / 600s)
                        </button>
                        <button
                            type="button"
                            class="px-2.5 py-1 rounded border border-slate-300 bg-slate-50 hover:bg-slate-100 text-[11px] font-medium text-slate-700"
                            @click="applyPreset(2048, 4096, 900, 1024)"
                        >
                            Heavy Archive (2048 MB / 4 GB RAM / 900s)
                        </button>
                    </div>
                </CardHeader>

                <CardContent>
                    <form class="space-y-4 text-xs" @submit.prevent="submitLimits">
                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                            <div>
                                <Label class="text-xs">
                                    Nginx Max Request Body
                                    <span class="font-mono text-slate-500"
                                        >(client_max_body_size, MB)</span
                                    >
                                </Label>
                                <Input
                                    v-model.number="
                                        form.server_client_max_body_mb
                                    "
                                    type="number"
                                    min="16"
                                    max="10240"
                                    class="mt-1 font-mono"
                                    required
                                />
                                <p class="text-[11px] text-slate-500 mt-0.5">
                                    Prevents Nginx
                                    <code>413 Request Entity Too Large</code>.
                                </p>
                            </div>

                            <div>
                                <Label class="text-xs">
                                    PHP Max File Upload
                                    <span class="font-mono text-slate-500"
                                        >(upload_max_filesize, MB)</span
                                    >
                                </Label>
                                <Input
                                    v-model.number="
                                        form.server_upload_max_filesize_mb
                                    "
                                    type="number"
                                    min="16"
                                    max="10240"
                                    class="mt-1 font-mono"
                                    required
                                />
                                <p class="text-[11px] text-slate-500 mt-0.5">
                                    Max single uploaded file accepted by PHP &amp;
                                    Laravel.
                                </p>
                            </div>

                            <div>
                                <Label class="text-xs">
                                    PHP Max POST Payload
                                    <span class="font-mono text-slate-500"
                                        >(post_max_size, MB)</span
                                    >
                                </Label>
                                <Input
                                    v-model.number="form.server_post_max_size_mb"
                                    type="number"
                                    min="16"
                                    max="10240"
                                    class="mt-1 font-mono"
                                    required
                                />
                                <p class="text-[11px] text-slate-500 mt-0.5">
                                    Automatically kept ≥
                                    <code>upload_max_filesize</code>.
                                </p>
                            </div>

                            <div>
                                <Label class="text-xs">
                                    PHP Worker Memory Limit
                                    <span class="font-mono text-slate-500"
                                        >(memory_limit, MB)</span
                                    >
                                </Label>
                                <Input
                                    v-model.number="form.server_memory_limit_mb"
                                    type="number"
                                    min="256"
                                    max="16384"
                                    class="mt-1 font-mono"
                                    required
                                />
                                <p class="text-[11px] text-slate-500 mt-0.5">
                                    RAM available for full ZIP snapshot creation
                                    &amp; restore.
                                </p>
                            </div>

                            <div>
                                <Label class="text-xs">
                                    Execution &amp; FastCGI Timeout
                                    <span class="font-mono text-slate-500"
                                        >(Seconds)</span
                                    >
                                </Label>
                                <Input
                                    v-model.number="
                                        form.server_max_execution_seconds
                                    "
                                    type="number"
                                    min="60"
                                    max="7200"
                                    class="mt-1 font-mono"
                                    required
                                />
                                <p class="text-[11px] text-slate-500 mt-0.5">
                                    Syncs PHP <code>max_execution_time</code> +
                                    Nginx <code>fastcgi_read_timeout</code>.
                                </p>
                            </div>

                            <div>
                                <Label class="text-xs">
                                    Chunked Backup Slice Size
                                    <span class="font-mono text-slate-500"
                                        >(KB)</span
                                    >
                                </Label>
                                <Input
                                    v-model.number="form.server_backup_chunk_kb"
                                    type="number"
                                    min="256"
                                    max="16384"
                                    class="mt-1 font-mono"
                                    required
                                />
                                <p class="text-[11px] text-slate-500 mt-0.5">
                                    768 KB ≈ {{ estimatedChunksFor100Mb }} parts
                                    per 100 MB archive (bypasses proxy caps).
                                </p>
                            </div>
                        </div>

                        <label
                            class="flex items-start gap-2.5 rounded-lg border border-slate-200 bg-slate-50 p-3 cursor-pointer"
                        >
                            <input
                                v-model="form.apply_os_config"
                                type="checkbox"
                                class="mt-0.5"
                            />
                            <div>
                                <p class="font-semibold text-slate-800">
                                    Write directly to OS Nginx &amp; PHP-FPM
                                    drop-ins and reload services (Linux
                                    Production)
                                </p>
                                <p class="text-[11px] text-slate-500 mt-0.5">
                                    Updates
                                    <code>/etc/nginx/conf.d/00-hrms-limits.conf</code>,
                                    <code>/etc/nginx/conf.d/enterprise-hrms.conf</code>,
                                    and
                                    <code>/etc/php.d/99-hrms-uploads.ini</code>,
                                    verifies <code>nginx -t</code>, and reloads
                                    Nginx &amp; PHP-FPM cleanly.
                                </p>
                            </div>
                        </label>

                        <div class="flex flex-wrap items-center gap-2">
                            <Button type="submit" :disabled="form.processing">
                                {{
                                    form.processing
                                        ? "Applying & Verifying..."
                                        : "Save & Apply Server Limits"
                                }}
                            </Button>
                            <Button
                                type="button"
                                variant="outline"
                                :disabled="refreshingStatus"
                                @click="refreshLiveRuntime"
                            >
                                {{
                                    refreshingStatus
                                        ? "Refreshing..."
                                        : "Refresh Live Status"
                                }}
                            </Button>
                        </div>
                    </form>
                </CardContent>
            </Card>

            <!-- Live Runtime Diagnostics Card -->
            <Card class="lg:col-span-5">
                <CardHeader class="pb-3">
                    <div class="flex items-center justify-between gap-2">
                        <CardTitle class="text-base">
                            Live Server Runtime Diagnostics
                        </CardTitle>
                        <Badge
                            :variant="
                                serverRuntime?.all_os_limits_synced
                                    ? 'default'
                                    : 'secondary'
                            "
                        >
                            {{
                                serverRuntime?.all_os_limits_synced
                                    ? "All Limits Synced"
                                    : "App Layer Active"
                            }}
                        </Badge>
                    </div>
                    <CardDescription class="text-xs">
                        {{ serverRuntime?.os_family || "OS" }} · PHP
                        {{ serverRuntime?.php_version }} ({{
                            serverRuntime?.sapi
                        }}) · {{ serverRuntime?.server_software }}
                    </CardDescription>
                </CardHeader>

                <CardContent class="space-y-3 text-xs">
                    <div class="rounded-lg border bg-slate-50 p-3 space-y-2">
                        <div class="flex items-center justify-between">
                            <span class="text-slate-600"
                                >Nginx <code>client_max_body_size</code></span
                            >
                            <div class="flex items-center gap-1.5">
                                <span class="font-mono font-semibold">{{
                                    serverRuntime?.live_nginx
                                        .client_max_body_raw
                                }}</span>
                                <Badge
                                    :variant="
                                        serverRuntime?.live_nginx.body_synced
                                            ? 'default'
                                            : 'destructive'
                                    "
                                    class="text-[10px]"
                                >
                                    {{
                                        serverRuntime?.live_nginx.body_synced
                                            ? "OK"
                                            : "Low"
                                    }}
                                </Badge>
                            </div>
                        </div>

                        <div class="flex items-center justify-between">
                            <span class="text-slate-600"
                                >Nginx <code>fastcgi_read_timeout</code></span
                            >
                            <div class="flex items-center gap-1.5">
                                <span class="font-mono font-semibold">
                                    {{
                                        serverRuntime?.live_nginx
                                            .fastcgi_read_timeout_sec !== null
                                            ? `${serverRuntime?.live_nginx.fastcgi_read_timeout_sec}s`
                                            : "N/A"
                                    }}
                                </span>
                                <Badge
                                    :variant="
                                        serverRuntime?.live_nginx.timeout_synced
                                            ? 'default'
                                            : 'secondary'
                                    "
                                    class="text-[10px]"
                                >
                                    {{
                                        serverRuntime?.live_nginx.timeout_synced
                                            ? "OK"
                                            : "Update"
                                    }}
                                </Badge>
                            </div>
                        </div>

                        <div class="flex items-center justify-between">
                            <span class="text-slate-600"
                                >PHP <code>upload_max_filesize</code></span
                            >
                            <div class="flex items-center gap-1.5">
                                <span class="font-mono font-semibold">{{
                                    serverRuntime?.live_php
                                        .upload_max_filesize_raw
                                }}</span>
                                <Badge
                                    :variant="
                                        serverRuntime?.live_php.upload_synced
                                            ? 'default'
                                            : 'destructive'
                                    "
                                    class="text-[10px]"
                                >
                                    {{
                                        serverRuntime?.live_php.upload_synced
                                            ? "OK"
                                            : "Low"
                                    }}
                                </Badge>
                            </div>
                        </div>

                        <div class="flex items-center justify-between">
                            <span class="text-slate-600"
                                >PHP <code>post_max_size</code></span
                            >
                            <div class="flex items-center gap-1.5">
                                <span class="font-mono font-semibold">{{
                                    serverRuntime?.live_php.post_max_size_raw
                                }}</span>
                                <Badge
                                    :variant="
                                        serverRuntime?.live_php.post_synced
                                            ? 'default'
                                            : 'destructive'
                                    "
                                    class="text-[10px]"
                                >
                                    {{
                                        serverRuntime?.live_php.post_synced
                                            ? "OK"
                                            : "Low"
                                    }}
                                </Badge>
                            </div>
                        </div>

                        <div class="flex items-center justify-between">
                            <span class="text-slate-600"
                                >PHP <code>memory_limit</code></span
                            >
                            <div class="flex items-center gap-1.5">
                                <span class="font-mono font-semibold">{{
                                    serverRuntime?.live_php.memory_limit_raw
                                }}</span>
                                <Badge
                                    :variant="
                                        serverRuntime?.live_php.memory_synced
                                            ? 'default'
                                            : 'secondary'
                                    "
                                    class="text-[10px]"
                                >
                                    {{
                                        serverRuntime?.live_php.memory_synced
                                            ? "OK"
                                            : "Dynamic"
                                    }}
                                </Badge>
                            </div>
                        </div>

                        <div class="flex items-center justify-between">
                            <span class="text-slate-600"
                                >PHP <code>max_execution_time</code></span
                            >
                            <span class="font-mono font-semibold">
                                {{
                                    serverRuntime?.live_php
                                        .max_execution_time_sec === 0
                                        ? "Unlimited (0)"
                                        : `${serverRuntime?.live_php.max_execution_time_sec}s`
                                }}
                            </span>
                        </div>
                    </div>

                    <div
                        class="rounded-lg border p-3 space-y-1.5 text-[11px]"
                        :class="
                            serverRuntime?.is_linux &&
                            serverRuntime?.watcher_installed
                                ? 'border-emerald-200 bg-emerald-50/70 text-emerald-950'
                                : 'border-slate-200 bg-slate-50 text-slate-700'
                        "
                    >
                        <p class="font-semibold">
                            <template v-if="serverRuntime?.is_linux">
                                Linux Root Config Watcher:
                                <span>
                                    {{
                                        serverRuntime?.watcher_installed
                                            ? "Installed & Active (systemd.path)"
                                            : "Pending One-Time Root Setup"
                                    }}
                                </span>
                            </template>
                            <template v-else>
                                Local Development Environment ({{
                                    serverRuntime?.os_family
                                }})
                            </template>
                        </p>
                        <p class="font-mono break-all text-[10px] opacity-85">
                            Loaded php.ini: {{ serverRuntime?.php_ini_loaded }}
                        </p>
                        <p
                            v-if="serverRuntime?.last_os_apply?.applied_at_utc"
                            class="text-[10px] opacity-85"
                        >
                            Last OS Reload:
                            {{ serverRuntime.last_os_apply.applied_at_utc }} —
                            {{ serverRuntime.last_os_apply.message }}
                        </p>
                    </div>
                </CardContent>
            </Card>
        </div>

        <!-- Paginated Audit History of Server Limit Changes -->
        <Card>
            <CardHeader class="pb-3">
                <div
                    class="flex flex-wrap items-center justify-between gap-2"
                >
                    <div>
                        <CardTitle class="text-base">
                            Server Limit Configuration Audit History ({{
                                filteredLogs.length
                            }})
                        </CardTitle>
                        <CardDescription class="text-xs">
                            Immutable record of every Nginx, PHP-FPM, memory, and
                            backup chunk size change.
                        </CardDescription>
                    </div>
                    <Input
                        v-model="logSearch"
                        placeholder="Search ref #, admin, values..."
                        class="w-56 h-8 text-xs"
                        @input="logPage = 1"
                    />
                </div>
            </CardHeader>

            <CardContent class="space-y-3 text-xs">
                <div
                    v-if="pagedLogs.length === 0"
                    class="p-4 text-center text-slate-500 border rounded-lg bg-slate-50"
                >
                    No server limit changes recorded yet.
                </div>

                <div v-else class="overflow-x-auto rounded-lg border">
                    <table class="w-full text-left border-collapse">
                        <thead class="bg-slate-50 border-b text-[11px] text-slate-600">
                            <tr>
                                <th class="py-2 px-3 font-semibold">Ref #</th>
                                <th class="py-2 px-3 font-semibold">
                                    Updated By
                                </th>
                                <th class="py-2 px-3 font-semibold">
                                    Previous Limits
                                </th>
                                <th class="py-2 px-3 font-semibold">
                                    New Applied Limits
                                </th>
                                <th class="py-2 px-3 font-semibold">Mode</th>
                                <th class="py-2 px-3 font-semibold">
                                    Timestamp (UTC)
                                </th>
                            </tr>
                        </thead>
                        <tbody class="divide-y">
                            <tr
                                v-for="row in pagedLogs"
                                :key="row.id"
                                class="hover:bg-slate-50/80"
                            >
                                <td class="py-2 px-3 font-mono font-semibold">
                                    {{ row.ref_code }}
                                </td>
                                <td class="py-2 px-3">
                                    <p class="font-medium text-slate-900">
                                        {{ row.actor_name }}
                                    </p>
                                    <p class="text-[11px] text-slate-500">
                                        {{ row.actor_email }} · {{ row.ip_address }}
                                    </p>
                                </td>
                                <td class="py-2 px-3 font-mono text-[11px] text-slate-500">
                                    {{ row.old_summary }}
                                </td>
                                <td class="py-2 px-3 font-mono text-[11px] text-slate-900">
                                    {{ row.new_summary }}
                                </td>
                                <td class="py-2 px-3">
                                    <Badge variant="outline" class="text-[10px]">
                                        {{ row.os_mode }}
                                    </Badge>
                                </td>
                                <td class="py-2 px-3 font-mono text-[11px] text-slate-600">
                                    {{ row.occurred_at }}
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>

                <div
                    v-if="filteredLogs.length > 0"
                    class="flex flex-wrap items-center justify-between gap-2 pt-2 border-t border-slate-200 text-slate-600"
                >
                    <span>
                        Showing
                        <strong>{{ logRangeStart }}–{{ logRangeEnd }}</strong>
                        of <strong>{{ filteredLogs.length }}</strong> · Page
                        <strong>{{ logPage }}</strong> of
                        <strong>{{ logTotalPages }}</strong>
                    </span>
                    <div class="flex items-center gap-1.5">
                        <select
                            v-model.number="logPageSize"
                            class="h-7 rounded border border-slate-300 px-1.5 text-xs bg-white"
                            @change="logPage = 1"
                        >
                            <option :value="5">5 / page</option>
                            <option :value="10">10 / page</option>
                            <option :value="15">15 / page</option>
                            <option :value="25">25 / page</option>
                            <option :value="50">50 / page</option>
                        </select>
                        <Button
                            size="sm"
                            variant="outline"
                            class="h-7 px-2.5 text-xs"
                            :disabled="logPage <= 1"
                            @click="logPage--"
                        >
                            Prev
                        </Button>
                        <Button
                            size="sm"
                            variant="outline"
                            class="h-7 px-2.5 text-xs"
                            :disabled="logPage >= logTotalPages"
                            @click="logPage++"
                        >
                            Next
                        </Button>
                    </div>
                </div>
            </CardContent>
        </Card>
    </div>
</template>
