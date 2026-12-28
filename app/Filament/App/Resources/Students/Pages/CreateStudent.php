<?php

namespace App\Filament\App\Resources\Students\Pages;

use App\Actions\Student\CreateStudentWithAccount;
use App\Filament\App\Resources\Students\Schemas\StudentForm;
use App\Filament\App\Resources\Students\StudentResource;
use App\Filament\Concerns\ShowsActionValidationErrors;
use App\Models\Student;
use App\Models\User;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\CreateRecord;
use Filament\Schemas\Schema;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\ValidationException;

class CreateStudent extends CreateRecord
{
    use ShowsActionValidationErrors;

    protected static string $resource = StudentResource::class;

    protected static ?string $title = 'Tambah Siswa';

    protected static ?string $breadcrumb = 'Tambah';

    public function form(Schema $schema): Schema
    {
        return StudentForm::configureForCreate($schema);
    }

    protected function handleRecordCreation(array $data): Model
    {
        $user = auth()->user();

        abort_unless($user instanceof User, 403);

        return $this->showActionValidationErrors(
            fn (): Student => app(CreateStudentWithAccount::class)($user, $data),
        );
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

    /** @return array<int, Action> */
    protected function getFormActions(): array
    {
        return [
            $this->getCreateFormAction()
                ->label('Simpan Siswa'),
            $this->getCancelFormAction()
                ->label('Batal'),
        ];
    }
}
