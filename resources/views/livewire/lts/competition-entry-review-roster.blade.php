<section aria-labelledby="competition-entry-roster-heading" class="space-y-3">
    <div class="flex flex-wrap items-end justify-between gap-2">
        <div>
            <h2 id="competition-entry-roster-heading" class="text-base font-semibold text-gray-950 dark:text-white">Daftar siswa</h2>
            <p class="text-sm text-gray-500 dark:text-gray-400">Total {{ number_format($totalStudents, 0, ',', '.') }} siswa dalam roster aktif.</p>
        </div>
    </div>

    @if ($rosters->isNotEmpty())
        <div class="overflow-x-auto rounded-xl border border-gray-200 dark:border-gray-700">
            <table class="w-full divide-y divide-gray-200 text-left text-sm dark:divide-gray-700">
                <thead class="bg-gray-50 text-gray-600 dark:bg-gray-800 dark:text-gray-300">
                    <tr>
                        <th scope="col" class="px-4 py-3 font-medium">Nama siswa</th>
                        <th scope="col" class="px-4 py-3 font-medium">No. punggung</th>
                        <th scope="col" class="px-4 py-3 font-medium">Status roster</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-200 bg-white dark:divide-gray-700 dark:bg-gray-900">
                    @foreach ($rosters as $roster)
                        <tr>
                            <td class="px-4 py-3 font-medium text-gray-950 dark:text-white">{{ $roster->studentName() ?: '—' }}</td>
                            <td class="px-4 py-3 text-gray-600 dark:text-gray-300">{{ $roster->jersey_number ?? '—' }}</td>
                            <td class="px-4 py-3 text-gray-600 dark:text-gray-300">{{ $roster->status->getLabel() }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>

        @if ($rosters->hasPages())
            <div>{{ $rosters->links() }}</div>
        @endif
    @else
        <div class="rounded-xl border border-dashed border-gray-300 px-4 py-8 text-center text-sm text-gray-500 dark:border-gray-700 dark:text-gray-400">
            Belum ada siswa pada roster aktif pendaftaran ini.
        </div>
    @endif
</section>
