<div
    class="ssb-sidebar-user-card"
    x-data="{}"
    x-show="$store.sidebar.isOpen"
    x-cloak
>
    @if (filled($mascotUrl))
        <img
            src="{{ $mascotUrl }}"
            alt=""
            class="ssb-sidebar-user-card__mascot"
            aria-hidden="true"
        >
    @endif

    <div class="ssb-sidebar-user-card__surface">
        @if (filled($roleName))
            <span class="ssb-sidebar-user-card__badge">{{ $roleName }}</span>
        @endif

        <div class="ssb-sidebar-user-card__profile">
            <div class="ssb-sidebar-user-card__avatar" aria-hidden="true">
                @if (filled($avatarUrl ?? null))
                    <img
                        src="{{ $avatarUrl }}"
                        alt=""
                        class="ssb-sidebar-user-card__avatar-image"
                    >
                @else
                    {{ $initials }}
                @endif
            </div>

            <div class="ssb-sidebar-user-card__meta">
                <p class="ssb-sidebar-user-card__name">{{ $user?->student?->name ?? $user?->employee?->full_name ?? $user?->email }}</p>
                <p class="ssb-sidebar-user-card__sub">{{ $user?->username ?? $user?->email }}</p>
            </div>
        </div>

        <form
            method="post"
            action="{{ filament()->getLogoutUrl() }}"
            class="ssb-sidebar-logout-form"
        >
            @csrf

            <button type="submit" class="ssb-sidebar-logout" aria-label="Keluar">
                <x-filament::icon
                    :icon="\Filament\Support\Icons\Heroicon::OutlinedArrowRightStartOnRectangle"
                    class="h-5 w-5"
                />
                <span>Keluar</span>
            </button>
        </form>
    </div>
</div>
