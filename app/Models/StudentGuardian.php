<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class StudentGuardian extends Model
{
    use HasFactory;
    use HasUuids;

    protected $fillable = ['tenant_id', 'student_id', 'name', 'relation', 'occupation', 'phone', 'email', 'address', 'is_primary_contact', 'is_emergency_contact', 'notes'];

    protected $casts = ['is_primary_contact' => 'boolean', 'is_emergency_contact' => 'boolean'];

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class);
    }
}
