@php
    use Filament\Support\Icons\Heroicon;
    use Filament\View\PanelsIconAlias;
    use Illuminate\Support\Number;

    $displayUnreadNotificationsCount = $unreadNotificationsCount;
@endphp

<x-filament::icon-button
    :badge="null"
    color="gray"
    :icon="Heroicon::OutlinedBell"
    :icon-alias="PanelsIconAlias::TOPBAR_OPEN_DATABASE_NOTIFICATIONS_BUTTON"
    icon-size="lg"
    :label="
        $unreadNotificationsCount
        ? trans_choice('filament-panels::layout.actions.open_database_notifications.label_with_unread_count', $unreadNotificationsCount, ['count' => Number::format($unreadNotificationsCount, locale: app()->getLocale())])
        : __('filament-panels::layout.actions.open_database_notifications.label')
    "
    class="fi-topbar-database-notifications-btn"
>
    @if ($unreadNotificationsCount)
        <x-slot name="badge">
            <x-filament::badge
                color="primary"
                size="xs"
                x-show="unreadCount > 0"
                x-text="unreadCount"
            >
                {{ $displayUnreadNotificationsCount }}
            </x-filament::badge>
        </x-slot>
    @endif
</x-filament::icon-button>
