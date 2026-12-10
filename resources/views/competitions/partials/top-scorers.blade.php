<div>
    <header class="max-w-3xl">
        <h2 class="mt-1 text-2xl font-extrabold text-[#172033]">Top skor</h2>
        <p class="mt-2 text-sm leading-relaxed text-slate-600">Statistik berasal dari catatan pemain pada pertandingan resmi. Gol bunuh diri tidak dihitung sebagai gol pencetak.</p>
    </header>

    @if ($topScorers?->isNotEmpty())
        <div class="mt-5 overflow-x-auto rounded-2xl border border-slate-200 bg-white shadow-sm">
            <table class="w-full min-w-[600px] border-collapse text-left text-sm">
                <caption class="sr-only">Daftar pencetak gol terbanyak {{ $competition->name }} kategori {{ $category->name }}</caption>
                <thead class="bg-[#E8EEFF] text-xs uppercase tracking-wide text-[#172033]">
                    <tr>
                        <th scope="col" class="px-4 py-3 text-center">Pos</th>
                        <th scope="col" class="px-4 py-3">Pemain</th>
                        <th scope="col" class="px-4 py-3">Tim / SSB</th>
                        <th scope="col" class="px-4 py-3 text-center">Gol</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100 text-[#172033]">
                    @foreach ($topScorers as $statistic)
                        @php($student = $statistic->roster->student)
                        @php($playerName = $student->name)
                        @php($entry = $statistic->roster->entry)
                        <tr>
                            <td class="px-4 py-3 text-center font-bold tabular-nums">{{ $statistic->scorer_rank }}</td>
                            <th scope="row" class="px-4 py-3 font-semibold">
                                <span class="flex min-w-0 items-center gap-3">
                                    <span aria-hidden="true" class="flex size-10 shrink-0 items-center justify-center rounded-full bg-[#E8EEFF] text-sm font-bold text-[#293B91]">{{ str($playerName)->substr(0, 1)->upper() }}</span>
                                    <span class="min-w-0 break-words">{{ $playerName }}</span>
                                </span>
                            </th>
                            <td class="px-4 py-3">
                                <span class="block font-semibold">{{ $entry->tournamentTeam?->name ?? $entry->display_name }}</span>
                                <span class="mt-1 inline-flex min-h-8 items-center text-slate-600">{{ $entry->tenant?->name }}</span>
                            </td>
                            <td class="px-4 py-3 text-center text-lg font-extrabold tabular-nums">{{ $statistic->goals }}@if ($statistic->own_goals > 0) <span class="block text-xs font-medium text-slate-500">{{ $statistic->own_goals }} gol bunuh diri</span>@endif</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        <nav class="mt-4" aria-label="Navigasi halaman top skor">{{ $topScorers->links() }}</nav>
    @else
        <section class="mt-5 rounded-3xl border border-dashed border-slate-300 bg-white px-6 py-12 text-center" aria-labelledby="scorers-empty-title">
            <h3 id="scorers-empty-title" class="text-lg font-bold text-[#172033]">Belum ada data top skor.</h3>
            <p class="mt-2 text-sm text-slate-600">Daftar pencetak gol akan tampil setelah statistik pertandingan resmi tersedia.</p>
        </section>
    @endif
</div>
