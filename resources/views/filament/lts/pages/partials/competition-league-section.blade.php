<section class="overflow-hidden rounded-2xl border border-gray-200 bg-white shadow-sm dark:border-gray-700 dark:bg-gray-900">
    <div class="flex flex-wrap items-center justify-between gap-2 border-b border-gray-100 px-5 py-4 dark:border-gray-800">
        <div>
            <h3 class="text-lg font-bold text-gray-950 dark:text-white">{{ $sectionTitle }}</h3>
            <p class="mt-1 text-sm text-gray-500 dark:text-gray-400">Klasemen dan jadwal pertandingan</p>
        </div>
        @if ($leagueStandings->isNotEmpty())
            <span class="rounded-lg bg-gray-100 px-3 py-1.5 text-xs font-medium text-gray-600 dark:bg-gray-800 dark:text-gray-300">{{ $leagueStandings->count() }} tim</span>
        @endif
    </div>

    <div class="p-5">
        <h4 class="mb-3 text-sm font-semibold text-gray-800 dark:text-gray-200">Klasemen sementara</h4>
        @if ($leagueStandings->isNotEmpty())
            <div class="overflow-x-auto rounded-xl border border-gray-200 dark:border-gray-700">
                <table class="min-w-full divide-y divide-gray-200 text-left text-sm tabular-nums dark:divide-gray-700">
                    <thead class="bg-gray-50 text-xs uppercase tracking-wide text-gray-500 dark:bg-gray-800 dark:text-gray-400">
                        <tr>
                            <th scope="col" class="w-10 px-2 py-2.5 text-center">#</th>
                            <th scope="col" class="min-w-36 px-2 py-2.5">Tim</th>
                            <th scope="col" class="px-2 py-2.5 text-center">Main</th>
                            <th scope="col" class="px-2 py-2.5 text-center"><abbr title="Menang" class="no-underline">M</abbr></th>
                            <th scope="col" class="px-2 py-2.5 text-center"><abbr title="Seri" class="no-underline">S</abbr></th>
                            <th scope="col" class="px-2 py-2.5 text-center"><abbr title="Kalah" class="no-underline">K</abbr></th>
                            <th scope="col" class="px-2 py-2.5 text-center"><abbr title="Gol memasukkan" class="no-underline">GM</abbr></th>
                            <th scope="col" class="px-2 py-2.5 text-center"><abbr title="Gol kemasukan" class="no-underline">GK</abbr></th>
                            <th scope="col" class="px-2 py-2.5 text-center"><abbr title="Selisih gol" class="no-underline">SG</abbr></th>
                            <th scope="col" class="px-2 py-2.5 text-center font-bold"><abbr title="Poin" class="no-underline">Poin</abbr></th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100 dark:divide-gray-800">
                        @foreach ($leagueStandings as $standing)
                            <tr @class([
                                'text-gray-700 transition-colors hover:bg-gray-50 dark:text-gray-300 dark:hover:bg-gray-800/60',
                                'bg-amber-50/50 dark:bg-amber-950/20' => $standing->rank === 1 && $standing->played > 0,
                            ])>
                                <td class="px-2 py-2.5 text-center">
                                    <span @class([
                                        'inline-flex size-7 items-center justify-center rounded-full text-xs font-bold',
                                        'bg-amber-400 text-amber-950' => $standing->rank === 1 && $standing->played > 0,
                                        'bg-gray-200 text-gray-700 dark:bg-gray-700 dark:text-gray-200' => $standing->rank === 2 && $standing->played > 0,
                                        'bg-orange-200 text-orange-900 dark:bg-orange-900/60 dark:text-orange-200' => $standing->rank === 3 && $standing->played > 0,
                                        'text-gray-500 dark:text-gray-400' => $standing->rank > 3 || $standing->played === 0,
                                    ])>{{ $standing->rank }}</span>
                                </td>
                                <td class="px-2 py-2.5 font-medium text-gray-950 dark:text-white">@include('filament.lts.components.team-label', ['entry' => $standing->entry, 'placeholder' => 'Tim'])</td>
                                <td class="px-2 py-2.5 text-center">{{ $standing->played }}</td>
                                <td class="px-2 py-2.5 text-center">{{ $standing->wins }}</td>
                                <td class="px-2 py-2.5 text-center">{{ $standing->draws }}</td>
                                <td class="px-2 py-2.5 text-center">{{ $standing->losses }}</td>
                                <td class="px-2 py-2.5 text-center">{{ $standing->goals_for }}</td>
                                <td class="px-2 py-2.5 text-center">{{ $standing->goals_against }}</td>
                                <td @class([
                                    'px-2 py-2.5 text-center font-medium',
                                    'text-emerald-600 dark:text-emerald-400' => $standing->goal_difference > 0,
                                    'text-red-600 dark:text-red-400' => $standing->goal_difference < 0,
                                ])>{{ $standing->goal_difference > 0 ? '+' : '' }}{{ $standing->goal_difference }}</td>
                                <td class="px-2 py-2.5 text-center">
                                    <span class="inline-flex min-w-9 items-center justify-center rounded-lg bg-primary-50 px-2 py-1 font-bold text-primary-700 dark:bg-primary-950 dark:text-primary-300">{{ $standing->points }}</span>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @else
            <p class="rounded-xl bg-gray-50 px-4 py-3 text-sm text-gray-500 dark:bg-gray-800 dark:text-gray-400">Klasemen akan muncul setelah jadwal dibuat.</p>
        @endif
    </div>

    <div class="border-t border-gray-100 p-5 dark:border-gray-800">
        <h4 class="mb-3 text-sm font-semibold text-gray-800 dark:text-gray-200">Jadwal pertandingan</h4>
        @forelse ($leagueMatchGroups as $matchdayLabel => $matchdayMatches)
            <div class="mb-5 last:mb-0">
                <h5 class="mb-2 text-xs font-bold uppercase tracking-wide text-gray-500 dark:text-gray-400">{{ $matchdayLabel }}</h5>
                <div class="grid gap-3 xl:grid-cols-2">
                    @foreach ($matchdayMatches as $match)
                        @php
                            $homeWon = $match->result && $match->result->home_score > $match->result->away_score;
                            $awayWon = $match->result && $match->result->away_score > $match->result->home_score;
                        @endphp
                        <article class="flex flex-col rounded-xl border border-gray-200 p-4 transition-shadow hover:shadow-sm dark:border-gray-700">
                            <div class="flex items-center justify-between gap-3 text-xs text-gray-500 dark:text-gray-400">
                                <span>Pertandingan {{ $match->match_number }}</span>
                                <span @class([
                                    'rounded-full px-2.5 py-1 font-medium',
                                    'bg-gray-100 text-gray-700 dark:bg-gray-800 dark:text-gray-200' => in_array($match->status->value, ['draft', 'cancelled'], true),
                                    'bg-blue-50 text-blue-700 dark:bg-blue-950 dark:text-blue-300' => in_array($match->status->value, ['scheduled', 'awaiting_result'], true),
                                    'bg-red-50 text-red-700 dark:bg-red-950 dark:text-red-300' => $match->status->value === 'live',
                                    'bg-emerald-50 text-emerald-700 dark:bg-emerald-950 dark:text-emerald-300' => $match->status->value === 'completed',
                                    'bg-amber-50 text-amber-700 dark:bg-amber-950 dark:text-amber-300' => $match->status->value === 'postponed',
                                ])>{{ $match->status->getLabel() }}</span>
                            </div>
                            <div class="my-2 divide-y divide-gray-100 text-sm dark:divide-gray-800">
                                @foreach ([[$match->homeEntry, $match->result?->home_score, $homeWon], [$match->awayEntry, $match->result?->away_score, $awayWon]] as [$entry, $score, $won])
                                    <div class="flex items-center justify-between gap-3 py-2">
                                        <span @class(['min-w-0', 'font-bold text-gray-950 dark:text-white' => $won, 'font-semibold text-gray-700 dark:text-gray-300' => ! $won])>
                                            @include('filament.lts.components.team-label', ['entry' => $entry, 'placeholder' => 'Menunggu tim'])
                                        </span>
                                        @if ($match->result)
                                            <strong class="min-w-8 shrink-0 rounded-md bg-gray-100 px-2 py-1 text-center text-base tabular-nums text-gray-950 dark:bg-gray-800 dark:text-white">{{ $score }}</strong>
                                        @endif
                                    </div>
                                @endforeach
                            </div>
                            <div class="mt-auto space-y-2 border-t border-gray-100 pt-3 text-xs text-gray-500 dark:border-gray-800 dark:text-gray-400">
                                <p>{{ $match->kickoff_at ? \App\Support\TenantTimezone::local($match->kickoff_at)->locale('id')->translatedFormat('d M Y, H:i') . ' WIB' : 'Belum dijadwalkan' }}{{ $match->venue ? ' · ' . $match->venue->name : '' }}</p>
                                @if ($match->status->value === 'scheduled')
                                    @include('filament.lts.components.scheduled-match-actions', ['match' => $match, 'page' => $this])
                                @endif
                                @if ($match->status->value === 'scheduled' && $selectedCategory->competition->status !== \App\Enums\CompetitionStatus::Active)
                                    <p class="rounded-lg bg-amber-50 px-3 py-2 text-center font-medium text-amber-700 dark:bg-amber-950 dark:text-amber-300">Menunggu kompetisi berjalan</p>
                                @elseif ($this->canManageMatch($match))
                                    @php
                                        $matchActionLabel = match ($match->status->value) {
                                            'draft', 'postponed' => 'Atur jadwal',
                                            'scheduled' => 'Mulai pertandingan',
                                            'live' => 'Catat gol dan kartu',
                                            'awaiting_result' => 'Isi hasil akhir',
                                            default => 'Kelola pertandingan',
                                        };
                                    @endphp
                                    <button
                                        type="button"
                                        wire:click="mountAction('matchInput', @js(['matchId' => (string) $match->getKey()]))"
                                        wire:loading.attr="disabled"
                                        class="inline-flex min-h-10 w-full items-center justify-center rounded-lg bg-primary-600 px-3 py-2 text-xs font-semibold text-white transition hover:bg-primary-700 focus:outline-none focus:ring-2 focus:ring-primary-500 focus:ring-offset-2 disabled:cursor-wait disabled:opacity-60"
                                    >{{ $matchActionLabel }}</button>
                                @elseif (! $this->canArrangeLineup($match))
                                    <a href="{{ $this->matchOperationsUrl($match) }}" class="block text-center font-semibold text-primary-700 hover:underline dark:text-primary-300">Buka pertandingan</a>
                                @endif
                            </div>
                        </article>
                    @endforeach
                </div>
            </div>
        @empty
            <p class="rounded-xl bg-gray-50 px-4 py-3 text-sm text-gray-500 dark:bg-gray-800 dark:text-gray-400">Tidak ada pertandingan untuk pekan dan filter tim ini.</p>
        @endforelse
    </div>
</section>
