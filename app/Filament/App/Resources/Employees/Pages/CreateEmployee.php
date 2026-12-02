<?php

namespace App\Filament\App\Resources\Employees\Pages;

use App\Actions\Employee\CreateEmployeeWithAccount;
use App\Filament\App\Resources\Employees\EmployeeResource;
use App\Models\User;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\CreateRecord;
use Filament\Schemas\Schema;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\ValidationException;

class CreateEmployee extends CreateRecord
{
    protected static string $resource = EmployeeResource::class;

    protected static ?string $title = 'Tambah Official';

    protected static ?string $breadcrumb = 'Tambah';

    public function form(Schema $schema): Schema
    {
        return $schema->components(EmployeeResource::employeeFormComponents(true));
    }

    protected function handleRecordCreation(array $data): Model
    {
        $user = auth()->user();

        abort_unless($user instanceof User, 403);

        return app(CreateEmployeeWithAccount::class)($user, $data);
    }

    protected function onValidationError(ValidationException $exception): void
    {
        parent::onValidationError($exception);

        $firstError = collect($exception->errors())->flatten()->first();

        Notification::make()
            ->danger()
            ->title('Periksa kembali data Official')
            ->body(is_string($firstError) ? $firstError : 'Ada data yang belum sesuai. Periksa kembali kolom yang ditandai.')
            ->send();
    }

    /** @return array<int, Action> */
    protected function getFormActions(): array
    {
        return [
            $this->getCreateFormAction()->label('Simpan Official'),
            $this->getCancelFormAction()->label('Batal'),
        ];
    }
}
