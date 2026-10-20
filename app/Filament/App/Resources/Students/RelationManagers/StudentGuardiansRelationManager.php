<?php

namespace App\Filament\App\Resources\Students\RelationManagers;

use App\Models\Student;
use App\Models\StudentGuardian;
use App\Models\User;
use App\Services\StudentGuardianService;
use App\Support\StudentValueLabel;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Components\Component;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

class StudentGuardiansRelationManager extends RelationManager
{
    protected static string $relationship = 'guardians';

    protected static ?string $title = 'Orang Tua / Wali';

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
                TextColumn::make('occupation')->label('Pekerjaan'),
                TextColumn::make('phone')->label('Telepon'),
                TextColumn::make('email')->label('Email'),
                TextColumn::make('address')->label('Alamat')->wrap(),
                IconColumn::make('is_primary_contact')->label('Kontak utama')->boolean(),
            ])
            ->modifyQueryUsing(fn (Builder $query): Builder => $query
                ->orderByDesc('is_primary_contact')
                ->orderByDesc('created_at')
                ->orderByDesc('id'))
            ->headerActions([
                Action::make('createGuardian')
                    ->label('Tambah Orang Tua / Wali')
                    ->schema($this->formComponents())
                    ->visible(fn (): bool => static::canManage())
                    ->action(function (array $data) use ($studentId): void {
                        $user = auth()->user();
                        abort_unless($user instanceof User, 403);

                        app(StudentGuardianService::class)->createForAdmin($user, [
                            'student_id' => $studentId,
                            ...$data,
                        ]);
                    }),
            ])
            ->recordActions([
                Action::make('editGuardian')
                    ->label('Edit')
                    ->icon(Heroicon::OutlinedPencilSquare)
                    ->iconButton()
                    ->tooltip('Edit wali')
                    ->schema($this->formComponents())
                    ->fillForm(fn (StudentGuardian $record): array => $record->toArray())
                    ->visible(fn (): bool => static::canManage())
                    ->action(function (StudentGuardian $record, array $data): void {
                        $user = auth()->user();
                        abort_unless($user instanceof User, 403);

                        app(StudentGuardianService::class)->updateForAdmin($user, (string) $record->id, $data);
                    }),
                Action::make('deleteGuardian')
                    ->label('Hapus')
                    ->color('danger')
                    ->icon(Heroicon::OutlinedTrash)
                    ->iconButton()
                    ->tooltip('Hapus wali')
                    ->requiresConfirmation()
                    ->visible(fn (): bool => static::canManage())
                    ->action(function (StudentGuardian $record): void {
                        $user = auth()->user();
                        abort_unless($user instanceof User, 403);

                        app(StudentGuardianService::class)->deleteForAdmin($user, (string) $record->id);
                    }),
            ]);
    }

    /** @return array<int, Component> */
    private function formComponents(): array
    {
        return [
            TextInput::make('name')->label('Nama orang tua / wali')->required(),
            Select::make('relation')->label('Hubungan')->options([
                'father' => 'Ayah',
                'mother' => 'Ibu',
                'guardian' => 'Wali',
                'other' => 'Lainnya',
            ])->required(),
            TextInput::make('occupation')->label('Pekerjaan')->maxLength(100),
            TextInput::make('phone')->label('Telepon'),
            TextInput::make('email')->label('Email')->email(),
            Textarea::make('address')->label('Alamat')->rows(3),
            Toggle::make('is_primary_contact')->label('Kontak utama'),
            Toggle::make('is_emergency_contact')->label('Kontak darurat'),
            Textarea::make('notes')->label('Catatan')->rows(3),
        ];
    }

    private static function canManage(): bool
    {
        $user = auth()->user();

        return $user instanceof User && ($user->hasRole('admin') || $user->hasPermission('student.guardian.manage'));
    }
}
