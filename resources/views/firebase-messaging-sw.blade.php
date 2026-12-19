@php
    $firebaseConfig = [
        'enabled' => (bool) ($firebase['enabled'] ?? false),
        'apiKey' => $firebase['api_key'] ?? null,
        'authDomain' => $firebase['auth_domain'] ?? null,
        'projectId' => $firebase['project_id'] ?? null,
        'storageBucket' => $firebase['storage_bucket'] ?? null,
        'messagingSenderId' => $firebase['messaging_sender_id'] ?? null,
        'appId' => $firebase['app_id'] ?? null,
    ];
@endphp

(() => {
    const firebaseConfig = @json($firebaseConfig);

    self.addEventListener('install', (event) => {
        event.waitUntil(self.skipWaiting());
    });

    self.addEventListener('activate', (event) => {
        event.waitUntil(self.clients.claim());
    });

    if (!firebaseConfig.enabled || !firebaseConfig.projectId) {
        return;
    }

    importScripts(
        'https://www.gstatic.com/firebasejs/12.19.0/firebase-app-compat.js',
        'https://www.gstatic.com/firebasejs/12.19.0/firebase-messaging-compat.js',
    );

    firebase.initializeApp(firebaseConfig);

    const messaging = firebase.messaging();

    const panelPath = (data) => ({ lts: '/lts', platform: '/platform' })[data?.panel] ?? '/app';

    const isPanelClient = (client, data) => {
        const path = new URL(client.url).pathname;

        return path === panelPath(data) || path.startsWith(panelPath(data) + '/');
    };

    messaging.onBackgroundMessage((payload) => {
        const data = payload.data ?? {};
        const title = data.title ?? 'Notifikasi';
        const body = data.body ?? 'Anda memiliki notifikasi baru.';

        return Promise.all([
            self.registration.showNotification(title, {
                body,
                icon: '/images/landing/bb-logo.png',
                badge: '/images/landing/bb-logo.png',
                requireInteraction: false,
                silent: false,
                data,
                tag: data.notification_id,
            }),
            self.clients.matchAll({ type: 'window', includeUncontrolled: true }).then((clients) => {
                const panelClients = clients.filter((client) => isPanelClient(client, data));
                const candidates = panelClients.length > 0 ? panelClients : clients;
                const soundClient = candidates.find((client) => client.visibilityState === 'visible') ?? candidates[0];

                clients.forEach((client) => {
                    client.postMessage({
                        type: 'ssb-firebase-notification',
                        data,
                        playSound: client === soundClient,
                    });
                });
            }),
        ]);
    });

    self.addEventListener('notificationclick', (event) => {
        event.notification.close();

        const destination = event.notification.data?.open_url ?? event.notification.data?.destination;

        if (!destination) {
            return;
        }

        const target = new URL(destination, self.location.origin);

        if (target.origin !== self.location.origin) {
            return;
        }

        event.waitUntil(
            self.clients.matchAll({ type: 'window', includeUncontrolled: true }).then((clients) => {
                const existingClient = clients.find((client) => client.url.startsWith(self.location.origin)
                    && isPanelClient(client, event.notification.data));

                if (existingClient) {
                    return existingClient.focus()
                        .then(() => existingClient.navigate(target.href))
                        .catch(() => self.clients.openWindow(target.href));
                }

                return self.clients.openWindow(target.href);
            }),
        );
    });
})();
