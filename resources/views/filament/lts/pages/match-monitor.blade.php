<x-filament-panels::page>
    <div wire:poll.visible.10s class="space-y-6">
        <section class="rounded-xl border border-gray-200 bg-white shadow-sm dark:border-gray-700 dark:bg-gray-900" aria-label="Filter Match Monitor">
            <div class="flex flex-col gap-3 border-b border-gray-100 px-4 py-4 dark:border-gray-800 sm:flex-row sm:items-center sm:justify-between sm:px-5">
                <div>
                    <h2 class="text-sm font-bold text-gray-950 dark:text-white">Filter pertandingan</h2>
                    <p class="mt-1 text-sm text-gray-600 dark:text-gray-300">Hasil diperbarui otomatis saat filter diubah.</p>
                </div>
                <div class="flex flex-wrap items-center gap-3">
                    <p wire:loading.delay wire:target="data.competition,data.category,data.status,resetFilters" class="text-sm text-gray-600 dark:text-gray-300" role="status">Memperbarui daftar pertandingan...</p>
                    @if ($this->hasActiveFilters())
                        <button
                            type="button"
                            wire:click="resetFilters"
                            wire:loading.attr="disabled"
                            wire:target="resetFilters"
                            class="inline-flex min-h-10 items-center justify-center rounded-lg border border-gray-300 px-3 text-sm font-semibold text-primary-700 transition hover:bg-primary-50 focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-primary-600 disabled:cursor-wait disabled:opacity-60 dark:border-gray-700 dark:text-primary-300 dark:hover:bg-gray-800"
                        >
                            Reset filter
                        </button>
                    @endif
                </div>
            </div>

            <div class="p-4 sm:p-5">
                {{ $this->form }}
            </div>
        </section>

        <div class="space-y-4" aria-live="off">
            @forelse ($this->snapshots(app(\App\Services\MatchLiveSnapshotService::class)) as $snapshot)
                <article class="rounded-xl border border-gray-200 bg-white p-4 shadow-sm dark:border-gray-700 dark:bg-gray-900 sm:p-5">
                    <div class="flex flex-wrap items-start justify-between gap-3">
                        <div class="min-w-0">
                            <p class="break-words text-sm font-bold text-primary-700 dark:text-primary-400">{{ $snapshot['competition']['name'] }}</p>
                            <p class="mt-1 text-sm text-gray-600 dark:text-gray-300">
                                {{ $snapshot['competition']['category'] }}
                                @if ($snapshot['competition']['stage']) · {{ $snapshot['competition']['stage'] }} @endif
                                · Match #{{ $snapshot['match']['number'] }}
                            </p>
                        </div>
                        <span @class([
                            'inline-flex min-h-7 items-center rounded-full border px-3 py-1 text-xs font-bold',
                            'border-red-200 bg-red-50 text-red-800 dark:border-red-900 dark:bg-red-950 dark:text-red-200' => $snapshot['match']['status'] === 'live',
                            'border-blue-200 bg-blue-50 text-blue-800 dark:border-blue-900 dark:bg-blue-950 dark:text-blue-200' => $snapshot['match']['status'] === 'awaiting_result',
                            'border-emerald-200 bg-emerald-50 text-emerald-800 dark:border-emerald-900 dark:bg-emerald-950 dark:text-emerald-200' => $snapshot['match']['status'] === 'completed',
                            'border-gray-200 bg-gray-100 text-gray-700 dark:border-gray-700 dark:bg-gray-800 dark:text-gray-200' => $snapshot['match']['status'] === 'scheduled',
                        ])>{{ $snapshot['match']['status_label'] }}</span>
                    </div>

                    <div class="mt-5 grid grid-cols-[minmax(0,1fr)_auto_minmax(0,1fr)] items-center gap-3">
                        <p class="min-w-0 break-words text-right text-sm font-bold text-gray-950 dark:text-white sm:text-base">{{ $snapshot['home']['name'] }}</p>
                        <div class="min-w-20 text-center">
                            @if ($snapshot['score_state'])
                                <p class="text-2xl font-black tabular-nums text-gray-950 dark:text-white">{{ $snapshot['home']['score'] }} – {{ $snapshot['away']['score'] }}</p>
                                <p class="mt-1 text-xs font-bold {{ $snapshot['score_state'] === 'official' ? 'text-emerald-700 dark:text-emerald-300' : 'text-amber-700 dark:text-amber-300' }}">{{ $snapshot['score_label'] }}</p>
                                @if ($snapshot['penalties'])
                                    <p class="mt-1 text-xs text-gray-600 dark:text-gray-300">Penalti {{ $snapshot['penalties']['home'] }} – {{ $snapshot['penalties']['away'] }}</p>
                                @endif
                            @else
                                <p class="text-xs font-bold uppercase tracking-wider text-gray-400">vs</p>
                            @endif
                        </div>
                        <p class="min-w-0 break-words text-left text-sm font-bold text-gray-950 dark:text-white sm:text-base">{{ $snapshot['away']['name'] }}</p>
                    </div>

                    <div class="mt-4 flex flex-wrap items-center justify-between gap-x-4 gap-y-2 border-t border-gray-100 pt-3 text-sm text-gray-600 dark:border-gray-800 dark:text-gray-300">
                        <div class="flex flex-wrap gap-x-4 gap-y-2">
                            <span>{{ $snapshot['kickoff_at'] ? \Illuminate\Support\Carbon::parse($snapshot['kickoff_at'])->locale('id')->translatedFormat('d M Y, H:i') : 'Jadwal belum ditentukan' }}</span>
                            @if ($snapshot['venue']) <span>{{ $snapshot['venue'] }}</span> @endif
                        </div>
                        @if ($this->canOpenOperations())
                            <a href="{{ $this->operationsUrl($snapshot['match']['id']) }}" class="inline-flex min-h-10 items-center justify-center rounded-lg border border-primary-600 px-4 text-sm font-bold text-primary-700 hover:bg-primary-50 focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-primary-600 dark:text-primary-300 dark:hover:bg-gray-800">
                                Buka Match Operations
                            </a>
                        @endif
                    </div>
                </article>
            @empty
                <div class="rounded-xl border border-dashed border-gray-300 bg-white px-5 py-12 text-center dark:border-gray-700 dark:bg-gray-900">
                    <h2 class="text-base font-bold text-gray-950 dark:text-white">Tidak ada pertandingan untuk ditampilkan</h2>
                    <p class="mt-2 text-sm text-gray-600 dark:text-gray-300">Pertandingan live, menunggu hasil, terjadwal, atau selesai akan muncul sesuai filter.</p>
                </div>
            @endforelse
        </div>
    </div>
</x-filament-panels::page>
