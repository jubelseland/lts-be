@php
    use App\Enums\CompetitionEntryStatus;
    use App\Enums\CompetitionPaymentStatus;
    use App\Filament\Lts\Resources\Entries\CompetitionEntries\Tables\CompetitionEntriesTable;
    use App\Models\CompetitionPayment;
    use App\Support\ImageStorage;
    use Illuminate\Support\Facades\Storage;

    $hasFee = ($entry->category->registration_fee ?? 0) > 0;
    $statusVariant = match ($entry->status) {
        CompetitionEntryStatus::Approved => 'ok',
        CompetitionEntryStatus::Rejected, CompetitionEntryStatus::Disqualified => 'bad',
        CompetitionEntryStatus::Withdrawn => 'muted',
        default => 'info',
    };
    $isOpenForReview = in_array($entry->status, [CompetitionEntryStatus::Submitted, CompetitionEntryStatus::UnderReview], true);
    $plan = $isOpenForReview ? CompetitionEntriesTable::approvalPlan($entry) : null;

    $invoice = $hasFee ? $entry->invoice : null;
    $payments = $invoice?->payments ?? collect();
    $verifiedPaymentTotal = (int) $payments->where('status', CompetitionPaymentStatus::Verified)->whereNull('voided_at')->sum('amount');
    $outstandingAmount = $invoice ? max((int) $invoice->amount - $verifiedPaymentTotal, 0) : null;
    $pendingPaymentProof = $payments->first(fn (CompetitionPayment $payment): bool => $payment->status === CompetitionPaymentStatus::PendingVerification);
    $latestProof = $pendingPaymentProof ?? $payments
        ->filter(fn (CompetitionPayment $payment): bool => filled($payment->proof_path))
        ->sortByDesc('created_at')
        ->first();
    $latestRejectedProof = $payments->where('status', CompetitionPaymentStatus::Rejected)->sortByDesc('created_at')->first();
    $proofPreviewUrl = null;

    if ($latestProof instanceof CompetitionPayment && filled($latestProof->proof_path)) {
        try {
            if (Storage::disk('s3')->exists($latestProof->proof_path)) {
                $proofPreviewUrl = ImageStorage::temporaryUrl($latestProof->proof_path);
            } elseif (Storage::disk('lts-private')->exists($latestProof->proof_path)) {
                $proofPreviewUrl = route('lts.competition-payment-proofs.download', ['payment' => $latestProof, 'inline' => 1]);
            }
        } catch (\Throwable) {
            $proofPreviewUrl = route('lts.competition-payment-proofs.download', ['payment' => $latestProof, 'inline' => 1]);
        }
    }
@endphp

@include('filament.lts.resources.entries.competition-entries.review-styles')

<div class="ltsr ltsr-stack">
    <section class="ltsr-hero" aria-label="Ringkasan pendaftaran">
        <div>
            <p class="ltsr-eyebrow">{{ $entry->category->competition->name }} · {{ $entry->category->name }}</p>
            <h2 class="ltsr-hero-title">{{ $entry->participantLabel() }}</h2>
            <p class="ltsr-hero-sub">{{ $entry->tenant?->name }}</p>
        </div>
        <span class="ltsr-badge ltsr-badge--{{ $statusVariant }}">{{ $entry->status->getLabel() }}</span>
    </section>

    @if ($plan)
        <div class="ltsr-banner ltsr-banner--{{ $plan['eligible'] ? 'ok' : 'warn' }}" role="status">
            <svg viewBox="0 0 20 20" fill="currentColor" aria-hidden="true">
                @if ($plan['eligible'])
                    <path fill-rule="evenodd" d="M10 18a8 8 0 100-16 8 8 0 000 16zm3.857-9.809a.75.75 0 00-1.214-.882l-3.483 4.79-1.88-1.88a.75.75 0 10-1.06 1.061l2.5 2.5a.75.75 0 001.137-.089l4-5.5z" clip-rule="evenodd" />
                @else
                    <path fill-rule="evenodd" d="M8.485 2.495c.673-1.167 2.357-1.167 3.03 0l6.28 10.875c.673 1.167-.17 2.625-1.516 2.625H3.72c-1.347 0-2.189-1.458-1.515-2.625L8.485 2.495zM10 5a.75.75 0 01.75.75v3.5a.75.75 0 01-1.5 0v-3.5A.75.75 0 0110 5zm0 9a1 1 0 100-2 1 1 0 000 2z" clip-rule="evenodd" />
                @endif
            </svg>
            <div>
                <strong>{{ $plan['eligible'] ? 'Siap diterima' : 'Belum bisa diterima' }}</strong>
                {{ $plan['note'] }}
            </div>
        </div>
    @endif

    <div @class(['ltsr-cols', 'ltsr-cols--split' => $hasFee])>
        <section class="ltsr-panel" aria-labelledby="competition-entry-information-heading">
            <div class="ltsr-panel-head">
                <h3 id="competition-entry-information-heading" class="ltsr-panel-title">Informasi pendaftaran</h3>
            </div>

            <dl class="ltsr-kv ltsr-kv--stack">
                <div><dt>Diajukan</dt><dd>{{ $entry->submitted_at?->format('d M Y H:i') ?? '—' }}</dd></div>
                <div><dt>Mulai ditinjau</dt><dd>{{ $entry->review_started_at?->format('d M Y H:i') ?? '—' }}</dd></div>
                @if ($entry->reviewed_at)
                    <div><dt>Selesai ditinjau</dt><dd>{{ $entry->reviewed_at->format('d M Y H:i') }}</dd></div>
                @endif
                <div><dt>Jumlah siswa</dt><dd>{{ $entry->rosters()->count() }} siswa</dd></div>
            </dl>

            @if (filled($entry->admin_notes))
                <div class="ltsr-note"><b>Catatan admin</b>{{ $entry->admin_notes }}</div>
            @endif
            @if ($entry->status === CompetitionEntryStatus::Rejected)
                <div class="ltsr-note ltsr-note--bad"><b>Alasan penolakan</b>{{ $entry->rejection_reason ?: '—' }}</div>
            @endif
            @if ($entry->status === CompetitionEntryStatus::Withdrawn)
                <div class="ltsr-note"><b>Alasan penarikan</b>{{ $entry->withdrawal_reason ?: '—' }}</div>
            @endif
            @if ($entry->status === CompetitionEntryStatus::Disqualified)
                <div class="ltsr-note ltsr-note--bad"><b>Alasan diskualifikasi</b>{{ $entry->disqualification_reason ?: '—' }}</div>
            @endif
        </section>

        @if ($hasFee)
            <section class="ltsr-panel" aria-labelledby="competition-entry-invoice-heading">
                <div class="ltsr-panel-head">
                    <h3 id="competition-entry-invoice-heading" class="ltsr-panel-title">Tagihan dan pembayaran</h3>
                    @if ($invoice)
                        <code class="ltsr-code">{{ $invoice->invoice_number }}</code>
                    @endif
                </div>

                @if ($invoice)
                    <dl class="ltsr-tiles">
                        <div class="ltsr-tile"><dt>Total tagihan</dt><dd>Rp {{ number_format((int) $invoice->amount, 0, ',', '.') }}</dd></div>
                        <div class="ltsr-tile ltsr-tile--ok"><dt>Terverifikasi</dt><dd>Rp {{ number_format($verifiedPaymentTotal, 0, ',', '.') }}</dd></div>
                        <div @class(['ltsr-tile', $outstandingAmount > 0 ? 'ltsr-tile--warn' : 'ltsr-tile--ok'])><dt>Sisa tagihan</dt><dd>Rp {{ number_format((int) $outstandingAmount, 0, ',', '.') }}</dd></div>
                    </dl>

                    @if ($latestProof)
                        @php $isPendingProof = $latestProof->status === CompetitionPaymentStatus::PendingVerification; @endphp
                        <div @class(['ltsr-proof', 'ltsr-proof--pending' => $isPendingProof, 'ltsr-proof--noimg' => ! $proofPreviewUrl])>
                            @if ($proofPreviewUrl)
                                <a href="{{ $proofPreviewUrl }}" target="_blank" rel="noopener" class="ltsr-proof-img" title="Buka bukti pembayaran di tab baru">
                                    <img src="{{ $proofPreviewUrl }}" alt="Pratinjau {{ $latestProof->proof_original_name ?: 'bukti pembayaran' }}" loading="lazy">
                                </a>
                            @endif
                            <div>
                                <div class="ltsr-proof-title">
                                    <span class="ltsr-badge ltsr-badge--{{ $isPendingProof ? 'warn' : 'muted' }}">
                                        {{ $isPendingProof ? 'Menunggu verifikasi' : 'Bukti ' . $latestProof->status->getLabel() }}
                                    </span>
                                    <a href="{{ route('lts.competition-payment-proofs.download', ['payment' => $latestProof]) }}" target="_blank" rel="noopener" class="ltsr-link">
                                        Unduh {{ $latestProof->proof_original_name ?: 'bukti pembayaran' }}
                                    </a>
                                </div>
                                <dl class="ltsr-kv">
                                    <div><dt>Metode</dt><dd>{{ $latestProof->method->getLabel() }}</dd></div>
                                    <div><dt>Tanggal bayar</dt><dd>{{ $latestProof->paid_at->timezone(\App\Support\TenantTimezone::DEFAULT)->format('d M Y H:i') }} WIB</dd></div>
                                    <div><dt>Nominal bukti</dt><dd class="ltsr-num">Rp {{ number_format((int) $latestProof->amount, 0, ',', '.') }}</dd></div>
                                    <div><dt>Referensi</dt><dd>{{ $latestProof->reference ?: '—' }}</dd></div>
                                </dl>
                                @if (filled($latestProof->notes))
                                    <div class="ltsr-note"><b>Catatan SSB</b>{{ $latestProof->notes }}</div>
                                @endif
                            </div>
                        </div>
                    @else
                        <div class="ltsr-note" style="margin-top:1rem;">Belum ada bukti pembayaran yang diunggah SSB.</div>
                    @endif

                    @if ($latestRejectedProof && $pendingPaymentProof)
                        <div class="ltsr-note ltsr-note--bad"><b>Bukti sebelumnya ditolak</b>{{ $latestRejectedProof->rejection_reason ?: 'Alasan tidak dicatat.' }}</div>
                    @elseif ($invoice->cancelled_at)
                        <div class="ltsr-note ltsr-note--bad"><b>Tagihan dibatalkan</b>{{ $invoice->cancellation_reason ?: '—' }}</div>
                    @endif
                @else
                    <p class="ltsr-muted" style="margin:0;">Tagihan kategori belum dibuat.</p>
                @endif
            </section>
        @endif
    </div>

    <livewire:lts.competition-entry-review-roster
        :entry-id="$entry->getKey()"
        :key="'competition-entry-review-roster-' . $entry->getKey()"
    />
</div>
