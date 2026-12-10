<x-filament-panels::page>
    {{ $this->form }}

    <div role="tablist" aria-label="Statistik pemain" class="flex flex-wrap gap-2 border-b border-gray-200 dark:border-gray-700">
        @foreach ([
            'scorers' => 'Top Scorer',
            'discipline' => 'Disiplin',
            'appearances' => 'Penampilan',
        ] as $tab => $label)
            <button
                type="button"
                role="tab"
                id="statistics-tab-{{ $tab }}"
                aria-controls="statistics-panel"
                aria-selected="{{ $activeTab === $tab ? 'true' : 'false' }}"
                wire:click="selectTab('{{ $tab }}')"
                @class([
                    'px-4 py-2 text-sm font-medium border-b-2 transition-colors',
                    'border-primary-600 text-primary-700 dark:text-primary-400' => $activeTab === $tab,
                    'border-transparent text-gray-600 hover:text-gray-950 dark:text-gray-300 dark:hover:text-white' => $activeTab !== $tab,
                ])
            >
                {{ $label }}
            </button>
        @endforeach
    </div>

    <div id="statistics-panel" role="tabpanel" aria-labelledby="statistics-tab-{{ $activeTab }}" class="min-w-0 overflow-x-auto">
        {{ $this->table }}
    </div>
</x-filament-panels::page>
