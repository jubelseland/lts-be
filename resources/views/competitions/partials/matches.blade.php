<div>
    <header class="max-w-3xl">
        <h2 class="mt-1 text-2xl font-extrabold text-[#172033]">Jadwal pertandingan</h2>
        <p class="mt-2 text-sm leading-relaxed text-slate-600">Status langsung ditampilkan tanpa skor sementara atau pembaruan otomatis.</p>
    </header>

    <form method="GET" action="{{ request()->url() }}" class="mt-5 flex flex-col gap-3 rounded-2xl border border-slate-200/80 bg-white p-4 sm:flex-row sm:items-end sm:justify-between">
        <input type="hidden" name="category" value="{{ $category->slug }}">
        <div class="w-full sm:max-w-sm">
            <label for="match-status" class="mb-2 block text-sm font-bold text-[#172033]">Status pertandingan</label>
            <select id="match-status" name="status" class="min-h-11 w-full rounded-xl border border-slate-300 bg-white px-3 text-sm text-[#172033] focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[#293B91]">
                <option value="">Semua status</option>
                @foreach (\App\Enums\CompetitionMatchStatus::cases() as $matchStatus)
                    @if ($matchStatus !== \App\Enums\CompetitionMatchStatus::Draft)
                        <option value="{{ $matchStatus->value }}" @selected(request('status') === $matchStatus->value)>{{ $matchStatus->getLabel() }}</option>
                    @endif
                @endforeach
            </select>
        </div>
        <div class="flex flex-wrap gap-2">
            <button type="submit" class="inline-flex min-h-11 items-center justify-center rounded-full bg-[#293B91] px-5 text-sm font-bold text-white hover:bg-[#1E2A68] focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[#293B91]">Terapkan</button>
            <a href="{{ route('public.competitions.matches', ['competition' => $competition->slug, 'category' => $category->slug]) }}" class="inline-flex min-h-11 items-center justify-center rounded-full border border-slate-300 px-5 text-sm font-bold text-slate-700 hover:bg-slate-50 focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[#293B91]">Reset</a>
        </div>
    </form>

    @if ($matches?->isNotEmpty())
        <div class="mt-5 grid grid-cols-1 gap-4 lg:grid-cols-2">
            @foreach ($matches as $match)
                <x-football.match-card :match="$match" />
            @endforeach
        </div>
        <nav class="mt-8" aria-label="Navigasi halaman pertandingan">{{ $matches->links() }}</nav>
    @else
        <section class="mt-5 rounded-3xl border border-dashed border-slate-300 bg-white px-6 py-12 text-center" aria-labelledby="category-matches-empty-title">
            <h3 id="category-matches-empty-title" class="text-lg font-bold text-[#172033]">Belum ada pertandingan untuk pilihan ini.</h3>
            <p class="mt-2 text-sm text-slate-600">Coba pilih status lain atau periksa kembali nanti.</p>
        </section>
    @endif
</div>
