<div>
    <header class="max-w-3xl">
        <h2 class="mt-1 text-2xl font-extrabold text-[#172033]">Hasil resmi</h2>
        <p class="mt-2 text-sm leading-relaxed text-slate-600">Halaman ini menampilkan hasil pertandingan yang telah selesai dan dikonfirmasi.</p>
    </header>

    @if ($matches?->isNotEmpty())
        <div class="mt-5 grid grid-cols-1 gap-4 lg:grid-cols-2">
            @foreach ($matches as $match)
                <x-football.match-card :match="$match" />
            @endforeach
        </div>
        <nav class="mt-8" aria-label="Navigasi halaman hasil">{{ $matches->links() }}</nav>
    @else
        <section class="mt-5 rounded-3xl border border-dashed border-slate-300 bg-white px-6 py-12 text-center" aria-labelledby="results-empty-title">
            <h3 id="results-empty-title" class="text-lg font-bold text-[#172033]">Belum ada hasil resmi.</h3>
            <p class="mt-2 text-sm text-slate-600">Hasil akan tampil setelah pertandingan selesai dan dikonfirmasi.</p>
        </section>
    @endif
</div>
