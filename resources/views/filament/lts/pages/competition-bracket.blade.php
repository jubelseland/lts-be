<x-filament-panels::page>
    <div class="space-y-6">
        <x-filament::section class="lts-competition-selector lts-competition-selector--compact">
            <div class="min-w-0">
                {{ $this->form }}
            </div>

            @if ($selectedCategory)
                <div class="mt-5 flex flex-wrap gap-2 border-t border-gray-100 pt-4 text-sm dark:border-gray-800">
                    <span class="rounded-lg bg-gray-100 px-3 py-1.5 font-medium text-gray-700 dark:bg-gray-800 dark:text-gray-200">{{ $selectedCategory->competitionTemplate?->name ?? 'Template belum dipilih' }}</span>
                    <span class="rounded-lg bg-gray-100 px-3 py-1.5 text-gray-600 dark:bg-gray-800 dark:text-gray-300">Maksimal {{ $selectedCategory->team_limit ?? '—' }} tim</span>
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
                        <x-filament::button color="success" wire:click="lock" wire:confirm="Kunci susunan bagan ini? Setelah dikunci, tim tidak dapat dipindah.">
                            Kunci bagan
                        </x-filament::button>
                    @elseif (! $bracket->ties()->whereHas('matches.result')->exists())
                        <x-filament::button color="warning" wire:click="reopen" wire:confirm="Buka kembali bagan agar susunan dapat diubah?">
                            Buka kunci bagan
                        </x-filament::button>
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
                $slotHeightRem = $bracket->template->format->value === 'home_away' ? 12 : 9;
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
                            $wire.reorder(this.positions);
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
                                    <article wire:key="bracket-tie-{{ $tie->getKey() }}" style="grid-row: {{ $gridStart }} / span 2" class="overflow-hidden self-center rounded-xl border border-gray-200 bg-white shadow-sm dark:border-gray-700 dark:bg-gray-900">
                                        <div class="flex items-center justify-between border-b border-gray-100 px-3 py-2 dark:border-gray-800">
                                            <span class="text-xs font-medium text-gray-500 dark:text-gray-400">Pertandingan {{ $tie->tie_number }}</span>
                                            @if ($tie->winner_entry_id)
                                                <span class="rounded-md bg-emerald-50 px-2 py-0.5 text-xs font-semibold text-emerald-700 dark:bg-emerald-950 dark:text-emerald-300">Selesai</span>
                                            @endif
                                        </div>
                                        <div class="px-3">
                                            @foreach ([$tie->homeEntry, $tie->awayEntry] as $side => $entry)
                                                @php
                                                    $positionIndex = (($tie->tie_number - 1) * 2) + $side;
                                                    $canDragTeam = $roundIndex === 0 && $bracket->status->value === 'generated' && $entry !== null;
                                                @endphp
                                                <div @class([
                                                    'flex min-h-14 items-center justify-between gap-2 py-2.5 text-sm',
                                                    'cursor-grab select-none active:cursor-grabbing hover:bg-primary-50/70 hover:ring-1 hover:ring-primary-200 dark:hover:bg-gray-800' => $canDragTeam,
                                                    'border-b border-gray-100 dark:border-gray-800' => $side === 0,
                                                    'font-semibold text-emerald-700 dark:text-emerald-300' => $entry && (string) $tie->winner_entry_id === (string) $entry->getKey(),
                                                    'text-gray-400' => ! $entry,
                                                ])
                                                    @if ($roundIndex === 0 && $bracket->status->value === 'generated')
                                                        x-bind:draggable="positions[{{ $positionIndex }}] !== null"
                                                        x-on:dragstart="dragging = {{ $positionIndex }}; $event.dataTransfer.effectAllowed = 'move'"
                                                        x-on:dragend="dragging = null"
                                                        x-on:dragover.prevent
                                                        x-on:drop.prevent="if (dragging !== null) { move(dragging, {{ $positionIndex }}); dragging = null; }"
                                                    @endif>
                                                    <span class="flex min-w-0 items-center gap-2">
                                                        @if ($entry?->tenant?->logo_path)
                                                            <img src="{{ \Illuminate\Support\Facades\Storage::disk('public')->url($entry->tenant->logo_path) }}" alt="" class="size-8 shrink-0 rounded-full border border-gray-100 object-cover dark:border-gray-700">
                                                        @endif
                                                        <span class="min-w-0 truncate">
                                                            <span class="block truncate">{{ $entry?->display_name ?? ($tie->home_source_tie_id || $tie->away_source_tie_id ? 'Menunggu pemenang' : 'Bye') }}</span>
                                                            @if ($entry?->tenant)
                                                                <span class="block truncate text-xs font-normal text-gray-500 dark:text-gray-400">{{ $entry->tenant->name }}</span>
                                                            @endif
                                                        </span>
                                                    </span>
                                                    @if ($entry && (string) $tie->winner_entry_id === (string) $entry->getKey())
                                                        <span class="shrink-0 text-xs">Lolos</span>
                                                    @endif
                                                </div>
                                            @endforeach
                                        </div>

                                        @if ($bracket->template->format->value === 'home_away' && $tie->matches->count() === 2
                                            && $tie->matches->every(fn ($leg): bool => $leg->result?->status?->value === 'confirmed'))
                                            @php
                                                $aggregateHome = 0;
                                                $aggregateAway = 0;
                                                foreach ($tie->matches as $leg) {
                                                    if ((string) $leg->home_entry_id === (string) $tie->home_entry_id) {
                                                        $aggregateHome += $leg->result->home_score;
                                                        $aggregateAway += $leg->result->away_score;
                                                    } else {
                                                        $aggregateHome += $leg->result->away_score;
                                                        $aggregateAway += $leg->result->home_score;
                                                    }
                                                }
                                            @endphp
                                            <p class="mx-3 mt-2 rounded-md bg-gray-100 px-3 py-2 text-center text-xs font-semibold text-gray-700 dark:bg-gray-800 dark:text-gray-200">
                                                Agregat {{ $aggregateHome }} – {{ $aggregateAway }}
                                                @if ($tie->matches->last()->result->decision_method->value === 'penalties') · ditentukan lewat adu penalti @endif
                                            </p>
                                        @endif

                                        @if ($tie->matches->isNotEmpty())
                                            <div class="space-y-2 p-3 pt-2">
                                                @foreach ($tie->matches as $match)
                                                    <div class="rounded-lg bg-gray-50 p-2.5 dark:bg-gray-800/80">
                                                        <div class="mb-2 flex items-center justify-between gap-2">
                                                            <span class="text-xs font-medium text-gray-500 dark:text-gray-400">
                                                                {{ $bracket->template->format->value === 'home_away' ? 'Leg ' . $match->leg_number . ' · ' : '' }}
                                                                {{ $match->kickoff_at?->format('d M Y, H:i') ?? 'Belum dijadwalkan' }}
                                                            </span>
                                                            <span @class([
                                                                'rounded-md px-2 py-0.5 text-xs font-medium',
                                                                'bg-gray-200 text-gray-700 dark:bg-gray-700 dark:text-gray-200' => $match->status->value === 'draft',
                                                                'bg-blue-50 text-blue-700 dark:bg-blue-950 dark:text-blue-300' => in_array($match->status->value, ['scheduled', 'live', 'awaiting_result'], true),
                                                                'bg-emerald-50 text-emerald-700 dark:bg-emerald-950 dark:text-emerald-300' => $match->status->value === 'completed',
                                                                'bg-amber-50 text-amber-700 dark:bg-amber-950 dark:text-amber-300' => $match->status->value === 'postponed',
                                                                'bg-red-50 text-red-700 dark:bg-red-950 dark:text-red-300' => $match->status->value === 'cancelled',
                                                            ])>{{ $match->status->getLabel() }}</span>
                                                        </div>
                                                        @if ($match->venue)
                                                            <p class="mb-2 truncate text-xs text-gray-500 dark:text-gray-400">{{ $match->venue->name }}</p>
                                                        @endif
                                                        @if ($match->result)
                                                            <p class="mb-2 text-center text-base font-bold tabular-nums text-gray-950 dark:text-white">{{ $match->result->home_score }} – {{ $match->result->away_score }}</p>
                                                        @endif
                                                        @if ($this->canManageMatch($match))
                                                            @php
                                                                $matchActionLabel = match ($match->status->value) {
                                                                    'draft', 'postponed' => 'Atur jadwal',
                                                                    'scheduled' => 'Mulai pertandingan',
                                                                    'live' => 'Catat gol dan hasil',
                                                                    'awaiting_result' => 'Isi hasil akhir',
                                                                    default => 'Kelola pertandingan',
                                                                };
                                                            @endphp
                                                            <button type="button"
                                                                wire:click="mountAction('matchInput', @js(['matchId' => (string) $match->getKey()]))"
                                                                wire:loading.attr="disabled"
                                                                class="inline-flex min-h-10 w-full items-center justify-center gap-2 rounded-lg bg-primary-600 px-3 py-2 text-sm font-semibold text-white transition hover:bg-primary-700 focus:outline-none focus:ring-2 focus:ring-primary-500 focus:ring-offset-2 disabled:cursor-wait disabled:opacity-60">
                                                                {{ $matchActionLabel }}
                                                            </button>
                                                        @elseif ($match->status->value === 'completed')
                                                            <p class="rounded-lg bg-emerald-50 px-3 py-2 text-center text-xs font-medium text-emerald-700 dark:bg-emerald-950 dark:text-emerald-300">Hasil resmi tersimpan</p>
                                                        @endif
                                                    </div>
                                                @endforeach
                                            </div>
                                        @endif
                                    </article>
                                @endforeach
                            </div>
                            @php $roundIndex++; @endphp
                        </section>
                    @endforeach
                </div>
            </div>
        @elseif ($selectedCategory)
            <x-filament::section
                icon="heroicon-o-squares-2x2"
                icon-color="primary"
                heading="Bagan belum dibuat"
                description="Bagan tersedia setelah sedikitnya dua tim disetujui dan batas pendaftaran ditutup."
            >
                @if (auth('lts')->user()?->hasPermission('competitions.manage'))
                    <x-slot name="footer">
                        <div class="flex justify-end">
                            <x-filament::button wire:click="generate" icon="heroicon-o-sparkles" wire:loading.attr="disabled">
                                Generate otomatis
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
