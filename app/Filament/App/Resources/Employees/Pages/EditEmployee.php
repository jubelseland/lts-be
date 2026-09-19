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

class EditEmployee extends EditRecord
{
    protected static string $resource = EmployeeResource::class;

    public function form(Schema $schema): Schema
    {
        return $schema->components(EmployeeResource::employeeFormComponents());
    }

    /** @param array<string, mixed> $data */
    protected function mutateFormDataBeforeFill(array $data): array
    {
        $record = $this->getRecord();

        abort_unless($record instanceof Employee, 404);

        return [
            ...$data,
            'role_id' => $record->user?->roles()->whereNotIn('roles.code', ['admin', 'siswa'])->value('roles.id'),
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
        $hasAdminRole = $record->user?->hasRole('admin') ?? false;
        unset($data['role_id']);
        unset($data['license_number']);

        $employeeService = app(EmployeeService::class);
        $employee = $employeeService->update($user, (string) $record->getKey(), $data);
        $roleCode = $hasAdminRole
            ? null
            : (string) Role::query()
                ->where('tenant_id', $user->tenant_id)
                ->whereKey($roleId)
                ->value('code');

        if (! $hasAdminRole) {
            $employeeService->setRole($user, $employee, $roleId);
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
