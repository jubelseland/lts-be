@php
    $hasFee = ($entry->category->registration_fee ?? 0) > 0;
    $statusBadgeClasses = match ($entry->status) {
        \App\Enums\CompetitionEntryStatus::Approved => 'bg-emerald-50 text-emerald-700 ring-emerald-600/20 dark:bg-emerald-500/10 dark:text-emerald-300 dark:ring-emerald-400/30',
        \App\Enums\CompetitionEntryStatus::Rejected => 'bg-rose-50 text-rose-700 ring-rose-600/20 dark:bg-rose-500/10 dark:text-rose-300 dark:ring-rose-400/30',
        \App\Enums\CompetitionEntryStatus::Withdrawn => 'bg-slate-100 text-slate-700 ring-slate-600/20 dark:bg-slate-500/10 dark:text-slate-300 dark:ring-slate-400/30',
        default => 'bg-blue-50 text-blue-700 ring-blue-600/20 dark:bg-blue-500/10 dark:text-blue-300 dark:ring-blue-400/30',
    };
@endphp

<div class="space-y-5">
    <div class="grid gap-4 {{ $hasFee ? 'lg:grid-cols-2' : '' }}">
        <section aria-labelledby="competition-entry-information-heading" class="rounded-xl border border-slate-200 bg-white p-5 shadow-xs dark:border-gray-700 dark:bg-gray-900">
            <div class="mb-4 flex flex-wrap items-center justify-between gap-2 border-b border-slate-100 pb-3 dark:border-gray-800">
                <h2 id="competition-entry-information-heading" class="text-sm font-semibold text-slate-900 dark:text-white">
                    Informasi pendaftaran
                </h2>
                <span class="inline-flex items-center rounded-full px-2.5 py-0.5 text-xs font-semibold ring-1 ring-inset {{ $statusBadgeClasses }}">
                    {{ $entry->status->getLabel() }}
                </span>
            </div>

            <dl class="grid gap-x-6 gap-y-4 sm:grid-cols-2">
                <div>
                    <dt class="text-xs font-medium text-slate-500 dark:text-gray-400">Kompetisi</dt>
                    <dd class="mt-1 text-sm font-semibold text-slate-900 dark:text-white">{{ $entry->category->competition->name }}</dd>
                </div>
                <div>
                    <dt class="text-xs font-medium text-slate-500 dark:text-gray-400">Kelompok usia</dt>
                    <dd class="mt-1 text-sm font-semibold text-slate-900 dark:text-white">{{ $entry->category->name }}</dd>
                </div>
                <div class="sm:col-span-2">
                    <dt class="text-xs font-medium text-slate-500 dark:text-gray-400">Tim turnamen SSB</dt>
                    <dd class="mt-1 text-sm font-semibold text-slate-900 dark:text-white">{{ $entry->participantLabel() }}</dd>
                </div>
                <div>
                    <dt class="text-xs font-medium text-slate-500 dark:text-gray-400">Diajukan</dt>
                    <dd class="mt-1 text-sm font-medium text-slate-800 dark:text-gray-200">{{ $entry->submitted_at?->format('d M Y H:i') ?? '—' }}</dd>
                </div>
                <div>
                    <dt class="text-xs font-medium text-slate-500 dark:text-gray-400">Mulai ditinjau</dt>
                    <dd class="mt-1 text-sm font-medium text-slate-800 dark:text-gray-200">{{ $entry->review_started_at?->format('d M Y H:i') ?? '—' }}</dd>
                </div>
                @if ($entry->reviewed_at)
                    <div>
                        <dt class="text-xs font-medium text-slate-500 dark:text-gray-400">Selesai ditinjau</dt>
                        <dd class="mt-1 text-sm font-medium text-slate-800 dark:text-gray-200">{{ $entry->reviewed_at->format('d M Y H:i') }}</dd>
                    </div>
                @endif
                @if (filled($entry->admin_notes))
                    <div class="sm:col-span-2 rounded-lg bg-slate-50 p-3 dark:bg-gray-800/60">
                        <dt class="text-xs font-medium text-slate-500 dark:text-gray-400">Catatan admin</dt>
                        <dd class="mt-1 whitespace-pre-line text-sm text-slate-800 dark:text-gray-200">{{ $entry->admin_notes }}</dd>
                    </div>
                @endif
                @if ($entry->status === \App\Enums\CompetitionEntryStatus::Rejected)
                    <div class="sm:col-span-2 rounded-lg border border-rose-200 bg-rose-50 p-3 dark:border-rose-900 dark:bg-rose-950/30">
                        <dt class="text-xs font-semibold text-rose-700 dark:text-rose-300">Alasan penolakan</dt>
                        <dd class="mt-1 whitespace-pre-line text-sm text-rose-900 dark:text-rose-100">{{ $entry->rejection_reason ?: '—' }}</dd>
                    </div>
                @endif
                @if ($entry->status === \App\Enums\CompetitionEntryStatus::Withdrawn)
                    <div class="sm:col-span-2 rounded-lg border border-slate-200 bg-slate-50 p-3 dark:border-gray-700 dark:bg-gray-800/60">
                        <dt class="text-xs font-semibold text-slate-600 dark:text-gray-300">Alasan penarikan</dt>
                        <dd class="mt-1 whitespace-pre-line text-sm text-slate-800 dark:text-gray-200">{{ $entry->withdrawal_reason ?: '—' }}</dd>
                    </div>
                @endif
            </dl>
        </section>

        @if ($hasFee)
            @php
                $invoice = $entry->invoice;
                $verifiedPaymentTotal = $invoice?->payments
                    ->where('status', \App\Enums\CompetitionPaymentStatus::Verified)
                    ->whereNull('voided_at')
                    ->sum('amount') ?? 0;
                $outstandingAmount = $invoice ? max((int) $invoice->amount - (int) $verifiedPaymentTotal, 0) : null;
                $pendingPaymentProof = $invoice?->payments
                    ->first(fn (\App\Models\CompetitionPayment $payment): bool => $payment->status === \App\Enums\CompetitionPaymentStatus::PendingVerification);
                $latestProof = $pendingPaymentProof ?? $invoice?->payments
                    ->filter(fn (\App\Models\CompetitionPayment $payment): bool => filled($payment->proof_path))
                    ->sortByDesc('created_at')
                    ->first();
                $latestRejectedProof = $invoice?->payments
                    ->where('status', \App\Enums\CompetitionPaymentStatus::Rejected)
                    ->sortByDesc('created_at')
                    ->first();
                $proofPreviewUrl = null;

                if ($latestProof instanceof \App\Models\CompetitionPayment && filled($latestProof->proof_path)) {
                    try {
                        if (\Illuminate\Support\Facades\Storage::disk('s3')->exists($latestProof->proof_path)) {
                            $proofPreviewUrl = \App\Support\ImageStorage::temporaryUrl($latestProof->proof_path);
                        } elseif (\Illuminate\Support\Facades\Storage::disk('lts-private')->exists($latestProof->proof_path)) {
                            $proofPreviewUrl = route('lts.competition-payment-proofs.download', ['payment' => $latestProof, 'inline' => 1]);
                        }
                    } catch (\Throwable) {
                        $proofPreviewUrl = route('lts.competition-payment-proofs.download', ['payment' => $latestProof, 'inline' => 1]);
                    }
                }
            @endphp

            <section aria-labelledby="competition-entry-invoice-heading" class="rounded-xl border border-slate-200 bg-white p-5 shadow-xs dark:border-gray-700 dark:bg-gray-900">
                <div class="mb-4 flex flex-wrap items-center justify-between gap-2 border-b border-slate-100 pb-3 dark:border-gray-800">
                    <h2 id="competition-entry-invoice-heading" class="text-sm font-semibold text-slate-900 dark:text-white">
                        Tagihan dan pembayaran
                    </h2>
                    @if ($invoice)
                        <code class="rounded-md bg-slate-100 px-2.5 py-0.5 font-mono text-xs font-semibold text-slate-700 dark:bg-gray-800 dark:text-gray-200">
                            {{ $invoice->invoice_number }}
                        </code>
                    @endif
                </div>

                @if ($invoice)
                    <dl class="grid gap-3 sm:grid-cols-3">
                        <div class="rounded-lg bg-slate-50 p-3 dark:bg-gray-800/50">
                            <dt class="text-xs font-medium text-slate-500 dark:text-gray-400">Total tagihan</dt>
                            <dd class="mt-1 text-sm font-semibold tabular-nums text-slate-900 dark:text-white">
                                Rp {{ number_format((int) $invoice->amount, 0, ',', '.') }}
                            </dd>
                        </div>
                        <div class="rounded-lg bg-slate-50 p-3 dark:bg-gray-800/50">
                            <dt class="text-xs font-medium text-slate-500 dark:text-gray-400">Terverifikasi</dt>
                            <dd class="mt-1 text-sm font-semibold tabular-nums text-emerald-700 dark:text-emerald-300">
                                Rp {{ number_format((int) $verifiedPaymentTotal, 0, ',', '.') }}
                            </dd>
                        </div>
                        <div class="rounded-lg bg-slate-50 p-3 dark:bg-gray-800/50">
                            <dt class="text-xs font-medium text-slate-500 dark:text-gray-400">Sisa tagihan</dt>
                            <dd class="mt-1 text-sm font-semibold tabular-nums {{ $outstandingAmount > 0 ? 'text-amber-700 dark:text-amber-300' : 'text-emerald-700 dark:text-emerald-300' }}">
                                Rp {{ number_format((int) $outstandingAmount, 0, ',', '.') }}
                            </dd>
                        </div>
                    </dl>

                    @if ($latestProof)
                        @php
                            $isPendingProof = $latestProof->status === \App\Enums\CompetitionPaymentStatus::PendingVerification;
                        @endphp
                        <div class="mt-4 rounded-xl border p-4 {{ $isPendingProof ? 'border-amber-200 bg-amber-50/70 dark:border-amber-800 dark:bg-amber-950/30' : 'border-slate-200 bg-slate-50/80 dark:border-gray-700 dark:bg-gray-800/40' }}">
                            <div class="flex flex-wrap items-center justify-between gap-2">
                                <p class="text-xs font-semibold {{ $isPendingProof ? 'text-amber-900 dark:text-amber-100' : 'text-slate-900 dark:text-white' }}">
                                    {{ $isPendingProof ? 'Bukti pembayaran menunggu verifikasi' : 'Bukti pembayaran (' . $latestProof->status->getLabel() . ')' }}
                                </p>
                                <a href="{{ route('lts.competition-payment-proofs.download', ['payment' => $latestProof]) }}" target="_blank" rel="noopener" class="text-xs font-semibold text-primary-700 underline underline-offset-4 hover:text-primary-800 dark:text-primary-300">
                                    Unduh: {{ $latestProof->proof_original_name ?: 'bukti pembayaran' }}
                                </a>
                            </div>

                            <dl class="mt-3 grid gap-x-4 gap-y-2.5 sm:grid-cols-3">
                                <div>
                                    <dt class="text-xs text-slate-500 dark:text-gray-400">Metode</dt>
                                    <dd class="mt-0.5 text-xs font-semibold text-slate-900 dark:text-white">{{ $latestProof->method->getLabel() }}</dd>
                                </div>
                                <div>
                                    <dt class="text-xs text-slate-500 dark:text-gray-400">Tanggal bayar</dt>
                                    <dd class="mt-0.5 text-xs font-semibold text-slate-900 dark:text-white">{{ $latestProof->paid_at->format('d M Y H:i') }}</dd>
                                </div>
                                <div>
                                    <dt class="text-xs text-slate-500 dark:text-gray-400">Referensi</dt>
                                    <dd class="mt-0.5 text-xs font-semibold text-slate-900 dark:text-white">{{ $latestProof->reference ?: '—' }}</dd>
                                </div>
                                @if (filled($latestProof->notes))
                                    <div class="sm:col-span-3">
                                        <dt class="text-xs text-slate-500 dark:text-gray-400">Catatan SSB</dt>
                                        <dd class="mt-0.5 whitespace-pre-line text-xs text-slate-800 dark:text-gray-200">{{ $latestProof->notes }}</dd>
                                    </div>
                                @endif
                            </dl>

                            @if ($proofPreviewUrl)
                                <div class="mt-3 overflow-hidden rounded-lg border border-slate-200 bg-white p-2 dark:border-gray-700 dark:bg-gray-900">
                                    <img
                                        src="{{ $proofPreviewUrl }}"
                                        alt="Pratinjau {{ $latestProof->proof_original_name ?: 'bukti pembayaran' }}"
                                        class="mx-auto max-h-52 w-auto max-w-full rounded object-contain"
                                    >
                                </div>
                            @endif
                        </div>
                    @endif

                    @if ($latestRejectedProof && $pendingPaymentProof)
                        <p class="mt-3 rounded-lg bg-rose-50 px-3 py-2 text-xs font-medium text-rose-700 dark:bg-rose-950/30 dark:text-rose-300">
                            Bukti pembayaran sebelumnya ditolak: {{ $latestRejectedProof->rejection_reason ?: 'Alasan tidak dicatat.' }}
                        </p>
                    @elseif ($invoice->cancelled_at)
                        <p class="mt-3 rounded-lg bg-rose-50 px-3 py-2 text-xs font-medium text-rose-700 dark:bg-rose-950/30 dark:text-rose-300">
                            Tagihan dibatalkan: {{ $invoice->cancellation_reason ?: '—' }}
                        </p>
                    @endif
                @else
                    <p class="text-sm text-slate-500 dark:text-gray-400">Tagihan kategori belum dibuat.</p>
                @endif
            </section>
        @endif
    </div>

    <livewire:lts.competition-entry-review-roster
        :entry-id="$entry->getKey()"
        :key="'competition-entry-review-roster-' . $entry->getKey()"
    />
</div>
