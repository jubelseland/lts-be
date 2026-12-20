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

    const dashboardPaths = { ssb: '/app', lts: '/lts', platform: '/platform' };

    const isClientUnder = (client, path) => {
        const clientPath = new URL(client.url).pathname;

        return clientPath === path || clientPath.startsWith(path + '/');
    };

    const isPanelClient = (client, data) => isClientUnder(client, dashboardPaths[data?.panel] ?? dashboardPaths.ssb);

    const isDashboardClient = (client) => Object.values(dashboardPaths).some((path) => isClientUnder(client, path));

    const isVisible = (client) => client.visibilityState === 'visible';

    const deliver = async (data) => {
        const clients = await self.clients.matchAll({ type: 'window', includeUncontrolled: true });
        const dashboardClients = clients.filter(isDashboardClient);
        const panelClients = dashboardClients.filter((client) => isPanelClient(client, data));
        const soundClient = panelClients.find(isVisible) ?? dashboardClients.find(isVisible) ?? panelClients[0];

        dashboardClients.forEach((client) => {
            client.postMessage({
                type: 'ssb-firebase-notification',
                data,
                playSound: client === soundClient,
            });
        });

        if (panelClients.some(isVisible)) {
            return;
        }

        await self.registration.showNotification(data.title ?? 'Notifikasi', {
            body: data.body ?? 'Anda memiliki notifikasi baru.',
            icon: '/images/landing/bb-logo.png',
            badge: '/images/landing/bb-logo.png',
            requireInteraction: false,
            silent: false,
            data,
            tag: data.notification_id,
        });
    };

    /*
     * Must be registered before the Firebase scripts. Firebase shows no device notification while any tab of this
     * site is visible, so an LTS push was lost whenever the operator was looking at an SSB or public tab.
     */
    self.addEventListener('push', (event) => {
        let data = null;

        try {
            data = event.data?.json()?.data ?? null;
        } catch {
            return;
        }

        if (!data) {
            return;
        }

        event.stopImmediatePropagation();
        event.waitUntil(deliver(data));
    });

    importScripts(
        'https://www.gstatic.com/firebasejs/12.19.0/firebase-app-compat.js',
        'https://www.gstatic.com/firebasejs/12.19.0/firebase-messaging-compat.js',
    );

    firebase.initializeApp(firebaseConfig);
    firebase.messaging();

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
