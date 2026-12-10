<?php

namespace App\Filament\Lts\Resources\Zones\Pages;

use App\Filament\Lts\Resources\Zones\LtsZoneResource;
use App\Models\LtsUser;
use App\Services\LtsZoneService;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Arr;
use Illuminate\Validation\ValidationException;

class CreateLtsZone extends CreateRecord
{
    protected static string $resource = LtsZoneResource::class;

    protected function handleRecordCreation(array $data): Model
    {
        $actor = auth('lts')->user();
        abort_unless($actor instanceof LtsUser && $actor->hasPermission('regions.manage'), 403);

        try {
            return app(LtsZoneService::class)->create($data);
        } catch (ValidationException $exception) {
            throw LtsZoneResource::remapFormValidationException($exception);
        }
    }

    protected function onValidationError(ValidationException $exception): void
    {
        Notification::make()
            ->danger()
            ->title('Periksa kembali isian Zona LTS')
            ->body(implode(' ', Arr::flatten($exception->errors())))
            ->send();
    }
}
