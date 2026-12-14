<x-filament-widgets::widget>
    <section class="pf-hero" aria-labelledby="pf-hero-title">
        <div>
            <h2 id="pf-hero-title">Pendapatan platform</h2>
            <p class="pf-hero__value">{{ $total }}</p>
            <p class="pf-hero__period">{{ $periodLabel }}</p>

            @if ($change === null)
                <p class="pf-hero__change">Belum ada pembanding pada periode sebelumnya.</p>
            @else
                <p @class(['pf-hero__change', 'pf-hero__change--up' => $change >= 0, 'pf-hero__change--down' => $change < 0])>
                    <x-filament::icon :icon="$change >= 0 ? \Filament\Support\Icons\Heroicon::ArrowTrendingUp : \Filament\Support\Icons\Heroicon::ArrowTrendingDown" />
                    <span>{{ $change >= 0 ? 'Naik' : 'Turun' }} {{ number_format(abs($change), 1, ',', '.') }}% dari {{ $previous }}</span>
                </p>
            @endif
        </div>

        <div class="pf-hero__sources">
            <div class="pf-hero__bar" aria-hidden="true">
                @foreach ($sources as $source)
                    @if ($source['share'] > 0)
                        <span style="width: {{ $source['share'] }}%; background: {{ $source['color'] }}"></span>
                    @endif
                @endforeach
            </div>

            <dl>
                @foreach ($sources as $source)
                    <div class="pf-hero__source">
                        <dt>
                            <span class="pf-dot" style="background: {{ $source['color'] }}"></span>
                            {{ $source['label'] }}
                            <small>{{ $source['detail'] }}</small>
                        </dt>
                        <dd>
                            {{ $source['amount'] }}
                            <small>{{ number_format($source['share'], 1, ',', '.') }}%</small>
                        </dd>
                    </div>
                @endforeach
            </dl>

            @if ($receivable !== null)
                <p class="pf-hero__note">{{ $receivable }} dari biaya kompetisi masih berupa piutang, karena dibayar ke QRIS LTS.</p>
            @endif
        </div>
    </section>
</x-filament-widgets::widget>
