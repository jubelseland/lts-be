<?php

namespace App\Filament\Lts\Resources\Zones\Pages;

use App\Contracts\AdministrativeRegionProvider;
use App\Filament\Lts\Resources\Zones\LtsZoneResource;
use App\Models\LtsUser;
use App\Models\LtsZone;
use App\Services\LtsZoneService;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Arr;
use Illuminate\Validation\ValidationException;

class EditLtsZone extends EditRecord
{
    protected static string $resource = LtsZoneResource::class;

    protected function mutateFormDataBeforeFill(array $data): array
    {
        $regions = app(AdministrativeRegionProvider::class);
        $record = $this->getRecord();
        abort_unless($record instanceof LtsZone, 404);
        $coverageCodes = array_values($record->regencyCoverages
            ->pluck('regency_code')
            ->map(static fn (mixed $code): string => (string) $code)
            ->all());
        $regenciesByCode = collect($regions->findRegencies($coverageCodes))->keyBy('code');
        $coverageByProvince = [];

        foreach ($coverageCodes as $code) {
            $regency = $regenciesByCode->get($code);

            if (! is_array($regency)) {
                continue;
            }

            $provinceCode = substr($regency['code'], 0, 2);
            $coverageByProvince[$provinceCode] ??= [
                'province_code' => $provinceCode,
                'regency_codes' => [],
            ];
            $coverageByProvince[$provinceCode]['regency_codes'][] = $code;
        }

        $data['coverage'] = array_values($coverageByProvince);

        return $data;
    }

    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        $actor = auth('lts')->user();
        abort_unless($actor instanceof LtsUser && $actor->hasPermission('regions.manage'), 403);
        abort_unless($record instanceof LtsZone, 404);

        try {
            return app(LtsZoneService::class)->update($record, $data);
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
