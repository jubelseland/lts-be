<?php

namespace App\Services;

use App\Exceptions\ApiException;
use App\Models\TrainingSession;
use F9WebLtd\QrCode\Facades\QrCode;
use Illuminate\Support\Facades\DB;
use Throwable;

final class AttendanceQrService
{
    public function issue(TrainingSession $session): string
    {
        return DB::transaction(function () use ($session): string {
            $lockedSession = TrainingSession::query()
                ->whereKey($session->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($lockedSession->attendance_qr_code !== null) {
                return $lockedSession->attendance_qr_code;
            }

            do {
                $code = str_pad((string) random_int(0, 99999), 5, '0', STR_PAD_LEFT);
            } while (TrainingSession::query()->where('attendance_qr_code', $code)->exists());

            $lockedSession->update(['attendance_qr_code' => $code]);

            return $code;
        });
    }

    public function imageDataUri(string $code): string
    {
        return 'data:image/svg+xml;base64,' . base64_encode($this->imageSvg($code));
    }

    public function imageSvg(string $code): string
    {
        return QrCode::format('svg')
            ->size(320)
            ->margin(1)
            ->generate($code);
    }

    /**
     * @return array<string, mixed>
     */
    public function verify(string $code): array
    {
        try {
            if (! preg_match('/^\d{5}$/', $code)) {
                throw new ApiException('QR_TOKEN_INVALID', 'QR attendance tidak valid', 422);
            }

            $session = TrainingSession::query()
                ->where('attendance_qr_code', $code)
                ->first();
        } catch (Throwable) {
            throw new ApiException('QR_TOKEN_INVALID', 'QR attendance tidak valid', 422);
        }

        if ($session === null) {
            throw new ApiException('QR_TOKEN_INVALID', 'QR attendance tidak valid', 422);
        }

        return [
            'tenant_id' => $session->tenant_id,
            'training_session_id' => $session->id,
            'team_id' => $session->squad_id ?: $session->tournament_team_id,
        ];
    }
}
