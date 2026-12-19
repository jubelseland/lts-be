<?php

namespace App\Models;

use App\Models\Concerns\HasDisplayWindow;
use App\Models\Scopes\OperationalTenantScope;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * An SSB curated by LTS or Platform operators to be shown on the public landing page.
 *
 * @property string $tenant_id
 * @property bool $is_active
 * @property CarbonInterface|null $starts_at
 * @property CarbonInterface|null $ends_at
 * @property int $sort_order
 */
class FeaturedSsb extends Model
{
    use HasDisplayWindow;

    /** @use HasFactory<\Database\Factories\FeaturedSsbFactory> */
    use HasFactory;

    use HasUuids;

    /** How many curated SSBs the landing page lists before a visitor searches or filters. */
    public const LANDING_LIMIT = 9;

    protected $fillable = ['tenant_id', 'is_active', 'starts_at', 'ends_at', 'sort_order'];

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
            'starts_at' => 'immutable_datetime',
            'ends_at' => 'immutable_datetime',
            'sort_order' => 'integer',
        ];
    }

    /** @return BelongsTo<Tenant, $this> */
    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class)->withoutGlobalScope(OperationalTenantScope::class);
    }

    /**
     * @param  Builder<static>  $query
     * @return Builder<static>
     */
    public function scopeVisible(Builder $query): Builder
    {
        return $query->where('is_active', true)
            ->where(fn (Builder $window): Builder => $window->whereNull('starts_at')->orWhere('starts_at', '<=', now()))
            ->where(fn (Builder $window): Builder => $window->whereNull('ends_at')->orWhere('ends_at', '>=', now()));
    }

    /**
     * Tenant ids to feature on the landing page, in display order.
     *
     * @return list<string>
     */
    public static function landingTenantIds(): array
    {
        return static::query()
            ->visible()
            ->whereHas('tenant', fn (Builder $tenant): Builder => $tenant->where('status', 'active'))
            ->orderBy('sort_order')
            ->orderBy('created_at')
            ->pluck('tenant_id')
            ->map(fn (mixed $id): string => (string) $id)
            ->all();
    }
}
