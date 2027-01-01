import type * as EchoVue from '@laravel/echo-vue';

export type EchoModule = typeof EchoVue;

const isClient = typeof window !== 'undefined';
const reverbAppKey = import.meta.env.VITE_REVERB_APP_KEY;

export const hasReverbConfig =
    isClient && typeof reverbAppKey === 'string' && reverbAppKey.trim() !== '';

let echoModulePromise: Promise<EchoModule | null> | null = null;

function readXsrfCookie(): string | null {
    if (typeof document === 'undefined') {
        return null;
    }

    const match = document.cookie.match(/(?:^|;\s*)XSRF-TOKEN=([^;]+)/);

    if (!match?.[1]) {
        return null;
    }

    try {
        return decodeURIComponent(match[1]);
    } catch {
        return match[1];
    }
}

function readMetaCsrfToken(): string | null {
    if (typeof document === 'undefined') {
        return null;
    }

    return (
        document
            .querySelector('meta[name="csrf-token"]')
            ?.getAttribute('content') ?? null
    );
}

/**
 * Lazily load and configure the singleton Laravel Echo instance once.
 * Uses a custom fetch authorizer reading the live XSRF-TOKEN cookie so private
 * channels authorize cleanly even after an Inertia SPA login rotates the session.
 */
export function ensureEchoConfigured(): Promise<EchoModule | null> {
    if (!hasReverbConfig) {
        return Promise.resolve(null);
    }

    if (echoModulePromise !== null) {
        return echoModulePromise;
    }

    echoModulePromise = import('@laravel/echo-vue')
        .then((mod) => {
            if (!mod.echoIsConfigured()) {
                const rawScheme = String(
                    import.meta.env.VITE_REVERB_SCHEME ||
                        window.location.protocol.slice(0, -1),
                ).toLowerCase();
                const forceTLS =
                    rawScheme === 'https' ||
                    window.location.protocol === 'https:';
                const parsedPort = Number(
                    import.meta.env.VITE_REVERB_PORT || (forceTLS ? 443 : 8080),
                );
                const configuredHost = String(
                    import.meta.env.VITE_REVERB_HOST ?? '',
                ).trim();
                const loopback = ['localhost', '127.0.0.1', '[::1]', '::1'];
                const wsHost =
                    !configuredHost ||
                    (loopback.includes(configuredHost) &&
                        !loopback.includes(window.location.hostname))
                        ? window.location.hostname
                        : configuredHost;

                mod.configureEcho({
                    broadcaster: 'reverb',
                    key: String(reverbAppKey).trim(),
                    wsHost,
                    wsPort: parsedPort,
                    wssPort: parsedPort,
                    forceTLS,
                    enabledTransports: ['ws', 'wss'],
                    authorizer: (channel: { name: string }) => ({
                        authorize: (
                            socketId: string,
                            callback: (
                                error: Error | null,
                                data: {
                                    auth: string;
                                    channel_data?: string;
                                    shared_secret?: string;
                                } | null,
                            ) => void,
                        ) => {
                            const xsrf = readXsrfCookie();
                            const metaCsrf = readMetaCsrfToken();
                            const headers: Record<string, string> = {
                                Accept: 'application/json',
                                'Content-Type': 'application/json',
                                'X-Requested-With': 'XMLHttpRequest',
                            };

                            if (xsrf) {
                                headers['X-XSRF-TOKEN'] = xsrf;
                            } else if (metaCsrf) {
                                headers['X-CSRF-TOKEN'] = metaCsrf;
                            }

                            void fetch('/broadcasting/auth', {
                                method: 'POST',
                                credentials: 'same-origin',
                                headers,
                                body: JSON.stringify({
                                    socket_id: socketId,
                                    channel_name: channel.name,
                                }),
                            })
                                .then(async (response) => {
                                    if (!response.ok) {
                                        throw new Error(
                                            `Broadcast authorization failed (${response.status}).`,
                                        );
                                    }

                                    const data = (await response.json()) as {
                                        auth: string;
                                        channel_data?: string;
                                        shared_secret?: string;
                                    };

                                    callback(null, data);
                                })
                                .catch((error: unknown) => {
                                    callback(
                                        error instanceof Error
                                            ? error
                                            : new Error(
                                                  'Broadcast authorization failed.',
                                              ),
                                        null,
                                    );
                                });
                        },
                    }),
                });
            }

            return mod;
        })
        .catch(() => {
            echoModulePromise = null;

            return null;
        });

    return echoModulePromise;
}
