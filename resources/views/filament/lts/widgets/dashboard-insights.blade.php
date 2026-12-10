<x-filament-widgets::widget class="fi-wi-lts-dashboard-insights">
    <div class="lts-dashboard-insights">
        <section class="lts-dashboard-insights__panel lts-dashboard-finance" aria-labelledby="lts-dashboard-finance-heading">
            <header class="lts-dashboard-insights__panel-header lts-dashboard-finance__header">
                <div>
                    <h2 id="lts-dashboard-finance-heading">Ringkasan Keuangan Kompetisi</h2>
                    <p>Semua kompetisi · {{ $periodLabel }}. Semua nominal dalam rupiah.</p>
                </div>
                <div class="lts-dashboard-finance__filters">
                    <label class="lts-dashboard-finance__filter">
                        <span>Kompetisi</span>
                        <select wire:model.live="selectedCompetitionId" aria-label="Filter keuangan berdasarkan kompetisi">
                            <option value="">Semua kompetisi</option>
                            @foreach ($competitionOptions as $competitionId => $competitionName)
                                <option value="{{ $competitionId }}">{{ $competitionName }}</option>
                            @endforeach
                        </select>
                    </label>
                    <label class="lts-dashboard-finance__filter">
                        <span>Periode</span>
                        <select wire:model.live="selectedFinancePeriod" aria-label="Filter periode ringkasan keuangan">
                            <option value="all">Semua periode</option>
                            <option value="3">3 bulan terakhir</option>
                            <option value="6">6 bulan terakhir</option>
                            <option value="12">12 bulan terakhir</option>
                            <option value="24">24 bulan terakhir</option>
                        </select>
                    </label>
                </div>
            </header>

            <div class="lts-dashboard-finance__summary" aria-label="Ringkasan keuangan">
                @foreach ($financeTotals as $item)
                    <article class="lts-dashboard-finance__metric {{ $item['key'] === 'balance' ? 'is-balance' : '' }}">
                        <span>{{ $item['label'] }}</span>
                        <strong>{{ $item['amount'] }}</strong>
                    </article>
                @endforeach
            </div>

            @if (count($financeRows))
                <div class="lts-dashboard-insights__table-wrap">
                    <table class="lts-dashboard-insights__table lts-dashboard-finance__table">
                        <thead>
                            <tr>
                                <th scope="col">Kompetisi</th>
                                <th scope="col">Tagihan</th>
                                <th scope="col">Pembayaran terverifikasi</th>
                                <th scope="col">Pengeluaran</th>
                                <th scope="col">Saldo bersih</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($financeRows as $row)
                                <tr>
                                    <th scope="row" class="lts-dashboard-insights__table-primary">{{ $row['competition'] }}</th>
                                    <td>
                                        {{ $row['invoiced'] }}
                                        <span class="lts-dashboard-insights__table-secondary">{{ $row['invoiceCount'] }} tagihan</span>
                                    </td>
                                    <td>
                                        {{ $row['paid'] }}
                                        <span class="lts-dashboard-insights__table-secondary">{{ $row['paymentCount'] }} transaksi</span>
                                    </td>
                                    <td>{{ $row['expenses'] }}</td>
                                    <td class="{{ $row['balanceIsPositive'] ? 'is-positive' : 'is-negative' }}">{{ $row['balance'] }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @else
                <p class="lts-dashboard-insights__empty">Belum ada kompetisi untuk ditampilkan.</p>
            @endif
        </section>

        <div class="lts-dashboard-insights__primary-grid">
            <section class="lts-dashboard-insights__panel" aria-labelledby="lts-dashboard-queue-heading">
                <header class="lts-dashboard-insights__panel-header">
                    <div>
                        <h2 id="lts-dashboard-queue-heading">Antrean tindak lanjut</h2>
                        <p>Status aktif yang masih membutuhkan perhatian admin.</p>
                    </div>
                    <span class="lts-dashboard-insights__badge">{{ $hasQueue ? 'Perlu ditinjau' : 'Semua tertangani' }}</span>
                </header>

                <dl class="lts-dashboard-insights__rows">
                    @foreach ($queue as $item)
                        <div class="lts-dashboard-insights__row">
                            <dt>{{ $item['label'] }}</dt>
                            <dd class="{{ $item['count'] === '0' ? 'is-clear' : 'is-pending' }}">{{ $item['count'] }}</dd>
                        </div>
                    @endforeach
                </dl>
            </section>

            <section class="lts-dashboard-insights__panel lts-dashboard-insights__schedule" aria-labelledby="lts-dashboard-schedule-heading">
                <header class="lts-dashboard-insights__panel-header">
                    <div>
                        <h2 id="lts-dashboard-schedule-heading">Jadwal pertandingan terdekat</h2>
                        <p>Pertandingan terjadwal dalam tujuh hari ke depan.</p>
                    </div>
                    @if (count($upcomingMatches))
                        <span class="lts-dashboard-insights__badge">{{ count($upcomingMatches) }} pertandingan</span>
                    @endif
                </header>

                @if (count($upcomingMatches))
                    <div class="lts-dashboard-insights__table-wrap">
                        <table class="lts-dashboard-insights__table">
                            <thead>
                                <tr>
                                    <th scope="col">Waktu</th>
                                    <th scope="col">Kompetisi</th>
                                    <th scope="col">Tuan rumah</th>
                                    <th scope="col">Tamu</th>
                                    <th scope="col">Lokasi</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach ($upcomingMatches as $match)
                                    <tr>
                                        <th scope="row" class="lts-dashboard-insights__table-time">{{ $match['kickoff'] }}</th>
                                        <td>
                                            <span class="lts-dashboard-insights__table-primary">{{ $match['competition'] }}</span>
                                            <span class="lts-dashboard-insights__table-secondary">{{ $match['category'] }}</span>
                                        </td>
                                        <td>{{ $match['home'] }}</td>
                                        <td>{{ $match['away'] }}</td>
                                        <td>{{ $match['venue'] }}</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @else
                    <p class="lts-dashboard-insights__empty">Belum ada pertandingan terjadwal dalam tujuh hari ke depan.</p>
                @endif
            </section>
        </div>
    </div>
</x-filament-widgets::widget>
