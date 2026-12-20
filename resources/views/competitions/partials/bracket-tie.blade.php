@php
    $connector = $connector ?? 'none';
    $hasIncoming = $hasIncoming ?? false;
    $slotIndex = $slotIndex ?? 0;
    $legs = $tie->matches->sortBy('leg_number');
    $hasWinner = $tie->winner_entry_id !== null;
    $lineColor = $hasWinner ? 'bg-[#293B91]' : 'bg-slate-300';
    $sides = [
        ['entry' => $tie->homeEntry, 'bye' => $tie->home_bye, 'isHome' => true],
        ['entry' => $tie->awayEntry, 'bye' => $tie->away_bye, 'isHome' => false],
    ];
@endphp
<li class="relative flex flex-1 items-center py-2">
    @if ($hasIncoming)
        <span aria-hidden="true" class="absolute -left-5 top-1/2 h-0.5 w-5 -translate-y-1/2 {{ $hasWinner ? 'bg-[#293B91]' : 'bg-slate-300' }}"></span>
    @endif
    @if ($connector !== 'none')
        <span aria-hidden="true" class="absolute -right-5 top-1/2 h-0.5 w-5 -translate-y-1/2 {{ $lineColor }}"></span>
    @endif
    @if ($connector === 'join')
        <span aria-hidden="true" @class([
            'absolute -right-[21px] w-0.5',
            $lineColor,
            'bottom-0 top-1/2' => $slotIndex % 2 === 0,
            'bottom-1/2 top-0' => $slotIndex % 2 === 1,
        ])></span>
    @endif

    <div class="w-full overflow-hidden rounded-2xl border border-slate-200/80 bg-white shadow-sm">
        @foreach ($sides as $side)
            @php
                $entry = $side['entry'];
                $isWinner = $entry !== null && $tie->winner_entry_id === $entry->getKey();
                $isLoser = $entry !== null && $hasWinner && ! $isWinner;
                $scores = $legs
                    ->filter(fn ($match): bool => $match->result?->status === \App\Enums\MatchResultStatus::Confirmed)
                    ->map(function ($match) use ($tie, $side): string {
                        $sideIsMatchHome = ($match->home_entry_id === $tie->home_entry_id) === $side['isHome'];
                        $score = $sideIsMatchHome ? $match->result->home_score : $match->result->away_score;
                        $penalty = $sideIsMatchHome ? $match->result->home_penalty_score : $match->result->away_penalty_score;

                        return $penalty === null ? (string) $score : $score . ' (pen ' . $penalty . ')';
                    });
            @endphp
            <div @class([
                'flex min-h-12 items-center justify-between gap-3 border-l-4 px-3 py-2',
                'border-t border-t-slate-100' => ! $side['isHome'],
                'border-l-[#293B91] bg-[#E8EEFF]' => $isWinner,
                'border-l-transparent' => ! $isWinner,
            ])>
                <span class="min-w-0">
                    @if ($entry !== null)
                        <span @class(['block truncate text-sm', 'font-extrabold text-[#172033]' => $isWinner, 'font-semibold text-[#172033]' => ! $isWinner && ! $isLoser, 'font-semibold text-slate-500' => $isLoser])>
                            {{ $entry->tournamentTeam?->name ?? $entry->display_name }}@if ($isWinner) <span aria-label="pemenang">✓</span>@endif
                        </span>
                        <span class="block truncate text-xs text-slate-500">{{ $entry->tenant?->name }}</span>
                    @elseif ($side['bye'])
                        <span class="block text-sm italic text-slate-500">Lolos langsung</span>
                    @else
                        <span class="block text-sm italic text-slate-400">Menunggu hasil</span>
                    @endif
                </span>
                @if ($scores->isNotEmpty())
                    <span @class(['shrink-0 rounded-lg px-2 py-1 text-sm font-extrabold tabular-nums', 'bg-[#293B91] text-white' => $isWinner, 'bg-slate-100 text-slate-600' => ! $isWinner])>{{ $scores->implode(' · ') }}</span>
                @endif
            </div>
        @endforeach
    </div>
</li>
