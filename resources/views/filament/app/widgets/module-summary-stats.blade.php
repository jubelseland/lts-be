@php
    $pollingAllowed = ! session()->has(\App\Services\LtsTenantImpersonationService::SESSION_KEY);
    $widgetAttributes = new \Illuminate\View\ComponentAttributeBag(
        $pollingAllowed ? ['wire:poll.5s' => ''] : [],
    );
@endphp

<x-filament-widgets::widget class="fi-wi-module-summary">
    <section class="ssb-student-summary" {{ $widgetAttributes }}>
        <div class="ssb-student-summary__grid">
            @foreach ($cards as $card)
                <article class="ssb-student-summary__card ssb-student-summary__card--{{ $card['tone'] }}">
                    <div class="ssb-student-summary__card-topline">
                        <span class="ssb-student-summary__card-icon" aria-hidden="true">
                            <x-filament::icon :icon="$card['icon']" class="h-5 w-5" />
                        </span>
                        <span class="ssb-student-summary__card-label">{{ $card['label'] }}</span>
                    </div>
                    <p class="ssb-student-summary__card-value">{{ $card['value'] }}</p>
                    <p class="ssb-student-summary__card-description">{{ $card['description'] }}</p>
                </article>
            @endforeach
        </div>
    </section>
</x-filament-widgets::widget>
