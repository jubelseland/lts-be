<x-filament-panels::page>
    {{ $this->form }}

    @php($summary = $this->summary())

    @if ($summary)
        <dl class="grid grid-cols-1 gap-4 sm:grid-cols-2 xl:grid-cols-5">
            @foreach ([
                'total_invoiced' => 'Ditagihkan',
                'total_received' => 'Diterima',
                'outstanding' => 'Belum dibayar',
                'total_expenses' => 'Pengeluaran',
                'net_cash' => 'Net Kas',
            ] as $key => $label)
                <div class="rounded-xl bg-white p-5 shadow-sm ring-1 ring-gray-950/5 dark:bg-gray-900 dark:ring-white/10">
                    <dt class="text-sm font-medium text-gray-500 dark:text-gray-400">{{ $label }}</dt>
                    <dd class="mt-2 text-xl font-semibold tracking-tight text-gray-950 dark:text-white">
                        {{ $this->money($summary[$key]) }}
                    </dd>
                </div>
            @endforeach
        </dl>
    @else
        <div class="rounded-xl bg-white p-6 text-sm text-gray-600 shadow-sm ring-1 ring-gray-950/5 dark:bg-gray-900 dark:text-gray-300 dark:ring-white/10">
            Pilih kompetisi untuk melihat ringkasan keuangan.
        </div>
    @endif
</x-filament-panels::page>
