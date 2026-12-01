@php
    use Filament\Support\Facades\FilamentAsset;
    use Guava\Calendar\Enums\Context;
    use Filament\Support\Facades\FilamentColor;
    use Filament\Support\View\Components\ButtonComponent;

    $pollingAllowed = ! session()->has(\App\Services\LtsTenantImpersonationService::SESSION_KEY);
    $widgetAttributes = new \Illuminate\View\ComponentAttributeBag(
        $pollingAllowed ? ['wire:poll.10s' => 'refreshRecords'] : [],
    );
@endphp

<x-filament-widgets::widget {{ $widgetAttributes }}>
    <x-filament::section
        :after-header="$this->getCachedHeaderActionsComponent()"
        :footer="$this->getCachedFooterActionsComponent()"
    >
        @if ($heading = $this->getHeading())
            <x-slot name="heading">
                {{ $heading }}
            </x-slot>
        @endif

        {{-- ========================================================= --}}
        {{-- FILTER --}}
        {{-- ========================================================= --}}

        <div class="mb-5">
            <div class="grid grid-cols-1 gap-4 md:grid-cols-2">

                {{-- Kelompok Usia --}}
                <div>
                    <label
                        for="training-calendar-age-class"
                        class="mb-1.5 block text-sm font-medium text-gray-950 dark:text-white"
                    >
                        Kelompok Usia
                    </label>

                    <x-filament::input.wrapper>
                        <x-filament::input.select
                            id="training-calendar-age-class"
                            wire:model.live="selectedAgeClassId"
                        >
                            <option value="">
                                Pilih kelompok usia
                            </option>

                            @foreach ($this->ageClasses() as $ageClass)
                                <option value="{{ $ageClass->id }}">
                                    {{ $ageClass->name }}
                                </option>
                            @endforeach
                        </x-filament::input.select>
                    </x-filament::input.wrapper>
                </div>

                {{-- Tim --}}
                <div>
                    <label
                        for="training-calendar-squad"
                        class="mb-1.5 block text-sm font-medium text-gray-950 dark:text-white"
                    >
                        Tim
                    </label>

                    <x-filament::input.wrapper>
                        <x-filament::input.select
                            id="training-calendar-squad"
                            wire:model.live="selectedSquadId"
                            :disabled="blank($selectedAgeClassId)"
                        >
                            <option value="">
                                @if (blank($selectedAgeClassId))
                                    Pilih kelompok usia terlebih dahulu
                                @else
                                    Pilih tim
                                @endif
                            </option>

                            @foreach ($this->squads() as $squad)
                                <option value="{{ $squad->id }}">
                                    {{ $squad->name }}
                                </option>
                            @endforeach
                        </x-filament::input.select>
                    </x-filament::input.wrapper>
                </div>
            </div>


        </div>

        {{-- ========================================================= --}}
        {{-- EMPTY STATE --}}
        {{-- ========================================================= --}}

        @if (
            blank($selectedAgeClassId)
            || blank($selectedSquadId)
        )
            <div
                class="mb-4 rounded-xl border border-dashed border-gray-300 bg-gray-50 px-5 py-4 text-sm text-gray-600 dark:border-white/10 dark:bg-white/5 dark:text-gray-400"
            >
                Pilih kelompok usia dan tim untuk menampilkan jadwal latihan.
            </div>
        @endif

        {{-- ========================================================= --}}
        {{-- CALENDAR --}}
        {{-- ========================================================= --}}

        <div
            wire:ignore
            wire:key="training-session-calendar-{{ $selectedAgeClassId ?: 'none' }}-{{ $selectedSquadId ?: 'none' }}"
            data-calendar-widget
            data-training-session-calendar
            data-notification-session-id="{{ $notificationSessionId }}"
            data-notification-date="{{ $notificationDate }}"

            x-load

            x-load-src="{{ FilamentAsset::getAlpineComponentSrc(
                'calendar',
                'guava/calendar'
            ) }}"

            x-data="calendar({
                view: @js($this->getCalendarView()),

                locale: @js($this->getLocale()),

                firstDay: @js($this->getFirstDay()),

                dayMaxEvents: @js($this->getDayMaxEvents()),

                eventContent: @js($this->getEventContentJs()),

                eventClickEnabled: true,

                eventDragEnabled: false,

                eventResizeEnabled: false,

                noEventsClickEnabled: @js(
                    $this->isNoEventsClickEnabled()
                ),

                dateClickEnabled: @js(
                    $this->isDateClickEnabled()
                ),

                dateSelectEnabled: @js(
                    $this->isDateSelectEnabled()
                ),

                datesSetEnabled: @js(
                    $this->isDatesSetEnabled()
                ),

                viewDidMountEnabled: @js(
                    $this->isViewDidMountEnabled()
                ),

                eventAllUpdatedEnabled: @js(
                    $this->isEventAllUpdatedEnabled()
                ),

                hasDateClickContextMenu: @js(
                    $this->hasContextMenu(
                        Context::DateClick
                    )
                ),

                hasDateSelectContextMenu: @js(
                    $this->hasContextMenu(
                        Context::DateSelect
                    )
                ),

                hasEventClickContextMenu: false,

                hasNoEventsClickContextMenu: @js(
                    $this->hasContextMenu(
                        Context::NoEventsClick
                    )
                ),

                resources: @js(
                    $this->getResourcesJs()
                ),

                resourceLabelContent: @js(
                    $this->getResourceLabelContentJs()
                ),

                theme: @js(
                    $this->getTheme()
                ),

                options: @js(
                    $this->getOptions()
                ),

                eventAssetUrl: @js(
                    FilamentAsset::getAlpineComponentSrc(
                        'calendar-event',
                        'guava/calendar'
                    )
                ),
            })"

            @class(
                FilamentColor::getComponentClasses(
                    ButtonComponent::class,
                    'primary'
                )
            )
        >
            <div data-calendar></div>

            @if ($this->hasContextMenu())
                <x-guava-calendar::context-menu />
            @endif
        </div>

    </x-filament::section>

    <x-filament-actions::modals />
</x-filament-widgets::widget>
