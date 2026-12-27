<?php

namespace App\Filament\App\Resources\MarketplaceProducts\Pages\Concerns;

use App\Models\MarketplaceProductSize;
use App\Models\MarketplaceProductVariant;
use App\Models\MarketplaceProductVariantSize;
use Filament\Notifications\Notification;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use LogicException;
use Throwable;

/**
 * Turns the product data rules enforced by the models into a notification instead of an error page.
 *
 * Form field errors (keys under `data.`) are left alone so Filament can still highlight the field.
 */
trait ReportsProductSaveRestrictions
{
    protected function reportProductSaveRestriction(Throwable $exception): bool
    {
        $message = match (true) {
            $exception instanceof LogicException && in_array($exception->getMessage(), self::productRestrictionMessages(), true) => $exception->getMessage(),
            $exception instanceof ValidationException && self::isModelValidationError($exception) => collect($exception->errors())->flatten()->first(),
            default => null,
        };

        if (! is_string($message) || $message === '') {
            return false;
        }

        Notification::make()
            ->danger()
            ->title('Produk belum disimpan')
            ->body($message)
            ->send();

        return true;
    }

    /** @return list<string> */
    private static function productRestrictionMessages(): array
    {
        return [
            (new MarketplaceProductSize)->deletionRestrictionMessage(),
            (new MarketplaceProductVariantSize)->deletionRestrictionMessage(),
            (new MarketplaceProductVariant)->deletionRestrictionMessage(),
        ];
    }

    private static function isModelValidationError(ValidationException $exception): bool
    {
        return collect(array_keys($exception->errors()))
            ->every(fn (string $key): bool => ! Str::startsWith($key, 'data.'));
    }
}
