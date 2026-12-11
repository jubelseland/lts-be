<?php

namespace App\Support;

use App\Http\Middleware\EnsureSubscriptionActive;
use App\Models\User;
use App\Services\SubscriptionAccess;
use Filament\Facades\Filament;
use Filament\Navigation\NavigationGroup;
use Filament\Navigation\NavigationItem;
use Filament\Navigation\NavigationManager;
use Filament\Pages\Page;
use Filament\Resources\Resource;

/**
 * Shows the menu of a locked SSB with a padlock on every screen it may not open. Which screens stay
 * open is decided by the middleware, so the menu and the access rule cannot drift apart.
 */
final class SubscriptionNavigationManager extends NavigationManager
{
    public const string LOCKED_CLASS = 'ssb-nav-locked';

    /** @return array<NavigationGroup> */
    public function get(): array
    {
        $groups = parent::get();
        $user = Filament::auth()->user();

        if (
            $this->panel->getId() !== 'ssb'
            || ! $user instanceof User
            || $user->tenant === null
            || ! app(SubscriptionAccess::class)->isLocked($user->tenant)
        ) {
            return $groups;
        }

        foreach ($groups as $group) {
            foreach ($group->getItems() as $item) {
                $this->lock($item, $user);
            }
        }

        return $groups;
    }

    private function lock(NavigationItem $item, User $user): void
    {
        foreach ($item->getChildItems() as $childItem) {
            $this->lock($childItem, $user);
        }

        $routeName = $this->routeName($item);

        if ($routeName === null || EnsureSubscriptionActive::allowsRoute($routeName, $user)) {
            return;
        }

        $item->url(null)->extraAttributes([
            'class' => self::LOCKED_CLASS,
            'title' => 'Terkunci sampai langganan aktif',
        ], merge: true);
    }

    /** The screen behind a menu item, null for a plain link such as the public website. */
    private function routeName(NavigationItem $item): ?string
    {
        $screen = $item->getKey();

        return match (true) {
            is_subclass_of($screen, Resource::class) => $screen::getRouteBaseName() . '.index',
            is_subclass_of($screen, Page::class) => $screen::getRouteName(),
            default => null,
        };
    }
}
