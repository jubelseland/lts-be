<?php

namespace App\Filament\Concerns;

use Closure;
use Illuminate\Validation\ValidationException;

/**
 * Shows validation errors thrown by a domain action after the form itself has passed validation.
 *
 * Domain actions key their errors by plain field name, while the form fields live under the form state
 * path. Without the prefix Livewire keeps the error but no field displays it, so saving looks like a no-op.
 */
trait ShowsActionValidationErrors
{
    /**
     * @template TResult
     *
     * @param  Closure(): TResult  $action
     * @return TResult
     */
    protected function showActionValidationErrors(Closure $action): mixed
    {
        try {
            return $action();
        } catch (ValidationException $exception) {
            $statePath = $this->form->getStatePath();

            $formException = ValidationException::withMessages(
                collect($exception->errors())
                    ->mapWithKeys(fn (array $messages, string $field): array => ["{$statePath}.{$field}" => $messages])
                    ->all(),
            );

            $this->onValidationError($formException);
            $this->dispatch('form-validation-error', livewireId: $this->getId());

            throw $formException;
        }
    }
}
