<?php

namespace App\Filament\App\Resources\Students\Pages;

use App\Actions\Student\CreateStudentWithAccount;
use App\Filament\App\Resources\Students\Schemas\StudentForm;
use App\Filament\App\Resources\Students\StudentResource;
use App\Models\Student;
use App\Models\User;
use Filament\Actions\DeleteAction;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\EditRecord;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Illuminate\Database\Eloquent\Model;

class EditStudent extends EditRecord
{
    protected static string $resource = StudentResource::class;

    public function form(Schema $schema): Schema
    {
        return StudentForm::configureForEdit($schema);
    }

    /** @param array<string, mixed> $data */
    protected function mutateFormDataBeforeFill(array $data): array
    {
        $record = $this->getRecord();

        abort_unless($record instanceof Student, 404);

        return [
            ...$data,
            'account_mode' => $record->user_id !== null ? 'assign' : 'none',
            'account_email' => null,
            'account_password' => null,
        ];
    }

    /** @param array<string, mixed> $data */
    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        $user = auth()->user();

        abort_unless($user instanceof User && $record instanceof Student, 403);

        return app(CreateStudentWithAccount::class)->update($user, $record, $data);
    }

    protected function getHeaderActions(): array
    {
        return [
            DeleteAction::make()
                ->icon(Heroicon::OutlinedTrash)
                ->iconButton()
                ->tooltip(fn (Student $record): string => $record->hasRelatedRecords()
                    ? $record->deletionRestrictionMessage()
                    : 'Hapus siswa')
                ->disabled(fn (Student $record): bool => ! StudentResource::canDelete($record))
                ->visible(fn (Student $record): bool => StudentResource::canManageDelete($record))
                ->before(function (Student $record, DeleteAction $action): void {
                    if (StudentResource::canDelete($record)) {
                        return;
                    }

                    Notification::make()
                        ->warning()
                        ->title('Siswa tidak dapat dihapus')
                        ->body($record->deletionRestrictionMessage())
                        ->send();

                    $action->halt();
                }),
        ];
    }
}
