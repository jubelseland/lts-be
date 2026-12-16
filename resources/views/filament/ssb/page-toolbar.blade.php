@php
    $panelId = filament()->getCurrentPanel()?->getId();
    $isTenantPanel = $panelId === 'ssb';
    // An operator viewing an SSB must not register their own browser for that SSB's pushes.
    $offersPush = ! ($isTenantPanel && session()->has(\App\Services\LtsTenantImpersonationService::SESSION_KEY));
@endphp

<div
    class="ssb-page-toolbar"
    x-data="{
        openSearch() {
            window.dispatchEvent(new CustomEvent('open-global-search-modal', {
                detail: { id: 'global-search-modal::plugin' },
                bubbles: true,
            }));
        },
    }"
    x-on:keydown.window="
        if ((event.ctrlKey || event.metaKey) && event.key.toLowerCase() === 'k') {
            event.preventDefault();
            openSearch();
        }
    "
    x-on:keydown.escape.window="if (window.matchMedia('(max-width: 1023px)').matches) { $store.sidebar.close() }"
>
    @if ($offersPush)
        @php
            $firebaseWebConfig = config('services.firebase.web');
            $pushTokenUrl = route(($isTenantPanel ? 'filament' : $panelId) . '.push-tokens.store', absolute: false);
            $firebasePublicConfig = [
                'enabled' => (bool) ($firebaseWebConfig['enabled'] ?? false),
                'apiKey' => $firebaseWebConfig['api_key'] ?? null,
                'authDomain' => $firebaseWebConfig['auth_domain'] ?? null,
                'projectId' => $firebaseWebConfig['project_id'] ?? null,
                'storageBucket' => $firebaseWebConfig['storage_bucket'] ?? null,
                'messagingSenderId' => $firebaseWebConfig['messaging_sender_id'] ?? null,
                'appId' => $firebaseWebConfig['app_id'] ?? null,
                'vapidKey' => $firebaseWebConfig['vapid_key'] ?? null,
                'panel' => $panelId,
                'registerUrl' => $pushTokenUrl,
                'removeUrl' => $pushTokenUrl,
            ];
        @endphp
        <script id="ssb-firebase-web-config" type="application/json">
            @json($firebasePublicConfig)
        </script>
    @endif

    <div class="ssb-page-toolbar__start">
        <button
            type="button"
            class="ssb-page-toolbar__toggle"
            x-on:click="$store.sidebar.isOpen ? $store.sidebar.close() : $store.sidebar.open()"
            x-bind:aria-expanded="$store.sidebar.isOpen"
            aria-controls="fi-main-sidebar"
            aria-label="Toggle sidebar"
        >
            <x-filament::icon
                :icon="\Filament\Support\Icons\Heroicon::OutlinedBars3"
                class="h-5 w-5"
            />
        </button>

        <button
            type="button"
            class="ssb-navigation-search"
            x-on:click="openSearch()"
            aria-label="Cari menu atau data"
        >
            <x-filament::icon
                :icon="\Filament\Support\Icons\Heroicon::OutlinedMagnifyingGlass"
                class="ssb-navigation-search__icon"
            />
            <span class="ssb-navigation-search__label">Cari menu sidebar atau data...</span>
            <kbd class="ssb-navigation-search__shortcut">Ctrl K</kbd>
        </button>
    </div>

    <div class="ssb-page-toolbar__end">
        @if ($offersPush)
            <button
                id="ssb-enable-push"
                type="button"
                class="ssb-toolbar-action"
                data-ssb-push-enable
                data-register-url="{{ $pushTokenUrl }}"
                data-remove-url="{{ $pushTokenUrl }}"
                hidden
                aria-label="Aktifkan notifikasi browser"
                title="Aktifkan notifikasi browser"
            >
                <x-filament::icon
                    :icon="\Filament\Support\Icons\Heroicon::OutlinedBellAlert"
                    class="h-5 w-5"
                />
            </button>
        @endif

        @if ($isTenantPanel)
            <div id="ssb-tour-help" class="ssb-help-menu">
                <button
                    type="button"
                    class="ssb-toolbar-action"
                    x-on:click="window.startSsbTour()"
                    aria-label="Panduan singkat"
                    title="Panduan singkat"
                >
                    <x-filament::icon
                        :icon="\Filament\Support\Icons\Heroicon::OutlinedQuestionMarkCircle"
                        class="h-5 w-5"
                    />
                </button>
            </div>
        @endif

        @if (filament()->hasDatabaseNotifications())
            <div id="panel-notifications" class="ssb-notification-menu">
                @livewire(filament()->getDatabaseNotificationsLivewireComponent(), [
                    'lazy' => filament()->hasLazyLoadedDatabaseNotifications(),
                ])
            </div>
        @endif
    </div>
</div>
