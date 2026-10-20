<?php

use App\Filament\App\Pages\TenantProfile;

test('tenant profile page uses a compact settings shell', function (): void {
    $page = app(TenantProfile::class);

    expect($page->getExtraBodyAttributes())->toMatchArray([
        'class' => 'ssb-tenant-profile-page',
    ])
        ->and($page->getSubheading())->toBe('Kelola identitas Akademi, absensi, dan pengaturan dasar.')
        ->and($page->getTitle())->toBe('Profil Akademi & Pengaturan');
});

test('tenant profile tabs stay compact and do not use oversized pill buttons', function (): void {
    $theme = (string) file_get_contents(base_path('resources/css/filament/ssb/theme.css'));

    expect($theme)
        ->toContain('.ssb-tenant-profile-page')
        ->toContain('.ssb-profile-tabs > .fi-tabs')
        ->toContain('.ssb-profile-location-tabs > .fi-tabs')
        ->toContain('border-bottom: 1px solid #e2e8f0')
        ->toContain('background: #fcb400')
        ->toContain('min-height: 2.5rem')
        ->toContain('outline: none')
        ->toContain('box-shadow: none')
        ->not->toContain('0 0 0 4px #002454')
        ->not->toContain('outline: 2px solid #fcb400')
        ->toContain('@media (prefers-reduced-motion: reduce)');

    expect($theme)
        ->not->toContain('min-width: 10.5rem')
        ->not->toContain('min-height: 3.35rem')
        ->not->toContain('min-width: 13rem');
});

test('sidebar brand logos match the landing brand marks', function (): void {
    $logo = (string) file_get_contents(base_path('resources/views/filament/ssb/logo.blade.php'));
    $collapseToggle = (string) file_get_contents(base_path('resources/views/filament/ssb/sidebar-collapse-toggle.blade.php'));

    expect($logo)
        ->toContain('src="/images/landing/bb-logo.png"')
        ->toContain('width="48"')
        ->toContain('height="48"')
        ->toContain('src="/images/landing/fcb.webp"')
        ->toContain('alt="FC Bayern München"')
        ->toContain('width="40"')
        ->toContain('height="40"');

    expect($collapseToggle)
        ->toContain('src="/images/landing/bb-logo.png"')
        ->toContain('width="48"')
        ->toContain('height="48"');
});

test('sidebar navigation adds full-label tooltips', function (): void {
    $script = (string) file_get_contents(base_path('resources/js/ssb-tour.js'));

    expect($script)
        ->toContain('applySidebarItemTooltips')
        ->toContain('.fi-sidebar-item-label, .fi-sidebar-group-label')
        ->toContain("'.fi-sidebar-item-btn, .fi-sidebar-group-dropdown-trigger-btn'")
        ->toContain("item.setAttribute('title', label)");
});
