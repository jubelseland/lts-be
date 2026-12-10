<?php

namespace App\Filament\App\Resources\Users\Pages;

use App\Filament\App\Resources\Pages\ManageTenantRecords;
use App\Filament\App\Resources\Users\UserResource;
use App\Models\User;
use Filament\Actions\CreateAction;
use Illuminate\Database\QueryException;
use Illuminate\Validation\ValidationException;

class ManageUsers extends ManageTenantRecords
{
    protected static string $resource = UserResource::class;

    /** @return array<int, CreateAction> */
    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make()
                ->extraAttributes(['class' => 'hidden user-create-button-hidden'])
                ->mutateDataUsing(function (array $data): array {
                    $user = auth()->user();

                    return $user instanceof User
                        ? [...$data, 'tenant_id' => $user->tenant_id]
                        : $data;
                })
                ->using(fn (array $data): User => self::createUser($data))
                ->visible(fn (): bool => static::getResource()::canCreate()),
        ];
    }

    /** @param array<string, mixed> $data */
    private static function createUser(array $data): User
    {
        try {
            return User::query()->create($data);
        } catch (QueryException $exception) {
            if (self::isDuplicateEmailException($exception)) {
                throw ValidationException::withMessages([
                    'email' => 'Alamat email sudah digunakan oleh pengguna lain.',
                ]);
            }

            report($exception);

            throw ValidationException::withMessages([
                'email' => 'Data pengguna tidak dapat disimpan saat ini. Silakan periksa kembali datanya.',
            ]);
        }
    }

    private static function isDuplicateEmailException(QueryException $exception): bool
    {
        $sqlState = $exception->errorInfo[0] ?? null;
        $message = strtolower($exception->getMessage());

        return in_array($sqlState, ['23000', '23505'], true)
            && str_contains($message, 'email')
            && str_contains($message, 'user');
    }
}
