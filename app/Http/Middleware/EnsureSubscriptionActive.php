<?php

namespace App\Http\Middleware;

use App\Exceptions\ApiException;
use App\Models\User;
use App\Services\SubscriptionAccess;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

/**
 * Keeps an SSB whose subscription has lapsed on its billing and wallet screens, and its students on
 * their profile, notifications and bills.
 */
class EnsureSubscriptionActive
{
    /** Route names every signed-in user of a locked SSB may still use. */
    private const array OPEN_ROUTES = [
        'filament.ssb.auth.*',
        'filament.ssb.pages.paket',
        'app.subscription-proofs.download',
        'app.subscription-invoices.show',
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

    /** API paths every signed-in user of a locked SSB may still call. */
    private const array OPEN_API_PATHS = [
        'api/v1/auth/*',
        'api/v1/pwa/me',
        'api/v1/pwa/ssb-profile',
        'api/v1/pwa/admin-contacts',
        'api/v1/pwa/push-tokens',
        'api/v1/pwa/push-tokens/*',
    ];

    /** API paths that stay open for students only, so they can still see and pay their bills. */
    private const array OPEN_STUDENT_API_PATHS = [
        'api/v1/pwa/notifications',
        'api/v1/pwa/notifications/*',
        'api/v1/pwa/student/me',
        'api/v1/pwa/student/me/*',
        'api/v1/pwa/student/guardians',
        'api/v1/pwa/student/guardians/*',
        'api/v1/pwa/student/ssb-profile',
        'api/v1/pwa/student/bills',
        'api/v1/pwa/student/bills/*',
        'api/v1/pwa/student/payment-history',
        'api/v1/pwa/student/payment-methods',
    ];

    public function __construct(private readonly SubscriptionAccess $access) {}

    /** @param Closure(Request): Response $next */
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if (! $user instanceof User || $user->tenant === null || $this->isOpen($request, $user) || ! $this->access->isLocked($user->tenant)) {
            return $next($request);
        }

        if ($request->is('api/*')) {
            throw new ApiException(
                errorCode: 'SUBSCRIPTION_LOCKED',
                message: 'Layanan SSB sedang dinonaktifkan. Hubungi admin SSB Anda.',
                status: 403,
            );
        }

        return redirect()->route('filament.ssb.pages.paket');
    }

    private function isOpen(Request $request, User $user): bool
    {
        if ($request->is('api/*')) {
            return $request->is(...self::OPEN_API_PATHS)
                || ($request->is(...self::OPEN_STUDENT_API_PATHS) && $user->hasRole('siswa'));
        }

        return self::allowsRoute((string) $request->route()?->getName(), $user);
    }

    /** Whether a web screen stays reachable for this user while the SSB is locked. */
    public static function allowsRoute(string $routeName, User $user): bool
    {
        return Str::is(self::OPEN_ROUTES, $routeName)
            || (Str::is(self::OPEN_ADMIN_ROUTES, $routeName) && $user->hasRole('admin'));
    }
}
