<script setup lang="ts">
import { Head, Link, router } from '@inertiajs/vue3';
import { computed, onBeforeUnmount, ref, watch } from 'vue';
import AdminPagination from '@/components/admin/AdminPagination.vue';
import Heading from '@/components/Heading.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { useOptimisticState } from '@/composables/useOptimisticState';
import { statusLabel } from '@/lib/statusLabels';
import {
    index as notificationsIndex,
    read as markNotificationRead,
    readAll,
} from '@/routes/notifications';

type NotificationRow = {
    id: string;
    type: string;
    category: string;
    severity: string;
    title: string;
    message: string;
    url: string | null;
    createdAt: string | null;
    readAt: string | null;
};

type PaginationLink = { url: string | null; label: string; active: boolean };

const props = defineProps<{
    filters: {
        search: string;
        read: string;
        category: string;
        date_from: string;
        date_to: string;
    };
    notificationPage: {
        data: NotificationRow[];
        links: PaginationLink[];
    };
    categories: string[];
    unreadCount: number;
}>();

defineOptions({
    name: 'NotificationsIndexPage',
    layout: {
        breadcrumbs: [{ title: 'Notifications', href: notificationsIndex() }],
    },
});

const search = ref(props.filters.search ?? '');
const readFilter = ref(props.filters.read ?? '');
const category = ref(props.filters.category ?? '');
const dateFrom = ref(props.filters.date_from ?? '');
const dateTo = ref(props.filters.date_to ?? '');
const markingAllRead = ref(false);
const optimisticState = useOptimisticState();

watch(
    () => props.notificationPage.data,
    (rows) => {
        optimisticState.initialize(rows);
    },
    { immediate: true },
);

const displayNotifications = computed<NotificationRow[]>(
    () => optimisticState.items.value as NotificationRow[],
);

let refreshTimer: number | undefined;

watch([search, readFilter, category, dateFrom, dateTo], () => {
    window.clearTimeout(refreshTimer);
    refreshTimer = window.setTimeout(() => {
        router.get(
            notificationsIndex().url,
            {
                search: search.value || undefined,
                read: readFilter.value || undefined,
                category: category.value || undefined,
                date_from: dateFrom.value || undefined,
                date_to: dateTo.value || undefined,
            },
            { preserveScroll: true, preserveState: true, replace: true },
        );
    }, 250);
});

onBeforeUnmount(() => {
    window.clearTimeout(refreshTimer);
});

function formatTimestamp(value: string | null): string {
    if (!value) {
        return '—';
    }

    return new Date(value).toLocaleString();
}

function markRead(notificationId: string): void {
    const actionKey = `read-${notificationId}`;
    optimisticState.optimisticUpdate(actionKey, notificationId, {
        readAt: new Date().toISOString(),
    });

    router.put(
        markNotificationRead(notificationId).url,
        {},
        {
            preserveScroll: true,
            onSuccess: () => optimisticState.confirmSuccess(actionKey),
            onError: () =>
                optimisticState.rollback(
                    actionKey,
                    new Error(
                        "We couldn't mark this notification as read. Please try again.",
                    ),
                ),
        },
    );
}

function markAllRead(): void {
    if (markingAllRead.value || props.unreadCount === 0) {
        return;
    }

    markingAllRead.value = true;

    router.put(
        readAll().url,
        {},
        {
            preserveScroll: true,
            onFinish: () => {
                markingAllRead.value = false;
            },
        },
    );
}

function unreadDescription(): string {
    if (props.unreadCount === 0) {
        return 'Review updates about your work. You have no unread notifications.';
    }

    return `Review updates about your work. You have ${props.unreadCount} unread ${props.unreadCount === 1 ? 'notification' : 'notifications'}.`;
}

const hasActiveFilters = computed(() =>
    Object.values(props.filters).some((value) => Boolean(value)),
);

function clearFilters(): void {
    search.value = '';
    readFilter.value = '';
    category.value = '';
    dateFrom.value = '';
    dateTo.value = '';
}

const displayLabels: Record<string, string> = {
    requisition: 'Request',
    procurement: 'Purchasing',
    application_error: 'System error',
    info: 'Update',
};

function formatLabel(value: string): string {
    return displayLabels[value?.toLowerCase()] ?? statusLabel(value);
}

function severityToneClass(severity: string): string {
    switch (severity.toLowerCase()) {
        case 'critical':
        case 'error':
            return 'border-status-danger/30 bg-status-danger/10 text-status-danger';
        case 'warning':
            return 'border-status-warning/30 bg-status-warning/10 text-status-warning';
        case 'success':
            return 'border-status-success/30 bg-status-success/10 text-status-success';
        default:
            return 'border-status-info/30 bg-status-info/10 text-status-info';
    }
}
</script>

<template>
    <Head title="Notifications" />

    <div class="prism-page">
        <div class="prism-page-header">
            <Heading
                variant="small"
                title="Notifications"
                :description="unreadDescription()"
            />

            <div class="prism-actions">
                <Button
                    variant="outline"
                    :disabled="unreadCount === 0 || markingAllRead"
                    @click="markAllRead"
                >
                    {{
                        markingAllRead ? 'Marking as read…' : 'Mark all as read'
                    }}
                </Button>
            </div>
        </div>

        <fieldset
            class="prism-panel grid grid-cols-1 gap-3 p-4 sm:grid-cols-2 lg:grid-cols-4 2xl:grid-cols-6"
        >
            <legend class="sr-only">Filter notifications</legend>
            <label
                class="grid min-w-0 grid-cols-1 gap-1.5 text-xs font-medium text-muted-foreground sm:col-span-2 lg:col-span-4 2xl:col-span-2"
            >
                Search
                <Input
                    v-model="search"
                    name="notification_search"
                    autocomplete="off"
                    aria-label="Search notifications"
                    placeholder="Search by title or message"
                    class="rounded-lg"
                />
            </label>
            <label
                class="grid min-w-0 grid-cols-1 gap-1.5 text-xs font-medium text-muted-foreground"
            >
                Read status
                <select
                    v-model="readFilter"
                    name="notification_read_status"
                    class="prism-field sm:py-1.5"
                >
                    <option value="">All statuses</option>
                    <option value="unread">Unread</option>
                    <option value="read">Read</option>
                </select>
            </label>
            <label
                class="grid min-w-0 grid-cols-1 gap-1.5 text-xs font-medium text-muted-foreground"
            >
                Category
                <select
                    v-model="category"
                    name="notification_category"
                    class="prism-field sm:py-1.5"
                >
                    <option value="">All categories</option>
                    <option
                        v-for="categoryOption in categories"
                        :key="categoryOption"
                        :value="categoryOption"
                    >
                        {{ formatLabel(categoryOption) }}
                    </option>
                </select>
            </label>
            <label
                class="grid min-w-0 grid-cols-1 gap-1.5 text-xs font-medium text-muted-foreground"
            >
                From date
                <Input
                    v-model="dateFrom"
                    name="notification_date_from"
                    type="date"
                    class="rounded-lg tabular-nums"
                />
            </label>
            <label
                class="grid min-w-0 grid-cols-1 gap-1.5 text-xs font-medium text-muted-foreground"
            >
                To date
                <Input
                    v-model="dateTo"
                    name="notification_date_to"
                    type="date"
                    class="rounded-lg tabular-nums"
                />
            </label>
            <div
                v-if="hasActiveFilters"
                class="prism-actions col-span-full sm:justify-end"
            >
                <Button
                    type="button"
                    variant="ghost"
                    size="sm"
                    @click="clearFilters"
                >
                    Clear filters
                </Button>
            </div>
        </fieldset>

        <div class="prism-panel overflow-hidden">
            <div
                v-if="displayNotifications.length === 0"
                class="flex flex-col items-center gap-1.5 px-4 py-10 text-center sm:py-14"
            >
                <p class="prism-section-title">
                    {{
                        hasActiveFilters
                            ? 'No matching notifications'
                            : 'No notifications yet'
                    }}
                </p>
                <p class="max-w-sm text-sm text-muted-foreground">
                    {{
                        hasActiveFilters
                            ? 'Try a different search or clear your filters.'
                            : 'Updates about requests, bookings, stock, and handovers will appear here.'
                    }}
                </p>
            </div>
            <article
                v-for="notification in displayNotifications"
                :key="notification.id"
                class="flex flex-col gap-3 border-b border-border p-4 last:border-b-0 sm:flex-row sm:items-start sm:gap-4 sm:px-6"
            >
                <div class="flex min-w-0 flex-1 items-start gap-3">
                    <span
                        aria-hidden="true"
                        class="mt-1.5 h-2.5 w-2.5 shrink-0 rounded-full"
                        :class="
                            notification.readAt ? 'bg-border' : 'bg-primary'
                        "
                    />
                    <div class="min-w-0 flex-1">
                        <div
                            class="flex flex-wrap items-center justify-between gap-2"
                        >
                            <h2
                                class="min-w-0 text-sm font-semibold wrap-break-word"
                            >
                                {{ notification.title }}
                                <span class="sr-only">
                                    —
                                    {{
                                        notification.readAt ? 'Read' : 'Unread'
                                    }}
                                </span>
                            </h2>
                            <span
                                class="text-xs text-muted-foreground tabular-nums"
                            >
                                {{ formatTimestamp(notification.createdAt) }}
                            </span>
                        </div>
                        <p
                            class="mt-1 max-w-4xl text-sm leading-relaxed wrap-break-word text-muted-foreground"
                        >
                            {{ notification.message }}
                        </p>
                        <div class="mt-2 flex flex-wrap items-center gap-2">
                            <span
                                class="prism-pill border-border bg-muted text-muted-foreground"
                            >
                                {{ formatLabel(notification.category) }}
                            </span>
                            <span
                                class="prism-pill"
                                :class="
                                    severityToneClass(notification.severity)
                                "
                            >
                                {{ formatLabel(notification.severity) }}
                            </span>
                        </div>
                    </div>
                </div>
                <div
                    class="prism-actions sm:shrink-0 sm:flex-col sm:flex-nowrap sm:items-stretch lg:flex-row"
                >
                    <Button
                        v-if="!notification.readAt"
                        variant="outline"
                        size="sm"
                        :disabled="
                            optimisticState.isProcessing(notification.id)
                        "
                        @click="markRead(notification.id)"
                    >
                        Mark as read
                    </Button>
                    <Button
                        v-if="notification.url"
                        variant="ghost"
                        size="sm"
                        as-child
                    >
                        <Link :href="notification.url">View details</Link>
                    </Button>
                </div>
            </article>
        </div>

        <AdminPagination
            :links="notificationPage.links"
            label="Notification pages"
        />
    </div>
</template>
