@php
    $style ??= null;
    $canReorder ??= false;
@endphp
<article wire:key="bracket-tie-{{ $tie->getKey() }}" @if ($style) style="{{ $style }}" @endif class="overflow-hidden self-center rounded-xl border border-gray-200 bg-white shadow-sm dark:border-gray-700 dark:bg-gray-900">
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
                $canDragTeam = $canReorder && $entry !== null;
            @endphp
            <div @class([
                'flex min-h-14 items-center justify-between gap-2 py-2.5 text-sm',
                'cursor-grab select-none active:cursor-grabbing hover:bg-primary-50/70 hover:ring-1 hover:ring-primary-200 dark:hover:bg-gray-800' => $canDragTeam,
                'border-b border-gray-100 dark:border-gray-800' => $side === 0,
                'font-semibold text-emerald-700 dark:text-emerald-300' => $entry && (string) $tie->winner_entry_id === (string) $entry->getKey(),
                'text-gray-400' => ! $entry,
            ])
                @if ($canReorder)
                    x-bind:draggable="positions[{{ $positionIndex }}] !== null"
                    x-on:dragstart="dragging = {{ $positionIndex }}; $event.dataTransfer.effectAllowed = 'move'"
                    x-on:dragend="dragging = null"
                    x-on:dragover.prevent
                    x-on:drop.prevent="if (dragging !== null) { move(dragging, {{ $positionIndex }}); dragging = null; }"
                @endif>
                <span class="flex min-w-0 items-center gap-2">
                    @if ($entry?->tenant?->logo_path)
                        <img src="{{ \App\Support\TenantLogoStorage::url($entry->tenant->logo_path) }}" alt="" class="size-8 shrink-0 rounded-full border border-gray-100 object-cover dark:border-gray-700">
                    @endif
                    <span class="min-w-0 truncate">
                        <span class="block truncate">{{ $entry?->display_name ?? ($tie->home_source_tie_id || $tie->away_source_tie_id ? 'Menunggu hasil' : 'Lolos langsung') }}</span>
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

    @if ($tie->matches->count() === 2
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
                            {{ $tie->matches->count() === 2 ? 'Leg ' . $match->leg_number . ' · ' : '' }}
                            {{ $match->kickoff_at ? \App\Support\TenantTimezone::local($match->kickoff_at)->locale('id')->translatedFormat('d M Y, H:i') . ' WIB' : 'Belum dijadwalkan' }}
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
                        <p class="mb-2 text-center text-base font-bold tabular-nums text-gray-950 dark:text-white">{{ $match->result->home_score }} – {{ $match->result->away_score }}
                            @if ($match->result->home_penalty_score !== null && $match->result->away_penalty_score !== null)
                                <span class="block text-xs font-medium text-gray-500 dark:text-gray-400">Adu penalti {{ $match->result->home_penalty_score }} – {{ $match->result->away_penalty_score }}</span>
                            @endif
                        </p>
                    @endif
                    @if ($match->status->value === 'scheduled')
                        <div class="mb-2 empty:hidden">
                            @include('filament.lts.components.scheduled-match-actions', ['match' => $match, 'page' => $page])
                        </div>
                    @endif
                    @if ($match->status->value === 'scheduled' && $selectedCategory->competition->status !== \App\Enums\CompetitionStatus::Active)
                        <p class="rounded-lg bg-amber-50 px-3 py-2 text-center text-xs font-medium text-amber-700 dark:bg-amber-950 dark:text-amber-300">Menunggu kompetisi berjalan</p>
                    @elseif ($page->canManageMatch($match))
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
