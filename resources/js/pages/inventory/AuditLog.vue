<script setup lang="ts">
import { Head, Link, router } from '@inertiajs/vue3';
import {
    ChevronDown,
    Download,
    History,
    RotateCcw,
    ShieldAlert,
} from 'lucide-vue-next';
import { computed, onMounted, onUnmounted, ref, watch } from 'vue';
import Heading from '@/components/Heading.vue';
import TableSkeleton from '@/components/TableSkeleton.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import { useAppNavigation } from '@/composables/useAppNavigation';
import { shouldApplyDebouncedVisit } from '@/lib/inertiaNavigation';
import { statusLabel } from '@/lib/statusLabels';
import {
    exportMethod as auditLogsExport,
    index as auditLogsIndex,
} from '@/routes/inventory/audit-logs';

defineOptions({
    layout: {
        breadcrumbs: [{ title: 'Activity log', href: auditLogsIndex() }],
    },
});

interface LogChange {
    field: string;
    label: string;
    old_value: string;
    new_value: string;
}

type ActionTone = 'danger' | 'success' | 'info' | 'movement' | 'neutral';

interface LogEntry {
    id: number;
    action: string;
    action_label: string;
    action_tone: ActionTone;
    model_type: string;
    model_label: string;
    model_id: number | null;
    description: string;
    user: { id: number; name: string; email: string } | null;
    created_at: string;
    ip_address: string | null;
    changes: LogChange[];
}

interface PaginationLink {
    url: string | null;
    label: string;
    active: boolean;
}

type Option = { value: string; label: string };

const props = defineProps<{
    logs: {
        data: LogEntry[];
        links: PaginationLink[];
        current_page: number;
        last_page: number;
        total: number;
        from: number | null;
        to: number | null;
    };
    filters: {
        search: string;
        action: string;
        model_type: string;
        user_id: number;
        date_from: string;
        date_to: string;
        sort: 'newest' | 'oldest';
    };
    filterOptions: {
        actions: Option[];
        modelTypes: Option[];
        users: { id: number; name: string; email: string }[];
    };
    alerts: {
        title: string;
        description: string;
        severity: 'high' | 'medium' | 'low';
    }[];
}>();

const search = ref(props.filters.search);
const action = ref(props.filters.action || 'all');
const modelType = ref(props.filters.model_type || 'all');
const userId = ref(
    props.filters.user_id > 0 ? String(props.filters.user_id) : 'all',
);
const dateFrom = ref(props.filters.date_from);
const dateTo = ref(props.filters.date_to);
const sort = ref<'newest' | 'oldest'>(props.filters.sort ?? 'newest');
const isRefreshing = ref(false);
const lastUpdatedAt = ref<Date | null>(null);
const expandedLogIds = ref<Set<number>>(new Set());
const { isNavigating } = useAppNavigation();

let pollTimer: number | null = null;

const hasActiveFilters = computed(() =>
    Boolean(
        search.value ||
        action.value !== 'all' ||
        modelType.value !== 'all' ||
        userId.value !== 'all' ||
        dateFrom.value ||
        dateTo.value,
    ),
);

const dateRangeInvalid = computed(() =>
    Boolean(dateFrom.value && dateTo.value && dateTo.value < dateFrom.value),
);

const hasAppliedFilters = computed(() =>
    Boolean(
        props.filters.search ||
        props.filters.action ||
        props.filters.model_type ||
        props.filters.user_id > 0 ||
        props.filters.date_from ||
        props.filters.date_to,
    ),
);

const resultSummary = computed(() => {
    if (props.logs.total === 0) {
        return hasAppliedFilters.value
            ? 'No matching entries'
            : 'No entries yet';
    }

    return `Showing ${props.logs.from ?? 0}–${props.logs.to ?? 0} of ${props.logs.total.toLocaleString()} ${props.logs.total === 1 ? 'entry' : 'entries'}`;
});

function currentQuery() {
    return {
        search: search.value || undefined,
        action: action.value === 'all' ? undefined : action.value,
        model_type: modelType.value === 'all' ? undefined : modelType.value,
        user_id: userId.value === 'all' ? undefined : userId.value,
        date_from: dateFrom.value || undefined,
        date_to: dateTo.value || undefined,
        sort: sort.value === 'newest' ? undefined : sort.value,
    };
}

function applyFilters(): void {
    if (dateRangeInvalid.value) {
        return;
    }

    router.get(auditLogsIndex().url, currentQuery(), {
        preserveState: true,
        preserveScroll: true,
        onStart: () => {
            isRefreshing.value = true;
        },
        onFinish: () => {
            isRefreshing.value = false;
            lastUpdatedAt.value = new Date();
        },
    });
}

function resetFilters(): void {
    search.value = '';
    action.value = 'all';
    modelType.value = 'all';
    userId.value = 'all';
    dateFrom.value = '';
    dateTo.value = '';
    applyFilters();
}

// Selects apply immediately; free-text search and dates apply on Enter or "Apply".
watch([action, modelType, userId, sort], applyFilters);

function setQuickRange(days: number): void {
    const today = new Date();
    const from = new Date();
    from.setDate(today.getDate() - (days - 1));
    dateFrom.value = toDateInput(from);
    dateTo.value = toDateInput(today);
    applyFilters();
}

function toDateInput(date: Date): string {
    const month = String(date.getMonth() + 1).padStart(2, '0');
    const day = String(date.getDate()).padStart(2, '0');

    return `${date.getFullYear()}-${month}-${day}`;
}

function toggleChanges(logId: number): void {
    const next = new Set(expandedLogIds.value);

    if (next.has(logId)) {
        next.delete(logId);
    } else {
        next.add(logId);
    }

    expandedLogIds.value = next;
}

function pollLogs(): void {
    if (
        document.visibilityState !== 'visible' ||
        isNavigating.value ||
        !shouldApplyDebouncedVisit('/inventory/audit-logs')
    ) {
        return;
    }

    router.reload({
        only: ['logs', 'alerts'],
        preserveScroll: true,
        preserveState: true,
        onFinish: () => {
            lastUpdatedAt.value = new Date();
        },
    } as Record<string, unknown>);
}

function startPolling(): void {
    stopPolling();
    pollTimer = window.setInterval(pollLogs, 15000);
}

function stopPolling(): void {
    if (pollTimer !== null) {
        window.clearInterval(pollTimer);
        pollTimer = null;
    }
}

function handleVisibilityChange(): void {
    if (document.visibilityState === 'visible') {
        pollLogs();
        startPolling();

        return;
    }

    stopPolling();
}

function exportCsv(): void {
    window.location.href = auditLogsExport.url({ query: currentQuery() });
}

function formatDate(date: string): string {
    return new Date(date).toLocaleString('en-US', {
        month: 'short',
        day: 'numeric',
        year: 'numeric',
        hour: 'numeric',
        minute: '2-digit',
        hour12: true,
    });
}

function formatRelativeUpdate(): string {
    if (!lastUpdatedAt.value) {
        return 'Updates every 15 seconds';
    }

    return `Last updated at ${lastUpdatedAt.value.toLocaleTimeString('en-US', {
        hour: 'numeric',
        minute: '2-digit',
    })}`;
}

const actionLabels: Record<string, string> = {
    issue: 'Released',
    issued: 'Released',
    receive_batch: 'Multiple items received',
    force_delete: 'Deleted permanently',
    reactivate: 'Activated',
    revoke_sessions: 'Signed out of all sessions',
    handover_initiate: 'Handover started',
    cycle_count: 'Stock count recorded',
    audit_export: 'Activity log exported',
};

const modelLabels: Record<string, string> = {
    Requisition: 'Request',
    RequisitionLine: 'Request item',
    RequisitionTemplate: 'Request template',
    PurchaseOrderLine: 'Purchase order item',
    InventoryAlert: 'Alert',
    InventoryCountLine: 'Count item',
    AssetLifecycleEvent: 'Asset status change',
    Origin: 'Source',
    StockLot: 'Batch',
    StockMovement: 'Stock change',
    UnitOfMeasurement: 'Unit',
};

const fieldLabels: Record<string, string> = {
    sku: 'Product code',
    tag_code: 'Asset tag',
    serial_number: 'Serial number',
    qty: 'Quantity',
    on_hand_qty: 'In stock',
    current_on_hand_qty: 'In stock',
    reorder_threshold: 'Reorder level',
    reorder_point_qty: 'Reorder level',
    recommended_reorder_qty: 'Suggested restock quantity',
    safety_stock_days: 'Reserve stock (days)',
    lead_time_days: 'Delivery time (days)',
    unit_of_measurement_id: 'Unit',
    origin_id: 'Source',
    requester_id: 'Requested by',
    requester_position_id: 'Requesting position',
    requisition_id: 'Request',
    performed_by: 'Done by',
    performed_at: 'Date done',
    issued_by: 'Released by',
    issued_at: 'Date released',
    issued_position_id: 'Released to position',
    created_at: 'Date created',
    deleted_at: 'Date deleted',
    received_at: 'Date received',
    expires_at: 'Expiry date',
    warranty_expires_at: 'Warranty expiry date',
    stock_lot_id: 'Batch',
    movement_type: 'Type of stock change',
    adjustment_movement_id: 'Adjustment record',
    qty_delta: 'Change in quantity',
    qty_issued: 'Quantity released',
    expected_qty_snapshot: 'Expected quantity',
    expected_qty_at_count: 'Expected quantity at count',
    variance_qty: 'Difference',
    inventory_count_session_id: 'Count',
    lifecycle_status: 'Service status',
    from_lifecycle_status: 'Previous service status',
    to_lifecycle_status: 'New service status',
    condition_status: 'Condition',
    reference_no: 'Reference number',
};

function actionLabel(value: string, fallback: string): string {
    return actionLabels[value] ?? fallback;
}

function modelLabel(value: string, fallback: string): string {
    return modelLabels[value] ?? statusLabel(fallback);
}

function byLabel(a: Option, b: Option): number {
    return a.label.localeCompare(b.label);
}

const actionOptions = computed(() =>
    props.filterOptions.actions
        .map((item) => ({
            value: item.value,
            label: actionLabel(item.value, item.label),
        }))
        .sort(byLabel),
);

const modelTypeOptions = computed(() =>
    props.filterOptions.modelTypes
        .map((item) => ({
            value: item.value,
            label: modelLabel(item.value, item.label),
        }))
        .sort(byLabel),
);

function fieldName(change: LogChange): string {
    return change.field.split('.').pop() ?? change.field;
}

function fieldLabel(change: LogChange, modelTypeValue: string): string {
    const name = fieldName(change);

    if (name === 'reference_no' && modelTypeValue === 'StockLot') {
        return 'Batch number';
    }

    return (
        fieldLabels[name] ??
        statusLabel(change.label.replace(/\bqty\b/i, 'quantity'))
    );
}

function changeValue(change: LogChange, value: string): string {
    const name = fieldName(change);
    const isStatusField =
        name === 'type' ||
        name === 'movement_type' ||
        name === 'status' ||
        name.endsWith('_status');

    if (!isStatusField || !/^[A-Za-z_]+$/.test(value)) {
        return value;
    }

    if (name === 'movement_type') {
        const movementLabels: Record<string, string> = {
            issue: 'Released',
            receive: 'Received',
            cycle_count: 'Stock count',
            return: 'Returned',
            transfer: 'Transferred',
        };

        return movementLabels[value] ?? statusLabel(value);
    }

    return statusLabel(value);
}

const toneClasses: Record<ActionTone, string> = {
    danger: 'border-status-danger/25 bg-status-danger/10 text-status-danger',
    success:
        'border-status-success/25 bg-status-success/10 text-status-success',
    info: 'border-status-info/25 bg-status-info/10 text-status-info',
    movement:
        'border-status-warning/30 bg-status-warning/10 text-status-warning',
    neutral: 'border-border bg-muted/60 text-muted-foreground',
};

function actionClass(tone: ActionTone): string {
    return toneClasses[tone] ?? toneClasses.neutral;
}

onMounted(() => {
    startPolling();
    document.addEventListener('visibilitychange', handleVisibilityChange);
});

onUnmounted(() => {
    stopPolling();
    document.removeEventListener('visibilitychange', handleVisibilityChange);
});

watch(isNavigating, (navigating) => {
    if (navigating) {
        stopPolling();

        return;
    }

    if (!shouldApplyDebouncedVisit('/inventory/audit-logs')) {
        return;
    }

    if (document.visibilityState === 'visible') {
        startPolling();
    }
});
</script>

<template>
    <Head title="Activity log" />

    <div class="prism-page" data-testid="audit-logs-page">
        <div class="prism-page-header">
            <Heading
                variant="small"
                title="Activity log"
                description="See who made changes in PRISM and when. You can view and export these entries, but you can't edit them."
            />
            <div class="prism-actions sm:gap-3">
                <span class="text-xs text-muted-foreground tabular-nums">
                    {{ formatRelativeUpdate() }}
                </span>
                <Button
                    variant="outline"
                    size="sm"
                    class="rounded-lg"
                    data-testid="audit-export-button"
                    @click="exportCsv"
                >
                    <Download aria-hidden="true" class="h-3.5 w-3.5" />
                    Export CSV
                </Button>
            </div>
        </div>

        <div
            v-if="alerts.length"
            class="grid grid-cols-1 gap-3 lg:grid-cols-2 xl:grid-cols-3"
        >
            <div
                v-for="(alert, i) in alerts"
                :key="i"
                class="flex min-w-0 items-start gap-3 rounded-xl border p-4"
                :class="{
                    'border-status-danger/30 bg-status-danger/5 text-status-danger':
                        alert.severity === 'high',
                    'border-status-warning/30 bg-status-warning/5 text-status-warning':
                        alert.severity === 'medium',
                    'border-status-info/30 bg-status-info/5 text-status-info':
                        alert.severity === 'low',
                }"
            >
                <ShieldAlert
                    aria-hidden="true"
                    class="mt-0.5 h-4 w-4 shrink-0"
                />
                <div class="min-w-0 wrap-break-word">
                    <div class="text-sm font-semibold">{{ alert.title }}</div>
                    <div class="mt-0.5 text-xs leading-relaxed text-foreground">
                        {{ alert.description }}
                    </div>
                </div>
            </div>
        </div>

        <form
            class="prism-panel prism-panel-body"
            @submit.prevent="applyFilters"
        >
            <div class="grid grid-cols-1 gap-4 sm:grid-cols-2 xl:grid-cols-4">
                <div class="grid min-w-0 gap-1.5 sm:col-span-2">
                    <Label for="audit-search">Search activity log</Label>
                    <Input
                        id="audit-search"
                        v-model="search"
                        type="search"
                        data-shortcut="search"
                        placeholder="Search by name or description"
                        class="rounded-lg"
                    />
                </div>
                <div class="grid min-w-0 gap-1.5">
                    <Label for="audit-user">Done by</Label>
                    <Select v-model="userId">
                        <SelectTrigger
                            id="audit-user"
                            class="w-full min-w-0 rounded-lg"
                        >
                            <SelectValue placeholder="All users" />
                        </SelectTrigger>
                        <SelectContent>
                            <SelectItem value="all">All users</SelectItem>
                            <SelectItem
                                v-for="user in filterOptions.users"
                                :key="user.id"
                                :value="String(user.id)"
                            >
                                {{ user.name }}
                            </SelectItem>
                        </SelectContent>
                    </Select>
                </div>
                <div class="grid min-w-0 gap-1.5">
                    <Label for="audit-action">Action</Label>
                    <Select v-model="action">
                        <SelectTrigger
                            id="audit-action"
                            class="w-full min-w-0 rounded-lg"
                        >
                            <SelectValue placeholder="All actions" />
                        </SelectTrigger>
                        <SelectContent>
                            <SelectItem value="all">All actions</SelectItem>
                            <SelectItem
                                v-for="item in actionOptions"
                                :key="item.value"
                                :value="item.value"
                            >
                                {{ item.label }}
                            </SelectItem>
                        </SelectContent>
                    </Select>
                </div>
                <div class="grid min-w-0 gap-1.5">
                    <Label for="audit-model">Record type</Label>
                    <Select v-model="modelType">
                        <SelectTrigger
                            id="audit-model"
                            class="w-full min-w-0 rounded-lg"
                        >
                            <SelectValue placeholder="All record types" />
                        </SelectTrigger>
                        <SelectContent>
                            <SelectItem value="all"
                                >All record types</SelectItem
                            >
                            <SelectItem
                                v-for="item in modelTypeOptions"
                                :key="item.value"
                                :value="item.value"
                            >
                                {{ item.label }}
                            </SelectItem>
                        </SelectContent>
                    </Select>
                </div>
                <div class="grid min-w-0 gap-1.5">
                    <Label for="audit-date-from">From</Label>
                    <Input
                        id="audit-date-from"
                        v-model="dateFrom"
                        type="date"
                        class="rounded-lg tabular-nums"
                    />
                </div>
                <div class="grid min-w-0 gap-1.5">
                    <Label for="audit-date-to">To</Label>
                    <Input
                        id="audit-date-to"
                        v-model="dateTo"
                        type="date"
                        class="rounded-lg tabular-nums"
                        :min="dateFrom || undefined"
                        :aria-invalid="dateRangeInvalid"
                        :aria-describedby="
                            dateRangeInvalid ? 'audit-date-error' : undefined
                        "
                    />
                </div>
                <div class="grid min-w-0 gap-1.5">
                    <Label for="audit-sort">Sort by</Label>
                    <Select v-model="sort">
                        <SelectTrigger
                            id="audit-sort"
                            class="w-full min-w-0 rounded-lg"
                        >
                            <SelectValue />
                        </SelectTrigger>
                        <SelectContent>
                            <SelectItem value="newest">Newest first</SelectItem>
                            <SelectItem value="oldest">Oldest first</SelectItem>
                        </SelectContent>
                    </Select>
                </div>
            </div>
            <p
                v-if="dateRangeInvalid"
                id="audit-date-error"
                role="alert"
                class="mt-3 text-sm font-medium text-status-danger"
            >
                The end date must be on or after the start date.
            </p>
            <div
                class="mt-4 flex flex-col gap-3 border-t border-border pt-4 sm:flex-row sm:flex-wrap sm:items-center sm:justify-between"
            >
                <div class="flex min-w-0 flex-wrap items-center gap-2">
                    <span
                        class="w-full text-xs font-medium text-muted-foreground sm:mr-1 sm:w-auto"
                        >Date range</span
                    >
                    <Button
                        v-for="range in [
                            { days: 1, label: 'Today' },
                            { days: 7, label: 'Last 7 days' },
                            { days: 30, label: 'Last 30 days' },
                        ]"
                        :key="range.days"
                        type="button"
                        variant="outline"
                        size="sm"
                        class="flex-1 rounded-full px-3 text-xs sm:flex-none"
                        @click="setQuickRange(range.days)"
                    >
                        {{ range.label }}
                    </Button>
                </div>
                <div class="prism-actions sm:ml-auto">
                    <Button
                        v-if="hasActiveFilters"
                        type="button"
                        variant="ghost"
                        size="sm"
                        @click="resetFilters"
                    >
                        <RotateCcw aria-hidden="true" class="h-3.5 w-3.5" />
                        Clear filters
                    </Button>
                    <Button
                        type="submit"
                        size="sm"
                        :disabled="isRefreshing || dateRangeInvalid"
                    >
                        Apply filters
                    </Button>
                </div>
            </div>
        </form>

        <div class="prism-panel">
            <div
                class="flex flex-wrap items-center justify-between gap-x-3 gap-y-1 border-b border-border px-4 py-3 sm:px-6"
            >
                <div class="prism-section-title flex items-center gap-2">
                    <History
                        aria-hidden="true"
                        class="h-4 w-4 shrink-0 text-primary"
                    />
                    Activity
                </div>
                <div
                    class="text-xs text-muted-foreground tabular-nums"
                    data-testid="audit-result-summary"
                >
                    {{ resultSummary }}
                </div>
            </div>

            <div v-if="isRefreshing" class="overflow-hidden p-4 sm:p-6">
                <TableSkeleton :rows="6" :columns="5" />
            </div>

            <div
                v-else-if="logs.data.length === 0"
                class="flex flex-col items-center gap-2 px-4 py-10 text-center sm:py-14"
            >
                <History
                    aria-hidden="true"
                    class="h-8 w-8 text-muted-foreground"
                />
                <p class="text-sm font-medium">
                    {{
                        hasAppliedFilters
                            ? 'No matching entries'
                            : 'No activity yet'
                    }}
                </p>
                <p class="max-w-sm text-sm text-muted-foreground">
                    {{
                        hasAppliedFilters
                            ? 'Try a different search or clear your filters.'
                            : 'Activity will appear here as people use PRISM.'
                    }}
                </p>
            </div>

            <ul v-else class="divide-y divide-border">
                <li
                    v-for="log in logs.data"
                    :key="log.id"
                    class="px-4 py-4 sm:px-6"
                    data-testid="audit-log-entry"
                >
                    <div
                        class="grid grid-cols-1 gap-2 lg:grid-cols-[11rem_minmax(0,1fr)_auto] lg:items-start lg:gap-4"
                    >
                        <div
                            class="flex min-w-0 flex-wrap gap-x-3 gap-y-0.5 text-xs text-muted-foreground tabular-nums lg:block"
                        >
                            <div class="font-medium text-foreground">
                                {{ formatDate(log.created_at) }}
                            </div>
                            <div
                                v-if="log.ip_address"
                                class="font-mono wrap-break-word lg:mt-0.5"
                            >
                                {{ log.ip_address }}
                            </div>
                        </div>

                        <div class="min-w-0 space-y-1.5">
                            <div class="flex flex-wrap items-center gap-2">
                                <span
                                    class="prism-pill max-w-full font-semibold"
                                    :class="actionClass(log.action_tone)"
                                    :title="log.action"
                                >
                                    <span class="truncate">{{
                                        actionLabel(
                                            log.action,
                                            log.action_label,
                                        )
                                    }}</span>
                                </span>
                                <span
                                    class="min-w-0 text-xs font-medium wrap-break-word text-muted-foreground tabular-nums"
                                >
                                    {{
                                        modelLabel(
                                            log.model_type,
                                            log.model_label,
                                        )
                                    }}<template v-if="log.model_id">
                                        #{{ log.model_id }}</template
                                    >
                                </span>
                            </div>
                            <p class="text-sm wrap-break-word text-foreground">
                                {{ log.description }}
                            </p>
                            <p
                                class="text-xs wrap-break-word text-muted-foreground"
                            >
                                Done by
                                <span class="font-medium text-foreground">{{
                                    log.user?.name ?? 'System'
                                }}</span>
                                <template v-if="log.user?.email">
                                    · {{ log.user.email }}</template
                                >
                            </p>
                        </div>

                        <div
                            class="lg:text-right"
                            :class="{ 'hidden lg:block': !log.changes.length }"
                        >
                            <Button
                                v-if="log.changes.length > 0"
                                type="button"
                                variant="ghost"
                                size="sm"
                                class="-ml-2 px-2 tabular-nums sm:text-xs lg:ml-0"
                                :aria-expanded="expandedLogIds.has(log.id)"
                                :aria-controls="`audit-changes-${log.id}`"
                                @click="toggleChanges(log.id)"
                            >
                                {{ log.changes.length }}
                                {{
                                    log.changes.length === 1
                                        ? 'change'
                                        : 'changes'
                                }}
                                <ChevronDown
                                    aria-hidden="true"
                                    class="h-3.5 w-3.5 transition-transform"
                                    :class="{
                                        'rotate-180': expandedLogIds.has(
                                            log.id,
                                        ),
                                    }"
                                />
                            </Button>
                        </div>
                    </div>

                    <div
                        v-if="
                            log.changes.length > 0 && expandedLogIds.has(log.id)
                        "
                        :id="`audit-changes-${log.id}`"
                        class="prism-table-scroll mt-3 rounded-lg border border-border lg:ml-48 lg:w-auto"
                    >
                        <table class="w-full table-fixed text-xs">
                            <thead
                                class="bg-muted/50 text-left text-muted-foreground"
                            >
                                <tr
                                    class="[&>th]:px-3 [&>th]:py-2 [&>th]:font-semibold"
                                >
                                    <th class="w-1/4">Field</th>
                                    <th class="w-[37.5%]">Before</th>
                                    <th class="w-[37.5%]">After</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-border">
                                <tr
                                    v-for="change in log.changes"
                                    :key="`${log.id}-${change.field}`"
                                    class="align-top [&>td]:px-3 [&>td]:py-2"
                                >
                                    <td class="font-medium wrap-break-word">
                                        {{ fieldLabel(change, log.model_type) }}
                                    </td>
                                    <td
                                        class="wrap-anywhere text-status-danger"
                                    >
                                        {{
                                            changeValue(
                                                change,
                                                change.old_value,
                                            )
                                        }}
                                    </td>
                                    <td
                                        class="wrap-anywhere text-status-success"
                                    >
                                        {{
                                            changeValue(
                                                change,
                                                change.new_value,
                                            )
                                        }}
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </li>
            </ul>
        </div>

        <nav
            v-if="logs.links.length > 3"
            aria-label="Activity log pages"
            class="flex flex-wrap items-center justify-center gap-1"
        >
            <Button
                v-for="(link, i) in logs.links"
                :key="i"
                variant="ghost"
                size="sm"
                :disabled="!link.url"
                as-child
                class="min-w-11 px-3 tabular-nums sm:min-w-8 sm:text-xs"
                :class="
                    link.active ? 'bg-primary/10 font-medium text-primary' : ''
                "
            >
                <Link
                    v-if="link.url"
                    :href="link.url"
                    preserve-scroll
                    preserve-state
                >
                    <span v-html="link.label" />
                </Link>
                <span v-else v-html="link.label" />
            </Button>
        </nav>
    </div>
</template>
