<?php

namespace App\Services;

use App\Models\LtsTenantActionAudit;
use App\Models\LtsUser;
use App\Models\PlatformUser;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;

class LtsTenantActionAuditor
{
    public const CONTEXT_ATTRIBUTE = 'lts_tenant_impersonation_context';

    private const LIVEWIRE_METHODS_ATTRIBUTE = 'lts_tenant_livewire_action_methods';

    public function recordSessionTransition(
        Request $request,
        LtsUser | PlatformUser $operator,
        Tenant $tenant,
        User $effectiveUser,
        string $event,
    ): void {
        $this->write($request, [
            'operator_id' => (string) $operator->getKey(),
            'operator_guard' => LtsTenantImpersonationService::guardOf($operator),
            'tenant_id' => (string) $tenant->getKey(),
            'target_user_id' => (string) $effectiveUser->getKey(),
        ], $event, [
            'status_code' => 302,
            'properties' => [],
        ]);
    }

    public function recordModelMutation(string $event, Model $model): void
    {
        if ($model instanceof LtsTenantActionAudit) {
            return;
        }

        $request = app()->bound('request') ? request() : null;
        $context = $request instanceof Request
            ? $request->attributes->get(self::CONTEXT_ATTRIBUTE)
            : null;

        if (! is_array($context)) {
            return;
        }

        $changedFields = array_values(array_diff(
            array_keys($model->getChanges()),
            ['created_at', 'updated_at', 'password', 'remember_token'],
        ));

        $this->write($request, $context, "model.{$event}", [
            'subject_type' => $model->getMorphClass(),
            'subject_id' => filled($model->getKey()) ? (string) $model->getKey() : null,
            'properties' => ['changed_fields' => $changedFields],
        ]);
    }

    public function recordRequestAction(Request $request, int $statusCode): void
    {
        $routeName = $request->route()?->getName();
        $isWriteAction = in_array($request->method(), ['POST', 'PUT', 'PATCH', 'DELETE'], true);
        $isReadAction = $request->isMethod('GET')
            && is_string($routeName)
            && (str_contains($routeName, 'export')
                || str_contains($routeName, 'download')
                || str_contains($routeName, 'receipt')
                || str_contains($routeName, 'template'));

        if (! $isWriteAction && ! $isReadAction) {
            return;
        }

        $context = $request->attributes->get(self::CONTEXT_ATTRIBUTE);

        if (! is_array($context) || $statusCode >= 400) {
            return;
        }

        $event = $isReadAction ? 'http.read_action' : 'http.action';

        $this->write($request, $context, $event, [
            'status_code' => $statusCode,
            'properties' => [],
        ]);
    }

    /** @param array<int, mixed> $components */
    public function captureLivewireActionMethods(array $components): void
    {
        $methods = collect($components)
            ->filter(fn (mixed $component): bool => is_array($component))
            ->flatMap(fn (array $component): array => collect($component['calls'] ?? [])
                ->filter(fn (mixed $call): bool => is_array($call))
                ->pluck('method')
                ->filter(fn (mixed $method): bool => is_string($method))
                ->map(fn (string $method): string => mb_substr($method, 0, 120))
                ->take(20)
                ->all())
            ->values()
            ->all();

        if ($methods !== []) {
            request()->attributes->set(self::LIVEWIRE_METHODS_ATTRIBUTE, $methods);
        }
    }

    public function recordLivewireAction(Request $request): void
    {
        $methods = $request->attributes->get(self::LIVEWIRE_METHODS_ATTRIBUTE);
        $request->attributes->remove(self::LIVEWIRE_METHODS_ATTRIBUTE);
        $context = $request->attributes->get(self::CONTEXT_ATTRIBUTE);

        if (! is_array($methods) || $methods === [] || ! is_array($context)) {
            return;
        }

        $this->write($request, $context, 'livewire.action', [
            'status_code' => 200,
            'properties' => ['methods' => $methods],
        ]);
    }

    /**
     * @param  array<string, mixed>  $context
     * @param  array<string, mixed>  $attributes
     */
    private function write(Request $request, array $context, string $event, array $attributes): void
    {
        $isPlatform = LtsTenantImpersonationService::contextGuard($context) === 'platform';

        LtsTenantActionAudit::query()->create([
            'actor_lts_user_id' => $isPlatform ? null : Arr::get($context, 'operator_id'),
            'actor_platform_user_id' => $isPlatform ? Arr::get($context, 'operator_id') : null,
            'tenant_id' => Arr::get($context, 'tenant_id'),
            'effective_user_id' => Arr::get($context, 'target_user_id'),
            'event' => $event,
            'http_method' => $request->method(),
            'route_name' => $request->route()?->getName(),
            'path' => $request->path(),
            ...$attributes,
        ]);
    }
}
