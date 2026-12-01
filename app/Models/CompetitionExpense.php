<?php

namespace App\Models;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Validation\ValidationException;

/** @property CarbonInterface $occurred_on */
class CompetitionExpense extends Model
{
    use HasFactory;
    use HasUuids;

    protected $fillable = [
        'competition_id', 'description', 'amount', 'occurred_on', 'payee', 'reference', 'notes',
        'recorded_by_lts_user_id', 'voided_at', 'voided_by_lts_user_id', 'void_reason',
    ];

    protected function casts(): array
    {
        return ['amount' => 'integer', 'occurred_on' => 'immutable_date', 'voided_at' => 'immutable_datetime'];
    }

    protected static function booted(): void
    {
        static::deleting(function (): never {
            throw ValidationException::withMessages(['expense' => 'Pengeluaran merupakan riwayat keuangan dan tidak dapat dihapus.']);
        });

        static::updating(function (CompetitionExpense $expense): void {
            if ($expense->isDirty(['competition_id', 'description', 'amount', 'occurred_on', 'payee', 'reference', 'notes', 'recorded_by_lts_user_id'])) {
                throw ValidationException::withMessages(['expense' => 'Pengeluaran tidak dapat diedit. Koreksi harus dilakukan dengan membatalkan dan mencatat ulang.']);
            }

            if ($expense->getRawOriginal('voided_at') !== null && $expense->isDirty(['voided_at', 'voided_by_lts_user_id', 'void_reason'])) {
                throw ValidationException::withMessages(['expense' => 'Pengeluaran yang telah dibatalkan tidak dapat diubah kembali.']);
            }
        });
    }

    /** @return BelongsTo<Competition, $this> */
    public function competition(): BelongsTo
    {
        return $this->belongsTo(Competition::class);
    }

    /** @return BelongsTo<LtsUser, $this> */
    public function recorder(): BelongsTo
    {
        return $this->belongsTo(LtsUser::class, 'recorded_by_lts_user_id');
    }

    /** @return BelongsTo<LtsUser, $this> */
    public function voider(): BelongsTo
    {
        return $this->belongsTo(LtsUser::class, 'voided_by_lts_user_id');
    }
}
