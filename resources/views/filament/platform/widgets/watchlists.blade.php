<x-filament-widgets::widget>
    <div class="pf-lists">
        <section class="pf-panel">
            <header class="pf-section-head">
                <h2>SSB penyumbang terbesar</h2>
                <p>{{ $periodLabel }}</p>
            </header>

            @forelse ($top as $tenant)
                <div class="pf-rank">
                    <p>
                        <strong>{{ $tenant['name'] }}</strong>
                        <span>{{ $tenant['revenue'] }}</span>
                    </p>
                    <div class="pf-rank__track" aria-hidden="true"><span style="width: {{ $tenant['share'] }}%"></span></div>
                    <small>Transaksi {{ $tenant['volume'] }}</small>
                </div>
            @empty
                <p class="pf-empty">Belum ada pembayaran yang disetujui pada periode ini.</p>
            @endforelse
        </section>

        @if ($subscriptions)
            <section class="pf-panel">
                <header class="pf-section-head">
                    <h2>Langganan segera berakhir</h2>
                    <a href="{{ $subscriptionsUrl }}">Semua langganan</a>
                </header>

                @forelse ($ending as $row)
                    <div class="pf-row">
                        <p>
                            <strong>{{ $row['name'] }}</strong>
                            <small>{{ $row['plan'] }}</small>
                        </p>
                        <p class="pf-row__end">
                            <span @class(['pf-badge', 'pf-badge--urgent' => $row['urgent']])>{{ $row['remaining'] }}</span>
                            <small>{{ $row['date'] }}</small>
                        </p>
                    </div>
                @empty
                    <p class="pf-empty">Tidak ada langganan yang berakhir dalam 30 hari.</p>
                @endforelse

                @if ($plans !== [])
                    <h3>SSB per paket</h3>
                    <ul class="pf-plans">
                        @foreach ($plans as $plan)
                            <li><span>{{ $plan['name'] }}</span><strong>{{ number_format($plan['count'], 0, ',', '.') }}</strong></li>
                        @endforeach
                    </ul>
                @endif
            </section>
        @endif

        <section class="pf-panel pf-panel--wide">
            <header class="pf-section-head">
                <h2>Transaksi terbaru</h2>
                <p>Delapan pembayaran terakhir yang disetujui.</p>
            </header>

            @if ($recent === [])
                <p class="pf-empty">Belum ada transaksi pada periode ini.</p>
            @else
                <div class="pf-table-scroll">
                    <table class="pf-table">
                        <thead>
                            <tr>
                                <th scope="col">Waktu</th>
                                <th scope="col">SSB</th>
                                <th scope="col">Sumber</th>
                                <th scope="col">Nilai transaksi</th>
                                <th scope="col">Pendapatan platform</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($recent as $row)
                                <tr>
                                    <td>{{ $row['time'] }}</td>
                                    <td>{{ $row['name'] }}</td>
                                    <td><span class="pf-dot" style="background: {{ $row['color'] }}"></span>{{ $row['source'] }}</td>
                                    <td>{{ $row['volume'] }}</td>
                                    <td><strong>{{ $row['revenue'] }}</strong></td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </section>
    </div>
</x-filament-widgets::widget>
