@php
    use App\Enums\CompetitionCategoryFormat;

    $isGroupStage = $category->format() === CompetitionCategoryFormat::GroupKnockout;
    $firstPhaseName = $isGroupStage ? 'grup' : 'liga';
@endphp

<div class="space-y-4 text-left">
    <ol class="max-h-80 divide-y divide-gray-100 overflow-y-auto rounded-xl border border-gray-200 dark:divide-white/10 dark:border-white/10">
        @foreach ($qualifiers as $qualifier)
            <li wire:key="qualifier-{{ $qualifier['entry']->getKey() }}" data-qualifier-row class="flex items-center gap-3 px-3 py-2">
                <span class="flex size-6 shrink-0 items-center justify-center rounded-full bg-gray-100 text-xs font-semibold text-gray-700 dark:bg-white/10 dark:text-gray-200">{{ $qualifier['rank'] }}</span>
                <div class="min-w-0 flex-1">
                    <p class="truncate text-sm font-medium text-gray-950 dark:text-white">{{ $qualifier['entry']->tournamentTeam?->name ?? $qualifier['entry']->display_name }}</p>
                    <p class="truncate text-xs text-gray-500 dark:text-gray-400">{{ $qualifier['entry']->tenant?->name }}</p>
                </div>
                <div class="flex shrink-0 flex-col items-end gap-1 text-xs">
                    @if ($isGroupStage)
                        <span class="text-gray-600 dark:text-gray-300">{{ $qualifier['reason'] }}</span>
                    @endif
                    @if ($qualifier['advances_directly'])
                        <span class="rounded-md bg-success-50 px-1.5 py-0.5 font-medium text-success-700 dark:bg-success-500/10 dark:text-success-400">Lolos langsung</span>
                    @endif
                </div>
            </li>
        @endforeach
    </ol>

    <ul class="list-disc space-y-1 pl-5 text-sm text-gray-600 dark:text-gray-400">
        <li>Unggulan 1 bertemu lawan terlemah, dan unggulan 1 dan 2 baru bertemu di final.</li>
        @if ($isGroupStage)
            <li>Dua tim dari grup yang sama dihindari bertemu di babak pertama.</li>
        @endif
        <li>Setelah ini hasil {{ $firstPhaseName }} tidak bisa dikoreksi kecuali fase {{ $firstPhaseName }} dibuka kembali.</li>
    </ul>
</div>
