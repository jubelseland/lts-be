<x-filament-panels::page>
    <div class="space-y-5">
        <div class="grid gap-4 md:grid-cols-3">
            <x-filament::section>
                <x-slot name="heading">Mode aktif</x-slot>
                <p class="text-xl font-semibold">{{ $setting?->deployment_mode?->label() ?? 'Belum dipilih' }}</p>
                <p class="mt-2 text-sm text-gray-600 dark:text-gray-300">Dedicated memakai merchant bersama. SaaS memakai Giro masing-masing Tenant untuk pembayaran Siswa.</p>
            </x-filament::section>

            <x-filament::section>
                <x-slot name="heading">Provider BTN</x-slot>
                <p @class([
                    'text-xl font-semibold',
                    'text-success-600 dark:text-success-400' => $paymentReadiness->providerEnabled,
                    'text-gray-600 dark:text-gray-300' => ! $paymentReadiness->providerEnabled,
                ])>{{ $paymentReadiness->providerEnabled ? 'Aktif' : 'Nonaktif' }}</p>
                <p class="mt-2 text-sm text-gray-600 dark:text-gray-300">Pergantian mode menonaktifkan provider. Status aktif saja belum berarti pembayaran siap.</p>
            </x-filament::section>

            <x-filament::section>
                <x-slot name="heading">Kesiapan pembayaran</x-slot>
                <p @class([
                    'text-xl font-semibold',
                    'text-success-600 dark:text-success-400' => $paymentReadiness->ready,
                    'text-warning-600 dark:text-warning-400' => ! $paymentReadiness->ready,
                ])>{{ $paymentReadiness->ready ? 'Siap' : 'Belum siap' }}</p>
                <p class="mt-2 text-sm text-gray-600 dark:text-gray-300">Kesiapan pembayaran tidak menghalangi pergantian mode.</p>
            </x-filament::section>
        </div>

        <div class="grid gap-4 md:grid-cols-2 xl:grid-cols-3">
            <x-filament::section>
                <x-slot name="heading">Langkah 1 · Ganti mode</x-slot>
                <p class="text-sm text-gray-600 dark:text-gray-300">Pilih Dedicated atau SaaS melalui tombol di atas. Giro Tenant belum harus lengkap untuk mengganti mode.</p>
            </x-filament::section>

            <x-filament::section>
                <x-slot name="heading">Langkah 2 · Lengkapi Giro Tenant</x-slot>
                <p class="text-sm text-gray-600 dark:text-gray-300">Khusus SaaS, setiap Tenant perlu menyimpan Giro BTN untuk menerima pembayaran Siswa.</p>
            </x-filament::section>

            <x-filament::section>
                <x-slot name="heading">Langkah 3 · Konfirmasi merchant</x-slot>
                <p class="text-sm text-gray-600 dark:text-gray-300">Pastikan credential BTN cocok dengan merchant tujuan pada mode aktif.</p>
            </x-filament::section>

            <x-filament::section>
                <x-slot name="heading">Langkah 4 · Periksa kesiapan</x-slot>
                <p class="text-sm text-gray-600 dark:text-gray-300">Selesaikan blocker sebelum menerima pembayaran BTN.</p>
            </x-filament::section>

            <x-filament::section>
                <x-slot name="heading">Langkah 5 · Aktifkan Provider BTN</x-slot>
                <p class="text-sm text-gray-600 dark:text-gray-300">Aktifkan setelah konfigurasi siap. Aktivasi tidak membuat VA atau mengirim request ke BTN.</p>
                <p class="mt-2 text-xs text-gray-500 dark:text-gray-400">Nonaktifkan Provider BTN adalah emergency stop.</p>
            </x-filament::section>
        </div>

        <x-filament::section>
            <x-slot name="heading">Catatan kesiapan pembayaran</x-slot>
            @if ($paymentReadiness->blockers !== [])
                <ul class="list-inside list-disc space-y-1 text-sm text-warning-800 dark:text-warning-200">
                    @foreach ($paymentReadiness->blockers as $blocker)
                        <li>{{ $blocker }}</li>
                    @endforeach
                </ul>
            @else
                <p class="text-sm text-success-700 dark:text-success-300">Tidak ada blocker kesiapan pembayaran BTN.</p>
            @endif
            <p class="mt-3 text-sm text-gray-600 dark:text-gray-300">Status provider aktif tidak otomatis berarti pembayaran siap. Pemeriksaan ini memvalidasi konfigurasi lokal, file key, OpenSSL, dan kebijakan aplikasi; pemeriksaan ini tidak membuktikan provisioning merchant BTN.</p>
        </x-filament::section>

        <x-filament::section>
            <x-slot name="heading">Kesiapan Pembayaran BTN</x-slot>
            {{ $this->table }}
        </x-filament::section>
    </div>
</x-filament-panels::page>
