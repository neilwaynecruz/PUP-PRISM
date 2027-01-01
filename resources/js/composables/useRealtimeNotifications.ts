import { router, usePage } from '@inertiajs/vue3';
import {
    computed,
    inject,
    onMounted,
    onUnmounted,
    provide,
    shallowRef,
    watch,
} from 'vue';
import type { InjectionKey } from 'vue';
import { toast } from 'vue-sonner';
import { ensureEchoConfigured } from '@/lib/echo';
import { realtimeProps } from '@/lib/realtimeProps';
import { verifyAuthenticatedSession } from '@/lib/sessionGuard';
import { dashboard } from '@/routes';
import { read, readAll } from '@/routes/notifications';
import type {
    Auth,
    RealtimeNotificationItem,
    SharedNotifications,
} from '@/types';

export const realtimeRefreshHeader = 'X-Prism-Realtime';

const realtimeKey: InjectionKey<
    ReturnType<typeof createRealtimeNotifications>
> = Symbol('PRISM realtime');
const fallbackInterval = 60_000;
const reconciliationInterval = 120_000;

export function provideRealtimeNotifications(): void {
    provide(realtimeKey, createRealtimeNotifications());
}

export function useRealtimeNotifications() {
    const realtime = inject(realtimeKey);

    if (!realtime) {
        throw new Error('Real-time updates require the application shell.');
    }

    return realtime;
}

function createRealtimeNotifications() {
    const page = usePage();
    const userId = computed(
        () => (page.props.auth as Auth | undefined)?.user?.id,
    );
    const notifications = shallowRef<RealtimeNotificationItem[]>([]);
    const unreadCount = shallowRef(0);
    const isSyncing = shallowRef(false);
    const connectionStatus = shallowRef<
        'connected' | 'connecting' | 'reconnecting' | 'disconnected' | 'offline'
    >('disconnected');
    const connectionLabel = computed(
        () =>
            ({
                connected: 'Live updates',
                connecting: 'Connecting…',
                reconnecting: 'Reconnecting…',
                disconnected: 'Updates delayed',
                offline: 'Offline',
            })[connectionStatus.value],
    );
    const hasUnread = computed(() => unreadCount.value > 0);
    const hasNotifications = computed(() => notifications.value.length > 0);

    const pending = new Set<string>();
    let foregroundVisits = 0;
    let refreshTimer: number | undefined;
    let connectTimer: number | undefined;
    let cancelRefresh: (() => void) | undefined;
    let disconnectChannel: (() => void) | undefined;
    let disconnectSocket: (() => void) | undefined;
    let generation = 0;
    let lastSync = Date.now();
    let hasConnectedOnce = false;
    let needsCatchUp = false;

    watch(
        () => page.props.notifications as SharedNotifications | undefined,
        (value) => {
            notifications.value = value?.items ?? [];
            unreadCount.value = value?.unreadCount ?? 0;
        },
        { immediate: true },
    );

    function invalidate(modules: string[]): void {
        for (const module of modules) {
            pending.add(module);
        }

        scheduleRefresh();
    }

    function scheduleRefresh(): void {
        if (
            refreshTimer !== undefined ||
            isSyncing.value ||
            foregroundVisits ||
            !pending.size ||
            document.hidden ||
            !navigator.onLine ||
            !userId.value
        ) {
            return;
        }

        refreshTimer = window.setTimeout(() => {
            refreshTimer = undefined;
            refresh();
        }, 120);
    }

    function refresh(): void {
        if (
            isSyncing.value ||
            foregroundVisits ||
            document.hidden ||
            !navigator.onLine ||
            !userId.value
        ) {
            return;
        }

        const modules = [...pending];
        pending.clear();
        const only = realtimeProps(page.component, modules);

        if (modules.includes('*') || modules.includes('search')) {
            window.dispatchEvent(new Event('app:refresh-search-results'));
        }

        if (
            modules.includes('*') ||
            modules.includes('products') ||
            modules.includes('master-data')
        ) {
            window.dispatchEvent(new Event('app:refresh-product-options'));
        }

        if (!only.length) {
            return;
        }

        const refreshGeneration = generation;
        const refreshUrl = page.url;
        isSyncing.value = true;
        let interrupted = false;
        router.reload({
            only,
            preserveErrors: true,
            showProgress: false,
            headers: { [realtimeRefreshHeader]: '1' },
            onCancelToken: (token) => {
                cancelRefresh = token.cancel;
            },
            onCancel: () => {
                interrupted = true;
            },
            onSuccess: () => {
                lastSync = Date.now();
            },
            onNetworkError: () => {
                connectionStatus.value = navigator.onLine
                    ? 'disconnected'
                    : 'offline';

                return false;
            },
            onHttpException: ({ status }) => {
                if (
                    status === 401 ||
                    status === 403 ||
                    status === 404 ||
                    status === 419
                ) {
                    void verifyAuthenticatedSession({ force: true });

                    if (status === 403) {
                        router.visit(dashboard().url, { replace: true });
                    }

                    if (status === 403 || status === 404) {
                        connectionStatus.value = 'disconnected';
                        toast.info(
                            status === 404
                                ? 'This record is no longer available.'
                                : 'Your access to this page has changed.',
                        );
                    }
                }

                return false;
            },
            onFinish: () => {
                if (generation !== refreshGeneration) {
                    return;
                }

                isSyncing.value = false;
                cancelRefresh = undefined;

                if (interrupted && page.url === refreshUrl) {
                    modules.forEach((module) => pending.add(module));
                }

                scheduleRefresh();
            },
        });
    }

    async function subscribe(id: number | undefined): Promise<void> {
        const subscription = ++generation;
        disconnectChannel?.();
        disconnectChannel = undefined;
        cancelRefresh?.();
        cancelRefresh = undefined;
        isSyncing.value = false;
        pending.clear();
        window.clearTimeout(connectTimer);
        connectionStatus.value = navigator.onLine ? 'connecting' : 'offline';

        if (!id) {
            disconnectSocket?.();
            disconnectSocket = undefined;
            hasConnectedOnce = false;
            needsCatchUp = false;

            return;
        }

        connectTimer = window.setTimeout(() => {
            if (connectionStatus.value === 'connecting') {
                connectionStatus.value = 'disconnected';
            }
        }, 6000);

        try {
            const mod = await ensureEchoConfigured();

            if (subscription !== generation) {
                return;
            }

            if (!mod) {
                connectionStatus.value = 'disconnected';

                return;
            }

            const instance = mod.echo<'reverb'>();
            const name = `App.Models.User.${id}`;
            const channel = instance.private(name);
            const recentNotifications = new Set<string>();
            const pusher = (
                instance.connector as {
                    pusher?: {
                        connection?: { state?: string };
                        connect?: () => void;
                        disconnect?: () => void;
                    };
                }
            )?.pusher;
            disconnectSocket = () => {
                pusher?.disconnect?.();
            };

            if (
                navigator.onLine &&
                pusher?.connect &&
                pusher.connection?.state &&
                ['disconnected', 'unavailable', 'failed'].includes(
                    pusher.connection.state,
                )
            ) {
                pusher.connect();
            }

            const unsubscribe = instance.connector.onConnectionChange(
                (status) => {
                    if (subscription !== generation || status === 'connected') {
                        return;
                    }

                    if (hasConnectedOnce) {
                        needsCatchUp = true;
                    }

                    connectionStatus.value = !navigator.onLine
                        ? 'offline'
                        : status === 'connecting' || status === 'reconnecting'
                          ? 'reconnecting'
                          : 'disconnected';
                },
            );
            disconnectChannel = () => {
                unsubscribe();
                instance.leave(name);
            };

            channel
                .subscribed(() => {
                    if (subscription === generation) {
                        window.clearTimeout(connectTimer);
                        connectionStatus.value = 'connected';
                        const shouldCatchUp = needsCatchUp;
                        hasConnectedOnce = true;
                        needsCatchUp = false;

                        if (shouldCatchUp) {
                            invalidate(['*']);
                        }
                    }
                })
                .error(() => {
                    if (subscription === generation) {
                        connectionStatus.value = 'disconnected';
                        void verifyAuthenticatedSession({ force: true });
                    }
                });
            channel.listen(
                '.inventory.updated',
                ({ modules }: { modules?: string[] }) => {
                    if (subscription === generation) {
                        invalidate(modules ?? []);
                    }
                },
            );
            channel.notification(
                (notification: Partial<RealtimeNotificationItem>) => {
                    if (subscription !== generation) {
                        return;
                    }

                    if (
                        !notification.id ||
                        !recentNotifications.has(notification.id)
                    ) {
                        if (notification.id) {
                            if (recentNotifications.size >= 100) {
                                recentNotifications.delete(
                                    recentNotifications.values().next().value!,
                                );
                            }

                            recentNotifications.add(notification.id);
                        }

                        toast[notification.severity ?? 'info'](
                            notification.title ?? 'New notification',
                            {
                                description: notification.message,
                            },
                        );
                    }

                    invalidate(['notifications']);
                },
            );
        } catch {
            if (subscription === generation) {
                connectionStatus.value = 'disconnected';
            }
        }
    }

    function recover(): void {
        if (!document.hidden && navigator.onLine && userId.value) {
            void verifyAuthenticatedSession().then((valid) => {
                if (valid && userId.value) {
                    invalidate(['*']);
                }
            });
        }
    }

    function markOffline(): void {
        generation++;
        needsCatchUp = true;
        cancelRefresh?.();
        cancelRefresh = undefined;
        isSyncing.value = false;
        pending.clear();
        window.clearTimeout(refreshTimer);
        refreshTimer = undefined;
        window.clearTimeout(connectTimer);
        disconnectChannel?.();
        disconnectChannel = undefined;
        disconnectSocket?.();
        connectionStatus.value = 'offline';
    }

    const cleanups: Array<() => void> = [];
    onMounted(() => {
        cleanups.push(
            router.on('start', ({ detail: { visit } }) => {
                if (!visit.headers[realtimeRefreshHeader] && !visit.prefetch) {
                    foregroundVisits++;
                    cancelRefresh?.();
                }
            }),
            router.on('finish', ({ detail: { visit } }) => {
                if (!visit.headers[realtimeRefreshHeader] && !visit.prefetch) {
                    foregroundVisits = Math.max(0, foregroundVisits - 1);
                }

                scheduleRefresh();
            }),
            watch(userId, (id) => void subscribe(id), { immediate: true }),
        );

        const timer = window.setInterval(() => {
            const delay =
                connectionStatus.value === 'connected'
                    ? reconciliationInterval
                    : fallbackInterval;

            if (Date.now() - lastSync >= delay) {
                recover();
            }
        }, fallbackInterval);
        window.addEventListener('offline', markOffline);
        const reconnect = () => {
            needsCatchUp = true;
            void subscribe(userId.value).then(() => {
                if (connectionStatus.value === 'disconnected') {
                    recover();
                }
            });
        };
        window.addEventListener('online', reconnect);
        document.addEventListener('visibilitychange', recover);
        cleanups.push(() => {
            window.clearInterval(timer);
            window.removeEventListener('offline', markOffline);
            window.removeEventListener('online', reconnect);
            document.removeEventListener('visibilitychange', recover);
        });
    });
    onUnmounted(() => {
        generation++;
        cancelRefresh?.();
        disconnectChannel?.();
        window.clearTimeout(refreshTimer);
        window.clearTimeout(connectTimer);
        cleanups.forEach((cleanup) => cleanup());
    });

    function markReadLocally(notificationId: string): void {
        notifications.value = notifications.value.map((notification) => {
            if (notification.id === notificationId) {
                return {
                    ...notification,
                    readAt: notification.readAt ?? new Date().toISOString(),
                };
            }

            return notification;
        });

        unreadCount.value = notifications.value.filter(
            (item) => item.readAt === null,
        ).length;
    }

    function markAllReadLocally(): void {
        const timestamp = new Date().toISOString();

        notifications.value = notifications.value.map((notification) => ({
            ...notification,
            readAt: notification.readAt ?? timestamp,
        }));
        unreadCount.value = 0;
    }

    function openNotification(notification: RealtimeNotificationItem): void {
        const visit = () => {
            if (notification.url) {
                router.visit(notification.url, {
                    preserveScroll: true,
                });
            }
        };

        if (notification.readAt !== null) {
            visit();

            return;
        }

        markReadLocally(notification.id);

        router.put(
            read.url({ notification: notification.id }),
            {},
            {
                only: ['notifications'],
                preserveScroll: true,
                preserveState: true,
                onError: () => invalidate(['notifications']),
                onSuccess: visit,
            },
        );
    }

    function markAllAsRead(): void {
        if (!hasUnread.value) {
            return;
        }

        markAllReadLocally();

        router.put(
            readAll.url(),
            {},
            {
                only: ['notifications'],
                preserveScroll: true,
                preserveState: true,
                onError: () => invalidate(['notifications']),
            },
        );
    }

    return {
        connectionLabel,
        connectionStatus,
        hasNotifications,
        hasUnread,
        isSyncing,
        markAllAsRead,
        notifications,
        openNotification,
        unreadCount,
    };
}
