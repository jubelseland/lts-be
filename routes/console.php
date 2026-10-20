<?php

use App\Jobs\AutoCompleteOpenedTrainingSessions;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Schedule::command('training-sessions:generate')->dailyAt('00:05')->withoutOverlapping();
Schedule::command('sanctum:prune-expired-preserving-employees')
    ->dailyAt('01:00')
    ->withoutOverlapping();
foreach (['Asia/Jakarta', 'Asia/Makassar', 'Asia/Jayapura'] as $timezone) {
    Schedule::command('squads:promote-automatically --timezone=' . $timezone)
        ->yearlyOn(1, 1, '00:30')
        ->timezone($timezone)
        ->name('squads-promote-automatically-' . $timezone)
        ->withoutOverlapping();
}
Schedule::job(new AutoCompleteOpenedTrainingSessions)->everyMinute()->withoutOverlapping();
Schedule::command('finance:bills:generate-recurring')->dailyAt('00:10')->withoutOverlapping();

Artisan::command('inspire', function (): void {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');
