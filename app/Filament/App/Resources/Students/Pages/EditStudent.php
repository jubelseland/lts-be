<?php

namespace App\Filament\App\Resources\Students\Pages;

use App\Actions\Student\CreateStudentWithAccount;
use App\Filament\App\Resources\Students\Schemas\StudentForm;
use App\Filament\App\Resources\Students\StudentResource;
use App\Filament\Concerns\ShowsActionValidationErrors;
use App\Models\Student;
use App\Models\User;
use Filament\Actions\DeleteAction;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\EditRecord;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Session;
use Illuminate\Validation\ValidationException;

class EditStudent extends EditRecord
{
    use ShowsActionValidationErrors;

    protected static string $resource = StudentResource::class;

    public function form(Schema $schema): Schema
    {
        return StudentForm::configureForEdit($schema);
    }

    protected function onValidationError(ValidationException $exception): void
    {
        parent::onValidationError($exception);

        $firstError = collect($exception->errors())->flatten()->first();

        Notification::make()
            ->danger()
            ->title('Periksa kembali data siswa')
            ->body(is_string($firstError) ? $firstError : 'Ada data yang belum sesuai. Periksa kembali kolom yang ditandai.')
            ->send();
    }

    /** @param array<string, mixed> $data */
    protected function mutateFormDataBeforeFill(array $data): array
    {
        $record = $this->getRecord();

        abort_unless($record instanceof Student, 404);

        return [
            ...$data,
            'account_mode' => $record->user_id !== null ? 'assign' : 'none',
            'user_id' => $record->user_id,
            'account_email' => null,
            'account_password' => null,
            'user_email' => User::query()
                ->where('tenant_id', $record->tenant_id)
                ->whereKey($record->user_id)
                ->value('email'),
        ];
    }

    /** @param array<string, mixed> $data */
    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        $user = auth()->user();

        abort_unless($user instanceof User && $record instanceof Student, 403);

        $student = $this->showActionValidationErrors(
            fn (): Student => app(CreateStudentWithAccount::class)->update($user, $record, $data),
        );

        if ((string) $student->user_id === (string) $user->getKey()) {
            $updatedUser = $user->fresh('roles');
            auth()->setUser($updatedUser);

            if (filled($data['user_password'] ?? null)) {
                $guard = auth()->guard();
                Session::put(
                    'password_hash_' . auth()->getDefaultDriver(),
                    $guard->hashPasswordForCookie($updatedUser->getAuthPassword()),
                );
            }
        }

        return $student;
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
