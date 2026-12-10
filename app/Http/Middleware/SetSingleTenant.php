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
        if ($user instanceof User) {
            $user->loadMissing([
                'tenant.settings',
                'student:id,user_id,name',
                'employee:id,user_id,full_name',
            ]);
            $user->load('roles');
        }

        $tenant = $user instanceof User ? $user->tenant : Tenant::query()->first();

        if (! $tenant instanceof Tenant) {
            if ($user === null && ($request->routeIs('filament.ssb.auth.*') || $request->is('livewire/*') || $request->is('livewire-*/*'))) {
                return $next($request);
            }

            abort(404);
        }

        Filament::setTenant($tenant, isQuiet: true);

        return $next($request);
    }
}
