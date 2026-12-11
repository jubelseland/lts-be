@php
    $previewUrl = null;

    if ($payment instanceof \App\Models\CompetitionPayment && filled($payment->proof_path)) {
        try {
            if (\Illuminate\Support\Facades\Storage::disk('s3')->exists($payment->proof_path)) {
                $previewUrl = \App\Support\ImageStorage::temporaryUrl($payment->proof_path);
            } elseif (\Illuminate\Support\Facades\Storage::disk('lts-private')->exists($payment->proof_path)) {
                $previewUrl = route('lts.competition-payment-proofs.download', ['payment' => $payment, 'inline' => 1]);
            }
        } catch (\Throwable) {
            $previewUrl = route('lts.competition-payment-proofs.download', ['payment' => $payment, 'inline' => 1]);
        }
    }
@endphp

@if ($payment)
    <div class="space-y-4">
        <dl class="grid gap-3 sm:grid-cols-2">
            <div>
                <dt class="text-sm text-gray-500 dark:text-gray-400">Nominal pembayaran</dt>
                <dd class="font-semibold text-gray-950 dark:text-white">{{ \App\Support\RupiahFormatter::format((int) $payment->amount) }}</dd>
            </div>
            @include('filament.lts.partials.competition-payment-fee-rows', ['payment' => $payment])
            <div>
                <dt class="text-sm text-gray-500 dark:text-gray-400">Metode &amp; status</dt>
                <dd class="font-medium text-gray-950 dark:text-white">{{ $payment->method->getLabel() }} · {{ $payment->status->getLabel() }}</dd>
            </div>
            <div>
                <dt class="text-sm text-gray-500 dark:text-gray-400">Tanggal bayar</dt>
                <dd class="font-medium text-gray-950 dark:text-white">{{ $payment->paid_at->timezone(\App\Support\TenantTimezone::DEFAULT)->format('d M Y H:i') }} WIB</dd>
            </div>
            <div>
                <dt class="text-sm text-gray-500 dark:text-gray-400">Referensi</dt>
                <dd class="font-medium text-gray-950 dark:text-white">{{ $payment->reference ?: '—' }}</dd>
            </div>
        </dl>

        @if ($previewUrl)
            <div class="rounded-xl border border-gray-200 bg-gray-50 p-3 dark:border-gray-700 dark:bg-gray-800/40">
                <img
                    src="{{ $previewUrl }}"
                    alt="Pratinjau {{ $payment->proof_original_name ?: 'bukti pembayaran' }}"
                    class="mx-auto max-h-[60vh] w-auto max-w-full rounded-lg object-contain"
                >
            </div>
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

        @if ($payment->status === \App\Enums\CompetitionPaymentStatus::Rejected && filled($payment->rejection_reason))
            <div class="rounded-lg border border-danger-200 bg-danger-50 p-3 text-sm text-danger-800 dark:border-danger-900 dark:bg-danger-950/30 dark:text-danger-200">
                Alasan penolakan: {{ $payment->rejection_reason }}
            </div>
        @endif

        <a
            href="{{ route('lts.competition-payment-proofs.download', ['payment' => $payment]) }}"
            target="_blank"
            rel="noopener"
            class="inline-flex items-center gap-2 text-sm font-semibold text-primary-600 underline underline-offset-4 dark:text-primary-400"
        >
            Unduh lampiran ({{ $payment->proof_original_name ?: 'bukti pembayaran' }})
        </a>
    </div>
@else
    <p class="text-sm text-gray-600 dark:text-gray-300">Belum ada bukti pembayaran untuk pendaftaran ini.</p>
@endif
