<article class="w-full p-4 sm:p-5" aria-label="Pertandingan #{{ $snapshot['match']['number'] }}">
    <div class="flex flex-wrap items-start justify-between gap-3">
        <div class="min-w-0">
            <p class="break-words text-sm font-bold text-primary-700 dark:text-primary-400">{{ $snapshot['competition']['name'] }}</p>
            <p class="mt-1 text-sm text-gray-600 dark:text-gray-300">
                {{ $snapshot['competition']['category'] }}
                @if ($snapshot['competition']['stage']) · {{ $snapshot['competition']['stage'] }} @endif
                · Match #{{ $snapshot['match']['number'] }}
            </p>
        </div>
        <span @class([
            'inline-flex min-h-7 items-center rounded-full border px-3 py-1 text-xs font-bold',
            'border-red-200 bg-red-50 text-red-800 dark:border-red-900 dark:bg-red-950 dark:text-red-200' => in_array($snapshot['match']['status'], ['live', 'cancelled'], true),
            'border-blue-200 bg-blue-50 text-blue-800 dark:border-blue-900 dark:bg-blue-950 dark:text-blue-200' => $snapshot['match']['status'] === 'awaiting_result',
            'border-emerald-200 bg-emerald-50 text-emerald-800 dark:border-emerald-900 dark:bg-emerald-950 dark:text-emerald-200' => $snapshot['match']['status'] === 'completed',
            'border-gray-200 bg-gray-100 text-gray-700 dark:border-gray-700 dark:bg-gray-800 dark:text-gray-200' => in_array($snapshot['match']['status'], ['scheduled', 'draft', 'postponed'], true),
        ])>{{ $snapshot['match']['status_label'] }}</span>
    </div>

    <div class="mt-5 grid grid-cols-[minmax(0,1fr)_auto_minmax(0,1fr)] items-center gap-3">
        <p class="min-w-0 break-words text-right text-sm font-bold text-gray-950 dark:text-white sm:text-base">{{ $snapshot['home']['name'] }}</p>
        <div class="min-w-20 text-center">
            @if ($snapshot['score_state'])
                <p class="text-2xl font-black tabular-nums text-gray-950 dark:text-white">{{ $snapshot['home']['score'] }} – {{ $snapshot['away']['score'] }}</p>
                <p class="mt-1 text-xs font-bold {{ $snapshot['score_state'] === 'official' ? 'text-emerald-700 dark:text-emerald-300' : 'text-amber-700 dark:text-amber-300' }}">{{ $snapshot['score_label'] }}</p>
                @if ($snapshot['penalties'])
                    <p class="mt-1 text-xs text-gray-600 dark:text-gray-300">Penalti {{ $snapshot['penalties']['home'] }} – {{ $snapshot['penalties']['away'] }}</p>
                @endif
            @else
                <p class="text-xs font-bold uppercase tracking-wider text-gray-400">vs</p>
            @endif
        </div>
        <p class="min-w-0 break-words text-left text-sm font-bold text-gray-950 dark:text-white sm:text-base">{{ $snapshot['away']['name'] }}</p>
    </div>

    <div class="mt-4 flex flex-wrap gap-x-4 gap-y-2 border-t border-gray-100 pt-3 text-sm text-gray-600 dark:border-gray-800 dark:text-gray-300">
        <span>{{ $snapshot['kickoff_at'] ? \App\Support\TenantTimezone::local(\Illuminate\Support\Carbon::parse($snapshot['kickoff_at']))->locale('id')->translatedFormat('d M Y, H:i') . ' WIB' : 'Jadwal belum ditentukan' }}</span>
        @if ($snapshot['venue']) <span>{{ $snapshot['venue'] }}</span> @endif
    </div>
</article>
