<script setup lang="ts">
import { Download, RefreshCw, WifiOff, X } from 'lucide-vue-next';
import { Button } from '@/components/ui/button';
import { usePwa } from '@/composables/usePwa';

const {
    applyUpdate,
    canInstall,
    dismissInstall,
    dismissUpdate,
    installApplication,
    isOnline,
    updateAvailable,
} = usePwa();
</script>

<template>
    <div
        class="pointer-events-none fixed inset-x-3 bottom-3 z-[90] flex justify-center sm:inset-x-auto sm:right-5 sm:bottom-5"
        aria-live="polite"
        aria-atomic="true"
    >
        <section
            v-if="!isOnline"
            class="prism-panel pointer-events-auto flex w-full max-w-md items-start gap-3 border-status-warning/50 p-4 shadow-elevated"
            role="status"
        >
            <WifiOff
                class="mt-0.5 h-5 w-5 shrink-0 text-status-warning"
                aria-hidden="true"
            />
            <div class="min-w-0">
                <p class="font-semibold">You are offline</p>
                <p class="mt-1 text-sm leading-5 text-muted-foreground">
                    Reconnect to the internet before you submit changes. PRISM
                    cannot save your work while you are offline.
                </p>
            </div>
        </section>

        <section
            v-else-if="updateAvailable"
            class="prism-panel pointer-events-auto flex max-h-[calc(100dvh-2rem)] w-full max-w-md items-start gap-3 overflow-y-auto p-4 shadow-elevated"
            role="status"
        >
            <RefreshCw
                class="mt-0.5 h-5 w-5 shrink-0 text-primary"
                aria-hidden="true"
            />
            <div class="min-w-0 flex-1">
                <p class="font-semibold">A PRISM update is ready</p>
                <p class="mt-1 text-sm leading-5 text-muted-foreground">
                    Refresh to start using the latest version.
                </p>
                <Button
                    type="button"
                    class="mt-3 w-full sm:w-auto"
                    size="sm"
                    @click="applyUpdate"
                >
                    Refresh now
                </Button>
            </div>
            <Button
                type="button"
                variant="ghost"
                size="icon"
                class="-mt-2 -mr-2"
                aria-label="Close update notice"
                @click="dismissUpdate"
            >
                <X class="h-4 w-4" aria-hidden="true" />
            </Button>
        </section>

        <section
            v-else-if="canInstall"
            class="prism-panel pointer-events-auto flex max-h-[calc(100dvh-2rem)] w-full max-w-md items-start gap-3 overflow-y-auto p-4 shadow-elevated"
            role="status"
        >
            <Download
                class="mt-0.5 h-5 w-5 shrink-0 text-primary"
                aria-hidden="true"
            />
            <div class="min-w-0 flex-1">
                <p class="font-semibold">Install PRISM</p>
                <p class="mt-1 text-sm leading-5 text-muted-foreground">
                    Add PRISM to this device for quicker access. You still need
                    an internet connection to save changes.
                </p>
                <Button
                    type="button"
                    class="mt-3 w-full sm:w-auto"
                    size="sm"
                    @click="installApplication"
                >
                    Install app
                </Button>
            </div>
            <Button
                type="button"
                variant="ghost"
                size="icon"
                class="-mt-2 -mr-2"
                aria-label="Close install suggestion"
                @click="dismissInstall"
            >
                <X class="h-4 w-4" aria-hidden="true" />
            </Button>
        </section>
    </div>
</template>
