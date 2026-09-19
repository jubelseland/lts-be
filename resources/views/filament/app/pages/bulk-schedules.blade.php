<x-filament-panels::page>
    <div class="mx-auto w-full max-w-7xl space-y-6">
        <div class="rounded-xl border border-gray-200 bg-white p-5 shadow-sm">
            <div class="grid gap-5 md:grid-cols-2">
                <div>
                    <label for="bulk-schedule-squad" class="fi-fo-field-wrp-label">Tim latihan</label>
                    <select
                        id="bulk-schedule-squad"
                        wire:model.live="squadId"
                        class="fi-select-input mt-2 block w-full rounded-lg border border-gray-300 bg-white px-3 py-2.5 text-sm text-gray-900 shadow-sm focus:border-primary-500 focus:outline-none focus:ring-2 focus:ring-primary-100"
                    >
                        <option value="">Pilih tim latihan</option>
                        @foreach ($this->squads() as $squad)
                            <option value="{{ $squad->getKey() }}">{{ \App\Filament\App\Resources\Schedules\ScheduleResource::squadOptionLabel($squad) }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <span class="fi-fo-field-wrp-label">Periode akademik aktif</span>
                    @if ($activePeriodLabel !== null)
                        <div class="mt-2 rounded-lg border border-success-200 bg-success-50 px-3 py-2 text-sm text-success-800">
                            {{ $activePeriodLabel }}
                        </div>
                    @else
                        <div class="mt-2 rounded-lg border border-warning-200 bg-warning-50 px-3 py-2 text-sm text-warning-800">
                            Belum ada periode akademik aktif.
                        </div>
                    @endif
                </div>
            </div>
        </div>

        <div class="rounded-xl border border-gray-200 bg-white p-5 shadow-sm">
            <div class="flex flex-col gap-1 sm:flex-row sm:items-center sm:justify-between">
                <div>
                    <h2 class="text-base font-semibold text-gray-950">Matriks jadwal mingguan</h2>
                    <p class="mt-1 text-sm text-gray-500">Klik salah satu hari untuk menambahkan jadwal pada tim dan periode akademik aktif.</p>
                </div>
                @if (blank($squadId) || blank($trainingPeriodId))
                    <span class="text-sm font-medium text-warning-700">Pilih tim dan pastikan periode aktif tersedia</span>
                @else
                    <span class="text-sm font-medium text-success-700">Siap menambahkan jadwal</span>
                @endif
            </div>
        </div>

        @php($scheduleStatuses = $this->scheduleStatuses())

        <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-4 xl:grid-cols-7">
            @foreach (\App\Filament\App\Resources\Schedules\ScheduleResource::dayOptions() as $day => $label)
                @php($status = $scheduleStatuses[$day])
                <button
                    type="button"
                    wire:click="chooseDay({{ $day }})"
                    @disabled(blank($squadId) || blank($trainingPeriodId))
                    class="group rounded-xl border border-gray-200 bg-white p-5 text-left shadow-sm transition hover:border-primary-500 hover:shadow-md hover:ring-2 hover:ring-primary-100 disabled:cursor-not-allowed disabled:opacity-50"
                >
                    <span class="block text-sm font-semibold text-gray-950 group-hover:text-primary-700">{{ $label }}</span>
                    <span class="mt-2 block text-xs font-medium leading-5 {{ $status['count'] > 0 ? 'text-success-700' : 'text-gray-500' }}">{{ $status['label'] }}</span>
                    @if ($status['detail'] !== null)
                        <span class="mt-1 block text-xs leading-5 text-gray-500">{{ $status['detail'] }}</span>
                    @else
                        <span class="mt-1 block text-xs leading-5 text-gray-500">Klik untuk mengatur</span>
                    @endif
                </button>
            @endforeach
        </div>
    </div>
</x-filament-panels::page>
