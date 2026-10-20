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

        <title>{{ $seo->title }}</title>
        <meta data-inertia="description" name="description" content="{{ $seo->description }}">
        @if ($seo->keywords)
            <meta data-inertia="keywords" name="keywords" content="{{ $seo->keywords }}">
        @endif
        <meta data-inertia="robots" name="robots" content="{{ $seo->robots }}">
        <link data-inertia="canonical" rel="canonical" href="{{ $seo->canonical }}">

        <meta data-inertia="og:type" property="og:type" content="{{ $seo->ogType }}">
        <meta data-inertia="og:site_name" property="og:site_name" content="{{ $seo->siteName }}">
        <meta data-inertia="og:url" property="og:url" content="{{ $seo->canonical }}">
        <meta data-inertia="og:title" property="og:title" content="{{ $seo->title }}">
        <meta data-inertia="og:description" property="og:description" content="{{ $seo->description }}">
        <meta data-inertia="og:image" property="og:image" content="{{ $seo->image }}">
        <meta data-inertia="og:image:type" property="og:image:type" content="{{ $seo->imageType }}">
        <meta data-inertia="og:image:width" property="og:image:width" content="{{ $seo->imageWidth }}">
        <meta data-inertia="og:image:height" property="og:image:height" content="{{ $seo->imageHeight }}">
        <meta data-inertia="og:image:alt" property="og:image:alt" content="{{ $seo->imageAlt }}">

        <meta data-inertia="twitter:card" name="twitter:card" content="summary_large_image">
        <meta data-inertia="twitter:title" name="twitter:title" content="{{ $seo->title }}">
        <meta data-inertia="twitter:description" name="twitter:description" content="{{ $seo->description }}">
        <meta data-inertia="twitter:image" name="twitter:image" content="{{ $seo->image }}">

        @if ($seo->jsonLd)
            <script data-inertia="json-ld" type="application/ld+json">{!! $seo->jsonLd !!}</script>
        @endif
        <link rel="icon" href="/favicon.ico" sizes="any">
        <link rel="icon" href="/apple-touch-icon.png" type="image/png">
        <link rel="apple-touch-icon" href="/apple-touch-icon.png">

        @fonts

        @viteReactRefresh
        @vite(['resources/css/app.css', 'resources/js/app.tsx', "resources/js/pages/{$page['component']}.tsx"])
        <x-inertia::head />
    </head>
    <body class="font-sans antialiased">
        <x-inertia::app />
    </body>
</html>
