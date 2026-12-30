<script setup lang="ts">
import { Head, router } from '@inertiajs/vue3';
import {
    AlertTriangle,
    CheckCircle2,
    CircleHelp,
    Database,
    HardDrive,
    Layers,
    ListChecks,
    Radio,
    RefreshCw,
    Server,
    TerminalSquare,
    Timer,
    XCircle,
} from 'lucide-vue-next';
import type { Component } from 'vue';
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue';
import Heading from '@/components/Heading.vue';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { health as operationsHealth } from '@/routes/admin/operations';

type CheckStatus = 'healthy' | 'warning' | 'critical' | 'unknown';

type HealthCheck = {
    key: string;
    label: string;
    status: CheckStatus;
    summary: string;
    details: { label: string; value: string }[];
    hint: string | null;
};

type SchedulerRow = {
    command: string;
    label: string;
    schedule: string;
    last_run_at: string | null;
    status: CheckStatus;
    message: string;
};

type FailedJob = {
    uuid: string;
    connection: string;
    queue: string;
    job_name: string | null;
    exception_class: string | null;
    failed_at: string;
};

type HealthPayload = {
    status: 'ok' | 'degraded' | 'critical';
    summary: string;
    checked_at: string;
    counts: Record<CheckStatus, number>;
    checks: HealthCheck[];
    scheduler: SchedulerRow[];
    queue_operations: {
        connection: string;
        pending_jobs_count: number;
        pending_by_queue: Record<string, number>;
        reserved_jobs_count: number;
        possibly_stuck_jobs_count: number;
        failed_jobs_count: number;
        oldest_pending_job_age_seconds: number | null;
        recent_failed_jobs: FailedJob[];
        recommended_worker_command: string;
    };
};

const props = defineProps<{
    health: HealthPayload;
    tracked_commands: string[];
}>();

defineOptions({
    name: 'AdminOperationsHealthPage',
    inheritAttrs: false,
    layout: {
        breadcrumbs: [
            { title: 'Admin', href: operationsHealth() },
            { title: 'System status', href: operationsHealth() },
        ],
    },
});

const AUTO_REFRESH_SECONDS = 60;
const isRefreshing = ref(false);
const autoRefresh = ref(true);
let refreshTimer: number | undefined;

function refresh(): void {
    if (isRefreshing.value) {
        return;
    }

    router.reload({
        only: ['health'],
        onStart: () => {
            isRefreshing.value = true;
        },
        onFinish: () => {
            isRefreshing.value = false;
        },
    });
}

function scheduleAutoRefresh(): void {
    window.clearInterval(refreshTimer);

    if (autoRefresh.value) {
        refreshTimer = window.setInterval(() => {
            if (document.visibilityState === 'visible') {
                refresh();
            }
        }, AUTO_REFRESH_SECONDS * 1000);
    }
}

watch(autoRefresh, scheduleAutoRefresh);
onMounted(scheduleAutoRefresh);
onBeforeUnmount(() => window.clearInterval(refreshTimer));

const statusMeta: Record<
    CheckStatus,
    { label: string; icon: Component; badge: string; accent: string }
> = {
    healthy: {
        label: 'Working',
        icon: CheckCircle2,
        badge: 'border-status-success/25 bg-status-success/10 text-status-success',
        accent: 'text-status-success',
    },
    warning: {
        label: 'Needs attention',
        icon: AlertTriangle,
        badge: 'border-status-warning/30 bg-status-warning/10 text-status-warning',
        accent: 'text-status-warning',
    },
    critical: {
        label: 'Failing',
        icon: XCircle,
        badge: 'border-status-danger/30 bg-status-danger/10 text-status-danger',
        accent: 'text-status-danger',
    },
    unknown: {
        label: 'Unknown',
        icon: CircleHelp,
        badge: 'border-border bg-muted/70 text-muted-foreground',
        accent: 'text-muted-foreground',
    },
};

const checkIcons: Record<string, Component> = {
    application: Server,
    database: Database,
    cache: Layers,
    queue: ListChecks,
    scheduler: Timer,
    realtime: Radio,
    storage: HardDrive,
};

const overall = computed(() => {
    switch (props.health.status) {
        case 'critical':
            return {
                title: 'Action required',
                classes: 'border-status-danger/30 bg-status-danger/6',
                icon: XCircle,
                iconClass: 'text-status-danger',
            };
        case 'degraded':
            return {
                title: 'Action recommended',
                classes: 'border-status-warning/30 bg-status-warning/6',
                icon: AlertTriangle,
                iconClass: 'text-status-warning',
            };
        default:
            return {
                title: 'No problems found',
                classes: 'border-status-success/30 bg-status-success/6',
                icon: CheckCircle2,
                iconClass: 'text-status-success',
            };
    }
});

const queueRows = computed(() =>
    Object.entries(props.health.queue_operations.pending_by_queue).map(
        ([queue, count]) => ({ queue, count }),
    ),
);

function formatTimestamp(value: string | null): string {
    if (!value) {
        return 'Never';
    }

    return new Date(value).toLocaleString('en-US', {
        month: 'short',
        day: 'numeric',
        year: 'numeric',
        hour: 'numeric',
        minute: '2-digit',
    });
}

function formatAge(seconds: number | null): string {
    if (seconds === null) {
        return 'None waiting';
    }

    if (seconds < 60) {
        return `${seconds} sec`;
    }

    if (seconds < 3600) {
        return `${Math.floor(seconds / 60)} min`;
    }

    return `${Math.floor(seconds / 3600)} hr ${Math.floor((seconds % 3600) / 60)} min`;
}
</script>

<template>
    <Head title="System status" />

    <div class="prism-page" data-testid="operations-health-page">
        <div class="prism-page-header">
            <Heading
                variant="small"
                title="System status"
                description="Check whether the services that keep PRISM running are working, including the database, background tasks, live updates, and storage."
            />
            <div class="prism-actions sm:gap-4">
                <label
                    class="flex min-h-11 cursor-pointer items-center gap-2 text-sm text-muted-foreground sm:min-h-9"
                >
                    <Checkbox
                        :model-value="autoRefresh"
                        @update:model-value="autoRefresh = $event === true"
                    />
                    Refresh every {{ AUTO_REFRESH_SECONDS }} seconds
                </label>
                <Button
                    variant="outline"
                    :disabled="isRefreshing"
                    data-testid="operations-health-refresh"
                    @click="refresh"
                >
                    <RefreshCw
                        aria-hidden="true"
                        class="size-4"
                        :class="{ 'animate-spin': isRefreshing }"
                    />
                    {{ isRefreshing ? 'Refreshing…' : 'Refresh now' }}
                </Button>
            </div>
        </div>

        <section
            class="prism-panel-body flex min-w-0 flex-col gap-4 rounded-xl border shadow-card xl:flex-row xl:items-center xl:justify-between"
            :class="overall.classes"
            data-testid="operations-health-overall"
            aria-live="polite"
        >
            <div class="flex min-w-0 items-start gap-3">
                <component
                    :is="overall.icon"
                    aria-hidden="true"
                    class="size-6 shrink-0"
                    :class="overall.iconClass"
                />
                <div class="min-w-0">
                    <h2 class="prism-section-title">{{ overall.title }}</h2>
                    <p
                        class="mt-1 text-sm wrap-break-word text-muted-foreground"
                    >
                        {{ health.summary }}
                    </p>
                    <p class="mt-1 text-xs text-muted-foreground tabular-nums">
                        Last checked: {{ formatTimestamp(health.checked_at) }}
                    </p>
                </div>
            </div>
            <dl
                class="grid grid-cols-2 gap-2 text-center sm:grid-cols-4 xl:min-w-120 xl:shrink-0"
            >
                <div
                    v-for="status in [
                        'healthy',
                        'warning',
                        'critical',
                        'unknown',
                    ] as CheckStatus[]"
                    :key="status"
                    class="flex min-w-0 flex-col justify-between rounded-lg border border-border bg-card px-2 py-2"
                >
                    <dt
                        class="text-xs font-semibold"
                        :class="statusMeta[status].accent"
                    >
                        {{ statusMeta[status].label }}
                    </dt>
                    <dd class="mt-0.5 text-lg font-semibold tabular-nums">
                        {{ health.counts[status] }}
                    </dd>
                </div>
            </dl>
        </section>

        <div class="grid grid-cols-1 gap-4 lg:grid-cols-2 xl:grid-cols-3">
            <article
                v-for="check in health.checks"
                :key="check.key"
                class="prism-panel prism-panel-body flex flex-col"
                :data-testid="`health-check-${check.key}`"
                :data-status="check.status"
            >
                <div class="flex flex-wrap items-center justify-between gap-3">
                    <div class="flex min-w-0 items-center gap-3">
                        <div class="prism-icon-box">
                            <component
                                :is="checkIcons[check.key] ?? Server"
                                aria-hidden="true"
                                class="size-5"
                            />
                        </div>
                        <h3 class="prism-section-title min-w-0">
                            {{ check.label }}
                        </h3>
                    </div>
                    <span
                        class="prism-pill"
                        :class="statusMeta[check.status].badge"
                    >
                        <component
                            :is="statusMeta[check.status].icon"
                            aria-hidden="true"
                            class="size-3.5"
                        />
                        {{ statusMeta[check.status].label }}
                    </span>
                </div>
                <p class="mt-4 text-sm wrap-break-word text-foreground">
                    {{ check.summary }}
                </p>
                <dl
                    v-if="check.details.length"
                    class="mt-4 grid grid-cols-2 gap-x-4 gap-y-2 text-xs"
                >
                    <template
                        v-for="detail in check.details"
                        :key="detail.label"
                    >
                        <dt
                            class="min-w-0 wrap-break-word text-muted-foreground"
                        >
                            {{ detail.label }}
                        </dt>
                        <dd
                            class="min-w-0 truncate text-right font-medium tabular-nums"
                            :title="detail.value"
                        >
                            {{ detail.value }}
                        </dd>
                    </template>
                </dl>
                <p
                    v-if="check.hint && check.status !== 'healthy'"
                    class="mt-auto pt-4 text-xs leading-relaxed wrap-break-word text-muted-foreground"
                >
                    <span class="font-semibold text-foreground"
                        >What to do:</span
                    >
                    {{ check.hint }}
                </p>
            </article>
        </div>

        <div class="grid grid-cols-1 items-start gap-5 sm:gap-6 xl:grid-cols-2">
            <section class="prism-panel prism-panel-body">
                <h2 class="prism-section-title flex items-center gap-2">
                    <Timer
                        aria-hidden="true"
                        class="size-4 shrink-0 text-primary"
                    />
                    Scheduled tasks
                </h2>
                <p class="mt-1 text-sm text-muted-foreground">
                    These tasks run automatically. A task is overdue when it has
                    not finished on schedule.
                </p>
                <ul class="mt-4 divide-y divide-border">
                    <li
                        v-for="row in health.scheduler"
                        :key="row.command"
                        class="flex flex-col gap-2 py-3 last:pb-0 sm:flex-row sm:items-center sm:justify-between sm:gap-4"
                    >
                        <div class="min-w-0">
                            <div class="text-sm font-medium">
                                {{ row.label }}
                            </div>
                            <div class="mt-0.5 text-xs text-muted-foreground">
                                {{ row.schedule }} ·
                                <span class="font-mono break-all">{{
                                    row.command
                                }}</span>
                            </div>
                        </div>
                        <div
                            class="flex flex-wrap items-center gap-x-3 gap-y-2 sm:shrink-0 sm:flex-nowrap sm:text-right"
                        >
                            <div
                                class="min-w-0 text-xs text-muted-foreground tabular-nums sm:max-w-56"
                            >
                                <div>
                                    Last run:
                                    {{ formatTimestamp(row.last_run_at) }}
                                </div>
                                <div v-if="row.status === 'warning'">
                                    {{ row.message }}
                                </div>
                            </div>
                            <span
                                class="prism-pill"
                                :class="statusMeta[row.status].badge"
                            >
                                {{
                                    row.status === 'healthy'
                                        ? 'On schedule'
                                        : row.status === 'warning'
                                          ? 'Overdue'
                                          : 'Not run yet'
                                }}
                            </span>
                        </div>
                    </li>
                </ul>
            </section>

            <section class="prism-panel prism-panel-body">
                <h2 class="prism-section-title flex items-center gap-2">
                    <ListChecks
                        aria-hidden="true"
                        class="size-4 shrink-0 text-primary"
                    />
                    Background tasks
                </h2>
                <p class="mt-1 text-sm text-muted-foreground">
                    These tasks send notifications and live updates in the
                    background.
                </p>
                <dl
                    class="mt-4 grid grid-cols-2 gap-3 text-sm sm:grid-cols-4 xl:grid-cols-2 2xl:grid-cols-4"
                >
                    <div
                        v-for="metric in [
                            {
                                label: 'Waiting',
                                value: health.queue_operations
                                    .pending_jobs_count,
                            },
                            {
                                label: 'In progress',
                                value: health.queue_operations
                                    .reserved_jobs_count,
                            },
                            {
                                label: 'Possibly stuck',
                                value: health.queue_operations
                                    .possibly_stuck_jobs_count,
                            },
                            {
                                label: 'Failed',
                                value: health.queue_operations
                                    .failed_jobs_count,
                            },
                        ]"
                        :key="metric.label"
                        class="min-w-0 rounded-lg border border-border bg-muted/30 p-3"
                    >
                        <dt class="text-xs text-muted-foreground">
                            {{ metric.label }}
                        </dt>
                        <dd class="mt-1 text-lg font-semibold tabular-nums">
                            {{ metric.value }}
                        </dd>
                    </div>
                </dl>
                <p class="mt-4 text-xs wrap-break-word text-muted-foreground">
                    Longest wait:
                    <span class="font-medium text-foreground tabular-nums">{{
                        formatAge(
                            health.queue_operations
                                .oldest_pending_job_age_seconds,
                        )
                    }}</span>
                    · Queue connection:
                    <span class="font-mono">{{
                        health.queue_operations.connection
                    }}</span>
                </p>

                <ul v-if="queueRows.length" class="mt-3 flex flex-wrap gap-2">
                    <li
                        v-for="row in queueRows"
                        :key="row.queue"
                        class="prism-pill border-border bg-muted/40"
                    >
                        {{ row.queue }}:
                        <span class="font-semibold tabular-nums">{{
                            row.count
                        }}</span>
                    </li>
                </ul>

                <div
                    class="mt-4 rounded-lg border border-border bg-muted/40 p-4"
                >
                    <div
                        class="mb-2 flex items-center gap-2 text-xs font-semibold text-muted-foreground"
                    >
                        <TerminalSquare
                            aria-hidden="true"
                            class="size-3.5 shrink-0"
                        />
                        Command to start background tasks
                    </div>
                    <code class="font-mono text-xs break-all">
                        {{ health.queue_operations.recommended_worker_command }}
                    </code>
                </div>
            </section>
        </div>

        <section class="prism-panel prism-panel-body">
            <div>
                <div class="min-w-0">
                    <h2 class="prism-section-title flex items-center gap-2">
                        <XCircle
                            aria-hidden="true"
                            class="size-4 shrink-0 text-primary"
                        />
                        Recent failed tasks
                    </h2>
                    <p class="mt-1 text-sm text-muted-foreground">
                        The five most recent failures. To see the full error
                        messages, run
                        <code class="font-mono text-xs"
                            >php artisan queue:failed</code
                        >
                        on the server.
                    </p>
                </div>
            </div>
            <div
                v-if="health.queue_operations.recent_failed_jobs.length === 0"
                class="mt-4 flex items-center gap-2 rounded-lg border border-status-success/25 bg-status-success/5 p-4 text-sm text-status-success"
            >
                <CheckCircle2 aria-hidden="true" class="size-4 shrink-0" />
                No failed tasks.
            </div>
            <div
                v-else
                class="prism-table-scroll mt-4 rounded-lg border border-border"
            >
                <table class="w-full min-w-[720px] text-sm">
                    <thead class="text-left">
                        <tr
                            class="border-b border-border [&>th]:px-4 [&>th]:py-3"
                        >
                            <th>Task</th>
                            <th>Error type</th>
                            <th>Queue</th>
                            <th>Date failed</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-border">
                        <tr
                            v-for="job in health.queue_operations
                                .recent_failed_jobs"
                            :key="job.uuid"
                            class="[&>td]:px-4 [&>td]:py-3"
                        >
                            <td class="font-medium">
                                {{ job.job_name ?? 'Unknown task' }}
                            </td>
                            <td class="font-mono text-xs">
                                {{ job.exception_class ?? '—' }}
                            </td>
                            <td class="text-muted-foreground">
                                {{ job.queue }}
                                <span class="text-xs"
                                    >({{ job.connection }})</span
                                >
                            </td>
                            <td
                                class="whitespace-nowrap text-muted-foreground tabular-nums"
                            >
                                {{ formatTimestamp(job.failed_at) }}
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </section>
    </div>
</template>
