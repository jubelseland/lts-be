<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Relations\Pivot;

class ScholarshipBillType extends Pivot
{
    use HasUuids;

    public $timestamps = false;

    protected $table = 'scholarship_bill_types';

    protected $fillable = ['tenant_id', 'scholarship_id', 'bill_type_id', 'created_at'];

    protected $casts = ['created_at' => 'datetime'];

    public function getUpdatedAtColumn(): ?string
    {
        return null;
    }
}
