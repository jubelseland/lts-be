<section class="overflow-hidden rounded-2xl border border-gray-200 bg-white shadow-sm dark:border-gray-700 dark:bg-gray-900">
    <div class="border-b border-gray-100 px-5 py-4 dark:border-gray-800">
        <h3 class="text-lg font-bold text-gray-950 dark:text-white">{{ $sectionTitle }}</h3>
        <p class="mt-1 text-sm text-gray-500 dark:text-gray-400">Klasemen dan jadwal pertandingan</p>
    </div>

    <div class="p-5">
        <h4 class="mb-3 text-sm font-semibold text-gray-800 dark:text-gray-200">Klasemen sementara</h4>
        @if ($leagueStandings->isNotEmpty())
            <div class="overflow-x-auto rounded-xl border border-gray-200 dark:border-gray-700">
                <table class="min-w-full divide-y divide-gray-200 text-left text-sm dark:divide-gray-700">
                    <thead class="bg-gray-50 text-xs uppercase tracking-wide text-gray-500 dark:bg-gray-800 dark:text-gray-400">
                        <tr>
                            <th class="px-3 py-2.5">#</th><th class="min-w-40 px-3 py-2.5">Tim</th><th class="px-3 py-2.5">Main</th><th class="px-3 py-2.5">M</th><th class="px-3 py-2.5">S</th><th class="px-3 py-2.5">K</th><th class="px-3 py-2.5">SG</th><th class="px-3 py-2.5 font-bold">Poin</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100 dark:divide-gray-800">
                        @foreach ($leagueStandings as $standing)
                            <tr class="text-gray-700 dark:text-gray-300">
                                <td class="px-3 py-2.5 font-semibold">{{ $standing->rank }}</td>
                                <td class="px-3 py-2.5 font-medium text-gray-950 dark:text-white">{{ $standing->entry?->participantLabel() ?? 'Tim' }}</td>
                                <td class="px-3 py-2.5">{{ $standing->played }}</td><td class="px-3 py-2.5">{{ $standing->wins }}</td><td class="px-3 py-2.5">{{ $standing->draws }}</td><td class="px-3 py-2.5">{{ $standing->losses }}</td><td class="px-3 py-2.5">{{ $standing->goal_difference > 0 ? '+' : '' }}{{ $standing->goal_difference }}</td><td class="px-3 py-2.5 font-bold text-primary-700 dark:text-primary-300">{{ $standing->points }}</td>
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
                        <article class="rounded-xl border border-gray-200 p-4 dark:border-gray-700">
                            <div class="flex items-center justify-between gap-3 text-xs text-gray-500 dark:text-gray-400">
                                <span>Pertandingan {{ $match->match_number }}</span>
                                <span class="rounded-full bg-gray-100 px-2.5 py-1 font-medium dark:bg-gray-800">{{ $match->status->getLabel() }}</span>
                            </div>
                            <div class="mt-3 grid grid-cols-[minmax(0,1fr)_auto_minmax(0,1fr)] items-center gap-2">
                                <span class="truncate font-semibold text-gray-900 dark:text-white">{{ $match->homeEntry?->participantLabel() ?? 'Menunggu tim' }}</span>
                                <strong class="text-center text-gray-700 dark:text-gray-200">{{ $match->result ? $match->result->home_score . ' – ' . $match->result->away_score : 'vs' }}</strong>
                                <span class="truncate text-right font-semibold text-gray-900 dark:text-white">{{ $match->awayEntry?->participantLabel() ?? 'Menunggu tim' }}</span>
                            </div>
                            <div class="mt-3 flex flex-wrap items-center justify-between gap-2 border-t border-gray-100 pt-3 text-xs text-gray-500 dark:border-gray-800 dark:text-gray-400">
                                <span>{{ $match->kickoff_at?->format('d M Y, H:i') ?? 'Belum dijadwalkan' }}{{ $match->venue ? ' · ' . $match->venue->name : '' }}</span>
                                @if ($this->canManageMatch($match))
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
                                        class="inline-flex min-h-9 items-center justify-center rounded-lg bg-primary-600 px-3 py-2 text-xs font-semibold text-white transition hover:bg-primary-700 focus:outline-none focus:ring-2 focus:ring-primary-500 focus:ring-offset-2 disabled:cursor-wait disabled:opacity-60"
                                    >{{ $matchActionLabel }}</button>
                                @else
                                    <a href="{{ $this->matchOperationsUrl($match) }}" class="font-semibold text-primary-700 hover:underline dark:text-primary-300">Buka pertandingan</a>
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
