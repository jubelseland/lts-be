<template x-teleport="body">
    <div
        x-show="confirmation.open"
        x-cloak
        x-transition.opacity
        x-on:click.self="cancelConfirmation()"
        x-on:keydown.escape.window="cancelConfirmation()"
        class="ssb-notification-confirmation"
        role="presentation"
    >
        <div
            x-show="confirmation.open"
            x-transition:enter="ssb-confirmation-enter"
            x-transition:enter-start="ssb-confirmation-enter-start"
            x-transition:enter-end="ssb-confirmation-enter-end"
            x-transition:leave="ssb-confirmation-leave"
            x-transition:leave-start="ssb-confirmation-leave-start"
            x-transition:leave-end="ssb-confirmation-leave-end"
            x-on:click.stop
            role="dialog"
            aria-modal="true"
            aria-labelledby="ssb-notification-confirmation-title"
            class="ssb-notification-confirmation__dialog"
        >
            <div class="ssb-notification-confirmation__icon" aria-hidden="true">
                <x-filament::icon icon="heroicon-o-exclamation-triangle" class="h-5 w-5" />
            </div>
            <h2 id="ssb-notification-confirmation-title" x-text="confirmation.title"></h2>
            <p x-text="confirmation.message"></p>
            <div class="ssb-notification-confirmation__actions">
                <button type="button" x-on:click="cancelConfirmation()" class="ssb-notification-confirmation__cancel">
                    Batal
                </button>
                <button type="button" x-on:click="confirmConfirmation()" class="ssb-notification-confirmation__confirm" x-text="confirmation.confirmLabel"></button>
            </div>
        </div>
    </div>
</template>
