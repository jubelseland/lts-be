import Alpine from 'alpinejs'
import { createInfiniteScroll } from './hooks/infinite-scroll'

window.SsbHooks = {
    ...(window.SsbHooks ?? {}),
    createInfiniteScroll,
}
window.dispatchEvent(new CustomEvent('SsbHooksReady'))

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
