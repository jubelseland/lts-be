<div class="space-y-6">
    <x-filament::section
        class="lts-competition-selector lts-competition-selector--compact"
        icon="heroicon-o-funnel"
        heading="Filter klasemen"
        description="Pilih kompetisi, kelompok usia, dan grup. Pilihan tersimpan di alamat halaman sehingga bisa dibagikan."
        compact
    >
        {{ $this->form }}
    </x-filament::section>

    @if ($statusCompetition = $this->statusCompetition())
        @include('filament.lts.components.competition-status-flow', ['competition' => $statusCompetition])
    @endif

    @if ($drawGuide = $this->drawGuide)
        @include('filament.lts.components.draw-guide', $drawGuide)
    @endif

    @php($summary = $this->summary)

    @if ($summary)
        @php($progress = $summary['matches_total'] > 0 ? round($summary['matches_completed'] / $summary['matches_total'] * 100) : 0)
        <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
            <div class="rounded-2xl border border-gray-200 bg-white p-5 shadow-sm dark:border-gray-700 dark:bg-gray-900">
                <p class="flex items-center gap-2 text-xs font-semibold uppercase tracking-wide text-gray-500 dark:text-gray-400">
                    <x-filament::icon icon="heroicon-o-user-group" class="size-4" /> Jumlah tim
                </p>
                <p class="mt-3 text-3xl font-bold tabular-nums text-gray-950 dark:text-white">{{ $summary['teams'] }}</p>
                <p class="mt-1 text-xs text-gray-500 dark:text-gray-400">
                    @if ($summary['awaits_results'])
                        Peringkat masih sementara
                    @elseif ($summary['tied'] > 0)
                        {{ $summary['tied'] }} tim masih seri peringkat
                    @else
                        Peringkat sudah jelas
                    @endif
                </p>
            </div>

            <div class="rounded-2xl border border-gray-200 bg-white p-5 shadow-sm dark:border-gray-700 dark:bg-gray-900">
                <p class="flex items-center gap-2 text-xs font-semibold uppercase tracking-wide text-gray-500 dark:text-gray-400">
                    <x-filament::icon icon="heroicon-o-check-circle" class="size-4" /> Pertandingan selesai
                </p>
                <p class="mt-3 text-3xl font-bold tabular-nums text-gray-950 dark:text-white">
                    {{ $summary['matches_completed'] }}<span class="text-lg font-semibold text-gray-400"> / {{ $summary['matches_total'] }}</span>
                </p>
                <div class="mt-2 h-1.5 overflow-hidden rounded-full bg-gray-100 dark:bg-gray-800" role="progressbar" aria-valuenow="{{ $progress }}" aria-valuemin="0" aria-valuemax="100" aria-label="Progres pertandingan">
                    <div class="h-full rounded-full bg-primary-600" style="width: {{ $progress }}%"></div>
                </div>
            </div>

            <div class="rounded-2xl border border-gray-200 bg-white p-5 shadow-sm dark:border-gray-700 dark:bg-gray-900">
                <p class="flex items-center gap-2 text-xs font-semibold uppercase tracking-wide text-gray-500 dark:text-gray-400">
                    <x-filament::icon icon="heroicon-o-trophy" class="size-4 text-amber-500" /> Pemuncak klasemen
                </p>
                @if ($summary['leader'])
                    <p class="mt-3 truncate text-lg font-bold text-gray-950 dark:text-white" title="{{ $summary['leader'] }}">{{ $summary['leader'] }}</p>
                    <p class="mt-1 text-xs text-gray-500 dark:text-gray-400">{{ $summary['leader_points'] }} poin</p>
                @else
                    <p class="mt-3 text-lg font-semibold text-gray-400">—</p>
                    <p class="mt-1 text-xs text-gray-500 dark:text-gray-400">Belum ada pertandingan selesai</p>
                @endif
            </div>

            <div class="rounded-2xl border border-gray-200 bg-white p-5 shadow-sm dark:border-gray-700 dark:bg-gray-900">
                <p class="flex items-center gap-2 text-xs font-semibold uppercase tracking-wide text-gray-500 dark:text-gray-400">
                    <x-filament::icon icon="heroicon-o-fire" class="size-4" /> Total gol
                </p>
                <p class="mt-3 text-3xl font-bold tabular-nums text-gray-950 dark:text-white">{{ $summary['goals'] }}</p>
                <p class="mt-1 text-xs text-gray-500 dark:text-gray-400">Rata-rata {{ $summary['goals_per_match'] }} gol per pertandingan</p>
            </div>
        </div>
    @endif

    {{ $this->table }}
</div>
