@php
    $breakdown = $breakdown ?? null;
    $formattedAmount = ($amount ?? 0) > 0 ? 'Rp ' . number_format((int) $amount, 0, ',', '.') : null;
    $formattedTotal = $breakdown ? \App\Support\RupiahFormatter::format($breakdown->grossAmount) : null;
@endphp

<div class="rounded-xl border border-primary-200 bg-primary-50/40 p-4 dark:border-primary-800 dark:bg-primary-950/30">
    <div class="flex flex-wrap items-start justify-between gap-2">
        <div>
            <p class="text-sm font-semibold text-gray-950 dark:text-white">Pembayaran QRIS</p>
            @if ($qris && filled($qris->merchant_name))
                <p class="mt-0.5 text-xs text-gray-600 dark:text-gray-300">
                    {{ $qris->merchant_name }}
                </p>
            @endif
        </div>

        @if ($formattedAmount)
            <span class="rounded-lg bg-primary-600 px-2.5 py-1 text-xs font-semibold text-white">
                Tagihan: {{ $formattedAmount }}
            </span>
        @endif
    </div>

    @if ($breakdown && $breakdown->payerFeeAmount > 0)
        <dl class="mt-3 space-y-1 rounded-lg bg-white/80 p-3 text-sm dark:bg-gray-900/60" data-testid="competition-payment-breakdown">
            <div class="flex justify-between gap-4">
                <dt class="text-gray-600 dark:text-gray-300">Biaya pendaftaran</dt>
                <dd class="text-gray-950 dark:text-white">{{ $formattedAmount }}</dd>
            </div>
            <div class="flex justify-between gap-4">
                <dt class="text-gray-600 dark:text-gray-300">Biaya layanan pembayaran QRIS</dt>
                <dd class="text-gray-950 dark:text-white">{{ \App\Support\RupiahFormatter::format($breakdown->payerFeeAmount) }}</dd>
            </div>
            <div class="flex justify-between gap-4 border-t border-gray-200 pt-1 font-semibold dark:border-gray-700">
                <dt class="text-gray-950 dark:text-white">Total yang harus dibayar</dt>
                <dd class="text-gray-950 dark:text-white">{{ $formattedTotal }}</dd>
            </div>
        </dl>
        <p class="mt-2 text-xs text-gray-600 dark:text-gray-300">
            Bayar tepat sebesar total di atas. Admin LTS mencocokkannya dengan bukti yang Anda unggah.
        </p>
    @endif

    @if ($qris && filled($photoUrl))
        <div class="mt-4 flex flex-col items-center gap-3">
            <div class="rounded-xl border border-gray-200 bg-white p-3 shadow-xs dark:border-gray-700">
                <img
                    src="{{ $photoUrl }}"
                    alt="{{ $qris->name }}"
                    class="max-h-72 w-auto max-w-full rounded-lg object-contain"
                >
            </div>
            <p class="text-center text-xs text-gray-600 dark:text-gray-300">
                {{ $qris->instructions ?: 'Pindai QRIS di atas menggunakan aplikasi e-wallet atau mobile banking Anda, lalu unggah bukti pembayaran di bawah.' }}
            </p>
        </div>
    @else
        <p class="mt-3 rounded-lg border border-dashed border-gray-300 bg-white/80 p-3 text-xs text-gray-600 dark:border-gray-700 dark:bg-gray-900/60 dark:text-gray-300">
            QRIS belum dikonfigurasi oleh admin LTS. Silakan unggah foto/screenshot bukti pembayaran apabila Anda sudah melakukan pembayaran.
        </p>
    @endif
</div>
