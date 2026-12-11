<?php

namespace App\Http\Middleware;

use App\Models\LtsUser;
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
        $operator = Auth::guard('lts')->user();

        Auth::guard('web')->logout();
        $request->session()->forget(LtsTenantImpersonationService::WEB_PASSWORD_HASH_SESSION_KEY);
        $request->session()->forget(LtsTenantImpersonationService::SESSION_KEY);

        if (! $operator instanceof LtsUser || ! $operator->is_active || ! $operator->hasRole('superadmin')) {
            Auth::guard('lts')->logout();
        }

        $request->session()->regenerate();

        Log::notice('LTS administrator impersonation session invalidated.', [
            'operator_id' => is_array($context) && is_string($context['operator_id'] ?? null) ? $context['operator_id'] : null,
            'tenant_id' => is_array($context) && is_string($context['tenant_id'] ?? null) ? $context['tenant_id'] : null,
            'target_user_id' => is_array($context) && is_string($context['target_user_id'] ?? null) ? $context['target_user_id'] : null,
        ]);

        return redirect()->to(Auth::guard('lts')->check() ? '/lts' : '/app/login');
    }
}
