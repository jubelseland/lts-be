@php
    $steps ??= [];
    $pageUrl ??= null;
    $current = collect($steps)->firstWhere('state', 'current');
@endphp

@if (count($steps) > 0)
    <x-filament::section>
        <x-slot name="heading">Panduan langkah</x-slot>
        <x-slot name="description">
            {{ $current ? 'Kerjakan langkah yang ditandai, lalu lanjut ke langkah berikutnya.' : 'Semua langkah selesai. Juara sudah ditetapkan.' }}
        </x-slot>

        <ol @class(['grid gap-8 sm:grid-cols-2', count($steps) === 6 ? 'xl:grid-cols-6' : 'xl:grid-cols-5']) aria-label="Panduan langkah kelompok usia">
            @foreach ($steps as $index => $step)
                <li @class([
                    'relative flex items-start gap-3 rounded-xl border p-3',
                    'border-emerald-200 bg-emerald-50/60 dark:border-emerald-900 dark:bg-emerald-950/30' => $step->state === 'done',
                    'border-primary-300 bg-primary-50 ring-2 ring-primary-500/20 dark:border-primary-700 dark:bg-primary-950/40' => $step->state === 'current',
                    'border-gray-200 bg-white dark:border-gray-800 dark:bg-gray-900' => $step->state === 'upcoming',
                ]) @if ($step->state === 'current') aria-current="step" @endif>
                    <span @class([
                        'flex size-8 shrink-0 items-center justify-center rounded-full text-sm font-bold',
                        'bg-emerald-500 text-white' => $step->state === 'done',
                        'bg-primary-600 text-white' => $step->state === 'current',
                        'bg-gray-100 text-gray-500 dark:bg-gray-800 dark:text-gray-400' => $step->state === 'upcoming',
                    ])>
                        @if ($step->state === 'done')
                            <x-filament::icon icon="heroicon-m-check" class="size-5" />
                        @else
                            {{ $index + 1 }}
                        @endif
                    </span>
                    <span class="min-w-0">
                        <span class="block text-sm font-semibold text-gray-950 dark:text-white">{{ $step->label }}</span>
                        <span class="mt-0.5 block text-xs text-gray-500 dark:text-gray-400">
                            {{ match ($step->state) { 'done' => 'Selesai', 'current' => 'Sedang dikerjakan', default => 'Belum' } }}
                        </span>
                    </span>
                    @unless ($loop->last)
                        <span aria-hidden="true" class="absolute -bottom-7 left-1/2 -translate-x-1/2 text-gray-400 sm:-right-7 sm:bottom-auto sm:left-auto sm:top-1/2 sm:translate-x-0 sm:-translate-y-1/2 dark:text-gray-500">
                            <x-filament::icon icon="heroicon-m-arrow-long-right" class="size-6 rotate-90 sm:rotate-0" />
                        </span>
                    @endunless
                </li>
            @endforeach
        </ol>

        @if ($current)
            <div class="mt-4 flex flex-col gap-3 rounded-xl bg-gray-50 p-4 sm:flex-row sm:items-center sm:justify-between dark:bg-white/5">
                <div class="min-w-0">
                    <p class="text-sm font-semibold text-gray-950 dark:text-white">Sekarang: {{ $current->label }}</p>
                    <p class="mt-1 text-sm text-gray-600 dark:text-gray-300">{{ $current->description }}</p>
                </div>
                @if ($current->url && ($pageUrl === null || strtok($current->url, '?') !== $pageUrl))
                    <x-filament::button tag="a" :href="$current->url" icon="heroicon-m-arrow-right" icon-position="after">
                        {{ $current->actionLabel ?? 'Kerjakan sekarang' }}
                    </x-filament::button>
                @endif
            </div>
        @endif
    </x-filament::section>
@endif
