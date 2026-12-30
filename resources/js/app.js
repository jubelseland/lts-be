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
        this.$nextTick(() => {
            import('./match-scoreboard-fx')
                .then((module) => module.initScoreboardFx(this.$root, this.snapshot))
                .catch(() => {})
        })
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

            const previousWinner = this.snapshot.winner
            this.snapshot = await response.json()

            if (!previousWinner && ['home', 'away'].includes(this.snapshot.winner)) {
                import('./match-scoreboard-fx').then((module) => module.celebrate(this.$root, this.snapshot)).catch(() => {})
            }
            this.pollingError = false
        } catch {
            this.pollingError = true
        } finally {
            this.isRefreshing = false
        }

        this.schedule()
    },
    highlightRows() {
        const types = ['goal', 'penalty_goal', 'own_goal', 'yellow_card', 'red_card', 'second_yellow_red']
        const rows = new Map()

        this.snapshot.events
            .filter((event) => types.includes(event.type) && event.side)
            .forEach((event) => {
                const key = [event.side, event.type, event.player_name ?? ''].join('|')
                const minute = event.minute + '\u2032' + (event.stoppage_minute ? '+' + event.stoppage_minute : '')

                if (!rows.has(key)) {
                    rows.set(key, { key, side: event.side, type: event.type, player_name: event.player_name, is_own_goal: event.is_own_goal, is_penalty_goal: event.is_penalty_goal, minutes: [] })
                }

                rows.get(key).minutes.push(minute)
            })

        return [...rows.values()].map((row) => ({ ...row, label: row.minutes.join(', ') + (row.is_own_goal ? ' (b.d.)' : row.is_penalty_goal ? ' (P)' : '') }))
    },
    formatKickoff(value) {
        if (!value) {
            return 'Jadwal belum ditentukan'
        }

        return new Intl.DateTimeFormat('id-ID', {
            dateStyle: 'medium',
            timeStyle: 'short',
            timeZone: 'Asia/Jakarta',
        }).format(new Date(value)) + ' WIB'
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

if (document.querySelector('[data-fx-card]')) {
    import('./match-scoreboard-fx').then((module) => {
        module.initMatchListFx()
        module.initHeroFx()
    }).catch(() => {})
}
