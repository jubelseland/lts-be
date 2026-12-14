@php
    use App\Enums\SubscriptionState;

    $isWarning = $state === SubscriptionState::Expiring;
    $subject = $isTrial ? 'Masa trial' : 'Langganan';
    $date = $activeUntil?->locale('id')->translatedFormat('j F Y');

    [$title, $description] = match (true) {
        $state === SubscriptionState::Locked => ['Langganan tidak aktif', 'Layanan SSB dikunci sampai pembayaran disetujui.'],
        $state === SubscriptionState::Grace => ["{$subject} sudah habis", 'Selesaikan pembayaran sebelum layanan dikunci.'],
        $daysLeft === 0 => ["{$subject} berakhir hari ini", 'Selesaikan pembayaran agar layanan tidak terkunci.'],
        default => ["{$subject} berakhir dalam {$daysLeft} hari", "Aktif sampai {$date}. Selesaikan pembayaran sebelum itu agar layanan tidak terkunci."],
    };
@endphp

{{-- Closing is for this page view only, so the banner is back after a reload. --}}
<div
    data-subscription-banner
    role="status"
    x-data="{ open: true }"
    x-show="open"
    x-transition.opacity
    @class([
        'mb-5 flex items-start gap-4 rounded-2xl border bg-gradient-to-r p-4 shadow-sm sm:items-center',
        'border-amber-200 from-amber-50 to-white' => $isWarning,
        'border-red-200 from-red-50 to-white' => ! $isWarning,
    ])
>
    <span @class([
        'flex size-11 shrink-0 items-center justify-center rounded-xl',
        'bg-amber-100 text-amber-700' => $isWarning,
        'bg-red-100 text-red-700' => ! $isWarning,
    ])>
        <x-filament::icon :icon="$state === SubscriptionState::Locked ? 'heroicon-o-lock-closed' : 'heroicon-o-clock'" class="size-6" />
    </span>

    <div class="flex min-w-0 grow flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
        <div>
            <p @class(['text-sm font-extrabold', 'text-amber-950' => $isWarning, 'text-red-950' => ! $isWarning])>{{ $title }}</p>
            <p @class(['mt-0.5 text-sm', 'text-amber-800' => $isWarning, 'text-red-800' => ! $isWarning])>
                {{ $isAdmin ? $description : 'Hubungi admin SSB Anda.' }}
            </p>
        </div>

        @if ($isAdmin)
            <a href="{{ route('filament.ssb.pages.paket') }}" @class([
                'inline-flex min-h-10 shrink-0 items-center gap-1.5 self-start rounded-xl px-4 text-sm font-bold text-white shadow-sm transition focus-visible:outline-2 focus-visible:outline-offset-2 sm:self-auto',
                'bg-amber-700 hover:bg-amber-800 focus-visible:outline-amber-700' => $isWarning,
                'bg-red-700 hover:bg-red-800 focus-visible:outline-red-700' => ! $isWarning,
            ])>
                Buka menu Paket
                <x-filament::icon icon="heroicon-m-arrow-right" class="size-4" />
            </a>
        @endif
    </div>

    <button
        type="button"
        x-on:click="open = false"
        aria-label="Tutup pemberitahuan"
        class="flex size-9 shrink-0 cursor-pointer items-center justify-center rounded-lg text-gray-500 transition hover:bg-black/5 hover:text-gray-900 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-gray-500"
    >
        <x-filament::icon icon="heroicon-m-x-mark" class="size-5" />
    </button>
</div>
