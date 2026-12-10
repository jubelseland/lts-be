<?php

namespace App\Http\Controllers;

use App\Models\LtsUser;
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
    public function csrfToken(): JsonResponse
    {
        $operator = Auth::guard('lts')->user();

        abort_unless($operator instanceof LtsUser && $operator->is_active && $operator->hasRole('superadmin'), 403);

        return response()->json(['token' => csrf_token()])
            ->header('Cache-Control', 'no-store, private');
    }

    public function searchTenants(Request $request): JsonResponse
    {
        $operator = Auth::guard('lts')->user();

        abort_unless($operator instanceof LtsUser && $operator->is_active && $operator->hasRole('superadmin'), 403);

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
        $operator = Auth::guard('lts')->user();

        abort_unless($operator instanceof LtsUser && $operator->is_active && $operator->hasRole('superadmin'), 403);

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

            return redirect()->to('/lts');
        }

        return $impersonation->start($request, $operator, $tenant, $target);
    }
}
