<?php

namespace App\Models\Concerns;

use App\Enums\DisplayWindowStatus;
use Illuminate\Database\Eloquent\Builder;

/**
 * Adds scopes and a status resolver for records shown within an optional starts_at/ends_at window.
 */
trait HasDisplayWindow
{
    /**
     * @param  Builder<static>  $query
     * @return Builder<static>
     */
    public function scopeWithDisplayWindowStatus(Builder $query, DisplayWindowStatus $status): Builder
    {
        return match ($status) {
            DisplayWindowStatus::Inactive => $query->where('is_active', false),
            DisplayWindowStatus::Upcoming => $query->where('is_active', true)->where('starts_at', '>', now()),
            DisplayWindowStatus::Expired => $query->where('is_active', true)->where('ends_at', '<', now()),
            DisplayWindowStatus::Live => $query->where('is_active', true)
                ->where(fn (Builder $window): Builder => $window->whereNull('starts_at')->orWhere('starts_at', '<=', now()))
                ->where(fn (Builder $window): Builder => $window->whereNull('ends_at')->orWhere('ends_at', '>=', now())),
        };
    }

    /**
     * @param  Builder<static>  $query
     * @return Builder<static>
     */
    public function scopeEndingWithinDays(Builder $query, int $days): Builder
    {
        return $query->withDisplayWindowStatus(DisplayWindowStatus::Live)
            ->whereNotNull('ends_at')
            ->where('ends_at', '<=', now()->addDays($days));
    }

    public function displayWindowStatus(): DisplayWindowStatus
    {
        if (! $this->is_active) {
            return DisplayWindowStatus::Inactive;
        }

        if ($this->starts_at?->isFuture()) {
            return DisplayWindowStatus::Upcoming;
        }

        if ($this->ends_at?->isPast()) {
            return DisplayWindowStatus::Expired;
        }

        return DisplayWindowStatus::Live;
    }
}
