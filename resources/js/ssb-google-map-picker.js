const pickerSelector = '[data-google-map-picker]'
const initializedPickers = new WeakSet()

let googleMapsPromise = null

const loadGoogleMaps = (apiKey) => {
    if (window.google?.maps?.places) {
        return Promise.resolve(window.google.maps)
    }

    if (googleMapsPromise) {
        return googleMapsPromise
    }

    googleMapsPromise = new Promise((resolve, reject) => {
        const callbackName = `ssbGoogleMapsReady${Date.now()}`
        const script = document.createElement('script')

        window[callbackName] = () => {
            delete window[callbackName]
            resolve(window.google.maps)
        }

        script.async = true
        script.defer = true
        script.src = `https://maps.googleapis.com/maps/api/js?key=${encodeURIComponent(apiKey)}&libraries=places&callback=${callbackName}`
        script.onerror = () => {
            delete window[callbackName]
            googleMapsPromise = null
            reject(new Error('Google Maps gagal dimuat'))
        }

        document.head.appendChild(script)
    })

    return googleMapsPromise
}

/**
 * Sends every field of one pick in a single request, so a slower earlier request cannot overwrite the address.
 */
const setLivewireState = (element, updates) => {
    const componentId = element.dataset.livewireId
    const component = componentId ? window.Livewire?.find(componentId) : null
    const entries = Object.entries(updates).filter(([, value]) => value !== null && value !== undefined)

    if (! component || entries.length === 0) {
        return
    }

    entries.forEach(([field, value]) => component.set(`data.${field}`, value, false))
    component.$commit()
}

const fieldName = (element, attribute, fallback) => element.dataset[attribute] || fallback

const optionalFieldName = (element, attribute) => element.dataset[attribute] || null

const numberFromDataset = (value, fallback) => {
    const number = Number.parseFloat(value)

    return Number.isFinite(number) ? number : fallback
}

const coordinateUpdates = (element, latitude, longitude) => ({
    [fieldName(element, 'latitudeField', 'maps_latitude')]: latitude.toFixed(7),
    [fieldName(element, 'longitudeField', 'maps_longitude')]: longitude.toFixed(7),
})

const addressUpdates = (element, place) => {
    const components = place.address_components ?? []
    const getComponent = (types) => components.find((component) => types.some((type) => component.types.includes(type)))?.long_name ?? null
    const updates = {
        [fieldName(element, 'addressField', 'location_address')]: place.formatted_address ?? null,
        [fieldName(element, 'formattedAddressField', 'maps_formatted_address')]: place.formatted_address ?? null,
        [fieldName(element, 'placeIdField', 'maps_place_id')]: place.place_id ?? null,
    }
    const optionalFields = [
        ['provinceField', ['administrative_area_level_1']],
        ['cityField', ['administrative_area_level_2', 'locality']],
        ['districtField', ['administrative_area_level_3', 'sublocality_level_1']],
        ['postalCodeField', ['postal_code']],
    ]

    optionalFields.forEach(([attribute, types]) => {
        const field = optionalFieldName(element, attribute)

        if (field) {
            updates[field] = getComponent(types)
        }
    })

    return updates
}

const initializePicker = (element) => {
    const apiKey = element.dataset.apiKey
    const status = element.querySelector('[data-google-map-status]')
    const currentLocationButton = element.querySelector('[data-google-map-current]')

    const getCurrentLocation = (onSuccess) => {
        const isLocalhost = ['localhost', '127.0.0.1', '[::1]'].includes(window.location.hostname)

        if (! window.isSecureContext && ! isLocalhost) {
            if (status) {
                status.textContent = ''
            }

            return
        }

        if (! navigator.geolocation) {
            if (status) {
                status.textContent = 'Browser tidak mendukung pengambilan lokasi saat ini.'
            }

            return
        }

        if (currentLocationButton) {
            currentLocationButton.disabled = true
            currentLocationButton.classList.add('is-loading')
        }

        if (status) {
            status.textContent = 'Meminta izin lokasi dari browser...'
        }

        navigator.geolocation.getCurrentPosition(
            (position) => {
                const latitude = position.coords.latitude
                const longitude = position.coords.longitude

                onSuccess({ lat: latitude, lng: longitude })

                if (currentLocationButton) {
                    currentLocationButton.disabled = false
                    currentLocationButton.classList.remove('is-loading')
                }
            },
            (error) => {
                const message = error.code === error.PERMISSION_DENIED
                    ? 'Izin lokasi ditolak. Aktifkan izin lokasi browser untuk melanjutkan.'
                    : 'Lokasi saat ini tidak dapat diambil. Silakan coba lagi.'

                if (status) {
                    status.textContent = message
                }

                if (currentLocationButton) {
                    currentLocationButton.disabled = false
                    currentLocationButton.classList.remove('is-loading')
                }
            },
            {
                enableHighAccuracy: true,
                timeout: 15000,
                maximumAge: 0,
            },
        )
    }

    if (!apiKey) {
        currentLocationButton?.addEventListener('click', () => {
            getCurrentLocation(({ lat, lng }) => {
                setLivewireState(element, coordinateUpdates(element, lat, lng))

                if (status) {
                    status.textContent = 'Koordinat lokasi saat ini sudah diambil. Isi alamat secara manual karena Google Maps belum aktif.'
                }
            })
        })

        if (status) {
            status.textContent = 'Isi koordinat secara manual atau aktifkan Google Maps API.'
        }

        return
    }

    const latitude = numberFromDataset(element.dataset.latitude, -6.2000000)
    const longitude = numberFromDataset(element.dataset.longitude, 106.8166667)
    const center = { lat: latitude, lng: longitude }
    const canvas = element.querySelector('[data-google-map-canvas]')
    const search = element.querySelector('[data-google-map-search]')

    loadGoogleMaps(apiKey)
        .then((maps) => {
            const map = new maps.Map(canvas, {
                center,
                zoom: element.dataset.latitude && element.dataset.longitude ? 17 : 12,
                mapTypeControl: false,
                streetViewControl: false,
                fullscreenControl: false,
            })
            const marker = new maps.Marker({
                map,
                position: center,
                draggable: true,
                title: 'Lokasi Akademi',
            })
            const geocoder = new maps.Geocoder()

            const updatePosition = (position, place = null) => {
                const nextLatitude = typeof position.lat === 'function' ? position.lat() : position.lat
                const nextLongitude = typeof position.lng === 'function' ? position.lng() : position.lng

                marker.setPosition({ lat: nextLatitude, lng: nextLongitude })
                map.panTo({ lat: nextLatitude, lng: nextLongitude })
                setLivewireState(element, {
                    ...coordinateUpdates(element, nextLatitude, nextLongitude),
                    ...(place ? addressUpdates(element, place) : {}),
                })

                if (status) {
                    status.textContent = `Titik dipilih: ${nextLatitude.toFixed(7)}, ${nextLongitude.toFixed(7)}`
                }
            }

            const reverseGeocode = (position) => {
                geocoder.geocode({ location: position }, (results, resultStatus) => {
                    if (resultStatus === 'OK' && results?.[0]) {
                        updatePosition(position, results[0])
                        return
                    }

                    updatePosition(position)
                })
            }

            currentLocationButton?.addEventListener('click', () => {
                getCurrentLocation(reverseGeocode)
            })

            map.addListener('click', (event) => reverseGeocode(event.latLng))
            marker.addListener('dragend', (event) => reverseGeocode(event.latLng))

            if (search) {
                const autocomplete = new maps.places.Autocomplete(search, {
                    fields: ['address_components', 'formatted_address', 'geometry', 'place_id'],
                })

                autocomplete.bindTo('bounds', map)
                autocomplete.addListener('place_changed', () => {
                    const place = autocomplete.getPlace()

                    if (!place.geometry?.location) {
                        return
                    }

                    updatePosition(place.geometry.location, place)
                })
            }

            new MutationObserver(() => {
                const nextLatitude = numberFromDataset(element.dataset.latitude, null)
                const nextLongitude = numberFromDataset(element.dataset.longitude, null)

                if (nextLatitude === null || nextLongitude === null) {
                    return
                }

                const position = { lat: nextLatitude, lng: nextLongitude }

                marker.setPosition(position)
                map.panTo(position)
            }).observe(element, { attributeFilter: ['data-latitude', 'data-longitude'] })

            if (status) {
                status.textContent = 'Klik peta atau geser marker untuk memperbarui titik lokasi.'
            }
        })
        .catch(() => {
            if (status) {
                status.textContent = 'Google Maps tidak dapat dimuat. Isi koordinat secara manual.'
            }
        })
}

/**
 * Peta di dalam tab yang masih tersembunyi berukuran 0x0, jadi pembuatannya ditunda sampai terlihat.
 */
const visibilityObserver = new IntersectionObserver((entries) => {
    entries
        .filter((entry) => entry.isIntersecting)
        .forEach(({ target }) => {
            visibilityObserver.unobserve(target)
            initializePicker(target)
        })
}, { rootMargin: '200px' })

const initializePickers = () => {
    document.querySelectorAll(pickerSelector).forEach((element) => {
        if (initializedPickers.has(element)) {
            return
        }

        initializedPickers.add(element)
        visibilityObserver.observe(element)
    })
}

document.addEventListener('livewire:navigated', initializePickers)
document.addEventListener('ssb-google-map-picker-added', initializePickers)

initializePickers()
