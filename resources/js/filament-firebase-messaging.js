import { getApps, initializeApp } from 'firebase/app'
import {
    getMessaging,
    isSupported,
    onRegistered,
    onUnregistered,
    register,
    unregister,
} from 'firebase/messaging'

const enableButton = document.querySelector('[data-ssb-push-enable]')
const logoutForm = document.querySelector('.ssb-sidebar-logout-form')
const runtimeConfigElement = document.getElementById('ssb-firebase-web-config')
let runtimeConfig = {}

try {
    runtimeConfig = JSON.parse(runtimeConfigElement?.textContent ?? '{}')
} catch (error) {
    console.error('Invalid Firebase web runtime configuration.', error)
}

const firebaseConfig = {
    apiKey: runtimeConfig.apiKey,
    authDomain: runtimeConfig.authDomain,
    projectId: runtimeConfig.projectId,
    storageBucket: runtimeConfig.storageBucket,
    messagingSenderId: runtimeConfig.messagingSenderId,
    appId: runtimeConfig.appId,
}

const isConfigured = runtimeConfig.enabled === true
    && Object.values(firebaseConfig).every(Boolean)
    && Boolean(runtimeConfig.vapidKey)
    && Boolean(runtimeConfig.registerUrl)
    && Boolean(runtimeConfig.removeUrl)

const panel = runtimeConfig.panel ?? 'ssb'
const fidStorageKeyFor = (panelName) => panelName + '-filament-firebase-installation-id'
const fidStorageKey = fidStorageKeyFor(panel)
let justEnabled = false
const notificationAudioUrl = '/audio/notifikasi.mp3'
const notificationAudio = new Audio(notificationAudioUrl)
notificationAudio.preload = 'auto'
notificationAudio.volume = 0.8

let messaging = null
let initialized = false
let pendingUnregister = null
let registrationRecoveryInProgress = false
let audioContext = null
let audioUnlocked = false
let audioUnlockPromise = null
let notificationAudioDataPromise = null
let decodedNotificationAudioPromise = null

const csrfToken = () => document.querySelector('meta[name="csrf-token"]')?.content

const loadNotificationAudioData = () => {
    notificationAudioDataPromise ??= fetch(notificationAudioUrl, {
        cache: 'force-cache',
        credentials: 'same-origin',
    }).then((response) => {
        if (!response.ok) {
            throw new Error('Notification audio request failed with status ' + response.status + '.')
        }

        return response.arrayBuffer()
    })

    return notificationAudioDataPromise
}

const decodeNotificationAudio = async () => {
    if (!audioContext) {
        throw new Error('AudioContext is not available.')
    }

    decodedNotificationAudioPromise ??= loadNotificationAudioData()
        .then((audioData) => audioContext.decodeAudioData(audioData.slice(0)))

    return decodedNotificationAudioPromise
}

const unlockNotificationAudio = async () => {
    if (audioUnlocked) {
        return
    }

    if (audioUnlockPromise) {
        return audioUnlockPromise
    }

    audioUnlockPromise = (async () => {
        const AudioContext = window.AudioContext ?? window.webkitAudioContext

        if (!AudioContext) {
            return
        }

        audioContext ??= new AudioContext()

        try {
            if (audioContext.state === 'suspended') {
                await audioContext.resume()
            }

            audioUnlocked = audioContext.state === 'running'
        } catch (error) {
            console.warn('Notification audio unlock failed.', error)
        }

        if (audioUnlocked) {
            await decodeNotificationAudio().catch((error) => {
                console.warn('Notification MP3 preload failed; HTML audio fallback remains available.', error)
            })
        }
    })()

    try {
        await audioUnlockPromise
    } finally {
        audioUnlockPromise = null
    }
}

const unlockAudioOnFirstInteraction = () => {
    unlockNotificationAudio().catch((error) => {
        console.warn('Notification audio unlock failed.', error)
    })
}

window.addEventListener('pointerdown', unlockAudioOnFirstInteraction, {
    capture: true,
})

window.addEventListener('keydown', unlockAudioOnFirstInteraction, {
    capture: true,
})

const playGeneratedNotificationSound = () => {
    if (!audioContext || audioContext.state !== 'running') {
        return false
    }

    const oscillator = audioContext.createOscillator()
    const gain = audioContext.createGain()
    const now = audioContext.currentTime

    oscillator.type = 'sine'
    oscillator.frequency.setValueAtTime(880, now)
    oscillator.frequency.exponentialRampToValueAtTime(660, now + 0.14)
    gain.gain.setValueAtTime(0.0001, now)
    gain.gain.exponentialRampToValueAtTime(0.16, now + 0.01)
    gain.gain.exponentialRampToValueAtTime(0.0001, now + 0.18)

    oscillator.connect(gain)
    gain.connect(audioContext.destination)
    oscillator.start(now)
    oscillator.stop(now + 0.2)

    return true
}

const playNotificationSound = async () => {
    if (audioContext?.state === 'suspended') {
        try {
            await audioContext.resume()
        } catch (error) {
            console.warn('[Push] AudioContext resume failed.', error)
        }
    }

    if (audioContext?.state === 'running') {
        try {
            const source = audioContext.createBufferSource()
            source.buffer = await decodeNotificationAudio()
            source.connect(audioContext.destination)
            source.start()

            return
        } catch (error) {
            console.warn('[Push] AudioContext MP3 playback failed.', error)
        }
    }

    try {
        notificationAudio.currentTime = 0
        await notificationAudio.play()

        return
    } catch (error) {
        console.warn('[Push] HTML audio playback failed.', error)
    }

    if (playGeneratedNotificationSound()) {
        return
    }

    console.warn('[Push] Notification sound was blocked. Interact once with the dashboard and verify the browser site sound settings.')
}

const refreshDatabaseNotifications = () => {
    if (window.Livewire && typeof window.Livewire.dispatch === 'function') {
        window.Livewire.dispatch('databaseNotificationsSent')
    }
}

const handledNotificationIds = new Set()

const handleNotificationData = (data, { playSound = false } = {}) => {
    const notificationId = data.notification_id ?? null

    if (notificationId !== null) {
        if (handledNotificationIds.has(notificationId)) {
            return
        }

        handledNotificationIds.add(notificationId)

        if (handledNotificationIds.size > 100) {
            handledNotificationIds.delete(handledNotificationIds.values().next().value)
        }
    }

    if (playSound) {
        void playNotificationSound()
    }

    if ((data.panel ?? 'ssb') !== panel) {
        return
    }

    refreshDatabaseNotifications()

    if (typeof window.FilamentNotification !== 'function') {
        return
    }

    const notification = new window.FilamentNotification()

    notification
        .title(data.title ?? 'Notifikasi')
        .body(data.body ?? 'Anda memiliki notifikasi baru.')
        .info()

    if (data.destination && window.FilamentNotificationAction) {
        try {
            const destination = new URL(data.open_url ?? data.destination, window.location.origin)

            if (destination.origin === window.location.origin) {
                notification.actions([
                    new window.FilamentNotificationAction('open')
                        .label('Buka')
                        .url(destination.href)
                        .close(),
                ])
            }
        } catch (error) {
            console.warn('Invalid Firebase notification destination.', error)
        }
    }

    notification.send()
}

if ('serviceWorker' in navigator) {
    navigator.serviceWorker.addEventListener('message', (event) => {
        if (event.data?.type !== 'ssb-firebase-notification') {
            return
        }

        handleNotificationData(event.data.data ?? {}, {
            playSound: event.data.playSound === true,
        })
    })
}

/**
 * The button asks to turn push on and disappears once this browser receives it.
 * When the browser blocks notifications it stays, so the user can learn why nothing arrives.
 */
const setEnableButtonState = ({ visible, blocked = false }) => {
    if (!enableButton) {
        return
    }

    enableButton.hidden = !visible
    enableButton.disabled = false

    if (blocked) {
        enableButton.dataset.pushState = 'blocked'
        enableButton.title = 'Notifikasi diblokir browser. Klik untuk melihat cara mengaktifkan.'
        enableButton.setAttribute('aria-label', enableButton.title)

        return
    }

    delete enableButton.dataset.pushState
    enableButton.title = 'Aktifkan notifikasi browser'
    enableButton.setAttribute('aria-label', 'Aktifkan notifikasi browser')
}

const explainBlockedNotifications = () => {
    if (typeof window.FilamentNotification !== 'function') {
        return
    }

    new window.FilamentNotification()
        .title('Notifikasi diblokir browser')
        .body('Klik ikon gembok di sebelah alamat situs, ubah Notifikasi menjadi Izinkan, lalu muat ulang halaman ini.')
        .warning()
        .persistent()
        .send()
}

const confirmPushEnabled = () => {
    if (!justEnabled) {
        return
    }

    justEnabled = false
    void playNotificationSound()

    if (typeof window.FilamentNotification === 'function') {
        new window.FilamentNotification()
            .title('Notifikasi browser aktif')
            .body('Anda akan menerima notifikasi dan suara di browser ini.')
            .success()
            .send()
    }
}

const removeStoredFid = () => {
    window.localStorage.removeItem(fidStorageKey)
}

const removeFid = async (fid) => {
    if (!fid || !runtimeConfig.removeUrl) {
        return
    }

    try {
        await fetch(runtimeConfig.removeUrl + '/' + encodeURIComponent(fid), {
            method: 'DELETE',
        headers: {
            Accept: 'application/json',
            'X-CSRF-TOKEN': csrfToken() ?? '',
        },
        credentials: 'same-origin',
        keepalive: true,
    })
    } catch (error) {
        console.warn('Firebase Messaging FID removal failed.', error)
    }
}

const uploadFid = async (fid) => {
    const previousFid = window.localStorage.getItem(fidStorageKey)

    if (previousFid && previousFid !== fid) {
        await removeFid(previousFid)
    }

    const response = await fetch(runtimeConfig.registerUrl, {
        method: 'POST',
        headers: {
            Accept: 'application/json',
            'Content-Type': 'application/json',
            'X-CSRF-TOKEN': csrfToken() ?? '',
        },
        credentials: 'same-origin',
        body: JSON.stringify({
            fid,
            platform: 'web',
        }),
    })

    if (!response.ok) {
        throw new Error('Firebase Installation ID registration failed with status ' + response.status + '.')
    }

    const responseData = await response.json()

    window.localStorage.setItem(fidStorageKey, fid)
    setEnableButtonState({ visible: false })
    confirmPushEnabled()

    if (responseData.requires_firebase_refresh === true) {
        await recoverFirebaseRegistration()
    }
}

const waitForFirebaseUnregistration = async () => {
    pendingUnregister = {}
    const unregistered = new Promise((resolve) => {
        pendingUnregister.resolve = resolve
    })

    await unregister(messaging)
    await Promise.race([
        unregistered,
        new Promise((resolve) => window.setTimeout(resolve, 2000)),
    ])
}

const recoverFirebaseRegistration = async () => {
    if (registrationRecoveryInProgress || !messaging) {
        return
    }

    registrationRecoveryInProgress = true

    try {
        await waitForFirebaseUnregistration()
        const serviceWorkerRegistration = await navigator.serviceWorker.register('/firebase-messaging-sw.js')

        await register(messaging, {
            vapidKey: runtimeConfig.vapidKey,
            serviceWorkerRegistration,
        })
    } catch (error) {
        console.error('[Push] Firebase registration recovery failed.', error)
        setEnableButtonState({ visible: true })
    } finally {
        registrationRecoveryInProgress = false
    }
}

const subscriptionKey = (subscription) => {
    const key = subscription.options?.applicationServerKey

    return key
        ? btoa(String.fromCharCode(...new Uint8Array(key))).replaceAll('+', '-').replaceAll('/', '_').replace(/=+$/, '')
        : null
}

/**
 * Firebase reuses whatever push subscription the browser already has. One made with the VAPID key of a previous
 * Firebase project is accepted at registration, but every push to it is refused, so it has to be replaced.
 */
const dropOutdatedSubscription = async (serviceWorkerRegistration) => {
    const subscription = await serviceWorkerRegistration.pushManager.getSubscription()
    const key = subscription ? subscriptionKey(subscription) : null

    if (key === null || key === runtimeConfig.vapidKey) {
        return
    }

    await waitForFirebaseUnregistration()
    await subscription.unsubscribe()
}

const initializeMessaging = async () => {
    const app = getApps().length > 0 ? getApps()[0] : initializeApp(firebaseConfig)
    messaging ??= getMessaging(app)

    if (!initialized) {
        onRegistered(messaging, (fid) => {
            uploadFid(fid).catch((error) => {
                console.error('Firebase Installation ID upload failed.', error)
                setEnableButtonState({ visible: true })
            })
        })

        onUnregistered(messaging, (fid) => {
            removeFid(fid).finally(() => {
                if (window.localStorage.getItem(fidStorageKey) === fid) {
                    removeStoredFid()
                }

                pendingUnregister?.resolve()
                pendingUnregister = null
            })
        })

        initialized = true
    }

    return navigator.serviceWorker.register('/firebase-messaging-sw.js')
}

const registerFid = async (requestPermission = false) => {
    if (!isConfigured || !('Notification' in window) || !('serviceWorker' in navigator)) {
        setEnableButtonState({ visible: false })
        return
    }

    if (Notification.permission === 'denied') {
        setEnableButtonState({ visible: true, blocked: true })
        return
    }

    if (requestPermission && Notification.permission === 'default') {
        const permission = await Notification.requestPermission()

        if (permission === 'denied') {
            setEnableButtonState({ visible: true, blocked: true })
            return
        }

        if (permission !== 'granted') {
            setEnableButtonState({ visible: true })
            return
        }
    }

    if (Notification.permission !== 'granted' || !(await isSupported())) {
        setEnableButtonState({ visible: true })
        return
    }

    setEnableButtonState({ visible: false })

    const serviceWorkerRegistration = await initializeMessaging()

    await dropOutdatedSubscription(serviceWorkerRegistration)
    await register(messaging, {
        vapidKey: runtimeConfig.vapidKey,
        serviceWorkerRegistration,
    })
}

const initialize = async () => {
    if (!isConfigured || !('Notification' in window) || !('serviceWorker' in navigator)) {
        setEnableButtonState({ visible: false })
        return
    }

    if (!(await isSupported())) {
        setEnableButtonState({ visible: false })
        return
    }

    if (Notification.permission === 'granted') {
        try {
            await registerFid()
        } catch (error) {
            setEnableButtonState({ visible: true })
            throw error
        }

        return
    }

    if (Notification.permission === 'denied') {
        setEnableButtonState({ visible: true, blocked: true })

        return
    }

    if (Notification.permission === 'default') {
        setEnableButtonState({ visible: true })
    }
}

/**
 * SSB, LTS and Platform share one Firebase registration per browser, so the last panel to sign out removes it.
 */
const isUsedByAnotherPanel = () => ['ssb', 'lts', 'platform']
    .some((panelName) => panelName !== panel && window.localStorage.getItem(fidStorageKeyFor(panelName)) !== null)

window.ssbUnregisterFilamentPush = async () => {
    const storedFid = window.localStorage.getItem(fidStorageKey)

    if (messaging && initialized && !isUsedByAnotherPanel()) {
        try {
            await waitForFirebaseUnregistration()
        } catch (error) {
            console.warn('Firebase Messaging unregister failed.', error)
        }
    }

    if (storedFid) {
        await removeFid(storedFid)
    }

    removeStoredFid()
}

initialize().catch((error) => {
    console.error('Firebase Messaging initialization failed.', error)
})

if (enableButton) {
    enableButton.addEventListener('click', async () => {
        if (Notification.permission === 'denied') {
            explainBlockedNotifications()

            return
        }

        enableButton.disabled = true
        justEnabled = true
        const audioUnlock = unlockNotificationAudio()

        try {
            await registerFid(true)
            await audioUnlock
        } catch (error) {
            console.error('Firebase Messaging registration failed.', error)
            justEnabled = false
            setEnableButtonState({ visible: true })
        } finally {
            enableButton.disabled = false
        }
    })
}

if (logoutForm) {
    logoutForm.addEventListener('submit', async (event) => {
        if (logoutForm.dataset.pushLogoutSubmitting === 'true') {
            return
        }

        event.preventDefault()
        logoutForm.dataset.pushLogoutSubmitting = 'true'

        await Promise.race([
            window.ssbUnregisterFilamentPush(),
            new Promise((resolve) => window.setTimeout(resolve, 800)),
        ])

        HTMLFormElement.prototype.submit.call(logoutForm)
    })
}
