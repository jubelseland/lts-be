<?php

namespace App\Models;

use App\Services\NameCodeGenerator;
use Closure;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use LogicException;

class BillType extends Model
{
    use HasFactory;
    use HasUuids;

    protected $fillable = ['tenant_id', 'name', 'code', 'default_amount', 'billing_cycle', 'description', 'is_active'];

    protected $casts = ['default_amount' => 'decimal:2', 'is_active' => 'boolean'];

    protected static function booted(): void
    {
        static::creating(function (BillType $billType): void {
            if (! filled($billType->code)) {
                $billType->code = app(NameCodeGenerator::class)->generate(
                    static::class,
                    $billType->name,
                    $billType->tenant_id,
                    'code',
                    100,
                );
            }
        });

        static::deleting(function (BillType $billType): void {
            if ($billType->hasRelatedRecords()) {
                throw new LogicException($billType->deletionRestrictionMessage());
            }
        });
    }

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    public function billingRules(): HasMany
    {
        return $this->hasMany(BillingRule::class);
    }

    public function studentFeeOverrides(): HasMany
    {
        return $this->hasMany(StudentFeeOverride::class);
    }

    public function financeBills(): HasMany
    {
        return $this->hasMany(FinanceBill::class);
    }

    public function scholarships(): BelongsToMany
    {
        return $this->belongsToMany(Scholarship::class, 'scholarship_bill_types')->using(ScholarshipBillType::class)->withTimestamps('created_at', false);
    }

    public function hasRelatedRecords(): bool
    {
        return $this->relatedRecordCounts() !== [];
    }

    /** @return array<string, int> */
    public function relatedRecordCounts(): array
    {
        $counts = [
            'aturan tagihan' => $this->relatedCount('billing_rules_count', fn (): int => $this->billingRules()->count()),
            'penyesuaian tagihan siswa' => $this->relatedCount('student_fee_overrides_count', fn (): int => $this->studentFeeOverrides()->count()),
            'tagihan siswa' => $this->relatedCount('finance_bills_count', fn (): int => $this->financeBills()->count()),
            'program beasiswa' => $this->relatedCount('scholarships_count', fn (): int => $this->scholarships()->count()),
        ];

        return array_filter($counts, static fn (int $count): bool => $count > 0);
    }

    public function deletionRestrictionMessage(): string
    {
        $relatedRecords = collect($this->relatedRecordCounts())
            ->map(fn (int $count, string $label): string => "{$label} ({$count})")
            ->implode(', ');

        return "Jenis tagihan tidak dapat dihapus karena masih digunakan pada {$relatedRecords}.";
    }

    private function relatedCount(string $attribute, Closure $fallback): int
    {
        return array_key_exists($attribute, $this->getAttributes())
            ? (int) $this->getAttribute($attribute)
            : $fallback();
    }
}
