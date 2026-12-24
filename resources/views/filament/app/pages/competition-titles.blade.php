@php
    use Filament\Support\Icons\Heroicon;

    $medals = [
        1 => [
            'name' => 'Emas',
            'medal' => 'from-amber-200 via-amber-400 to-yellow-600 shadow-amber-500/40',
            'accent' => 'from-amber-300 via-yellow-400 to-amber-500',
            'badge' => 'bg-amber-50 text-amber-800 ring-amber-200',
            'glow' => 'text-amber-400',
            'step' => 'h-32 sm:h-36',
        ],
        2 => [
            'name' => 'Perak',
            'medal' => 'from-slate-100 via-slate-300 to-slate-500 shadow-slate-500/40',
            'accent' => 'from-slate-200 via-slate-300 to-slate-400',
            'badge' => 'bg-slate-100 text-slate-700 ring-slate-200',
            'glow' => 'text-slate-400',
            'step' => 'h-24 sm:h-28',
        ],
        3 => [
            'name' => 'Perunggu',
            'medal' => 'from-orange-200 via-orange-500 to-amber-800 shadow-orange-600/40',
            'accent' => 'from-orange-300 via-orange-500 to-amber-700',
            'badge' => 'bg-orange-50 text-orange-800 ring-orange-200',
            'glow' => 'text-orange-400',
            'step' => 'h-20 sm:h-24',
        ],
    ];

    $totalTitles = array_sum($placeCounts);
    $competitionCount = $titlesByCompetition->count();
@endphp

<x-filament-panels::page>
    @if ($titlesByCompetition->isEmpty())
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
        <div class="flex flex-col gap-10">
            <section class="relative isolate overflow-hidden rounded-3xl bg-linear-to-br from-[#293B91] via-[#24347f] to-[#1E2A68] px-6 pt-7 text-white shadow-xl shadow-[#1E2A68]/20 sm:px-10 sm:pt-9">
                <div class="pointer-events-none absolute -top-28 -right-20 -z-10 size-80 rounded-full bg-amber-400/25 blur-3xl"></div>
                <div class="pointer-events-none absolute -bottom-32 -left-16 -z-10 size-80 rounded-full bg-sky-400/15 blur-3xl"></div>
                <div class="pointer-events-none absolute inset-0 -z-10 bg-[radial-gradient(circle_at_1px_1px,rgb(255_255_255/0.08)_1px,transparent_0)] bg-size-[22px_22px]"></div>

                <div class="grid items-end gap-8 lg:grid-cols-[1fr_auto] lg:gap-12">
                    <div class="pb-7 sm:pb-9">
                        <p class="inline-flex items-center gap-2 rounded-full bg-white/10 px-3 py-1 text-xs font-bold tracking-widest text-amber-200 uppercase ring-1 ring-white/15">
                            <x-filament::icon :icon="Heroicon::Trophy" class="size-4" />
                            Lemari Piala
                        </p>

                        <p class="mt-5 flex items-baseline gap-3">
                            <span class="text-6xl font-black tracking-tight tabular-nums sm:text-7xl">{{ $totalTitles }}</span>
                            <span class="text-lg font-bold text-white/80">gelar juara</span>
                        </p>

                        <p class="mt-2 max-w-md text-sm leading-relaxed text-white/70 sm:text-base">
                            Diraih tim SSB Anda di {{ $competitionCount }} kompetisi Liga TopSkor. Terus berlatih, podium berikutnya menanti!
                        </p>
                    </div>

                    <ul class="flex items-end justify-center gap-2 sm:gap-3" aria-label="Jumlah gelar per peringkat">
                        @foreach ([2, 1, 3] as $place)
                            <li class="flex w-24 flex-col items-center sm:w-32">
                                <span @class([
                                    'grid place-items-center rounded-full bg-linear-to-br shadow-lg ring-4 ring-white/15',
                                    $medals[$place]['medal'],
                                    $place === 1 ? 'size-14' : 'size-11',
                                ])>
                                    <x-filament::icon :icon="Heroicon::Trophy" @class(['text-white drop-shadow', $place === 1 ? 'size-7' : 'size-5']) />
                                </span>

                                <div @class([
                                    'mt-3 flex w-full flex-col items-center justify-start rounded-t-2xl bg-white/10 pt-3 ring-1 ring-white/15 backdrop-blur-sm',
                                    $medals[$place]['step'],
                                    'bg-white/15' => $place === 1,
                                ])>
                                    <span class="text-2xl font-black tabular-nums sm:text-3xl" data-place-count="{{ $place }}">{{ $placeCounts[$place] }}</span>
                                    <span class="mt-0.5 text-[11px] font-bold tracking-wider text-white/70 uppercase">Juara {{ $place }}</span>
                                </div>
                            </li>
                        @endforeach
                    </ul>
                </div>
            </section>

            @foreach ($titlesByCompetition as $competitionTitles)
                <section class="flex flex-col gap-5">
                    <div class="flex items-center gap-3">
                        <span class="grid size-11 shrink-0 place-items-center rounded-2xl bg-[#293B91]/10 text-[#293B91]">
                            <x-filament::icon :icon="Heroicon::OutlinedTrophy" class="size-6" />
                        </span>

                        <div class="min-w-0">
                            <h2 class="truncate text-lg font-extrabold tracking-tight text-[#172033]">{{ $competitionTitles->first()['competitionName'] }}</h2>
                            <p class="text-sm font-medium text-slate-500">{{ $competitionTitles->count() }} gelar diraih</p>
                        </div>

                        <div class="hidden h-px flex-1 bg-linear-to-r from-slate-200 to-transparent sm:block"></div>
                    </div>

                    <ul class="grid grid-cols-1 gap-5 sm:grid-cols-2 xl:grid-cols-3">
                        @foreach ($competitionTitles as $title)
                            @php($isHighlighted = $title['entryId'] === $highlightedEntryId)
                            @php($medal = $medals[$title['place']])

                            <li
                                @class([
                                    'group relative isolate flex flex-col overflow-hidden rounded-3xl border border-slate-200/80 bg-white shadow-sm transition duration-300 hover:-translate-y-1 hover:shadow-xl hover:shadow-slate-900/5',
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
                                    @class(['pointer-events-none absolute -top-4 -right-6 -z-10 size-36 rotate-12 opacity-[0.05] transition duration-500 group-hover:rotate-6 group-hover:opacity-[0.1]', $medal['glow']])
                                />

                                @if ($isHighlighted)
                                    <span class="absolute top-5 right-5 inline-flex items-center gap-1 rounded-full bg-[#293B91] px-2.5 py-1 text-[11px] font-bold tracking-wide text-white uppercase shadow-sm">
                                        <x-filament::icon :icon="Heroicon::Sparkles" class="size-3.5" />
                                        Gelar baru
                                    </span>
                                @endif

                                <div class="flex flex-1 flex-col gap-5 p-6">
                                    <div class="flex items-center gap-4">
                                        <span @class([
                                            'relative grid size-16 shrink-0 place-items-center rounded-full bg-linear-to-br shadow-lg ring-4 ring-white',
                                            $medal['medal'],
                                        ])>
                                            <span class="absolute inset-1.5 rounded-full border border-white/50"></span>
                                            <span class="text-2xl font-black text-white drop-shadow-sm">{{ $title['place'] }}</span>
                                        </span>

                                        <div class="min-w-0">
                                            <p @class(['inline-flex rounded-full px-2.5 py-0.5 text-[11px] font-extrabold tracking-wider uppercase ring-1', $medal['badge']])>
                                                Juara {{ $title['place'] }} · {{ $medal['name'] }}
                                            </p>
                                            <p class="mt-1.5 text-lg leading-tight font-extrabold text-[#172033]">{{ $title['teamName'] }}</p>
                                        </div>
                                    </div>

                                    <dl class="grid grid-cols-2 gap-2 text-sm">
                                        <div class="rounded-2xl bg-slate-50 px-3 py-2.5 ring-1 ring-slate-100">
                                            <dt class="flex items-center gap-1.5 text-[11px] font-semibold tracking-wide text-slate-500 uppercase">
                                                <x-filament::icon :icon="Heroicon::OutlinedUserGroup" class="size-3.5" />
                                                Kelompok
                                            </dt>
                                            <dd class="mt-0.5 truncate font-bold text-[#172033]">{{ $title['categoryName'] }}</dd>
                                        </div>

                                        <div class="rounded-2xl bg-slate-50 px-3 py-2.5 ring-1 ring-slate-100">
                                            <dt class="flex items-center gap-1.5 text-[11px] font-semibold tracking-wide text-slate-500 uppercase">
                                                <x-filament::icon :icon="Heroicon::OutlinedCalendarDays" class="size-3.5" />
                                                Selesai
                                            </dt>
                                            <dd class="mt-0.5 truncate font-bold text-[#172033]">{{ $title['finishedOn'] }}</dd>
                                        </div>
                                    </dl>

                                    @if ($title['competitionUrl'] !== null)
                                        <a
                                            href="{{ $title['competitionUrl'] }}"
                                            target="_blank"
                                            rel="noopener"
                                            class="mt-auto inline-flex items-center justify-center gap-2 rounded-2xl border border-slate-200 bg-white px-4 py-2.5 text-sm font-bold text-[#293B91] transition hover:border-[#293B91] hover:bg-[#293B91] hover:text-white focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[#293B91]"
                                        >
                                            Lihat kompetisi
                                            <x-filament::icon :icon="Heroicon::ArrowUpRight" class="size-4 transition group-hover:translate-x-0.5 group-hover:-translate-y-0.5" />
                                        </a>
                                    @endif
                                </div>
                            </li>
                        @endforeach
                    </ul>
                </section>
            @endforeach
        </div>
    @endif
</x-filament-panels::page>
