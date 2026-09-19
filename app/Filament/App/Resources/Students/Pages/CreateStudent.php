<?php

namespace App\Filament\App\Resources\Students\Pages;

use App\Actions\Student\CreateStudentWithAccount;
use App\Filament\App\Resources\Students\Schemas\StudentForm;
use App\Filament\App\Resources\Students\StudentResource;
use App\Models\User;
use Filament\Actions\Action;
use Filament\Resources\Pages\CreateRecord;
use Filament\Schemas\Schema;
use Illuminate\Database\Eloquent\Model;

class CreateStudent extends CreateRecord
{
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

        return app(CreateStudentWithAccount::class)($user, $data);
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
