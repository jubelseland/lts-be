<?php

namespace App\Models;

use App\Models\Concerns\HasTranslatedAttributes;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class FinanceBill extends Model
{
    /** @use HasFactory<\Database\Factories\FinanceBillFactory> */
    use HasFactory;

    use HasTranslatedAttributes;
    use HasUuids;

    protected $fillable = ['tenant_id', 'student_id', 'bill_type_id', 'training_period_id', 'period_key', 'title', 'title_id', 'original_amount', 'discount_amount', 'amount_due', 'issued_at', 'due_date', 'status', 'notes', 'notes_id'];

    protected $casts = ['title' => 'array', 'notes' => 'array', 'original_amount' => 'decimal:2', 'discount_amount' => 'decimal:2', 'amount_due' => 'decimal:2', 'issued_at' => 'datetime', 'due_date' => 'date'];

    protected static function booted(): void
    {
        static::creating(function (FinanceBill $bill): void {
            if (filled($bill->invoice_number)) {
                return;
            }

            $bill->invoice_number = self::invoiceNumberFromId((string) $bill->getKey());
        });
    }

    public static function invoiceNumberFromId(string $id): string
    {
        $normalizedId = strtoupper(str_replace('-', '', $id));
        $invoiceNumber = 'INV-' . substr($normalizedId, 0, 8) . '-' . substr($normalizedId, -12);

        if (! static::query()->where('invoice_number', $invoiceNumber)->where('id', '!=', $id)->exists()) {
            return $invoiceNumber;
        }

        do {
            $candidate = $invoiceNumber . '-' . str_pad((string) random_int(0, 9999), 4, '0', STR_PAD_LEFT);
        } while (static::query()->where('invoice_number', $candidate)->exists());

        return $candidate;
    }

    /** @param string|array{id?: string|null, en?: string|null}|null $value */
    public function setTitleAttribute(string | array | null $value): void
    {
        $this->setTranslatedAttribute('title', $value);
    }

    public function getTitleIdAttribute(): ?string
    {
        return $this->translated('title');
    }

    public function setTitleIdAttribute(?string $value): void
    {
        $this->setTranslatedAttribute('title', $value);
    }

    /** @param string|array{id?: string|null, en?: string|null}|null $value */
    public function setNotesAttribute(string | array | null $value): void
    {
        $this->setTranslatedAttribute('notes', $value);
    }

    public function getNotesIdAttribute(): ?string
    {
        return $this->translated('notes');
    }

    public function setNotesIdAttribute(?string $value): void
    {
        $this->setTranslatedAttribute('notes', $value);
    }

    /** @return BelongsTo<Tenant, $this> */
    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    /** @return BelongsTo<Student, $this> */
    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class);
    }

    /** @return BelongsTo<BillType, $this> */
    public function billType(): BelongsTo
    {
        return $this->belongsTo(BillType::class);
    }

    /** @return BelongsTo<TrainingPeriod, $this> */
    public function trainingPeriod(): BelongsTo
    {
        return $this->belongsTo(TrainingPeriod::class);
    }

    /** @return HasMany<FinancePaymentAttempt, $this> */
    public function paymentAttempts(): HasMany
    {
        return $this->hasMany(FinancePaymentAttempt::class);
    }

    /** @return HasMany<FinancePayment, $this> */
    public function payments(): HasMany
    {
        return $this->hasMany(FinancePayment::class);
    }
}
