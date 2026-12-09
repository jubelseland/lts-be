<?php

namespace App\Imports;

use App\Imports\Contracts\PreviewableImport;
use App\Models\Squad;
use App\Models\Student;
use App\Models\StudentSquadMembership;
use App\Models\User;
use App\Support\StudentAge;

final class GlobalSquadStudentImportPreviewer extends AbstractImportPreviewer
{
    protected function makeImport(User $actor): PreviewableImport
    {
        return new GlobalSquadStudentImport($actor);
    }

    protected function emptyFileMessage(): string
    {
        return 'File tidak berisi data siswa pada sheet pertama.';
    }

    protected function evaluateRows(User $actor, array $rows, array $fieldErrorsByRow): array
    {
        $squads = Squad::query()
            ->where('tenant_id', $actor->tenant_id)
            ->where('is_active', true)
            ->whereIn('code', $this->distinctValues($rows, 'kode_tim', lowercase: true))
            ->with('ageClass')
            ->get()
            ->keyBy(fn (Squad $squad): string => mb_strtolower((string) $squad->code));
        $students = Student::query()
            ->where('tenant_id', $actor->tenant_id)
            ->whereIn('student_code', $this->distinctValues($rows, 'kode_siswa'))
            ->get()
            ->keyBy('student_code');
        $activeMembershipStudentIds = $students->isEmpty()
            ? collect()
            : StudentSquadMembership::query()
                ->whereIn('student_id', $students->modelKeys())
                ->where('status', StudentSquadMembership::STATUS_ACTIVE)
                ->pluck('student_id')
                ->map(fn (mixed $studentId): string => (string) $studentId);
        $seenStudentIds = [];
        $evaluated = [];

        foreach ($rows as $index => $row) {
            $errors = $this->flattenErrors($fieldErrorsByRow[$index] ?? []);
            $teamCode = (string) ($row['kode_tim'] ?? '');
            $studentCode = (string) ($row['kode_siswa'] ?? '');
            $squad = $squads->get(mb_strtolower($teamCode));
            $student = $students->get($studentCode);

            if (filled($teamCode) && ! $squad instanceof Squad) {
                $errors[] = "Kode Tim '{$teamCode}' tidak ditemukan atau tidak aktif pada SSB ini.";
            }

            if (filled($studentCode) && ! $student instanceof Student) {
                $errors[] = "Siswa dengan kode '{$studentCode}' tidak ditemukan pada Akademi ini.";
            }

            if ($student instanceof Student) {
                if ($squad instanceof Squad && StudentAge::fromBirthDate($student->birth_date) !== $squad->ageClass?->age) {
                    $errors[] = "Usia siswa tidak sesuai dengan kelompok usia Tim {$squad->name}.";
                }

                if ($activeMembershipStudentIds->contains((string) $student->getKey())) {
                    $errors[] = "Siswa '{$student->name}' sudah memiliki Tim aktif.";
                }

                if (isset($seenStudentIds[$student->getKey()])) {
                    $errors[] = 'Siswa yang sama hanya boleh tercantum satu kali dalam satu file import.';
                } elseif ($errors === []) {
                    $seenStudentIds[$student->getKey()] = true;
                }
            }

            $evaluated[$index] = [
                'team_code' => $teamCode,
                'team_name' => $squad?->name,
                'student_code' => $studentCode,
                'student_name' => $student?->name,
                'start_date' => $row['tanggal_mulai'] ?? null,
                'notes' => $row['catatan'] ?? null,
                'errors' => $errors,
            ];
        }

        return $evaluated;
    }

    /**
     * @param  array<int, array<string, mixed>>  $rows
     * @return array<int, string>
     */
    private function distinctValues(array $rows, string $field, bool $lowercase = false): array
    {
        return collect($rows)
            ->pluck($field)
            ->filter()
            ->map(fn (mixed $value): string => $lowercase ? mb_strtolower((string) $value) : (string) $value)
            ->unique()
            ->values()
            ->all();
    }
}
