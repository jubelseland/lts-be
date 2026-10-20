export function createInfiniteScroll({
    load,
    shouldLoad = () => true,
    root = null,
    rootMargin = '160px',
    threshold = 0,
} = {}) {
    let observer = null
    let target = null

    const observe = (element) => {
        if (! element) {
            return
        }

        target = element
        observer?.disconnect()
        observer = new IntersectionObserver((entries) => {
            if (entries.some((entry) => entry.isIntersecting) && shouldLoad()) {
                void load()
            }
        }, { root, rootMargin, threshold })
        observer.observe(target)
    }

    const disconnect = () => {
        observer?.disconnect()
        observer = null
        target = null
    }

    return {
        observe,
        disconnect,
    }
}
