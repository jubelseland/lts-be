<?php

namespace App\Filament\App\Resources\Students\RelationManagers;

use App\Exceptions\ApiException;
use App\Exceptions\PhoneNumberValidationException;
use App\Models\Student;
use App\Models\StudentGuardian;
use App\Models\User;
use App\Services\PhoneNumberNormalizer;
use App\Services\StudentGuardianService;
use App\Support\EmailNormalizer;
use App\Support\StudentValueLabel;
use Closure;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Components\Component;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\ValidationException;

class StudentGuardiansRelationManager extends RelationManager
{
    protected static string $relationship = 'guardians';

    protected static ?string $title = 'Orang Tua / Wali';

    protected static ?string $modelLabel = 'Orang Tua / Wali';

    protected static ?string $pluralModelLabel = 'Orang Tua / Wali';

    public static function canViewForRecord(Model $ownerRecord, string $pageClass): bool
    {
        $user = auth()->user();

        return $ownerRecord instanceof Student
            && $user instanceof User
            && (string) $ownerRecord->tenant_id === (string) $user->tenant_id
            && ($user->hasRole('admin') || $user->hasPermission('student.guardian.manage'));
    }

    public function form(Schema $schema): Schema
    {
        return $schema->components($this->formComponents());
    }

    public function table(Table $table): Table
    {
        $studentId = (string) $this->getOwnerRecord()->getKey();

        return $table
            ->columns([
                TextColumn::make('name')->label('Nama')->searchable(),
                TextColumn::make('relation')->label('Hubungan')->formatStateUsing(fn (?string $state): ?string => StudentValueLabel::guardianRelation($state))->badge(),
                TextColumn::make('occupation')->label('Pekerjaan')->placeholder('-'),
                TextColumn::make('phone')->label('Telepon')->placeholder('-'),
                TextColumn::make('email')->label('Email')->placeholder('-'),
                TextColumn::make('address')->label('Alamat')->wrap()->placeholder('-'),
                IconColumn::make('is_primary_contact')->label('Kontak utama')->boolean(),
            ])
            ->modifyQueryUsing(fn (Builder $query): Builder => $query
                ->where('tenant_id', auth()->user()?->tenant_id)
                ->orderByDesc('is_primary_contact')
                ->orderByDesc('created_at')
                ->orderByDesc('id'))
            ->headerActions([
                Action::make('createGuardian')
                    ->label('Tambah Orang Tua / Wali')
                    ->modalHeading('Tambah Orang Tua / Wali')
                    ->modalSubmitActionLabel('Simpan')
                    ->modalCancelActionLabel('Batal')
                    ->schema(fn (): array => $this->formComponents())
                    ->visible(fn (): bool => static::canManage())
                    ->action(function (array $data, Action $action) use ($studentId): void {
                        $user = auth()->user();
                        abort_unless($user instanceof User, 403);

                        try {
                            app(StudentGuardianService::class)->createForAdmin($user, [
                                'student_id' => $studentId,
                                ...$data,
                            ]);
                        } catch (ApiException $exception) {
                            Notification::make()
                                ->danger()
                                ->title('Gagal menambahkan orang tua / wali')
                                ->body($exception->getMessage())
                                ->send();

                            $action->halt();
                        } catch (ValidationException $exception) {
                            $this->notifyAndThrowValidationException($exception, 'Gagal menambahkan orang tua / wali');
                        }

                        Notification::make()
                            ->success()
                            ->title('Orang tua / wali berhasil ditambahkan')
                            ->send();

                        $this->refreshRelationTable(resetPage: true);
                    }),
            ])
            ->recordActions([
                Action::make('editGuardian')
                    ->label('Ubah')
                    ->icon(Heroicon::OutlinedPencilSquare)
                    ->iconButton()
                    ->tooltip('Ubah orang tua / wali')
                    ->modalHeading('Ubah Orang Tua / Wali')
                    ->modalSubmitActionLabel('Simpan')
                    ->modalCancelActionLabel('Batal')
                    ->schema(fn (): array => $this->formComponents())
                    ->fillForm(fn (StudentGuardian $record): array => $record->only([
                        'name',
                        'relation',
                        'occupation',
                        'phone',
                        'email',
                        'address',
                        'is_primary_contact',
                        'is_emergency_contact',
                        'notes',
                    ]))
                    ->visible(fn (StudentGuardian $record): bool => static::canManage()
                        && (string) $record->tenant_id === (string) auth()->user()?->tenant_id
                        && (string) $record->student_id === $studentId)
                    ->action(function (StudentGuardian $record, array $data, Action $action): void {
                        $user = auth()->user();
                        abort_unless($user instanceof User, 403);

                        try {
                            app(StudentGuardianService::class)->updateForAdmin($user, (string) $record->id, $data);
                        } catch (ApiException $exception) {
                            Notification::make()
                                ->danger()
                                ->title('Gagal memperbarui orang tua / wali')
                                ->body($exception->getMessage())
                                ->send();

                            $action->halt();
                        } catch (ValidationException $exception) {
                            $this->notifyAndThrowValidationException($exception, 'Gagal memperbarui orang tua / wali');
                        }

                        Notification::make()
                            ->success()
                            ->title('Orang tua / wali berhasil diperbarui')
                            ->send();

                        $this->refreshRelationTable();
                    }),
                Action::make('deleteGuardian')
                    ->label('Hapus')
                    ->color('danger')
                    ->icon(Heroicon::OutlinedTrash)
                    ->iconButton()
                    ->tooltip('Hapus orang tua / wali')
                    ->modalHeading('Hapus Orang Tua / Wali')
                    ->requiresConfirmation()
                    ->visible(fn (StudentGuardian $record): bool => static::canManage()
                        && (string) $record->tenant_id === (string) auth()->user()?->tenant_id
                        && (string) $record->student_id === $studentId)
                    ->action(function (StudentGuardian $record): void {
                        $user = auth()->user();
                        abort_unless($user instanceof User, 403);

                        try {
                            app(StudentGuardianService::class)->deleteForAdmin($user, (string) $record->id);
                        } catch (ApiException $exception) {
                            Notification::make()
                                ->danger()
                                ->title('Gagal menghapus orang tua / wali')
                                ->body($exception->getMessage())
                                ->send();

                            return;
                        }

                        Notification::make()
                            ->success()
                            ->title('Orang tua / wali berhasil dihapus')
                            ->send();

                        $this->refreshRelationTable();
                    }),
            ]);
    }

    private function refreshRelationTable(bool $resetPage = false): void
    {
        if ($resetPage) {
            $this->resetPage();
        }

        $this->flushCachedTableRecords();
        $this->forceRender();
    }

    /** @return array<int, Component> */
    private function formComponents(): array
    {
        return [
            TextInput::make('name')
                ->label('Nama orang tua / wali')
                ->trim()
                ->required()
                ->maxLength(150)
                ->validationMessages([
                    'required' => 'Nama orang tua / wali wajib diisi.',
                    'max' => 'Nama orang tua / wali maksimal 150 karakter.',
                ]),
            Select::make('relation')
                ->label('Hubungan')
                ->options([
                    'father' => 'Ayah',
                    'mother' => 'Ibu',
                    'guardian' => 'Wali',
                    'other' => 'Lainnya',
                ])
                ->in(['father', 'mother', 'guardian', 'other'])
                ->native(false)
                ->required()
                ->validationMessages([
                    'required' => 'Hubungan dengan siswa wajib dipilih.',
                    'in' => 'Hubungan dengan siswa tidak valid.',
                ]),
            TextInput::make('occupation')
                ->label('Pekerjaan')
                ->trim()
                ->nullable()
                ->maxLength(100)
                ->validationMessages([
                    'max' => 'Pekerjaan maksimal 100 karakter.',
                ]),
            TextInput::make('phone')
                ->label('Telepon')
                ->trim()
                ->nullable()
                ->inputMode('tel')
                ->maxLength(30)
                ->rules([
                    fn (): Closure => function (string $attribute, mixed $value, Closure $fail): void {
                        if (blank($value)) {
                            return;
                        }

                        try {
                            app(PhoneNumberNormalizer::class)->normalize((string) $value, 'ID');
                        } catch (PhoneNumberValidationException) {
                            $fail('Format nomor telepon tidak valid. Masukkan nomor telepon yang benar.');
                        }
                    },
                ])
                ->validationMessages([
                    'max' => 'Nomor telepon maksimal 30 karakter.',
                ]),
            TextInput::make('email')
                ->label('Email')
                ->trim()
                ->nullable()
                ->email()
                ->maxLength(150)
                ->dehydrateStateUsing(fn (mixed $state): ?string => EmailNormalizer::normalize($state))
                ->validationMessages([
                    'email' => 'Format email tidak valid.',
                    'max' => 'Email maksimal 150 karakter.',
                ]),
            Textarea::make('address')
                ->label('Alamat')
                ->trim()
                ->nullable()
                ->maxLength(1000)
                ->rows(3)
                ->validationMessages([
                    'max' => 'Alamat maksimal 1000 karakter.',
                ]),
            Toggle::make('is_primary_contact')
                ->label('Kontak utama')
                ->default(false),
            Toggle::make('is_emergency_contact')
                ->label('Kontak darurat')
                ->default(false),
            Textarea::make('notes')
                ->label('Catatan')
                ->trim()
                ->nullable()
                ->maxLength(1000)
                ->rows(3)
                ->validationMessages([
                    'max' => 'Catatan maksimal 1000 karakter.',
                ]),
        ];
    }

    private function notifyAndThrowValidationException(ValidationException $exception, string $title): never
    {
        $errors = $exception->errors();
        $firstMessage = collect($errors)->flatten()->first();
        $prefixed = [];

        foreach ($errors as $key => $messages) {
            $targetKey = str_starts_with($key, 'mountedActions.') ? $key : "mountedActions.0.data.{$key}";
            $prefixed[$targetKey] = $messages;
        }

        Notification::make()
            ->danger()
            ->title($title)
            ->body(is_string($firstMessage) && $firstMessage !== '' ? $firstMessage : 'Periksa kembali data yang diisikan.')
            ->send();

        throw ValidationException::withMessages($prefixed);
    }

    private static function canManage(): bool
    {
        $user = auth()->user();

        return $user instanceof User && ($user->hasRole('admin') || $user->hasPermission('student.guardian.manage'));
    }
}
