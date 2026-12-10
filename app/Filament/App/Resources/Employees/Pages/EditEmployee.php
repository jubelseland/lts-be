<?php

namespace App\Filament\App\Resources\Employees\Pages;

use App\Filament\App\Resources\Employees\EmployeeResource;
use App\Models\CoachProfile;
use App\Models\Employee;
use App\Models\Role;
use App\Models\User;
use App\Services\EmployeeService;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\EditRecord;
use Filament\Schemas\Schema;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Session;
use Illuminate\Validation\ValidationException;

class EditEmployee extends EditRecord
{
    protected static string $resource = EmployeeResource::class;

    public function form(Schema $schema): Schema
    {
        return $schema->components(EmployeeResource::employeeFormComponents());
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

    /** @param array<string, mixed> $data */
    protected function mutateFormDataBeforeFill(array $data): array
    {
        $record = $this->getRecord();

        abort_unless($record instanceof Employee, 404);

        return [
            ...$data,
            'user_id' => $record->user_id,
            'user_email' => User::query()
                ->where('tenant_id', $record->tenant_id)
                ->whereKey($record->user_id)
                ->value('email'),
            'role_id' => $record->user?->roles()->whereNotIn('roles.code', ['siswa'])->value('roles.id'),
            'nik' => $record->nik,
            'ktp_number' => $record->ktp_number,
            'kta_number' => $record->kta_number,
            'license_number' => $record->coachProfile?->license_number,
            'photo_path' => $record->getRawOriginal('photo_path'),
        ];
    }

    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        $user = auth()->user();
        abort_unless($user instanceof User && $record instanceof Employee, 403);

        $roleId = (string) ($data['role_id'] ?? '');
        $licenseNumber = $data['license_number'] ?? null;
        $userEmail = $data['user_email'] ?? null;
        $hasUserEmail = array_key_exists('user_email', $data);
        $userPassword = $data['user_password'] ?? null;
        unset($data['role_id']);
        unset($data['license_number']);
        unset($data['user_email']);
        unset($data['user_password']);

        $employeeService = app(EmployeeService::class);
        $employee = $employeeService->update($user, (string) $record->getKey(), $data);
        $roleCode = (string) Role::query()
            ->where('tenant_id', $user->tenant_id)
            ->whereKey($roleId)
            ->value('code');

        $employeeService->setRole($user, $employee, $roleId);

        $userAttributes = [];

        if ($hasUserEmail) {
            $userAttributes['email'] = $userEmail;
        }

        if (filled($userPassword)) {
            $userAttributes['password'] = $userPassword;
        }

        if ($userAttributes !== []) {
            $employee->user?->update($userAttributes);
        }

        if ((string) $employee->user_id === (string) $user->getKey()) {
            $updatedUser = $user->fresh('roles');
            auth()->setUser($updatedUser);

            if (filled($userPassword)) {
                $guard = auth()->guard();
                Session::put(
                    'password_hash_' . auth()->getDefaultDriver(),
                    $guard->hashPasswordForCookie($updatedUser->getAuthPassword()),
                );
            }
        }

        if ($roleCode === 'pelatih') {
            CoachProfile::query()->updateOrCreate(
                ['tenant_id' => $user->tenant_id, 'employee_id' => $employee->getKey()],
                ['license_number' => filled($licenseNumber) ? trim((string) $licenseNumber) : null],
            );
        }

        Notification::make()->success()->title('Official diperbarui')->send();
        $this->dispatch('employee-summary-updated');

        return $employee;
    }
}
