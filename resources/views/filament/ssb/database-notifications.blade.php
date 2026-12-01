@php
    use App\Models\Notification as SsbNotification;
    use Filament\Support\View\ComponentAttributeBag as FilamentComponentAttributeBag;
    use Filament\Support\View\Components\BadgeComponent;

    $notifications = $this->getNotifications();
    $notificationCollection = $notifications->getCollection();
    $unreadNotificationsCount = $this->getUnreadNotificationsCount();
    $totalNotificationsCount = $this->getNotificationsCount();
    $pollingInterval = session()->has(\App\Services\LtsTenantImpersonationService::SESSION_KEY)
        ? null
        : $this->getPollingInterval();
    $notificationStates = $notificationCollection->mapWithKeys(function (SsbNotification $notification): array {
        return [(string) $notification->getKey() => $this->getNotificationPayload($notification)];
    })->all();
@endphp

<div
    class="fi-no-database"
    x-data="ssbNotificationPanel(
        @js($notificationStates),
        @js(csrf_token()),
        @js($totalNotificationsCount),
        @js($unreadNotificationsCount),
        @js($notifications->hasMorePages())
    )"
    x-init="init()"
    x-on:notifications-marked-all-as-read.window="markAllLocally()"
>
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
                        <h3 id="database-notifications.heading" class="fi-modal-heading">
                            <span class="ssb-notification-header__label">Notifikasi</span>
                            <span
                                x-show="unreadCount > 0"
                                x-text="unreadCount"
                                {{
                                    (new FilamentComponentAttributeBag)->color(BadgeComponent::class, 'gray')->class([
                                        'fi-badge fi-size-xs',
                                    ])
                                }}
                            ></span>
                        </h3>
                        <p class="ssb-notification-reference-header__subtitle">
                            <span x-text="countLabel"></span>
                        </p>
                    </div>

                    @if ($totalNotificationsCount > 0)
                        <button
                            type="button"
                            x-on:click="askConfirmation('clear')"
                            x-bind:disabled="busy"
                            aria-label="Hapus semua notifikasi"
                            title="Hapus semua"
                            class="ssb-notification-header__delete"
                        >
                            <x-filament::icon icon="heroicon-o-trash" class="h-4 w-4" />
                        </button>
                    @endif
                </div>

                <div class="ssb-notification-reference-header__tabs">
                    <nav class="ssb-notification-reference-tabs" aria-label="Filter notifikasi">
                        <button
                            type="button"
                            x-on:click="setFilter('all')"
                            x-bind:class="filter === 'all' ? 'is-active' : ''"
                            class="ssb-notification-reference-tab"
                        >
                            Semua
                        </button>
                        <button
                            type="button"
                            x-on:click="setFilter('unread')"
                            x-bind:class="filter === 'unread' ? 'is-active' : ''"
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

                    <div class="ssb-notification-header__actions">
                        @if ($unreadNotificationsCount > 0)
                            <button
                                type="button"
                                x-on:click="askConfirmation('read-all')"
                                x-bind:disabled="busy"
                                class="ssb-notification-reference-read-all"
                            >
                                <x-filament::icon icon="heroicon-o-check" class="h-3.5 w-3.5" />
                                Tandai semua dibaca
                            </button>
                        @endif
                    </div>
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
                        x-on:keydown.enter.prevent="open(item.id)"
                        x-on:keydown.space.prevent="open(item.id)"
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
                            <p class="ssb-notification-reference-date" x-text="item.date"></p>
                        </div>

                        <span x-show="! item.read" class="ssb-notification-reference-unread-dot"></span>
                    </a>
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
                <p class="ssb-notification-reference-empty__title">Tidak ada notifikasi</p>
                <p class="ssb-notification-reference-empty__body">Semua sudah beres, santai dulu.</p>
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
        Alpine.data('ssbNotificationPanel', (initialItems, csrfToken, totalCount, unreadCount, hasMore) => ({
            items: initialItems,
            csrfToken,
            filter: 'all',
            nextPage: 2,
            totalCount,
            filteredTotal: totalCount,
            unreadCount,
            hasMore,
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
                if (this.filter === 'unread') {
                    return this.visibleCount + ' dari ' + this.filteredTotal + ' belum dibaca'
                }

                return this.visibleCount + ' dari ' + this.totalCount + ' notifikasi'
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
                return Object.values(this.items).filter((item) => this.filter === 'all' || ! item.read)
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

            async open(id) {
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
            },

            async readItem(item) {
                if (item.read) {
                    return
                }

                await this.request('PATCH', item.markReadUrl)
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
                    await this.request('DELETE', item.deleteUrl)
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
                    : 'max-height: 12rem; opacity: 1;'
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
