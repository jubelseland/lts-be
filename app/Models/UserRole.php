<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Relations\Pivot;

class UserRole extends Pivot
{
    use HasUuids;

    public $timestamps = false;

    protected $table = 'user_roles';

    protected $fillable = ['user_id', 'role_id', 'created_at'];

    protected $casts = ['created_at' => 'datetime'];

    public function getUpdatedAtColumn(): ?string
    {
        return null;
    }
}
