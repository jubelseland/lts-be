<div class="space-y-4">
    <div class="flex items-end justify-between gap-3">
        <div>
            <p class="text-xs font-semibold uppercase tracking-wide text-gray-500 dark:text-gray-400">Izin dipilih</p>
            <p class="mt-1 text-3xl font-bold tabular-nums text-gray-950 dark:text-white">
                {{ $selectedCount }}<span class="text-lg font-semibold text-gray-400"> / {{ $totalCount }}</span>
            </p>
        </div>
        @if ($selectedCount === 0)
            <x-filament::badge color="gray">Belum ada akses</x-filament::badge>
        @elseif ($isReadOnly)
            <x-filament::badge color="info">Hanya lihat</x-filament::badge>
        @else
            <x-filament::badge color="warning">Bisa mengubah data</x-filament::badge>
        @endif
    </div>

    <div class="h-1.5 overflow-hidden rounded-full bg-gray-100 dark:bg-gray-800" role="progressbar" aria-valuenow="{{ $selectedCount }}" aria-valuemin="0" aria-valuemax="{{ $totalCount }}" aria-label="Izin dipilih">
        <div class="h-full rounded-full bg-primary-600 transition-all" style="width: {{ $totalCount > 0 ? round($selectedCount / $totalCount * 100) : 0 }}%"></div>
    </div>

    <ul class="divide-y divide-gray-100 text-sm dark:divide-gray-800">
        @foreach ($groupRows as $row)
            <li class="flex items-center justify-between gap-3 py-2">
                <span @class(['text-gray-700 dark:text-gray-200' => $row['selected'] > 0, 'text-gray-400 dark:text-gray-500' => $row['selected'] === 0])>{{ $row['title'] }}</span>
                <span @class(['tabular-nums font-medium', 'text-primary-600 dark:text-primary-400' => $row['selected'] > 0, 'text-gray-400 dark:text-gray-500' => $row['selected'] === 0])>{{ $row['selected'] }}/{{ $row['total'] }}</span>
            </li>
        @endforeach
    </ul>
</div>
