<?php

namespace App\Support;

use Filament\Forms\Components\Select;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;

class TimeSlotSelect
{
    public const FIRST_SLOT = '05:00';

    public const LAST_SLOT = '22:00';

    public const STEP_MINUTES = 15;

    public const DEFAULT_DURATION_MINUTES = 90;

    /**
     * 24-hour time dropdown (16:00, 16:15, ...) that replaces the browser time input and its AM/PM picker.
     */
    public static function make(string $name): Select
    {
        return Select::make($name)
            ->placeholder('Pilih jam')
            ->searchable()
            ->options(fn (?string $state): array => static::options($state))
            ->formatStateUsing(fn (mixed $state): ?string => static::normalize($state));
    }

    /**
     * Start-time dropdown that fills the end time with a default duration when it is empty or no longer after the start.
     */
    public static function start(string $name, string $endName): Select
    {
        return static::make($name)
            ->live()
            ->afterStateUpdated(function (Get $get, Set $set, ?string $state) use ($endName): void {
                if (blank($state)) {
                    return;
                }

                $endTime = static::normalize($get($endName));

                if ($endTime !== null && $endTime > $state) {
                    return;
                }

                $set($endName, self::addMinutes($state, static::DEFAULT_DURATION_MINUTES));
            });
    }

    /**
     * End-time dropdown that must be later than the start time, with a message about hours instead of dates.
     */
    public static function end(string $name, string $startName): Select
    {
        return static::make($name)
            ->after($startName)
            ->validationMessages([
                'after' => 'Jam selesai harus setelah jam mulai.',
            ]);
    }

    /** @return array<string, string> */
    public static function options(?string $currentTime = null): array
    {
        $options = [];

        for ($minutes = self::toMinutes(static::FIRST_SLOT); $minutes <= self::toMinutes(static::LAST_SLOT); $minutes += static::STEP_MINUTES) {
            $time = self::fromMinutes($minutes);
            $options[$time] = $time;
        }

        $currentTime = static::normalize($currentTime);

        if ($currentTime !== null && ! array_key_exists($currentTime, $options)) {
            $options[$currentTime] = $currentTime;
            ksort($options);
        }

        return $options;
    }

    public static function normalize(mixed $time): ?string
    {
        if (! is_string($time) || preg_match('/^([01]\d|2[0-3]):[0-5]\d/', $time) !== 1) {
            return null;
        }

        return substr($time, 0, 5);
    }

    private static function addMinutes(string $time, int $minutes): string
    {
        return self::fromMinutes(min(self::toMinutes($time) + $minutes, (24 * 60) - 1));
    }

    private static function toMinutes(string $time): int
    {
        [$hours, $minutes] = explode(':', $time);

        return ((int) $hours * 60) + (int) $minutes;
    }

    private static function fromMinutes(int $minutes): string
    {
        return sprintf('%02d:%02d', intdiv($minutes, 60), $minutes % 60);
    }
}
