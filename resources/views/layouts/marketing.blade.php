<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" class="bg-paper" data-landing>
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <meta name="theme-color" content="#293B91">
        <meta name="robots" content="@yield('meta_robots', 'index,follow')">
        <meta name="description" content="@yield('meta_description', 'Liga TopSkor — Ekosistem digital sepak bola usia dini dan pembinaan SSB.')">
        <title>@yield('meta_title', 'Liga TopSkor — Ekosistem Sepak Bola Usia Dini & SSB Terpadu')</title>
        <link rel="canonical" href="@yield('canonical_url', url()->current())">
        <meta property="og:type" content="@yield('og_type', 'website')">
        <meta property="og:site_name" content="Liga TopSkor">
        <meta property="og:title" content="@yield('meta_title', 'Liga TopSkor — Ekosistem Sepak Bola Usia Dini & SSB Terpadu')">
        <meta property="og:description" content="@yield('meta_description', 'Liga TopSkor — Ekosistem digital sepak bola usia dini dan pembinaan SSB.')">
        <meta property="og:url" content="@yield('canonical_url', url()->current())">
        <meta property="og:locale" content="id_ID">
        <meta property="og:image" content="@hasSection('meta_image')@yield('meta_image')@else{{ asset('images/landing/logo-lts.png') }}@endif">
        <meta name="twitter:card" content="@hasSection('meta_image')summary_large_image@else summary @endif">
        <meta name="twitter:title" content="@yield('meta_title', 'Liga TopSkor — Ekosistem Sepak Bola Usia Dini & SSB Terpadu')">
        <meta name="twitter:description" content="@yield('meta_description', 'Liga TopSkor — Ekosistem digital sepak bola usia dini dan pembinaan SSB.')">

        {{-- Liga TopSkor Favicon & App Icons --}}
        <link rel="icon" type="image/x-icon" href="{{ asset('favicon.ico') }}?v=2">
        <link rel="icon" type="image/png" sizes="32x32" href="{{ asset('favicon-32x32.png') }}?v=2">
        <link rel="icon" type="image/png" sizes="16x16" href="{{ asset('favicon-16x16.png') }}?v=2">
        <link rel="apple-touch-icon" sizes="180x180" href="{{ asset('apple-touch-icon.png') }}?v=2">

        <link rel="preconnect" href="https://fonts.googleapis.com">
        <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
        <link
            href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:ital,wght@0,400;0,500;0,600;0,700;0,800;1,500&amp;display=swap"
            rel="stylesheet"
        >
        @yield('page_fonts')

        @yield('page_preloads')

        @unless (View::hasSection('minimal_marketing_assets'))
            <script>
                if (!window.matchMedia('(prefers-reduced-motion: reduce)').matches) {
                    document.documentElement.classList.add('js-landing')
                }
            </script>
        @endunless

        @vite(['resources/css/marketing.css', 'resources/js/app.js'])
        @unless (View::hasSection('minimal_marketing_assets'))
            @vite('resources/js/landing.js')
        @endunless
    </head>
    <body class="min-h-screen bg-paper font-marketing text-ink antialiased selection:bg-pitch selection:text-white">
        <a
            href="#main-content"
            class="fixed top-3 left-3 z-[100] -translate-y-20 rounded-full bg-pitch px-5 py-3 font-semibold text-white transition-transform focus:translate-y-0 focus:outline-none"
        >
            Lewati ke konten
        </a>

        @yield('content')
    </body>
</html>
