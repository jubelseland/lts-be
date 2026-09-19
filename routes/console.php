<?php

use App\Jobs\AutoCompleteOpenedTrainingSessions;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Schedule::command('training-sessions:generate --days=14')->dailyAt('00:05')->withoutOverlapping();
Schedule::command('squads:promote-automatically')->yearlyOn(1, 1, '00:30')->withoutOverlapping();
Schedule::job(new AutoCompleteOpenedTrainingSessions)->everyMinute()->withoutOverlapping();

Artisan::command('inspire', function (): void {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');
