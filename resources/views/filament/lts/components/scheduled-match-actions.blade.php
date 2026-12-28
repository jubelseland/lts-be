@php
    $canArrangeLineup = $page->canArrangeLineup($match);
    $canReschedule = $page->canReschedule($match);
@endphp
@if ($canArrangeLineup || $canReschedule)
    <div class="flex flex-wrap items-stretch gap-2">
        @if ($canArrangeLineup)
            <a href="{{ $page->matchOperationsUrl($match) }}"
                class="inline-flex min-h-9 flex-1 items-center justify-center whitespace-nowrap rounded-lg border border-primary-300 bg-white px-2 py-2 text-xs font-semibold text-primary-700 transition hover:bg-primary-50 focus:outline-none focus:ring-2 focus:ring-primary-500 dark:border-primary-700 dark:bg-gray-900 dark:text-primary-300 dark:hover:bg-gray-800">
                Atur susunan pemain
            </a>
        @endif
        @if ($canReschedule)
            <button type="button"
                wire:click="mountAction('reschedule', @js(['matchId' => (string) $match->getKey()]))"
                wire:loading.attr="disabled"
                title="Atur ulang jadwal"
                class="inline-flex min-h-9 items-center justify-center gap-1 only:flex-1 whitespace-nowrap rounded-lg border border-amber-300 bg-white px-2 py-2 text-xs font-semibold text-amber-700 transition hover:bg-amber-50 focus:outline-none focus:ring-2 focus:ring-amber-500 disabled:cursor-wait disabled:opacity-60 dark:border-amber-700 dark:bg-gray-900 dark:text-amber-300 dark:hover:bg-gray-800">
                <x-filament::icon icon="heroicon-o-arrow-path" class="size-4" />
                Atur ulang
            </button>
        @endif
    </div>
@endif
