<?php

namespace App\Actions\Training;

use App\Exceptions\ApiException;
use App\Models\Tenant;
use App\Models\TrainingPeriod;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Throwable;

final class SaveTrainingPeriod
{
    /** @param array<string, mixed> $data */
    public function __invoke(User $user, array $data, ?TrainingPeriod $period = null, ?string $permission = null): TrainingPeriod
    {
        $permission ??= $period === null ? 'training_period.create' : 'training_period.update';

        if ($user->tenant_id === null || (! $user->hasRole('admin') && ! $user->hasPermission($permission))) {
            throw new ApiException('FORBIDDEN_PERMISSION', 'Anda tidak memiliki izin mengelola periode akademik', 403);
        }

        if ($period !== null && (string) $period->tenant_id !== (string) $user->tenant_id) {
            throw new ApiException('RESOURCE_NOT_FOUND', 'Periode akademik tidak ditemukan', 404);
        }

        $nameValue = $data['name'] ?? $period?->name;

        if (! is_string($nameValue) && ! is_numeric($nameValue)) {
            throw new ApiException('TRAINING_PERIOD_NAME_REQUIRED', 'Nama periode akademik wajib diisi', 422);
        }

        $name = trim((string) $nameValue);

        if ($name === '') {
            throw new ApiException('TRAINING_PERIOD_NAME_REQUIRED', 'Nama periode akademik wajib diisi', 422);
        }

        if (mb_strlen($name) > 100) {
            throw new ApiException('TRAINING_PERIOD_NAME_TOO_LONG', 'Nama periode akademik maksimal 100 karakter', 422);
        }

        $startValue = $data['start_date'] ?? $period?->start_date;

        if (blank($startValue)) {
            throw new ApiException('TRAINING_PERIOD_START_DATE_REQUIRED', 'Tanggal mulai periode wajib diisi', 422);
        }

        try {
            $start = Carbon::parse($startValue);
        } catch (Throwable) {
            throw new ApiException('TRAINING_PERIOD_START_DATE_INVALID', 'Tanggal mulai periode tidak valid', 422);
        }

        $end = $start->copy()->addMonthsNoOverflow(4)->subDay();

        $activeValue = $data['is_active'] ?? $period?->is_active ?? false;
        $isActive = match (true) {
            is_bool($activeValue) => $activeValue,
            is_int($activeValue) && in_array($activeValue, [0, 1], true) => $activeValue === 1,
            is_string($activeValue) && in_array(strtolower(trim($activeValue)), ['0', '1', 'false', 'true', 'no', 'yes', 'off', 'on'], true) => in_array(strtolower(trim($activeValue)), ['1', 'true', 'yes', 'on'], true),
            default => throw new ApiException('TRAINING_PERIOD_ACTIVE_INVALID', 'Status aktif periode tidak valid', 422),
        };

        $savedPeriod = DB::transaction(function () use ($user, $period, $start, $end, $name, $isActive): TrainingPeriod {
            Tenant::query()
                ->whereKey($user->tenant_id)
                ->lockForUpdate()
                ->firstOrFail();

            $overlap = TrainingPeriod::query()
                ->where('tenant_id', $user->tenant_id)
                ->where('start_date', '<=', $end->toDateString())
                ->where('end_date', '>=', $start->toDateString())
                ->when($period !== null, fn ($query) => $query->where('id', '!=', $period->getKey()))
                ->first();

            if ($overlap instanceof TrainingPeriod) {
                throw new ApiException(
                    'TRAINING_PERIOD_OVERLAP',
                    sprintf(
                        'Tanggal mulai %s masih masuk ke periode "%s" (%s sampai %s). Pilih tanggal mulai setelah %s.',
                        $start->format('d/m/Y'),
                        $overlap->name,
                        $overlap->start_date->format('d/m/Y'),
                        $overlap->end_date->format('d/m/Y'),
                        $overlap->end_date->copy()->addDay()->format('d/m/Y'),
                    ),
                    422,
                );
            }

            $attributes = [
                'name' => $name,
                'start_date' => $start->toDateString(),
                'end_date' => $end->toDateString(),
                'is_active' => $isActive,
            ];

            if ($attributes['is_active']) {
                TrainingPeriod::query()
                    ->where('tenant_id', $user->tenant_id)
                    ->when($period !== null, fn ($query) => $query->where('id', '!=', $period->getKey()))
                    ->update(['is_active' => false]);
            }

            if ($period === null) {
                return TrainingPeriod::query()->create(['tenant_id' => $user->tenant_id, ...$attributes]);
            }

            $period->update($attributes);

            return $period->refresh();
        });

        return $savedPeriod;
    }
}
