<div>
    <header class="max-w-3xl">
        <h2 class="mt-1 text-2xl font-extrabold text-[#172033]">{{ $category->format()?->bracketTabLabel() ?? 'Bagan' }}</h2>
        <p class="mt-2 text-sm leading-relaxed text-slate-600">Pemenang setiap pertandingan maju ke babak berikutnya sampai final.</p>
    </header>

    @if ($bracket === null)
        <p class="mt-5 rounded-2xl border border-dashed border-slate-300 bg-white px-5 py-7 text-sm leading-relaxed text-slate-600">{{ match ($category->format()) {
            \App\Enums\CompetitionCategoryFormat::GroupKnockout => 'Fase knockout dimulai setelah fase grup selesai dan penyelenggara mengunci bagan.',
            \App\Enums\CompetitionCategoryFormat::LeaguePlayoff => 'Playoff dimulai setelah fase liga selesai dan penyelenggara mengunci bagan.',
            default => 'Bagan belum diumumkan. Bagan tampil setelah penyelenggara mengunci susunan pertandingan.',
        } }}</p>
    @else
        @php
            $thirdPlaceTie = $bracket->ties->first(fn ($tie): bool => $tie->round->kind === \App\Enums\CompetitionRoundKind::Placement);
            $rounds = $bracket->ties
                ->filter(fn ($tie): bool => $tie->round->kind === \App\Enums\CompetitionRoundKind::Knockout)
                ->sortBy(fn ($tie): string => sprintf('%03d-%05d', $tie->round->sort_order, $tie->tie_number))
                ->groupBy(fn ($tie): string => (string) $tie->competition_round_id)
                ->values();
            $roundCount = $rounds->count();
            $finalTie = $rounds->last()?->first();
            $championEntry = $finalTie === null || $finalTie->winner_entry_id === null
                ? null
                : collect([$finalTie->homeEntry, $finalTie->awayEntry])->first(fn ($entry): bool => $entry?->getKey() === $finalTie->winner_entry_id);
            $thirdPlaceWinner = $thirdPlaceTie === null || $thirdPlaceTie->winner_entry_id === null
                ? null
                : collect([$thirdPlaceTie->homeEntry, $thirdPlaceTie->awayEntry])->first(fn ($entry): bool => $entry?->getKey() === $thirdPlaceTie->winner_entry_id);
        @endphp

        <div class="mt-6 overflow-x-auto pb-4" tabindex="0" role="region" aria-label="Bagan pertandingan, geser untuk melihat babak berikutnya">
            <div class="flex min-w-max gap-10">
                @foreach ($rounds as $roundIndex => $ties)
                    @php
                        $nextCount = $rounds->get($roundIndex + 1)?->count();
                        $connector = match (true) {
                            $nextCount === null => 'trophy',
                            $ties->count() === $nextCount * 2 => 'join',
                            $ties->count() === $nextCount => 'stub',
                            default => 'none',
                        };
                        $previousCount = $roundIndex > 0 ? $rounds->get($roundIndex - 1)->count() : null;
                        $hasIncoming = $previousCount !== null && in_array($previousCount, [$ties->count(), $ties->count() * 2], true);
                    @endphp
                    <section class="flex w-60 shrink-0 flex-col" aria-labelledby="bracket-round-{{ $ties->first()->competition_round_id }}">
                        <h3 id="bracket-round-{{ $ties->first()->competition_round_id }}" class="rounded-full bg-[#E8EEFF] px-4 py-2 text-center text-xs font-extrabold uppercase tracking-wide text-[#293B91]">{{ $ties->first()->round->name }}</h3>
                        <ol class="mt-3 flex grow flex-col">
                            @foreach ($ties as $slotIndex => $tie)
                                @include('competitions.partials.bracket-tie', [
                                    'tie' => $tie,
                                    'connector' => $connector,
                                    'hasIncoming' => $hasIncoming,
                                    'slotIndex' => $slotIndex,
                                ])
                            @endforeach
                        </ol>
                    </section>
                @endforeach

                @if ($roundCount > 0)
                    <section class="flex w-52 shrink-0 flex-col" aria-labelledby="bracket-champion-heading">
                        <h3 id="bracket-champion-heading" class="rounded-full bg-amber-100 px-4 py-2 text-center text-xs font-extrabold uppercase tracking-wide text-amber-800">Juara</h3>
                        <div class="mt-3 flex grow items-center py-2">
                            <div class="relative w-full">
                                <span aria-hidden="true" class="absolute -left-5 top-1/2 h-0.5 w-5 -translate-y-1/2 {{ $championEntry !== null ? 'bg-amber-500' : 'bg-slate-300' }}"></span>
                                <div @class([
                                    'flex flex-col items-center rounded-2xl border px-4 py-5 text-center shadow-sm',
                                    'border-amber-300 bg-gradient-to-b from-amber-50 to-white' => $championEntry !== null,
                                    'border-dashed border-slate-300 bg-white' => $championEntry === null,
                                ])>
                                    <svg viewBox="0 0 64 64" role="img" aria-label="Piala juara" @class(['size-16', 'text-amber-500' => $championEntry !== null, 'text-slate-300' => $championEntry === null])>
                                        <path fill="currentColor" d="M18 6h28v4h10a2 2 0 0 1 2 2v4c0 8-5.5 14-13.2 15.6A16 16 0 0 1 35 38.8V46h8a2 2 0 0 1 2 2v4h3a2 2 0 0 1 2 2v4H14v-4a2 2 0 0 1 2-2h3v-4a2 2 0 0 1 2-2h8v-7.2a16 16 0 0 1-9.8-9.2C9.5 30 4 24 4 16v-4a2 2 0 0 1 2-2h12V6Zm-8 8v2c0 5.2 3.2 9.2 8.2 10.9A27 27 0 0 1 18 22v-8h-8Zm44 0h-8v8c0 1.7-.1 3.4-.2 4.9C50.8 25.2 54 21.2 54 16v-2Z"/>
                                    </svg>
                                    @if ($championEntry !== null)
                                        <p class="mt-3 text-base font-extrabold leading-tight text-[#172033]">{{ $championEntry->tournamentTeam?->name ?? $championEntry->display_name }}</p>
                                        <p class="mt-1 text-xs text-slate-500">{{ $championEntry->tenant?->name }}</p>
                                        <p class="mt-3 rounded-full bg-amber-500 px-3 py-1 text-xs font-extrabold uppercase tracking-wide text-white">Juara {{ $category->name }}</p>
                                    @else
                                        <p class="mt-3 text-sm font-semibold text-slate-500">Juara ditentukan di final</p>
                                    @endif
                                </div>
                            </div>
                        </div>
                    </section>
                @endif
            </div>
        </div>

        @if ($thirdPlaceTie)
            <section id="bracket-third-place" class="mt-6 w-60" aria-labelledby="bracket-third-place-heading">
                <h3 id="bracket-third-place-heading" class="flex items-center justify-center gap-2 rounded-full bg-orange-100 px-4 py-2 text-center text-xs font-extrabold uppercase tracking-wide text-orange-800">
                    <svg viewBox="0 0 24 24" aria-hidden="true" class="size-4"><circle cx="12" cy="15" r="6" fill="currentColor"/><path fill="currentColor" d="M7 2h4l1 6-3 1-2-7Zm6 0h4l-2 7-3-1 1-6Z" opacity=".55"/></svg>
                    {{ $thirdPlaceTie->round->name }}
                </h3>
                <ol class="mt-3 flex flex-col">
                    @include('competitions.partials.bracket-tie', ['tie' => $thirdPlaceTie, 'connector' => 'none', 'hasIncoming' => false, 'slotIndex' => 0])
                </ol>
                @if ($thirdPlaceWinner !== null)
                    <p class="mt-1 text-center text-xs font-bold text-orange-800">Juara 3: {{ $thirdPlaceWinner->tournamentTeam?->name ?? $thirdPlaceWinner->display_name }}</p>
                @endif
            </section>
        @endif
    @endif
</div>
