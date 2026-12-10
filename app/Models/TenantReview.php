<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class TenantReview extends Model
{
    /** @use HasFactory<\Database\Factories\TenantReviewFactory> */
    use HasFactory;

    use HasUuids;

    protected $fillable = [
        'tenant_id',
        'name',
        'rating',
        'comment',
        'ip_fingerprint',
    ];

    protected function casts(): array
    {
        return [
            'rating' => 'integer',
        ];
    }
}
