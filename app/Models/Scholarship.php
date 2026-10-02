<?php

namespace App\Models;

use Closure;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use LogicException;

class Scholarship extends Model
{
    use HasFactory;
    use HasUuids;

    protected $fillable = ['tenant_id', 'name', 'discount_type', 'discount_value', 'is_active', 'notes'];

    protected $casts = ['discount_value' => 'decimal:2', 'is_active' => 'boolean'];

    protected static function booted(): void
    {
        static::saving(function (Scholarship $scholarship): void {
            if ($scholarship->discount_type === 'full') {
                $scholarship->discount_value = null;
            }

            if ($scholarship->discount_type === 'percentage' && is_numeric($scholarship->discount_value)) {
                $scholarship->discount_value = min((float) $scholarship->discount_value, 100);
            }
        });

        static::deleting(function (Scholarship $scholarship): void {
            if ($scholarship->hasRelatedRecords()) {
                throw new LogicException($scholarship->deletionRestrictionMessage());
            }
        });
    }

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    public function billTypes(): BelongsToMany
    {
        return $this->belongsToMany(BillType::class, 'scholarship_bill_types')->using(ScholarshipBillType::class)->withTimestamps('created_at', false);
    }

    public function studentScholarships(): HasMany
    {
        return $this->hasMany(StudentScholarship::class);
    }

    public function hasRelatedRecords(): bool
    {
        return $this->relatedRecordCounts() !== [];
    }

    /** @return array<string, int> */
    public function relatedRecordCounts(): array
    {
        $counts = [
            'jenis tagihan' => $this->relatedCount('bill_types_count', fn (): int => $this->billTypes()->count()),
            'penerima beasiswa' => $this->relatedCount('student_scholarships_count', fn (): int => $this->studentScholarships()->count()),
        ];

        return array_filter($counts, static fn (int $count): bool => $count > 0);
    }

    public function deletionRestrictionMessage(): string
    {
        $relatedRecords = collect($this->relatedRecordCounts())
            ->map(fn (int $count, string $label): string => "{$label} ({$count})")
            ->implode(', ');

        return "Beasiswa tidak dapat dihapus karena masih digunakan pada {$relatedRecords}.";
    }

    private function relatedCount(string $attribute, Closure $fallback): int
    {
        return array_key_exists($attribute, $this->getAttributes())
            ? (int) $this->getAttribute($attribute)
            : $fallback();
    }
}
