<?php

namespace App\Models;

use App\Support\ImageStorage;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class StudentAttendanceEntry extends Model
{
    use HasFactory;
    use HasUuids;

    protected ?string $oldAttendancePhotoPendingDeletion = null;

    protected static function booted(): void
    {
        static::updating(function (StudentAttendanceEntry $entry): void {
            if ($entry->isDirty('attendance_photo_path')) {
                $entry->oldAttendancePhotoPendingDeletion = $entry->getRawOriginal('attendance_photo_path');
            }
        });

        static::updated(function (StudentAttendanceEntry $entry): void {
            ImageStorage::delete($entry->oldAttendancePhotoPendingDeletion, static::attendancePhotoDirectory((string) $entry->tenant_id));
            $entry->oldAttendancePhotoPendingDeletion = null;
        });

        static::deleted(function (StudentAttendanceEntry $entry): void {
            ImageStorage::delete($entry->getRawOriginal('attendance_photo_path'), static::attendancePhotoDirectory((string) $entry->tenant_id));
        });
    }

    public const SOURCE_QR = 'qr';

    public const SOURCE_MANUAL = 'manual';

    public const SOURCE_SELFIE = 'selfie';

    /**
     * Status asli yang digantikan absen mandiri siswa (QR / selfie) pada request ini.
     * Properti PHP biasa, bukan atribut tabel.
     */
    public ?string $overriddenStatus = null;

    /** @return list<string> */
    public static function statuses(): array
    {
        return ['hadir', 'terlambat', 'izin', 'sakit', 'alpa'];
    }

    /**
     * Status yang berarti siswa sudah benar-benar hadir. Lihat
     * StudentSelfAttendance untuk aturan absen mandiri.
     *
     * @return list<string>
     */
    public static function presentStatuses(): array
    {
        return ['hadir', 'terlambat'];
    }

    public function isPresent(): bool
    {
        return in_array($this->status, self::presentStatuses(), true);
    }

    public static function statusLabel(?string $status): string
    {
        return match ($status) {
            'hadir' => 'Hadir',
            'terlambat' => 'Terlambat',
            'izin' => 'Izin',
            'sakit' => 'Sakit',
            'alpa' => 'Alpa',
            default => (string) $status,
        };
    }

    protected $fillable = [
        'tenant_id',
        'training_session_id',
        'student_id',
        'status',
        'source',
        'checked_at',
        'recorded_by',
        'notes',
        'check_in_latitude',
        'check_in_longitude',
        'check_in_distance_meters',
        'check_in_radius_snapshot',
        'check_in_selfie_path',
        'attendance_photo_path',
        'self_checked_in_at',
    ];

    protected $casts = [
        'checked_at' => 'datetime',
        'self_checked_in_at' => 'datetime',
        'check_in_latitude' => 'decimal:7',
        'check_in_longitude' => 'decimal:7',
        'check_in_distance_meters' => 'decimal:2',
        'check_in_radius_snapshot' => 'integer',
    ];

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    public function trainingSession(): BelongsTo
    {
        return $this->belongsTo(TrainingSession::class);
    }

    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class);
    }

    public function recordedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recorded_by');
    }

    public static function attendancePhotoDirectory(string $tenantId): string
    {
        return 'attendance/student-attachments/' . $tenantId;
    }
}
