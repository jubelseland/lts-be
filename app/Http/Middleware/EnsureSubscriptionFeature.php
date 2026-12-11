<?php

namespace App\Http\Middleware;

use App\Enums\SubscriptionFeature;
use App\Exceptions\ApiException;
use App\Models\User;
use App\Services\SubscriptionAccess;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Refuses a route whose module the plan of the SSB does not hold, used as `feature:{module}`.
 */
class EnsureSubscriptionFeature
{
    public function __construct(private readonly SubscriptionAccess $access) {}

    /** @param Closure(Request): Response $next */
    public function handle(Request $request, Closure $next, string $feature): Response
    {
        $user = $request->user();

        if (! $user instanceof User || $user->tenant === null || $this->access->allows($user->tenant, SubscriptionFeature::from($feature))) {
            return $next($request);
        }

        if ($request->is('api/*')) {
            throw new ApiException(
                errorCode: 'FEATURE_NOT_IN_PLAN',
                message: 'Fitur ini tidak termasuk dalam paket SSB Anda.',
                status: 403,
            );
        }

        abort(403, 'Fitur ini tidak termasuk dalam paket SSB Anda.');
    }
}
