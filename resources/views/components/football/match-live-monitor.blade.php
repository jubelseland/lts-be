@props(['snapshot', 'liveUrl'])

<section
    x-data="matchLiveSnapshot(@js($liveUrl), @js($snapshot))"
    x-init="start()"
    data-live-url="{{ $liveUrl }}"
    class="overflow-hidden rounded-2xl border border-slate-200/80 bg-white shadow-sm"
    aria-labelledby="live-match-heading"
>
    <div class="flex flex-wrap items-start justify-between gap-3 border-b border-slate-100 px-4 py-4 sm:px-6">
        <div class="min-w-0">
            <p class="text-sm font-bold text-[#293B91]" x-text="snapshot.competition.name">{{ $snapshot['competition']['name'] }}</p>
            <p class="mt-1 text-sm text-slate-600">
                <span x-text="snapshot.competition.category">{{ $snapshot['competition']['category'] }}</span>
                @if ($snapshot['competition']['stage']) <span> &middot; {{ $snapshot['competition']['stage'] }}</span> @endif
                <span> &middot; Match #<span x-text="snapshot.match.number">{{ $snapshot['match']['number'] }}</span></span>
            </p>
        </div>
        <span
            class="inline-flex min-h-7 items-center rounded-full border border-slate-200 bg-slate-100 px-3 py-1 text-xs font-bold text-slate-700"
            :class="{
                'border-red-200 bg-red-50 text-red-800': snapshot.match.status === 'live',
                'border-blue-200 bg-blue-50 text-blue-800': snapshot.match.status === 'awaiting_result',
                'border-emerald-200 bg-emerald-50 text-emerald-800': snapshot.match.status === 'completed',
                'border-amber-200 bg-amber-50 text-amber-900': snapshot.match.status === 'postponed',
            }"
            x-text="snapshot.match.status_label"
        >{{ $snapshot['match']['status_label'] }}</span>
    </div>


    @php
        $winner = $snapshot['winner'] ?? null;
        $highlightTypes = ['goal', 'penalty_goal', 'own_goal', 'yellow_card', 'red_card', 'second_yellow_red'];
        $goalSuffix = fn (array $event): string => ! empty($event['is_own_goal']) ? ' (b.d.)' : (! empty($event['is_penalty_goal']) ? ' (P)' : '');
        $highlights = collect($snapshot['events'])
            ->filter(fn ($event): bool => in_array($event['type'], $highlightTypes, true) && ! empty($event['side']))
            ->groupBy(fn ($event): string => $event['side'] . '|' . $event['type'] . '|' . ($event['player_name'] ?? ''))
            ->map(fn ($group): array => [
                'side' => $group->first()['side'],
                'type' => $group->first()['type'],
                'player_name' => $group->first()['player_name'],
                'is_own_goal' => $group->first()['is_own_goal'],
                'label' => $group->map(fn ($event): string => $event['minute'] . "\u{2032}" . ($event['stoppage_minute'] ? '+' . $event['stoppage_minute'] : ''))->implode(', ') . $goalSuffix($group->first()),
            ])
            ->values();
        $iconBall = '<svg aria-hidden="true" viewBox="0 0 15 15" class="size-5"><circle cx="7.5" cy="7.5" r="7.2" fill="#fff"/><g fill="#0f172a" fill-opacity="0.92"><polygon points="7.5 5 9.87764129 6.72745751 8.96946313 9.52254249 6.03053687 9.52254249 5.12235871 6.72745751"/><path d="M 9.683,0.343 L 8.969,2.522 L 6.031,2.522 L 5.317,0.343 A 7.5,7.5 0 0 1 9.683,0.343 Z"/><path d="M 1.731,12.285 L 3.5,11 L 5.877,12.727 L 5.312,14.467 A 7.5,7.5 0 0 1 1.731,12.285 Z"/><path d="M 13.300,12.307 L 11.5,11 L 9.122,12.727 L 9.750,14.639 A 7.5,7.5 0 0 0 13.300,12.307 Z"/><path d="M 9.683,0.343 L 8.969,2.522 L 6.031,2.522 L 5.317,0.343 A 7.5,7.5 0 0 1 9.683,0.343 Z" transform="rotate(-80 7.5 7.5)"/><path d="M 9.683,0.343 L 8.969,2.522 L 6.031,2.522 L 5.317,0.343 A 7.5,7.5 0 0 1 9.683,0.343 Z" transform="rotate(80 7.5 7.5)"/></g><circle cx="7.5" cy="7.5" r="7.2" fill="none" stroke="#0f172a" stroke-width=".5"/></svg>';
        $iconYellow = '<svg aria-hidden="true" viewBox="0 0 24 24" class="size-5"><rect x="7" y="4" width="10" height="16" rx="1.8" fill="#FACC15" stroke="#A16207" stroke-width="1"/></svg>';
        $iconRed = '<svg aria-hidden="true" viewBox="0 0 24 24" class="size-5"><rect x="7" y="4" width="10" height="16" rx="1.8" fill="#DC2626" stroke="#7F1D1D" stroke-width="1"/></svg>';
        $iconSecondYellow = '<svg aria-hidden="true" viewBox="0 0 24 24" class="size-5"><rect x="4.5" y="5" width="9" height="14" rx="1.6" fill="#FACC15" stroke="#A16207" stroke-width="1"/><rect x="10.5" y="4" width="9" height="14" rx="1.6" fill="#DC2626" stroke="#7F1D1D" stroke-width="1"/></svg>';
        $iconGoalNet = '<svg aria-hidden="true" viewBox="0 0 24 24" class="size-5"><path d="M3 20V7h18v13" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linejoin="round"/><path d="M3 11h18M3 15h18M8 7v13M13 7v13M18 7v13" stroke="currentColor" stroke-width=".7" opacity=".45" fill="none"/><circle cx="12" cy="17" r="2.2" fill="#fff" stroke="currentColor" stroke-width="1.2"/></svg>';
        $eventIcon = fn (string $type): string => match ($type) {
            'yellow_card' => $iconYellow,
            'red_card' => $iconRed,
            'second_yellow_red' => $iconSecondYellow,
            default => $iconBall,
        };
        $eventTitle = fn (string $type): string => match ($type) {
            'yellow_card' => 'Kartu kuning',
            'red_card' => 'Kartu merah',
            'second_yellow_red' => 'Kartu kuning kedua (merah)',
            'own_goal' => 'Gol bunuh diri',
            'penalty_goal' => 'Gol penalti',
            default => 'Gol',
        };
        $penaltyRounds = $snapshot['penalty_rounds'] ?? [];
        $iconKickScored = '<svg aria-hidden="true" viewBox="0 0 20 20" class="size-5"><circle cx="10" cy="10" r="9" fill="#16a34a"/><path d="m6 10.5 2.5 2.5L14 7.5" fill="none" stroke="#fff" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/></svg>';
        $iconKickMissed = '<svg aria-hidden="true" viewBox="0 0 20 20" class="size-5"><circle cx="10" cy="10" r="9" fill="#dc2626"/><path d="m7 7 6 6M13 7l-6 6" fill="none" stroke="#fff" stroke-width="2" stroke-linecap="round"/></svg>';
        $minuteLabel = fn (array $event): string => $event['minute'] . "\u{2032}" . ($event['stoppage_minute'] ? '+' . $event['stoppage_minute'] : '');
    @endphp

    <div class="relative px-4 pb-2 pt-6 sm:px-8 sm:pt-8" data-fx="board">
        <div class="grid grid-cols-[minmax(0,1fr)_auto_minmax(0,1fr)] items-start gap-3 sm:gap-6">
            @foreach (['home', 'away'] as $side)
                @php
                    $other = $side === 'home' ? 'away' : 'home';
                    $teamName = $snapshot[$side]['name'];
                    $won = $winner === $side;
                    $lost = $winner === $other;
                @endphp
                <div data-fx="team" data-side="{{ $side }}" class="{{ $side === 'away' ? 'order-3' : 'order-1' }} flex min-w-0 flex-col items-center text-center">
                    @if (! empty($snapshot[$side]['logo']))
                        <img src="{{ $snapshot[$side]['logo'] }}" alt="Logo {{ $teamName }}" @class(['size-16 rounded-full border bg-white object-contain p-1.5 shadow-sm sm:size-24', 'border-slate-200' => ! $won, 'border-emerald-400 ring-4 ring-emerald-100' => $won, 'opacity-60' => $lost]) :class="{ 'opacity-60': snapshot.winner === '{{ $other }}' }">
                    @else
                        <span aria-hidden="true" @class(['flex size-16 items-center justify-center rounded-full border bg-slate-100 text-xl font-black text-slate-500 shadow-sm sm:size-24 sm:text-3xl', 'border-slate-200' => ! $won, 'border-emerald-400 ring-4 ring-emerald-100' => $won, 'opacity-60' => $lost]) :class="{ 'opacity-60': snapshot.winner === '{{ $other }}' }">{{ \Illuminate\Support\Str::of($teamName)->substr(0, 2)->upper() }}</span>
                    @endif
                    <p @class(['mt-3 break-words text-sm font-bold leading-snug sm:text-lg', 'text-[#172033]' => ! $lost, 'text-slate-500' => $lost]) :class="{ 'text-[#172033]': snapshot.winner !== '{{ $other }}', 'text-slate-500': snapshot.winner === '{{ $other }}' }" x-text="snapshot.{{ $side }}.name">{{ $teamName }}</p>
                    <span x-show="snapshot.winner === '{{ $side }}'" @style(['display: none' => ! $won]) class="mt-2 inline-flex items-center gap-1 rounded-full bg-emerald-100 px-2.5 py-0.5 text-xs font-extrabold uppercase tracking-wide text-emerald-800">
                        <svg aria-hidden="true" viewBox="0 0 20 20" fill="currentColor" class="size-3.5"><path fill-rule="evenodd" d="M10 18a8 8 0 100-16 8 8 0 000 16zm3.857-9.809a.75.75 0 00-1.214-.882l-3.483 4.79-1.88-1.88a.75.75 0 10-1.06 1.061l2.5 2.5a.75.75 0 001.137-.089l4-5.5z" clip-rule="evenodd"/></svg>
                        Pemenang
                    </span>
                </div>
                @if ($side === 'home')
                    <div data-fx="score" class="order-2 flex min-w-20 flex-col items-center text-center" aria-live="polite" aria-atomic="true">
                        <canvas data-fx-ball width="96" height="96" class="mb-1 size-16 cursor-pointer sm:size-20" aria-hidden="true"></canvas>
                        <p x-show="snapshot.score_state" @style(['display: none' => ! $snapshot['score_state']]) class="flex items-center gap-2 text-4xl font-black tabular-nums text-[#172033] sm:gap-3 sm:text-6xl">
                            <span data-fx="digit" @class(['text-slate-400' => $winner === 'away']) :class="{ 'text-slate-400': snapshot.winner === 'away' }" x-text="snapshot.home.score">{{ $snapshot['home']['score'] ?? '' }}</span>
                            <span class="text-2xl text-slate-300 sm:text-4xl">&ndash;</span>
                            <span data-fx="digit" @class(['text-slate-400' => $winner === 'home']) :class="{ 'text-slate-400': snapshot.winner === 'home' }" x-text="snapshot.away.score">{{ $snapshot['away']['score'] ?? '' }}</span>
                        </p>
                        <p x-show="!snapshot.score_state" @style(['display: none' => (bool) $snapshot['score_state']]) class="text-lg font-bold uppercase tracking-wider text-slate-400">vs</p>
                        <span x-show="snapshot.winner === 'draw'" @style(['display: none' => $winner !== 'draw']) class="mt-2 inline-flex rounded-full bg-slate-100 px-2.5 py-0.5 text-xs font-extrabold uppercase tracking-wide text-slate-600">Seri</span>
                    </div>
                @endif
            @endforeach
        </div>

        <div class="mt-4 text-center">
            <p x-show="snapshot.score_label" @style(['display: none' => ! $snapshot['score_label']]) class="text-sm font-bold" :class="snapshot.score_state === 'official' ? 'text-emerald-800' : 'text-amber-800'" x-text="snapshot.score_label">{{ $snapshot['score_label'] }}</p>
            <p x-show="snapshot.walkover" @style(['display: none' => empty($snapshot['walkover'])]) class="mx-auto mt-2 inline-flex rounded-full bg-rose-50 px-4 py-1.5 text-sm font-bold text-rose-800" x-text="snapshot.walkover">{{ $snapshot['walkover'] ?? '' }}</p>
            <p x-show="snapshot.penalties" @style(['display: none' => ! $snapshot['penalties']]) class="mx-auto mt-2 inline-flex flex-wrap items-center justify-center gap-x-2 gap-y-1 rounded-full bg-slate-100 px-4 py-1.5 text-sm font-semibold text-slate-700">
                {!! $iconGoalNet !!}
                <span x-show="snapshot.winner === 'home' || snapshot.winner === 'away'" @style(['display: none' => ! in_array($winner, ['home', 'away'], true)])><span class="font-bold text-emerald-800" x-text="snapshot.winner === 'home' ? snapshot.home.name : snapshot.away.name">{{ $winner === 'home' ? $snapshot['home']['name'] : $snapshot['away']['name'] }}</span> menang adu penalti</span>
                <span x-show="snapshot.winner !== 'home' && snapshot.winner !== 'away'" @style(['display: none' => in_array($winner, ['home', 'away'], true)])>Adu penalti</span>
                <span class="font-black tabular-nums text-[#172033]"><span x-text="snapshot.penalties?.home">{{ $snapshot['penalties']['home'] ?? '' }}</span> &ndash; <span x-text="snapshot.penalties?.away">{{ $snapshot['penalties']['away'] ?? '' }}</span></span>
            </p>
            <div x-show="(snapshot.penalty_rounds || []).length > 0" @style(['display: none' => $penaltyRounds === []]) class="mx-auto mt-3 max-w-md rounded-xl bg-slate-50 px-3 py-3 text-left sm:px-4" data-fx="penalty-rounds">
                <p class="mb-2 text-center text-xs font-bold uppercase tracking-wider text-slate-500">Urutan adu penalti</p>
                <ol x-show="!initialized" class="space-y-1.5" aria-label="Urutan adu penalti">
                    @foreach ($penaltyRounds as $round)
                        <li class="grid grid-cols-[minmax(0,1fr)_1.5rem_2rem_1.5rem_minmax(0,1fr)] items-center gap-2 text-sm">
                            <span class="truncate text-right font-semibold text-slate-800">{{ $round['home']['player_name'] ?? '' }}</span>
                            <span class="flex justify-center">@if ($round['home']){!! $round['home']['scored'] ? $iconKickScored : $iconKickMissed !!}<span class="sr-only">{{ $round['home']['scored'] ? 'masuk' : 'gagal' }}</span>@endif</span>
                            <span class="text-center text-xs font-bold tabular-nums text-slate-500">{{ $round['round'] }}</span>
                            <span class="flex justify-center">@if ($round['away']){!! $round['away']['scored'] ? $iconKickScored : $iconKickMissed !!}<span class="sr-only">{{ $round['away']['scored'] ? 'masuk' : 'gagal' }}</span>@endif</span>
                            <span class="truncate text-left font-semibold text-slate-800">{{ $round['away']['player_name'] ?? '' }}</span>
                        </li>
                    @endforeach
                </ol>
                <ol x-show="initialized" style="display: none" class="space-y-1.5" aria-label="Urutan adu penalti">
                    <template x-for="round in (snapshot.penalty_rounds || [])" :key="round.round">
                        <li class="grid grid-cols-[minmax(0,1fr)_1.5rem_2rem_1.5rem_minmax(0,1fr)] items-center gap-2 text-sm">
                            <span class="truncate text-right font-semibold text-slate-800" x-text="round.home?.player_name || ''"></span>
                            <span class="flex justify-center">
                                <span x-show="round.home && round.home.scored" title="Masuk">{!! $iconKickScored !!}</span>
                                <span x-show="round.home && !round.home.scored" title="Gagal">{!! $iconKickMissed !!}</span>
                            </span>
                            <span class="text-center text-xs font-bold tabular-nums text-slate-500" x-text="round.round"></span>
                            <span class="flex justify-center">
                                <span x-show="round.away && round.away.scored" title="Masuk">{!! $iconKickScored !!}</span>
                                <span x-show="round.away && !round.away.scored" title="Gagal">{!! $iconKickMissed !!}</span>
                            </span>
                            <span class="truncate text-left font-semibold text-slate-800" x-text="round.away?.player_name || ''"></span>
                        </li>
                    </template>
                </ol>
            </div>
            <button type="button" data-fx-celebrate x-show="snapshot.winner === 'home' || snapshot.winner === 'away'" @style(['display: none' => ! in_array($winner, ['home', 'away'], true)]) class="fixed bottom-5 right-5 z-30 inline-flex min-h-11 items-center gap-2 rounded-full border border-amber-400/70 bg-[#172033] px-4 text-sm font-extrabold text-white shadow-lg transition-colors hover:bg-[#0B1230] focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-amber-400">
                <svg viewBox="0 0 64 64" class="size-5 text-amber-400" aria-hidden="true"><path fill="currentColor" d="M18 6h28v4h10a2 2 0 0 1 2 2v4c0 8-5.5 14-13.2 15.6A16 16 0 0 1 35 38.8V46h8a2 2 0 0 1 2 2v4h3a2 2 0 0 1 2 2v4H14v-4a2 2 0 0 1 2-2h3v-4a2 2 0 0 1 2-2h8v-7.2a16 16 0 0 1-9.8-9.2C9.5 30 4 24 4 16v-4a2 2 0 0 1 2-2h12V6Zm-8 8v2c0 5.2 3.2 9.2 8.2 10.9A27 27 0 0 1 18 22v-8h-8Zm44 0h-8v8c0 1.7-.1 3.4-.2 4.9C50.8 25.2 54 21.2 54 16v-2Z"/></svg>
                Rayakan kemenangan
            </button>
            <p x-show="snapshot.awaiting_official_result" @style(['display: none' => ! $snapshot['awaiting_official_result']]) class="sr-only">Skor di atas belum menjadi hasil resmi.</p>
        </div>
    </div>

    <div x-show="snapshot.events.some(e => ['goal','penalty_goal','own_goal','yellow_card','red_card','second_yellow_red'].includes(e.type) && e.side)" @style(['display: none' => $highlights->isEmpty()]) class="mx-4 mb-5 mt-2 rounded-xl bg-slate-50 px-3 py-3 sm:mx-8 sm:px-5" data-fx="highlights">
        <ul x-show="!initialized" class="space-y-2" aria-label="Pencetak gol dan kartu">
            @foreach ($highlights as $event)
                <li class="grid grid-cols-[minmax(0,1fr)_2rem_minmax(0,1fr)] items-center gap-2 text-sm">
                    <span class="truncate text-left">@if ($event['side'] === 'home')<span class="font-semibold text-slate-800">{{ $event['player_name'] ?? 'Pemain' }}</span> <span class="text-xs font-medium tabular-nums text-slate-500">{{ $event['label'] }}</span>@endif</span>
                    <span class="flex size-8 items-center justify-center rounded-full bg-white shadow-sm ring-1 ring-slate-200" title="{{ $eventTitle($event['type']) }}">{!! $eventIcon($event['type']) !!}</span>
                    <span class="truncate text-right">@if ($event['side'] === 'away')<span class="font-semibold text-slate-800">{{ $event['player_name'] ?? 'Pemain' }}</span> <span class="text-xs font-medium tabular-nums text-slate-500">{{ $event['label'] }}</span>@endif</span>
                </li>
            @endforeach
        </ul>
        <ul x-show="initialized" style="display: none" class="space-y-2" aria-label="Pencetak gol dan kartu">
            <template x-for="event in highlightRows()" :key="event.key">
                <li data-fx="row" class="grid grid-cols-[minmax(0,1fr)_2rem_minmax(0,1fr)] items-center gap-2 text-sm">
                    <span class="truncate text-left" x-show="event.side === 'home'"><span class="font-semibold text-slate-800" x-text="event.player_name || 'Pemain'"></span> <span class="text-xs font-medium tabular-nums text-slate-500" x-text="event.label"></span></span>
                    <span x-show="event.side !== 'home'"></span>
                    <span class="flex size-8 items-center justify-center rounded-full bg-white shadow-sm ring-1 ring-slate-200">
                        <span x-show="event.type === 'goal' || event.type === 'own_goal'" title="Gol">{!! $iconBall !!}</span>
                        <span x-show="event.type === 'penalty_goal'" title="Gol penalti">{!! $iconBall !!}</span>
                        <span x-show="event.type === 'yellow_card'" title="Kartu kuning">{!! $iconYellow !!}</span>
                        <span x-show="event.type === 'red_card'" title="Kartu merah">{!! $iconRed !!}</span>
                        <span x-show="event.type === 'second_yellow_red'" title="Kartu kuning kedua (merah)">{!! $iconSecondYellow !!}</span>
                    </span>
                    <span class="truncate text-right" x-show="event.side === 'away'"><span class="font-semibold text-slate-800" x-text="event.player_name || 'Pemain'"></span> <span class="text-xs font-medium tabular-nums text-slate-500" x-text="event.label"></span></span>
                    <span x-show="event.side !== 'away'"></span>
                </li>
            </template>
        </ul>
    </div>

    <div class="flex flex-wrap justify-between gap-x-4 gap-y-2 border-t border-slate-100 px-4 py-3 text-sm text-slate-600 sm:px-6">
        <time x-show="snapshot.kickoff_at" @style(['display: none' => ! $snapshot['kickoff_at']]) :datetime="snapshot.kickoff_at" x-text="formatKickoff(snapshot.kickoff_at)">{{ $snapshot['kickoff_at'] ? \App\Support\TenantTimezone::local(\Illuminate\Support\Carbon::parse($snapshot['kickoff_at']))->locale('id')->translatedFormat('d M Y, H:i') . ' WIB' : '' }}</time>
        <span x-show="!snapshot.kickoff_at" @style(['display: none' => (bool) $snapshot['kickoff_at']])>Jadwal belum ditentukan</span>
        <span x-show="snapshot.venue" @style(['display: none' => ! $snapshot['venue']]) x-text="snapshot.venue">{{ $snapshot['venue'] }}</span>
        <span x-show="snapshot.polling_required" @style(['display: none' => ! $snapshot['polling_required']]) class="inline-flex items-center gap-2 text-xs font-medium text-slate-500">
            <span class="size-2 rounded-full bg-red-600" aria-hidden="true"></span>
            Diperbarui otomatis setiap 10 detik
        </span>
    </div>

    <div class="border-t border-slate-100 px-4 py-4 sm:px-6">
        <h2 id="live-match-heading" class="text-lg font-extrabold text-[#172033]">Kronologi pertandingan</h2>
        <p x-show="isRefreshing" class="sr-only" role="status">Memperbarui data pertandingan.</p>
        <p x-show="pollingError" style="display: none" class="mt-2 text-sm text-amber-800" role="status">Pembaruan tertunda. Data terakhir tetap ditampilkan.</p>

        <ol x-show="!initialized" class="mt-4 divide-y divide-slate-100" aria-label="Kronologi pertandingan">
            @forelse ($snapshot['events'] as $event)
                <li class="flex gap-3 py-3 first:pt-0 last:pb-0">
                    <time class="w-14 shrink-0 pt-0.5 text-sm font-bold tabular-nums text-slate-700">{{ $event['minute'] }}&prime;{{ $event['stoppage_minute'] ? '+' . $event['stoppage_minute'] : '' }}</time>
                    <div class="min-w-0 text-sm text-slate-700">
                        @if ($event['is_own_goal'])
                            <p class="font-semibold">Gol bunuh diri &middot; {{ $event['player_name'] ?? 'Pemain' }} ({{ $event['actor_team_name'] ?? 'tim lawan' }}) untuk {{ $event['team_name'] }}</p>
                        @elseif ($event['type'] === 'substitution')
                            <p class="font-semibold">{{ $event['type_label'] }} &middot; {{ $event['player_name'] ?? 'Pemain' }} keluar &rarr; {{ $event['secondary_player_name'] ?? 'Pemain masuk' }}</p>
                        @else
                            <p class="font-semibold">{{ $event['type_label'] }} &middot; {{ $event['player_name'] ?? 'Pemain' }} &middot; {{ $event['team_name'] }}</p>
                        @endif
                    </div>
                </li>
            @empty
                <li class="py-3 text-sm text-slate-500">Belum ada peristiwa pertandingan.</li>
            @endforelse
        </ol>

        <ol x-show="initialized" style="display: none" class="mt-4 divide-y divide-slate-100" aria-label="Kronologi pertandingan" aria-live="off">
            <template x-for="event in snapshot.events" :key="event.sequence">
                <li class="flex gap-3 py-3 first:pt-0 last:pb-0">
                    <span class="w-14 shrink-0 pt-0.5 text-sm font-bold tabular-nums text-slate-700" x-text="event.minute + '\u2032' + (event.stoppage_minute ? '+' + event.stoppage_minute : '')"></span>
                    <div class="min-w-0 text-sm text-slate-700">
                        <template x-if="event.is_own_goal">
                            <p class="font-semibold">Gol bunuh diri &middot; <span x-text="event.player_name || 'Pemain'"></span> (<span x-text="event.actor_team_name || 'tim lawan'"></span>) untuk <span x-text="event.team_name"></span></p>
                        </template>
                        <template x-if="event.type === 'substitution' && !event.is_own_goal">
                            <p class="font-semibold"><span x-text="event.type_label"></span> &middot; <span x-text="event.player_name || 'Pemain'"></span> keluar &rarr; <span x-text="event.secondary_player_name || 'Pemain masuk'"></span></p>
                        </template>
                        <template x-if="event.type !== 'substitution' && !event.is_own_goal">
                            <p class="font-semibold"><span x-text="event.type_label"></span> &middot; <span x-text="event.player_name || 'Pemain'"></span> &middot; <span x-text="event.team_name"></span></p>
                        </template>
                    </div>
                </li>
            </template>
            <li x-show="snapshot.events.length === 0" class="py-3 text-sm text-slate-500">Belum ada peristiwa pertandingan.</li>
        </ol>
    </div>
</section>
