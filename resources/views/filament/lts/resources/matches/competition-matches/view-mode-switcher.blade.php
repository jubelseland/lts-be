@php
    $mode = $this->viewMode;
@endphp

<div class="flex flex-wrap items-center justify-end gap-2" role="group" aria-label="Pilih tampilan pertandingan">
    <x-filament::button
        size="sm"
        icon="heroicon-o-table-cells"
        :color="$mode === 'tabel' ? 'primary' : 'gray'"
        :outlined="$mode !== 'tabel'"
        :aria-pressed="$mode === 'tabel' ? 'true' : 'false'"
        wire:click="$set('viewMode', 'tabel')"
    >
        Tampilan tabel
    </x-filament::button>
    <x-filament::button
        size="sm"
        icon="heroicon-o-squares-2x2"
        :color="$mode === 'kartu' ? 'primary' : 'gray'"
        :outlined="$mode !== 'kartu'"
        :aria-pressed="$mode === 'kartu' ? 'true' : 'false'"
        wire:click="$set('viewMode', 'kartu')"
    >
        Tampilan kartu
    </x-filament::button>
</div>
