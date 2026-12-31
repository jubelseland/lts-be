<x-filament-panels::page>
    <div class="space-y-6">
        <x-filament::section class="lts-competition-selector lts-competition-selector--compact">
            <div class="min-w-0">
                {{ $this->form }}
            </div>

            @if ($selectedCategory)
                <div class="mt-5 flex flex-wrap gap-2 border-t border-gray-100 pt-4 text-sm dark:border-gray-800">
                    <span class="rounded-lg bg-gray-100 px-3 py-1.5 font-medium text-gray-700 dark:bg-gray-800 dark:text-gray-200">{{ $isTwoPhase ? $selectedCategory->format()->getLabel() : ($selectedCategory->competitionTemplate?->format?->getLabel() ?? 'Format pertandingan belum dipilih') }}</span>
                    <span class="rounded-lg bg-gray-100 px-3 py-1.5 text-gray-600 dark:bg-gray-800 dark:text-gray-300">{{ $isTwoPhase ? $selectedCategory->knockout_qualifier_count . ' tim lolos ke ' . $secondPhaseName : 'Maksimal ' . ($selectedCategory->team_limit ?? '—') . ' tim' }}</span>
                    <span class="rounded-lg bg-gray-100 px-3 py-1.5 text-gray-600 dark:bg-gray-800 dark:text-gray-300">{{ $selectedCategory->entries()->approved()->count() }} tim disetujui</span>
                    @if ($bracket)
                        <span @class([
                            'rounded-lg px-3 py-1.5 font-semibold',
                            'bg-emerald-50 text-emerald-700 dark:bg-emerald-950 dark:text-emerald-300' => $bracket->status->value === 'locked',
                            'bg-amber-50 text-amber-700 dark:bg-amber-950 dark:text-amber-300' => $bracket->status->value === 'generated',
                        ])>{{ $bracket->status->value === 'locked' ? 'Bagan dikunci' : 'Draf bagan' }}</span>
                        <span class="rounded-lg bg-gray-100 px-3 py-1.5 text-gray-600 dark:bg-gray-800 dark:text-gray-300">{{ $rounds->count() }} babak</span>
                        <span class="rounded-lg bg-gray-100 px-3 py-1.5 text-gray-600 dark:bg-gray-800 dark:text-gray-300">{{ $tieProgress['completed'] }} dari {{ $tieProgress['total'] }} pertandingan selesai</span>
                    @endif
                </div>
            @elseif ($categories->isNotEmpty())
                <div class="mt-5 space-y-3 border-t border-gray-100 pt-5 dark:border-gray-800">
                    <div>
                        <h2 class="text-sm font-semibold text-gray-950 dark:text-white">Pilih cepat</h2>
                        <p class="text-sm text-gray-500 dark:text-gray-400">Klik salah satu kelompok usia untuk melihat atau membuat bagan CUP.</p>
                    </div>
                    <div class="grid gap-3 sm:grid-cols-2 xl:grid-cols-3">
                        @foreach ($categories as $category)
                            <button type="button" wire:key="bracket-category-{{ $category->getKey() }}" wire:click="selectCategory('{{ $category->getKey() }}')" wire:loading.attr="disabled"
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
                                        'bg-emerald-50 text-emerald-700 dark:bg-emerald-950 dark:text-emerald-300' => $category->bracket?->status->value === 'locked',
                                        'bg-amber-50 text-amber-700 dark:bg-amber-950 dark:text-amber-300' => $category->bracket?->status->value === 'generated',
                                        'bg-gray-100 text-gray-500 dark:bg-gray-700 dark:text-gray-400' => $category->bracket === null,
                                    ])>{{ match ($category->bracket?->status->value) { 'locked' => 'Bagan dikunci', 'generated' => 'Draf bagan', default => 'Belum ada bagan' } }}</span>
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

        @if ($selectedCategory && $bracket)
            <div class="flex flex-wrap items-center justify-between gap-4">
                <div>
                    <h2 class="text-xl font-bold tracking-tight text-gray-950 dark:text-white">{{ $selectedCategory->competition->name }} · {{ $selectedCategory->ageGroup->name }}</h2>
                    <p class="mt-1 text-sm text-gray-500 dark:text-gray-400">Pilih pertandingan untuk mengisi jadwal atau mencatat hasil langsung dari modal.</p>
                    @if ($bracket->status->value === 'generated')
                        <p class="mt-1 text-sm font-medium text-primary-700 dark:text-primary-300">Seret tim di babak pertama ke slot tim lain untuk menukar pasangan. Perubahan tersimpan otomatis. Jadwal bisa diatur setelah bagan dikunci.</p>
                    @endif
                </div>
                @if (auth('lts')->user()?->hasPermission('competitions.manage'))
                    @if ($bracket->status->value === 'generated')
                        <x-filament::button color="success" wire:click="mountAction('lockBracket')">
                            Kunci bagan
                        </x-filament::button>
                    @elseif ($canReopenBracket)
                        <x-filament::button color="warning" wire:click="mountAction('reopenBracket')">
                            Buka kunci bagan
                        </x-filament::button>
                    @else
                        <p class="text-sm text-gray-500 dark:text-gray-400">Susunan bagan sudah final karena ada pertandingan yang dijadwalkan atau dicatat.</p>
                    @endif
                @endif
            </div>

            @if ($champion)
                <div class="flex items-center gap-4 rounded-2xl border border-amber-200 bg-gradient-to-r from-amber-50 to-white p-4 dark:border-amber-900 dark:from-amber-950/40 dark:to-gray-900">
                    <span class="flex size-12 shrink-0 items-center justify-center rounded-full bg-amber-100 text-amber-600 dark:bg-amber-900/60 dark:text-amber-300">
                        <x-filament::icon icon="heroicon-o-trophy" class="size-6" />
                    </span>
                    <div class="min-w-0">
                        <p class="text-xs font-semibold uppercase tracking-wide text-amber-700 dark:text-amber-300">Juara</p>
                        <p class="truncate text-lg font-bold text-gray-950 dark:text-white">{{ $champion->display_name }}</p>
                    </div>
                </div>
            @endif

            @php
                $slotCount = max(2, count($openingPositions));
                $isHomeAway = $bracket->template->format->value === 'home_away';
                $hasScheduledMatch = $rounds->flatten(1)->contains(fn ($tie): bool => $tie->matches->contains(fn ($match): bool => $match->status->value === 'scheduled'));
                $slotHeightRem = $hasScheduledMatch ? ($isHomeAway ? 16 : 11) : ($isHomeAway ? 12 : 9);
            @endphp
            <div
                @if ($bracket->status->value === 'generated')
                    x-data="{
                        positions: @js($openingPositions),
                        dragging: null,
                        move(from, to) {
                            if (from === to) return;
                            const value = this.positions[from];
                            this.positions[from] = this.positions[to];
                            this.positions[to] = value;
                            $wire.reorder(this.positions).then((saved) => { if (Array.isArray(saved)) this.positions = saved; });
                        }
                    }"
                @endif
                class="overflow-x-auto rounded-2xl border border-gray-200 bg-gray-50/70 p-4 dark:border-gray-700 dark:bg-gray-950/40 sm:p-6">
                <div class="mx-auto flex w-max min-w-full items-start justify-center gap-8 py-2">
                    @php $roundIndex = 0; @endphp
                    @foreach ($rounds as $roundName => $ties)
                        <section class="relative w-72 shrink-0">
                            <h3 class="mb-3 flex min-h-10 items-center border-b border-gray-200 px-1 text-sm font-bold text-gray-700 dark:border-gray-700 dark:text-gray-200">{{ $roundName }}</h3>
                            @if ($roundIndex < $rounds->count() - 1)
                                    <svg aria-hidden="true" class="pointer-events-none absolute left-full top-[3.25rem] z-0 text-primary-300 dark:text-primary-700" width="2rem" height="{{ $slotCount * $slotHeightRem }}rem" viewBox="0 0 32 {{ $slotCount * $slotHeightRem }}" preserveAspectRatio="none">
                                    @foreach ($ties as $tieIndex => $connectorTie)
                                        @php
                                            $roundSpan = 2 ** $roundIndex;
                                                $sourceY = (($tieIndex * 2 * $roundSpan) + $roundSpan) * $slotHeightRem;
                                                $targetY = (((int) floor($tieIndex / 2) * 4 * $roundSpan) + (2 * $roundSpan)) * $slotHeightRem;
                                        @endphp
                                        <path d="M0 {{ $sourceY }} H16 V{{ $targetY }} H32" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" vector-effect="non-scaling-stroke" />
                                    @endforeach
                                </svg>
                            @endif
                                <div class="relative z-10 grid" style="grid-template-rows: repeat({{ $slotCount }}, minmax({{ $slotHeightRem }}rem, {{ $slotHeightRem }}rem))">
                                @foreach ($ties as $tieIndex => $tie)
                                    @php
                                        $roundSpan = 2 ** $roundIndex;
                                        $gridStart = ($tieIndex * 2 * $roundSpan) + $roundSpan;
                                    @endphp
                                    @include('filament.lts.components.bracket-tie-card', [
                                        'tie' => $tie,
                                        'bracket' => $bracket,
                                        'page' => $this,
                                        'canReorder' => $roundIndex === 0 && $bracket->status->value === 'generated',
                                        'style' => 'grid-row: ' . $gridStart . ' / span 2',
                                    ])
                                @endforeach
                            </div>
                            @php $roundIndex++; @endphp
                        </section>
                    @endforeach
                </div>
            </div>

            @if ($thirdPlaceTie)
                <section class="space-y-3">
                    <h3 class="flex items-center gap-2 text-sm font-bold text-gray-700 dark:text-gray-200">
                        <x-filament::icon icon="heroicon-o-trophy" class="size-5 text-amber-600 dark:text-amber-400" />
                        {{ $thirdPlaceTie->round->name }}
                    </h3>
                    <div class="w-72">
                        @include('filament.lts.components.bracket-tie-card', [
                            'tie' => $thirdPlaceTie,
                            'bracket' => $bracket,
                            'page' => $this,
                        ])
                    </div>
                </section>
            @endif
        @elseif ($selectedCategory)
            <x-filament::section
                icon="heroicon-o-squares-2x2"
                icon-color="primary"
                heading="Bagan belum dibuat"
                :description="$isTwoPhase ? 'Bagan ' . $secondPhaseName . ' dibuat otomatis saat fase ' . $firstPhaseName . ' ditutup.' : 'Bagan tersedia setelah sedikitnya dua tim disetujui dan batas pendaftaran ditutup.'"
            >
                @if ($isTwoPhase)
                    <x-slot name="footer">
                        <div class="flex justify-end">
                            <x-filament::button tag="a" :href="$leaguePageUrl" icon="heroicon-o-arrow-right-circle">
                                Buka Grup &amp; Jadwal
                            </x-filament::button>
                        </div>
                    </x-slot>
                @elseif (auth('lts')->user()?->hasPermission('competitions.manage'))
                    <x-slot name="footer">
                        <div class="flex justify-end">
                            <x-filament::button wire:click="generate" icon="heroicon-o-sparkles" wire:loading.attr="disabled">
                                Buat bagan otomatis
                            </x-filament::button>
                        </div>
                    </x-slot>
                @endif
            </x-filament::section>
        @elseif ($categories->isEmpty())
            <x-filament::section
                icon="heroicon-o-trophy"
                heading="Belum ada kompetisi CUP"
                description="Buat kompetisi CUP dan kelompok usia terlebih dahulu."
            />
        @endif
    </div>

    <x-filament-actions::modals />
</x-filament-panels::page>
