<x-filament::section
    icon="heroicon-o-clipboard-document-check"
    heading="Apa yang perlu diundi?"
    description="Undian hanya dipakai kalau dua tim atau lebih nilainya sama persis. Kamu mengundi di lapangan, lalu mencatat hasilnya di sini."
    compact
>
    <div class="space-y-4">
        <div class="flex items-start gap-3">
            <x-filament::badge :color="$guide['tone']">
                {{ ['danger' => 'Perlu tindakan', 'success' => 'Aman', 'gray' => 'Menunggu'][$guide['tone']] }}
            </x-filament::badge>
            <p class="text-sm font-semibold text-gray-950 dark:text-white">{{ $guide['headline'] }}</p>
        </div>

        <div class="grid gap-3 lg:grid-cols-2">
            @foreach (array_filter([...$guide['groups'], $guide['bestRanked']]) as $section)
                <div
                    wire:key="draw-guide-{{ $section['id'] ?? 'best-ranked' }}"
                    @class([
                        'flex flex-col gap-3 rounded-xl border p-4',
                        'border-danger-300 dark:border-danger-500/40' => $section['tone'] === 'danger',
                        'border-gray-200 dark:border-white/10' => $section['tone'] !== 'danger',
                    ])
                >
                    <div class="flex items-center justify-between gap-3">
                        <h3 class="text-sm font-bold text-gray-950 dark:text-white">{{ \Illuminate\Support\Str::ucfirst($section['name']) }}</h3>
                        <x-filament::badge :color="$section['tone']">{{ $section['badge'] }}</x-filament::badge>
                    </div>

                    <ul class="space-y-2">
                        @foreach ($section['items'] as $item)
                            <li class="text-sm">
                                <p class="font-medium text-gray-950 dark:text-white">{{ $item['title'] }}</p>
                                <p class="text-gray-500 dark:text-gray-400">{{ $item['detail'] }}</p>
                            </li>
                        @endforeach
                    </ul>

                    <div class="mt-auto text-sm">
                        @if ($section['id'] === null)
                            <x-filament::link :href="$leagueUrl" icon="heroicon-m-arrow-right" icon-position="after">Buka Grup &amp; Jadwal</x-filament::link>
                        @elseif ($section['id'] !== $selectedGroupId)
                            <x-filament::link :href="$groupUrls[$section['id']]" icon="heroicon-m-arrow-right" icon-position="after">Buka tabel {{ $section['name'] }}</x-filament::link>
                        @else
                            <p class="text-gray-500 dark:text-gray-400">
                                Tabelnya sedang tampil di bawah.
                                @if ($section['tone'] === 'danger' || $section['tone'] === 'warning')
                                    Klik "Putuskan urutan" di baris tim yang seri.
                                @endif
                            </p>
                        @endif
                    </div>
                </div>
            @endforeach
        </div>
    </div>
</x-filament::section>
