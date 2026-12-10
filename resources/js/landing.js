import { mountSectionReveal } from './landing/section-reveal'
import { mountSmoothScroll } from './landing/smooth-scroll'
import { mountSplashCursor } from './landing/splash-cursor'
mountSmoothScroll()
mountSectionReveal()

const splashCanvas = document.querySelector('[data-splash-cursor]')

if (splashCanvas instanceof HTMLCanvasElement) {
    mountSplashCursor(splashCanvas, {
        COLOR: splashCanvas.dataset.color || '#EAF6FC',
        DENSITY_DISSIPATION: 4.2,
    })
}
