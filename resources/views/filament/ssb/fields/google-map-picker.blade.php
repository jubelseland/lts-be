@php
    $livewireId = method_exists($this, 'getId') ? $this->getId() : null;
    $title = $title ?? 'Pilih titik lokasi Akademi';
    $latitudeField = $latitudeField ?? 'maps_latitude';
    $longitudeField = $longitudeField ?? 'maps_longitude';
    $addressField = $addressField ?? 'location_address';
    $formattedAddressField = $formattedAddressField ?? 'maps_formatted_address';
    $placeIdField = $placeIdField ?? 'maps_place_id';
    $provinceField = $provinceField ?? null;
    $cityField = $cityField ?? null;
    $districtField = $districtField ?? null;
    $postalCodeField = $postalCodeField ?? null;
@endphp

<div
    class="ssb-google-map-picker"
    x-data
    x-init="$dispatch('ssb-google-map-picker-added')"
    data-google-map-picker
    data-api-key="{{ config('services.google_maps.key') }}"
    data-livewire-id="{{ $livewireId }}"
    data-latitude-field="{{ $latitudeField }}"
    data-longitude-field="{{ $longitudeField }}"
    data-address-field="{{ $addressField }}"
    data-formatted-address-field="{{ $formattedAddressField }}"
    data-place-id-field="{{ $placeIdField }}"
    data-province-field="{{ $provinceField }}"
    data-city-field="{{ $cityField }}"
    data-district-field="{{ $districtField }}"
    data-postal-code-field="{{ $postalCodeField }}"
    data-latitude="{{ $get($latitudeField) }}"
    data-longitude="{{ $get($longitudeField) }}"
>
    <div class="ssb-google-map-picker__header">
        <div>
            <p class="ssb-google-map-picker__title">{{ $title }}</p>
            <p class="ssb-google-map-picker__description">Cari alamat, klik peta, atau geser marker untuk menentukan titik lokasi.</p>
        </div>
        <div class="ssb-google-map-picker__actions">
            <button type="button" class="ssb-google-map-picker__current" data-google-map-current wire:ignore>
                <svg viewBox="0 0 24 24" aria-hidden="true">
                    <path d="M12 8.25a3.75 3.75 0 1 0 0 7.5 3.75 3.75 0 0 0 0-7.5Zm0 1.5a2.25 2.25 0 1 1 0 4.5 2.25 2.25 0 0 1 0-4.5Z" />
                    <path d="M12.75 2.25a.75.75 0 0 0-1.5 0v1.58a8.25 8.25 0 0 0-7.42 7.42H2.25a.75.75 0 0 0 0 1.5h1.58a8.25 8.25 0 0 0 7.42 7.42v1.58a.75.75 0 0 0 1.5 0v-1.58a8.25 8.25 0 0 0 7.42-7.42h1.58a.75.75 0 0 0 0-1.5h-1.58a8.25 8.25 0 0 0-7.42-7.42V2.25Zm-.75 3a6.75 6.75 0 1 1 0 13.5 6.75 6.75 0 0 1 0-13.5Z" />
                </svg>
                <span>Gunakan Lokasi Saya</span>
            </button>
            <span class="ssb-google-map-picker__badge">Google Maps</span>
        </div>
    </div>

    <input
        type="search"
        class="ssb-google-map-picker__search"
        data-google-map-search
        wire:ignore
        placeholder="Cari nama tempat atau alamat..."
        aria-label="Cari lokasi Akademi di Google Maps"
    >

    <div class="ssb-google-map-picker__canvas" data-google-map-canvas wire:ignore aria-label="Peta lokasi Akademi"></div>

    <p class="ssb-google-map-picker__status" data-google-map-status wire:ignore>
        Memuat peta...
    </p>

    @if (blank(config('services.google_maps.key')))
        <p class="ssb-google-map-picker__notice">
            Google Maps belum aktif. Isi latitude dan longitude secara manual atau tambahkan <code>GOOGLE_MAPS_API_KEY</code> pada file <code>.env</code>.
        </p>
    @endif
</div>
