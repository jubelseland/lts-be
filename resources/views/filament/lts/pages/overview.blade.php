<x-filament-panels::page>
    <div class="lts-dashboard-toolbar">
        <p class="lts-dashboard-toolbar__description">
            Ringkasan ekosistem, kompetisi, dan hal yang perlu ditindaklanjuti.
        </p>
        <div class="lts-dashboard-toolbar__filter">
            {{ $this->getFiltersForm() }}
        </div>
    </div>
</x-filament-panels::page>
