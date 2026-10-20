<x-filament-panels::page>
    <x-filament::section>
        <x-slot name="heading">Riwayat Provider BTN</x-slot>
        <p class="mb-4 text-sm text-gray-600 dark:text-gray-300">Riwayat aktivasi dan penonaktifan Provider BTN ditampilkan dari yang terbaru.</p>
        {{ $this->table }}
    </x-filament::section>
</x-filament-panels::page>
