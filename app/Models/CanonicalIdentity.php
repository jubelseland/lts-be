<?php

namespace App\Models;

use App\Enums\CanonicalIdentityKind;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class CanonicalIdentity extends Model
{
    /** @use HasFactory<\Database\Factories\CanonicalIdentityFactory> */
    use HasFactory;

    use HasUuids;

    protected $fillable = ['identity_kind'];

    protected function casts(): array
    {
        return ['identity_kind' => CanonicalIdentityKind::class];
    }

    /** @return HasMany<IdentityPhone, $this> */
    public function phones(): HasMany
    {
        return $this->hasMany(IdentityPhone::class);
    }
}
