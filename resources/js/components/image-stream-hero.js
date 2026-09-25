// High-performance Vanilla JS 3D Image Stream Hero (No GSAP / Zero External Dependencies)
function lerp(start, end, t) {
    return start + (end - start) * t
}

export class ImageStreamHero {
    constructor(element) {
        if (!element) return

        this.element = element
        this.railsWrapper = element.querySelector('[data-rails-wrapper]')
        this.leftRail = element.querySelector('[data-rail="left"]')
        this.rightRail = element.querySelector('[data-rail="right"]')
        this.cardCount = parseInt(element.dataset.cards || '9', 10)
        this.speed = parseFloat(element.dataset.speed || '20')
        this.cardWidth = parseFloat(element.dataset.cardWidth || '14')
        this.cardHeight = parseFloat(element.dataset.cardHeight || '19')
        this.cardRadius = parseFloat(element.dataset.cardRadius || '1')

        try {
            this.images = JSON.parse(element.dataset.images || '[]')
        } catch {
            this.images = []
        }

        this.leftCards = []
        this.rightCards = []
        this.progress = 0
        this.rafId = null
        this.lastTime = null

        this.init()
    }

    init() {
        if (!this.leftRail || !this.rightRail) {
            this.createRails()
        }

        this.createCards()
        this.checkReducedMotion()
        this.bindEvents()

        if (!this.isReducedMotion) {
            this.animate()
        } else {
            this.renderStatic()
        }
    }

    checkReducedMotion() {
        this.isReducedMotion = window.matchMedia('(prefers-reduced-motion: reduce)').matches
    }

    createRails() {
        if (!this.railsWrapper) {
            this.railsWrapper = document.createElement('div')
            this.railsWrapper.setAttribute('data-rails-wrapper', '')
            this.railsWrapper.className = 'pointer-events-none relative z-10 w-full h-[380px] md:h-[460px] overflow-hidden select-none'
            this.railsWrapper.style.perspective = '1000px'
            this.railsWrapper.style.perspectiveOrigin = '50% 50%'
            this.railsWrapper.style.transformStyle = 'preserve-3d'
            this.element.appendChild(this.railsWrapper)
        }

        if (!this.leftRail) {
            this.leftRail = document.createElement('div')
            this.leftRail.setAttribute('data-rail', 'left')
            this.leftRail.className = 'absolute inset-0 size-full pointer-events-none'
            this.leftRail.style.transformStyle = 'preserve-3d'
            this.railsWrapper.appendChild(this.leftRail)
        }

        if (!this.rightRail) {
            this.rightRail = document.createElement('div')
            this.rightRail.setAttribute('data-rail', 'right')
            this.rightRail.className = 'absolute inset-0 size-full pointer-events-none'
            this.rightRail.style.transformStyle = 'preserve-3d'
            this.railsWrapper.appendChild(this.rightRail)
        }
    }

    createCards() {
        this.leftCards = Array.from(this.leftRail.querySelectorAll('[data-stream-card="left"]'))
        this.rightCards = Array.from(this.rightRail.querySelectorAll('[data-stream-card="right"]'))

        // If cards aren't pre-rendered by Blade, build them from images array
        if (this.leftCards.length === 0 && this.images.length > 0) {
            this.leftRail.innerHTML = ''
            this.rightRail.innerHTML = ''

            for (let i = 0; i < this.cardCount; i++) {
                const imgData = this.images[i % this.images.length]
                const leftCard = this.buildCardElement(imgData, 'left', i)
                const rightCard = this.buildCardElement(imgData, 'right', i)

                this.leftRail.appendChild(leftCard)
                this.rightRail.appendChild(rightCard)

                this.leftCards.push(leftCard)
                this.rightCards.push(rightCard)
            }
        }
    }

    buildCardElement(imgData, rail, index) {
        const card = document.createElement('div')
        card.setAttribute('data-stream-card', rail)
        card.setAttribute('data-index', String(index))
        card.setAttribute('aria-hidden', 'true')
        card.className =
            'absolute top-1/2 left-1/2 overflow-hidden shadow-[0_16px_40px_rgba(0,0,0,0.22)] border border-slate-200/50 bg-slate-900 will-change-transform pointer-events-none select-none'

        card.style.width = `min(${this.cardWidth}rem, 30vw)`
        card.style.height = `min(${this.cardHeight}rem, 40vw)`
        card.style.borderRadius = `${this.cardRadius}rem`
        card.style.transformStyle = 'preserve-3d'
        card.style.backfaceVisibility = 'hidden'

        const img = document.createElement('img')
        img.src = imgData.src
        img.alt = imgData.alt || ''
        img.loading = 'lazy'
        img.decoding = 'async'
        img.className = 'size-full object-cover rounded-[inherit] pointer-events-none'

        card.appendChild(img)
        return card
    }

    getResponsiveValues() {
        const width = window.innerWidth
        if (width < 640) {
            return {
                startSpread: 20, // in vw
                endSpread: 45,   // in vw
                angle: 45,       // deg
                startZ: -650,    // px
                endZ: 100,       // px
            }
        }
        if (width < 1024) {
            return {
                startSpread: 17,
                endSpread: 47,
                angle: 48,
                startZ: -800,
                endZ: 140,
            }
        }
        return {
            startSpread: 14,
            endSpread: 48,
            angle: 52,
            startZ: -950,
            endZ: 160,
        }
    }

    calculateTransform(u, side) {
        const isLeft = side === 'left'
        const conf = this.getResponsiveValues()

        // Natural smooth forward progression
        const t = Math.pow(u, 1.3)

        // 3D Depth (Z) - from distant horizon to foreground
        const z = lerp(conf.startZ, conf.endZ, t)

        // Horizontal position (X in vw) - expands outward from center
        const spreadVw = lerp(conf.startSpread, conf.endSpread, t)
        const xVw = isLeft ? -spreadVw : spreadVw

        // Upright Y rotation facing inward towards center
        const rotationY = isLeft ? conf.angle : -conf.angle

        // Opacity envelope (seamless fade-in at distance, solid in corridor, fade-out near exit)
        let opacity = 1
        if (u < 0.15) {
            opacity = u / 0.15
        } else if (u > 0.82) {
            opacity = (1 - u) / 0.18
        }

        const zIndex = Math.floor(u * 500)

        return {
            x: `${xVw}vw`,
            z: Math.round(z),
            rotationY,
            opacity: Math.max(0, Math.min(1, opacity)),
            zIndex,
        }
    }

    renderFrame() {
        const count = Math.max(this.leftCards.length, 1)

        for (let i = 0; i < this.leftCards.length; i++) {
            const card = this.leftCards[i]
            const u = (this.progress + i / count) % 1
            const tf = this.calculateTransform(u, 'left')

            card.style.transform = `translate3d(calc(-50% + ${tf.x}), -50%, ${tf.z}px) rotateY(${tf.rotationY}deg)`
            card.style.opacity = tf.opacity
            card.style.zIndex = tf.zIndex
        }

        for (let i = 0; i < this.rightCards.length; i++) {
            const card = this.rightCards[i]
            const u = (this.progress + i / count) % 1
            const tf = this.calculateTransform(u, 'right')

            card.style.transform = `translate3d(calc(-50% + ${tf.x}), -50%, ${tf.z}px) rotateY(${tf.rotationY}deg)`
            card.style.opacity = tf.opacity
            card.style.zIndex = tf.zIndex
        }
    }

    renderStatic() {
        this.progress = 0.35
        this.renderFrame()
    }

    animate() {
        const tick = (time) => {
            if (this.lastTime === null) {
                this.lastTime = time
            }
            const deltaTime = time - this.lastTime
            this.lastTime = time

            const deltaSec = deltaTime / 1000
            const step = deltaSec / Math.max(this.speed, 0.1)
            this.progress = (this.progress + step) % 1
            this.renderFrame()

            this.rafId = requestAnimationFrame(tick)
        }

        this.rafId = requestAnimationFrame(tick)
    }

    bindEvents() {
        this.resizeHandler = () => {
            if (this.isReducedMotion) {
                this.renderStatic()
            }
        }
        window.addEventListener('resize', this.resizeHandler, { passive: true })
    }

    destroy() {
        if (this.rafId) {
            cancelAnimationFrame(this.rafId)
            this.rafId = null
        }
        if (this.resizeHandler) {
            window.removeEventListener('resize', this.resizeHandler)
        }
    }
}

// Auto-initialize all components on DOM ready
export function initImageStreamHeroes() {
    document.querySelectorAll('[data-image-stream-hero]').forEach((element) => {
        if (!element._imageStreamHeroInstance) {
            element._imageStreamHeroInstance = new ImageStreamHero(element)
        }
    })
}

if (typeof document !== 'undefined') {
    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', initImageStreamHeroes)
    } else {
        initImageStreamHeroes()
    }
}
