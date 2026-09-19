<?php

namespace App\Http\Middleware;

use App\Exceptions\ApiException;
use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsurePermission
{
    /**
     * @param  Closure(Request): Response  $next
     */
    public function handle(Request $request, Closure $next, string ...$permissions): Response
    {
        $user = $request->user();

        if (! $user instanceof User) {
            throw new ApiException(
                errorCode: 'FORBIDDEN_PERMISSION',
                message: 'Anda tidak memiliki izin untuk aksi ini',
                status: 403,
            );
        }

        foreach ($permissions as $permission) {
            if (! $user->hasPermission($permission)) {
                throw new ApiException(
                    errorCode: 'FORBIDDEN_PERMISSION',
                    message: 'Anda tidak memiliki izin untuk aksi ini',
                    status: 403,
                );
            }
        }

        return $next($request);
    }
}
