<?php

namespace App\Models;

use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use LogicException;

class TrainingPeriod extends Model
{
    use HasFactory;
    use HasUuids;

    protected $fillable = ['tenant_id', 'name', 'start_date', 'end_date', 'is_active'];

    protected $casts = ['start_date' => 'date', 'end_date' => 'date', 'is_active' => 'boolean'];

    protected static function booted(): void
    {
        static::deleting(function (TrainingPeriod $period): void {
            if ($period->hasRelatedRecords()) {
                throw new LogicException($period->deletionRestrictionMessage());
            }
        });
    }

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    public function scheduleTemplates(): HasMany
    {
        return $this->hasMany(TrainingScheduleTemplate::class);
    }

    public function trainingSessions(): HasMany
    {
        return $this->hasMany(TrainingSession::class);
    }

    public function reports(): HasMany
    {
        return $this->hasMany(PlayerReport::class);
    }

    /** @return HasMany<FinanceBill, $this> */
    public function financeBills(): HasMany
    {
        return $this->hasMany(FinanceBill::class);
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true);
    }

    public function hasRelatedRecords(): bool
    {
        return $this->relatedRecordCounts() !== [];
    }

    /** @return array<string, int> */
    public function relatedRecordCounts(): array
    {
        $counts = [
            'template jadwal' => $this->relatedCount('schedule_templates_count', fn (): int => $this->scheduleTemplates()->count()),
            'sesi latihan' => $this->relatedCount('training_sessions_count', fn (): int => $this->trainingSessions()->count()),
            'laporan pemain' => $this->relatedCount('reports_count', fn (): int => $this->reports()->count()),
            'tagihan siswa' => $this->relatedCount('finance_bills_count', fn (): int => $this->financeBills()->count()),
        ];

        return array_filter($counts, static fn (int $count): bool => $count > 0);
    }

    private function relatedCount(string $attribute, Closure $fallback): int
    {
        return array_key_exists($attribute, $this->getAttributes())
            ? (int) $this->getAttribute($attribute)
            : $fallback();
    }

    public function deletionRestrictionMessage(): string
    {
        $relatedRecords = collect($this->relatedRecordCounts())
            ->map(fn (int $count, string $label): string => "{$label} ({$count})")
            ->implode(', ');

        return "Periode akademik tidak dapat dihapus karena masih digunakan pada {$relatedRecords}.";
    }
}
