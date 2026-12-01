<?php

namespace App\Support;

use App\Models\LtsUser;
use App\Models\PlatformUser;
use App\Models\User;
use App\Services\LtsTenantActionAuditor;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\Auth;

final class FilamentPanelChrome
{
    public function sidebarAccountFooter(): string
    {
        $panel = Filament::getCurrentPanel();
        $operator = Auth::guard('lts')->user();
        $impersonation = app()->bound('request')
            ? request()->attributes->get(LtsTenantActionAuditor::CONTEXT_ATTRIBUTE)
            : null;
        $isLtsTenantMode = $panel?->getId() === 'ssb'
            && is_array($impersonation)
            && $operator instanceof LtsUser;
        $user = $isLtsTenantMode
            ? $operator
            : ($panel === null ? null : Auth::guard($panel->getAuthGuard())->user());
        $displayName = match (true) {
            $user instanceof User => $user->getFilamentName(),
            $user instanceof LtsUser, $user instanceof PlatformUser => $user->name ?: $user->email,
            default => '',
        };
        $nameParts = preg_split('/\s+/u', trim($displayName), -1, PREG_SPLIT_NO_EMPTY) ?: [];
        $initials = collect($nameParts)
            ->map(fn (string $part): string => mb_strtoupper(mb_substr($part, 0, 1)))
            ->take(2)
            ->implode('');

        $identifier = match (true) {
            $user instanceof User => $user->username ?? $user->email,
            $user instanceof LtsUser, $user instanceof PlatformUser => $user->email,
            default => null,
        };
        $roleName = match (true) {
            $user instanceof User => $user->roles()->value('roles.name'),
            $isLtsTenantMode => 'Admin LTS',
            $user instanceof LtsUser => $user->roles()->value('lts_roles.name'),
            $user instanceof PlatformUser => 'Platform',
            default => null,
        };

        return view('filament.ssb.sidebar-account-footer', [
            'displayName' => $displayName,
            'identifier' => $identifier,
            'roleName' => $roleName,
            'mascotUrl' => SidebarMascot::randomUrl(),
            'avatarUrl' => null,
            'initials' => $initials,
            'isLtsTenantMode' => $isLtsTenantMode,
        ])->render();
    }
}
