@php
    $report = $this->report();
    $activePreset = $this->activePreset();
    $problemTenants = count(array_filter($report['rows'], fn (array $row): bool => $row['issues'] !== []));
    $isClean = $report['issues_count'] === 0;
    $bannerStyle = $isClean
        ? 'border:1px solid rgba(22,163,74,.45);background:rgba(22,163,74,.10);'
        : 'border:1px solid rgba(220,38,38,.45);background:rgba(220,38,38,.10);';
@endphp

<x-filament-panels::page>
    <x-filament::section>
        <x-slot name="heading">Periode laporan</x-slot>
        <x-slot name="description">Arus dana dihitung pada periode yang dipilih. Saldo dan pemeriksaan integritas selalu dihitung dari seluruh riwayat.</x-slot>

        <div style="display:flex;flex-wrap:wrap;gap:.5rem;margin-bottom:1rem;" data-testid="reconciliation-presets">
            @foreach ($this->presetOptions() as $preset => $label)
                <x-filament::button
                    size="sm"
                    :color="$activePreset === $preset ? 'primary' : 'gray'"
                    :outlined="$activePreset !== $preset"
                    wire:click="applyPreset('{{ $preset }}')"
                >
                    {{ $label }}
                </x-filament::button>
            @endforeach
        </div>

        <div class="grid gap-4 md:grid-cols-3">
            <label class="text-sm">
                <span class="mb-1 block font-medium">Dari tanggal</span>
                <x-filament::input.wrapper>
                    <x-filament::input type="date" wire:model.live="from" />
                </x-filament::input.wrapper>
            </label>
            <label class="text-sm">
                <span class="mb-1 block font-medium">Sampai tanggal</span>
                <x-filament::input.wrapper>
                    <x-filament::input type="date" wire:model.live="until" />
                </x-filament::input.wrapper>
            </label>
            <label class="text-sm">
                <span class="mb-1 block font-medium">SSB</span>
                <x-filament::input.wrapper>
                    <x-filament::input.select wire:model.live="tenantId">
                        <option value="">Semua SSB</option>
                        @foreach ($this->tenantOptions() as $id => $name)
                            <option value="{{ $id }}">{{ $name }}</option>
                        @endforeach
                    </x-filament::input.select>
                </x-filament::input.wrapper>
            </label>
        </div>

        @if ($this->hasInvalidPeriod())
            <p style="margin-top:.75rem;color:#b91c1c;font-size:.875rem;">Tanggal awal lebih besar dari tanggal akhir, sehingga arus dana periode kosong. Perbaiki rentang tanggalnya.</p>
        @endif
    </x-filament::section>

    <div style="{{ $bannerStyle }}border-radius:.75rem;padding:1rem 1.25rem;" data-testid="reconciliation-banner">
        <div style="font-weight:600;">
            @if ($isClean)
                Semua sesuai
            @else
                {{ $report['issues_count'] }} temuan perlu ditinjau pada {{ $problemTenants }} SSB
            @endif
        </div>
        <div style="font-size:.875rem;opacity:.85;margin-top:.25rem;">
            @if ($isClean)
                Saldo dompet, buku besar, pembayaran terverifikasi, dan penarikan {{ count($report['rows']) }} SSB cocok satu sama lain.
            @else
                Saldo, buku besar, pembayaran, dan penarikan tidak cocok. Aktifkan "Hanya yang bermasalah" lewat ikon filter pada tabel di bawah untuk melihat rinciannya.
            @endif
        </div>
    </div>

    <div data-testid="reconciliation-summary" style="display:flex;flex-direction:column;gap:1.25rem;">
        @foreach ($this->summaryGroups($report) as $heading => $cards)
            <section>
                <h3 style="font-weight:600;margin-bottom:.5rem;">{{ $heading }}</h3>
                <div class="ssb-student-summary">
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
                </div>
            </section>
        @endforeach
    </div>

    {{ $this->table }}
</x-filament-panels::page>
