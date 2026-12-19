<div class="grid items-start gap-6 lg:grid-cols-[minmax(0,1.45fr)_minmax(300px,0.85fr)] lg:gap-8">
    <div class="space-y-7">
        @if ($category->isFinished())
            @php
                $podium = array_filter([
                    ['medal' => '🥇', 'label' => 'Juara', 'entry' => $category->champion],
                    ['medal' => '🥈', 'label' => 'Runner-up', 'entry' => $category->runnerUp],
                    ['medal' => '🥉', 'label' => 'Juara 3', 'entry' => $category->thirdPlace],
                ], fn (array $place): bool => $place['entry'] !== null);
            @endphp
            <section class="rounded-3xl border border-amber-200 bg-gradient-to-br from-amber-50 to-white p-5 sm:p-7" aria-labelledby="competition-podium-heading">
                <h2 id="competition-podium-heading" class="text-xl font-extrabold tracking-tight text-[#172033] sm:text-2xl">Juara {{ $category->name }}</h2>
                <ol class="mt-4 grid gap-3 sm:grid-cols-3">
                    @foreach ($podium as $place)
                        <li class="rounded-2xl border border-slate-200/80 bg-white p-4">
                            <span class="text-2xl" aria-hidden="true">{{ $place['medal'] }}</span>
                            <span class="mt-1 block text-xs font-bold uppercase tracking-wide text-slate-500">{{ $place['label'] }}</span>
                            <span class="mt-1 block text-base font-extrabold text-[#172033]">{{ $place['entry']->tournamentTeam?->name ?? $place['entry']->display_name }}</span>
                            <span class="block text-sm text-slate-600">{{ $place['entry']->tenant?->name }}</span>
                        </li>
                    @endforeach
                </ol>
            </section>
        @endif

        @if ($category->format()?->hasTwoPhases())
            <p class="rounded-2xl border border-slate-200/80 bg-white px-5 py-3 text-sm font-bold text-[#293B91]">
                Fase saat ini: {{ $category->isFinished() ? 'Selesai' : ucfirst($category->isFirstPhaseClosed() ? $category->format()->secondPhaseName() : $category->format()->firstPhaseName()) }}
            </p>
        @endif

        @php($descriptionHtml = $competition->renderedDescription())
        @if ($descriptionHtml !== null)
            <section class="rounded-3xl border border-slate-200/80 bg-white p-5 sm:p-7" aria-labelledby="competition-about-heading">
                <h2 id="competition-about-heading" class="text-xl font-extrabold tracking-tight text-[#172033] sm:text-2xl">Tentang kompetisi</h2>
                <div class="mt-4 max-w-3xl space-y-3 text-sm leading-7 text-slate-600 sm:text-base [&_a]:font-semibold [&_a]:text-[#293B91] [&_a]:underline [&_blockquote]:border-l-4 [&_blockquote]:border-slate-200 [&_blockquote]:pl-4 [&_blockquote]:italic [&_h2]:mt-5 [&_h2]:text-lg [&_h2]:font-bold [&_h2]:text-[#172033] [&_h3]:mt-4 [&_h3]:text-base [&_h3]:font-bold [&_h3]:text-[#172033] [&_li]:my-1 [&_ol]:list-decimal [&_ol]:pl-5 [&_strong]:font-semibold [&_strong]:text-[#172033] [&_ul]:list-disc [&_ul]:pl-5">{!! $descriptionHtml !!}</div>
            </section>
        @endif

        <section aria-labelledby="competition-matches-heading">
            <div class="mb-4 flex flex-wrap items-end justify-between gap-3">
                <div>
                    <h2 id="competition-matches-heading" class="text-xl font-extrabold tracking-tight text-[#172033] sm:text-2xl">Pertandingan</h2>
                    <p class="mt-1 text-sm text-slate-600">Lihat jadwal dan perkembangan pertandingan kategori ini.</p>
                </div>
                <a href="{{ route('public.competitions.matches', ['competition' => $competition->slug, 'category' => $category->slug]) }}" class="inline-flex min-h-11 items-center font-bold text-[#293B91] underline-offset-4 hover:text-[#C91D2E] hover:underline focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[#293B91]">Semua pertandingan <span aria-hidden="true" class="ml-1">→</span></a>
            </div>
            @if ($matches->isNotEmpty())
                <div class="grid grid-cols-1 gap-4">
                    @foreach ($matches as $match)
                        <x-football.match-card :match="$match" />
                    @endforeach
                </div>
            @else
                <p class="rounded-2xl border border-dashed border-slate-300 bg-white px-5 py-7 text-sm leading-relaxed text-slate-600">Jadwal pertandingan untuk kategori ini belum tersedia.</p>
            @endif
        </section>
    </div>

    <aside class="lg:sticky lg:top-24">
        <section class="rounded-3xl border border-slate-200/80 bg-white p-5 sm:p-6" aria-labelledby="competition-entries-heading">
            <div class="flex items-start justify-between gap-3 border-b border-slate-100 pb-4">
                <div>
                    <h2 id="competition-entries-heading" class="text-xl font-extrabold tracking-tight text-[#172033]">Tim peserta</h2>
                    <p class="mt-1 text-sm text-slate-600">{{ $category->approved_entries_count }} tim disetujui</p>
                </div>
                <span aria-hidden="true" class="flex size-10 shrink-0 items-center justify-center rounded-full bg-[#E8EEFF] text-sm font-extrabold text-[#293B91]">{{ $category->approved_entries_count }}</span>
            </div>

            @if ($entries->isNotEmpty())
                <ul class="divide-y divide-slate-100">
                    @foreach ($entries as $entry)
                        <li class="flex min-w-0 items-center gap-3 py-3 first:pt-4">
                            <span aria-hidden="true" class="flex size-10 shrink-0 items-center justify-center rounded-xl bg-[#F1F3F8] text-sm font-extrabold text-[#293B91]">{{ str($entry->tournamentTeam?->name ?? $entry->display_name)->substr(0, 1)->upper() }}</span>
                            <span class="min-w-0">
                                <span class="block break-words text-sm font-bold text-[#172033]">{{ $entry->tournamentTeam?->name ?? $entry->display_name }}</span>
                                <span class="mt-0.5 block truncate text-xs text-slate-500">{{ $entry->tenant?->name }}</span>
                            </span>
                        </li>
                    @endforeach
                </ul>
            @else
                <p class="py-5 text-sm leading-relaxed text-slate-600">Belum ada tim yang disetujui untuk kategori ini.</p>
            @endif

            <a href="{{ route('public.competitions.teams', ['competition' => $competition->slug, 'category' => $category->slug]) }}" class="mt-4 inline-flex min-h-11 w-full items-center justify-center rounded-full border border-[#293B91]/25 px-4 text-sm font-bold text-[#293B91] transition-colors hover:bg-[#E8EEFF] focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[#293B91]">Lihat semua peserta</a>
        </section>
    </aside>
</div>
