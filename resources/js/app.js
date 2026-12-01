import Alpine from 'alpinejs'
import { createInfiniteScroll } from './hooks/infinite-scroll'

window.SsbHooks = {
    ...(window.SsbHooks ?? {}),
    createInfiniteScroll,
}
window.dispatchEvent(new CustomEvent('SsbHooksReady'))

Alpine.data('matchLiveSnapshot', (url, initialSnapshot) => ({
    url,
    snapshot: initialSnapshot,
    initialized: false,
    pollingError: false,
    isRefreshing: false,
    timer: null,
    start() {
        this.initialized = true
        this.schedule()
    },
    schedule() {
        window.clearTimeout(this.timer)

        if (!this.snapshot.polling_required) {
            return
        }

        this.timer = window.setTimeout(() => this.poll(), 10000)
    },
    async poll() {
        this.isRefreshing = true

        try {
            const response = await fetch(this.url, {
                headers: { Accept: 'application/json' },
                credentials: 'same-origin',
            })

            if (!response.ok) {
                throw new Error('Snapshot request failed')
            }

            this.snapshot = await response.json()
            this.pollingError = false
        } catch {
            this.pollingError = true
        } finally {
            this.isRefreshing = false
        }

        this.schedule()
    },
    formatKickoff(value) {
        if (!value) {
            return 'Jadwal belum ditentukan'
        }

        return new Intl.DateTimeFormat('id-ID', {
            dateStyle: 'medium',
            timeStyle: 'short',
        }).format(new Date(value))
    },
    destroy() {
        window.clearTimeout(this.timer)
    },
}))

Alpine.data('howItWorks', (total = 3) => ({
    active: 0,
    paused: false,
    timer: null,
    total,
    init() {
        this.queue()
        this.$watch('active', () => this.queue())
        this.$watch('paused', () => this.queue())
    },
    queue() {
        window.clearTimeout(this.timer)

        if (this.paused || window.matchMedia('(prefers-reduced-motion: reduce)').matches) {
            return
        }

        this.timer = window.setTimeout(() => this.next(), 3000)
    },
    next() {
        this.active = (this.active + 1) % this.total
    },
    prev() {
        this.active = (this.active - 1 + this.total) % this.total
    },
    goTo(index) {
        this.active = index
    },
    pause() {
        this.paused = true
    },
    resume() {
        this.paused = false
    },
    destroy() {
        window.clearTimeout(this.timer)
    },
}))

window.Alpine = Alpine
Alpine.start()
