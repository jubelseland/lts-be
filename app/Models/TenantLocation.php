<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TenantLocation extends Model
{
    use HasFactory;
    use HasUuids;

    protected $fillable = [
        'tenant_id',
        'name',
        'slot',
        'address',
        'province',
        'city',
        'district',
        'postal_code',
        'maps_place_id',
        'maps_formatted_address',
        'maps_embed_url',
        'maps_latitude',
        'maps_longitude',
    ];

    protected $casts = [
        'slot' => 'integer',
        'maps_latitude' => 'decimal:7',
        'maps_longitude' => 'decimal:7',
    ];

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }
}
