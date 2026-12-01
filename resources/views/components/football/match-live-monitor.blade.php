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

    <div class="grid grid-cols-[minmax(0,1fr)_auto_minmax(0,1fr)] items-center gap-2 px-4 py-6 sm:px-8 sm:py-8">
        <p class="min-w-0 break-words text-right text-base font-bold leading-snug text-[#172033] sm:text-xl" x-text="snapshot.home.name">{{ $snapshot['home']['name'] }}</p>
        <div class="min-w-16 text-center" aria-live="polite" aria-atomic="true">
            <p x-show="snapshot.score_state" @style(['display: none' => ! $snapshot['score_state']]) class="text-3xl font-black tabular-nums text-[#172033] sm:text-4xl">
                <span x-text="snapshot.home.score">{{ $snapshot['home']['score'] ?? '' }}</span>
                <span class="px-1 text-slate-400">&ndash;</span>
                <span x-text="snapshot.away.score">{{ $snapshot['away']['score'] ?? '' }}</span>
            </p>
            <p x-show="!snapshot.score_state" @style(['display: none' => (bool) $snapshot['score_state']]) class="text-sm font-bold uppercase tracking-wider text-slate-400">vs</p>
        </div>
        <p class="min-w-0 break-words text-left text-base font-bold leading-snug text-[#172033] sm:text-xl" x-text="snapshot.away.name">{{ $snapshot['away']['name'] }}</p>
        <div class="col-span-3 mt-2 text-center">
            <p x-show="snapshot.score_label" @style(['display: none' => ! $snapshot['score_label']]) class="text-sm font-bold" :class="snapshot.score_state === 'official' ? 'text-emerald-800' : 'text-amber-800'" x-text="snapshot.score_label">{{ $snapshot['score_label'] }}</p>
            <p x-show="snapshot.penalties" @style(['display: none' => ! $snapshot['penalties']]) class="mt-1 text-sm font-semibold text-slate-600">
                Penalti <span x-text="snapshot.penalties?.home">{{ $snapshot['penalties']['home'] ?? '' }}</span> &ndash; <span x-text="snapshot.penalties?.away">{{ $snapshot['penalties']['away'] ?? '' }}</span>
            </p>
            <p x-show="snapshot.awaiting_official_result" @style(['display: none' => ! $snapshot['awaiting_official_result']]) class="sr-only">Skor di atas belum menjadi hasil resmi.</p>
        </div>
    </div>

    <div class="flex flex-wrap justify-between gap-x-4 gap-y-2 border-t border-slate-100 px-4 py-3 text-sm text-slate-600 sm:px-6">
        <time x-show="snapshot.kickoff_at" @style(['display: none' => ! $snapshot['kickoff_at']]) :datetime="snapshot.kickoff_at" x-text="formatKickoff(snapshot.kickoff_at)">{{ $snapshot['kickoff_at'] ? \Illuminate\Support\Carbon::parse($snapshot['kickoff_at'])->locale('id')->translatedFormat('d M Y, H:i') : '' }}</time>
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
                    <span class="w-14 shrink-0 pt-0.5 text-sm font-bold tabular-nums text-slate-700" x-text="event.minute + '′' + (event.stoppage_minute ? '+' + event.stoppage_minute : '')"></span>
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
