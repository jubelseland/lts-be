<?php

namespace App\Queries;

use App\Models\HomeBanner;
use App\Models\User;
use App\Support\ImageStorage;
use App\Support\RichEditorStorage;
use Illuminate\Database\Eloquent\Builder;

final class PwaHomeQuery
{
    /**
     * @return array<int, array<string, mixed>>
     */
    public function bannersFor(User $user): array
    {
        return $this->bannerQuery($user)
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get()
            ->map(fn (HomeBanner $banner): array => $this->bannerData($banner))
            ->all();
    }

    /** @return array<string, mixed>|null */
    public function bannerFor(User $user, string $id): ?array
    {
        $banner = $this->bannerQuery($user)->whereKey($id)->first();

        return $banner === null ? null : $this->bannerData($banner);
    }

    /** @return Builder<HomeBanner> */
    private function bannerQuery(User $user): Builder
    {
        return HomeBanner::query()
            ->where('tenant_id', $user->tenant_id)
            ->where('is_active', true);
    }

    /** @return array<string, mixed> */
    private function bannerData(HomeBanner $banner): array
    {
        return [
            'id' => $banner->id,
            'tenant_id' => $banner->tenant_id,
            'image_path' => ImageStorage::publicUrl($banner->image_path),
            'description' => RichEditorStorage::contentForApi($banner->description),
            'sort_order' => $banner->sort_order,
            'is_active' => $banner->is_active,
            'created_at' => $banner->created_at?->toISOString(),
            'updated_at' => $banner->updated_at?->toISOString(),
        ];
    }
}
