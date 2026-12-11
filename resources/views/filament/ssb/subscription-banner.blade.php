@php
    $message = match (true) {
        $state === \App\Enums\SubscriptionState::Locked => 'Langganan tidak aktif. Layanan SSB dikunci sampai pembayaran disetujui.',
        $state === \App\Enums\SubscriptionState::Grace => 'Masa aktif langganan sudah habis.',
        $daysLeft === 0 => 'Langganan berakhir hari ini.',
        default => "Langganan berakhir dalam {$daysLeft} hari.",
    };
@endphp

<div
    data-subscription-banner
    role="status"
    @class([
        'flex flex-wrap items-center justify-between gap-3 rounded-xl border px-4 py-3 text-sm',
        'border-amber-300 bg-amber-50 text-amber-900' => $state === \App\Enums\SubscriptionState::Expiring,
        'border-red-300 bg-red-50 text-red-900' => $state !== \App\Enums\SubscriptionState::Expiring,
    ])
>
    <span class="font-medium">{{ $message }}</span>

    @if ($isAdmin)
        <a href="{{ route('filament.ssb.pages.paket') }}" class="font-semibold underline">Buka menu Paket</a>
    @else
        <span>Hubungi admin SSB Anda.</span>
    @endif
</div>
