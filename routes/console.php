<?php

use App\Jobs\AutoCompleteOpenedTrainingSessions;
use App\Models\NewsArticleView;
use App\Services\SsbAutoWithdrawalService;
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
Schedule::call(static fn () => AutoCompleteOpenedTrainingSessions::dispatchSync())
    ->everyMinute()
    ->name(AutoCompleteOpenedTrainingSessions::class)
    ->withoutOverlapping(5);
Schedule::command('finance:bills:generate-recurring')->dailyAt('00:10')->withoutOverlapping();
Schedule::command('subscriptions:process')->dailyAt('00:20')->withoutOverlapping();
Schedule::command('ssb-withdrawals:process-auto')
    ->everyFifteenMinutes()
    ->timezone('Asia/Jakarta')
    ->when(static fn (): bool => app(SsbAutoWithdrawalService::class)->isRunTime())
    ->withoutOverlapping();
Schedule::command('student-reminders:send')->hourly()->withoutOverlapping();
Schedule::command('application-logs:prune')->dailyAt('03:30')->withoutOverlapping();
Schedule::call(static fn () => NewsArticleView::query()->where('viewed_at', '<', now()->subDays(30))->delete())
    ->dailyAt('03:45')
    ->name('news-article-views:prune')
    ->withoutOverlapping();

Artisan::command('inspire', function (): void {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');
