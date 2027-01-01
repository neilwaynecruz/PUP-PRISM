import inertia from '@inertiajs/vite';
import { wayfinder } from '@laravel/vite-plugin-wayfinder';
import tailwindcss from '@tailwindcss/vite';
import vue from '@vitejs/plugin-vue';
import laravel from 'laravel-vite-plugin';
import { defineConfig } from 'vite';

export default defineConfig({
    server: {
        host: 'localhost',
        strictPort: true,
        watch: {
            ignored: ['**/storage/**', '**/vendor/**', '**/test-results/**'],
        },
        hmr: {
            host: 'localhost',
        },
        warmup: {
            clientFiles: [
                'resources/js/app.ts',
                'resources/css/app.css',
                'resources/js/pages/auth/Login.vue',
            ],
        },
    },
    optimizeDeps: {
        include: ['vue-input-otp'],
    },
    plugins: [
        laravel({
            input: ['resources/css/app.css', 'resources/js/app.ts'],
            refresh: true,
            ...(process.env.PRISM_E2E_REALTIME === '1'
                ? { buildDirectory: 'build-realtime' }
                : {}),
        }),
        inertia(
            process.env.INERTIA_SSR_ENABLED === 'false' ? { ssr: false } : {},
        ),
        tailwindcss(),
        vue({
            template: {
                transformAssetUrls: {
                    base: null,
                    includeAbsolute: false,
                },
            },
        }),
        wayfinder({
            formVariants: true,
        }),
    ],
    build: {
        rolldownOptions: {
            output: {
                codeSplitting: {
                    groups: [
                        {
                            name: 'vue-core',
                            test: /node_modules[\\/](vue|@vue|@inertiajs)[\\/]/,
                            priority: 30,
                        },
                        {
                            name: 'fullcalendar',
                            test: /node_modules[\\/]@fullcalendar[\\/]/,
                            includeDependenciesRecursively: false,
                            priority: 20,
                        },
                        {
                            name: 'chartjs',
                            test: /node_modules[\\/]chart\.js[\\/]/,
                            includeDependenciesRecursively: false,
                            priority: 20,
                        },
                        {
                            name: 'reka-ui',
                            test: /node_modules[\\/]reka-ui[\\/]/,
                            includeDependenciesRecursively: false,
                            priority: 20,
                        },
                        {
                            name: 'realtime',
                            test: /node_modules[\\/](@laravel[\\/]echo-vue|laravel-echo|pusher-js)[\\/]/,
                            includeDependenciesRecursively: false,
                            priority: 20,
                        },
                    ],
                },
            },
        },
    },
});
