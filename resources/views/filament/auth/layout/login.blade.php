@php
    $livewire ??= null;
    $productBrand ??= false;
@endphp

<x-filament-panels::layout.base :livewire="$livewire">
    <script>
        document.documentElement.classList.remove('dark');
    </script>

    <div class="sky-login" data-sky-login>
        <aside class="sky-login-sky">
            <div class="sky-login-sky-fill" aria-hidden="true"></div>
            <img
                src="{{ asset('images/lts/lapangan-1.jpeg') }}"
                alt=""
                class="sky-login-sky-photo"
                aria-hidden="true"
            >
            <div class="sky-login-photo-shade" aria-hidden="true"></div>
            <div class="sky-login-cloud-layer" aria-hidden="true">
                <div
                    class="sky-login-cloud-strip"
                    style="background-image: url('{{ asset('images/landing/clouds-photo.jpg') }}')"
                ></div>
            </div>
            <div class="sky-login-sky-veil-left" aria-hidden="true"></div>
            @if ($productBrand)
                <div class="sky-login-copy">
                    <p class="sky-login-copy-badge">Liga TopSkor Indonesia</p>
                    <h2 class="sky-login-copy-title">Ekosistem Digital Sepak Bola Terlengkap.</h2>
                    <p class="sky-login-copy-text">Satu panel terpadu untuk pengelolaan akademi, jadwal latihan, dan pembinaan talenta muda Indonesia.</p>
                </div>
            @endif
        </aside>

        <div class="sky-login-form">
            <div class="sky-login-form-inner">
                @if ($productBrand)
                    <a href="{{ route('home') }}" class="sky-login-brand">
                        <x-marketing.brand-marks />
                    </a>
                @endif

                <main id="fi-main-content" class="sky-login-main" tabindex="-1">
                    {{ $slot }}
                </main>

                @if ($productBrand)
                    <p class="sky-login-footnote">Akun dibuat admin · Tanpa daftar mandiri</p>
                @endif
            </div>
        </div>
    </div>
</x-filament-panels::layout.base>
