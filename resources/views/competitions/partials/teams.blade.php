<div>
    <header class="max-w-3xl">
        <h2 class="mt-1 text-2xl font-extrabold text-[#172033]">Tim peserta</h2>
        <p class="mt-2 text-sm leading-relaxed text-slate-600">Setiap peserta menampilkan nama tim dan SSB asalnya.</p>
    </header>

    @if ($entries?->isNotEmpty())
        <div class="mt-5 grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-3">
            @foreach ($entries as $entry)
                <article class="flex min-w-0 items-center gap-4 rounded-2xl border border-slate-200/80 bg-white p-4 shadow-sm sm:p-5">
                    <span aria-hidden="true" class="flex size-14 shrink-0 items-center justify-center rounded-xl bg-[#E8EEFF] text-lg font-black text-[#293B91]">{{ str($entry->tournamentTeam?->name ?? $entry->display_name)->substr(0, 1)->upper() }}</span>
                    <div class="min-w-0">
                        <h3 class="break-words font-extrabold text-[#172033]">{{ $entry->tournamentTeam?->name ?? $entry->display_name }}</h3>
                        <span class="mt-1 inline-flex min-h-8 items-center text-sm text-slate-600">{{ $entry->tenant?->name }}</span>
                        @if ($entry->groupAssignment?->group)
                            <p class="mt-1 text-xs font-semibold text-slate-500">{{ $entry->groupAssignment->group->name }}</p>
                        @endif
                    </div>
                </article>
            @endforeach
        </div>
        <nav class="mt-8" aria-label="Navigasi halaman peserta">{{ $entries->links() }}</nav>
    @else
        <section class="mt-5 rounded-3xl border border-dashed border-slate-300 bg-white px-6 py-12 text-center" aria-labelledby="teams-empty-title">
            <h3 id="teams-empty-title" class="text-lg font-bold text-[#172033]">Belum ada peserta yang disetujui.</h3>
            <p class="mt-2 text-sm text-slate-600">Tim peserta akan tampil setelah pendaftarannya disetujui.</p>
        </section>
    @endif
</div>
