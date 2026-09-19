<?php

namespace App\Http\Controllers\Api\V1\Concerns;

use App\Models\UserPushToken;
use App\Queries\PwaHomeQuery;
use App\Support\TenantLogoStorage;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

trait SharedPwaEndpoints
{
    public function ssbProfile(Request $request): JsonResponse
    {
        $user = $this->user($request);
        $this->tenant($user);
        $tenant = $user->tenant()->firstOrFail();

        return $this->success([
            'name' => $tenant->name,
            'image' => TenantLogoStorage::url($tenant->logo_path),
        ]);
    }

    public function banners(Request $request): JsonResponse
    {
        $user = $this->user($request);

        $this->tenant($user);

        return $this->success(app(PwaHomeQuery::class)->bannersFor($user));
    }

    public function banner(Request $request, string $banner): JsonResponse
    {
        $user = $this->user($request);
        $this->tenant($user);
        $data = app(PwaHomeQuery::class)->bannerFor($user, $banner);

        if ($data === null) {
            throw $this->notFound('Banner tidak ditemukan');
        }

        return $this->success($data, 'Detail banner berhasil diambil');
    }

    public function markPushToken(Request $request): JsonResponse
    {
        $user = $this->pwaUser($request);
        $data = $request->validate(['token' => ['required', 'string', 'max:500'], 'platform' => ['required', 'string', 'max:20']]);
        $token = UserPushToken::query()->updateOrCreate(['tenant_id' => $user->tenant_id, 'user_id' => $user->id, 'token' => $data['token']], ['platform' => $data['platform'], 'is_active' => true, 'last_used_at' => now()]);

        return $this->success($token->toArray());
    }

    public function removePushToken(Request $request, string $token): JsonResponse
    {
        $user = $this->pwaUser($request);
        $record = UserPushToken::query()->where('tenant_id', $user->tenant_id)->where('user_id', $user->id)->whereKey($token)->first();
        if ($record === null) {
            throw $this->notFound('Push token tidak ditemukan');
        }
        $record->update(['is_active' => false]);

        return $this->success(null, 'Push token dinonaktifkan');
    }
}
