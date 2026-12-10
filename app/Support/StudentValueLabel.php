<?php

namespace App\Support;

final class StudentValueLabel
{
    /** @var array<string, string> */
    private const GENDERS = [
        'laki-laki' => 'Laki-laki',
        'perempuan' => 'Perempuan',
        'male' => 'Laki-laki',
        'female' => 'Perempuan',
        'l' => 'Laki-laki',
        'm' => 'Laki-laki',
        'p' => 'Perempuan',
        'f' => 'Perempuan',
    ];

    /** @var array<string, string> */
    private const RELIGIONS = ['islam' => 'Islam', 'kristen' => 'Kristen', 'katolik' => 'Katolik', 'hindu' => 'Hindu', 'buddha' => 'Buddha', 'konghucu' => 'Konghucu', 'lainnya' => 'Lainnya'];

    /** @var array<string, string> */
    private const REGISTRATION_STATUSES = ['draft' => 'Draf', 'submitted' => 'Diajukan', 'under_review' => 'Sedang ditinjau', 'accepted' => 'Diterima', 'rejected' => 'Ditolak', 'waitlisted' => 'Daftar tunggu'];

    /** @var array<string, string> */
    private const PLAYER_STATUSES = ['pending' => 'Menunggu', 'active' => 'Aktif', 'inactive' => 'Tidak aktif', 'alumni' => 'Alumni'];

    /** @var array<string, string> */
    private const GUARDIAN_RELATIONS = ['father' => 'Ayah', 'mother' => 'Ibu', 'guardian' => 'Wali'];

    /** @var array<string, string> */
    private const STATUSES = [
        'draft' => 'Draf', 'scheduled' => 'Terjadwal', 'completed' => 'Selesai', 'cancelled' => 'Dibatalkan',
        'pending' => 'Menunggu', 'submitted' => 'Diajukan', 'coach_approved' => 'Disetujui Pelatih',
        'approved' => 'Disetujui', 'auto_approved' => 'Disetujui otomatis', 'rejected' => 'Ditolak',
        'active' => 'Aktif', 'inactive' => 'Tidak aktif', 'ended' => 'Berakhir', 'issued' => 'Terbit', 'overdue' => 'Jatuh tempo', 'paid' => 'Lunas',
        'partially_paid' => 'Sebagian dibayar', 'failed' => 'Gagal', 'expired' => 'Kedaluwarsa', 'reported' => 'Dilaporkan', 'monitoring' => 'Pemantauan',
        'referred' => 'Dirujuk', 'recovered' => 'Pulih', 'closed' => 'Ditutup', 'planned' => 'Direncanakan',
        'ongoing' => 'Berlangsung', 'present' => 'Hadir', 'absent' => 'Tidak hadir',
    ];

    /** @var array<string, string> */
    private const SEVERITIES = ['minor' => 'Ringan', 'moderate' => 'Sedang', 'severe' => 'Berat'];

    private const ACHIEVEMENT_TYPES = ['individual' => 'Individu', 'team' => 'Tim'];

    /** @var array<string, string> */
    private const SOURCES = ['qr' => 'QR Code', 'manual' => 'Manual', 'selfie' => 'Selfie + Radius', 'promotion' => 'Promosi', 'transfer' => 'Mutasi'];

    /** @var array<string, string> */
    private const ASSIGNMENT_TYPES = ['head' => 'Pelatih utama', 'assistant' => 'Asisten pelatih'];

    /** @var array<int, string> */
    private const DAYS_OF_WEEK = [1 => 'Senin', 2 => 'Selasa', 3 => 'Rabu', 4 => 'Kamis', 5 => 'Jumat', 6 => 'Sabtu', 7 => 'Minggu'];

    public static function gender(?string $value): ?string
    {
        return self::lookup($value, self::GENDERS);
    }

    /** @return array<string, string> */
    public static function genderOptions(): array
    {
        return ['laki-laki' => 'Laki-laki', 'perempuan' => 'Perempuan'];
    }

    public static function normalizeGender(mixed $value): ?string
    {
        if ($value === null) {
            return null;
        }

        return match (strtolower(trim((string) $value))) {
            'laki-laki', 'laki laki', 'male', 'm', 'l' => 'laki-laki',
            'perempuan', 'female', 'f', 'p' => 'perempuan',
            '' => null,
            default => strtolower(trim((string) $value)),
        };
    }

    public static function religion(?string $value): ?string
    {
        return self::lookup($value, self::RELIGIONS);
    }

    /** @return array<string, string> */
    public static function religionOptions(): array
    {
        return self::RELIGIONS;
    }

    public static function registrationStatus(?string $value): ?string
    {
        return self::lookup($value, self::REGISTRATION_STATUSES);
    }

    public static function playerStatus(?string $value): ?string
    {
        return self::lookup($value, self::PLAYER_STATUSES);
    }

    public static function guardianRelation(?string $value): ?string
    {
        return self::lookup($value, self::GUARDIAN_RELATIONS);
    }

    public static function status(?string $value): ?string
    {
        return self::lookup($value, self::STATUSES);
    }

    public static function statusColor(?string $value): string
    {
        return match (strtolower(trim((string) $value))) {
            'active', 'approved', 'auto_approved', 'completed', 'paid', 'present', 'recovered', 'ongoing' => 'success',
            'pending', 'submitted', 'coach_approved', 'partially_paid', 'in_treatment', 'late', 'monitoring', 'planned' => 'warning',
            'issued', 'scheduled', 'referred', 'reported' => 'info',
            'rejected', 'cancelled', 'failed', 'overdue', 'absent' => 'danger',
            default => 'gray',
        };
    }

    public static function severity(?string $value): ?string
    {
        return self::lookup($value, self::SEVERITIES);
    }

    public static function achievementType(?string $value): ?string
    {
        return self::lookup($value, self::ACHIEVEMENT_TYPES);
    }

    public static function source(?string $value): ?string
    {
        return self::lookup($value, self::SOURCES);
    }

    public static function employmentStatus(?string $value): ?string
    {
        return self::lookup($value, ['active' => 'Aktif', 'inactive' => 'Tidak aktif']);
    }

    public static function assignmentType(?string $value): ?string
    {
        return self::lookup($value, self::ASSIGNMENT_TYPES);
    }

    public static function dayOfWeek(mixed $value): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }

        return self::DAYS_OF_WEEK[(int) $value] ?? (string) $value;
    }

    public static function payload(mixed $payload): mixed
    {
        if (! is_array($payload)) {
            return $payload;
        }

        $localized = [];
        foreach ($payload as $key => $value) {
            $localized[$key] = is_array($value) ? self::payload($value) : $value;
            if ($key === 'status' && is_string($value)) {
                $localized[$key . '_code'] = $value;
                $localized[$key] = self::status($value);
            }
            if ($key === 'source' && is_string($value)) {
                $localized[$key . '_code'] = $value;
                $localized[$key] = self::source($value);
            }
            if ($key === 'severity' && is_string($value)) {
                $localized[$key . '_code'] = $value;
                $localized[$key] = self::severity($value);
            }
            if ($key === 'type' && is_string($value) && array_key_exists($value, self::ACHIEVEMENT_TYPES)) {
                $localized[$key . '_code'] = $value;
                $localized[$key] = self::achievementType($value);
            }
        }

        return $localized;
    }

    /** @param array<string, string> $values */
    private static function lookup(?string $value, array $values): ?string
    {
        if ($value === null || trim($value) === '') {
            return null;
        }

        return $values[strtolower(trim($value))] ?? $value;
    }
}
