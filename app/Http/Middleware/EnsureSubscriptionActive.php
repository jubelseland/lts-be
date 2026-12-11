<?php

namespace App\Http\Middleware;

use App\Models\User;
use App\Services\SubscriptionAccess;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Keeps an SSB whose subscription has lapsed on its billing and wallet screens.
 */
class EnsureSubscriptionActive
{
    /** Route names every signed-in user of a locked SSB may still use. */
    private const array OPEN_ROUTES = [
        'filament.ssb.auth.*',
        'filament.ssb.pages.paket',
        'app.subscription-proofs.download',
        'app.subscription-invoices.pdf',
        'notifications.*',
        'filament.push-tokens.*',
        'lts.impersonation.exit',
    ];

    /** Route names that stay open for the SSB admin only, so the wallet balance can still be withdrawn. */
    private const array OPEN_ADMIN_ROUTES = [
        'filament.ssb.resources.ssb-wallet-entries.*',
        'filament.ssb.resources.ssb-payout-accounts.*',
        'app.ssb-withdrawal-proofs.download',
    ];

    public function __construct(private readonly SubscriptionAccess $access) {}

    /** @param Closure(Request): Response $next */
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user('web');

        if (! $user instanceof User || $user->tenant === null || $this->isOpen($request, $user) || ! $this->access->isLocked($user->tenant)) {
            return $next($request);
        }

        return redirect()->route('filament.ssb.pages.paket');
    }

    private function isOpen(Request $request, User $user): bool
    {
        return $request->routeIs(...self::OPEN_ROUTES)
            || ($request->routeIs(...self::OPEN_ADMIN_ROUTES) && $user->hasRole('admin'));
    }
}
