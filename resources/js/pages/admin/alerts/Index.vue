<script setup lang="ts">
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import {
    AlertTriangle,
    BellRing,
    CheckCircle2,
    ChevronDown,
    Clock3,
    ExternalLink,
    Eye,
    UserCheck,
    UserPlus,
} from 'lucide-vue-next';
import { computed, onBeforeUnmount, ref, watch } from 'vue';
import AdminPagination from '@/components/admin/AdminPagination.vue';
import Heading from '@/components/Heading.vue';
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogClose,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuLabel,
    DropdownMenuSeparator,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { formatDisplayDate } from '@/lib/dateFormatting';
import { statusLabel } from '@/lib/statusLabels';
import {
    acknowledge,
    assign,
    index as alertsIndex,
    resolve,
} from '@/routes/admin/alerts';
import { show as forecastShow } from '@/routes/inventory/forecasting';
import { show as productShow } from '@/routes/inventory/products';

type Severity = 'critical' | 'high' | 'medium';

type AlertRow = {
    id: number;
    type: string;
    message: string;
    detected_at: string | null;
    acknowledged_at: string | null;
    resolved_at: string | null;
    resolution_notes: string | null;
    is_active: boolean;
    severity: Severity;
    product: {
        id: number;
        sku: string;
        name: string;
        on_hand_qty: number | null;
        reorder_threshold: number | null;
    } | null;
    stock_lot: {
        id: number;
        reference_no: string | null;
        expires_at: string | null;
        qty_remaining: number;
    } | null;
    acknowledged_by: { id: number; name: string } | null;
    assigned_to: { id: number; name: string } | null;
    resolved_by: { id: number; name: string } | null;
};

type Operator = { id: number; name: string; email: string };
type PaginationLink = { url: string | null; label: string; active: boolean };

const props = defineProps<{
    filters: {
        search: string;
        type: string;
        status: string;
        assigned_to: number;
    };
    alerts: {
        data: AlertRow[];
        links: PaginationLink[];
        total: number;
    };
    types: string[];
    operators: Operator[];
    summary: {
        active: number;
        unacknowledged: number;
        acknowledged: number;
        assigned_to_me: number;
        resolved_this_week: number;
        active_by_type: Record<string, number>;
    };
    currentUserId: number | null;
}>();

defineOptions({
    name: 'AdminAlertsIndexPage',
    inheritAttrs: false,
    layout: {
        breadcrumbs: [
            { title: 'Admin', href: alertsIndex() },
            { title: 'Alerts', href: alertsIndex() },
        ],
    },
});

const search = ref(props.filters.search ?? '');
const type = ref(props.filters.type ?? '');
const status = ref(props.filters.status || 'active');
const assignedTo = ref(
    props.filters.assigned_to !== 0 ? String(props.filters.assigned_to) : '',
);

const resolveDialogOpen = ref(false);
const selectedAlert = ref<AlertRow | null>(null);
const resolveForm = useForm({ resolution_notes: '' });
const expandedAlertIds = ref<Set<number>>(new Set());
const processingAlertId = ref<number | null>(null);

let refreshTimer: number | undefined;

watch([search, type, status, assignedTo], () => {
    window.clearTimeout(refreshTimer);
    refreshTimer = window.setTimeout(() => {
        router.get(
            alertsIndex().url,
            {
                search: search.value || undefined,
                type: type.value || undefined,
                status: status.value || undefined,
                assigned_to: assignedTo.value || undefined,
            },
            { preserveScroll: true, preserveState: true, replace: true },
        );
    }, 250);
});

onBeforeUnmount(() => {
    window.clearTimeout(refreshTimer);
});

const statusTabs = computed(() => [
    {
        value: 'unacknowledged',
        label: 'Open',
        count: props.summary.unacknowledged,
    },
    {
        value: 'acknowledged',
        label: 'Acknowledged',
        count: props.summary.acknowledged,
    },
    {
        value: 'active',
        label: 'All unresolved',
        count: props.summary.active,
    },
    { value: 'resolved', label: 'Resolved', count: null },
    { value: 'all', label: 'All statuses', count: null },
]);

const hasFilters = computed(() =>
    Boolean(search.value || type.value || assignedTo.value),
);

function clearFilters(): void {
    search.value = '';
    type.value = '';
    assignedTo.value = '';
}

const typeLabels: Record<string, string> = {
    low_stock: 'Low stock',
    expiring: 'Expiring soon',
    forecast_stockout: 'Running out soon',
};

function typeLabel(value: string): string {
    return typeLabels[value] ?? statusLabel(value);
}

const emptyState = computed(() => {
    if (hasFilters.value) {
        return {
            title: 'No matching alerts',
            description: 'Try a different search or clear your filters.',
        };
    }

    const titles: Record<string, string> = {
        unacknowledged: 'No open alerts',
        acknowledged: 'No acknowledged alerts',
        active: 'No unresolved alerts',
        resolved: 'No resolved alerts yet',
    };

    return {
        title: titles[status.value] ?? 'No alerts yet',
        description:
            'PRISM checks stock levels, expiry dates, and usage forecasts every day and adds new alerts here.',
    };
});

const severityMeta: Record<
    Severity,
    { label: string; classes: string; stripe: string }
> = {
    critical: {
        label: 'Critical',
        classes:
            'border-status-danger/30 bg-status-danger/10 text-status-danger',
        stripe: 'before:bg-status-danger',
    },
    high: {
        label: 'High',
        classes:
            'border-status-warning/30 bg-status-warning/10 text-status-warning',
        stripe: 'before:bg-status-warning',
    },
    medium: {
        label: 'Medium',
        classes: 'border-status-info/25 bg-status-info/10 text-status-info',
        stripe: 'before:bg-status-info',
    },
};

function stateOf(alert: AlertRow): 'open' | 'progress' | 'resolved' {
    if (!alert.is_active) {
        return 'resolved';
    }

    return alert.acknowledged_at ? 'progress' : 'open';
}

const stateMeta = {
    open: {
        label: 'Open',
        classes:
            'border-status-warning/30 bg-status-warning/10 text-status-warning',
    },
    progress: {
        label: 'Acknowledged',
        classes: 'border-status-info/25 bg-status-info/10 text-status-info',
    },
    resolved: {
        label: 'Resolved',
        classes:
            'border-status-success/25 bg-status-success/10 text-status-success',
    },
};

function formatDate(value: string | null): string {
    if (!value) {
        return '—';
    }

    return new Date(value).toLocaleString('en-US', {
        month: 'short',
        day: 'numeric',
        year: 'numeric',
        hour: 'numeric',
        minute: '2-digit',
    });
}

function formatAge(value: string | null): string {
    if (!value) {
        return '';
    }

    const minutes = Math.max(
        0,
        Math.round((Date.now() - new Date(value).getTime()) / 60000),
    );

    if (minutes < 60) {
        return minutes === 1 ? '1 minute ago' : `${minutes} minutes ago`;
    }

    const hours = Math.round(minutes / 60);

    if (hours < 48) {
        return hours === 1 ? '1 hour ago' : `${hours} hours ago`;
    }

    return `${Math.round(hours / 24)} days ago`;
}

function toggleDetails(alertId: number): void {
    const next = new Set(expandedAlertIds.value);

    if (next.has(alertId)) {
        next.delete(alertId);
    } else {
        next.add(alertId);
    }

    expandedAlertIds.value = next;
}

function acknowledgeAlert(alert: AlertRow): void {
    router.patch(
        acknowledge(alert.id).url,
        {},
        {
            preserveScroll: true,
            onStart: () => (processingAlertId.value = alert.id),
            onFinish: () => (processingAlertId.value = null),
        },
    );
}

function assignAlert(alert: AlertRow, operatorId: number): void {
    router.patch(
        assign(alert.id).url,
        { assigned_to: operatorId },
        {
            preserveScroll: true,
            onStart: () => (processingAlertId.value = alert.id),
            onFinish: () => (processingAlertId.value = null),
        },
    );
}

function openResolveDialog(alert: AlertRow): void {
    selectedAlert.value = alert;
    resolveForm.reset();
    resolveForm.clearErrors();
    resolveDialogOpen.value = true;
}

function submitResolve(): void {
    if (selectedAlert.value === null) {
        return;
    }

    resolveForm.patch(resolve(selectedAlert.value.id).url, {
        preserveScroll: true,
        onSuccess: () => {
            resolveDialogOpen.value = false;
            selectedAlert.value = null;
        },
    });
}
</script>

<template>
    <Head title="Alerts" />

    <div class="prism-page" data-testid="alerts-page">
        <div class="prism-page-header">
            <Heading
                variant="small"
                title="Alerts"
                description="Review stock and expiry alerts. Acknowledge an alert, assign it to someone, and resolve it once the problem is handled."
            />
            <div
                class="prism-pill border-border bg-card px-3 py-1 text-muted-foreground shadow-2xs"
            >
                <BellRing aria-hidden="true" class="size-3.5 text-primary" />
                {{ summary.resolved_this_week }} resolved in the last 7 days
            </div>
        </div>

        <div class="grid grid-cols-1 gap-4 sm:grid-cols-2 xl:grid-cols-4">
            <button
                type="button"
                class="min-w-0 cursor-pointer rounded-xl border border-status-warning/30 bg-card p-4 text-left shadow-card transition hover:border-status-warning/50 focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none sm:p-5"
                :class="{
                    'ring-2 ring-status-warning/40':
                        status === 'unacknowledged',
                }"
                @click="status = 'unacknowledged'"
            >
                <div class="flex items-center justify-between gap-2">
                    <span class="text-sm font-semibold text-status-warning"
                        >Open</span
                    >
                    <AlertTriangle class="h-4 w-4 text-status-warning" />
                </div>
                <div class="mt-2 text-3xl font-semibold tabular-nums">
                    {{ summary.unacknowledged }}
                </div>
                <p class="mt-1 text-xs text-muted-foreground">
                    No one has acknowledged these yet.
                </p>
            </button>
            <button
                type="button"
                class="min-w-0 cursor-pointer rounded-xl border border-status-info/25 bg-card p-4 text-left shadow-card transition hover:border-status-info/45 focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none sm:p-5"
                :class="{
                    'ring-2 ring-status-info/40': status === 'acknowledged',
                }"
                @click="status = 'acknowledged'"
            >
                <div class="flex items-center justify-between gap-2">
                    <span class="text-sm font-semibold text-status-info"
                        >Acknowledged</span
                    >
                    <Clock3 class="h-4 w-4 text-status-info" />
                </div>
                <div class="mt-2 text-3xl font-semibold tabular-nums">
                    {{ summary.acknowledged }}
                </div>
                <p class="mt-1 text-xs text-muted-foreground">
                    Acknowledged and waiting to be resolved.
                </p>
            </button>
            <button
                type="button"
                class="min-w-0 cursor-pointer rounded-xl border border-primary/25 bg-card p-4 text-left shadow-card transition hover:border-primary/45 focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none sm:p-5"
                :class="{
                    'ring-2 ring-primary/40':
                        currentUserId !== null &&
                        assignedTo === String(currentUserId),
                }"
                @click="
                    status = 'active';
                    assignedTo = currentUserId ? String(currentUserId) : '';
                "
            >
                <div class="flex items-center justify-between gap-2">
                    <span class="text-sm font-semibold text-primary"
                        >Assigned to me</span
                    >
                    <UserCheck class="h-4 w-4 text-primary" />
                </div>
                <div class="mt-2 text-3xl font-semibold tabular-nums">
                    {{ summary.assigned_to_me }}
                </div>
                <p class="mt-1 text-xs text-muted-foreground">
                    Unresolved alerts you are responsible for.
                </p>
            </button>
            <div class="prism-panel p-4 sm:p-5">
                <div class="text-sm font-semibold text-muted-foreground">
                    Unresolved by type
                </div>
                <ul
                    v-if="Object.keys(summary.active_by_type).length"
                    class="mt-2 space-y-1.5 text-sm"
                >
                    <li
                        v-for="(count, alertType) in summary.active_by_type"
                        :key="alertType"
                    >
                        <button
                            type="button"
                            class="flex min-h-11 w-full cursor-pointer items-center justify-between gap-2 rounded-lg px-2 py-1 text-left hover:bg-muted/60 sm:min-h-8"
                            @click="
                                type = String(alertType);
                                status = 'active';
                            "
                        >
                            <span class="min-w-0 truncate">{{
                                typeLabel(String(alertType))
                            }}</span>
                            <span class="font-semibold tabular-nums">{{
                                count
                            }}</span>
                        </button>
                    </li>
                </ul>
                <p v-else class="mt-2 text-sm text-muted-foreground">
                    No unresolved alerts.
                </p>
            </div>
        </div>

        <div class="prism-panel overflow-hidden">
            <div
                class="flex flex-wrap gap-x-1 border-b border-border px-2 pt-2 sm:px-3"
                role="tablist"
                aria-label="Alert status"
            >
                <button
                    v-for="tab in statusTabs"
                    :key="tab.value"
                    type="button"
                    role="tab"
                    :aria-selected="status === tab.value"
                    class="-mb-px inline-flex min-h-11 shrink-0 cursor-pointer items-center gap-1.5 border-b-2 px-3 py-2 text-sm font-medium whitespace-nowrap transition-colors sm:min-h-10"
                    :class="
                        status === tab.value
                            ? 'border-primary text-primary'
                            : 'border-transparent text-muted-foreground hover:text-foreground'
                    "
                    @click="status = tab.value"
                >
                    {{ tab.label }}
                    <span
                        v-if="tab.count !== null"
                        class="rounded-full bg-muted px-1.5 py-0.5 text-xs tabular-nums"
                        >{{ tab.count }}</span
                    >
                </button>
            </div>

            <div class="prism-toolbar p-4">
                <Input
                    v-model="search"
                    type="search"
                    aria-label="Search alerts"
                    placeholder="Search by message, product, or product code"
                    class="sm:min-w-64 sm:flex-[2_1_18rem]"
                />
                <select
                    v-model="type"
                    aria-label="Alert type"
                    class="prism-field sm:w-auto sm:min-w-44 sm:flex-1"
                >
                    <option value="">All types</option>
                    <option
                        v-for="alertType in types"
                        :key="alertType"
                        :value="alertType"
                    >
                        {{ typeLabel(alertType) }}
                    </option>
                </select>
                <select
                    v-model="assignedTo"
                    aria-label="Assigned to"
                    class="prism-field sm:w-auto sm:min-w-44 sm:flex-1"
                >
                    <option value="">All people</option>
                    <option value="-1">Unassigned</option>
                    <option
                        v-for="operator in operators"
                        :key="operator.id"
                        :value="String(operator.id)"
                    >
                        {{ operator.name
                        }}{{ operator.id === currentUserId ? ' (you)' : '' }}
                    </option>
                </select>
                <Button v-if="hasFilters" variant="ghost" @click="clearFilters">
                    Clear filters
                </Button>
            </div>

            <div
                v-if="alerts.data.length === 0"
                class="flex flex-col items-center gap-2 border-t border-border px-4 py-12 text-center"
            >
                <CheckCircle2
                    aria-hidden="true"
                    class="size-8 text-status-success"
                />
                <p class="prism-section-title">{{ emptyState.title }}</p>
                <p class="max-w-md text-sm text-muted-foreground">
                    {{ emptyState.description }}
                </p>
            </div>

            <ul v-else class="divide-y divide-border border-t border-border">
                <li
                    v-for="alert in alerts.data"
                    :key="alert.id"
                    class="relative py-4 pr-4 pl-5 before:absolute before:inset-y-0 before:left-0 before:w-1 sm:pr-6 sm:pl-7"
                    :class="[
                        alert.is_active
                            ? severityMeta[alert.severity].stripe
                            : 'bg-muted/30 before:bg-status-success/60',
                    ]"
                    data-testid="alert-row"
                >
                    <div
                        class="flex flex-col gap-4 xl:flex-row xl:items-start xl:justify-between"
                    >
                        <div class="min-w-0 flex-1 space-y-1.5">
                            <div class="flex flex-wrap items-center gap-1.5">
                                <span
                                    v-if="alert.is_active"
                                    class="prism-pill"
                                    :class="
                                        severityMeta[alert.severity].classes
                                    "
                                >
                                    {{ severityMeta[alert.severity].label }}
                                </span>
                                <span
                                    class="prism-pill border-border bg-muted/50 text-foreground"
                                >
                                    {{ typeLabel(alert.type) }}
                                </span>
                                <span
                                    class="prism-pill"
                                    :class="stateMeta[stateOf(alert)].classes"
                                >
                                    {{ stateMeta[stateOf(alert)].label }}
                                </span>
                                <span
                                    class="text-xs whitespace-nowrap text-muted-foreground"
                                >
                                    {{ formatAge(alert.detected_at) }}
                                </span>
                            </div>

                            <p class="text-sm wrap-break-word text-foreground">
                                {{ alert.message }}
                            </p>

                            <div
                                class="flex flex-wrap items-center gap-x-4 gap-y-1 text-xs wrap-break-word text-muted-foreground tabular-nums"
                            >
                                <span v-if="alert.product" class="min-w-0">
                                    <Link
                                        :href="productShow(alert.product.id)"
                                        class="font-medium text-foreground/90 underline-offset-2 hover:text-primary hover:underline"
                                    >
                                        {{ alert.product.name }}
                                    </Link>
                                    <span class="ml-1 font-mono"
                                        >({{ alert.product.sku }})</span
                                    >
                                </span>
                                <span
                                    v-if="
                                        alert.product?.on_hand_qty !== null &&
                                        alert.product?.on_hand_qty !== undefined
                                    "
                                >
                                    In stock:
                                    <span
                                        class="font-semibold tabular-nums"
                                        :class="
                                            alert.product.on_hand_qty <= 0
                                                ? 'text-status-danger'
                                                : 'text-foreground/90'
                                        "
                                        >{{ alert.product.on_hand_qty }}</span
                                    >
                                    <template
                                        v-if="
                                            alert.product.reorder_threshold !==
                                            null
                                        "
                                    >
                                        · Reorder level:
                                        {{
                                            alert.product.reorder_threshold
                                        }}</template
                                    >
                                </span>
                                <span v-if="alert.stock_lot?.expires_at">
                                    Batch
                                    {{
                                        alert.stock_lot.reference_no ??
                                        `#${alert.stock_lot.id}`
                                    }}
                                    expires
                                    <span
                                        class="font-semibold text-foreground/90"
                                        >{{
                                            formatDisplayDate(
                                                alert.stock_lot.expires_at,
                                            )
                                        }}</span
                                    >
                                    ({{ alert.stock_lot.qty_remaining }} left)
                                </span>
                                <span>
                                    Assigned to:
                                    <span
                                        class="font-medium text-foreground/90"
                                        >{{
                                            alert.assigned_to?.name ??
                                            'Unassigned'
                                        }}</span
                                    >
                                </span>
                            </div>
                        </div>

                        <div
                            class="flex flex-col gap-2 sm:flex-row sm:flex-wrap sm:items-center xl:shrink-0 xl:justify-end"
                        >
                            <Button
                                v-if="alert.is_active && !alert.acknowledged_at"
                                size="sm"
                                :disabled="processingAlertId === alert.id"
                                data-testid="alert-acknowledge-button"
                                @click="acknowledgeAlert(alert)"
                            >
                                <Eye aria-hidden="true" class="size-4" />
                                Acknowledge
                            </Button>
                            <Button
                                v-else-if="alert.is_active"
                                size="sm"
                                class="border-status-success bg-status-success text-background hover:border-status-success hover:bg-status-success/90 dark:border-status-success dark:bg-status-success dark:text-background dark:hover:border-status-success dark:hover:bg-status-success/90"
                                :disabled="processingAlertId === alert.id"
                                data-testid="alert-resolve-button"
                                @click="openResolveDialog(alert)"
                            >
                                <CheckCircle2
                                    aria-hidden="true"
                                    class="size-4"
                                />
                                Resolve
                            </Button>

                            <DropdownMenu v-if="alert.is_active">
                                <DropdownMenuTrigger as-child>
                                    <Button
                                        size="sm"
                                        variant="outline"
                                        :disabled="
                                            processingAlertId === alert.id
                                        "
                                        data-testid="alert-assign-button"
                                    >
                                        <UserPlus
                                            aria-hidden="true"
                                            class="size-4"
                                        />
                                        {{
                                            alert.assigned_to
                                                ? 'Reassign'
                                                : 'Assign'
                                        }}
                                        <ChevronDown
                                            aria-hidden="true"
                                            class="size-4"
                                        />
                                    </Button>
                                </DropdownMenuTrigger>
                                <DropdownMenuContent
                                    align="end"
                                    class="max-h-80 w-64 max-w-[calc(100vw-2rem)] overflow-y-auto"
                                >
                                    <DropdownMenuLabel class="text-xs">
                                        Assign to an Admin or Supply Head
                                    </DropdownMenuLabel>
                                    <DropdownMenuSeparator />
                                    <DropdownMenuItem
                                        v-for="operator in operators"
                                        :key="operator.id"
                                        :disabled="
                                            alert.assigned_to?.id ===
                                            operator.id
                                        "
                                        @select="
                                            assignAlert(alert, operator.id)
                                        "
                                    >
                                        <div class="min-w-0">
                                            <div
                                                class="truncate text-sm"
                                                :title="operator.name"
                                            >
                                                {{ operator.name
                                                }}{{
                                                    operator.id ===
                                                    currentUserId
                                                        ? ' (you)'
                                                        : ''
                                                }}
                                            </div>
                                            <div
                                                class="truncate text-xs text-muted-foreground"
                                                :title="operator.email"
                                            >
                                                {{ operator.email }}
                                            </div>
                                        </div>
                                    </DropdownMenuItem>
                                </DropdownMenuContent>
                            </DropdownMenu>

                            <Button
                                size="sm"
                                variant="ghost"
                                :aria-expanded="expandedAlertIds.has(alert.id)"
                                @click="toggleDetails(alert.id)"
                            >
                                History
                                <ChevronDown
                                    aria-hidden="true"
                                    class="size-4 transition-transform"
                                    :class="{
                                        'rotate-180': expandedAlertIds.has(
                                            alert.id,
                                        ),
                                    }"
                                />
                            </Button>
                        </div>
                    </div>

                    <div
                        v-if="expandedAlertIds.has(alert.id)"
                        class="mt-4 grid grid-cols-1 gap-4 rounded-lg border border-border bg-muted/30 p-4 text-sm sm:grid-cols-[minmax(0,1fr)_auto] sm:text-xs"
                    >
                        <ol class="min-w-0 space-y-2 wrap-break-word">
                            <li class="flex gap-2">
                                <span
                                    class="mt-1 h-2 w-2 shrink-0 rounded-full bg-status-warning"
                                />
                                <span>
                                    <span class="font-semibold">Created</span>
                                    · {{ formatDate(alert.detected_at) }}
                                </span>
                            </li>
                            <li class="flex gap-2">
                                <span
                                    class="mt-1 h-2 w-2 shrink-0 rounded-full"
                                    :class="
                                        alert.acknowledged_at
                                            ? 'bg-status-info'
                                            : 'bg-border'
                                    "
                                />
                                <span v-if="alert.acknowledged_at">
                                    <span class="font-semibold"
                                        >Acknowledged</span
                                    >
                                    by
                                    {{
                                        alert.acknowledged_by?.name ??
                                        'an unknown user'
                                    }}
                                    · {{ formatDate(alert.acknowledged_at) }}
                                </span>
                                <span v-else class="text-muted-foreground"
                                    >Not acknowledged yet</span
                                >
                            </li>
                            <li class="flex gap-2">
                                <span
                                    class="mt-1 h-2 w-2 shrink-0 rounded-full"
                                    :class="
                                        alert.resolved_at
                                            ? 'bg-status-success'
                                            : 'bg-border'
                                    "
                                />
                                <span v-if="alert.resolved_at">
                                    <span class="font-semibold">Resolved</span>
                                    <template v-if="alert.resolved_by">
                                        by
                                        {{ alert.resolved_by.name }}</template
                                    >
                                    <template v-else>
                                        automatically when stock was
                                        restored</template
                                    >
                                    · {{ formatDate(alert.resolved_at) }}
                                    <span
                                        v-if="alert.resolution_notes"
                                        class="mt-1 block rounded-md bg-background/80 px-2 py-1 text-foreground/90"
                                        >“{{ alert.resolution_notes }}”</span
                                    >
                                </span>
                                <span v-else class="text-muted-foreground"
                                    >Not resolved yet</span
                                >
                            </li>
                        </ol>
                        <div v-if="alert.product" class="flex flex-col gap-1">
                            <Link
                                :href="productShow(alert.product.id)"
                                class="inline-flex min-h-11 items-center gap-1.5 font-medium text-primary hover:underline sm:min-h-8"
                            >
                                <ExternalLink
                                    aria-hidden="true"
                                    class="size-3.5 shrink-0"
                                />
                                View product details
                            </Link>
                            <Link
                                v-if="alert.type !== 'expiring'"
                                :href="forecastShow(alert.product.id)"
                                class="inline-flex min-h-11 items-center gap-1.5 font-medium text-primary hover:underline sm:min-h-8"
                            >
                                <ExternalLink
                                    aria-hidden="true"
                                    class="size-3.5 shrink-0"
                                />
                                View usage forecast
                            </Link>
                        </div>
                    </div>
                </li>
            </ul>
        </div>

        <AdminPagination :links="alerts.links" />

        <Dialog v-model:open="resolveDialogOpen">
            <DialogContent class="sm:max-w-md">
                <DialogHeader>
                    <DialogTitle>Resolve this alert?</DialogTitle>
                    <DialogDescription class="wrap-break-word">
                        {{ selectedAlert?.message }}
                        <span class="mt-2 block"
                            >The alert will move to the Resolved tab.</span
                        >
                    </DialogDescription>
                </DialogHeader>
                <div class="grid min-w-0 gap-2">
                    <Label for="resolution-notes">Notes (optional)</Label>
                    <textarea
                        id="resolution-notes"
                        v-model="resolveForm.resolution_notes"
                        rows="4"
                        maxlength="2000"
                        class="prism-field"
                        placeholder="Describe what was done, for example: Created a purchase order for 200 units."
                    />
                    <InputError
                        :message="resolveForm.errors.resolution_notes"
                    />
                </div>
                <DialogFooter class="gap-2">
                    <DialogClose as-child>
                        <Button variant="ghost" type="button">Cancel</Button>
                    </DialogClose>
                    <Button
                        :disabled="resolveForm.processing"
                        data-testid="alert-resolve-confirm"
                        @click="submitResolve"
                    >
                        {{ resolveForm.processing ? 'Resolving…' : 'Resolve' }}
                    </Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>
    </div>
</template>
