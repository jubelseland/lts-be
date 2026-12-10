<?php

namespace App\Models;

use App\Services\NameCodeGenerator;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use LogicException;

class AgeClass extends Model
{
    use HasFactory;
    use HasUuids;

    protected $fillable = ['tenant_id', 'code', 'name', 'age', 'is_active'];

    protected $casts = ['age' => 'integer', 'is_active' => 'boolean'];

    protected static function booted(): void
    {
        static::creating(function (AgeClass $ageClass): void {
            if (! filled($ageClass->code)) {
                $ageClass->code = app(NameCodeGenerator::class)->generate(
                    static::class,
                    $ageClass->name,
                    $ageClass->tenant_id,
                    'code',
                    20,
                );
            }
        });

        static::deleting(function (AgeClass $ageClass): void {
            if ($ageClass->hasRelatedRecords()) {
                throw new LogicException($ageClass->deletionRestrictionMessage());
            }
        });
    }

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    public function squads(): HasMany
    {
        return $this->hasMany(Squad::class);
    }

    public function tournamentTeams(): HasMany
    {
        return $this->hasMany(TournamentTeam::class);
    }

    public function hasRelatedRecords(): bool
    {
        $hasSquads = array_key_exists('squads_count', $this->getAttributes())
            ? (int) $this->getAttribute('squads_count') > 0
            : $this->squads()->exists();

        if ($hasSquads) {
            return true;
        }

        return array_key_exists('tournament_teams_count', $this->getAttributes())
            ? (int) $this->getAttribute('tournament_teams_count') > 0
            : $this->tournamentTeams()->exists();
    }

    public function deletionRestrictionMessage(): string
    {
        return 'Kelompok usia tidak dapat dihapus karena sudah digunakan pada tim. Nonaktifkan kelompok usia.';
    }
}
