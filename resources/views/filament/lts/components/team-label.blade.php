@php
    $teamName = $entry?->tournamentTeam?->name ?? $entry?->display_name ?? $placeholder;
    $schoolName = $entry?->tournamentTeam !== null ? $entry->tenant?->name : null;
@endphp
<span class="block min-w-0">
    <span class="block break-words">{{ $teamName }}</span>
    @if (filled($schoolName))
        <span class="block break-words text-xs font-normal text-gray-500 dark:text-gray-400">{{ $schoolName }}</span>
    @endif
</span>
