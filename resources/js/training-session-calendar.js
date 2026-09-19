const calendarSelector = '[data-training-session-calendar]'

let materialPopoverState = {
    eventElement: null,
    hoverElement: null,
    root: null,
    element: null,
    content: null,
}

function asElement(target) {
    return target instanceof Element ? target : target?.parentElement
}

function pointerElement(mouseEvent) {
    return asElement(mouseEvent.target)
        ?? document.elementFromPoint(mouseEvent.clientX, mouseEvent.clientY)
}

function getCalendarRoot(target) {
    return asElement(target)?.closest(calendarSelector)
}

function getEventElement(target) {
    return asElement(target)?.closest('[data-event-id], .ec-event')
}

function getDateElement(root, target, mouseEvent) {
    const directDateElement = asElement(target)?.closest('.ec-day, [data-date]')

    if (directDateElement && root.contains(directDateElement)) {
        return directDateElement
    }

    return [...root.querySelectorAll('.ec-day, [data-date]')].find((dateElement) => {
        const rect = dateElement.getBoundingClientRect()

        return mouseEvent.clientX >= rect.left
            && mouseEvent.clientX <= rect.right
            && mouseEvent.clientY >= rect.top
            && mouseEvent.clientY <= rect.bottom
    })
}

function getDateEvents(root, dateElement) {
    const nestedEvents = [...dateElement.querySelectorAll('[data-event-id], .ec-event')]

    if (nestedEvents.length) {
        return [...new Set(nestedEvents)]
    }

    const dateRect = dateElement.getBoundingClientRect()

    return [...root.querySelectorAll('[data-event-id], .ec-event')].filter((eventElement) => {
        const eventRect = eventElement.getBoundingClientRect()

        return eventRect.left < dateRect.right
            && eventRect.right > dateRect.left
            && eventRect.top < dateRect.bottom
            && eventRect.bottom > dateRect.top
    })
}

function getEventData(eventElement) {
    return eventElement?._x_dataStack?.[0] ?? window.Alpine?.$data(eventElement)
}

function getCalendarView(root) {
    const calendarData = root?._x_dataStack?.[0] ?? window.Alpine?.$data(root)

    return calendarData?.calendar?.getView?.() ?? null
}

async function getContextMenuState(root, eventElement) {
    for (let attempt = 0; attempt < 30; attempt++) {
        const contextMenuElement = root.querySelector('[calendar-context-menu]')
        const eventData = getEventData(eventElement)
        const contextMenu = eventData?.contextMenu
            ?? (contextMenuElement ? window.Alpine?.$data(contextMenuElement) : null)
        const view = eventData?.view ?? getCalendarView(root)

        if (eventData?.event && view && typeof contextMenu?.loadActions === 'function') {
            return { contextMenu, eventData, view }
        }

        await new Promise((resolve) => requestAnimationFrame(resolve))
    }

    return null
}

function hideMaterialPopover() {
    if (! materialPopoverState.element) {
        return
    }

    materialPopoverState.eventElement = null
    materialPopoverState.hoverElement = null
    materialPopoverState.root = null
    materialPopoverState.element.classList.remove('is-visible')
    materialPopoverState.element.setAttribute('aria-hidden', 'true')
}

function ensureMaterialPopover() {
    if (materialPopoverState.element?.isConnected) {
        return materialPopoverState
    }

    const element = document.createElement('div')
    element.className = 'ssb-training-session-material-popover'
    element.setAttribute('role', 'dialog')
    element.setAttribute('aria-hidden', 'true')

    const label = document.createElement('span')
    label.className = 'ssb-training-session-material-popover__label'
    label.textContent = 'Materi'

    const content = document.createElement('p')
    content.className = 'ssb-training-session-material-popover__content'

    element.append(label, content)
    document.body.append(element)

    materialPopoverState = {
        ...materialPopoverState,
        element,
        content,
    }

    return materialPopoverState
}

function positionMaterialPopover(mouseEvent) {
    const { element } = materialPopoverState

    if (! element) {
        return
    }

    const gap = 14
    const viewportPadding = 12
    const popoverRect = element.getBoundingClientRect()
    let left = mouseEvent.clientX + gap
    let top = mouseEvent.clientY + gap

    if (left + popoverRect.width > window.innerWidth - viewportPadding) {
        left = mouseEvent.clientX - popoverRect.width - gap
    }

    if (top + popoverRect.height > window.innerHeight - viewportPadding) {
        top = mouseEvent.clientY - popoverRect.height - gap
    }

    element.style.left = `${Math.max(viewportPadding, left)}px`
    element.style.top = `${Math.max(viewportPadding, top)}px`
}

function showMaterialPopover(root, eventElement, hoverElement, mouseEvent) {
    const material = getEventData(eventElement)?.event?.extendedProps?.trainingFocus

    if (! material) {
        hideMaterialPopover()
        return
    }

    const popover = ensureMaterialPopover()

    materialPopoverState.eventElement = eventElement
    materialPopoverState.hoverElement = hoverElement
    materialPopoverState.root = root
    popover.content.textContent = material
    popover.element.classList.add('is-visible')
    popover.element.setAttribute('aria-hidden', 'false')
    positionMaterialPopover(mouseEvent)
}

async function openSessionContextMenu(mouseEvent) {
    const target = pointerElement(mouseEvent)
    const root = getCalendarRoot(target)

    if (! root) {
        return
    }

    let eventElement = getEventElement(target)

    if (! eventElement) {
        const dateElement = getDateElement(root, target, mouseEvent)
        const dateEvents = dateElement ? getDateEvents(root, dateElement) : []

        if (dateEvents.length === 1) {
            eventElement = dateEvents[0]
        }
    }

    if (! eventElement || ! root.contains(eventElement)) {
        return
    }

    mouseEvent.preventDefault()
    mouseEvent.stopPropagation()

    const state = await getContextMenuState(root, eventElement)

    if (! state) {
        return
    }

    const { contextMenu, eventData, view } = state

    const data = {
        event: eventData.event,
        view,
        tzOffset: -new Date().getTimezoneOffset(),
    }
    const actions = await contextMenu.loadActions('eventClick', data, eventElement)

    if (actions.length) {
        contextMenu.openMenu(mouseEvent, eventElement)
    }
}

function handleMaterialPointerOver(mouseEvent) {
    const target = pointerElement(mouseEvent)
    const root = getCalendarRoot(target)

    if (! root) {
        return
    }

    let eventElement = getEventElement(target)
    const dateElement = getDateElement(root, target, mouseEvent)

    if (! eventElement && dateElement) {
        const dateEvents = getDateEvents(root, dateElement)

        if (dateEvents.length === 1) {
            eventElement = dateEvents[0]
        }
    }

    if (eventElement && eventElement !== materialPopoverState.eventElement) {
        showMaterialPopover(root, eventElement, dateElement ?? eventElement, mouseEvent)
    }
}

function handleMaterialPointerOut(mouseEvent) {
    if (materialPopoverState.hoverElement && ! materialPopoverState.hoverElement.contains(mouseEvent.relatedTarget)) {
        hideMaterialPopover()
    }
}

function openNotificationSession(root, attempt = 0) {
    const sessionId = root?.dataset?.notificationSessionId
    const sessionDate = root?.dataset?.notificationDate
    const calendarData = root?._x_dataStack?.[0] ?? window.Alpine?.$data(root)

    if (! sessionId || root.dataset.notificationSessionOpened === 'true') {
        return
    }

    if (! calendarData?.calendar || ! calendarData.$wire) {
        if (attempt < 60) {
            requestAnimationFrame(() => openNotificationSession(root, attempt + 1))
        }

        return
    }

    root.dataset.notificationSessionOpened = 'true'

    if (sessionDate && typeof calendarData.calendar.gotoDate === 'function') {
        calendarData.calendar.gotoDate(sessionDate)
    }

    calendarData.$wire.openSessionFromNotification(sessionId)
}

function syncNotificationSessionTargets() {
    document.querySelectorAll(calendarSelector).forEach((root) => openNotificationSession(root))
}

function openSessionForDate(mouseEvent) {
    const target = pointerElement(mouseEvent)
    const root = getCalendarRoot(target)

    if (! root) {
        return
    }

    hideMaterialPopover()

    if (getEventElement(target) || target?.closest('button, a, [calendar-context-menu]')) {
        return
    }

    const dateElement = target?.closest('.ec-day, [data-date]')
    const dateEvents = dateElement ? getDateEvents(root, dateElement) : []

    if (dateEvents.length === 1) {
        mouseEvent.preventDefault()
        mouseEvent.stopPropagation()
        dateEvents[0].click()
    }
}

document.addEventListener('click', openSessionForDate, true)
document.addEventListener('contextmenu', openSessionContextMenu, true)
document.addEventListener('pointerover', handleMaterialPointerOver)
document.addEventListener('pointermove', (mouseEvent) => {
    if (materialPopoverState.eventElement) {
        positionMaterialPopover(mouseEvent)
    }
})
document.addEventListener('pointerout', handleMaterialPointerOut)
window.addEventListener('resize', hideMaterialPopover)
window.addEventListener('scroll', hideMaterialPopover, true)
document.addEventListener('livewire:navigated', hideMaterialPopover)
document.addEventListener('livewire:navigated', syncNotificationSessionTargets)
document.addEventListener('DOMContentLoaded', syncNotificationSessionTargets)
setTimeout(syncNotificationSessionTargets, 0)
