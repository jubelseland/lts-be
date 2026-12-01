<x-filament-panels::page>
    <div class="mb-6 max-w-4xl rounded-xl border border-gray-200 bg-white p-4 dark:border-gray-700 dark:bg-gray-900 sm:p-5">
        <h2 class="text-base font-semibold text-gray-950 dark:text-white">Kelola laga dari kompetisi persahabatan</h2>
        <p class="mt-1 text-sm leading-6 text-gray-600 dark:text-gray-300">
            Pilih peserta yang telah disetujui pada satu kategori. Laga yang dibuat tetap menggunakan jadwal, operasi, peristiwa, dan hasil pertandingan standar Liga Top Skor.
        </p>
    </div>

    {{ $this->table }}
</x-filament-panels::page>
