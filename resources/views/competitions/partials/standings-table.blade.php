@if ($standings?->isNotEmpty())
    <div class="mt-4 overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm">
        <div class="overflow-x-auto">
            <table class="w-full min-w-[680px] border-collapse text-left text-sm">
                <caption class="sr-only">Klasemen {{ $category->name }}@if (isset($groupStanding)) — {{ $groupStanding['group']->name }}@endif</caption>
                <thead class="bg-[#172033] text-xs uppercase tracking-wide text-white">
                    <tr>
                        <th scope="col" class="w-14 px-3 py-3 text-center">Pos</th>
                        <th scope="col" class="min-w-52 px-3 py-3">Tim</th>
                        <th scope="col" class="px-3 py-3 text-center" title="Main">P</th>
                        <th scope="col" class="px-3 py-3 text-center" title="Menang">W</th>
                        <th scope="col" class="px-3 py-3 text-center" title="Seri">D</th>
                        <th scope="col" class="px-3 py-3 text-center" title="Kalah">L</th>
                        <th scope="col" class="px-3 py-3 text-center" title="Gol memasukkan">GF</th>
                        <th scope="col" class="px-3 py-3 text-center" title="Gol kemasukan">GA</th>
                        <th scope="col" class="px-3 py-3 text-center" title="Selisih gol">GD</th>
                        <th scope="col" class="px-3 py-3 text-center" title="Poin">Pts</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100 text-[#172033]">
                    @foreach ($standings as $standing)
                        @php
                            $teamName = $standing->entry->tournamentTeam?->name ?? $standing->entry->display_name;
                            $initials = \Illuminate\Support\Str::of($teamName)->squish()->explode(' ')->filter()->take(2)->map(fn ($word): string => \Illuminate\Support\Str::upper(\Illuminate\Support\Str::substr($word, 0, 1)))->implode('');
                            $isLeader = $standing->rank === 1;
                            $goalDifference = (int) $standing->goal_difference;
                        @endphp
                        <tr @class(['transition-colors hover:bg-slate-50', 'bg-[#F3F6FF]' => $isLeader])>
                            <td @class(['border-l-4 px-3 py-3 text-center', 'border-l-[#293B91]' => $isLeader, 'border-l-transparent' => ! $isLeader])>
                                <span @class([
                                    'inline-flex size-8 items-center justify-center rounded-full text-sm font-extrabold tabular-nums',
                                    'bg-amber-400 text-amber-950' => $standing->rank === 1,
                                    'bg-slate-300 text-slate-800' => $standing->rank === 2,
                                    'bg-orange-300 text-orange-950' => $standing->rank === 3,
                                    'bg-slate-100 text-slate-600' => $standing->rank > 3,
                                ])>{{ $standing->rank }}</span>
                            </td>
                            <th scope="row" class="px-3 py-3 font-semibold">
                                <span class="flex items-center gap-3">
                                    <span aria-hidden="true" class="flex size-10 shrink-0 items-center justify-center rounded-full bg-[#E8EEFF] text-xs font-extrabold text-[#293B91]">{{ $initials }}</span>
                                    <span class="min-w-0">
                                        <span class="flex flex-wrap items-center gap-1">
                                            <span class="font-bold">{{ $teamName }}</span>
                                            @if ($standing->is_tied)
                                                <span class="inline-flex rounded-full bg-amber-50 px-2 py-0.5 text-xs font-bold text-amber-900" title="Nilai kriteria olahraga masih setara">Setara</span>
                                            @elseif ($standing->decided_by_draw)
                                                <span class="inline-flex rounded-full bg-[#E8EEFF] px-2 py-0.5 text-xs font-bold text-[#293B91]" title="Urutan ditentukan undian karena nilai sama persis">Diundi</span>
                                            @endif
                                        </span>
                                        <span class="block truncate text-xs font-normal text-slate-500">{{ $standing->entry->tenant?->name }}</span>
                                    </span>
                                </span>
                            </th>
                            <td class="px-3 py-3 text-center tabular-nums">{{ $standing->played }}</td>
                            <td class="px-3 py-3 text-center tabular-nums">{{ $standing->wins }}</td>
                            <td class="px-3 py-3 text-center tabular-nums">{{ $standing->draws }}</td>
                            <td class="px-3 py-3 text-center tabular-nums">{{ $standing->losses }}</td>
                            <td class="px-3 py-3 text-center tabular-nums">{{ $standing->goals_for }}</td>
                            <td class="px-3 py-3 text-center tabular-nums">{{ $standing->goals_against }}</td>
                            <td @class(['px-3 py-3 text-center font-semibold tabular-nums', 'text-emerald-700' => $goalDifference > 0, 'text-red-700' => $goalDifference < 0, 'text-slate-500' => $goalDifference === 0])>{{ $goalDifference > 0 ? '+' . $goalDifference : $goalDifference }}</td>
                            <td class="px-3 py-3 text-center">
                                <span @class(['inline-flex min-w-10 justify-center rounded-lg px-2 py-1 text-sm font-extrabold tabular-nums', 'bg-[#293B91] text-white' => $isLeader, 'bg-slate-100 text-[#172033]' => ! $isLeader])>{{ $standing->points }}</span>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        <p class="border-t border-slate-100 bg-slate-50 px-4 py-2 text-xs text-slate-500">P main · W menang · D seri · L kalah · GF gol memasukkan · GA gol kemasukan · GD selisih gol · Pts poin</p>
    </div>
    @if ($standings->contains('decided_by_draw', true))
        <p class="mt-3 text-xs text-slate-600">Diundi: urutan tim dengan nilai sama persis ditentukan lewat undian.</p>
    @endif
    <nav class="mt-4" aria-label="Navigasi halaman klasemen">{{ $standings->links() }}</nav>
@else
    <p class="mt-4 rounded-2xl border border-dashed border-slate-300 bg-white p-6 text-sm text-slate-600">Klasemen belum tersedia untuk kategori atau grup ini.</p>
@endif
