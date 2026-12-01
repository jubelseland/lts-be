<?php

namespace App\Models;

use App\Enums\CompetitionEntryStatus;
use App\Enums\CompetitionStatus;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Validation\ValidationException;

class CompetitionGroupEntry extends Model
{
    /** @use HasFactory<\Database\Factories\CompetitionGroupEntryFactory> */
    use HasFactory;

    use HasUuids;

    protected bool $assignmentMutationAuthorized = false;

    protected $fillable = ['competition_group_id', 'competition_entry_id', 'seed_number', 'sort_order'];

    protected function casts(): array
    {
        return ['seed_number' => 'integer', 'sort_order' => 'integer'];
    }

    protected static function booted(): void
    {
        static::saving(function (CompetitionGroupEntry $assignment): void {
            if (! $assignment->assignmentMutationAuthorized) {
                throw ValidationException::withMessages(['assignment' => 'Penetapan peserta harus melalui layanan grup.']);
            }

            $assignment->assignmentMutationAuthorized = false;

            $group = CompetitionGroup::query()->findOrFail($assignment->competition_group_id);
            $entry = CompetitionEntry::query()->findOrFail($assignment->competition_entry_id);

            if ($entry->status !== CompetitionEntryStatus::Approved) {
                throw ValidationException::withMessages(['competition_entry_id' => 'Hanya peserta yang disetujui yang dapat dimasukkan ke grup.']);
            }

            if ($group->competition_category_id !== $entry->competition_category_id) {
                throw ValidationException::withMessages(['competition_entry_id' => 'Peserta harus berasal dari kategori grup yang sama.']);
            }

            if ($group->category->competition->status !== CompetitionStatus::Registration) {
                throw ValidationException::withMessages(['competition' => 'Penetapan peserta hanya dapat diubah selama masa pendaftaran.']);
            }

            if ($assignment->seed_number !== null && $assignment->seed_number < 1) {
                throw ValidationException::withMessages(['seed_number' => 'Unggulan harus lebih besar dari nol.']);
            }

            if (! $assignment->exists && $group->max_entries !== null && $group->groupEntries()->count() >= $group->max_entries) {
                throw ValidationException::withMessages(['competition_entry_id' => 'Grup telah mencapai kapasitas maksimal.']);
            }
        });
    }

    public function authorizeAssignmentMutation(): void
    {
        $this->assignmentMutationAuthorized = true;
    }

    /** @return BelongsTo<CompetitionGroup, $this> */
    public function group(): BelongsTo
    {
        return $this->belongsTo(CompetitionGroup::class, 'competition_group_id');
    }

    /** @return BelongsTo<CompetitionEntry, $this> */
    public function entry(): BelongsTo
    {
        return $this->belongsTo(CompetitionEntry::class, 'competition_entry_id');
    }

    public function delete(): ?bool
    {
        throw ValidationException::withMessages(['assignment' => 'Penetapan peserta hanya dapat diubah melalui layanan grup selama masa pendaftaran.']);
    }
}
