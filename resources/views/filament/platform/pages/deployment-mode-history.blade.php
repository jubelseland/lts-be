<x-filament-panels::page>
    <x-filament::section>
        <x-slot name="heading">Riwayat Perubahan Mode</x-slot>
        <p class="mb-4 text-sm text-gray-600 dark:text-gray-300">Audit perubahan mode hanya dapat dibaca dan tidak menampilkan credential atau fingerprint.</p>
        {{ $this->table }}
    </x-filament::section>
</x-filament-panels::page>
