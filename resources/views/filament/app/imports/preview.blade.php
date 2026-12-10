@if ($previewError)
    <div class="rounded-lg border border-danger-300 bg-danger-50 p-4 text-sm text-danger-700 dark:border-danger-700 dark:bg-danger-950 dark:text-danger-200">
        {{ $previewError }}
    </div>
@elseif ($preview !== [])
    @php
        $rows = collect($preview['rows']);
        $groups = [
            [
                'title' => 'Data sesuai',
                'description' => 'Baris ini lolos validasi dan akan diimpor.',
                'rows' => $rows->where('is_valid', true)->values(),
                'count' => $preview['valid_count'],
                'valid' => true,
            ],
            [
                'title' => 'Data perlu diperbaiki',
                'description' => 'Baris ini tidak akan diimpor. Perbaiki di file Excel lalu import ulang hanya baris ini.',
                'rows' => $rows->where('is_valid', false)->values(),
                'count' => $preview['invalid_count'],
                'valid' => false,
            ],
        ];
    @endphp

    <div class="space-y-6">
        <div class="flex flex-wrap items-center justify-between gap-3 rounded-lg border border-gray-200 bg-gray-50 p-4 dark:border-white/10 dark:bg-white/5">
            <div>
                <h3 class="text-base font-semibold text-gray-950 dark:text-white">Ringkasan preview</h3>
                @if ($hint !== '')
                    <p class="text-sm text-gray-500 dark:text-gray-400">{{ $hint }}</p>
                @endif
            </div>
            <div class="flex flex-wrap gap-2 text-sm">
                <span class="rounded-full bg-success-50 px-3 py-1 font-medium text-success-700 dark:bg-success-400/10 dark:text-success-300">
                    {{ $preview['valid_count'] }} sesuai
                </span>
                <span class="rounded-full bg-danger-50 px-3 py-1 font-medium text-danger-700 dark:bg-danger-400/10 dark:text-danger-300">
                    {{ $preview['invalid_count'] }} perlu diperbaiki
                </span>
            </div>
        </div>

        @foreach ($preview['errors'] as $error)
            <div class="rounded-lg border border-danger-300 bg-danger-50 p-3 text-sm text-danger-700 dark:border-danger-700 dark:bg-danger-950 dark:text-danger-200">
                {{ $error }}
            </div>
        @endforeach

        @if ($preview['invalid_count'] > 0 && $reportUrl)
            <div class="flex flex-wrap items-center justify-between gap-3 rounded-lg border border-warning-300 bg-warning-50 p-4 text-sm text-warning-800 dark:border-warning-700 dark:bg-warning-400/10 dark:text-warning-200">
                <p>{{ $preview['invalid_count'] }} baris akan dilewati. Unduh daftar baris bermasalah, perbaiki, lalu import ulang hanya baris tersebut.</p>
                <x-filament::button tag="a" :href="$reportUrl" target="_blank" icon="heroicon-o-arrow-down-tray" color="warning" size="sm">
                    Unduh baris bermasalah
                </x-filament::button>
            </div>
        @endif

        @foreach ($groups as $group)
            @continue($preview['rows'] === [])

            <section class="space-y-3">
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <div>
                        <h3 class="font-semibold {{ $group['valid'] ? 'text-success-700 dark:text-success-300' : 'text-danger-700 dark:text-danger-300' }}">
                            {{ $group['title'] }}
                        </h3>
                        <p class="text-sm text-gray-500 dark:text-gray-400">{{ $group['description'] }}</p>
                    </div>
                    <span class="rounded-full bg-gray-100 px-3 py-1 text-sm font-medium text-gray-700 dark:bg-white/10 dark:text-gray-200">
                        {{ $group['count'] }} baris
                    </span>
                </div>

                @if ($group['rows']->isEmpty())
                    <p class="rounded-lg border border-dashed border-gray-300 p-4 text-sm text-gray-500 dark:border-white/20 dark:text-gray-400">
                        Tidak ada baris pada kelompok ini.
                    </p>
                @else
                    <div class="overflow-x-auto rounded-lg border border-gray-200 dark:border-white/10">
                        <table class="w-full divide-y divide-gray-200 text-left text-sm dark:divide-white/10" style="min-width: {{ max(900, (count($columns) + 2) * 150) }}px">
                            <thead class="bg-gray-50 text-xs font-semibold uppercase text-gray-600 dark:bg-white/5 dark:text-gray-300">
                                <tr>
                                    <th class="px-3 py-3">Baris</th>
                                    @foreach ($columns as $column)
                                        <th class="px-3 py-3">{{ $column['label'] }}</th>
                                    @endforeach
                                    <th class="px-3 py-3">Keterangan</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-gray-100 bg-white dark:divide-white/5 dark:bg-gray-900">
                                @foreach ($group['rows']->take($displayLimit) as $row)
                                    <tr @class(['bg-danger-50/60 dark:bg-danger-400/5' => ! $row['is_valid']])>
                                        <td class="whitespace-nowrap px-3 py-3 text-gray-500">{{ $row['row_number'] }}</td>
                                        @foreach ($columns as $column)
                                            <td @class([
                                                'px-3 py-3',
                                                'font-medium text-gray-950 dark:text-white' => $column['strong'] ?? false,
                                                'whitespace-nowrap font-mono' => $column['mono'] ?? false,
                                            ])>{{ filled($row[$column['key']] ?? null) ? $row[$column['key']] : '—' }}</td>
                                        @endforeach
                                        <td class="max-w-sm px-3 py-3">
                                            @if ($row['is_valid'])
                                                <span class="font-medium text-success-700 dark:text-success-300">{{ $readyLabel }}</span>
                                            @else
                                                <ul class="list-inside list-disc space-y-1 text-danger-700 dark:text-danger-300">
                                                    @foreach ($row['errors'] as $rowError)
                                                        <li>{{ $rowError }}</li>
                                                    @endforeach
                                                </ul>
                                            @endif
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>

                    @if ($group['rows']->count() > $displayLimit)
                        <p class="text-xs text-gray-500 dark:text-gray-400">
                            Menampilkan {{ $displayLimit }} dari {{ $group['rows']->count() }} baris. Seluruh baris tetap diproses.
                        </p>
                    @endif
                @endif
            </section>
        @endforeach
    </div>
@else
    <div class="rounded-lg border border-dashed border-gray-300 p-6 text-center text-sm text-gray-500 dark:border-white/20 dark:text-gray-400">
        Unggah file Excel pada langkah Upload untuk melihat preview {{ $unit }}.
    </div>
@endif
