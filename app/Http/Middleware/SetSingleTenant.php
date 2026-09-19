<?php

namespace App\Http\Middleware;

use App\Models\Tenant;
use App\Models\User;
use Closure;
use Filament\Facades\Filament;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class SetSingleTenant
{
    /**
     * Handle an incoming request.
     *
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        $tenant = $user instanceof User
            ? $user->tenant
            : Tenant::query()->first();

        abort_unless($tenant instanceof Tenant, 404);

        Filament::setTenant($tenant, isQuiet: true);

        return $next($request);
    }
}
