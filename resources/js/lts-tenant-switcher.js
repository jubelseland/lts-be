let tenantSearchTimer
let tenantSearchController

const registerLivewireTenantSwitchHandler = () => {
    if (!window.Livewire?.hook || window.ltsTenantSwitchHookRegistered) {
        return
    }

    window.Livewire.hook('request', ({ fail }) => {
        fail(({ status, preventDefault }) => {
            if (status === 419 && window.ltsTenantSwitchInProgress) {
                preventDefault()
            }
        })
    })

    window.ltsTenantSwitchHookRegistered = true
}

registerLivewireTenantSwitchHandler()
document.addEventListener('livewire:init', registerLivewireTenantSwitchHandler, { once: true })

const renderTenantResults = (list, tenants, searchInput) => {
    list.replaceChildren()

    if (!tenants.length) {
        const empty = document.createElement('li')
        empty.className = 'lts-tenant-switcher__empty'
        empty.textContent = 'SSB tidak ditemukan.'
        list.append(empty)
        return
    }

    tenants.forEach((tenant) => {
        const item = document.createElement('li')
        const form = document.createElement('form')
        const button = document.createElement('button')
        const name = document.createElement('span')
        const status = document.createElement('span')

        form.method = 'POST'
        form.action = `${searchInput.dataset.switchUrlBase}/${encodeURIComponent(tenant.id)}/switch`
        form.dataset.ltsTenantSwitch = ''
        form.dataset.csrfRefreshUrl = searchInput.dataset.csrfRefreshUrl
        form.dataset.loginUrl = searchInput.dataset.loginUrl

        button.className = 'lts-tenant-switcher__option'
        button.type = 'submit'
        button.title = tenant.name

        name.className = 'lts-tenant-switcher__name'
        name.textContent = tenant.name

        const tenantStatuses = {
            active: { label: 'Aktif', className: 'lts-tenant-switcher__status--active' },
            suspended: { label: 'Ditangguhkan', className: 'lts-tenant-switcher__status--suspended' },
            inactive: { label: 'Nonaktif', className: 'lts-tenant-switcher__status--inactive' },
        }
        const tenantStatus = tenantStatuses[tenant.status] ?? { label: tenant.status, className: '' }

        status.className = `lts-tenant-switcher__status ${tenantStatus.className}`.trim()
        status.textContent = tenantStatus.label

        button.append(name, status)
        form.append(button)
        item.append(form)
        list.append(item)
    })
}

document.addEventListener('input', (event) => {
    const input = event.target

    if (!(input instanceof HTMLInputElement) || !input.matches('[data-lts-tenant-search]')) {
        return
    }

    window.clearTimeout(tenantSearchTimer)
    tenantSearchController?.abort()

    tenantSearchTimer = window.setTimeout(async () => {
        const list = input.closest('.lts-tenant-switcher__panel')?.querySelector('.lts-tenant-switcher__results')
        const loading = input.closest('.lts-tenant-switcher__panel')?.querySelector('[data-lts-tenant-search-loading]')

        if (!(list instanceof HTMLUListElement)) {
            return
        }

        tenantSearchController = new AbortController()
        loading?.removeAttribute('hidden')

        try {
            const url = new URL(input.dataset.searchUrl, window.location.origin)
            url.searchParams.set('search', input.value.trim())

            const response = await fetch(url, {
                credentials: 'same-origin',
                headers: { Accept: 'application/json' },
                cache: 'no-store',
                signal: tenantSearchController.signal,
            })

            if (response.redirected || response.status === 401 || response.status === 403) {
                window.location.assign(input.dataset.loginUrl)
                return
            }

            if (!response.ok) {
                return
            }

            const { tenants } = await response.json()

            if (Array.isArray(tenants)) {
                renderTenantResults(list, tenants, input)
            }
        } catch (error) {
            if (error.name !== 'AbortError') {
                console.error('Gagal mencari SSB.', error)
            }
        } finally {
            loading?.setAttribute('hidden', '')
        }
    }, 300)
})

document.addEventListener('submit', async (event) => {
    const form = event.target

    if (!(form instanceof HTMLFormElement) || !form.matches('[data-lts-tenant-switch]')) {
        return
    }

    event.preventDefault()

    if (form.dataset.submitting === 'true') {
        return
    }

    form.dataset.submitting = 'true'

    const submitButton = form.querySelector('button[type="submit"]')

    if (submitButton instanceof HTMLButtonElement) {
        submitButton.disabled = true
    }

    const refreshToken = async () => {
        const response = await fetch(form.dataset.csrfRefreshUrl, {
            credentials: 'same-origin',
            headers: { Accept: 'application/json' },
            cache: 'no-store',
        })

        if (response.redirected || response.status === 401 || response.status === 403) {
            window.location.assign(form.dataset.loginUrl)
            return null
        }

        if (!response.ok || !response.headers.get('content-type')?.includes('application/json')) {
            return null
        }

        const { token } = await response.json()

        return typeof token === 'string' ? token : null
    }

    try {
        let token = await refreshToken()

        if (!token) {
            return
        }

        window.ltsTenantSwitchInProgress = true

        let response = await fetch(form.action, {
            method: 'POST',
            credentials: 'same-origin',
            headers: {
                Accept: 'text/html',
                'Content-Type': 'application/x-www-form-urlencoded;charset=UTF-8',
                'X-CSRF-TOKEN': token,
            },
            body: new URLSearchParams({ _token: token }),
            cache: 'no-store',
        })

        // A concurrent session refresh can invalidate the token between the GET and POST.
        // Refresh it once and retry while keeping the switch protected by CSRF middleware.
        if (response.status === 419) {
            token = await refreshToken()

            if (!token) {
                window.ltsTenantSwitchInProgress = false
                return
            }

            response = await fetch(form.action, {
                method: 'POST',
                credentials: 'same-origin',
                headers: {
                    Accept: 'text/html',
                    'Content-Type': 'application/x-www-form-urlencoded;charset=UTF-8',
                    'X-CSRF-TOKEN': token,
                },
                body: new URLSearchParams({ _token: token }),
                cache: 'no-store',
            })
        }

        if (response.status === 401 || response.status === 403) {
            window.location.assign(form.dataset.loginUrl)
            return
        }

        const destination = new URL(response.url, window.location.href)

        if (response.redirected && destination.origin === window.location.origin) {
            window.location.assign(destination.href)
            return
        }

        window.ltsTenantSwitchInProgress = false
        window.location.reload()
    } catch {
        window.ltsTenantSwitchInProgress = false
        window.location.reload()
    }
}, true)
