<?php

namespace App\Models\Concerns;

use App\Enums\CmsPublicationStatus;
use Illuminate\Database\Eloquent\Builder;

trait HasCmsPublication
{
    /**
     * @param  Builder<static>  $query
     * @return Builder<static>
     */
    public function scopePublished(Builder $query): Builder
    {
        return $query->where('status', CmsPublicationStatus::Published->value)
            ->whereNotNull('published_at')
            ->where('published_at', '<=', now());
    }

    /**
     * @param  Builder<static>  $query
     * @return Builder<static>
     */
    public function scopeScheduled(Builder $query): Builder
    {
        return $query->where('status', CmsPublicationStatus::Published->value)
            ->where('published_at', '>', now());
    }
}
