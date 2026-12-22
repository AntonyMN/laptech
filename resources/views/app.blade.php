@php
    $seo = $seo ?? \App\Support\SeoBuilder::forRequest(request());
@endphp
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">

        <!-- Theme bootstrap: apply saved dark/light preference before paint (no flash) -->
        <script>
            (function () {
                try {
                    if (localStorage.getItem('laptech-theme') === 'dark') {
                        document.documentElement.classList.add('dark');
                    }
                } catch (e) {}
            })();
        </script>

        <title inertia>{{ $seo['title'] }}</title>

        <!-- Dynamic Server-Side SEO Meta (overridden cleanly via head-key on Inertia navigation) -->
        <meta inertia="description" name="description" content="{{ $seo['description'] }}">
        @if (!empty($seo['keywords']))
        <meta inertia="keywords" name="keywords" content="{{ $seo['keywords'] }}">
        @endif
        <meta name="author" content="Laptech Solutions">
        <meta inertia="robots" name="robots" content="{{ $seo['robots'] ?? 'index, follow' }}">
        @if (auth()->check())
        <meta name="reverb-enabled" content="1">
        @endif
        <meta name="theme-color" content="#1A1A1A">
        <link inertia="canonical" rel="canonical" href="{{ $seo['canonical'] }}">

        <!-- Open Graph -->
        <meta property="og:site_name" content="Laptech Solutions">
        <meta property="og:locale" content="{{ str_replace('_', '-', app()->getLocale()) }}">
        <meta inertia="og:type" property="og:type" content="{{ $seo['ogType'] ?? 'website' }}">
        <meta inertia="og:title" property="og:title" content="{{ $seo['title'] }}">
        <meta inertia="og:description" property="og:description" content="{{ $seo['description'] }}">
        <meta inertia="og:url" property="og:url" content="{{ $seo['canonical'] }}">
        <meta inertia="og:image" property="og:image" content="{{ $seo['image'] }}">
        <meta inertia="og:image:alt" property="og:image:alt" content="{{ $seo['title'] }}">

        <!-- Twitter Card -->
        <meta inertia="twitter:card" name="twitter:card" content="summary_large_image">
        <meta inertia="twitter:title" name="twitter:title" content="{{ $seo['title'] }}">
        <meta inertia="twitter:description" name="twitter:description" content="{{ $seo['description'] }}">
        <meta inertia="twitter:image" name="twitter:image" content="{{ $seo['image'] }}">

        <!-- Favicon -->
        <link rel="icon" type="image/png" href="/favicon.png">
        <link rel="apple-touch-icon" href="{{ asset('favicon.png') }}">

        <!-- Fonts -->
        <link rel="preconnect" href="https://fonts.googleapis.com">
        <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
        <link href="https://fonts.googleapis.com/css2?family=Montserrat:wght@400;600;700;800&family=Open+Sans:wght@400;600&display=swap" rel="stylesheet">

        <!-- JSON-LD Structured Data -->
        @foreach ($seo['schemas'] ?? [] as $schema)
        <script type="application/ld+json">{!! json_encode($schema, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) !!}</script>
        @endforeach

        <!-- Scripts -->
        @if (auth()->user()?->is_admin)
            @routes
        @else
            @routes('public')
        @endif
        @vite(['resources/js/app.js', "resources/js/Pages/{$page['component']}.vue"])
        @inertiaHead
    </head>
    <body class="font-sans antialiased">
        @inertia
    </body>
</html>
