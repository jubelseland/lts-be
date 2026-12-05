@php
    $groupOptions = $groups->mapWithKeys(fn ($g): array => [(string) $g->getKey() => $g->name])->all();
    $hasIncompleteGroup = $groups->contains(fn ($g): bool => $g->groupEntries->where('entry.status', \App\Enums\CompetitionEntryStatus::Approved)->count() < 2);
@endphp

<section
    x-data="{
        draggingEntryId: null,
        dragOverGroupId: null,
        startDrag(event, entryId) {
            this.draggingEntryId = entryId;
            if (event.dataTransfer) {
                event.dataTransfer.effectAllowed = 'move';
                event.dataTransfer.setData('text/plain', entryId);
            }
        },
        endDrag() {
            this.draggingEntryId = null;
            this.dragOverGroupId = null;
        },
        dropOnGroup(event, targetGroupId, position = null) {
            const entryId = this.draggingEntryId || (event.dataTransfer ? event.dataTransfer.getData('text/plain') : null);
            this.endDrag();
            if (! entryId || ! targetGroupId) {
                return;
            }
            $wire.moveTeamToGroup(entryId, targetGroupId, position);
        }
    }"
    class="space-y-5 rounded-2xl border border-gray-200 bg-white p-5 shadow-sm dark:border-gray-700 dark:bg-gray-900"
>
    <div class="flex flex-col gap-4 border-b border-gray-100 pb-4 dark:border-gray-800 lg:flex-row lg:items-center lg:justify-between">
        <div>
            <h3 class="text-lg font-bold text-gray-950 dark:text-white">Pembagian Grup Liga</h3>
            <p class="mt-1 text-sm text-gray-500 dark:text-gray-400">
                @if ($canManageGroups)
                    Tarik dan lepas (drag &amp; drop) kartu tim antar grup untuk menyesuaikan peserta sebelum jadwal dibuat.
                @else
                    Daftar grup dan peserta sebelum jadwal dibuat. Pengubahan grup hanya dapat dilakukan selama masa Pendaftaran.
                @endif
            </p>
        </div>

        <div class="flex flex-wrap items-center gap-2">
            @if ($canGenerateGroups)
                <x-filament::button
                    type="button"
                    color="gray"
                    icon="heroicon-o-arrow-path"
                    wire:click="mountAction('generateGroups')"
                    wire:loading.attr="disabled"
                >
                    Acak / Buat ulang grup
                </x-filament::button>
            @endif

            @if ($canManageGroups)
                <x-filament::button
                    type="button"
                    color="danger"
                    outlined
                    icon="heroicon-o-trash"
                    wire:click="clearGroups"
                    wire:confirm="Hapus semua grup dan kembalikan ke 1 klasemen Liga tanpa grup?"
                    wire:loading.attr="disabled"
                >
                    Hapus grup (1 klasemen)
                </x-filament::button>
            @endif

            @if ($hasLeagueTemplate && $approvedCount >= 2 && auth('lts')->user()?->hasPermission('matches.manage'))
                <x-filament::button
                    type="button"
                    icon="heroicon-o-sparkles"
                    wire:click="generateSchedule"
                    wire:confirm="Buat jadwal Liga untuk semua grup sesuai susunan saat ini? Susunan grup dan jadwal tidak dapat digenerate ulang setelah dibuat."
                    wire:loading.attr="disabled"
                    :disabled="$hasIncompleteGroup || $unassignedApprovedEntries->isNotEmpty()"
                >
                    Generate jadwal otomatis
                </x-filament::button>
            @endif
        </div>
    </div>

    @if ($hasIncompleteGroup || $unassignedApprovedEntries->isNotEmpty())
        <div class="rounded-xl border border-amber-200 bg-amber-50 p-4 text-sm text-amber-900 dark:border-amber-900 dark:bg-amber-950/40 dark:text-amber-200">
            @if ($unassignedApprovedEntries->isNotEmpty())
                Masih ada {{ $unassignedApprovedEntries->count() }} tim yang belum masuk ke grup. Tarik atau pindahkan ke salah satu grup sebelum membuat jadwal.
            @else
                Setiap grup harus memiliki minimal 2 tim disetujui sebelum jadwal otomatis dapat dibuat.
            @endif
        </div>
    @endif

    @if ($unassignedApprovedEntries->isNotEmpty())
        <div class="rounded-xl border border-dashed border-amber-300 bg-amber-50/50 p-4 dark:border-amber-800 dark:bg-amber-950/20">
            <h4 class="mb-3 text-xs font-bold uppercase tracking-wide text-amber-800 dark:text-amber-300">Tim belum masuk grup</h4>
            <div class="grid gap-2.5 sm:grid-cols-2 lg:grid-cols-3">
                @foreach ($unassignedApprovedEntries as $entry)
                    @php
                        $entryId = (string) $entry->getKey();
                    @endphp
                    <div
                        @if ($canManageGroups)
                            draggable="true"
                            @dragstart="startDrag($event, '{{ $entryId }}')"
                            @dragend="endDrag()"
                        @endif
                        class="flex items-center justify-between gap-2 rounded-xl border border-amber-200 bg-white px-3 py-2.5 shadow-xs dark:border-amber-800 dark:bg-gray-900 {{ $canManageGroups ? 'cursor-grab active:cursor-grabbing' : '' }}"
                    >
                        <div class="flex min-w-0 items-center gap-2">
                            @if ($canManageGroups)
                                <x-filament::icon icon="heroicon-o-bars-3" class="h-4 w-4 shrink-0 text-gray-400" />
                            @endif
                            <span class="truncate text-sm font-semibold text-gray-900 dark:text-white">{{ $entry->participantLabel() }}</span>
                        </div>
                        @if ($canManageGroups)
                            <select
                                aria-label="Pindahkan {{ $entry->participantLabel() }} ke grup"
                                class="rounded-lg border-gray-300 py-1 pl-2 pr-7 text-xs dark:border-gray-700 dark:bg-gray-800 dark:text-gray-200"
                                x-on:change="if ($event.target.value) { $wire.moveTeamToGroup('{{ $entryId }}', $event.target.value); }"
                            >
                                <option value="">Pilih grup...</option>
                                @foreach ($groupOptions as $optionId => $optionName)
                                    <option value="{{ $optionId }}">{{ $optionName }}</option>
                                @endforeach
                            </select>
                        @endif
                    </div>
                @endforeach
            </div>
        </div>
    @endif

    <div class="grid gap-4 md:grid-cols-2 xl:grid-cols-3">
        @foreach ($groups as $group)
            @php
                $groupId = (string) $group->getKey();
                $entries = $group->groupEntries
                    ->filter(fn ($assignment): bool => $assignment->entry !== null && $assignment->entry->status === \App\Enums\CompetitionEntryStatus::Approved)
                    ->values();
            @endphp

            <div
                @if ($canManageGroups)
                    @dragover.prevent="dragOverGroupId = '{{ $groupId }}'"
                    @dragleave="if ($el === $event.target || ! $el.contains($event.relatedTarget)) { dragOverGroupId = null; }"
                    @drop.prevent="dropOnGroup($event, '{{ $groupId }}')"
                    :class="dragOverGroupId === '{{ $groupId }}'
                        ? 'border-primary-500 bg-primary-50/40 ring-2 ring-primary-500/30 dark:bg-primary-950/30'
                        : 'border-gray-200 bg-gray-50/70 dark:border-gray-700 dark:bg-gray-800/40'"
                @else
                    class="border-gray-200 bg-gray-50/70 dark:border-gray-700 dark:bg-gray-800/40"
                @endif
                class="flex flex-col rounded-2xl border p-4 transition"
            >
                <div class="mb-3 flex items-center justify-between gap-2 border-b border-gray-200/80 pb-2.5 dark:border-gray-700">
                    <h4 class="text-base font-bold text-gray-950 dark:text-white">{{ $group->name }}</h4>
                    <span @class([
                        'rounded-full px-2.5 py-0.5 text-xs font-semibold',
                        'bg-emerald-100 text-emerald-700 dark:bg-emerald-950 dark:text-emerald-300' => $entries->count() >= 2,
                        'bg-amber-100 text-amber-800 dark:bg-amber-950 dark:text-amber-300' => $entries->count() < 2,
                    ])>
                        {{ $entries->count() }} tim
                    </span>
                </div>

                <div class="flex flex-1 flex-col gap-2">
                    @forelse ($entries as $assignment)
                        @php
                            $entry = $assignment->entry;
                            $entryId = (string) $entry->getKey();
                        @endphp
                        <div
                            @if ($canManageGroups)
                                draggable="true"
                                @dragstart="startDrag($event, '{{ $entryId }}')"
                                @dragend="endDrag()"
                                @drop.stop.prevent="dropOnGroup($event, '{{ $groupId }}', {{ $loop->index }})"
                                :class="draggingEntryId === '{{ $entryId }}' ? 'opacity-50 ring-2 ring-primary-500' : ''"
                            @endif
                            class="flex items-center justify-between gap-2 rounded-xl border border-gray-200 bg-white px-3 py-2.5 shadow-xs transition hover:border-primary-300 dark:border-gray-700 dark:bg-gray-900 {{ $canManageGroups ? 'cursor-grab active:cursor-grabbing' : '' }}"
                        >
                            <div class="flex min-w-0 items-center gap-2.5">
                                @if ($canManageGroups)
                                    <x-filament::icon icon="heroicon-o-bars-3" class="h-4 w-4 shrink-0 text-gray-400" />
                                @endif
                                <span class="inline-flex h-6 w-6 shrink-0 items-center justify-center rounded-full bg-gray-100 text-xs font-bold text-gray-600 dark:bg-gray-800 dark:text-gray-300">
                                    {{ $loop->iteration }}
                                </span>
                                <span class="truncate text-sm font-semibold text-gray-900 dark:text-white">
                                    {{ $entry->participantLabel() }}
                                </span>
                            </div>

                            @if ($canManageGroups && count($groupOptions) > 1)
                                <select
                                    aria-label="Pindahkan {{ $entry->participantLabel() }}"
                                    class="shrink-0 rounded-lg border-gray-300 py-1 pl-2 pr-7 text-xs text-gray-700 dark:border-gray-700 dark:bg-gray-800 dark:text-gray-200"
                                    x-on:change="if ($event.target.value && $event.target.value !== '{{ $groupId }}') { $wire.moveTeamToGroup('{{ $entryId }}', $event.target.value); }"
                                >
                                    @foreach ($groupOptions as $optionId => $optionName)
                                        <option value="{{ $optionId }}" @selected($optionId === $groupId)>{{ $optionName }}</option>
                                    @endforeach
                                </select>
                            @endif
                        </div>
                    @empty
                        <div class="flex flex-1 items-center justify-center rounded-xl border border-dashed border-gray-300 px-3 py-6 text-center text-xs text-gray-500 dark:border-gray-700 dark:text-gray-400">
                            Tarik tim ke {{ $group->name }} di sini
                        </div>
                    @endforelse
                </div>
            </div>
        @endforeach
    </div>
</section>
