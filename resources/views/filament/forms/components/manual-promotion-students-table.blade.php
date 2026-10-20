@php
    $statePath = $getStatePath();
    $students = collect($students ?? [])->values();
    $studentIds = $students->pluck('student_id')->map(fn (mixed $id): string => (string) $id)->values()->all();
@endphp

<x-dynamic-component :component="$getFieldWrapperView()" :field="$field">
    <div
        x-data="{
            state: $wire.{{ $applyStateBindingModifiers("\$entangle('{$statePath}')") }},
            page: 1,
            perPage: 10,
            pageCount: Math.max(1, Math.ceil({{ $students->count() }} / 10)),
            allIds: @js($studentIds),
            selectedIds() {
                return (this.state ?? []).map((id) => String(id));
            },
            isSelected(id) {
                return this.selectedIds().includes(String(id));
            },
            toggleStudent(id, selected) {
                const ids = this.selectedIds().filter((selectedId) => selectedId !== String(id));

                if (selected) {
                    ids.push(String(id));
                }

                this.state = ids;
            },
            selectAll() {
                this.state = [...this.allIds];
            },
            clearAll() {
                this.state = [];
            },
        }"
        class="space-y-3"
    >
        <div class="flex flex-wrap items-center justify-between gap-3">
            <span class="text-sm text-gray-600 dark:text-gray-300">Pilih siswa yang siap dinaikkan</span>
            <div class="flex gap-2">
                <button
                    type="button"
                    x-on:click="selectAll()"
                    class="text-sm font-medium text-primary-600 hover:text-primary-500"
                >
                    Pilih semua
                </button>
                <button
                    type="button"
                    x-on:click="clearAll()"
                    class="text-sm font-medium text-gray-600 hover:text-gray-500"
                >
                    Batal pilih semua
                </button>
            </div>
        </div>

        @if ($students->isEmpty())
            <p class="text-sm text-gray-500">Tidak ada siswa siap naik.</p>
        @else
            <div class="overflow-x-auto rounded-lg border border-gray-200 dark:border-gray-700">
                <table class="w-full text-left text-sm">
                    <thead class="bg-gray-50 dark:bg-gray-800">
                        <tr>
                            <th class="w-12 px-3 py-2 font-medium">Pilih</th>
                            <th class="px-3 py-2 font-medium">Nama siswa</th>
                            <th class="px-3 py-2 font-medium">Usia</th>
                            <th class="px-3 py-2 font-medium">Tanggal lahir</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($students as $index => $student)
                            <tr
                                x-cloak
                                x-show="Math.ceil({{ $index + 1 }} / perPage) === page"
                                class="border-b border-gray-200 dark:border-gray-700"
                            >
                                <td class="px-3 py-2">
                                    <input
                                        type="checkbox"
                                        value="{{ $student['student_id'] }}"
                                        x-bind:checked="isSelected(@js((string) $student['student_id']))"
                                        x-on:change="toggleStudent(@js((string) $student['student_id']), $event.target.checked)"
                                        class="rounded border-gray-300 text-primary-600 shadow-sm focus:ring-primary-500"
                                    >
                                </td>
                                <td class="px-3 py-2">{{ $student['student_name'] }}</td>
                                <td class="px-3 py-2">{{ $student['age'] }} tahun</td>
                                <td class="px-3 py-2">{{ $student['birth_date'] ?? '-' }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>

            <div x-cloak x-show="pageCount > 1" class="flex items-center justify-between gap-3">
                <button
                    type="button"
                    x-on:click="page = Math.max(1, page - 1)"
                    x-bind:disabled="page === 1"
                    class="rounded-lg border border-gray-300 px-3 py-2 text-sm disabled:cursor-not-allowed disabled:opacity-50"
                >
                    Sebelumnya
                </button>
                <span class="text-sm text-gray-600 dark:text-gray-300" x-text="'Halaman ' + page + ' dari ' + pageCount"></span>
                <button
                    type="button"
                    x-on:click="page = Math.min(pageCount, page + 1)"
                    x-bind:disabled="page === pageCount"
                    class="rounded-lg border border-gray-300 px-3 py-2 text-sm disabled:cursor-not-allowed disabled:opacity-50"
                >
                    Berikutnya
                </button>
            </div>
        @endif
    </div>
</x-dynamic-component>
