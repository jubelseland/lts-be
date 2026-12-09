<div>
    <header class="flex flex-wrap items-end justify-between gap-x-6 gap-y-3">
        <div class="max-w-2xl">
            <h2 class="text-2xl font-extrabold tracking-tight text-[#172033]">Jadwal pertandingan</h2>
            <p class="mt-1.5 text-sm leading-relaxed text-slate-600">Status langsung ditampilkan tanpa skor sementara atau pembaruan otomatis.</p>
        </div>
        @if ($matches?->total())
            <p class="text-sm font-semibold text-slate-500">{{ $matches->total() }} pertandingan</p>
        @endif
    </header>

    @php
        $statusFilters = collect([['value' => '', 'label' => 'Semua']])
            ->concat(collect(\App\Enums\CompetitionMatchStatus::cases())
                ->reject(fn ($matchStatus) => $matchStatus === \App\Enums\CompetitionMatchStatus::Draft)
                ->map(fn ($matchStatus) => ['value' => $matchStatus->value, 'label' => $matchStatus->getLabel()]));
    @endphp
    <nav class="mt-5 flex flex-wrap gap-2" aria-label="Filter status pertandingan">
        @foreach ($statusFilters as $filter)
            @php($isActiveFilter = (string) request('status', '') === $filter['value'])
            <a
                href="{{ route('public.competitions.matches', array_filter(['competition' => $competition->slug, 'category' => $category->slug, 'status' => $filter['value']])) }}"
                @class(['inline-flex min-h-10 items-center rounded-lg border px-4 text-sm font-bold transition-colors focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[#293B91]', 'border-[#293B91] bg-[#293B91] text-white' => $isActiveFilter, 'border-slate-200 bg-white text-slate-700 hover:border-[#293B91]/40 hover:text-[#293B91]' => ! $isActiveFilter])
                @if ($isActiveFilter) aria-current="true" @endif
            >{{ $filter['label'] }}</a>
        @endforeach
    </nav>

    @if ($matches?->isNotEmpty())
        <div class="mt-6 grid grid-cols-1 gap-5 lg:grid-cols-2">
            @foreach ($matches as $match)
                <x-football.match-card :match="$match" />
            @endforeach
        </div>
        <nav class="mt-8" aria-label="Navigasi halaman pertandingan">{{ $matches->links() }}</nav>
    @else
        <section class="mt-6 rounded-2xl border border-dashed border-slate-300 bg-white px-6 py-12 text-center" aria-labelledby="category-matches-empty-title">
            <h3 id="category-matches-empty-title" class="text-lg font-bold text-[#172033]">Belum ada pertandingan untuk pilihan ini.</h3>
            <p class="mt-2 text-sm text-slate-600">Coba pilih status lain atau periksa kembali nanti.</p>
        </section>
    @endif
</div>
