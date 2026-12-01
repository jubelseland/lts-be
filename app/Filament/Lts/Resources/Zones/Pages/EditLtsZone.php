<?php

namespace App\Filament\Lts\Resources\Zones\Pages;

use App\Contracts\AdministrativeRegionProvider;
use App\Filament\Lts\Resources\Zones\LtsZoneResource;
use App\Models\LtsUser;
use App\Models\LtsZone;
use App\Services\LtsZoneService;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Database\Eloquent\Model;

class EditLtsZone extends EditRecord
{
    protected static string $resource = LtsZoneResource::class;

    protected function mutateFormDataBeforeFill(array $data): array
    {
        $regions = app(AdministrativeRegionProvider::class);
        $record = $this->getRecord();
        abort_unless($record instanceof LtsZone, 404);
        $coverageByProvince = [];

        foreach ($record->regencyCoverages as $coverage) {
            $regency = $regions->findRegency($coverage->regency_code);

            if (! $regency) {
                continue;
            }

            $provinceCode = substr($regency['code'], 0, 2);
            $coverageByProvince[$provinceCode] ??= [
                'province_code' => $provinceCode,
                'regency_codes' => [],
            ];
            $coverageByProvince[$provinceCode]['regency_codes'][] = (string) $coverage->regency_code;
        }

        $data['coverage'] = array_values($coverageByProvince);

        return $data;
    }

    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        $actor = auth('lts')->user();
        abort_unless($actor instanceof LtsUser && $actor->hasPermission('regions.manage'), 403);
        abort_unless($record instanceof LtsZone, 404);

        return app(LtsZoneService::class)->update($record, $data);
    }
}
