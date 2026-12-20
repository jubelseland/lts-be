<?php

namespace App\Services;

use App\Models\LtsUser;
use App\Models\PlatformUser;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;

/**
 * Lets an LTS superadmin or a platform user work inside an SSB dashboard as one of its Super Admins.
 */
class LtsTenantImpersonationService
{
    public const SESSION_KEY = 'lts_tenant_impersonation';

    public const WEB_PASSWORD_HASH_SESSION_KEY = 'password_hash_web';

    public function __construct(private readonly LtsTenantActionAuditor $auditor) {}

    public static function mayImpersonate(mixed $operator): bool
    {
        return match (true) {
            $operator instanceof LtsUser => $operator->is_active && $operator->hasRole('superadmin'),
            $operator instanceof PlatformUser => $operator->is_active,
            default => false,
        };
    }

    public static function guardOf(LtsUser | PlatformUser $operator): string
    {
        return $operator instanceof PlatformUser ? 'platform' : 'lts';
    }

    /** @param array<string, mixed> $context */
    public static function contextGuard(array $context): string
    {
        return ($context['operator_guard'] ?? null) === 'platform' ? 'platform' : 'lts';
    }

    /** The operator behind an impersonation context, as signed in on that context's own guard. */
    public static function operator(mixed $context): LtsUser | PlatformUser | null
    {
        if (! is_array($context)) {
            return null;
        }

        $operator = Auth::guard(self::contextGuard($context))->user();

        return $operator instanceof LtsUser || $operator instanceof PlatformUser ? $operator : null;
    }

    public function start(Request $request, LtsUser | PlatformUser $operator, Tenant $tenant, User $target): RedirectResponse
    {
        abort_unless(self::mayImpersonate($operator), 403);
        abort_unless(
            $target->is_active
                && (string) $target->tenant_id === (string) $tenant->getKey()
                && $target->hasRole('admin'),
            403,
        );

        $webGuard = Auth::guard('web');
        $webGuard->logout();
        $webGuard->login($target);

        $session = $request->hasSession() ? $request->session() : app('session.store');
        $session->forget(self::WEB_PASSWORD_HASH_SESSION_KEY);
        $session->put(self::SESSION_KEY, [
            'operator_id' => (string) $operator->getKey(),
            'operator_guard' => self::guardOf($operator),
            'tenant_id' => (string) $tenant->getKey(),
            'target_user_id' => (string) $target->getKey(),
            'tenant_name' => $tenant->name,
            'started_at' => now()->toIso8601String(),
        ]);

        $this->auditor->recordSessionTransition($request, $operator, $tenant, $target, 'tenant.session.started');

        Log::notice('Operator started SSB administrator impersonation.', [
            'operator_id' => (string) $operator->getKey(),
            'operator_guard' => self::guardOf($operator),
            'tenant_id' => (string) $tenant->getKey(),
            'target_user_id' => (string) $target->getKey(),
        ]);

        return redirect()->route('filament.ssb.pages.dashboard');
    }

    public function end(Request $request): RedirectResponse
    {
        $context = $request->session()->get(self::SESSION_KEY);
        $operator = self::operator($context);
        $target = Auth::guard('web')->user();

        abort_unless(
            is_array($context)
                && $operator !== null
                && $target instanceof User
                && (string) ($context['operator_id'] ?? '') === (string) $operator->getKey()
                && (string) ($context['target_user_id'] ?? '') === (string) $target->getKey(),
            403,
        );

        $tenant = Tenant::query()->find($context['tenant_id'] ?? null);

        if ($tenant instanceof Tenant) {
            $this->auditor->recordSessionTransition($request, $operator, $tenant, $target, 'tenant.session.ended');
        }

        Auth::guard('web')->logout();
        $request->session()->forget(self::WEB_PASSWORD_HASH_SESSION_KEY);
        $request->session()->forget(self::SESSION_KEY);

        Log::notice('Operator ended SSB administrator impersonation.', [
            'operator_id' => (string) $operator->getKey(),
            'operator_guard' => self::guardOf($operator),
            'tenant_id' => (string) ($context['tenant_id'] ?? ''),
            'target_user_id' => (string) $target->getKey(),
        ]);

        return redirect()->to('/' . self::guardOf($operator));
    }

    public function isCurrentSessionValid(Request $request): bool
    {
        $context = $request->session()->get(self::SESSION_KEY);
        $operator = self::operator($context);
        $target = Auth::guard('web')->user();

        if (! is_array($context)
            || ! is_string($context['operator_id'] ?? null)
            || ! is_string($context['tenant_id'] ?? null)
            || ! is_string($context['target_user_id'] ?? null)
            || $operator === null
            || ! $target instanceof User
            || (string) $operator->getKey() !== $context['operator_id']
            || (string) $target->getKey() !== $context['target_user_id']) {
            return false;
        }

        $operatorIsAuthorized = self::mayImpersonate($operator->newQuery()->find($context['operator_id']));

        $targetIsAuthorized = User::query()
            ->whereKey($context['target_user_id'])
            ->where('tenant_id', $context['tenant_id'])
            ->where('is_active', true)
            ->whereHas('roles', fn (Builder $query): Builder => $query
                ->where('roles.tenant_id', $context['tenant_id'])
                ->where('roles.code', 'admin'))
            ->exists();

        return $operatorIsAuthorized && $targetIsAuthorized;
    }
}
