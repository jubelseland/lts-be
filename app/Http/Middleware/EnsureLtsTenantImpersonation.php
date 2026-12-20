<?php

namespace App\Http\Middleware;

use App\Services\LtsTenantActionAuditor;
use App\Services\LtsTenantImpersonationService;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpFoundation\Response;

class EnsureLtsTenantImpersonation
{
    public function __construct(private readonly LtsTenantImpersonationService $impersonation) {}

    public function handle(Request $request, Closure $next): Response
    {
        if (! $request->session()->has(LtsTenantImpersonationService::SESSION_KEY)) {
            return $next($request);
        }

        if ($this->impersonation->isCurrentSessionValid($request)) {
            $context = $request->session()->get(LtsTenantImpersonationService::SESSION_KEY);
            $request->attributes->set(LtsTenantActionAuditor::CONTEXT_ATTRIBUTE, $context);
            request()->attributes->set(LtsTenantActionAuditor::CONTEXT_ATTRIBUTE, $context);

            return $next($request);
        }

        $context = $request->session()->get(LtsTenantImpersonationService::SESSION_KEY);
        $guard = LtsTenantImpersonationService::contextGuard(is_array($context) ? $context : []);
        $operator = Auth::guard($guard)->user();

        Auth::guard('web')->logout();
        $request->session()->forget(LtsTenantImpersonationService::WEB_PASSWORD_HASH_SESSION_KEY);
        $request->session()->forget(LtsTenantImpersonationService::SESSION_KEY);

        if (! LtsTenantImpersonationService::mayImpersonate($operator)) {
            Auth::guard($guard)->logout();
        }

        $request->session()->regenerate();

        Log::notice('Operator impersonation session invalidated.', [
            'operator_id' => is_array($context) && is_string($context['operator_id'] ?? null) ? $context['operator_id'] : null,
            'tenant_id' => is_array($context) && is_string($context['tenant_id'] ?? null) ? $context['tenant_id'] : null,
            'target_user_id' => is_array($context) && is_string($context['target_user_id'] ?? null) ? $context['target_user_id'] : null,
        ]);

        return redirect()->to(Auth::guard($guard)->check() ? "/{$guard}" : '/app/login');
    }
}
