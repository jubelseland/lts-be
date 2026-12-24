<?php

namespace App\Models;

use App\Models\Concerns\HasTranslatedAttributes;
use App\Support\TenantTimezone;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Facades\DB;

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

            $tenantId = filled($bill->tenant_id) ? (string) $bill->tenant_id : null;
            $timezone = $bill->relationLoaded('tenant') && $bill->tenant instanceof Tenant
                ? TenantTimezone::forTenant($bill->tenant)
                : TenantTimezone::forTenantId($tenantId);
            $createdAt = $bill->getAttribute('created_at');
            $issuedAt = $bill->issued_at ?? ($createdAt instanceof CarbonInterface || is_string($createdAt) ? $createdAt : null);

            $bill->invoice_number = self::generateInvoiceNumber(
                $tenantId,
                $issuedAt,
                $timezone,
            );
        });
    }

    public static function generateInvoiceNumber(
        ?string $tenantId = null,
        CarbonInterface | string | null $issuedAt = null,
        ?string $timezone = null,
    ): string {
        $resolvedTimezone = $timezone ?? TenantTimezone::forTenantId($tenantId);
        $appTimezone = config('app.timezone', 'UTC');
        $parseTimezone = is_string($appTimezone) && $appTimezone !== '' ? $appTimezone : 'UTC';
        $date = match (true) {
            $issuedAt instanceof CarbonInterface => CarbonImmutable::instance($issuedAt)->setTimezone($resolvedTimezone),
            is_string($issuedAt) && trim($issuedAt) !== '' => CarbonImmutable::parse($issuedAt, $parseTimezone)->setTimezone($resolvedTimezone),
            default => CarbonImmutable::now($resolvedTimezone),
        };

        $year = $date->format('Y');
        $month = $date->format('m');
        $prefix = "INV/{$year}/{$month}/";
        $connection = DB::connection();

        if ($connection->getDriverName() === 'pgsql' && $connection->transactionLevel() > 0) {
            $connection->statement(
                'SELECT pg_advisory_xact_lock(hashtext(?), ?)',
                ['finance_bill_invoice:' . ($tenantId ?? 'global'), (int) ($year . $month)],
            );
        }

        $query = static::query()->where('invoice_number', 'like', $prefix . '%');

        if ($tenantId !== null) {
            $query->where('tenant_id', $tenantId);
        }

        $existingNumbers = $query->pluck('invoice_number');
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

            $existsQuery = static::query()->where('invoice_number', $candidate);

            if ($tenantId !== null) {
                $existsQuery->where('tenant_id', $tenantId);
            }
        } while ($existsQuery->exists());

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

    /** @return HasOne<FinanceBillReceipt, $this> */
    public function receipt(): HasOne
    {
        return $this->hasOne(FinanceBillReceipt::class);
    }
}
