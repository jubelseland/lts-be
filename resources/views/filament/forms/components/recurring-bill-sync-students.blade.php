@php
    $statePath = $getStatePath();
    $students = collect($students ?? [])->values();
@endphp

<x-dynamic-component :component="$getFieldWrapperView()" :field="$field">
    <div
        x-data="{
            state: $wire.{{ $applyStateBindingModifiers("\$entangle('{$statePath}')") }},
            students: @js($students->all()),
            availableSearch: '',
            excludedSearch: '',
            excludedIds() {
                return (Array.isArray(this.state) ? this.state : []).map((id) => String(id));
            },
            isExcluded(id) {
                return this.excludedIds().includes(String(id));
            },
            availableStudents() {
                return this.students.filter((student) => ! this.isExcluded(student.student_id));
            },
            excludedStudents() {
                return this.students.filter((student) => this.isExcluded(student.student_id));
            },
            filteredStudents(isExcluded) {
                const students = isExcluded ? this.excludedStudents() : this.availableStudents();
                const search = (isExcluded ? this.excludedSearch : this.availableSearch).trim().toLocaleLowerCase('id-ID');

                if (! search) {
                    return students;
                }

                return students.filter((student) => `${student.student_name} ${student.class_name}`.toLocaleLowerCase('id-ID').includes(search));
            },
            excludeStudent(id) {
                this.state = [...this.excludedIds(), String(id)];
            },
            restoreStudent(id) {
                this.state = this.excludedIds().filter((excludedId) => excludedId !== String(id));
            },
        }"
        class="space-y-2"
    >
        <div class="ssb-recurring-bill-sync-grid">
            <section class="overflow-hidden rounded-lg border border-gray-200 dark:border-gray-700">
                <header class="space-y-2 border-b border-gray-200 px-3 py-2.5 dark:border-gray-700">
                    <div class="flex items-center justify-between gap-3">
                        <h3 class="text-sm font-semibold text-gray-950 dark:text-white">Siswa yang akan ditambahkan</h3>
                        <span class="min-w-7 rounded-full bg-primary-50 px-2 py-1 text-center text-xs font-semibold tabular-nums text-primary-700 dark:bg-primary-400/10 dark:text-primary-300" x-text="availableStudents().length"></span>
                    </div>
                    <input
                        type="search"
                        x-model.debounce.150ms="availableSearch"
                        aria-label="Cari siswa yang akan ditambahkan"
                        placeholder="Cari nama atau kelas..."
                        class="w-full rounded-lg border-gray-300 py-2 text-sm shadow-sm placeholder:text-gray-400 focus:border-primary-500 focus:ring-primary-500 dark:border-gray-600 dark:bg-gray-900 dark:text-white dark:placeholder:text-gray-500"
                    >
                </header>
                <div class="ssb-recurring-bill-sync-table-scroll">
                    <table class="w-full table-fixed text-left text-sm">
                        <thead class="sticky top-0 bg-gray-50 text-xs font-medium text-gray-600 dark:bg-gray-800 dark:text-gray-300">
                            <tr>
                                <th scope="col" class="w-[28%] px-2.5 py-2">Nama siswa</th>
                                <th scope="col" class="w-[34%] px-2.5 py-2">Kelas</th>
                                <th scope="col" class="w-[30%] px-2.5 py-2">Status tagihan</th>
                                <th scope="col" class="w-[8%] px-1 py-2"><span class="sr-only">Aksi</span></th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-100 dark:divide-gray-800">
                            <template x-for="student in filteredStudents(false)" :key="student.student_id">
                                <tr class="text-gray-700 dark:text-gray-200">
                                    <td class="break-words px-2.5 py-2 font-medium" x-text="student.student_name"></td>
                                    <td class="break-words px-2.5 py-2 text-gray-600 dark:text-gray-300" x-text="student.class_name"></td>
                                    <td class="px-2.5 py-2">
                                        <span class="inline-flex whitespace-nowrap rounded-full bg-warning-50 px-2 py-1 text-xs font-medium text-warning-700 dark:bg-warning-400/10 dark:text-warning-300" x-text="student.status"></span>
                                    </td>
                                    <td class="px-1 py-2 text-center">
                                        <button
                                            type="button"
                                            x-on:click="excludeStudent(student.student_id)"
                                            x-bind:aria-label="`Jangan tambahkan ${student.student_name}`"
                                            title="Jangan tambahkan"
                                            class="inline-flex size-7 items-center justify-center rounded-md text-danger-600 transition hover:bg-danger-50 focus:outline-none focus:ring-2 focus:ring-danger-500 dark:text-danger-400 dark:hover:bg-danger-400/10"
                                        >
                                            <x-filament::icon icon="heroicon-m-minus-circle" class="size-4" />
                                        </button>
                                    </td>
                                </tr>
                            </template>
                            <template x-if="filteredStudents(false).length === 0">
                                <tr>
                                    <td colspan="4" class="px-3 py-6 text-center text-sm text-gray-500 dark:text-gray-400" x-text="availableStudents().length === 0 ? 'Semua siswa sudah dipindahkan ke daftar tidak ditambahkan.' : 'Siswa tidak ditemukan.'"></td>
                                </tr>
                            </template>
                        </tbody>
                    </table>
                </div>
            </section>

            <section class="overflow-hidden rounded-lg border border-gray-200 dark:border-gray-700">
                <header class="space-y-2 border-b border-gray-200 px-3 py-2.5 dark:border-gray-700">
                    <div class="flex items-center justify-between gap-3">
                        <h3 class="text-sm font-semibold text-gray-950 dark:text-white">Siswa yang tidak ditambahkan</h3>
                        <span class="min-w-7 rounded-full bg-gray-100 px-2 py-1 text-center text-xs font-semibold tabular-nums text-gray-700 dark:bg-gray-700 dark:text-gray-200" x-text="excludedStudents().length"></span>
                    </div>
                    <input
                        type="search"
                        x-model.debounce.150ms="excludedSearch"
                        aria-label="Cari siswa yang tidak ditambahkan"
                        placeholder="Cari nama atau kelas..."
                        class="w-full rounded-lg border-gray-300 py-2 text-sm shadow-sm placeholder:text-gray-400 focus:border-primary-500 focus:ring-primary-500 dark:border-gray-600 dark:bg-gray-900 dark:text-white dark:placeholder:text-gray-500"
                    >
                </header>
                <div class="ssb-recurring-bill-sync-table-scroll">
                    <table class="w-full table-fixed text-left text-sm">
                        <thead class="sticky top-0 bg-gray-50 text-xs font-medium text-gray-600 dark:bg-gray-800 dark:text-gray-300">
                            <tr>
                                <th scope="col" class="w-[28%] px-2.5 py-2">Nama siswa</th>
                                <th scope="col" class="w-[34%] px-2.5 py-2">Kelas</th>
                                <th scope="col" class="w-[30%] px-2.5 py-2">Status tagihan</th>
                                <th scope="col" class="w-[8%] px-1 py-2"><span class="sr-only">Aksi</span></th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-100 dark:divide-gray-800">
                            <template x-for="student in filteredStudents(true)" :key="student.student_id">
                                <tr class="text-gray-700 dark:text-gray-200">
                                    <td class="break-words px-2.5 py-2 font-medium" x-text="student.student_name"></td>
                                    <td class="break-words px-2.5 py-2 text-gray-600 dark:text-gray-300" x-text="student.class_name"></td>
                                    <td class="px-2.5 py-2">
                                        <span class="whitespace-nowrap rounded-full bg-gray-100 px-2 py-1 text-xs font-medium text-gray-700 dark:bg-gray-700 dark:text-gray-200">Tidak ditambahkan</span>
                                    </td>
                                    <td class="px-1 py-2 text-center">
                                        <button
                                            type="button"
                                            x-on:click="restoreStudent(student.student_id)"
                                            x-bind:aria-label="`Tambahkan kembali ${student.student_name}`"
                                            title="Tambahkan kembali"
                                            class="inline-flex size-7 items-center justify-center rounded-md text-primary-600 transition hover:bg-primary-50 focus:outline-none focus:ring-2 focus:ring-primary-500 dark:text-primary-400 dark:hover:bg-primary-400/10"
                                        >
                                            <x-filament::icon icon="heroicon-m-arrow-uturn-left" class="size-4" />
                                        </button>
                                    </td>
                                </tr>
                            </template>
                            <template x-if="filteredStudents(true).length === 0">
                                <tr>
                                    <td colspan="4" class="px-3 py-6 text-center text-sm text-gray-500 dark:text-gray-400" x-text="excludedStudents().length === 0 ? 'Belum ada siswa yang tidak ditambahkan.' : 'Siswa tidak ditemukan.'"></td>
                                </tr>
                            </template>
                        </tbody>
                    </table>
                </div>
            </section>
        </div>
    </div>
</x-dynamic-component>
