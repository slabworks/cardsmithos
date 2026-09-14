<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" @class(['dark' => ($appearance ?? 'system') == 'dark'])>
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">

        {{-- Inline script to detect system dark mode preference and apply it immediately --}}
        <script>
            (function() {
                const appearance = '{{ $appearance ?? "system" }}';

                if (appearance === 'system') {
                    const prefersDark = window.matchMedia('(prefers-color-scheme: dark)').matches;

                    if (prefersDark) {
                        document.documentElement.classList.add('dark');
                    }
                }
            })();
        </script>

        {{-- Inline style to set the HTML background color based on our theme in app.css --}}
        <style>
            html {
                background-color: oklch(1 0 0);
            }

            html.dark {
                background-color: oklch(0.145 0 0);
            }
        </style>

        <meta name="description" content="{{ config('cardsmithos.description') }}">
        <meta name="keywords" content="{{ config('cardsmithos.keywords') }}">

        <meta property="og:type" content="website">
        <meta property="og:site_name" content="{{ config('cardsmithos.name', config('app.name')) }}">
        <meta property="og:url" content="{{ url()->current() }}">
        <meta property="og:title" content="{{ config('cardsmithos.name') }} — {{ config('cardsmithos.title') }}">
        <meta property="og:description" content="{{ config('cardsmithos.description') }}">
        <meta property="og:image" content="{{ url('/og.webp') }}">
        <meta property="og:image:type" content="image/png">

        <meta name="twitter:card" content="summary_large_image">
        <meta name="twitter:title" content="{{ config('cardsmithos.name') }} — {{ config('cardsmithos.title') }}">
        <meta name="twitter:description" content="{{ config('cardsmithos.description') }}">
        <meta name="twitter:image" content="{{ url('/og.webp') }}">

        <link rel="canonical" href="{{ url()->current() }}">
        <link rel="icon" href="/favicon.ico" sizes="any">
        <link rel="icon" href="/apple-touch-icon.png" type="image/png">
        <link rel="apple-touch-icon" href="/apple-touch-icon.png">

        @fonts

        @viteReactRefresh
        @vite(['resources/css/app.css', 'resources/js/app.tsx', "resources/js/pages/{$page['component']}.tsx"])
        <x-inertia::head>
            <title>{{ config('app.name', 'CardsmithOS') }}</title>
        </x-inertia::head>
    </head>
    <body class="font-sans antialiased">
        <x-inertia::app />
    </body>
</html>
