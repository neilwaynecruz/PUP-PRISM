<script setup lang="ts">
import type {
    CalendarOptions,
    DateSelectArg,
    EventClickArg,
} from '@fullcalendar/core';
import dayGridPlugin from '@fullcalendar/daygrid';
import interactionPlugin from '@fullcalendar/interaction';
import type { DateClickArg } from '@fullcalendar/interaction';
import timeGridPlugin from '@fullcalendar/timegrid';
import FullCalendar from '@fullcalendar/vue3';
import { Form, Head, Link, router } from '@inertiajs/vue3';
import '@/../css/fullcalendar.css';
import {
    computed,
    defineAsyncComponent,
    nextTick,
    onBeforeUnmount,
    onMounted,
    ref,
    watch,
} from 'vue';
import BookingController from '@/actions/App/Http/Controllers/Inventory/BookingController';
import AdminPagination from '@/components/admin/AdminPagination.vue';
import Heading from '@/components/Heading.vue';
import InputError from '@/components/InputError.vue';
import ToastUndo from '@/components/ToastUndo.vue';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import {
    Dialog,
    DialogClose,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';

const QrScannerDialog = defineAsyncComponent(
    () => import('@/components/inventory/QrScannerDialog.vue'),
);
import { useBulkSelection } from '@/composables/useBulkSelection';
import { getGlobalUndoManager } from '@/composables/useUndoManager';
import { shouldApplyDebouncedVisit } from '@/lib/inertiaNavigation';
import { statusLabel } from '@/lib/statusLabels';
import {
    bulkApprove as bookingsBulkApprove,
    bulkReject as bookingsBulkReject,
    destroy as bookingsDestroy,
    index as bookingsIndex,
    show as bookingsShow,
    trash as bookingsTrash,
} from '@/routes/inventory/bookings';

type AssetOption = {
    id: number;
    tag_code: string;
    status: string;
    name: string | null;
    position: {
        title: string;
        department: string | null;
    } | null;
};

type BookingBase = {
    id: number;
    asset_id: number;
    asset_label?: string | null;
    title: string;
    start: string;
    end: string;
    status: 'Requested' | 'Approved' | 'Rejected' | 'Cancelled';
    requester: {
        name: string;
        email: string;
    } | null;
    requester_position: {
        title: string;
        department: string | null;
    } | null;
    approver: {
        name: string;
        email: string;
    } | null;
    can_delete: boolean;
};

type BookingEvent = BookingBase & {
    requester_id: number;
};

type PaginationLink = { url: string | null; label: string; active: boolean };
type Paginated<T> = {
    data: T[];
    links: PaginationLink[];
    current_page: number;
    last_page: number;
    per_page: number;
    total: number;
};

const props = defineProps<{
    filters: {
        asset_search: string;
        search: string;
        status: string | null;
        date_from: string | null;
        date_to: string | null;
        requester_id: number | null;
    };
    statusOptions: Array<{ value: string; label: string }>;
    assets: AssetOption[];
    calendar_events: Array<
        Pick<
            BookingEvent,
            'id' | 'asset_id' | 'title' | 'start' | 'end' | 'status'
        >
    >;
    approval_queue: Omit<BookingEvent, 'requester_id'>[];
    bookings: Paginated<BookingEvent>;
    exportUrls: { csv: string; pdf: string };
    can: { approve: boolean };
    timezone: string;
}>();

defineOptions({
    name: 'BookingIndexPage',
    layout: {
        breadcrumbs: [{ title: 'Bookings', href: bookingsIndex() }],
    },
});

const selectedAssetId = ref<string>('');
const startAt = ref<string>('');
const endAt = ref<string>('');
const purpose = ref<string>('');
const assetSearch = ref<string>(props.filters.asset_search ?? '');
const listSearch = ref<string>(props.filters.search ?? '');
const listStatus = ref<string>(props.filters.status ?? 'all');
const listDateFrom = ref<string>(props.filters.date_from ?? '');
const listDateTo = ref<string>(props.filters.date_to ?? '');
const assetScanFeedback = ref<string>('');
const selectedRejectBooking = ref<BookingBase | null>(null);
const selectedBooking = ref<BookingBase | null>(null);
const deleteDialogOpen = ref(false);
const deleteReason = ref('');
const deleteReasonCustom = ref('');
const isCompactCalendar = ref(false);
const isTabletCalendar = ref(false);
const calendarComponent = ref<InstanceType<typeof FullCalendar> | null>(null);

const deletionReasons = [
    { value: 'No longer needed', label: 'No longer needed' },
    {
        value: 'Cancelled by requester',
        label: 'Cancelled by the person who booked',
    },
    { value: 'Schedule conflict', label: 'Schedule conflict' },
    { value: 'Data entry error', label: 'Entered by mistake' },
    { value: 'Other', label: 'Other' },
];

const isOtherReason = computed(() => deleteReason.value === 'Other');
const canConfirmDelete = computed(() => {
    if (!deleteReason.value) {
        return false;
    }

    if (deleteReason.value === 'Other' && !deleteReasonCustom.value.trim()) {
        return false;
    }

    return true;
});

function getDeletionReason(): string {
    if (deleteReason.value === 'Other') {
        return deleteReasonCustom.value.trim();
    }

    return deleteReason.value;
}

function formatDateTime(iso: string | null): string {
    if (!iso) {
        return '—';
    }

    const d = new Date(iso);

    if (Number.isNaN(d.getTime())) {
        return '—';
    }

    return d.toLocaleString('en-PH', {
        month: 'short',
        day: 'numeric',
        year: 'numeric',
        hour: 'numeric',
        minute: '2-digit',
        hour12: true,
        timeZone: props.timezone || 'Asia/Manila',
    });
}

function openDeleteDialog(booking: BookingBase): void {
    selectedBooking.value = booking;
    deleteReason.value = '';
    deleteReasonCustom.value = '';
    deleteDialogOpen.value = true;
}

const undoManager = getGlobalUndoManager();

function confirmDelete(): void {
    if (!selectedBooking.value || !canConfirmDelete.value) {
        return;
    }

    const deletedId = selectedBooking.value.id;
    const reason = getDeletionReason();

    router.delete(bookingsDestroy(deletedId).url, {
        data: { deletion_reason: reason },
        onSuccess: () => {
            deleteDialogOpen.value = false;
            selectedBooking.value = null;
            deleteReason.value = '';
            deleteReasonCustom.value = '';
            undoManager.registerDelete('booking', deletedId, {
                label: `Booking #${deletedId}`,
                deletionReason: reason,
            });
        },
    });
}

// ── Bulk actions on approval queue ──
const bulkActionDialogOpen = ref(false);
const pendingBulkAction = ref<'approve' | 'reject' | null>(null);
const bulkActionProcessing = ref(false);

const {
    selectedIds,
    allSelected: allQueueSelected,
    someSelected: someQueueSelected,
    hasSelection: hasQueueSelection,
    toggleSelectAll: toggleSelectAllQueue,
    toggleSelect: toggleSelectQueue,
    clearSelection,
} = useBulkSelection(() => props.approval_queue);

function runBulkApprove(): void {
    pendingBulkAction.value = 'approve';
    bulkActionDialogOpen.value = true;
}

function runBulkReject(): void {
    pendingBulkAction.value = 'reject';
    bulkActionDialogOpen.value = true;
}

function confirmBulkAction(): void {
    if (!pendingBulkAction.value || bulkActionProcessing.value) {
        return;
    }

    const endpoint =
        pendingBulkAction.value === 'approve'
            ? bookingsBulkApprove().url
            : bookingsBulkReject().url;

    bulkActionProcessing.value = true;

    router.post(
        endpoint,
        {
            ids: Array.from(selectedIds.value),
        },
        {
            onSuccess: () => {
                clearSelection();
                bulkActionDialogOpen.value = false;
                pendingBulkAction.value = null;
            },
            onFinish: () => {
                bulkActionProcessing.value = false;
            },
        },
    );
}

const statusColor = (status: BookingEvent['status']) => {
    switch (status) {
        case 'Approved':
            return {
                bg: 'bg-status-success',
                text: 'text-status-success',
                pill: 'bg-status-success/10 text-status-success border-status-success/30',
            };
        case 'Requested':
            return {
                bg: 'bg-status-warning',
                text: 'text-status-warning',
                pill: 'bg-status-warning/10 text-status-warning border-status-warning/30',
            };
        case 'Rejected':
            return {
                bg: 'bg-status-danger',
                text: 'text-status-danger',
                pill: 'bg-status-danger/10 text-status-danger border-status-danger/30',
            };
        case 'Cancelled':
            return {
                bg: 'bg-muted-foreground',
                text: 'text-muted-foreground',
                pill: 'bg-muted text-muted-foreground border-border',
            };
    }
};

// ── Calendar filters and availability ──
type CalendarStatus = BookingEvent['status'];

const visibleStatuses = ref<Set<CalendarStatus>>(
    new Set<CalendarStatus>(['Approved', 'Requested']),
);
const focusSelectedAsset = ref(true);

function toggleStatus(status: CalendarStatus): void {
    const next = new Set(visibleStatuses.value);

    if (next.has(status)) {
        next.delete(status);
    } else {
        next.add(status);
    }

    visibleStatuses.value = next;
}

const selectedAsset = computed(
    () =>
        props.assets.find(
            (asset) => String(asset.id) === selectedAssetId.value,
        ) ?? null,
);

const filteredCalendarEvents = computed(() =>
    props.calendar_events.filter(
        (event) =>
            visibleStatuses.value.has(event.status) &&
            (!focusSelectedAsset.value ||
                !selectedAsset.value ||
                event.asset_id === selectedAsset.value.id),
    ),
);

const selectedAssetSchedule = computed(() => {
    if (!selectedAsset.value) {
        return [];
    }

    const now = Date.now();

    return props.calendar_events
        .filter(
            (event) =>
                event.asset_id === selectedAsset.value?.id &&
                (event.status === 'Approved' || event.status === 'Requested') &&
                new Date(event.end).getTime() > now,
        )
        .sort((a, b) => a.start.localeCompare(b.start))
        .slice(0, 5);
});

const scheduleConflicts = computed(() => {
    const empty = { approved: [], requested: [] } as {
        approved: typeof props.calendar_events;
        requested: typeof props.calendar_events;
    };

    if (!selectedAsset.value || !startAt.value || !endAt.value) {
        return empty;
    }

    const start = new Date(startAt.value).getTime();
    const end = new Date(endAt.value).getTime();

    if (Number.isNaN(start) || Number.isNaN(end) || end <= start) {
        return empty;
    }

    const overlapping = props.calendar_events.filter(
        (event) =>
            event.asset_id === selectedAsset.value?.id &&
            new Date(event.start).getTime() < end &&
            new Date(event.end).getTime() > start,
    );

    return {
        approved: overlapping.filter((event) => event.status === 'Approved'),
        requested: overlapping.filter((event) => event.status === 'Requested'),
    };
});

const scheduleError = computed(() => {
    if (!startAt.value || !endAt.value) {
        return '';
    }

    if (new Date(endAt.value).getTime() <= new Date(startAt.value).getTime()) {
        return 'Choose an end time later than the start time.';
    }

    return '';
});

const durationLabel = computed(() => {
    if (!startAt.value || !endAt.value || scheduleError.value) {
        return '';
    }

    const minutes = Math.round(
        (new Date(endAt.value).getTime() - new Date(startAt.value).getTime()) /
            60000,
    );
    const days = Math.floor(minutes / 1440);
    const hours = Math.floor((minutes % 1440) / 60);
    const mins = minutes % 60;

    return [
        days ? `${days} day${days === 1 ? '' : 's'}` : '',
        hours ? `${hours} hr` : '',
        mins ? `${mins} min` : '',
    ]
        .filter(Boolean)
        .join(' ');
});

const browserTimezone =
    typeof Intl !== 'undefined'
        ? Intl.DateTimeFormat().resolvedOptions().timeZone
        : props.timezone;
const timezoneMismatch = computed(
    () => Boolean(props.timezone) && browserTimezone !== props.timezone,
);

function toLocalInput(date: Date): string {
    const pad = (value: number) => String(value).padStart(2, '0');

    return `${date.getFullYear()}-${pad(date.getMonth() + 1)}-${pad(date.getDate())}T${pad(date.getHours())}:${pad(date.getMinutes())}`;
}

const minStartInput = ref(toLocalInput(new Date()));
let minStartRefreshTimer: ReturnType<typeof setInterval> | null = null;

function refreshMinStartInput(): void {
    minStartInput.value = toLocalInput(new Date());
}

function prefillSchedule(start: Date, end: Date): void {
    refreshMinStartInput();

    if (end.getTime() <= Date.now()) {
        return;
    }

    startAt.value = toLocalInput(start);
    endAt.value = toLocalInput(end);
    document
        .getElementById('start_at')
        ?.scrollIntoView({ behavior: 'smooth', block: 'center' });
}

function onCalendarSelect(selection: DateSelectArg): void {
    if (selection.allDay) {
        const start = new Date(selection.start);
        start.setHours(8, 0, 0, 0);
        const end = new Date(selection.end);
        end.setDate(end.getDate() - 1);
        end.setHours(17, 0, 0, 0);
        prefillSchedule(start, end);

        return;
    }

    prefillSchedule(selection.start, selection.end);
}

function onCalendarDateClick(click: DateClickArg): void {
    if (!click.allDay) {
        const end = new Date(click.date);
        end.setHours(end.getHours() + 1);
        prefillSchedule(click.date, end);
    }
}

function onCalendarEventClick(click: EventClickArg): void {
    click.jsEvent.preventDefault();
    router.visit(bookingsShow.url(Number(click.event.id)));
}

const events = computed(() =>
    filteredCalendarEvents.value.map((b) => ({
        id: String(b.id),
        title: b.title,
        start: b.start,
        end: b.end,
        backgroundColor:
            b.status === 'Approved'
                ? 'var(--status-success)'
                : b.status === 'Requested'
                  ? 'var(--status-warning)'
                  : b.status === 'Rejected'
                    ? 'var(--status-danger)'
                    : 'var(--muted-foreground)',
        borderColor: 'transparent',
    })),
);

const calendarOptions = computed<CalendarOptions>(() => ({
    plugins: [dayGridPlugin, timeGridPlugin, interactionPlugin],
    initialView: isCompactCalendar.value
        ? 'timeGridDay'
        : isTabletCalendar.value
          ? 'timeGridThreeDay'
          : 'dayGridMonth',
    views: {
        timeGridThreeDay: {
            type: 'timeGrid',
            duration: { days: 3 },
            buttonText: '3 days',
        },
    },
    headerToolbar: {
        left: 'prev,next today',
        center: 'title',
        right: isCompactCalendar.value
            ? 'timeGridDay,dayGridMonth'
            : isTabletCalendar.value
              ? 'timeGridThreeDay,dayGridMonth,timeGridDay'
              : 'dayGridMonth,timeGridThreeDay,timeGridWeek,timeGridDay',
    },
    buttonText: { today: 'Today', month: 'Month', week: 'Week', day: 'Day' },
    events: events.value,
    height: isCompactCalendar.value ? 520 : isTabletCalendar.value ? 560 : 620,
    dayMaxEventRows: isCompactCalendar.value ? 2 : 3,
    eventDisplay: 'block',
    nowIndicator: true,
    slotMinTime: '06:00:00',
    slotMaxTime: '22:00:00',
    scrollTime: '08:00:00',
    allDaySlot: false,
    selectable: true,
    selectMirror: true,
    selectAllow: (span) => span.end.getTime() > Date.now(),
    select: onCalendarSelect,
    dateClick: onCalendarDateClick,
    eventClick: onCalendarEventClick,
    eventTimeFormat: { hour: 'numeric', minute: '2-digit', meridiem: 'short' },
}));

const listQuery = computed(() => ({
    asset_search: assetSearch.value || undefined,
    search: listSearch.value || undefined,
    status: listStatus.value === 'all' ? undefined : listStatus.value,
    date_from: listDateFrom.value || undefined,
    date_to: listDateTo.value || undefined,
}));

const hasListFilters = computed(() =>
    Boolean(
        listSearch.value ||
        listStatus.value !== 'all' ||
        listDateFrom.value ||
        listDateTo.value,
    ),
);

const hasAppliedListFilters = computed(() =>
    Boolean(
        props.filters.search ||
        props.filters.status ||
        props.filters.date_from ||
        props.filters.date_to,
    ),
);

function clearListFilters(): void {
    listSearch.value = '';
    listStatus.value = 'all';
    listDateFrom.value = '';
    listDateTo.value = '';
}

let assetSearchTimer: number | undefined;
let compactCalendarMediaQuery: MediaQueryList | null = null;
let tabletCalendarMediaQuery: MediaQueryList | null = null;
let isComponentActive = true;

watch([assetSearch, listSearch, listStatus, listDateFrom, listDateTo], () => {
    window.clearTimeout(assetSearchTimer);
    assetSearchTimer = window.setTimeout(() => {
        if (
            !isComponentActive ||
            !shouldApplyDebouncedVisit('/inventory/bookings')
        ) {
            return;
        }

        router.get(bookingsIndex().url, listQuery.value, {
            preserveState: true,
            preserveScroll: true,
            replace: true,
        });
    }, 250);
});

onBeforeUnmount(() => {
    isComponentActive = false;
    window.clearTimeout(assetSearchTimer);

    if (minStartRefreshTimer !== null) {
        clearInterval(minStartRefreshTimer);
        minStartRefreshTimer = null;
    }

    compactCalendarMediaQuery?.removeEventListener(
        'change',
        syncCompactCalendarMode,
    );
    tabletCalendarMediaQuery?.removeEventListener(
        'change',
        syncCompactCalendarMode,
    );
});

function syncCompactCalendarMode(): void {
    isCompactCalendar.value = compactCalendarMediaQuery?.matches ?? false;
    isTabletCalendar.value = tabletCalendarMediaQuery?.matches ?? false;

    void nextTick(() => {
        calendarComponent.value
            ?.getApi()
            .changeView(
                isCompactCalendar.value
                    ? 'timeGridDay'
                    : isTabletCalendar.value
                      ? 'timeGridThreeDay'
                      : 'dayGridMonth',
            );
    });
}

onMounted(() => {
    if (typeof window === 'undefined') {
        return;
    }

    refreshMinStartInput();
    minStartRefreshTimer = setInterval(refreshMinStartInput, 30_000);

    compactCalendarMediaQuery = window.matchMedia('(max-width: 767px)');
    tabletCalendarMediaQuery = window.matchMedia(
        '(min-width: 768px) and (max-width: 1023px)',
    );
    syncCompactCalendarMode();
    compactCalendarMediaQuery.addEventListener(
        'change',
        syncCompactCalendarMode,
    );
    tabletCalendarMediaQuery.addEventListener(
        'change',
        syncCompactCalendarMode,
    );
});

watch(
    () => props.assets,
    (assets) => {
        if (assetSearch.value === '') {
            return;
        }

        const exactMatch = assets.find(
            (asset) => asset.tag_code === assetSearch.value.trim(),
        );

        if (!exactMatch) {
            return;
        }

        selectedAssetId.value = String(exactMatch.id);
        assetScanFeedback.value = `Selected ${exactMatch.tag_code} (${exactMatch.name ?? 'Asset'}).`;
    },
    { deep: true },
);

function applyScannedAsset(tagCode: string): void {
    const match = props.assets.find(
        (asset) => asset.tag_code === tagCode.trim(),
    );

    if (!match) {
        assetSearch.value = tagCode.trim();
        assetScanFeedback.value = `Scanned ${tagCode}. We'll select the asset if it's available.`;

        return;
    }

    assetSearch.value = tagCode.trim();
    selectedAssetId.value = String(match.id);
    assetScanFeedback.value = `Selected ${match.tag_code} (${match.name ?? 'Asset'}).`;
}

function selectedBookingRequestLabel(): string {
    const count = selectedIds.value.size;

    return `${count} selected ${count === 1 ? 'booking' : 'bookings'}`;
}
</script>

<template>
    <Head title="Bookings" />

    <div class="prism-page" data-testid="bookings-page">
        <div class="prism-page-header">
            <Heading
                variant="small"
                title="Bookings"
                description="Book an asset for the dates you need. Approved bookings reserve the asset."
            />

            <div class="prism-actions">
                <Button variant="outline" size="sm" as-child>
                    <a :href="props.exportUrls.csv">Export CSV</a>
                </Button>
                <Button variant="outline" size="sm" as-child>
                    <a :href="props.exportUrls.pdf">Export PDF</a>
                </Button>
                <Button variant="outline" size="sm" as-child>
                    <Link :href="bookingsTrash.url()">Deleted bookings</Link>
                </Button>
            </div>
        </div>

        <div
            class="grid grid-cols-1 items-start gap-5 sm:gap-6 xl:grid-cols-[minmax(0,1fr)_380px] 2xl:grid-cols-[minmax(0,1fr)_420px]"
        >
            <div class="prism-panel order-2 xl:order-1">
                <div
                    class="flex flex-col gap-3 border-b border-border px-4 py-4 sm:px-6 lg:flex-row lg:items-center lg:justify-between xl:flex-col xl:items-start 2xl:flex-row 2xl:items-center"
                >
                    <div class="min-w-0 space-y-1">
                        <div class="prism-section-title">Calendar</div>
                        <div class="text-sm text-muted-foreground">
                            Select a date or drag across a time range to fill in
                            the form. Select a booking to view its details.
                        </div>
                    </div>
                    <div
                        class="flex min-w-0 flex-wrap items-center gap-2"
                        role="group"
                        aria-label="Show bookings by status"
                    >
                        <button
                            v-for="status in [
                                'Approved',
                                'Requested',
                                'Rejected',
                                'Cancelled',
                            ] as CalendarStatus[]"
                            :key="status"
                            type="button"
                            :aria-pressed="visibleStatuses.has(status)"
                            class="prism-pill min-h-11 cursor-pointer px-3 transition-colors outline-none focus-visible:ring-2 focus-visible:ring-ring sm:min-h-8"
                            :class="
                                visibleStatuses.has(status)
                                    ? statusColor(status).pill
                                    : 'border-dashed border-input text-muted-foreground hover:text-foreground'
                            "
                            @click="toggleStatus(status)"
                        >
                            <span
                                class="size-1.5 shrink-0 rounded-full"
                                :class="
                                    visibleStatuses.has(status)
                                        ? statusColor(status).bg
                                        : 'bg-muted-foreground/50'
                                "
                            />
                            {{ statusLabel(status) }}
                        </button>
                    </div>
                </div>
                <div
                    v-if="selectedAsset"
                    class="flex flex-wrap items-center justify-between gap-2 border-b border-border bg-primary/5 px-4 py-2.5 text-xs sm:px-6"
                >
                    <span class="min-w-0 wrap-break-word text-muted-foreground">
                        <template v-if="focusSelectedAsset">
                            Showing only
                            <span class="font-semibold text-foreground">{{
                                selectedAsset.tag_code
                            }}</span>
                            — {{ selectedAsset.name ?? 'Asset' }}
                        </template>
                        <template v-else>Showing all assets</template>
                    </span>
                    <Button
                        type="button"
                        variant="ghost"
                        size="sm"
                        class="h-auto max-w-full wrap-anywhere whitespace-normal"
                        data-testid="booking-calendar-focus-toggle"
                        @click="focusSelectedAsset = !focusSelectedAsset"
                    >
                        {{
                            focusSelectedAsset
                                ? 'Show all assets'
                                : `Show only ${selectedAsset.tag_code}`
                        }}
                    </Button>
                </div>
                <div
                    data-testid="booking-calendar"
                    class="min-w-0 p-3 [--fc-button-text-color:var(--primary-foreground)] sm:p-4"
                >
                    <FullCalendar
                        ref="calendarComponent"
                        :options="calendarOptions"
                    >
                        <template #eventContent="{ event }">
                            <div
                                data-testid="booking-calendar-event"
                                :data-event-id="event.id"
                                class="min-w-0 truncate px-1.5 py-0.5 text-xs leading-tight font-medium text-background"
                                :title="event.title"
                            >
                                {{ event.title }}
                            </div>
                        </template>
                    </FullCalendar>
                    <div
                        v-if="isCompactCalendar"
                        class="mt-3 rounded-lg border border-border bg-muted/40 px-3 py-2 text-xs text-muted-foreground"
                    >
                        On mobile, the calendar shows one day at a time. Use the
                        arrows to move between days, or switch to Month.
                    </div>
                    <div
                        v-if="filteredCalendarEvents.length === 0"
                        class="mt-3 flex flex-col items-center justify-center gap-2 rounded-lg border border-dashed border-border px-4 py-8 text-center"
                    >
                        <div class="prism-icon-box">
                            <svg
                                xmlns="http://www.w3.org/2000/svg"
                                width="20"
                                height="20"
                                viewBox="0 0 24 24"
                                fill="none"
                                stroke="currentColor"
                                stroke-width="1.5"
                                stroke-linecap="round"
                                stroke-linejoin="round"
                                class="text-muted-foreground"
                            >
                                <rect
                                    width="18"
                                    height="18"
                                    x="3"
                                    y="4"
                                    rx="2"
                                    ry="2"
                                />
                                <line x1="16" x2="16" y1="2" y2="6" />
                                <line x1="8" x2="8" y1="2" y2="6" />
                                <line x1="3" x2="21" y1="10" y2="10" />
                            </svg>
                        </div>
                        <div
                            class="max-w-full text-sm font-medium wrap-break-word text-foreground"
                        >
                            {{
                                selectedAsset && focusSelectedAsset
                                    ? `No bookings to show for ${selectedAsset.tag_code}`
                                    : calendar_events.length === 0
                                      ? bookings.total === 0 &&
                                        !hasAppliedListFilters
                                          ? 'No bookings yet'
                                          : 'No recent or upcoming bookings'
                                      : 'No matching bookings'
                            }}
                        </div>
                        <div class="max-w-xs text-xs text-muted-foreground">
                            {{
                                selectedAsset && focusSelectedAsset
                                    ? 'Select a date on the calendar to start your booking.'
                                    : calendar_events.length === 0
                                      ? 'Use the form to submit a new booking.'
                                      : 'Turn on more statuses above to see other bookings.'
                            }}
                        </div>
                    </div>
                </div>
            </div>

            <div class="prism-panel order-1 self-start xl:order-2">
                <div class="space-y-1 border-b border-border px-4 py-4 sm:px-6">
                    <div class="prism-section-title">New booking</div>
                    <div class="text-sm text-muted-foreground">
                        Select an asset and choose when you need it.
                    </div>
                </div>
                <Form
                    v-bind="BookingController.store.form()"
                    v-slot="{ errors, processing }"
                    class="prism-panel-body grid grid-cols-1 gap-4"
                    data-shortcut="new"
                >
                    <div class="grid min-w-0 grid-cols-1 gap-2">
                        <Label for="asset_search">Search assets</Label>
                        <Input
                            id="asset_search"
                            v-model="assetSearch"
                            data-testid="booking-asset-search-input"
                            placeholder="Search by asset tag or name"
                            class="rounded-lg"
                        />
                        <div class="text-xs text-muted-foreground">
                            The list below shows up to 25 available assets.
                        </div>
                    </div>

                    <div class="grid min-w-0 grid-cols-1 gap-2">
                        <div
                            class="flex flex-col gap-2 sm:flex-row sm:items-center sm:justify-between"
                        >
                            <Label for="asset_id" class="gap-1"
                                >Asset
                                <span class="text-status-danger">*</span></Label
                            >
                            <QrScannerDialog
                                button-label="Scan QR code"
                                button-size="sm"
                                title="Scan an asset QR code"
                                description="Scan the QR code on an asset to select it for this booking."
                                trigger-test-id="booking-scan-button"
                                @scanned="applyScannedAsset"
                            />
                        </div>
                        <select
                            id="asset_id"
                            name="asset_id"
                            v-model="selectedAssetId"
                            data-testid="booking-asset-select"
                            class="prism-field max-w-full truncate"
                            required
                        >
                            <option value="" disabled>Select an asset</option>
                            <option
                                v-for="a in assets"
                                :key="a.id"
                                :value="String(a.id)"
                            >
                                {{ a.tag_code }} — {{ a.name ?? 'Asset' }}
                                <template v-if="a.position">
                                    | {{ a.position.title
                                    }}{{
                                        a.position.department
                                            ? `, ${a.position.department}`
                                            : ''
                                    }}
                                </template>
                                ({{ statusLabel(a.status) }})
                            </option>
                        </select>
                        <div
                            v-if="assetScanFeedback"
                            class="rounded-lg border border-primary/20 bg-primary/5 px-3 py-2 text-xs wrap-break-word text-muted-foreground"
                        >
                            {{ assetScanFeedback }}
                        </div>
                        <p
                            v-if="assets.length === 0"
                            class="text-xs text-muted-foreground"
                        >
                            {{
                                filters.asset_search
                                    ? 'No matching assets. Try a different search. You can only book assets that are available.'
                                    : 'No assets are available to book right now.'
                            }}
                        </p>
                        <InputError :message="errors.asset_id" />

                        <div
                            v-if="selectedAsset"
                            class="min-w-0 rounded-lg border border-border bg-muted/40 px-3 py-3 text-xs wrap-break-word"
                            data-testid="booking-selected-asset"
                        >
                            <div class="font-medium text-foreground">
                                {{ selectedAsset.name ?? 'Asset' }}
                                <span class="font-mono text-muted-foreground">{{
                                    selectedAsset.tag_code
                                }}</span>
                            </div>
                            <div
                                v-if="selectedAsset.position"
                                class="mt-1 text-muted-foreground"
                            >
                                Assigned to:
                                {{ selectedAsset.position.title
                                }}{{
                                    selectedAsset.position.department
                                        ? `, ${selectedAsset.position.department}`
                                        : ''
                                }}
                            </div>
                            <div class="mt-3 font-medium text-foreground">
                                Upcoming bookings
                            </div>
                            <ul
                                v-if="selectedAssetSchedule.length"
                                class="mt-2 space-y-2"
                            >
                                <li
                                    v-for="event in selectedAssetSchedule"
                                    :key="event.id"
                                    class="flex flex-wrap items-center justify-between gap-x-2 gap-y-1"
                                >
                                    <span class="min-w-0 tabular-nums">
                                        {{ formatDateTime(event.start) }} –
                                        {{ formatDateTime(event.end) }}
                                    </span>
                                    <span
                                        class="prism-pill"
                                        :class="statusColor(event.status).pill"
                                        >{{ statusLabel(event.status) }}</span
                                    >
                                </li>
                            </ul>
                            <p v-else class="mt-1 text-muted-foreground">
                                No upcoming bookings to show.
                            </p>
                        </div>
                    </div>

                    <div
                        class="grid grid-cols-1 gap-4 sm:grid-cols-2 xl:grid-cols-1"
                    >
                        <div
                            class="grid min-w-0 grid-cols-1 content-start gap-2"
                        >
                            <Label for="start_at" class="gap-1"
                                >Start
                                <span class="text-status-danger">*</span></Label
                            >
                            <Input
                                id="start_at"
                                name="start_at"
                                v-model="startAt"
                                data-testid="booking-start-input"
                                type="datetime-local"
                                :min="minStartInput"
                                aria-describedby="booking-start-error"
                                required
                                class="rounded-lg"
                            />
                            <InputError
                                id="booking-start-error"
                                :message="errors.start_at"
                            />
                        </div>
                        <div
                            class="grid min-w-0 grid-cols-1 content-start gap-2"
                        >
                            <Label for="end_at" class="gap-1"
                                >End
                                <span class="text-status-danger">*</span></Label
                            >
                            <Input
                                id="end_at"
                                name="end_at"
                                v-model="endAt"
                                data-testid="booking-end-input"
                                type="datetime-local"
                                :min="startAt || minStartInput"
                                aria-describedby="booking-end-error"
                                required
                                class="rounded-lg"
                            />
                            <InputError
                                id="booking-end-error"
                                :message="errors.end_at"
                            />
                        </div>
                    </div>

                    <div
                        v-if="
                            scheduleError || durationLabel || timezoneMismatch
                        "
                        class="-mt-2 space-y-1 text-xs wrap-break-word"
                        aria-live="polite"
                    >
                        <p
                            v-if="scheduleError"
                            class="font-medium text-status-danger"
                        >
                            {{ scheduleError }}
                        </p>
                        <p
                            v-else-if="durationLabel"
                            class="text-muted-foreground tabular-nums"
                        >
                            Duration: {{ durationLabel }}
                        </p>
                        <p
                            v-if="timezoneMismatch"
                            class="text-muted-foreground"
                        >
                            Your device is set to {{ browserTimezone }}. Enter
                            your booking times in PRISM's time zone ({{
                                timezone
                            }}).
                        </p>
                    </div>

                    <div
                        v-if="scheduleConflicts.approved.length"
                        class="rounded-lg border border-status-danger/30 bg-status-danger/10 px-3 py-2 text-xs text-status-danger"
                        role="alert"
                        data-testid="booking-conflict-warning"
                    >
                        <span class="font-semibold">Not available:</span>
                        this asset is already booked from
                        {{
                            formatDateTime(scheduleConflicts.approved[0].start)
                        }}
                        to
                        {{ formatDateTime(scheduleConflicts.approved[0].end) }}.
                        Choose another time or asset.
                    </div>
                    <div
                        v-else-if="scheduleConflicts.requested.length"
                        class="rounded-lg border border-status-warning/30 bg-status-warning/10 px-3 py-2 text-xs text-status-warning"
                        role="status"
                    >
                        {{ scheduleConflicts.requested.length }} other
                        {{
                            scheduleConflicts.requested.length === 1
                                ? 'booking overlaps'
                                : 'bookings overlap'
                        }}
                        this time. You can still submit yours. The first one
                        approved reserves the asset.
                    </div>

                    <div class="grid min-w-0 grid-cols-1 gap-2">
                        <Label for="purpose">Purpose (optional)</Label>
                        <Input
                            id="purpose"
                            name="purpose"
                            v-model="purpose"
                            data-testid="booking-purpose-input"
                            placeholder="For example, classroom demo"
                            class="rounded-lg"
                        />
                        <InputError :message="errors.purpose" />
                    </div>

                    <div class="pt-1">
                        <Button
                            type="submit"
                            :disabled="
                                processing ||
                                Boolean(scheduleError) ||
                                scheduleConflicts.approved.length > 0
                            "
                            data-test="request-booking-button"
                            data-testid="request-booking-button"
                            class="w-full font-semibold"
                        >
                            {{ processing ? 'Submitting…' : 'Submit booking' }}
                        </Button>
                    </div>
                </Form>
            </div>
        </div>

        <div class="grid grid-cols-1 items-start gap-5 sm:gap-6 xl:grid-cols-2">
            <div class="prism-panel">
                <div
                    class="flex flex-wrap items-center justify-between gap-3 border-b border-border px-4 py-4 sm:px-6"
                >
                    <div class="min-w-0 flex-1 basis-56 space-y-1">
                        <div class="prism-section-title">
                            Bookings awaiting approval
                        </div>
                        <div class="text-sm text-muted-foreground">
                            Admins and property staff can approve or reject
                            bookings here.
                        </div>
                    </div>
                    <div class="flex shrink-0 items-center gap-3">
                        <span
                            class="prism-pill"
                            :class="statusColor('Requested').pill"
                        >
                            <span
                                class="size-1.5 rounded-full bg-status-warning"
                            />
                            {{ approval_queue.length }} pending
                        </span>
                        <Checkbox
                            v-if="approval_queue.length > 0"
                            :model-value="
                                allQueueSelected
                                    ? true
                                    : someQueueSelected
                                      ? 'indeterminate'
                                      : false
                            "
                            @update:model-value="toggleSelectAllQueue"
                            aria-label="Select all pending bookings"
                        />
                    </div>
                </div>

                <div class="prism-panel-body">
                    <!-- Bulk action bar -->
                    <div
                        v-if="can.approve && hasQueueSelection"
                        class="mb-4 flex flex-col gap-2 rounded-lg border border-primary/20 bg-primary/5 px-3 py-2 text-sm sm:flex-row sm:items-center sm:justify-between"
                    >
                        <span class="font-medium text-primary tabular-nums"
                            >{{ selectedIds.size }} selected</span
                        >
                        <div class="prism-actions">
                            <Button
                                variant="outline"
                                size="sm"
                                @click="runBulkApprove"
                                >Approve</Button
                            >
                            <Button
                                variant="outline"
                                size="sm"
                                @click="runBulkReject"
                                >Reject</Button
                            >
                        </div>
                    </div>

                    <div
                        v-if="approval_queue.length"
                        class="grid grid-cols-1 gap-3"
                    >
                        <div
                            v-for="booking in approval_queue"
                            :key="booking.id"
                            class="group relative min-w-0 rounded-xl border border-border bg-card p-4 transition-colors hover:border-input"
                            :class="{
                                'bg-primary/5': selectedIds.has(booking.id),
                            }"
                        >
                            <div class="flex items-start gap-3">
                                <Checkbox
                                    :model-value="selectedIds.has(booking.id)"
                                    @update:model-value="
                                        () => toggleSelectQueue(booking.id)
                                    "
                                    aria-label="Select booking"
                                    class="mt-1 shrink-0"
                                />
                                <div
                                    class="min-w-0 flex-1 space-y-1 wrap-break-word"
                                >
                                    <div
                                        class="flex flex-wrap items-center gap-2"
                                    >
                                        <div
                                            class="min-w-0 text-sm font-semibold"
                                        >
                                            {{ booking.title }}
                                        </div>
                                        <span
                                            :class="[
                                                'prism-pill',
                                                statusColor(booking.status)
                                                    .pill,
                                            ]"
                                        >
                                            <span
                                                :class="[
                                                    'size-1.5 rounded-full',
                                                    statusColor(booking.status)
                                                        .bg,
                                                ]"
                                            />
                                            {{ statusLabel(booking.status) }}
                                        </span>
                                    </div>
                                    <div class="text-xs text-muted-foreground">
                                        Requested by
                                        {{
                                            booking.requester?.name ??
                                            booking.requester?.email ??
                                            'an unknown user'
                                        }}
                                    </div>
                                    <div
                                        v-if="booking.requester_position"
                                        class="text-xs text-muted-foreground"
                                    >
                                        {{ booking.requester_position.title
                                        }}{{
                                            booking.requester_position
                                                .department
                                                ? `, ${booking.requester_position.department}`
                                                : ''
                                        }}
                                    </div>
                                    <div
                                        class="text-xs text-muted-foreground tabular-nums"
                                    >
                                        {{ formatDateTime(booking.start) }}
                                        – {{ formatDateTime(booking.end) }}
                                    </div>
                                </div>
                            </div>

                            <div
                                class="mt-3 flex flex-wrap items-center gap-2 sm:pl-7"
                            >
                                <Button variant="ghost" size="sm" as-child>
                                    <Link :href="bookingsShow.url(booking.id)"
                                        >View details</Link
                                    >
                                </Button>
                                <template v-if="can.approve">
                                    <Form
                                        v-bind="
                                            BookingController.update.form(
                                                booking.id,
                                            )
                                        "
                                        class="inline"
                                    >
                                        <Button
                                            type="submit"
                                            name="action"
                                            value="approve"
                                            data-test="approve-booking-button"
                                            data-testid="approve-booking-button"
                                            size="sm"
                                            >Approve</Button
                                        >
                                    </Form>
                                    <Button
                                        type="button"
                                        variant="outline"
                                        size="sm"
                                        @click="selectedRejectBooking = booking"
                                        >Reject</Button
                                    >
                                </template>
                                <Button
                                    v-if="booking.can_delete"
                                    variant="ghost"
                                    size="sm"
                                    class="text-status-danger hover:text-status-danger"
                                    @click="openDeleteDialog(booking)"
                                    >Move to trash</Button
                                >
                            </div>
                        </div>
                    </div>

                    <div
                        v-else
                        class="flex flex-col items-center justify-center gap-2 rounded-lg border border-dashed border-border px-4 py-10 text-center"
                    >
                        <div class="prism-icon-box">
                            <svg
                                xmlns="http://www.w3.org/2000/svg"
                                width="18"
                                height="18"
                                viewBox="0 0 24 24"
                                fill="none"
                                stroke="currentColor"
                                stroke-width="1.5"
                                stroke-linecap="round"
                                stroke-linejoin="round"
                                class="text-muted-foreground"
                            >
                                <path d="M22 11.08V12a10 10 0 1 1-5.93-9.14" />
                                <polyline points="22 4 12 14.01 9 11.01" />
                            </svg>
                        </div>
                        <div class="text-sm font-medium text-foreground">
                            No bookings awaiting approval
                        </div>
                        <div class="max-w-xs text-xs text-muted-foreground">
                            {{
                                can.approve
                                    ? 'New bookings will appear here for you to review.'
                                    : 'You can check the status of your bookings in the booking history.'
                            }}
                        </div>
                    </div>
                </div>
            </div>

            <div class="prism-panel">
                <div
                    class="flex flex-wrap items-center justify-between gap-3 border-b border-border px-4 py-4 sm:px-6"
                >
                    <div class="min-w-0 flex-1 basis-56 space-y-1">
                        <div class="prism-section-title">Booking history</div>
                        <div class="text-sm text-muted-foreground">
                            Find and review current and past bookings.
                        </div>
                    </div>
                    <span
                        class="prism-pill border-border bg-muted/60 text-muted-foreground"
                        >{{ bookings.total }} total</span
                    >
                </div>

                <div class="prism-panel-body">
                    <fieldset
                        class="mb-4 grid min-w-0 grid-cols-1 gap-3 sm:grid-cols-2 lg:grid-cols-4 xl:grid-cols-2"
                    >
                        <legend class="sr-only">Filter bookings</legend>
                        <label
                            class="grid min-w-0 grid-cols-1 gap-2 text-sm font-medium"
                        >
                            Search
                            <Input
                                v-model="listSearch"
                                name="booking_search"
                                autocomplete="off"
                                aria-label="Search bookings"
                                placeholder="Search by asset, name, or booking number"
                                class="rounded-lg"
                            />
                        </label>
                        <label
                            class="grid min-w-0 grid-cols-1 gap-2 text-sm font-medium"
                        >
                            Status
                            <Select v-model="listStatus">
                                <SelectTrigger
                                    aria-label="Booking status"
                                    class="w-full min-w-0 rounded-lg"
                                >
                                    <SelectValue placeholder="All statuses" />
                                </SelectTrigger>
                                <SelectContent>
                                    <SelectItem value="all"
                                        >All statuses</SelectItem
                                    >
                                    <SelectItem
                                        v-for="option in statusOptions"
                                        :key="option.value"
                                        :value="option.value"
                                    >
                                        {{ statusLabel(option.label) }}
                                    </SelectItem>
                                </SelectContent>
                            </Select>
                        </label>
                        <label
                            class="grid min-w-0 grid-cols-1 gap-2 text-sm font-medium"
                        >
                            Starts on or after
                            <Input
                                v-model="listDateFrom"
                                name="booking_date_from"
                                type="date"
                                class="rounded-lg"
                            />
                        </label>
                        <label
                            class="grid min-w-0 grid-cols-1 gap-2 text-sm font-medium"
                        >
                            Starts on or before
                            <Input
                                v-model="listDateTo"
                                name="booking_date_to"
                                type="date"
                                class="rounded-lg"
                            />
                        </label>
                        <div
                            v-if="hasListFilters"
                            class="prism-actions sm:col-span-full sm:justify-end"
                        >
                            <Button
                                type="button"
                                variant="ghost"
                                size="sm"
                                @click="clearListFilters"
                                >Clear filters</Button
                            >
                        </div>
                    </fieldset>

                    <div
                        v-if="bookings.data.length"
                        class="grid grid-cols-1 gap-3"
                    >
                        <div
                            v-for="booking in bookings.data"
                            :key="booking.id"
                            class="group min-w-0 rounded-xl border border-border p-4 text-sm transition-colors hover:border-input"
                        >
                            <div
                                class="flex flex-wrap items-start justify-between gap-2 sm:flex-nowrap sm:gap-3"
                            >
                                <div
                                    class="min-w-0 flex-1 basis-40 space-y-1 wrap-break-word"
                                >
                                    <div class="font-semibold">
                                        {{ booking.title }}
                                    </div>
                                    <div
                                        class="flex flex-wrap items-center gap-x-3 gap-y-1 text-xs text-muted-foreground"
                                    >
                                        <span
                                            v-if="booking.asset_label"
                                            class="inline-flex min-w-0 items-center gap-1.5"
                                        >
                                            <span
                                                class="size-1 shrink-0 rounded-full bg-primary/50"
                                            />
                                            {{ booking.asset_label }}
                                        </span>
                                        <span
                                            class="inline-flex min-w-0 items-center gap-1.5 tabular-nums"
                                        >
                                            <span
                                                class="size-1 shrink-0 rounded-full bg-primary/50"
                                            />
                                            {{ formatDateTime(booking.start) }}
                                            – {{ formatDateTime(booking.end) }}
                                        </span>
                                    </div>
                                    <div class="text-xs text-muted-foreground">
                                        Requested by
                                        {{
                                            booking.requester?.name ??
                                            booking.requester?.email ??
                                            'an unknown user'
                                        }}
                                        <span v-if="booking.approver"
                                            >&middot; Reviewed by
                                            {{ booking.approver.name }}</span
                                        >
                                    </div>
                                </div>
                                <span
                                    :class="[
                                        'prism-pill',
                                        statusColor(booking.status).pill,
                                    ]"
                                >
                                    <span
                                        :class="[
                                            'size-1.5 rounded-full',
                                            statusColor(booking.status).bg,
                                        ]"
                                    />
                                    {{ statusLabel(booking.status) }}
                                </span>
                            </div>
                            <div class="mt-3 flex flex-wrap items-center gap-2">
                                <Button variant="ghost" size="sm" as-child>
                                    <Link :href="bookingsShow.url(booking.id)"
                                        >View details</Link
                                    >
                                </Button>
                                <Button
                                    v-if="booking.can_delete"
                                    variant="ghost"
                                    size="sm"
                                    class="text-status-danger hover:text-status-danger"
                                    @click="openDeleteDialog(booking)"
                                    >Move to trash</Button
                                >
                            </div>
                        </div>
                    </div>

                    <div
                        v-else
                        class="flex flex-col items-center justify-center gap-2 rounded-lg border border-dashed border-border px-4 py-10 text-center"
                    >
                        <div class="prism-icon-box">
                            <svg
                                xmlns="http://www.w3.org/2000/svg"
                                width="18"
                                height="18"
                                viewBox="0 0 24 24"
                                fill="none"
                                stroke="currentColor"
                                stroke-width="1.5"
                                stroke-linecap="round"
                                stroke-linejoin="round"
                                class="text-muted-foreground"
                            >
                                <path
                                    d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"
                                />
                                <polyline points="14 2 14 8 20 8" />
                                <line x1="16" x2="8" y1="13" y2="13" />
                                <line x1="16" x2="8" y1="17" y2="17" />
                                <polyline points="10 9 9 9 8 9" />
                            </svg>
                        </div>
                        <div class="text-sm font-medium text-foreground">
                            {{
                                hasAppliedListFilters
                                    ? 'No matching bookings'
                                    : 'No bookings yet'
                            }}
                        </div>
                        <div class="max-w-xs text-xs text-muted-foreground">
                            {{
                                hasAppliedListFilters
                                    ? 'Try a different search or clear your filters.'
                                    : 'Submit a booking to see it here.'
                            }}
                        </div>
                    </div>

                    <AdminPagination
                        :links="bookings.links"
                        label="Booking pages"
                        class="mt-4"
                    />
                </div>
            </div>
        </div>

        <Dialog
            :open="selectedRejectBooking !== null"
            @update:open="
                (open) => {
                    if (!open) selectedRejectBooking = null;
                }
            "
        >
            <DialogContent v-if="selectedRejectBooking">
                <DialogHeader class="min-w-0">
                    <DialogTitle>Reject this booking?</DialogTitle>
                    <DialogDescription class="wrap-break-word">
                        You'll reject
                        <strong>{{ selectedRejectBooking.title }}</strong> and
                        notify the person who booked it. You can't undo this.
                    </DialogDescription>
                </DialogHeader>
                <DialogFooter>
                    <DialogClose as-child>
                        <Button
                            variant="secondary"
                            type="button"
                            :disabled="bulkActionProcessing"
                            >Cancel</Button
                        >
                    </DialogClose>
                    <Form
                        v-bind="
                            BookingController.update.form(
                                selectedRejectBooking.id,
                            )
                        "
                        class="flex flex-col"
                        @success="selectedRejectBooking = null"
                    >
                        <Button
                            type="submit"
                            name="action"
                            value="reject"
                            variant="destructive"
                            >Reject</Button
                        >
                    </Form>
                </DialogFooter>
            </DialogContent>
        </Dialog>

        <Dialog v-model:open="bulkActionDialogOpen">
            <DialogContent>
                <DialogHeader>
                    <DialogTitle>
                        {{
                            pendingBulkAction === 'approve'
                                ? 'Approve the selected bookings?'
                                : 'Reject the selected bookings?'
                        }}
                    </DialogTitle>
                    <DialogDescription v-if="pendingBulkAction === 'approve'">
                        You'll approve
                        <strong>{{ selectedBookingRequestLabel() }}</strong>
                        and reserve the assets. Bookings with schedule conflicts
                        will be skipped.
                    </DialogDescription>
                    <DialogDescription v-else>
                        You'll reject
                        <strong>{{ selectedBookingRequestLabel() }}</strong>
                        and notify the people who booked them. You can't undo
                        this.
                    </DialogDescription>
                </DialogHeader>
                <DialogFooter>
                    <DialogClose as-child>
                        <Button variant="secondary" type="button"
                            >Cancel</Button
                        >
                    </DialogClose>
                    <Button
                        :variant="
                            pendingBulkAction === 'reject'
                                ? 'destructive'
                                : 'default'
                        "
                        :disabled="bulkActionProcessing"
                        @click="confirmBulkAction"
                    >
                        {{
                            pendingBulkAction === 'approve'
                                ? bulkActionProcessing
                                    ? 'Approving…'
                                    : 'Approve'
                                : bulkActionProcessing
                                  ? 'Rejecting…'
                                  : 'Reject'
                        }}
                    </Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>

        <Dialog v-model:open="deleteDialogOpen">
            <DialogContent>
                <DialogHeader class="min-w-0">
                    <DialogTitle>Move this booking to trash?</DialogTitle>
                    <DialogDescription class="wrap-break-word">
                        <strong>{{ selectedBooking?.title }}</strong> will be
                        removed from your bookings. Only admins and property
                        staff can restore it.
                    </DialogDescription>
                </DialogHeader>
                <div class="grid min-w-0 grid-cols-1 gap-4">
                    <div class="grid min-w-0 grid-cols-1 gap-2">
                        <Label for="delete-reason" class="gap-1"
                            >Reason
                            <span class="text-status-danger">*</span></Label
                        >
                        <Select v-model="deleteReason">
                            <SelectTrigger
                                id="delete-reason"
                                class="w-full min-w-0 rounded-lg"
                            >
                                <SelectValue placeholder="Select a reason" />
                            </SelectTrigger>
                            <SelectContent>
                                <SelectItem
                                    v-for="reason in deletionReasons"
                                    :key="reason.value"
                                    :value="reason.value"
                                >
                                    {{ reason.label }}
                                </SelectItem>
                            </SelectContent>
                        </Select>
                    </div>
                    <div v-if="isOtherReason" class="grid grid-cols-1 gap-2">
                        <Label for="delete-reason-custom" class="gap-1"
                            >Other reason
                            <span class="text-status-danger">*</span></Label
                        >
                        <textarea
                            id="delete-reason-custom"
                            v-model="deleteReasonCustom"
                            placeholder="Enter your reason"
                            rows="3"
                            class="prism-field min-h-20"
                        ></textarea>
                    </div>
                </div>
                <DialogFooter>
                    <DialogClose as-child>
                        <Button variant="secondary">Cancel</Button>
                    </DialogClose>
                    <Button
                        variant="destructive"
                        :disabled="!canConfirmDelete"
                        @click="confirmDelete"
                        >Move to trash</Button
                    >
                </DialogFooter>
            </DialogContent>
        </Dialog>

        <div
            v-if="undoManager.pendingActions.value.length > 0"
            class="fixed right-3 bottom-3 left-3 z-50 flex flex-col gap-2 sm:right-4 sm:bottom-4 sm:left-auto sm:max-w-sm"
        >
            <ToastUndo
                v-for="action in undoManager.pendingActions.value"
                :id="action.id"
                :key="action.id"
                :resource-type="action.resourceType"
                :resource-id="action.resourceId"
                :resource-name="
                    String(action.data.label ?? `#${action.resourceId}`)
                "
                :on-undo="undoManager.undo"
                :on-dismiss="undoManager.cancel"
            />
        </div>
    </div>
</template>
