<?php

namespace App\Models;

use App\Services\RecurringFinanceBillIssuer;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\DB;

class StudentSquadMembership extends Model
{
    use HasFactory;
    use HasUuids;

    public const STATUS_ACTIVE = 'active';

    public const STATUS_ENDED = 'ended';

    public const SOURCE_MANUAL = 'manual';

    public const SOURCE_PROMOTION = 'promotion';

    public const SOURCE_TRANSFER = 'transfer';

    protected $fillable = ['tenant_id', 'student_id', 'squad_id', 'starts_at', 'ends_at', 'status', 'source', 'notes'];

    protected $casts = ['starts_at' => 'date', 'ends_at' => 'date'];

    protected static function booted(): void
    {
        static::saved(function (StudentSquadMembership $membership): void {
            if ($membership->status !== self::STATUS_ACTIVE) {
                return;
            }

            $studentIsActive = Student::query()
                ->where('tenant_id', $membership->tenant_id)
                ->whereKey($membership->student_id)
                ->where('registration_status', 'accepted')
                ->where('player_status', 'active')
                ->exists();

            if (! $studentIsActive) {
                return;
            }

            DB::afterCommit(fn () => app(RecurringFinanceBillIssuer::class)->issueForTenant((string) $membership->tenant_id));
        });
    }

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class);
    }

    public function squad(): BelongsTo
    {
        return $this->belongsTo(Squad::class);
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('status', self::STATUS_ACTIVE);
    }
}
