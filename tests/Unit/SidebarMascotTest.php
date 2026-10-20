<?php

use App\Models\User;
use App\Support\SidebarMascot;
use Filament\Facades\Filament;

test('sidebar mascot lists the public WebP maskot images', function (): void {
    $files = SidebarMascot::files();

    expect($files)->not->toBeEmpty()
        ->and(collect($files)->map(fn (string $path): string => basename($path))->all())
        ->toContain('1.webp', '2.webp', '3.webp');
});

test('sidebar mascot picks a public url from the maskot folder', function (): void {
    $url = SidebarMascot::randomUrl();
    $files = collect(SidebarMascot::files())->map(fn (string $path): string => basename($path));

    expect($url)->toBeString()
        ->and($url)->toContain('/images/maskot/')
        ->and($files)->toContain('1.webp', '2.webp', '3.webp')
        ->and($url)->toEndWith('.webp')
        ->and($files->contains(basename((string) $url)))->toBeTrue();
});

test('sidebar account footer renders the dark card, profile, logout, and mascot overlay', function (): void {
    Filament::setCurrentPanel(Filament::getPanel('ssb'));

    $html = view('filament.ssb.sidebar-account-footer', [
        'user' => new User([
            'name' => 'Dewi Atmaja',
            'email' => 'dewi.admin@example.com',
        ]),
        'roleName' => 'Administrator',
        'mascotUrl' => asset('images/maskot/2.webp'),
        'avatarUrl' => null,
        'initials' => 'DA',
    ])->render();

    expect($html)
        ->toContain('ssb-sidebar-user-card')
        ->toContain('ssb-sidebar-user-card__surface')
        ->toContain('ssb-sidebar-user-card__mascot')
        ->toContain('/images/maskot/2.webp')
        ->toContain('dewi.admin@example.com')
        ->toContain('dewi.admin@example.com')
        ->toContain('Administrator')
        ->toContain('Keluar')
        ->not->toContain('>DA</div>')
        ->not->toContain('ssb-sidebar-user-card__avatar-image');

    expect(file_get_contents(base_path('resources/views/filament/ssb/sidebar-account-footer.blade.php')))
        ->toContain('Heroicon::OutlinedUserCircle');

    expect(file_get_contents(base_path('resources/css/filament/ssb/theme.css')))
        ->toContain('ssb-sidebar-user-card__surface')
        ->toContain('isolation: isolate')
        ->toContain('ssb-sidebar-user-card__mascot')
        ->toContain('#002454')
        ->toContain('rgb(252 180 0')
        ->toContain('#d80018')
        ->toContain('.fi-sidebar-item.fi-active > .fi-sidebar-item-btn')
        ->toContain('background-color: #002454')
        ->toContain('.fi-sidebar-item-grouped-border-part')
        ->toContain('background: #fff')
        ->not->toContain('#061b15')
        ->not->toContain('#fee2e2')
        ->not->toContain('rgb(14 165 233')
        ->toContain('ssb-dash-blob-drift-a')
        ->toContain('ssb-root-wash')
        ->toContain('.fi-panel-ssb .fi-layout::before')
        ->toContain('background-color: #fcb400')
        ->toContain('background-color: #d80018')
        ->not->toContain('repeating-linear-gradient');

    expect(file_get_contents(base_path('app/Providers/Filament/AppPanelProvider.php')))
        ->toContain("500 => '#002454'")
        ->not->toContain('Color::Sky');
});

test('sidebar account footer shows the stored avatar photo when a url is present', function (): void {
    Filament::setCurrentPanel(Filament::getPanel('ssb'));

    $html = view('filament.ssb.sidebar-account-footer', [
        'user' => new User([
            'name' => 'Dewi Atmaja',
            'email' => 'dewi.admin@example.com',
        ]),
        'roleName' => 'Administrator',
        'mascotUrl' => asset('images/maskot/2.webp'),
        'avatarUrl' => 'https://cdn.example/avatars/dewi.webp',
        'initials' => 'DA',
    ])->render();

    expect($html)
        ->toContain('ssb-sidebar-user-card__avatar-image')
        ->toContain('https://cdn.example/avatars/dewi.webp')
        ->not->toContain('>DA</div>');
});

test('collapsed sidebar reserves its configured width on desktop', function (): void {
    $css = file_get_contents(base_path('resources/css/filament/ssb/theme.css'));

    expect($css)
        ->toContain('.fi-panel-ssb.fi-body-has-sidebar-collapsible-on-desktop')
        ->toContain('width: var(--collapsed-sidebar-width)')
        ->toContain('min-width: var(--collapsed-sidebar-width)')
        ->toContain('flex: 0 0 var(--collapsed-sidebar-width)')
        ->toContain('position: sticky')
        ->toContain('flex: 1 1 auto')
        ->toContain('overflow: visible')
        ->toContain('z-index: 30')
        ->toContain('.fi-dropdown-panel')
        ->toContain('z-index: 50');
});

test('desktop sidebar opens after a full page reload', function (): void {
    $toggle = file_get_contents(base_path('resources/views/filament/ssb/sidebar-collapse-toggle.blade.php'));

    expect($toggle)
        ->toContain("x-init=\"if (window.matchMedia('(min-width: 1024px)').matches) { \$store.sidebar.open() }\"")
        ->toContain('x-on:click="$store.sidebar.isOpen ? $store.sidebar.close() : $store.sidebar.open()"');
});
