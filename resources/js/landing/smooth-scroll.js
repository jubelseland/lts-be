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

    return () => {
        lenis.destroy()
    }
}
