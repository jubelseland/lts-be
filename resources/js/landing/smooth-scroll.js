// Native smooth scroll handling for anchors without hijacking window scroll physics
export function mountSmoothScroll() {
    if (!document.documentElement.hasAttribute('data-landing')) {
        return () => {}
    }

    const clickHandler = (e) => {
        const anchor = e.target.closest('a[href^="#"]')
        if (!anchor) return

        const href = anchor.getAttribute('href')
        if (!href || href === '#') return

        const target = document.querySelector(href)
        if (target) {
            e.preventDefault()
            const headerOffset = 100
            const elementPosition = target.getBoundingClientRect().top
            const offsetPosition = elementPosition + window.pageYOffset - headerOffset

            window.scrollTo({
                top: offsetPosition,
                behavior: 'smooth',
            })
        }
    }

    document.addEventListener('click', clickHandler)

    return () => {
        document.removeEventListener('click', clickHandler)
    }
}
