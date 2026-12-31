<x-filament-panels::page>
    <div class="space-y-6">
        <x-filament::section class="lts-competition-selector lts-competition-selector--compact">
            <div class="min-w-0">
                {{ $this->form }}
            </div>

            @if ($selectedCategory)
                <div class="mt-5 flex flex-wrap gap-2 border-t border-gray-100 pt-4 text-sm dark:border-gray-800">
                    <span class="rounded-lg bg-gray-100 px-3 py-1.5 font-medium text-gray-700 dark:bg-gray-800 dark:text-gray-200">{{ $scheduleFormatLabel ?? 'Format pertandingan belum dipilih' }}</span>
                    @if ($isTwoPhase)
                        <span @class([
                            'rounded-lg px-3 py-1.5 font-semibold',
                            'bg-emerald-50 text-emerald-700 dark:bg-emerald-950 dark:text-emerald-300' => $selectedCategory->isFirstPhaseClosed(),
                            'bg-sky-50 text-sky-700 dark:bg-sky-950 dark:text-sky-300' => ! $selectedCategory->isFirstPhaseClosed(),
                        ])>{{ $selectedCategory->isFirstPhaseClosed() ? 'Fase ' . $firstPhaseName . ' ditutup · ' . $secondPhaseName : 'Fase ' . $firstPhaseName . ' berjalan' }}</span>
                    @endif
                    @if ($quotaSummary)
                        <span class="rounded-lg bg-indigo-50 px-3 py-1.5 font-semibold text-indigo-700 dark:bg-indigo-950 dark:text-indigo-300">Lolos: {{ $quotaSummary }}</span>
                    @endif
                    <span class="rounded-lg bg-gray-100 px-3 py-1.5 text-gray-600 dark:bg-gray-800 dark:text-gray-300">{{ $approvedCount }} tim disetujui</span>
                    <span class="rounded-lg bg-gray-100 px-3 py-1.5 text-gray-600 dark:bg-gray-800 dark:text-gray-300">{{ $groups->count() }} grup</span>
                    @if ($matchCount > 0)
                        <span class="rounded-lg bg-emerald-50 px-3 py-1.5 font-semibold text-emerald-700 dark:bg-emerald-950 dark:text-emerald-300">{{ $matchCount }} pertandingan dibuat</span>
                    @else
                        <span class="rounded-lg bg-amber-50 px-3 py-1.5 font-semibold text-amber-700 dark:bg-amber-950 dark:text-amber-300">Jadwal belum dibuat</span>
                    @endif
                </div>
            @elseif ($categories->isNotEmpty())
                <div class="mt-5 space-y-3 border-t border-gray-100 pt-5 dark:border-gray-800">
                    <div>
                        <h2 class="text-sm font-semibold text-gray-950 dark:text-white">Pilih cepat</h2>
                        <p class="text-sm text-gray-500 dark:text-gray-400">Klik salah satu kelompok usia untuk melihat klasemen dan jadwal pertandingan Liga.</p>
                    </div>
                    <div class="grid gap-3 sm:grid-cols-2 xl:grid-cols-3">
                        @foreach ($categories as $category)
                            <button type="button" wire:key="league-category-{{ $category->getKey() }}" wire:click="selectCategory('{{ $category->getKey() }}')" wire:loading.attr="disabled"
                                class="group flex flex-col gap-3 rounded-xl border border-gray-200 bg-gray-50/70 p-4 text-left transition hover:border-primary-300 hover:bg-white hover:shadow-md focus:outline-none focus-visible:ring-2 focus-visible:ring-primary-500 disabled:cursor-wait disabled:opacity-60 dark:border-gray-700 dark:bg-gray-800/50 dark:hover:border-primary-700 dark:hover:bg-gray-800">
                                <span class="min-w-0">
                                    <span class="block truncate text-sm font-semibold text-gray-950 dark:text-white">{{ $category->competition->name }}</span>
                                    <span class="mt-0.5 block truncate text-sm text-gray-500 dark:text-gray-400">{{ $category->ageGroup->name }}</span>
                                </span>
                                <span class="flex flex-wrap items-center gap-2 text-xs">
                                    <x-filament::badge :color="$category->competition->status->getColor()">{{ $category->competition->status->getLabel() }}</x-filament::badge>
                                    <span class="rounded-md bg-gray-100 px-2 py-0.5 font-medium text-gray-600 dark:bg-gray-700 dark:text-gray-300">{{ $category->approved_entries_count }} tim disetujui</span>
                                    <span @class([
                                        'rounded-md px-2 py-0.5 font-medium',
                                        'bg-emerald-50 text-emerald-700 dark:bg-emerald-950 dark:text-emerald-300' => $category->matches_count > 0,
                                        'bg-gray-100 text-gray-500 dark:bg-gray-700 dark:text-gray-400' => $category->matches_count === 0,
                                    ])>{{ $category->matches_count > 0 ? $category->matches_count . ' pertandingan' : 'Jadwal belum dibuat' }}</span>
                                </span>
                            </button>
                        @endforeach
                    </div>
                </div>
            @endif
        </x-filament::section>

        @if ($selectedCategory)
            @include('filament.lts.components.competition-status-flow', ['competition' => $selectedCategory->competition])
            @include('filament.lts.components.category-step-guide', ['steps' => $guideSteps, 'pageUrl' => $guidePageUrl])
        @endif

        @if ($categories->isEmpty())
            <x-filament::section
                icon="heroicon-o-trophy"
                heading="Belum ada kompetisi Liga"
                description="Buat kompetisi dengan jenis Liga, lalu pilih template Liga pada kelompok usianya."
            />
        @elseif ($selectedCategory)
            <header class="space-y-1">
                <h2 class="text-xl font-bold tracking-tight text-gray-950 dark:text-white">{{ $selectedCategory->competition->name }} · {{ $selectedCategory->ageGroup->name }}</h2>
                <p class="text-sm text-gray-500 dark:text-gray-400">Jadwal dibuat dari tim yang disetujui. Klasemen dihitung otomatis setelah hasil pertandingan dikonfirmasi.</p>
                <div class="flex flex-wrap items-center gap-3 pt-2">
                    @if ($groups->isNotEmpty() && $matchCount === 0 && $hasLeagueTemplate && $approvedCount >= 2 && auth('lts')->user()?->hasPermission('matches.manage') && ! $groups->contains(fn ($g): bool => $g->groupEntries->where('entry.status', \App\Enums\CompetitionEntryStatus::Approved)->count() < 2) && $unassignedApprovedEntries->isEmpty())
                        <x-filament::button wire:click="mountAction('generateSchedule')" icon="heroicon-o-sparkles" wire:loading.attr="disabled">
                            Buat jadwal otomatis
                        </x-filament::button>
                    @endif
                    @if ($scheduleBlocker)
                        <p class="text-sm text-amber-700 dark:text-amber-300">Jadwal belum bisa dibuat: {{ $scheduleBlocker }}</p>
                    @endif
                    @foreach ([
                        $this->closePhaseAction,
                        $this->reopenPhaseAction,
                        $this->decideGroupTieAction,
                        $this->decideBestRankedAction,
                        $this->clearBestRankedDecisionAction,
                        $this->finishLeagueAction,
                        $this->finishLeagueManuallyAction,
                        $this->reopenLeagueAction,
                        $this->viewStandingsAction,
                    ] as $headerAction)
                        @if ($headerAction->isVisible())
                            {{ $headerAction }}
                        @endif
                    @endforeach
                    @if ($finishBlocker)
                        <p class="text-sm text-amber-700 dark:text-amber-300">{{ $finishBlocker }}</p>
                    @endif
                    @if ($structureWarning && $structureWarning !== $finishBlocker)
                        <p class="text-sm text-amber-700 dark:text-amber-300">{{ $structureWarning }}</p>
                    @endif
                </div>
            </header>

            @unless ($hasLeagueTemplate)
                <div class="rounded-xl border border-amber-200 bg-amber-50 p-4 text-sm text-amber-900 dark:border-amber-900 dark:bg-amber-950/40 dark:text-amber-200">
                    Pilih template Liga satu putaran atau Liga kandang dan tandang pada pengaturan kelompok usia kompetisi sebelum membuat jadwal.
                </div>
            @endunless

            @if ($approvedCount < 2 && $matchCount === 0)
                <div class="rounded-xl border border-blue-200 bg-blue-50 p-4 text-sm text-blue-900 dark:border-blue-900 dark:bg-blue-950/40 dark:text-blue-200">
                    Minimal dua tim harus disetujui sebelum jadwal Liga dapat dibuat.
                </div>
            @endif

            @if ($matchCount > 0)
                <section class="space-y-4 rounded-2xl border border-gray-200 bg-white p-4 shadow-sm dark:border-gray-700 dark:bg-gray-900 sm:p-5">
                    <div class="flex flex-col gap-3 sm:flex-row sm:items-end sm:justify-between">
                        <div class="w-full sm:max-w-sm">
                            {{ $this->teamFilterForm }}
                        </div>
                        <p class="text-sm text-gray-500 dark:text-gray-400">Pilih pekan untuk melihat jadwal pertandingan.</p>
                    </div>

                    <div role="tablist" aria-label="Pekan pertandingan" class="flex gap-2 overflow-x-auto border-b border-gray-200 pb-1 dark:border-gray-700">
                        @foreach ($weekOptions as $weekKey => $weekLabel)
                            <button
                                type="button"
                                role="tab"
                                aria-selected="{{ $activeWeek === (string) $weekKey ? 'true' : 'false' }}"
                                wire:click="$set('weekFilter', '{{ $weekKey }}')"
                                @class([
                                    'shrink-0 border-b-2 px-4 py-2.5 text-sm font-semibold transition-colors focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary-500',
                                    'border-primary-600 text-primary-700 dark:text-primary-300' => $activeWeek === (string) $weekKey,
                                    'border-transparent text-gray-500 hover:border-gray-300 hover:text-gray-800 dark:text-gray-400 dark:hover:text-gray-200' => $activeWeek !== (string) $weekKey,
                                ])
                            >{{ $weekLabel }}</button>
                        @endforeach
                    </div>
                </section>
            @endif

            @if ($groups->isEmpty() && $matchCount > 0)
                @php
                    $leagueMatchGroups = $unassignedMatches->groupBy(fn ($match) => $match->matchday ? 'Pekan ' . $match->matchday : 'Pertandingan');
                    $leagueStandings = $standingsByGroup->get('all', collect());
                @endphp
                @include('filament.lts.pages.partials.competition-league-section', ['sectionTitle' => 'Klasemen Liga', 'leagueStandings' => $leagueStandings, 'leagueMatchGroups' => $leagueMatchGroups])
            @elseif ($groups->isNotEmpty() && $matchCount === 0)
                @include('filament.lts.pages.partials.competition-league-groups-board')
            @elseif ($groups->isNotEmpty())
                <div class="grid gap-6 2xl:grid-cols-2">
                    @foreach ($groups as $group)
                        @php
                            $leagueMatches = $matchesByGroup->get((string) $group->getKey(), collect());
                            $leagueMatchGroups = $leagueMatches->groupBy(fn ($match) => $match->matchday ? 'Pekan ' . $match->matchday : 'Pekan belum ditentukan');
                            $leagueStandings = $standingsByGroup->get((string) $group->getKey(), collect());
                        @endphp
                        @include('filament.lts.pages.partials.competition-league-section', ['sectionTitle' => $group->name, 'leagueStandings' => $leagueStandings, 'leagueMatchGroups' => $leagueMatchGroups])
                    @endforeach
                </div>
            @elseif ($matchCount === 0 && ($canGenerateGroups || $canGenerateUngroupedSchedule))
                <x-filament::section
                    icon="heroicon-o-sparkles"
                    icon-color="primary"
                    :heading="match (true) {
                        $requiresGroups => 'Buat grup dulu',
                        $usesGroups => 'Jadwal & grup siap dibuat',
                        default => 'Jadwal liga siap dibuat',
                    }"
                    :description="match (true) {
                        $requiresGroups => 'CUP dengan fase grup wajib membagi tim ke grup sebelum jadwal dibuat. Buat grup otomatis, lalu atur ulang lewat drag & drop bila perlu.',
                        $usesGroups => 'Saat ini belum ada grup (0 grup), sehingga semua tim disetujui akan masuk ke 1 klasemen Liga tunggal. Anda dapat langsung membuat jadwal atau membagi tim ke beberapa grup otomatis terlebih dahulu.',
                        default => 'Semua tim disetujui bermain dalam 1 klasemen Liga. Tim teratas lolos ke playoff setelah fase liga ditutup.',
                    }"
                >
                    <x-slot name="footer">
                        <div class="flex flex-wrap justify-end gap-2">
                            @if ($canGenerateGroups)
                                <x-filament::button
                                    type="button"
                                    color="gray"
                                    wire:click="mountAction('generateGroups')"
                                    icon="heroicon-o-squares-plus"
                                    wire:loading.attr="disabled"
                                >
                                    Buat &amp; acak grup otomatis
                                </x-filament::button>
                            @endif

                            @if ($canGenerateUngroupedSchedule)
                                <x-filament::button wire:click="mountAction('generateSchedule')" icon="heroicon-o-sparkles" wire:loading.attr="disabled">
                                    Buat jadwal otomatis
                                </x-filament::button>
                            @endif
                        </div>
                    </x-slot>
                </x-filament::section>
            @else
                <x-filament::section
                    icon="heroicon-o-information-circle"
                    heading="Jadwal belum dapat dibuat"
                    :description="$usesGroups
                        ? 'Pastikan template Liga sudah aktif dan minimal dua tim sudah disetujui. Jika kompetisi memakai grup, tempatkan semua tim yang disetujui melalui modul Grup.'
                        : 'Pastikan format pertandingan Liga sudah aktif dan minimal dua tim sudah disetujui.'"
                />
            @endif
        @endif
    </div>

    <x-filament-actions::modals />
</x-filament-panels::page>
