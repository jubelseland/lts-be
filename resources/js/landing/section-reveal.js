export function mountSectionReveal() {
    const sections = document.querySelectorAll('[data-landing-reveal]:not([data-footer-reveal])')
    const headlines = document.querySelectorAll('[data-headline-reveal]')
    const footers = document.querySelectorAll('[data-footer-reveal]')

    if (sections.length === 0 && headlines.length === 0 && footers.length === 0) {
        return () => {}
    }

    if (window.matchMedia('(prefers-reduced-motion: reduce)').matches) {
        sections.forEach((section) => section.classList.add('is-visible'))
        headlines.forEach((headline) => headline.classList.add('is-revealed'))
        footers.forEach((footer) => {
            footer.classList.add('is-visible')
            footer.classList.add('is-revealed')
        })
        return () => {}
    }

    let lastScrollY = window.pageYOffset || document.documentElement.scrollTop
    let ticking = false

    const update = () => {
        const currentScrollY = window.pageYOffset || document.documentElement.scrollTop
        const isScrollingDown = currentScrollY >= lastScrollY
        const vh = window.innerHeight || document.documentElement.clientHeight

        const navbarOffset = 90 // Tepat di bawah navbar (~90px dari atas)
        const halfScreenTrigger = vh * 0.55 // Setengah layar saat scroll ke bawah (~55% dari atas layar)

        sections.forEach((section) => {
            const rect = section.getBoundingClientRect()

            if (isScrollingDown) {
                // Saat scroll ke bawah: setengah layar sudah mulai muncul
                if (rect.top <= halfScreenTrigger && rect.bottom >= navbarOffset) {
                    section.removeAttribute('data-reveal-from')
                    section.classList.add('is-visible')
                } else if (rect.bottom < navbarOffset) {
                    section.classList.remove('is-visible')
                    section.setAttribute('data-reveal-from', 'top')
                } else if (rect.top > halfScreenTrigger) {
                    section.classList.remove('is-visible')
                    section.removeAttribute('data-reveal-from')
                }
            } else {
                // Saat scroll ke atas: tepat di bawah navbar baru bertransisi turun
                if (rect.bottom >= navbarOffset && rect.top <= navbarOffset + 30) {
                    section.setAttribute('data-reveal-from', 'top')
                    section.classList.add('is-visible')
                } else if (rect.top <= halfScreenTrigger && rect.bottom >= navbarOffset) {
                    section.classList.add('is-visible')
                } else if (rect.top > halfScreenTrigger + 50) {
                    section.classList.remove('is-visible')
                    section.removeAttribute('data-reveal-from')
                }
            }
        })

        headlines.forEach((headline) => {
            const rect = headline.getBoundingClientRect()
            if (isScrollingDown) {
                if (rect.top <= halfScreenTrigger + 60 && rect.bottom >= navbarOffset) {
                    headline.removeAttribute('data-reveal-from')
                    headline.classList.add('is-revealed')
                } else if (rect.bottom < navbarOffset) {
                    headline.classList.remove('is-revealed')
                    headline.setAttribute('data-reveal-from', 'top')
                } else if (rect.top > halfScreenTrigger + 60) {
                    headline.classList.remove('is-revealed')
                    headline.removeAttribute('data-reveal-from')
                }
            } else {
                if (rect.bottom >= navbarOffset && rect.top <= navbarOffset + 40) {
                    headline.setAttribute('data-reveal-from', 'top')
                    headline.classList.add('is-revealed')
                } else if (rect.top <= halfScreenTrigger + 60 && rect.bottom >= navbarOffset) {
                    headline.classList.add('is-revealed')
                } else if (rect.top > halfScreenTrigger + 80) {
                    headline.classList.remove('is-revealed')
                    headline.removeAttribute('data-reveal-from')
                }
            }
        })

        footers.forEach((footer) => {
            const rect = footer.getBoundingClientRect()
            if (rect.top <= vh * 0.88 && rect.bottom >= 0) {
                footer.classList.add('is-revealed')
                footer.classList.add('is-visible')
            } else if (rect.top > vh * 0.88) {
                footer.classList.remove('is-revealed')
                footer.classList.remove('is-visible')
            }
        })

        lastScrollY = currentScrollY
        ticking = false
    }

    const onScroll = () => {
        if (!ticking) {
            window.requestAnimationFrame(update)
            ticking = true
        }
    }

    // Initial check on mount
    update()

    window.addEventListener('scroll', onScroll, { passive: true })
    window.addEventListener('resize', onScroll, { passive: true })

    return () => {
        window.removeEventListener('scroll', onScroll)
        window.removeEventListener('resize', onScroll)
    }
}

