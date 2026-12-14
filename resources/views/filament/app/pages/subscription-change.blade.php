@php
    use App\Support\RupiahFormatter;
@endphp

<div class="space-y-4 text-left">
    <div class="grid items-stretch gap-2 sm:grid-cols-[1fr_auto_1fr]">
        <div class="rounded-xl p-4 ring-1 ring-gray-200">
            <p class="text-xs font-bold uppercase tracking-wider text-gray-500">{{ $from['label'] }}</p>
            <p class="mt-1 text-base font-extrabold text-gray-900">{{ $from['name'] }}</p>
            <p class="text-sm text-gray-600">Siklus {{ $from['months'] }} bulan</p>
            @if ($from['price'] > 0)
                <p class="mt-1 text-sm font-bold tabular-nums text-gray-900">{{ RupiahFormatter::format($from['price']) }}</p>
            @endif
        </div>

        <div class="flex items-center justify-center text-gray-400" aria-hidden="true">
            <x-filament::icon icon="heroicon-m-arrow-right" class="size-5 rotate-90 sm:rotate-0" />
        </div>

        <div class="rounded-xl bg-[#E8EEFF] p-4 ring-2 ring-[#293B91]">
            <p class="text-xs font-bold uppercase tracking-wider text-[#293B91]">Tagihan berikutnya</p>
            <p class="mt-1 text-base font-extrabold text-[#1E2A68]">{{ $to['name'] }}</p>
            <p class="text-sm text-gray-700">Siklus {{ $to['months'] }} bulan</p>
            <p class="mt-1 text-sm font-bold tabular-nums text-[#1E2A68]">{{ RupiahFormatter::format($to['price']) }}</p>
        </div>
    </div>

    <dl class="divide-y divide-gray-100 rounded-xl text-sm ring-1 ring-gray-200">
        <div class="flex justify-between gap-4 px-4 py-2.5">
            <dt class="text-gray-600">Dibayar sekarang</dt>
            <dd class="font-bold text-emerald-700">Rp0</dd>
        </div>
        <div class="flex justify-between gap-4 px-4 py-2.5">
            <dt class="text-gray-600">
                Total tagihan berikutnya
                @if ($fee > 0)
                    <span class="block text-xs text-gray-500">termasuk biaya QRIS {{ RupiahFormatter::format($fee) }}</span>
                @endif
            </dt>
            <dd class="font-bold tabular-nums text-gray-900">{{ RupiahFormatter::format($total) }}</dd>
        </div>
        <div class="flex justify-between gap-4 px-4 py-2.5">
            <dt class="text-gray-600">Masa aktif baru mulai</dt>
            <dd class="text-right font-bold text-gray-900">{{ $startsOn?->locale('id')->translatedFormat('j F Y') ?? 'Saat pembayaran disetujui' }}</dd>
        </div>
    </dl>

    @if ($lost !== [])
        <div class="rounded-xl bg-amber-50 p-4 ring-1 ring-amber-600/20">
            <p class="text-sm font-bold text-amber-900">{{ count($lost) }} fitur tidak ada di paket {{ $to['name'] }}</p>
            <ul class="mt-2 flex flex-wrap gap-2">
                @foreach ($lost as $feature)
                    <li class="inline-flex items-center gap-1.5 rounded-full bg-white px-3 py-1 text-xs font-semibold text-gray-800 ring-1 ring-amber-600/20">
                        <x-filament::icon :icon="$feature->getIcon()" class="size-3.5 text-amber-700" />
                        {{ $feature->getLabel() }}
                    </li>
                @endforeach
            </ul>
            <p class="mt-2 text-xs leading-5 text-amber-800">
                {{ $startsOn === null ? 'Terkunci setelah pembayaran tagihan berikutnya disetujui.' : 'Masih bisa dipakai sampai paket baru mulai.' }} Datanya tidak dihapus.
            </p>
        </div>
    @endif
</div>
