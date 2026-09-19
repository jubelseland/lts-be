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

    const sectionObserver = new IntersectionObserver(
        (entries) => {
            for (const entry of entries) {
                if (entry.isIntersecting) {
                    entry.target.classList.add('is-visible')
                    sectionObserver.unobserve(entry.target)
                }
            }
        },
        {
            threshold: 0.05,
            rootMargin: '0px 0px -40px 0px',
        },
    )

    const headlineObserver = new IntersectionObserver(
        (entries) => {
            for (const entry of entries) {
                if (entry.isIntersecting) {
                    entry.target.classList.add('is-revealed')
                } else {
                    const rect = entry.boundingClientRect
                    if (rect.top > window.innerHeight || rect.bottom < 0) {
                        entry.target.classList.remove('is-revealed')
                    }
                }
            }
        },
        {
            threshold: 0.15,
            rootMargin: '0px 0px -30px 0px',
        },
    )

    const footerObserver = new IntersectionObserver(
        (entries) => {
            for (const entry of entries) {
                if (entry.isIntersecting) {
                    entry.target.classList.add('is-revealed')
                    entry.target.classList.add('is-visible')
                } else {
                    const rect = entry.boundingClientRect
                    if (rect.top > window.innerHeight || rect.bottom < 0) {
                        entry.target.classList.remove('is-revealed')
                    }
                }
            }
        },
        {
            threshold: 0.08,
            rootMargin: '0px 0px -20px 0px',
        },
    )

    sections.forEach((section) => sectionObserver.observe(section))
    headlines.forEach((headline) => headlineObserver.observe(headline))
    footers.forEach((footer) => footerObserver.observe(footer))

    return () => {
        sectionObserver.disconnect()
        headlineObserver.disconnect()
        footerObserver.disconnect()
    }
}

