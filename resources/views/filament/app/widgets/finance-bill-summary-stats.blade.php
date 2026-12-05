@php
    $pollingAllowed = ! session()->has(\App\Services\LtsTenantImpersonationService::SESSION_KEY);
    $widgetAttributes = new \Illuminate\View\ComponentAttributeBag(
        $pollingAllowed ? ['wire:poll.5s' => ''] : [],
    );
@endphp

<x-filament-widgets::widget class="fi-wi-module-summary fi-wi-finance-bill-summary">
    <section class="ssb-student-summary ssb-finance-bill-summary" {{ $widgetAttributes }}>
        <div class="ssb-finance-bill-summary__filter-bar">
            <div class="ssb-finance-bill-summary__filter-header">
                <div class="ssb-finance-bill-summary__active-period">
                    <x-filament::icon :icon="\Filament\Support\Icons\Heroicon::OutlinedFunnel" class="h-4 w-4 shrink-0" />
                    <span>Filter tagihan &amp; ringkasan</span>
                </div>

                <div class="ssb-finance-bill-summary__filter-header-meta">
                    <div class="ssb-finance-bill-summary__active-period">
                        <x-filament::icon :icon="\Filament\Support\Icons\Heroicon::OutlinedCalendarDays" class="h-4 w-4 shrink-0" />
                        <span>Periode aktif: <strong>{{ $periodLabel }}</strong></span>
                    </div>

                    @if ($hasCustomFilters)
                        <button
                            type="button"
                            wire:click="resetUnifiedFilters"
                            class="ssb-finance-bill-summary__reset-btn"
                        >
                            Reset filter
                        </button>
                    @endif
                </div>
            </div>

            <div class="ssb-finance-bill-summary__filter-grid">
                <label class="ssb-finance-bill-summary__field">
                    <span class="ssb-finance-bill-summary__field-label">Filter periode</span>
                    <select
                        wire:model.live="periodFilter"
                        aria-label="Filter periode"
                        class="ssb-finance-bill-summary__select"
                    >
                        @foreach ($periodOptions as $value => $label)
                            <option value="{{ $value }}">{{ $label }}</option>
                        @endforeach
                    </select>
                </label>

                <label class="ssb-finance-bill-summary__field">
                    <span class="ssb-finance-bill-summary__field-label">Status tagihan</span>
                    <select
                        wire:model.live="statusFilter"
                        aria-label="Status tagihan"
                        class="ssb-finance-bill-summary__select"
                    >
                        <option value="">Semua status</option>
                        @foreach ($statusOptions as $value => $label)
                            <option value="{{ $value }}">{{ $label }}</option>
                        @endforeach
                    </select>
                </label>

                <label class="ssb-finance-bill-summary__field">
                    <span class="ssb-finance-bill-summary__field-label">Jenis tagihan</span>
                    <select
                        wire:model.live="billTypeFilter"
                        aria-label="Jenis tagihan"
                        class="ssb-finance-bill-summary__select"
                    >
                        <option value="">Semua jenis</option>
                        @foreach ($billTypeOptions as $value => $label)
                            <option value="{{ $value }}">{{ $label }}</option>
                        @endforeach
                    </select>
                </label>

                <label class="ssb-finance-bill-summary__field">
                    <span class="ssb-finance-bill-summary__field-label">Kelompok usia saat ini</span>
                    <select
                        wire:model.live="ageClassFilter"
                        aria-label="Kelompok usia saat ini"
                        class="ssb-finance-bill-summary__select"
                    >
                        <option value="">Semua kelompok usia</option>
                        @foreach ($ageClassOptions as $value => $label)
                            <option value="{{ $value }}">{{ $label }}</option>
                        @endforeach
                    </select>
                </label>

                <label class="ssb-finance-bill-summary__field">
                    <span class="ssb-finance-bill-summary__field-label">Tim siswa saat ini</span>
                    <select
                        wire:model.live="squadFilter"
                        aria-label="Tim siswa saat ini"
                        class="ssb-finance-bill-summary__select"
                    >
                        <option value="">Semua tim</option>
                        @foreach ($squadOptions as $value => $label)
                            <option value="{{ $value }}">{{ $label }}</option>
                        @endforeach
                    </select>
                </label>

                <label class="ssb-finance-bill-summary__field">
                    <span class="ssb-finance-bill-summary__field-label">Jatuh tempo dari</span>
                    <input
                        type="date"
                        wire:model.live="dueDateFrom"
                        aria-label="Jatuh tempo dari"
                        class="ssb-finance-bill-summary__date-input"
                    >
                </label>

                <label class="ssb-finance-bill-summary__field">
                    <span class="ssb-finance-bill-summary__field-label">Jatuh tempo sampai</span>
                    <input
                        type="date"
                        wire:model.live="dueDateUntil"
                        aria-label="Jatuh tempo sampai"
                        class="ssb-finance-bill-summary__date-input"
                    >
                </label>

                @if ($periodFilter === 'custom')
                    <label class="ssb-finance-bill-summary__field">
                        <span class="ssb-finance-bill-summary__field-label">Terbit dari tanggal</span>
                        <input
                            type="date"
                            wire:model.live="dateFrom"
                            aria-label="Dari tanggal"
                            class="ssb-finance-bill-summary__date-input"
                        >
                    </label>
                    <label class="ssb-finance-bill-summary__field">
                        <span class="ssb-finance-bill-summary__field-label">Terbit sampai tanggal</span>
                        <input
                            type="date"
                            wire:model.live="dateUntil"
                            aria-label="Sampai tanggal"
                            class="ssb-finance-bill-summary__date-input"
                        >
                    </label>
                @endif
            </div>
        </div>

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
                    <div class="ssb-finance-bill-summary__card-footer">
                        <span class="ssb-finance-bill-summary__card-badge">{{ $card['badge'] }}</span>
                    </div>
                </article>
            @endforeach
        </div>
    </section>
</x-filament-widgets::widget>
