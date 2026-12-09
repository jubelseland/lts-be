@php
    $validCount = $preview['valid_count'] ?? 0;
    $invalidCount = $preview['invalid_count'] ?? 0;
    $canImport = ($preview['can_import'] ?? false) === true;
@endphp

<div class="space-y-4 rounded-lg border border-gray-200 bg-white p-5 dark:border-white/10 dark:bg-gray-900">
    <div>
        <h3 class="text-base font-semibold text-gray-950 dark:text-white">Konfirmasi import {{ $unit }}</h3>
        <p class="mt-1 text-sm text-gray-500 dark:text-gray-400">
            Hanya baris yang lolos validasi yang diimpor. Baris yang perlu diperbaiki dilewati dan dapat diimpor ulang setelah file diperbaiki.
        </p>
    </div>

    <dl class="grid gap-3 sm:grid-cols-2">
        <div class="rounded-lg bg-success-50 p-4 dark:bg-success-400/10">
            <dt class="text-sm font-medium text-success-700 dark:text-success-300">Akan diimpor</dt>
            <dd class="mt-1 text-2xl font-semibold text-success-800 dark:text-success-200">{{ $validCount }} baris</dd>
        </div>
        <div class="rounded-lg bg-danger-50 p-4 dark:bg-danger-400/10">
            <dt class="text-sm font-medium text-danger-700 dark:text-danger-300">Dilewati</dt>
            <dd class="mt-1 text-2xl font-semibold text-danger-800 dark:text-danger-200">{{ $invalidCount }} baris</dd>
        </div>
    </dl>

    @if (! $canImport)
        <p class="rounded-lg border border-danger-200 bg-danger-50 p-3 text-sm text-danger-800 dark:border-danger-800 dark:bg-danger-400/10 dark:text-danger-200">
            Import belum bisa dijalankan karena tidak ada baris yang valid. Kembali ke langkah Preview, perbaiki file Excel, lalu unggah ulang.
        </p>
    @else
        <p class="rounded-lg border border-success-200 bg-success-50 p-3 text-sm text-success-800 dark:border-success-800 dark:bg-success-400/10 dark:text-success-200">
            Pilih <strong>tombol import</strong> untuk menyimpan {{ $validCount }} baris yang valid.
            @if ($invalidCount > 0)
                {{ $invalidCount }} baris yang dilewati dapat diunduh sebagai laporan setelah import selesai.
            @endif
        </p>

        @if ($validCount > $queueThreshold)
            <p class="rounded-lg border border-info-200 bg-info-50 p-3 text-sm text-info-800 dark:border-info-800 dark:bg-info-400/10 dark:text-info-200">
                Jumlah baris cukup besar, sehingga import diproses di latar belakang. Hasilnya dikirim lewat notifikasi.
            </p>
        @endif
    @endif
</div>
