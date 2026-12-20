<div>
    <header class="max-w-3xl">
        <h2 class="mt-1 text-2xl font-extrabold text-[#172033]">{{ $category->format()?->standingsTabLabel() ?? 'Klasemen' }}</h2>
        <p class="mt-2 text-sm leading-relaxed text-slate-600">Klasemen mengikuti proyeksi resmi yang tersedia untuk kategori ini.</p>
    </header>

    @if ($groups->isNotEmpty())
        <form method="GET" action="{{ request()->url() }}" class="mt-5 flex flex-col gap-3 rounded-2xl border border-slate-200/80 bg-white p-4 sm:flex-row sm:items-end sm:justify-between">
            <input type="hidden" name="category" value="{{ $category->slug }}">
            <div class="w-full sm:max-w-sm">
                <label for="standing-group" class="mb-2 block text-sm font-bold text-[#172033]">Grup</label>
                <select id="standing-group" name="group" class="min-h-11 w-full rounded-xl border border-slate-300 bg-white px-3 text-sm text-[#172033] focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[#293B91]">
                    <option value="">Semua grup</option>
                    @foreach ($groups as $group)
                        <option value="{{ $group->getKey() }}" @selected($selectedGroupId === $group->getKey())>{{ $group->name }}</option>
                    @endforeach
                </select>
            </div>
            <button type="submit" class="inline-flex min-h-11 items-center justify-center rounded-full bg-[#293B91] px-5 text-sm font-bold text-white hover:bg-[#1E2A68] focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[#293B91]">Lihat klasemen</button>
        </form>

        <div class="mt-5 space-y-8">
            @foreach ($groupStandings as $groupStanding)
                <section aria-labelledby="standing-group-{{ $groupStanding['group']->getKey() }}">
                    <h3 id="standing-group-{{ $groupStanding['group']->getKey() }}" class="text-xl font-extrabold text-[#172033]">{{ $groupStanding['group']->name }}</h3>
                    @include('competitions.partials.standings-table', ['standings' => $groupStanding['standings']])
                </section>
            @endforeach
        </div>
    @else
        @include('competitions.partials.standings-table', ['standings' => $standings])
    @endif
</div>
