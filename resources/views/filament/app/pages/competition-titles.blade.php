@php
    use Filament\Support\Icons\Heroicon;

    $medals = [
        1 => ['name' => 'Emas', 'card' => 'border-amber-300 from-amber-50', 'badge' => 'bg-amber-100 text-amber-900', 'icon' => 'text-amber-500'],
        2 => ['name' => 'Perak', 'card' => 'border-slate-300 from-slate-100', 'badge' => 'bg-slate-200 text-slate-800', 'icon' => 'text-slate-400'],
        3 => ['name' => 'Perunggu', 'card' => 'border-orange-300 from-orange-50', 'badge' => 'bg-orange-100 text-orange-900', 'icon' => 'text-orange-700'],
    ];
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
        <dl class="grid grid-cols-3 gap-3 sm:gap-4">
            @foreach ($placeCounts as $place => $count)
                <div @class(['rounded-2xl border bg-gradient-to-b to-white p-4 text-center sm:p-5', $medals[$place]['card']])>
                    <dt class="text-xs font-bold uppercase tracking-wide text-slate-600">Juara {{ $place }}</dt>
                    <dd class="mt-1 text-3xl font-extrabold tabular-nums text-[#172033]" data-place-count="{{ $place }}">{{ $count }}</dd>
                </div>
            @endforeach
        </dl>

        @foreach ($titlesByCompetition as $competitionTitles)
            <section class="flex flex-col gap-3">
                <h2 class="text-lg font-extrabold tracking-tight text-[#172033]">{{ $competitionTitles->first()['competitionName'] }}</h2>

                <ul class="grid grid-cols-1 gap-4 sm:grid-cols-2 xl:grid-cols-3">
                    @foreach ($competitionTitles as $title)
                        @php($isHighlighted = $title['entryId'] === $highlightedEntryId)

                        <li
                            @class([
                                'flex flex-col items-center gap-3 rounded-3xl border bg-gradient-to-b to-white p-6 text-center shadow-sm',
                                $medals[$title['place']]['card'],
                                'ring-4 ring-[#293B91]' => $isHighlighted,
                            ])
                            data-title-card="{{ $title['place'] }}"
                            @if ($isHighlighted)
                                data-highlighted
                                x-data
                                x-init="$el.scrollIntoView({ behavior: 'smooth', block: 'center' })"
                            @endif
                        >
                            <x-filament::icon :icon="Heroicon::Trophy" @class(['size-12', $medals[$title['place']]['icon']]) />

                            <p @class(['rounded-full px-3 py-1 text-xs font-extrabold uppercase tracking-wide', $medals[$title['place']]['badge']])>
                                {{ $medals[$title['place']]['name'] }} · Juara {{ $title['place'] }}
                            </p>

                            <div>
                                <p class="text-base font-extrabold leading-tight text-[#172033]">{{ $title['teamName'] }}</p>
                                <p class="mt-1 text-sm font-semibold text-slate-600">{{ $title['categoryName'] }}</p>
                                <p class="mt-1 text-xs text-slate-500">Selesai {{ $title['finishedOn'] }}</p>
                            </div>

                            @if ($title['competitionUrl'] !== null)
                                <x-filament::button tag="a" color="gray" size="sm" class="mt-auto" :href="$title['competitionUrl']" target="_blank">
                                    Lihat kompetisi
                                </x-filament::button>
                            @endif
                        </li>
                    @endforeach
                </ul>
            </section>
        @endforeach
    @endif
</x-filament-panels::page>
