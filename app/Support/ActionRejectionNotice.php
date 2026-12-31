<?php

namespace App\Support;

use Closure;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Illuminate\Validation\ValidationException;

/**
 * Shows why a domain service refused a Filament action.
 *
 * Services key their errors by plain names such as "payment" or "status", which no modal field owns,
 * so Filament would swallow them and the button would look like it did nothing.
 */
class ActionRejectionNotice
{
    /**
     * Run the callback; on a validation error, send it as a danger notification and keep the modal open.
     *
     * @template TResult
     *
     * @param  Closure(): TResult  $callback
     * @return TResult|null
     */
    public static function guard(Action $action, string $title, Closure $callback): mixed
    {
        try {
            return $callback();
        } catch (ValidationException $exception) {
            Notification::make()
                ->danger()
                ->title($title)
                ->body(collect($exception->errors())->flatten()->unique()->implode(' '))
                ->send();

            $action->halt(shouldRollBackDatabaseTransaction: true);
        }

        return null;
    }
}
