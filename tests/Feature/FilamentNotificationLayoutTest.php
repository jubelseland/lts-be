<?php

test('database notification header styles keep filters and actions compact', function (): void {
    $view = file_get_contents(base_path('resources/views/vendor/filament-notifications/database-notifications.blade.php'));
    $theme = file_get_contents(base_path('resources/css/filament/ssb/theme.css'));

    expect($view)
        ->toContain('ssb-notification-reference-header__top')
        ->toContain('ssb-notification-reference-header__tabs')
        ->toContain('ssb-notification-reference-read-all');

    expect($theme)
        ->toContain('.ssb-notification-reference-header__top')
        ->toContain('.ssb-notification-reference-header__tabs')
        ->toContain('[data-fi-modal-id="database-notifications"] > .fi-modal-window-ctn')
        ->toContain('justify-content: flex-end !important;')
        ->toContain('padding: 6.75rem clamp(1rem, 6.5vw, 5rem) 1rem !important;')
        ->toContain('width: min(31.5rem, calc(100vw - 1rem)) !important;')
        ->toContain('.ssb-notification-reference-empty');
});

test('short guide previous button wraps from the first step to the last', function (): void {
    $tour = file_get_contents(base_path('resources/js/ssb-tour.js'));

    expect($tour)
        ->toContain('onPrevClick:')
        ->toContain('driverObj.isFirstStep()')
        ->toContain('popover.previousButton.disabled = false')
        ->toContain('driverObj.moveTo(tourSteps.length - 1)');
});
