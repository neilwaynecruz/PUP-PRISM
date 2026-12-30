import { createInertiaApp, router } from '@inertiajs/vue3';
import { resolvePageComponent } from 'laravel-vite-plugin/inertia-helpers';
import type { DefineComponent } from 'vue';
import { initializeTheme } from '@/composables/useAppearance';
import { initializeAppNavigation } from '@/composables/useAppNavigation';
import { initializePwa } from '@/composables/usePwa';
import { initializeFlashToast } from '@/lib/flashToast';
import { initializeSessionGuard } from '@/lib/sessionGuard';

const reverbAppKey = import.meta.env.VITE_REVERB_APP_KEY;

if (
    typeof window !== 'undefined' &&
    typeof reverbAppKey === 'string' &&
    reverbAppKey.trim() !== ''
) {
    void import('@laravel/echo-vue')
        .then(({ configureEcho }) => {
            configureEcho({
                broadcaster: 'reverb',
            });
        })
        .catch(() => {
            // Ignore aborted chunk loads if navigation occurs before Echo resolves.
        });
}

const appName = import.meta.env.VITE_APP_NAME || 'PRISM';

async function notifyToast(
    type: 'warning' | 'error',
    message: string,
): Promise<void> {
    try {
        const { toast } = await import('vue-sonner');
        toast[type](message);
    } catch {
        // Ignore aborted chunk loads during navigation or offline transitions.
    }
}

if (typeof window !== 'undefined') {
    let lastNetworkToastAt = 0;

    router.on('networkError', (event) => {
        event.preventDefault();

        const now = Date.now();

        if (now - lastNetworkToastAt < 4000) {
            return;
        }

        lastNetworkToastAt = now;

        const isOffline =
            typeof navigator !== 'undefined' && navigator.onLine === false;

        if (isOffline) {
            void notifyToast(
                'warning',
                'You are offline. You can view saved information, but you need to reconnect before submitting changes.',
            );

            return;
        }

        void notifyToast(
            'error',
            "We couldn't connect to PRISM. Please check your connection and try again.",
        );
    });

    router.on('httpException', (event) => {
        const status = event.detail?.response?.status;

        if (status === 419) {
            event.preventDefault();
            void notifyToast(
                'warning',
                'This page was open for a while and needed a refresh. Please try again.',
            );
            router.reload({ only: ['auth', 'flash'] });
        }
    });
}

const pageModules = import.meta.glob<DefineComponent>('./pages/**/*.vue');
const loadedLayouts: Partial<
    Record<'app' | 'auth' | 'settings', DefineComponent>
> = {};

async function ensureLayoutLoaded(name: string): Promise<void> {
    if (name.startsWith('auth/')) {
        if (!loadedLayouts.auth) {
            const mod = await import('@/layouts/AuthLayout.vue');
            loadedLayouts.auth = mod.default as DefineComponent;
        }

        return;
    }

    const tasks: Promise<void>[] = [];

    if (!loadedLayouts.app) {
        tasks.push(
            import('@/layouts/AppLayout.vue').then((mod) => {
                loadedLayouts.app = mod.default as DefineComponent;
            }),
        );
    }

    if (name.startsWith('settings/') && !loadedLayouts.settings) {
        tasks.push(
            import('@/layouts/settings/Layout.vue').then((mod) => {
                loadedLayouts.settings = mod.default as DefineComponent;
            }),
        );
    }

    if (tasks.length > 0) {
        await Promise.all(tasks);
    }
}

createInertiaApp({
    // Resolve the page component and only its required layout chunk in parallel.
    resolve: async (name) => {
        const [page] = await Promise.all([
            resolvePageComponent(`./pages/${name}.vue`, pageModules),
            ensureLayoutLoaded(name),
        ]);

        return page;
    },
    title: (title) => (title ? `${title} - ${appName}` : appName),
    layout: (name) => {
        if (name.startsWith('auth/')) {
            return loadedLayouts.auth;
        }

        if (name.startsWith('settings/')) {
            return [loadedLayouts.app, loadedLayouts.settings].filter(
                Boolean,
            ) as DefineComponent[];
        }

        return loadedLayouts.app;
    },
    progress: {
        color: '#6f142f',
    },
});

// This will set light / dark mode on page load...
initializeTheme();

// This will listen for flash toast data from the server...
initializeFlashToast();

// This keeps module navigation feedback in sync across persistent layouts.
initializeAppNavigation();

initializeSessionGuard();

initializePwa();
