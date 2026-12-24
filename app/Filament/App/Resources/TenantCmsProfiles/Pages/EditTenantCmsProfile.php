<?php

namespace App\Filament\App\Resources\TenantCmsProfiles\Pages;

use App\Enums\CmsPublicationStatus;
use App\Filament\App\Resources\TenantCmsProfiles\TenantCmsProfileResource;
use App\Models\TenantCmsProfile;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Validation\ValidationException;

class EditTenantCmsProfile extends EditRecord
{
    protected static string $resource = TenantCmsProfileResource::class;

    public function getSubheading(): ?string
    {
        return $this->isPublished()
            ? 'Status: Terbit. Perubahan baru tampil di halaman publik setelah klik "Simpan perubahan".'
            : 'Status: Draf, belum tampil di halaman publik. Perubahan tersimpan otomatis. Klik Terbitkan bila sudah siap.';
    }

    /** A draft autosaves, so only a published profile can lose typed changes by leaving the page. */
    protected function hasUnsavedDataChangesAlert(): bool
    {
        return $this->isPublished();
    }

    protected function getSavedNotificationTitle(): ?string
    {
        return $this->isPublished() ? 'Perubahan tersimpan dan sudah tampil di halaman publik' : 'Draf tersimpan';
    }

    private function isPublished(): bool
    {
        return $this->record instanceof TenantCmsProfile && $this->record->status === CmsPublicationStatus::Published;
    }

    protected function onValidationError(ValidationException $exception): void
    {
        parent::onValidationError($exception);

        Notification::make()
            ->danger()
            ->title('Masih ada isian yang perlu diperbaiki')
            ->body(collect($exception->errors())->flatten()->first())
            ->send();
    }

    protected function getHeaderActions(): array
    {
        return [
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
                ->modalHeading('Terbitkan profil SSB?')
                ->modalDescription('Isi profil akan langsung tampil di halaman publik SSB.')
                ->modalSubmitActionLabel('Terbitkan')
                ->visible(fn (TenantCmsProfile $record): bool => TenantCmsProfileResource::canEdit($record) && $record->status !== CmsPublicationStatus::Published)
                ->action(function (): void {
                    try {
                        $this->save(shouldRedirect: false, shouldSendSavedNotification: false);
                    } catch (ValidationException $exception) {
                        $this->setErrorBag($exception->validator->errors());

                        return;
                    }

                    $this->record->status = CmsPublicationStatus::Published;
                    $this->record->published_at = now();
                    $this->record->save();

                    Notification::make()->success()->title('Profil diterbitkan')->send();
                }),
            Action::make('unpublish')
                ->label('Jadikan draf')
                ->color('warning')
                ->requiresConfirmation()
                ->modalHeading('Sembunyikan profil dari publik?')
                ->modalDescription('Isi profil tidak lagi tampil di halaman publik dan formulir pendaftaran ditutup sampai diterbitkan lagi.')
                ->modalSubmitActionLabel('Jadikan draf')
                ->visible(fn (TenantCmsProfile $record): bool => TenantCmsProfileResource::canEdit($record) && $record->status === CmsPublicationStatus::Published)
                ->action(function (): void {
                    $this->record->status = CmsPublicationStatus::Draft;
                    $this->record->published_at = null;
                    $this->record->save();

                    Notification::make()->success()->title('Profil dijadikan draf')->send();
                }),
            DeleteAction::make()
                ->label('Hapus')
                ->modalDescription('Seluruh isi profil, foto, dan dokumen akan dihapus permanen.')
                ->visible(fn (TenantCmsProfile $record): bool => TenantCmsProfileResource::canDelete($record)),
        ];
    }

    /** Only drafts autosave: a published profile is public, so its changes wait for a validated save. */
    public function updated(string $propertyName, mixed $value): void
    {
        if (! str_starts_with($propertyName, 'data.') || ! $this->record instanceof TenantCmsProfile || $this->isPublished()) {
            return;
        }

        $this->record->fill($this->autosaveAttributes($this->record));
        $this->record->save();
    }

    /**
     * Raw Livewire state is not validated or dehydrated, so only values that are safe to store are returned.
     * A value that is still invalid is left out and keeps its stored version until the user corrects it.
     *
     * @return array<string, mixed>
     */
    private function autosaveAttributes(TenantCmsProfile $record): array
    {
        $numberRanges = [
            'registration_quota' => [1, TenantCmsProfile::MAX_REGISTRATION_QUOTA],
            'trial_duration_days' => [1, TenantCmsProfile::MAX_TRIAL_DAYS],
            'registration_fee' => [0, TenantCmsProfile::MAX_FEE],
            'monthly_tuition' => [0, TenantCmsProfile::MAX_FEE],
        ];
        $lists = ['missions', 'facilities', 'registration_includes', 'tuition_includes', 'payment_methods'];
        $attributes = [];

        foreach (array_diff($record->getFillable(), ['tenant_id', 'status', 'published_at', 'homebase_image_path']) as $field) {
            $state = $this->data[$field] ?? null;

            if ($field === 'registration_deadline') {
                if (blank($state)) {
                    $attributes[$field] = null;
                } elseif (is_string($state) && preg_match('/^\d{4}-\d{2}-\d{2}/', $state) === 1) {
                    $attributes[$field] = $state;
                }
            } elseif ($field === 'documents') {
                $documents = $this->autosaveDocuments($state);

                if ($documents !== null) {
                    $attributes[$field] = $documents;
                }
            } elseif (in_array($field, $lists, true)) {
                if (is_array($state)) {
                    $attributes[$field] = array_values(array_filter(
                        $state,
                        fn (mixed $item): bool => is_array($item) && array_filter($item, fn (mixed $text): bool => is_string($text) && filled($text)) !== [],
                    ));
                }
            } elseif (array_key_exists($field, $numberRanges)) {
                [$minimum, $maximum] = $numberRanges[$field];

                if (is_string($state) && in_array($field, ['registration_fee', 'monthly_tuition'], true)) {
                    $state = str_replace('.', '', $state);
                }

                if (blank($state)) {
                    $attributes[$field] = null;
                } elseif (filter_var($state, FILTER_VALIDATE_INT, ['options' => ['min_range' => $minimum, 'max_range' => $maximum]]) !== false) {
                    $attributes[$field] = (int) $state;
                }
            } elseif (is_bool($state)) {
                $attributes[$field] = $state;
            } elseif (is_scalar($state) || $state === null) {
                $attributes[$field] = blank($state) ? null : $state;
            }
        }

        return $attributes;
    }

    /**
     * An upload field holds its stored path inside an array while the form is open.
     *
     * @return list<array{title: ?string, description: ?string, file_path: ?string}>|null Null while an upload is still pending.
     */
    private function autosaveDocuments(mixed $state): ?array
    {
        if (! is_array($state)) {
            return null;
        }

        $documents = [];

        foreach ($state as $item) {
            $file = $item['file_path'] ?? null;
            $file = is_array($file) ? (array_values($file)[0] ?? null) : $file;

            if ($file !== null && ! is_string($file)) {
                return null;
            }

            $documents[] = [
                'title' => $item['title'] ?? null,
                'description' => $item['description'] ?? null,
                'file_path' => $file,
            ];
        }

        return $documents;
    }
}
