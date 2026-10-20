<?php

namespace App\Services;

use App\Exceptions\ApiException;
use App\Models\CoachProfile;
use App\Models\Injury;
use App\Models\Student;
use App\Models\User;
use App\Support\ImageStorage;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;

final class InjuryService
{
    public function __construct(
        private readonly NotificationService $notifications,
    ) {}

    /** @param array{category: string, detail: string, image?: UploadedFile|null} $data */
    public function submit(User $user, Student $student, array $data): Injury
    {
        if ((string) $student->user_id !== (string) $user->id || (string) $student->tenant_id !== (string) $user->tenant_id) {
            throw new ApiException('RESOURCE_NOT_FOUND', 'Data siswa tidak ditemukan', 404);
        }

        $injury = Injury::query()->create([
            'tenant_id' => $user->tenant_id,
            'student_id' => $student->id,
            'category' => $data['category'],
            'detail' => $data['detail'],
            'image_path' => ($data['image'] ?? null) instanceof UploadedFile
                ? ImageStorage::storeWithVisibility($data['image'], 'injuries/images', 'private')
                : null,
            'status' => Injury::STATUS_PENDING,
        ]);

        $this->notifications->createForUsers(
            $this->notifications->injuryReviewers((string) $user->tenant_id),
            'student_injury_submitted',
            ['id' => 'Laporan cedera · ' . $student->name, 'en' => 'Injury report · ' . $student->name],
            ['id' => 'Siswa ' . $student->name . ' mengirim laporan cedera kategori ' . $injury->category . '.', 'en' => 'Student ' . $student->name . ' submitted an injury report in the ' . $injury->category . ' category.'],
            [
                'injury_id' => (string) $injury->id,
                'student_id' => (string) $student->id,
                'status' => $injury->status,
                'subject_name' => $student->name,
                'subject_label' => 'Siswa',
                'injury_category' => $injury->category,
                'injury_detail' => $injury->detail,
                'context' => 'Kategori cedera: ' . $injury->category . '; Detail: ' . $injury->detail . '.',
            ],
            $injury,
        );

        return $injury;
    }

    public function review(User $user, Injury $injury, string $status, ?string $note = null): Injury
    {
        $this->ensureTenant($user, $injury);

        if (! in_array($status, [Injury::STATUS_APPROVED, Injury::STATUS_REJECTED], true)) {
            throw new ApiException('INVALID_INJURY_STATUS', 'Status keputusan cedera tidak valid', 422);
        }

        if ($status === Injury::STATUS_REJECTED && blank($note)) {
            throw new ApiException('REVIEW_NOTE_REQUIRED', 'Catatan wajib diisi saat menolak cedera', 422);
        }

        if ($injury->status !== Injury::STATUS_PENDING) {
            throw new ApiException('INJURY_ALREADY_REVIEWED', 'Cedera sudah diproses sebelumnya', 422);
        }

        $record = DB::transaction(function () use ($user, $injury, $status, $note): Injury {
            $injury->update(['status' => $status, 'reviewed_by' => $user->id, 'reviewed_at' => now(), 'review_note' => $note]);

            return $injury->refresh()->load(['student', 'reviewedBy']);
        });

        $student = $record->load('student.user')->student;
        if ($student?->user instanceof User) {
            $this->notifications->create(
                $student->user,
                'student_injury_reviewed',
                ['id' => 'Status laporan cedera', 'en' => 'Injury report status'],
                ['id' => 'Laporan cedera Anda ' . ($status === Injury::STATUS_APPROVED ? 'disetujui' : 'ditolak') . '.', 'en' => 'Your injury report was ' . ($status === Injury::STATUS_APPROVED ? 'approved' : 'rejected') . '.'],
                ['injury_id' => (string) $record->id, 'status' => $record->status, 'review_note' => $record->review_note],
                $record,
            );
        }

        return $record;
    }

    public function ensureCoachCanAccess(User $user, Injury $injury, CoachProfile $coach): void
    {
        $this->ensureTenant($user, $injury);

        if (! $injury->student()->whereHas('squadMemberships', fn (Builder $query): Builder => $query->where('status', 'active')->whereHas('squad.coachAssignments', fn (Builder $assignment): Builder => $assignment->where('coach_profile_id', $coach->id)->where('is_active', true)))->exists()) {
            throw new ApiException('RESOURCE_NOT_FOUND', 'Cedera tidak ditemukan', 404);
        }
    }

    private function ensureTenant(User $user, Injury $injury): void
    {
        if ((string) $injury->tenant_id !== (string) $user->tenant_id) {
            throw new ApiException('RESOURCE_NOT_FOUND', 'Cedera tidak ditemukan', 404);
        }
    }
}
