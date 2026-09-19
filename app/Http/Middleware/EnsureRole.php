<?php

namespace App\Http\Middleware;

use App\Exceptions\ApiException;
use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureRole
{
    /**
     * @param  Closure(Request): Response  $next
     */
    public function handle(Request $request, Closure $next, string ...$roles): Response
    {
        $user = $request->user();

        if (! $user instanceof User || ! $user->hasAnyRole(...$roles)) {
            throw new ApiException(
                errorCode: 'FORBIDDEN_ROLE',
                message: 'Anda tidak memiliki akses untuk aksi ini',
                status: 403,
            );
        }

        return $next($request);
    }
}
