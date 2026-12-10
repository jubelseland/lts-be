<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Relations\Pivot;

class LtsUserRole extends Pivot
{
    use HasUuids;

    public $timestamps = false;

    protected $table = 'lts_user_roles';

    protected $fillable = ['lts_user_id', 'lts_role_id', 'created_at'];

    public function getUpdatedAtColumn(): ?string
    {
        return null;
    }
}
