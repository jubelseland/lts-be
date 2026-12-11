@php
    $eligibleCount = collect($rows)->where('eligible', true)->count();
    $skippedCount = count($rows) - $eligibleCount;
    $verb = $mode === 'reject' ? 'ditolak' : 'diterima';
@endphp

@include('filament.lts.resources.entries.competition-entries.review-styles')

<div class="ltsr ltsr-stack">
    <div class="ltsr-summary">
        <span class="ltsr-badge ltsr-badge--ok">{{ $eligibleCount }} akan {{ $verb }}</span>
        @if ($skippedCount > 0)
            <span class="ltsr-badge ltsr-badge--warn">{{ $skippedCount }} dilewati</span>
        @endif
        <span class="ltsr-muted" style="font-size:.78rem;">Klik gambar bukti untuk membukanya di tab baru.</span>
    </div>

    <div class="ltsr-list">
        <div class="ltsr-row ltsr-row--head" role="row">
            <span>Tim SSB</span>
            <span>Tagihan</span>
            <span>Bukti pembayaran</span>
            <span style="text-align:right;">Siswa</span>
            <span>Hasil</span>
        </div>

        @foreach ($rows as $row)
            @php
                /** @var \App\Models\CompetitionEntry $entry */
                $entry = $row['entry'];
                $proof = $row['proof'];
            @endphp
            <article @class(['ltsr-row', 'is-skipped' => ! $row['eligible']])>
                <div>
                    <p class="ltsr-name">{{ $entry->tournamentTeam?->name ?? $entry->display_name }}</p>
                    <p class="ltsr-sub">{{ $entry->tenant?->name }}</p>
                    <p class="ltsr-sub">{{ $entry->category->name }} · {{ $entry->category->competition->name }}</p>
                </div>

                <div>
                    <span class="ltsr-row-label">Tagihan</span>
                    @if ($row['invoice'])
                        <p class="ltsr-name ltsr-num">Rp {{ number_format($row['invoice']['amount'], 0, ',', '.') }}</p>
                    @endif
                    <p class="ltsr-sub">{{ $row['payment_label'] }}</p>
                </div>

                <div>
                    <span class="ltsr-row-label">Bukti pembayaran</span>
                    @if ($proof)
                        <div class="ltsr-thumb-wrap">
                            @if ($row['proof_url'])
                                <a href="{{ $row['proof_url'] }}" target="_blank" rel="noopener" class="ltsr-thumb" title="Buka bukti pembayaran">
                                    <img src="{{ $row['proof_url'] }}" alt="Bukti pembayaran {{ $entry->display_name }}" loading="lazy">
                                </a>
                            @endif
                            <div class="ltsr-thumb-meta">
                                <span class="ltsr-strong">{{ $proof->method->getLabel() }} · {{ $proof->status->getLabel() }}</span>
                                <span class="ltsr-muted">{{ $proof->paid_at?->timezone(\App\Support\TenantTimezone::DEFAULT)?->format('d M Y H:i') }} WIB</span>
                                @if (filled($proof->reference))
                                    <span class="ltsr-muted" style="display:block;">Ref. {{ $proof->reference }}</span>
                                @endif
                                <span class="ltsr-strong ltsr-num">Rp {{ number_format((int) $proof->amount, 0, ',', '.') }}</span>
                            </div>
                        </div>
                    @else
                        <p class="ltsr-sub" style="margin:0;">{{ $row['has_fee'] ? 'Belum ada bukti' : 'Tidak diperlukan' }}</p>
                    @endif
                </div>

                <div class="ltsr-num" style="text-align:right;">
                    <span class="ltsr-row-label">Siswa</span>
                    {{ $row['roster_count'] }}
                </div>

                <div>
                    <span class="ltsr-row-label">Hasil</span>
                    @if ($row['eligible'])
                        <span class="ltsr-badge ltsr-badge--ok">{{ $mode === 'reject' ? 'Akan ditolak' : 'Akan diterima' }}</span>
                    @else
                        <span class="ltsr-badge ltsr-badge--warn">Dilewati</span>
                    @endif
                    <p class="ltsr-verdict-note">{{ $row['note'] }}</p>
                </div>
            </article>
        @endforeach
    </div>

    @if ($eligibleCount === 0)
        <div class="ltsr-banner ltsr-banner--warn">
            <div>
                <strong>Tidak ada pendaftaran yang dapat diproses</strong>
                Tutup jendela ini lalu ubah pilihan Anda.
            </div>
        </div>
    @endif
</div>
