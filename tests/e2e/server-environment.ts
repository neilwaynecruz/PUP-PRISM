import { resolve } from 'path';

export const e2eRealtime = process.env.PRISM_E2E_REALTIME === '1';
export const e2eReverbPort = process.env.PRISM_E2E_REVERB_PORT || '8091';
const e2eName = e2eRealtime ? 'e2e-realtime' : 'e2e';
export const realtimeEnvironment = {
    BROADCAST_CONNECTION: 'reverb',
    REVERB_APP_ID: 'prism-realtime-e2e',
    REVERB_APP_KEY: 'prism-realtime-e2e-public',
    REVERB_APP_SECRET: 'prism-realtime-e2e-fixture',
    REVERB_HOST: '127.0.0.1',
    REVERB_PORT: e2eReverbPort,
    REVERB_SCHEME: 'http',
    REVERB_ALLOWED_ORIGINS: '127.0.0.1',
    VITE_REVERB_APP_KEY: 'prism-realtime-e2e-public',
    VITE_REVERB_HOST: '127.0.0.1',
    VITE_REVERB_PORT: e2eReverbPort,
    VITE_REVERB_SCHEME: 'http',
};

export const e2eBaseUrl =
    process.env.E2E_APP_URL ||
    (e2eRealtime ? 'http://127.0.0.1:8014' : 'http://127.0.0.1:8001');
export const e2eProjectRoot = resolve(import.meta.dirname, '..', '..');
export const e2eSessionDirectory = resolve(
    e2eProjectRoot,
    'storage/framework/testing/' + e2eName + '-sessions',
);
export const e2eDatabasePath = resolve(
    e2eProjectRoot,
    'database',
    e2eName + '.sqlite',
);
export const e2eTemplateDatabasePath = resolve(
    e2eProjectRoot,
    'storage',
    'framework',
    'testing',
    e2eName + '.template.sqlite',
);
export const e2eTwoFactorFixturesPath = resolve(
    e2eProjectRoot,
    'storage',
    'framework',
    'testing',
    e2eName + '-two-factor.json',
);
export const e2eSsrBundlePath = resolve(
    e2eProjectRoot,
    'bootstrap',
    'ssr',
    'app.js',
);
export const e2eConfigCachePath = resolve(
    e2eProjectRoot,
    'bootstrap/cache/' + e2eName + '-config.php',
);
export const e2eRoutesCachePath = resolve(
    e2eProjectRoot,
    'bootstrap/cache/' + e2eName + '-routes.php',
);
export const e2eEventsCachePath = resolve(
    e2eProjectRoot,
    'bootstrap/cache/' + e2eName + '-events.php',
);
export const e2eServerStatePath = resolve(
    e2eProjectRoot,
    'storage',
    'framework',
    'testing',
    e2eRealtime ? 'playwright-realtime-server.json' : 'playwright-server.json',
);

export function e2eEnvironment(): NodeJS.ProcessEnv {
    return {
        ...process.env,
        APP_ENV: 'e2e',
        APP_CONFIG_CACHE: 'bootstrap/cache/' + e2eName + '-config.php',
        APP_ROUTES_CACHE: 'bootstrap/cache/' + e2eName + '-routes.php',
        APP_EVENTS_CACHE: 'bootstrap/cache/' + e2eName + '-events.php',
        APP_URL: e2eBaseUrl,
        BOOST_BROWSER_LOGS_WATCHER: 'false',
        BCRYPT_ROUNDS: '4',
        INERTIA_SSR_ENABLED: 'false',
        DB_CONNECTION: 'sqlite',
        DB_URL: '',
        DB_DATABASE: resolve(e2eProjectRoot, 'database', e2eName + '.sqlite'),
        DB_SQLITE_BUSY_TIMEOUT: '5000',
        CACHE_STORE: 'array',
        MAIL_MAILER: 'array',
        QUEUE_CONNECTION: e2eRealtime ? 'database' : 'sync',
        ...(e2eRealtime ? realtimeEnvironment : {}),
        SESSION_DRIVER: 'file',
        SESSION_FILES: e2eSessionDirectory,
    };
}
