<div class="space-y-6">
    <section aria-labelledby="competition-entry-information-heading" class="rounded-xl border border-gray-200 bg-white p-4 dark:border-gray-700 dark:bg-gray-900">
        <h2 id="competition-entry-information-heading" class="mb-4 text-base font-semibold text-gray-950 dark:text-white">Informasi pendaftaran</h2>

        <dl class="grid gap-x-6 gap-y-4 sm:grid-cols-2">
            <div>
                <dt class="text-sm text-gray-500 dark:text-gray-400">Kompetisi</dt>
                <dd class="mt-1 text-sm font-medium text-gray-950 dark:text-white">{{ $entry->category->competition->name }}</dd>
            </div>
            <div>
                <dt class="text-sm text-gray-500 dark:text-gray-400">Kelompok usia</dt>
                <dd class="mt-1 text-sm font-medium text-gray-950 dark:text-white">{{ $entry->category->name }}</dd>
            </div>
            <div>
                <dt class="text-sm text-gray-500 dark:text-gray-400">Tim turnamen SSB</dt>
                <dd class="mt-1 text-sm font-medium text-gray-950 dark:text-white">{{ $entry->participantLabel() }}</dd>
            </div>
            <div>
                <dt class="text-sm text-gray-500 dark:text-gray-400">Status</dt>
                <dd class="mt-1 text-sm font-medium text-gray-950 dark:text-white">{{ $entry->status->getLabel() }}</dd>
            </div>
            <div>
                <dt class="text-sm text-gray-500 dark:text-gray-400">Diajukan</dt>
                <dd class="mt-1 text-sm font-medium text-gray-950 dark:text-white">{{ $entry->submitted_at?->format('d M Y H:i') ?? '—' }}</dd>
            </div>
            <div>
                <dt class="text-sm text-gray-500 dark:text-gray-400">Mulai ditinjau</dt>
                <dd class="mt-1 text-sm font-medium text-gray-950 dark:text-white">{{ $entry->review_started_at?->format('d M Y H:i') ?? '—' }}</dd>
            </div>
            @if (filled($entry->admin_notes))
                <div class="sm:col-span-2">
                    <dt class="text-sm text-gray-500 dark:text-gray-400">Catatan admin</dt>
                    <dd class="mt-1 whitespace-pre-line text-sm text-gray-950 dark:text-white">{{ $entry->admin_notes }}</dd>
                </div>
            @endif
            @if ($entry->status === \App\Enums\CompetitionEntryStatus::Rejected)
                <div class="sm:col-span-2">
                    <dt class="text-sm text-gray-500 dark:text-gray-400">Alasan penolakan</dt>
                    <dd class="mt-1 whitespace-pre-line text-sm text-gray-950 dark:text-white">{{ $entry->rejection_reason ?: '—' }}</dd>
                </div>
            @endif
            @if ($entry->status === \App\Enums\CompetitionEntryStatus::Withdrawn)
                <div class="sm:col-span-2">
                    <dt class="text-sm text-gray-500 dark:text-gray-400">Alasan penarikan</dt>
                    <dd class="mt-1 whitespace-pre-line text-sm text-gray-950 dark:text-white">{{ $entry->withdrawal_reason ?: '—' }}</dd>
                </div>
            @endif
        </dl>
    </section>

    @if (($entry->category->registration_fee ?? 0) > 0)
        @php
            $invoice = $entry->invoice;
            $verifiedPaymentTotal = $invoice?->payments
                ->where('status', \App\Enums\CompetitionPaymentStatus::Verified)
                ->whereNull('voided_at')
                ->sum('amount') ?? 0;
            $outstandingAmount = $invoice ? max((int) $invoice->amount - (int) $verifiedPaymentTotal, 0) : null;
            $pendingPaymentProof = $invoice?->payments
                ->first(fn (\App\Models\CompetitionPayment $payment): bool => $payment->status === \App\Enums\CompetitionPaymentStatus::PendingVerification);
            $latestRejectedProof = $invoice?->payments
                ->where('status', \App\Enums\CompetitionPaymentStatus::Rejected)
                ->sortByDesc('created_at')
                ->first();
        @endphp

        <section aria-labelledby="competition-entry-invoice-heading" class="rounded-xl border border-gray-200 bg-white p-4 dark:border-gray-700 dark:bg-gray-900">
            <h2 id="competition-entry-invoice-heading" class="mb-4 text-base font-semibold text-gray-950 dark:text-white">Tagihan dan pembayaran</h2>

            @if ($invoice)
                <dl class="grid gap-x-6 gap-y-4 sm:grid-cols-2">
                    <div>
                        <dt class="text-sm text-gray-500 dark:text-gray-400">Nomor tagihan</dt>
                        <dd class="mt-1 text-sm font-medium text-gray-950 dark:text-white">{{ $invoice->invoice_number }}</dd>
                    </div>
                    <div>
                        <dt class="text-sm text-gray-500 dark:text-gray-400">Total tagihan</dt>
                        <dd class="mt-1 text-sm font-medium text-gray-950 dark:text-white">Rp {{ number_format((int) $invoice->amount, 0, ',', '.') }}</dd>
                    </div>
                    <div>
                        <dt class="text-sm text-gray-500 dark:text-gray-400">Pembayaran terverifikasi</dt>
                        <dd class="mt-1 text-sm font-medium text-gray-950 dark:text-white">Rp {{ number_format((int) $verifiedPaymentTotal, 0, ',', '.') }}</dd>
                    </div>
                    <div>
                        <dt class="text-sm text-gray-500 dark:text-gray-400">Sisa tagihan</dt>
                        <dd class="mt-1 text-sm font-medium text-gray-950 dark:text-white">Rp {{ number_format((int) $outstandingAmount, 0, ',', '.') }}</dd>
                    </div>
                </dl>

                @if ($pendingPaymentProof)
                    <div class="mt-5 rounded-lg border border-amber-200 bg-amber-50 p-4 dark:border-amber-800 dark:bg-amber-950/30">
                        <p class="text-sm font-semibold text-amber-950 dark:text-amber-100">Bukti transfer menunggu verifikasi</p>
                        <dl class="mt-3 grid gap-x-6 gap-y-3 sm:grid-cols-2">
                            <div>
                                <dt class="text-sm text-amber-800 dark:text-amber-200">Tanggal transfer</dt>
                                <dd class="mt-1 text-sm text-amber-950 dark:text-amber-100">{{ $pendingPaymentProof->paid_at->format('d M Y H:i') }}</dd>
                            </div>
                            <div>
                                <dt class="text-sm text-amber-800 dark:text-amber-200">Referensi transfer</dt>
                                <dd class="mt-1 text-sm text-amber-950 dark:text-amber-100">{{ $pendingPaymentProof->reference ?: '—' }}</dd>
                            </div>
                            @if (filled($pendingPaymentProof->notes))
                                <div class="sm:col-span-2">
                                    <dt class="text-sm text-amber-800 dark:text-amber-200">Catatan SSB</dt>
                                    <dd class="mt-1 whitespace-pre-line text-sm text-amber-950 dark:text-amber-100">{{ $pendingPaymentProof->notes }}</dd>
                                </div>
                            @endif
                        </dl>
                        <a href="{{ route('lts.competition-payment-proofs.download', ['payment' => $pendingPaymentProof]) }}" class="mt-4 inline-flex text-sm font-semibold text-primary-700 underline underline-offset-4 dark:text-primary-300">
                            Unduh bukti transfer: {{ $pendingPaymentProof->proof_original_name ?: 'bukti pembayaran' }}
                        </a>
                    </div>
                @elseif ($latestRejectedProof)
                    <p class="mt-4 text-sm text-danger-600 dark:text-danger-400">
                        Bukti pembayaran terakhir ditolak: {{ $latestRejectedProof->rejection_reason ?: 'Alasan tidak dicatat.' }}
                    </p>
                @elseif ($invoice->cancelled_at)
                    <p class="mt-4 text-sm text-danger-600 dark:text-danger-400">Tagihan dibatalkan: {{ $invoice->cancellation_reason ?: '—' }}</p>
                @endif
            @else
                <p class="text-sm text-gray-600 dark:text-gray-300">Tagihan kategori belum dibuat.</p>
            @endif
        </section>
    @endif

    <livewire:lts.competition-entry-review-roster
        :entry-id="$entry->getKey()"
        :key="'competition-entry-review-roster-' . $entry->getKey()"
    />
</div>
