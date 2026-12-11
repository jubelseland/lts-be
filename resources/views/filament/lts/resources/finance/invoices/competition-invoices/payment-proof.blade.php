@if ($payment)
    <div class="space-y-4">
        <dl class="grid gap-3 sm:grid-cols-2">
            <div>
                <dt class="text-sm text-gray-500 dark:text-gray-400">Nominal yang diajukan</dt>
                <dd class="font-semibold text-gray-950 dark:text-white">{{ \App\Support\RupiahFormatter::format((int) $payment->amount) }}</dd>
            </div>
            @include('filament.lts.partials.competition-payment-fee-rows', ['payment' => $payment])
            <div>
                <dt class="text-sm text-gray-500 dark:text-gray-400">Tanggal transfer</dt>
                <dd class="font-medium text-gray-950 dark:text-white">{{ $payment->paid_at->timezone(\App\Support\TenantTimezone::DEFAULT)->format('d M Y H:i') }} WIB</dd>
            </div>
            <div>
                <dt class="text-sm text-gray-500 dark:text-gray-400">Nama file</dt>
                <dd class="font-medium text-gray-950 dark:text-white">{{ $payment->proof_original_name ?: 'Foto bukti pembayaran' }}</dd>
            </div>
            @if (filled($payment->reference))
                <div>
                    <dt class="text-sm text-gray-500 dark:text-gray-400">Referensi transfer</dt>
                    <dd class="font-medium text-gray-950 dark:text-white">{{ $payment->reference }}</dd>
                </div>
            @endif
        </dl>

        @if ($previewUrl)
            <img
                src="{{ $previewUrl }}"
                alt="Pratinjau {{ $payment->proof_original_name ?: 'bukti pembayaran' }}"
                class="mx-auto max-h-[60vh] w-auto max-w-full rounded-lg border border-gray-200 object-contain dark:border-gray-700"
            >
        @else
            <p class="rounded-lg bg-gray-50 p-3 text-sm text-gray-600 dark:bg-gray-800 dark:text-gray-300">
                Pratinjau tidak tersedia. Buka lampiran melalui tautan unduh.
            </p>
        @endif

        @if (filled($payment->notes))
            <div>
                <p class="text-sm text-gray-500 dark:text-gray-400">Catatan SSB</p>
                <p class="mt-1 whitespace-pre-line text-sm text-gray-950 dark:text-white">{{ $payment->notes }}</p>
            </div>
        @endif

        <a
            href="{{ route('lts.competition-payment-proofs.download', ['payment' => $payment]) }}"
            target="_blank"
            rel="noopener"
            class="inline-flex items-center gap-2 text-sm font-semibold text-primary-600 underline underline-offset-4 dark:text-primary-400"
        >
            Unduh lampiran
        </a>
    </div>
@else
    <p class="text-sm text-gray-600 dark:text-gray-300">Tidak ada bukti pembayaran yang menunggu verifikasi.</p>
@endif
