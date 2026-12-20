<?php

namespace App\Http\Controllers;

use App\Models\LtsUser;
use App\Models\PlatformUser;
use App\Models\Tenant;
use App\Models\User;
use App\Services\LtsTenantImpersonationService;
use Filament\Notifications\Notification;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;

class LtsTenantImpersonationStartController extends Controller
{
    public function csrfToken(Request $request): JsonResponse
    {
        $this->operator($request);

        return response()->json(['token' => csrf_token()])
            ->header('Cache-Control', 'no-store, private');
    }

    public function searchTenants(Request $request): JsonResponse
    {
        $this->operator($request);

        $validated = $request->validate([
            'search' => ['nullable', 'string', 'max:100'],
        ]);
        $search = trim((string) ($validated['search'] ?? ''));

        $tenants = Tenant::query()
            ->select(['id', 'name', 'slug', 'status'])
            ->where('status', 'active')
            ->when($search !== '', fn (Builder $query): Builder => $query->where(function (Builder $query) use ($search): void {
                $query
                    ->whereRaw('LOWER(name) LIKE ?', ['%' . addcslashes(mb_strtolower($search), '%_\\\\') . '%'])
                    ->orWhere('slug', 'like', '%' . Str::slug($search) . '%');
            }))
            ->orderBy('name')
            ->limit(50)
            ->get();

        return response()->json(['tenants' => $tenants])
            ->header('Cache-Control', 'no-store, private');
    }

    public function __invoke(Request $request, Tenant $tenant, LtsTenantImpersonationService $impersonation): RedirectResponse
    {
        $operator = $this->operator($request);

        $target = $tenant->users()
            ->where('is_active', true)
            ->whereHas('roles', fn (Builder $query): Builder => $query
                ->where('roles.tenant_id', $tenant->getKey())
                ->where('roles.code', 'admin'))
            ->orderByDesc('last_login_at')
            ->orderBy('created_at')
            ->first();

        if (! $target instanceof User) {
            Notification::make()
                ->title('SSB belum memiliki Super Admin aktif')
                ->body('Aktifkan akun admin SSB terlebih dahulu sebelum membuka dashboardnya.')
                ->danger()
                ->send();

            return redirect()->to('/' . LtsTenantImpersonationService::guardOf($operator));
        }

        return $impersonation->start($request, $operator, $tenant, $target);
    }

    /** The route's `operator_guard` default names the panel the operator is coming from. */
    private function operator(Request $request): LtsUser | PlatformUser
    {
        $guard = $request->route('operator_guard') === 'platform' ? 'platform' : 'lts';
        $operator = Auth::guard($guard)->user();

        abort_unless(
            ($operator instanceof LtsUser || $operator instanceof PlatformUser)
                && LtsTenantImpersonationService::mayImpersonate($operator),
            403,
        );

        return $operator;
    }
}
