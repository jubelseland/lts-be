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
    use HasFactory;
    use HasTranslatedAttributes;
    use HasUuids;

    protected $fillable = ['tenant_id', 'student_id', 'bill_type_id', 'title', 'title_id', 'original_amount', 'discount_amount', 'amount_due', 'issued_at', 'due_date', 'status', 'notes', 'notes_id'];

    protected $casts = ['original_amount' => 'decimal:2', 'discount_amount' => 'decimal:2', 'amount_due' => 'decimal:2', 'issued_at' => 'datetime', 'due_date' => 'date'];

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

        return 'INV-' . substr($normalizedId, 0, 8) . '-' . substr($normalizedId, -12);
    }

    /** @param string|array{id?: string|null, en?: string|null}|null $value */
    public function setTitleAttribute(string | array | null $value): void
    {
        $this->setTranslatedAttribute('title', $value);
    }

    public function getTitleAttribute(): ?string
    {
        return $this->translated('title');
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

    public function getNotesAttribute(): ?string
    {
        return $this->translated('notes');
    }

    public function getNotesIdAttribute(): ?string
    {
        return $this->translated('notes');
    }

    public function setNotesIdAttribute(?string $value): void
    {
        $this->setTranslatedAttribute('notes', $value);
    }

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class);
    }

    public function billType(): BelongsTo
    {
        return $this->belongsTo(BillType::class);
    }

    public function paymentAttempts(): HasMany
    {
        return $this->hasMany(FinancePaymentAttempt::class);
    }

    public function payments(): HasMany
    {
        return $this->hasMany(FinancePayment::class);
    }
}
