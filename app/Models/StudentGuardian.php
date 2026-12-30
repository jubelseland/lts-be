<?php

namespace App\Models;

use App\Models\Concerns\SyncsPhoneRegistry;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class StudentGuardian extends Model
{
    use HasFactory;
    use HasUuids;
    use SyncsPhoneRegistry;

    /** Relations a student may record from the PWA; father and mother are one each. */
    public const RELATIONS = ['father', 'mother', 'guardian'];

    public const SINGLE_RELATIONS = ['father', 'mother'];

    protected $fillable = ['tenant_id', 'student_id', 'name', 'relation', 'occupation', 'phone', 'email', 'address', 'is_primary_contact', 'is_emergency_contact', 'notes'];

    protected $casts = ['is_primary_contact' => 'boolean', 'is_emergency_contact' => 'boolean'];

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    /** @return BelongsTo<CanonicalIdentity, $this> */
    public function canonicalIdentity(): BelongsTo
    {
        return $this->belongsTo(CanonicalIdentity::class);
    }

    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class);
    }
}
