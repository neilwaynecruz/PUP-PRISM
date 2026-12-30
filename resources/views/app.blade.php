<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}"  @class(['dark' => ($appearance ?? 'system') == 'dark'])>
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <meta name="csrf-token" content="{{ csrf_token() }}">
        <meta name="application-name" content="{{ config('app.name', 'PRISM') }}">
        <meta name="apple-mobile-web-app-capable" content="yes">
        <meta name="apple-mobile-web-app-title" content="{{ config('app.name', 'PRISM') }}">
        <meta name="mobile-web-app-capable" content="yes">
        <meta name="msapplication-TileColor" content="#6f142f">
        <meta name="msapplication-TileImage" content="/Icons/prism-icon-192x192.png?v=8">
        <meta name="theme-color" content="#6f142f">

        {{-- Inline script to detect system dark mode and saved display preferences immediately --}}
        <script>
            (function() {
                const appearance = @js($appearance ?? 'system');

                if (appearance === 'system') {
                    const prefersDark = window.matchMedia('(prefers-color-scheme: dark)').matches;

                    if (prefersDark) {
                        document.documentElement.classList.add('dark');
                    }
                }

                try {
                    if (localStorage.getItem('prism_table_density') === 'compact') {
                        document.documentElement.dataset.density = 'compact';
                    }

                    if (localStorage.getItem('prism_reduced_motion') === 'true') {
                        document.documentElement.dataset.reducedMotion = 'true';
                    }
                } catch (e) {}
            })();
        </script>

        {{-- Inline style to set the HTML background color based on our theme in app.css --}}
        <style>
            html {
                background-color: #f4efe8;
            }

            html.dark {
                background-color: #141110;
            }
        </style>

        <link rel="apple-touch-icon" sizes="57x57" href="/apple-icon-57x57.png?v=8">
        <link rel="apple-touch-icon" sizes="60x60" href="/apple-icon-60x60.png?v=8">
        <link rel="apple-touch-icon" sizes="72x72" href="/apple-icon-72x72.png?v=8">
        <link rel="apple-touch-icon" sizes="76x76" href="/apple-icon-76x76.png?v=8">
        <link rel="apple-touch-icon" sizes="114x114" href="/apple-icon-114x114.png?v=8">
        <link rel="apple-touch-icon" sizes="120x120" href="/apple-icon-120x120.png?v=8">
        <link rel="apple-touch-icon" sizes="144x144" href="/apple-icon-144x144.png?v=8">
        <link rel="apple-touch-icon" sizes="152x152" href="/apple-icon-152x152.png?v=8">
        <link rel="apple-touch-icon" sizes="180x180" href="/apple-icon-180x180.png?v=8">
        <link rel="icon" href="/favicon.ico?v=8" sizes="any">
        <link rel="icon" type="image/svg+xml" href="/favicon.svg?v=8">
        <link rel="icon" type="image/png" sizes="192x192" href="/Icons/prism-icon-192x192.png?v=8">
        <link rel="icon" type="image/png" sizes="32x32" href="/favicon-32x32.png?v=8">
        <link rel="icon" type="image/png" sizes="96x96" href="/favicon-96x96.png?v=8">
        <link rel="icon" type="image/png" sizes="16x16" href="/favicon-16x16.png?v=8">
        <link rel="manifest" href="/manifest.webmanifest">
        @if (! app()->environment('testing'))
            <link rel="preload" href="{{ \Illuminate\Support\Facades\Vite::asset('resources/fonts/Inter-Variable.woff2') }}" as="font" type="font/woff2" crossorigin>
        @endif

        @vite(['resources/css/app.css', 'resources/js/app.ts', "resources/js/pages/{$page['component']}.vue"])
        <x-inertia::head>
            <title>{{ config('app.name', 'Laravel') }}</title>
        </x-inertia::head>
    </head>
    <body class="font-sans antialiased">
        <x-inertia::app />
    </body>
</html>
