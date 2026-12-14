<x-filament-widgets::widget>
    <section class="pf-queue" aria-labelledby="pf-queue-title">
        <header class="pf-section-head">
            <h2 id="pf-queue-title">Perlu tindakan</h2>
            <p>{{ $waiting === 0 ? 'Tidak ada yang menunggu.' : number_format($waiting, 0, ',', '.') . ' hal menunggu keputusan Anda.' }}</p>
        </header>

        <ul class="pf-queue__grid">
            @foreach ($items as $item)
                <li>
                    <a href="{{ $item['url'] }}" class="pf-queue__item pf-queue__item--{{ $item['tone'] }}">
                        <span class="pf-queue__icon"><x-filament::icon :icon="$item['icon']" /></span>
                        <span class="pf-queue__text">
                            <strong>{{ $item['label'] }}</strong>
                            <small>{{ $item['note'] }}</small>
                        </span>
                        <span class="pf-queue__count">{{ number_format($item['count'], 0, ',', '.') }}</span>
                    </a>
                </li>
            @endforeach
        </ul>
    </section>
</x-filament-widgets::widget>
