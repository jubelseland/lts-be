import Lenis from 'lenis'
import 'lenis/dist/lenis.css'

export function mountSmoothScroll() {
    if (!document.documentElement.hasAttribute('data-landing')) {
        return () => {}
    }

    const lenis = new Lenis({
        autoRaf: true,
        lerp: 0.085,
        anchors: {
            offset: -112,
        },
        respectReducedMotion: true,
    })

    const canopies = document.querySelectorAll('[data-cloud-canopy]')

    if (canopies.length > 0 && !window.matchMedia('(prefers-reduced-motion: reduce)').matches) {
        lenis.on('scroll', () => {
            const viewportH = window.innerHeight

            for (let i = 0; i < canopies.length; i++) {
                const canopy = canopies[i]
                const rect = canopy.getBoundingClientRect()
                if (rect.bottom >= -80 && rect.top <= viewportH + 80) {
                    const relativeCenter = (rect.top + rect.height * 0.5) - (viewportH * 0.5)
                    const parallaxY = Math.round(relativeCenter * 0.14)
                    canopy.style.setProperty('--cloud-parallax-y', `${parallaxY}px`)
                }
            }
        })
    }

    return () => {
        lenis.destroy()
    }
}
