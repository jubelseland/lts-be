<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * @property int $amount
 * @property CarbonInterface $issued_at
 * @property CarbonInterface|null $due_at
 * @property CarbonInterface|null $cancelled_at
 */
class CompetitionInvoice extends Model
{
    use HasFactory;
    use HasUuids;

    protected $fillable = [
        'competition_entry_id', 'invoice_number', 'amount', 'issued_at', 'due_at', 'cancelled_at',
        'cancelled_by_lts_user_id', 'cancellation_reason', 'notes', 'created_by_lts_user_id',
    ];

    protected function casts(): array
    {
        return [
            'amount' => 'integer',
            'issued_at' => 'immutable_datetime',
            'due_at' => 'immutable_datetime',
            'cancelled_at' => 'immutable_datetime',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (CompetitionInvoice $invoice): void {
            if (blank($invoice->invoice_number)) {
                $createdAt = $invoice->getAttribute('created_at');
                $issuedAt = $invoice->issued_at ?? ($createdAt instanceof CarbonInterface || is_string($createdAt) ? $createdAt : null);
                $invoice->invoice_number = self::generateInvoiceNumber($issuedAt);
            }
        });

        static::deleting(function (): never {
            throw ValidationException::withMessages(['invoice' => 'Tagihan merupakan riwayat keuangan dan tidak dapat dihapus.']);
        });

        static::saving(function (CompetitionInvoice $invoice): void {
            if ($invoice->exists && $invoice->isDirty(['amount', 'invoice_number', 'competition_entry_id'])) {
                throw ValidationException::withMessages(['invoice' => 'Nomor, peserta, dan nilai tagihan yang telah diterbitkan tidak dapat diubah.']);
            }

            if ($invoice->exists && $invoice->getRawOriginal('cancelled_at') !== null
                && $invoice->isDirty(['cancelled_at', 'cancelled_by_lts_user_id', 'cancellation_reason'])) {
                throw ValidationException::withMessages(['invoice' => 'Riwayat pembatalan tagihan tidak dapat diubah.']);
            }
        });
    }

    public static function generateInvoiceNumber(CarbonInterface | string | null $issuedAt = null): string
    {
        $configuredTimezone = config('app.timezone', 'UTC');
        $timezone = is_string($configuredTimezone) && $configuredTimezone !== '' ? $configuredTimezone : 'UTC';
        $date = match (true) {
            $issuedAt instanceof CarbonInterface => CarbonImmutable::instance($issuedAt)->setTimezone($timezone),
            is_string($issuedAt) && trim($issuedAt) !== '' => CarbonImmutable::parse($issuedAt, $timezone)->setTimezone($timezone),
            default => CarbonImmutable::now($timezone),
        };

        $year = $date->format('Y');
        $month = $date->format('m');
        $prefix = "INV/{$year}/{$month}/";
        $connection = DB::connection();

        if ($connection->getDriverName() === 'pgsql' && $connection->transactionLevel() > 0) {
            $connection->statement(
                'SELECT pg_advisory_xact_lock(hashtext(?), ?)',
                ['competition_invoice_number', (int) ($year . $month)],
            );
        }

        $existingNumbers = static::query()
            ->where('invoice_number', 'like', $prefix . '%')
            ->pluck('invoice_number');

        $maxSequence = 0;
        $prefixLength = strlen($prefix);

        foreach ($existingNumbers as $existingNumber) {
            if (! is_string($existingNumber) || ! str_starts_with($existingNumber, $prefix)) {
                continue;
            }

            $suffix = substr($existingNumber, $prefixLength);

            if (preg_match('/^\d+$/', $suffix) === 1) {
                $maxSequence = max($maxSequence, (int) $suffix);
            }
        }

        $nextSequence = $maxSequence + 1;

        do {
            $candidate = $prefix . str_pad((string) $nextSequence, 3, '0', STR_PAD_LEFT);
            $nextSequence++;
        } while (static::query()->where('invoice_number', $candidate)->exists());

        return $candidate;
    }

    /** @return BelongsTo<CompetitionEntry, $this> */
    public function entry(): BelongsTo
    {
        return $this->belongsTo(CompetitionEntry::class, 'competition_entry_id');
    }

    /** @return BelongsTo<LtsUser, $this> */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(LtsUser::class, 'created_by_lts_user_id');
    }

    /** @return BelongsTo<LtsUser, $this> */
    public function canceller(): BelongsTo
    {
        return $this->belongsTo(LtsUser::class, 'cancelled_by_lts_user_id');
    }

    /** @return HasMany<CompetitionPayment, $this> */
    public function payments(): HasMany
    {
        return $this->hasMany(CompetitionPayment::class, 'competition_invoice_id');
    }
}
