<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" class="bg-paper" data-landing>
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <meta name="theme-color" content="#1A2744">
        <meta
            name="description"
            content="Bina Banua membantu pengelola Sekolah Sepak Bola merapikan operasional harian dan memberi orang tua akses ke perkembangan anak."
        >

        <title>Bina Banua — Operasional SSB dalam satu sistem</title>

        <link rel="preconnect" href="https://fonts.googleapis.com">
        <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
        <link
            href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:ital,wght@0,400;0,500;0,600;0,700;0,800;1,500&amp;display=swap"
            rel="stylesheet"
        >

        <link rel="prefetch" href="{{ url('/app/login') }}" as="document">
        <link rel="prefetch" href="{{ asset('images/lts/lapangan-1.jpeg') }}" as="image">
        <link rel="prefetch" href="{{ asset('images/landing/clouds-photo.jpg') }}" as="image">

        <script>
            if (!window.matchMedia('(prefers-reduced-motion: reduce)').matches) {
                document.documentElement.classList.add('js-landing')
            }
        </script>

        @vite(['resources/css/app.css', 'resources/js/app.js', 'resources/js/landing.js'])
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
