<section class="grid grid-cols-1 gap-4 sm:grid-cols-2 xl:grid-cols-4" aria-labelledby="tenant-applications-summary-title">
    <h2 id="tenant-applications-summary-title" class="sr-only">Ringkasan pendaftaran SSB</h2>

    <article class="rounded-xl border border-gray-200 bg-white p-4 shadow-sm">
        <p class="text-sm font-medium text-gray-500">Total pendaftaran</p>
        <p class="mt-1.5 text-2xl font-semibold tracking-tight text-gray-950">{{ $summary['total'] }}</p>
        <p class="mt-1 text-sm leading-5 text-gray-500">Seluruh pengajuan yang masuk</p>
    </article>

    <article class="rounded-xl border border-amber-200 bg-amber-50/60 p-4 shadow-sm">
        <p class="text-sm font-medium text-amber-800">Menunggu</p>
        <p class="mt-1.5 text-2xl font-semibold tracking-tight text-amber-950">{{ $summary['pending'] }}</p>
        <p class="mt-1 text-sm leading-5 text-amber-800">Perlu ditinjau</p>
    </article>

    <article class="rounded-xl border border-emerald-200 bg-emerald-50/60 p-4 shadow-sm">
        <p class="text-sm font-medium text-emerald-800">Disetujui</p>
        <p class="mt-1.5 text-2xl font-semibold tracking-tight text-emerald-950">{{ $summary['approved'] }}</p>
        <p class="mt-1 text-sm leading-5 text-emerald-800">Pengajuan diterima</p>
    </article>

    <article class="rounded-xl border border-rose-200 bg-rose-50/60 p-4 shadow-sm">
        <p class="text-sm font-medium text-rose-800">Ditolak</p>
        <p class="mt-1.5 text-2xl font-semibold tracking-tight text-rose-950">{{ $summary['rejected'] }}</p>
        <p class="mt-1 text-sm leading-5 text-rose-800">Pengajuan tidak diterima</p>
    </article>
</section>
