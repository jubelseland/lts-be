<?php

namespace App\Filament\App\Resources\TenantCmsProfiles\Pages;

use App\Enums\CmsPublicationStatus;
use App\Filament\App\Resources\TenantCmsProfiles\TenantCmsProfileResource;
use App\Models\TenantCmsProfile;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;

class EditTenantCmsProfile extends EditRecord
{
    protected static string $resource = TenantCmsProfileResource::class;

    protected function getHeaderActions(): array
    {
        return [
            DeleteAction::make()
                ->label('Hapus')
                ->visible(fn (TenantCmsProfile $record): bool => TenantCmsProfileResource::canDelete($record)),
            Action::make('preview')
                ->label('Pratinjau halaman')
                ->color('primary')
                ->openUrlInNewTab()
                ->url(fn (TenantCmsProfile $record): string => route('ssb.preview', ['slug' => $record->tenant->slug]))
                ->visible(fn (TenantCmsProfile $record): bool => TenantCmsProfileResource::canView($record)),
            Action::make('publish')
                ->label('Terbitkan')
                ->color('success')
                ->requiresConfirmation()
                ->visible(fn (TenantCmsProfile $record): bool => TenantCmsProfileResource::canEdit($record) && $record->status !== CmsPublicationStatus::Published)
                ->action(function (): void {
                    $this->save();
                    $this->record->status = CmsPublicationStatus::Published;
                    $this->record->published_at = now();
                    $this->record->save();
                }),
        ];
    }

    public function updated(string $propertyName, mixed $value): void
    {
        if (! str_starts_with($propertyName, 'data.') || ! $this->record instanceof TenantCmsProfile) {
            return;
        }

        $attributes = [];
        $arrayFields = ['missions', 'facilities', 'registration_includes', 'tuition_includes', 'payment_methods', 'documents'];

        foreach (array_diff($this->record->getFillable(), ['tenant_id', 'status', 'published_at']) as $field) {
            $state = $this->data[$field] ?? null;

            if (in_array($field, $arrayFields, true)) {
                if (is_array($state) && self::containsOnlySimpleValues($state)) {
                    $attributes[$field] = $state;
                }

                continue;
            }

            if (is_scalar($state) || $state === null) {
                $attributes[$field] = $state;
            }
        }

        $this->record->fill($attributes);
        $this->record->status = CmsPublicationStatus::Draft;
        $this->record->published_at = null;
        $this->record->save();
    }

    /** @param array<string|int, mixed> $values */
    private static function containsOnlySimpleValues(array $values): bool
    {
        foreach ($values as $value) {
            if (is_array($value)) {
                if (! self::containsOnlySimpleValues($value)) {
                    return false;
                }

                continue;
            }

            if (! is_scalar($value) && $value !== null) {
                return false;
            }
        }

        return true;
    }
}
