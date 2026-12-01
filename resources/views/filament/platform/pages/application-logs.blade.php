<x-filament-panels::page>
    <div class="mb-5">
        <h2 class="text-lg font-semibold text-gray-950 dark:text-white">Pantau aktivitas backend</h2>
        <p class="mt-1 text-sm text-gray-600 dark:text-gray-400">
            Buka Detail untuk membaca dan menyalin log lengkap.
        </p>
    </div>

    <div class="ssb-profile-tabs">
        <x-filament::tabs>
            @foreach ($this->getCachedTabs() as $tab)
                <x-filament::tabs.item
                    :badge="$tab->getBadge()"
                    :badge-color="$tab->getBadgeColor()"
                    :active="$this->activeTab === $tab->getId()"
                    wire:click="$set('activeTab', '{{ $tab->getId() }}')"
                >
                    {{ $tab->getLabel() }}
                </x-filament::tabs.item>
            @endforeach
        </x-filament::tabs>
    </div>

    {{ $this->table }}
</x-filament-panels::page>
