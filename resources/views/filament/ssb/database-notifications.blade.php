@php
    use Illuminate\Database\Eloquent\Model;
    use Filament\Support\View\ComponentAttributeBag as FilamentComponentAttributeBag;
    use Filament\Support\View\Components\BadgeComponent;

    $notifications = $this->getNotifications();
    $notificationCollection = $notifications->getCollection();
    $unreadNotificationsCount = $this->getUnreadNotificationsCount();
    $totalNotificationsCount = $this->getNotificationsCount();
    $pollingInterval = $this->getPanelPollingInterval();
    $snapshot = [
        'items' => $notificationCollection
            ->map(fn (Model $notification): array => $this->getNotificationPayload($notification))
            ->values()
            ->all(),
        'total' => $totalNotificationsCount,
        'unread' => $unreadNotificationsCount,
        'hasMore' => $notifications->hasMorePages(),
    ];
@endphp

<div
    class="fi-no-database"
    x-data="ssbNotificationPanel(@js(csrf_token()))"
    x-on:notifications-marked-all-as-read.window="markAllLocally()"
>
    {{-- Server data is merged through this element so that re-rendering keeps the open tab and loaded pages. --}}
    <span
        hidden
        wire:key="ssb-notification-snapshot-{{ md5(json_encode($snapshot)) }}"
        x-init="sync({{ \Illuminate\Support\Js::from($snapshot) }})"
    ></span>

    <x-filament::modal
        aria-labelledby="database-notifications.heading"
        close-button
        :extra-modal-window-attribute-bag="
            new FilamentComponentAttributeBag([
                'autofocus' => true,
                'tabindex' => '-1',
            ])
        "
        id="database-notifications"
        sticky-header
        teleport="body"
        width="md"
        :extra-modal-overlay-attribute-bag="
            new FilamentComponentAttributeBag([
                'x-on:click' => '$dispatch(\'close-modal\', { id: \'database-notifications\' })',
            ])
        "
        :attributes="
            new FilamentComponentAttributeBag([
                'wire:poll.' . $pollingInterval => $pollingInterval ? '' : false,
            ])
        "
    >
        @if ($trigger = $this->getTrigger())
            <x-slot name="trigger">
                {{ $trigger->with(['unreadNotificationsCount' => $unreadNotificationsCount]) }}
            </x-slot>
        @endif

        <x-slot name="header">
            <div class="ssb-notification-header ssb-notification-reference-header">
                <div class="ssb-notification-reference-header__top">
                    <div class="ssb-notification-header__start">
                        <h3 id="database-notifications.heading" class="fi-modal-heading">Notifikasi</h3>
                        <p class="ssb-notification-reference-header__subtitle" x-text="countLabel"></p>
                    </div>

                    <button
                        type="button"
                        x-show="totalCount > 0"
                        x-on:click="askConfirmation('clear')"
                        x-bind:disabled="busy"
                        aria-label="Hapus semua notifikasi"
                        title="Hapus semua"
                        class="ssb-notification-header__delete"
                    >
                        <x-filament::icon icon="heroicon-o-trash" class="h-4 w-4" />
                    </button>
                </div>

                <div class="ssb-notification-reference-header__tabs">
                    <nav class="ssb-notification-reference-tabs" aria-label="Filter notifikasi">
                        <button
                            type="button"
                            x-on:click="setFilter('all')"
                            x-bind:class="filter === 'all' ? 'is-active' : ''"
                            x-bind:aria-pressed="filter === 'all'"
                            class="ssb-notification-reference-tab"
                        >
                            Semua
                        </button>
                        <button
                            type="button"
                            x-on:click="setFilter('unread')"
                            x-bind:class="filter === 'unread' ? 'is-active' : ''"
                            x-bind:aria-pressed="filter === 'unread'"
                            class="ssb-notification-reference-tab"
                        >
                            Belum dibaca
                            <span
                                x-show="unreadCount > 0"
                                x-text="unreadCount"
                                class="ssb-notification-reference-tab__badge"
                            ></span>
                        </button>
                    </nav>

                    <button
                        type="button"
                        x-show="unreadCount > 0"
                        x-on:click="askConfirmation('read-all')"
                        x-bind:disabled="busy"
                        class="ssb-notification-reference-read-all"
                    >
                        <x-filament::icon icon="heroicon-o-check" class="h-3.5 w-3.5" />
                        Tandai semua dibaca
                    </button>
                </div>
            </div>
        </x-slot>

        <div
            aria-label="{{ __('filament-notifications::database.modal.heading') }}"
            role="list"
            class="fi-no-notifications"
            x-ref="notificationList"
            x-on:scroll.passive="handleListScroll($event)"
        >
            <template x-for="item in visibleItems()" :key="item.id">
                <div
                    role="listitem"
                    class="ssb-db-notification-row ssb-notification-reference-row"
                    x-bind:aria-hidden="item.gone ? 'true' : 'false'"
                    x-bind:style="itemStyle(item)"
                >
                    <p x-show="startsGroup(item)" x-text="item.group" class="ssb-notification-reference-group"></p>

                    <div class="ssb-notification-reference-swipe-area">
                    <div
                        class="ssb-notification-reference-swipe ssb-notification-reference-swipe--delete"
                        x-bind:style="swipeStyle(item, 'delete')"
                        aria-hidden="true"
                    >
                        <x-filament::icon icon="heroicon-o-trash" class="h-5 w-5" />
                        <span>Hapus</span>
                    </div>

                    <div
                        class="ssb-notification-reference-swipe ssb-notification-reference-swipe--read"
                        x-bind:style="swipeStyle(item, 'read')"
                        aria-hidden="true"
                    >
                        <span>Dibaca</span>
                        <x-filament::icon icon="heroicon-o-check" class="h-5 w-5" />
                    </div>

                    <span x-show="! item.read" class="fi-sr-only">
                        {{ __('filament-notifications::database.modal.unread_label') }}
                    </span>

                    <a
                        x-bind:href="item.openUrl || item.url || '#'"
                        draggable="false"
                        tabindex="0"
                        aria-label="Buka notifikasi"
                        x-on:pointerdown="pointerDown($event, item.id)"
                        x-on:pointermove="pointerMove($event, item.id)"
                        x-on:pointerup="pointerUp($event, item.id)"
                        x-on:pointercancel="pointerCancel(item.id)"
                        x-on:click.stop="handleClick($event, item.id)"
                        x-on:keydown.enter.prevent="openNotification(item.id)"
                        x-on:keydown.space.prevent="openNotification(item.id)"
                        x-on:keydown.delete.prevent="remove(item.id, $el.offsetWidth)"
                        x-bind:class="item.read ? 'is-read' : 'is-unread'"
                        x-bind:style="cardStyle(item)"
                        class="ssb-notification-reference-card"
                    >
                        <div
                            x-bind:class="'ssb-notification-reference-icon ssb-notification-reference-icon--' + item.status"
                            class="ssb-notification-reference-icon"
                        >
                            <span x-show="item.icon === 'payment'" x-cloak>
                                <x-filament::icon icon="heroicon-o-banknotes" class="h-5 w-5" />
                            </span>
                            <span x-show="item.icon === 'announcement'" x-cloak>
                                <x-filament::icon icon="heroicon-o-megaphone" class="h-5 w-5" />
                            </span>
                            <span x-show="item.icon === 'training'" x-cloak>
                                <x-filament::icon icon="heroicon-o-calendar-days" class="h-5 w-5" />
                            </span>
                            <span x-show="item.icon === 'attendance'" x-cloak>
                                <x-filament::icon icon="heroicon-o-clipboard-document-check" class="h-5 w-5" />
                            </span>
                            <span x-show="item.icon === 'leave'" x-cloak>
                                <x-filament::icon icon="heroicon-o-document-text" class="h-5 w-5" />
                            </span>
                            <span x-show="item.icon === 'injury'" x-cloak>
                                <x-filament::icon icon="heroicon-o-heart" class="h-5 w-5" />
                            </span>
                            <span x-show="item.icon === 'marketplace'" x-cloak>
                                <x-filament::icon icon="heroicon-o-shopping-cart" class="h-5 w-5" />
                            </span>
                            <span x-show="item.icon === 'scholarship'" x-cloak>
                                <x-filament::icon icon="heroicon-o-academic-cap" class="h-5 w-5" />
                            </span>
                            <span x-show="item.icon === 'achievement'" x-cloak>
                                <x-filament::icon icon="heroicon-o-trophy" class="h-5 w-5" />
                            </span>
                            <span x-show="item.icon === 'entry'" x-cloak>
                                <x-filament::icon icon="heroicon-o-clipboard-document-list" class="h-5 w-5" />
                            </span>
                            <span x-show="item.icon === 'match'" x-cloak>
                                <x-filament::icon icon="heroicon-o-flag" class="h-5 w-5" />
                            </span>
                            <span x-show="item.icon === 'application'" x-cloak>
                                <x-filament::icon icon="heroicon-o-building-office-2" class="h-5 w-5" />
                            </span>
                            <span x-show="item.icon === 'subscription'" x-cloak>
                                <x-filament::icon icon="heroicon-o-cube" class="h-5 w-5" />
                            </span>
                            <span x-show="item.icon === 'withdrawal'" x-cloak>
                                <x-filament::icon icon="heroicon-o-arrow-up-tray" class="h-5 w-5" />
                            </span>
                            <span x-show="item.icon === 'default'" x-cloak>
                                <x-filament::icon icon="heroicon-o-bell" class="h-5 w-5" />
                            </span>
                        </div>

                        <div class="ssb-notification-reference-copy">
                            <p class="ssb-notification-reference-title" x-text="item.title"></p>
                            <p
                                x-show="item.body"
                                x-text="item.body"
                                class="ssb-notification-reference-body"
                            ></p>
                            <p class="ssb-notification-reference-meta">
                                <span class="ssb-notification-reference-category" x-text="item.category"></span>
                                <span class="ssb-notification-reference-date" x-text="item.date"></span>
                            </p>
                        </div>

                        <span x-show="! item.read" class="ssb-notification-reference-unread-dot"></span>
                    </a>

                    <div class="ssb-notification-reference-actions">
                        <button
                            type="button"
                            x-show="! item.read"
                            x-on:click="markAsRead(item.id)"
                            aria-label="Tandai dibaca"
                            title="Tandai dibaca"
                            class="ssb-notification-reference-action"
                        >
                            <x-filament::icon icon="heroicon-o-check" class="h-4 w-4" />
                        </button>
                        <button
                            type="button"
                            x-on:click="remove(item.id, $el.closest('.ssb-notification-reference-swipe-area').offsetWidth)"
                            aria-label="Hapus notifikasi"
                            title="Hapus"
                            class="ssb-notification-reference-action ssb-notification-reference-action--delete"
                        >
                            <x-filament::icon icon="heroicon-o-trash" class="h-4 w-4" />
                        </button>
                    </div>
                    </div>
                </div>
            </template>

            <div
                x-ref="notificationSentinel"
                x-show="hasMore"
                x-bind:aria-hidden="hasMore ? 'false' : 'true'"
                class="ssb-notification-reference-sentinel"
                aria-live="polite"
            >
                <span
                    x-show="loadingMore"
                    class="ssb-notification-reference-loading"
                >
                    <span class="ssb-notification-reference-loading__spinner" aria-hidden="true"></span>
                    Memuat notifikasi...
                </span>
                <span x-show="! loadingMore && hasMore">Gulir untuk memuat notifikasi lainnya</span>
            </div>

            <div
                x-show="visibleCount === 0 && ! loadingMore"
                x-cloak
                class="ssb-notification-reference-empty"
            >
                <div class="ssb-notification-reference-empty__icon">
                    <x-filament::icon icon="heroicon-o-bell-slash" class="h-8 w-8" />
                </div>
                <p
                    class="ssb-notification-reference-empty__title"
                    x-text="filter === 'unread' ? 'Semua sudah dibaca' : 'Belum ada notifikasi'"
                ></p>
                <p class="ssb-notification-reference-empty__body">{{ $this->getEmptyStateDescription() }}</p>
            </div>
        </div>

        @if ($broadcastChannel = $this->getBroadcastChannel())
            @script
                <script>
                    window.addEventListener('EchoLoaded', () => {
                        window.Echo.private(@js($broadcastChannel)).listen(
                            '.database-notifications.sent',
                            () => setTimeout(() => $wire.call('$refresh'), 500),
                        )
                    })

                    if (window.Echo) {
                        window.dispatchEvent(new CustomEvent('EchoLoaded'))
                    }
                </script>
            @endscript
        @endif

        <div class="ssb-notification-reference-hint">
            <span><span class="ssb-notification-reference-hint__delete">→</span> geser kanan: hapus</span>
            <span><span class="ssb-notification-reference-hint__read">←</span> geser kiri: tandai dibaca</span>
        </div>
    </x-filament::modal>

    <x-ssb-confirmation-modal />

    <div
        x-show="toast.show"
        x-transition.opacity
        x-text="toast.message"
        class="ssb-notification-reference-toast"
    ></div>
</div>

@script
    <script>
        Alpine.data('ssbNotificationPanel', (csrfToken) => ({
            items: {},
            csrfToken,
            filter: 'all',
            nextPage: 2,
            totalCount: 0,
            filteredTotal: 0,
            unreadCount: 0,
            hasMore: false,
            threshold: 90,
            maxDrag: 130,
            busy: false,
            loadingMore: false,
            toast: { show: false, message: '' },
            confirmation: {
                open: false,
                action: null,
                title: '',
                message: '',
                confirmLabel: 'Konfirmasi',
            },

            get visibleCount() {
                return this.visibleItems().filter((item) => ! item.gone).length
            },

            get countLabel() {
                if (this.unreadCount > 0) {
                    return this.unreadCount + ' belum dibaca dari ' + this.totalCount
                }

                return this.totalCount > 0 ? 'Semua sudah dibaca' : 'Tidak ada notifikasi'
            },

            init() {
                const setupInfiniteScroll = () => {
                    if (! this.$refs.notificationList || ! this.$refs.notificationSentinel || ! window.SsbHooks?.createInfiniteScroll) {
                        return
                    }

                    this.infiniteScroll?.disconnect()
                    this.infiniteScroll = window.SsbHooks.createInfiniteScroll({
                        load: () => this.loadMore(),
                        shouldLoad: () => this.hasMore && ! this.loadingMore,
                        root: this.$refs.notificationList,
                    })
                    this.infiniteScroll.observe(this.$refs.notificationSentinel)
                    this.loadIfNeeded()
                }

                this.$nextTick(() => {
                    setupInfiniteScroll()

                    if (! this.infiniteScroll) {
                        window.addEventListener('SsbHooksReady', setupInfiniteScroll, { once: true })
                    }
                })
            },

            destroy() {
                this.infiniteScroll?.disconnect()
            },

            visibleItems() {
                return Object.values(this.items)
                    .filter((item) => this.filter === 'all' || ! item.read)
                    .sort((first, second) => second.timestamp - first.timestamp)
            },

            sync(snapshot) {
                const oldest = snapshot.items[snapshot.items.length - 1]?.timestamp
                const next = {}

                Object.values(this.items).forEach((item) => {
                    if (snapshot.hasMore && item.timestamp <= oldest) {
                        next[item.id] = item
                    }
                })

                snapshot.items.forEach((item) => {
                    const { x, dragging, moved, gone, ...fresh } = item

                    next[item.id] = this.items[item.id] ? Object.assign(this.items[item.id], fresh) : item
                })

                this.items = next
                this.totalCount = snapshot.total
                this.unreadCount = snapshot.unread
                this.filteredTotal = this.filter === 'unread' ? snapshot.unread : snapshot.total
                this.hasMore = this.visibleItems().length < this.filteredTotal
                this.$nextTick(() => this.loadIfNeeded())
            },

            startsGroup(item) {
                const items = this.visibleItems().filter((entry) => ! entry.gone)
                const index = items.findIndex((entry) => entry.id === item.id)

                return index === 0 || (index > 0 && items[index - 1].group !== item.group)
            },

            setFilter(filter) {
                if (this.filter === filter || this.loadingMore) {
                    return
                }

                this.filter = filter
                this.items = {}
                this.nextPage = 1
                this.hasMore = true
                this.filteredTotal = 0
                this.loadMore()
            },

            askConfirmation(action) {
                if (this.busy) {
                    return
                }

                this.confirmation = action === 'clear'
                    ? {
                        open: true,
                        action,
                        title: 'Hapus semua notifikasi?',
                        message: 'Semua notifikasi akan dihapus dan tidak dapat dipulihkan.',
                        confirmLabel: 'Hapus semua',
                    }
                    : {
                        open: true,
                        action,
                        title: 'Tandai semua notifikasi sudah dibaca?',
                        message: 'Semua notifikasi yang belum dibaca akan ditandai sebagai sudah dibaca.',
                        confirmLabel: 'Tandai semua',
                    }
            },

            cancelConfirmation() {
                this.confirmation.open = false
            },

            async confirmConfirmation() {
                const action = this.confirmation.action

                if (! action || this.busy) {
                    return
                }

                this.cancelConfirmation()
                this.busy = true

                try {
                    if (action === 'clear') {
                        await this.$wire.clearNotifications()
                    } else {
                        await this.$wire.markAllNotificationsAsRead()
                        this.markAllLocally()
                    }
                } catch (error) {
                    this.showToast('Notifikasi gagal diperbarui')
                } finally {
                    this.busy = false
                }
            },

            async loadMore() {
                if (! this.hasMore || this.loadingMore) {
                    return
                }

                this.loadingMore = true

                try {
                    const response = await this.$wire.getNotificationFeed(this.nextPage, this.filter)

                    response.data.forEach((item) => {
                        this.items[item.id] = item
                    })

                    this.nextPage = response.meta.page + 1
                    this.totalCount = this.filter === 'all' ? response.meta.total : this.totalCount
                    this.filteredTotal = response.meta.total
                    this.unreadCount = response.meta.unread_count
                    this.hasMore = response.meta.has_more
                } catch (error) {
                    this.showToast('Notifikasi gagal dimuat')
                } finally {
                    this.loadingMore = false
                    this.$nextTick(() => this.loadIfNeeded())
                }
            },

            handleListScroll(event) {
                const list = event.currentTarget
                const distanceToBottom = list.scrollHeight - list.scrollTop - list.clientHeight

                if (distanceToBottom <= 160) {
                    void this.loadMore()
                }
            },

            loadIfNeeded() {
                const list = this.$refs.notificationList

                if (list && this.hasMore && list.scrollHeight <= list.clientHeight + 16) {
                    void this.loadMore()
                }
            },

            async request(method, url) {
                const response = await fetch(url, {
                    method,
                    headers: {
                        Accept: 'application/json',
                        'X-CSRF-TOKEN': this.csrfToken,
                        'X-Requested-With': 'XMLHttpRequest',
                    },
                })

                if (! response.ok) {
                    throw new Error('Notification request failed')
                }

                return response
            },

            async openNotification(id) {
                const item = this.items[id]

                if (item === undefined || this.busy) {
                    return
                }

                this.busy = true

                try {
                    if (item.openUrl) {
                        window.location.assign(item.openUrl)
                    } else {
                        await this.readItem(item)

                        if (! item.url) {
                            this.showToast('Notifikasi ditandai dibaca')

                            return
                        }

                        window.location.assign(item.url)
                    }
                } catch (error) {
                    this.showToast('Notifikasi gagal diperbarui')
                } finally {
                    this.busy = false
                }
            },

            handleClick(event, id) {
                const item = this.items[id]

                if (item?.suppressClick) {
                    event.preventDefault()
                    item.suppressClick = false

                    return
                }

                // Without a server route that marks it on open, mark it here before leaving the page.
                if (item && ! item.openUrl && ! event.ctrlKey && ! event.metaKey && ! event.shiftKey) {
                    event.preventDefault()
                    void this.openNotification(id)
                }
            },

            async readItem(item) {
                if (item.read) {
                    return
                }

                if (item.markReadUrl) {
                    await this.request('PATCH', item.markReadUrl)
                } else {
                    await this.$wire.markNotificationAsRead(item.id)
                }

                item.read = true
                this.unreadCount = Math.max(0, this.unreadCount - 1)

                if (this.filter === 'unread') {
                    this.filteredTotal = Math.max(0, this.filteredTotal - 1)
                }
            },

            async markAsRead(id) {
                const item = this.items[id]

                if (item === undefined || item.read || this.busy) {
                    return
                }

                this.busy = true

                try {
                    await this.readItem(item)
                    this.showToast('Notifikasi ditandai dibaca')
                } catch (error) {
                    this.showToast('Notifikasi gagal diperbarui')
                } finally {
                    this.busy = false
                }
            },

            markAllLocally() {
                Object.values(this.items).forEach((item) => item.read = true)
                this.unreadCount = 0
                this.filteredTotal = this.filter === 'unread' ? 0 : this.filteredTotal
            },

            async remove(id, width) {
                const item = this.items[id]

                if (item === undefined || item.deleting || this.busy) {
                    return
                }

                item.deleting = true
                item.x = width
                item.dragging = false

                try {
                    if (item.deleteUrl) {
                        await this.request('DELETE', item.deleteUrl)
                    } else {
                        await this.$wire.removeNotification(id)
                    }

                    item.gone = true
                    this.totalCount = Math.max(0, this.totalCount - 1)
                    this.filteredTotal = Math.max(0, this.filteredTotal - 1)

                    if (! item.read) {
                        this.unreadCount = Math.max(0, this.unreadCount - 1)
                    }

                    setTimeout(() => {
                        delete this.items[id]
                    }, 300)
                    this.showToast('Notifikasi dihapus')
                } catch (error) {
                    item.deleting = false
                    item.x = 0
                    this.showToast('Notifikasi gagal dihapus')
                }
            },

            pointerDown(event, id) {
                const item = this.items[id]

                if (
                    item === undefined
                    || (event.pointerType === 'mouse' && event.button !== 0)
                ) {
                    return
                }

                item.startX = event.clientX
                item.x = 0
                item.dragging = true
                item.moved = false
                event.currentTarget.setPointerCapture?.(event.pointerId)
            },

            pointerMove(event, id) {
                const item = this.items[id]

                if (item === undefined || ! item.dragging) {
                    return
                }

                const distance = event.clientX - item.startX

                if (Math.abs(distance) > 6) {
                    item.moved = true
                }

                if (item.moved) {
                    item.x = Math.max(-this.maxDrag, Math.min(this.maxDrag, distance))
                }
            },

            pointerUp(event, id) {
                const item = this.items[id]

                if (item === undefined || ! item.dragging) {
                    return
                }

                item.dragging = false

                if (! item.moved) {
                    item.x = 0

                    return
                }

                const distance = item.x
                const width = event.currentTarget.offsetWidth

                if (distance >= this.threshold) {
                    item.suppressClick = true
                    window.setTimeout(() => item.suppressClick = false, 350)

                    return this.remove(id, width)
                }

                item.x = 0

                if (distance <= -this.threshold) {
                    item.suppressClick = true
                    window.setTimeout(() => item.suppressClick = false, 350)

                    return this.markAsRead(id)
                }
            },

            pointerCancel(id) {
                const item = this.items[id]

                if (item !== undefined) {
                    item.dragging = false
                    item.x = 0
                }
            },

            itemStyle(item) {
                return item.gone
                    ? 'max-height: 0; opacity: 0; overflow: hidden;'
                    : 'max-height: 20rem; opacity: 1;'
            },

            cardStyle(item) {
                return 'transform: translateX(' + (item.x ?? 0) + 'px); transition: ' + (item.dragging ? 'none' : 'transform .25s ease')
            },

            swipeStyle(item, action) {
                const distance = item.x ?? 0
                const opacity = action === 'delete'
                    ? Math.min(1, Math.max(0, distance) / this.threshold)
                    : Math.min(1, Math.max(0, -distance) / this.threshold)

                return 'opacity: ' + opacity
            },

            showToast(message) {
                this.toast = { show: true, message }
                clearTimeout(this.toastTimer)
                this.toastTimer = setTimeout(() => this.toast.show = false, 2200)
            },
        }))
    </script>
@endscript
