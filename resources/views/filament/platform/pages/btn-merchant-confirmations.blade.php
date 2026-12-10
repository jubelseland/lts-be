<x-filament-panels::page>
    <x-filament::section>
        <x-slot name="heading">Riwayat Konfirmasi Merchant BTN</x-slot>
        <p class="mb-4 text-sm text-gray-600 dark:text-gray-300">Konfirmasi melekat pada mode dan fingerprint credential. Nilai fingerprint maupun rahasia tidak ditampilkan.</p>
        {{ $this->table }}
    </x-filament::section>
</x-filament-panels::page>
