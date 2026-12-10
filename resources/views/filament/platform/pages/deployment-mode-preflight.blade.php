<x-filament-panels::page>
    <div class="space-y-6">
        <x-filament::section>
            <x-slot name="heading">Preflight pergantian mode</x-slot>
            <p class="text-sm text-gray-600 dark:text-gray-300">Pemeriksaan ini memastikan operasi pembayaran dan riwayat yang dapat mengubah rute aman sebelum mode diganti. Invoice tanpa pembayaran atau VA tidak menghalangi pergantian mode.</p>
            <div class="mt-4">
                {{ $this->table }}
            </div>
        </x-filament::section>

        <x-filament::section>
            <x-slot name="heading">Ringkasan tagihan</x-slot>
            <p class="text-sm text-gray-600 dark:text-gray-300">
                {{ $financeBillCount }} invoice tersimpan.
                @if (filled($latestFinanceBill))
                    Invoice terbaru: <strong>{{ $latestFinanceBill }}</strong>.
                @endif
            </p>
        </x-filament::section>
    </div>
</x-filament-panels::page>
