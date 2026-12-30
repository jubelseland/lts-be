@php
    use Filament\Support\Icons\Heroicon;

    $medals = [
        1 => [
            'name' => 'Emas',
            'medal' => 'from-amber-200 via-amber-400 to-yellow-600 shadow-amber-500/40',
            'accent' => 'from-amber-300 via-yellow-400 to-amber-500',
            'badge' => 'bg-amber-50 text-amber-800 ring-amber-200',
            'glow' => 'text-amber-400',
            'step' => 'h-20',
        ],
        2 => [
            'name' => 'Perak',
            'medal' => 'from-slate-100 via-slate-300 to-slate-500 shadow-slate-500/40',
            'accent' => 'from-slate-200 via-slate-300 to-slate-400',
            'badge' => 'bg-slate-100 text-slate-700 ring-slate-200',
            'glow' => 'text-slate-400',
            'step' => 'h-16',
        ],
        3 => [
            'name' => 'Perunggu',
            'medal' => 'from-orange-200 via-orange-500 to-amber-800 shadow-orange-600/40',
            'accent' => 'from-orange-300 via-orange-500 to-amber-700',
            'badge' => 'bg-orange-50 text-orange-800 ring-orange-200',
            'glow' => 'text-orange-400',
            'step' => 'h-14',
        ],
    ];

    $totalTitles = array_sum($placeCounts);
    $competitionCount = $titles->unique('competitionId')->count();
@endphp

<x-filament-panels::page>
    @if ($titles->isEmpty())
        <x-filament::empty-state
            heading="Belum ada gelar juara"
            description="Gelar muncul di sini setelah tim SSB Anda meraih juara 1, 2, atau 3 dan hasil kelompok usianya sudah resmi."
            :icon="Heroicon::OutlinedTrophy"
        >
            @if ($availableCompetitionsUrl !== null)
                <x-slot name="footer">
                    <x-filament::button tag="a" :href="$availableCompetitionsUrl">Lihat kompetisi tersedia</x-filament::button>
                </x-slot>
            @endif
        </x-filament::empty-state>
    @else
        <div class="flex flex-col gap-6">
            <section class="relative isolate overflow-hidden rounded-3xl bg-linear-to-br from-[#293B91] via-[#24347f] to-[#1E2A68] px-6 pt-6 text-white shadow-lg shadow-[#1E2A68]/20 sm:px-8">
                <div class="pointer-events-none absolute -top-28 -right-20 -z-10 size-80 rounded-full bg-amber-400/25 blur-3xl"></div>
                <div class="pointer-events-none absolute inset-0 -z-10 bg-[radial-gradient(circle_at_1px_1px,rgb(255_255_255/0.08)_1px,transparent_0)] bg-size-[22px_22px]"></div>

                <div class="grid items-end gap-6 md:grid-cols-[1fr_auto]">
                    <div class="md:self-center md:pb-6">
                        <p class="inline-flex items-center gap-2 rounded-full bg-white/10 px-3 py-1 text-xs font-bold tracking-widest text-amber-200 uppercase ring-1 ring-white/15">
                            <x-filament::icon :icon="Heroicon::Trophy" class="size-4" />
                            Lemari Piala
                        </p>

                        <p class="mt-3 flex items-baseline gap-3">
                            <span class="text-5xl font-black tracking-tight tabular-nums">{{ $totalTitles }}</span>
                            <span class="text-lg font-bold text-white/85">gelar juara</span>
                        </p>

                        <p class="mt-1 text-sm text-white/70">
                            Diraih tim SSB Anda di {{ $competitionCount }} kompetisi Liga TopSkor.
                        </p>
                    </div>

                    <ul class="flex items-end justify-center gap-2" aria-label="Jumlah gelar per peringkat">
                        @foreach ([2, 1, 3] as $place)
                            <li class="flex w-24 flex-col items-center sm:w-28">
                                <span @class([
                                    'grid place-items-center rounded-full bg-linear-to-br shadow-lg ring-4 ring-white/15',
                                    $medals[$place]['medal'],
                                    $place === 1 ? 'size-11' : 'size-9',
                                ])>
                                    <x-filament::icon :icon="Heroicon::Trophy" @class(['text-white drop-shadow', $place === 1 ? 'size-6' : 'size-4']) />
                                </span>

                                <div @class([
                                    'mt-2 flex w-full flex-col items-center justify-center rounded-t-2xl ring-1 ring-white/15',
                                    $medals[$place]['step'],
                                    $place === 1 ? 'bg-white/15' : 'bg-white/10',
                                ])>
                                    <span class="text-2xl leading-none font-black tabular-nums" data-place-count="{{ $place }}">{{ $placeCounts[$place] }}</span>
                                    <span class="mt-1 text-[11px] font-bold tracking-wider text-white/70 uppercase">Juara {{ $place }}</span>
                                </div>
                            </li>
                        @endforeach
                    </ul>
                </div>
            </section>

            <ul class="grid grid-cols-[repeat(auto-fill,minmax(min(100%,17rem),1fr))] gap-4">
                @foreach ($titles as $title)
                    @php($isHighlighted = $title['entryId'] === $highlightedEntryId)
                    @php($medal = $medals[$title['place']])

                    <li
                        @class([
                            'group relative isolate flex flex-col overflow-hidden rounded-2xl border border-slate-200/80 bg-white shadow-sm transition duration-300 hover:-translate-y-0.5 hover:shadow-lg hover:shadow-slate-900/5',
                            'ring-2 ring-[#293B91] ring-offset-2' => $isHighlighted,
                        ])
                        data-title-card="{{ $title['place'] }}"
                        @if ($isHighlighted)
                            data-highlighted
                            x-data
                            x-init="$el.scrollIntoView({ behavior: 'smooth', block: 'center' })"
                        @endif
                    >
                        <div @class(['h-1.5 bg-linear-to-r', $medal['accent']])></div>

                        <x-filament::icon
                            :icon="Heroicon::Trophy"
                            @class(['pointer-events-none absolute -top-3 -right-5 -z-10 size-28 rotate-12 opacity-[0.07] transition duration-500 group-hover:rotate-6 group-hover:opacity-[0.12]', $medal['glow']])
                        />

                        <div class="flex flex-1 flex-col gap-4 p-5">
                            <div class="flex items-center gap-3">
                                <span @class([
                                    'grid size-11 shrink-0 place-items-center rounded-full bg-linear-to-br text-lg font-black text-white shadow-md',
                                    $medal['medal'],
                                ])>
                                    {{ $title['place'] }}
                                </span>

                                <div class="flex flex-wrap items-center gap-1.5">
                                    <p @class(['rounded-full px-2.5 py-0.5 text-[11px] font-extrabold tracking-wider uppercase ring-1', $medal['badge']])>
                                        Juara {{ $title['place'] }} · {{ $medal['name'] }}
                                    </p>

                                    @if ($isHighlighted)
                                        <p class="inline-flex items-center gap-1 rounded-full bg-[#293B91] px-2.5 py-0.5 text-[11px] font-bold tracking-wide text-white uppercase">
                                            <x-filament::icon :icon="Heroicon::Sparkles" class="size-3" />
                                            Gelar baru
                                        </p>
                                    @endif
                                </div>
                            </div>

                            <div class="flex-1">
                                <h2 class="line-clamp-2 text-base leading-snug font-extrabold tracking-tight text-[#172033]" title="{{ $title['competitionName'] }}">{{ $title['competitionName'] }}</h2>
                                <p class="mt-1 truncate text-sm font-semibold text-[#293B91]">{{ $title['teamName'] }}</p>
                            </div>

                            <dl class="flex flex-wrap items-center gap-x-4 gap-y-1 border-t border-slate-100 pt-3 text-xs font-semibold text-slate-600">
                                <div class="flex items-center gap-1.5">
                                    <dt>
                                        <x-filament::icon :icon="Heroicon::OutlinedUserGroup" class="size-4 text-slate-400" />
                                        <span class="sr-only">Kelompok</span>
                                    </dt>
                                    <dd>{{ $title['categoryName'] }}</dd>
                                </div>

                                <div class="flex items-center gap-1.5">
                                    <dt>
                                        <x-filament::icon :icon="Heroicon::OutlinedCalendarDays" class="size-4 text-slate-400" />
                                        <span class="sr-only">Selesai</span>
                                    </dt>
                                    <dd>{{ $title['finishedOn'] }}</dd>
                                </div>
                            </dl>

                            @if ($title['competitionUrl'] !== null)
                                <a
                                    href="{{ $title['competitionUrl'] }}"
                                    target="_blank"
                                    rel="noopener"
                                    class="inline-flex items-center justify-center gap-2 rounded-xl border border-slate-200 bg-white px-4 py-2 text-sm font-bold text-[#293B91] transition hover:border-[#293B91] hover:bg-[#293B91] hover:text-white focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[#293B91]"
                                >
                                    Lihat kompetisi
                                    <x-filament::icon :icon="Heroicon::ArrowUpRight" class="size-4" />
                                </a>
                            @endif
                        </div>
                    </li>
                @endforeach
            </ul>
        </div>
    @endif
</x-filament-panels::page>
