<section aria-labelledby="competition-entry-roster-heading" class="rounded-xl border border-slate-200 bg-white shadow-xs dark:border-gray-700 dark:bg-gray-900">
    <div class="flex flex-wrap items-center justify-between gap-2 border-b border-slate-100 px-5 py-3.5 dark:border-gray-800">
        <div>
            <h2 id="competition-entry-roster-heading" class="text-sm font-semibold text-slate-900 dark:text-white">Daftar siswa</h2>
            <p class="text-xs text-slate-500 dark:text-gray-400">Pemain yang terdaftar pada roster aktif pengajuan ini.</p>
        </div>
        <span class="inline-flex items-center rounded-full bg-slate-100 px-3 py-1 text-xs font-semibold text-slate-700 dark:bg-gray-800 dark:text-gray-200">
            Total {{ number_format($totalStudents, 0, ',', '.') }} siswa
        </span>
    </div>

    @if ($rosters->isNotEmpty())
        <div class="overflow-x-auto">
            <table class="w-full divide-y divide-slate-200 text-left text-sm dark:divide-gray-700">
                <thead class="bg-slate-50 text-xs font-semibold uppercase tracking-wide text-slate-500 dark:bg-gray-800/70 dark:text-gray-300">
                    <tr>
                        <th scope="col" class="w-14 px-5 py-3">No.</th>
                        <th scope="col" class="px-5 py-3">Nama siswa</th>
                        <th scope="col" class="w-36 px-5 py-3 text-center">No. punggung</th>
                        <th scope="col" class="w-44 px-5 py-3">Status roster</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100 bg-white dark:divide-gray-800 dark:bg-gray-900">
                    @foreach ($rosters as $roster)
                        @php
                            $rosterBadgeClasses = match ($roster->status) {
                                \App\Enums\CompetitionRosterStatus::Verified => 'bg-emerald-50 text-emerald-700 ring-emerald-600/20 dark:bg-emerald-500/10 dark:text-emerald-300 dark:ring-emerald-400/30',
                                \App\Enums\CompetitionRosterStatus::Pending => 'bg-amber-50 text-amber-700 ring-amber-600/20 dark:bg-amber-500/10 dark:text-amber-300 dark:ring-amber-400/30',
                                \App\Enums\CompetitionRosterStatus::Rejected => 'bg-rose-50 text-rose-700 ring-rose-600/20 dark:bg-rose-500/10 dark:text-rose-300 dark:ring-rose-400/30',
                                \App\Enums\CompetitionRosterStatus::Withdrawn => 'bg-slate-100 text-slate-700 ring-slate-600/20 dark:bg-slate-500/10 dark:text-slate-300 dark:ring-slate-400/30',
                            };
                        @endphp
                        <tr class="transition-colors hover:bg-slate-50/70 dark:hover:bg-gray-800/40">
                            <td class="px-5 py-3 text-xs font-medium tabular-nums text-slate-400 dark:text-gray-500">
                                {{ ($rosters->firstItem() ?? 1) + $loop->index }}
                            </td>
                            <td class="px-5 py-3 font-medium text-slate-900 dark:text-white">
                                {{ $roster->studentName() ?: '—' }}
                            </td>
                            <td class="px-5 py-3 text-center">
                                @if ($roster->jersey_number !== null)
                                    <span class="inline-flex min-w-8 items-center justify-center rounded-md bg-slate-100 px-2 py-0.5 font-mono text-xs font-semibold text-slate-700 dark:bg-gray-800 dark:text-gray-200">
                                        #{{ $roster->jersey_number }}
                                    </span>
                                @else
                                    <span class="text-slate-400">—</span>
                                @endif
                            </td>
                            <td class="px-5 py-3">
                                <span class="inline-flex items-center rounded-full px-2.5 py-0.5 text-xs font-semibold ring-1 ring-inset {{ $rosterBadgeClasses }}">
                                    {{ $roster->status->getLabel() }}
                                </span>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>

        @if ($rosters->hasPages())
            <nav
                role="navigation"
                aria-label="Navigasi halaman daftar siswa"
                class="flex flex-wrap items-center justify-between gap-3 border-t border-slate-100 px-5 py-3 dark:border-gray-800"
            >
                <p class="text-xs text-slate-500 dark:text-gray-400">
                    Menampilkan
                    <span class="font-semibold text-slate-700 dark:text-gray-200">{{ $rosters->firstItem() }}</span>
                    –
                    <span class="font-semibold text-slate-700 dark:text-gray-200">{{ $rosters->lastItem() }}</span>
                    dari
                    <span class="font-semibold text-slate-700 dark:text-gray-200">{{ number_format($rosters->total(), 0, ',', '.') }}</span>
                    siswa
                </p>

                <div class="inline-flex items-center gap-1">
                    <button
                        type="button"
                        wire:click="previousPage('rosterPage')"
                        @disabled($rosters->onFirstPage())
                        class="inline-flex h-8 items-center rounded-lg border border-slate-200 bg-white px-2.5 text-xs font-medium text-slate-700 transition hover:bg-slate-50 disabled:cursor-not-allowed disabled:opacity-45 dark:border-gray-700 dark:bg-gray-900 dark:text-gray-200 dark:hover:bg-gray-800"
                    >
                        Sebelumnya
                    </button>

                    @for ($page = 1; $page <= $rosters->lastPage(); $page++)
                        <button
                            type="button"
                            wire:click="gotoPage({{ $page }}, 'rosterPage')"
                            @class([
                                'inline-flex h-8 min-w-8 items-center justify-center rounded-lg border px-2.5 text-xs font-semibold transition',
                                'border-[#293B91] bg-[#293B91] text-white' => $page === $rosters->currentPage(),
                                'border-slate-200 bg-white text-slate-700 hover:bg-slate-50 dark:border-gray-700 dark:bg-gray-900 dark:text-gray-200 dark:hover:bg-gray-800' => $page !== $rosters->currentPage(),
                            ])
                        >
                            {{ $page }}
                        </button>
                    @endfor

                    <button
                        type="button"
                        wire:click="nextPage('rosterPage')"
                        @disabled(! $rosters->hasMorePages())
                        class="inline-flex h-8 items-center rounded-lg border border-slate-200 bg-white px-2.5 text-xs font-medium text-slate-700 transition hover:bg-slate-50 disabled:cursor-not-allowed disabled:opacity-45 dark:border-gray-700 dark:bg-gray-900 dark:text-gray-200 dark:hover:bg-gray-800"
                    >
                        Berikutnya
                    </button>
                </div>
            </nav>
        @endif
    @else
        <div class="px-5 py-8 text-center text-sm text-slate-500 dark:text-gray-400">
            Belum ada siswa pada roster aktif pendaftaran ini.
        </div>
    @endif
</section>
