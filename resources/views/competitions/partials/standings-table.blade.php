@if ($standings?->isNotEmpty())
    <div class="mt-4 overflow-x-auto rounded-2xl border border-slate-200 bg-white shadow-sm">
        <table class="w-full min-w-[720px] border-collapse text-left text-sm">
            <caption class="sr-only">Klasemen {{ $category->name }}@if (isset($groupStanding)) — {{ $groupStanding['group']->name }}@endif</caption>
            <thead class="bg-[#E8EEFF] text-xs uppercase tracking-wide text-[#172033]">
                <tr>
                    <th scope="col" class="px-3 py-3 text-center">Pos</th>
                    <th scope="col" class="min-w-48 px-3 py-3">Tim</th>
                    <th scope="col" class="px-3 py-3 text-center">P</th>
                    <th scope="col" class="px-3 py-3 text-center">W</th>
                    <th scope="col" class="px-3 py-3 text-center">D</th>
                    <th scope="col" class="px-3 py-3 text-center">L</th>
                    <th scope="col" class="px-3 py-3 text-center">GF</th>
                    <th scope="col" class="px-3 py-3 text-center">GA</th>
                    <th scope="col" class="px-3 py-3 text-center">GD</th>
                    <th scope="col" class="px-3 py-3 text-center">Pts</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-slate-100 text-[#172033]">
                @foreach ($standings as $standing)
                    <tr class="hover:bg-slate-50">
                        <td class="px-3 py-3 text-center font-bold tabular-nums">{{ $standing->rank }}</td>
                        <th scope="row" class="px-3 py-3 font-semibold">
                            <span class="inline-flex min-h-10 items-center gap-2">{{ $standing->entry->tournamentTeam?->name ?? $standing->entry->display_name }}</span>
                            @if ($standing->is_tied)
                                <span class="ml-1 inline-flex rounded-full bg-amber-50 px-2 py-1 text-xs font-bold text-amber-900" title="Nilai kriteria olahraga masih setara">Setara</span>
                            @endif
                            <span class="mt-0.5 block text-xs font-normal text-slate-500">{{ $standing->entry->tenant?->name }}</span>
                        </th>
                        <td class="px-3 py-3 text-center tabular-nums">{{ $standing->played }}</td>
                        <td class="px-3 py-3 text-center tabular-nums">{{ $standing->wins }}</td>
                        <td class="px-3 py-3 text-center tabular-nums">{{ $standing->draws }}</td>
                        <td class="px-3 py-3 text-center tabular-nums">{{ $standing->losses }}</td>
                        <td class="px-3 py-3 text-center tabular-nums">{{ $standing->goals_for }}</td>
                        <td class="px-3 py-3 text-center tabular-nums">{{ $standing->goals_against }}</td>
                        <td class="px-3 py-3 text-center tabular-nums">{{ $standing->goal_difference }}</td>
                        <td class="px-3 py-3 text-center font-extrabold tabular-nums">{{ $standing->points }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
    <nav class="mt-4" aria-label="Navigasi halaman klasemen">{{ $standings->links() }}</nav>
@else
    <p class="mt-4 rounded-2xl border border-dashed border-slate-300 bg-white p-6 text-sm text-slate-600">Klasemen belum tersedia untuk kategori atau grup ini.</p>
@endif
