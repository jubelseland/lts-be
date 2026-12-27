<?php

namespace App\Models;

use App\Enums\OneTimeCodePurpose;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * A short-lived code emailed to prove control of an address. Only its hash is stored;
 * rows are kept after use so the per-address sending limits can be counted.
 */
class EmailOneTimeCode extends Model
{
    /** @use HasFactory<\Database\Factories\EmailOneTimeCodeFactory> */
    use HasFactory;

    use HasUuids;

    protected $fillable = ['purpose', 'email', 'code_hash', 'failed_attempts', 'expires_at', 'consumed_at'];

    protected $hidden = ['code_hash'];

    protected $casts = [
        'purpose' => OneTimeCodePurpose::class,
        'failed_attempts' => 'integer',
        'expires_at' => 'datetime',
        'consumed_at' => 'datetime',
    ];

    /**
     * @param  Builder<self>  $query
     * @return Builder<self>
     */
    public function scopeFor(Builder $query, OneTimeCodePurpose $purpose, string $email): Builder
    {
        return $query->where('purpose', $purpose->value)->where('email', $email);
    }

    /**
     * @param  Builder<self>  $query
     * @return Builder<self>
     */
    public function scopeUsable(Builder $query): Builder
    {
        return $query->whereNull('consumed_at')->where('expires_at', '>', now());
    }
}
