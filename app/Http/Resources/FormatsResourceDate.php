<?php

namespace App\Http\Resources;

use App\Models\User;
use App\Support\TenantTimezone;
use DateTimeInterface;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;

trait FormatsResourceDate
{
    protected function formatDate(mixed $date): ?string
    {
        if ($date === null) {
            return null;
        }

        if ($date instanceof DateTimeInterface) {
            return $date->format('Y-m-d');
        }

        return (string) $date;
    }

    protected function formatTime(mixed $time): ?string
    {
        if ($time === null) {
            return null;
        }

        if ($time instanceof DateTimeInterface) {
            return $time->format('H:i');
        }

        $value = substr((string) $time, 0, 5);

        return $value !== '' ? $value : null;
    }

    protected function formatDateTime(mixed $date, Request $request): ?string
    {
        if (! $date instanceof DateTimeInterface) {
            return $date === null ? null : (string) $date;
        }

        $user = $request->user();

        return Carbon::instance($date)
            ->setTimezone(TenantTimezone::forUser($user instanceof User ? $user : null))
            ->toIso8601String();
    }
}
