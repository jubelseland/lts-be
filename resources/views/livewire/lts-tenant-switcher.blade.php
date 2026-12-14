<div class="lts-tenant-switcher__content">
    <details class="lts-tenant-switcher__dropdown" wire:ignore.self>
        <summary class="lts-tenant-switcher__trigger">
            <x-filament::icon :icon="\Filament\Support\Icons\Heroicon::OutlinedUserGroup" class="h-4 w-4" />
            <span>Dashboard SSB</span>
            <x-filament::icon :icon="\Filament\Support\Icons\Heroicon::OutlinedChevronDown" class="lts-tenant-switcher__chevron h-4 w-4" />
        </summary>

        <div class="lts-tenant-switcher__panel">
            <div class="lts-tenant-switcher__search-wrap">
                <label class="sr-only" for="lts-tenant-switcher-search">Cari SSB</label>
                <x-filament::icon
                    :icon="\Filament\Support\Icons\Heroicon::OutlinedMagnifyingGlass"
                    class="lts-tenant-switcher__search-icon h-4 w-4"
                />
                <input
                    id="lts-tenant-switcher-search"
                    class="lts-tenant-switcher__search"
                    type="search"
                    data-lts-tenant-search
                    data-search-url="{{ route($panel . '.tenant.switch-search', [], false) }}"
                    data-switch-url-base="{{ url('/' . $panel . '/tenants') }}"
                    data-csrf-refresh-url="{{ route($panel . '.tenant.switch-token', [], false) }}"
                    data-login-url="{{ route('filament.ssb.auth.login', [], false) }}"
                    placeholder="Cari nama atau slug SSB"
                    autocomplete="off"
                    maxlength="100"
                >
            </div>

            <p class="lts-tenant-switcher__loading" data-lts-tenant-search-loading hidden>Mencari SSB...</p>

            <ul class="lts-tenant-switcher__results" aria-label="Daftar SSB">
                @forelse ($tenants as $tenant)
                    <li>
                        <form
                            method="POST"
                            action="{{ route($panel . '.tenant.switch', $tenant, false) }}"
                            data-lts-tenant-switch
                            data-csrf-refresh-url="{{ route($panel . '.tenant.switch-token', [], false) }}"
                            data-login-url="{{ route('filament.ssb.auth.login', [], false) }}"
                        >
                            @csrf
                            <button
                                class="lts-tenant-switcher__option"
                                type="submit"
                                title="{{ $tenant->name }}"
                            >
                                <span class="lts-tenant-switcher__name">{{ $tenant->name }}</span>
                                <span @class([
                                    'lts-tenant-switcher__status',
                                    'lts-tenant-switcher__status--active' => $tenant->status === 'active',
                                    'lts-tenant-switcher__status--suspended' => $tenant->status === 'suspended',
                                    'lts-tenant-switcher__status--inactive' => $tenant->status === 'inactive',
                                ])>
                                    {{ match ($tenant->status) {
                                        'active' => 'Aktif',
                                        'suspended' => 'Ditangguhkan',
                                        'inactive' => 'Nonaktif',
                                        default => $tenant->status,
                                    } }}
                                </span>
                            </button>
                        </form>
                    </li>
                @empty
                    <li class="lts-tenant-switcher__empty">SSB tidak ditemukan.</li>
                @endforelse
            </ul>

            <p class="lts-tenant-switcher__hint">Maks. 10 hasil. Ketik untuk mencari.</p>
        </div>
    </details>
</div>
