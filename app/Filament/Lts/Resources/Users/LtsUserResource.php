<?php

namespace App\Filament\Lts\Resources\Users;

use App\Filament\Lts\Resources\LtsResource;
use App\Filament\Lts\Resources\Users\Pages\CreateLtsUser;
use App\Filament\Lts\Resources\Users\Pages\EditLtsUser;
use App\Filament\Lts\Resources\Users\Pages\ListLtsUsers;
use App\Models\LtsRole;
use App\Models\LtsUser;
use App\Support\EmailNormalizer;
use BackedEnum;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Infolists\Components\TextEntry;
use Filament\Resources\Pages\PageRegistration;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;

class LtsUserResource extends LtsResource
{
    protected static ?string $slug = 'users';

    protected static ?string $model = LtsUser::class;

    protected static ?string $viewPermission = 'lts-users.view';

    protected static ?string $managePermission = 'lts-users.manage';

    protected static string | BackedEnum | null $navigationIcon = Heroicon::OutlinedUsers;

    protected static ?int $navigationSort = 1;

    protected static ?string $navigationLabel = 'Pengguna LTS';

    protected static ?string $modelLabel = 'Pengguna LTS';

    protected static ?string $pluralModelLabel = 'Pengguna LTS';

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('Identitas pengguna')
                ->schema([
                    Grid::make(['default' => 1, 'md' => 2])->schema([
                        TextInput::make('name')->label('Nama')->required()->maxLength(150),
                        TextInput::make('email')
                            ->label('Alamat email')
                            ->email()
                            ->required()
                            ->maxLength(150)
                            ->mutateStateForValidationUsing(fn (?string $state): ?string => EmailNormalizer::normalize($state))
                            ->dehydrateStateUsing(fn (?string $state): ?string => EmailNormalizer::normalize($state))
                            ->unique(LtsUser::class, 'email', ignoreRecord: true),
                        TextInput::make('password')
                            ->label('Kata sandi awal')
                            ->password()
                            ->revealable()
                            ->required(fn (string $operation): bool => $operation === 'create')
                            ->minLength(12)
                            ->maxLength(150)
                            ->dehydrated(fn (?string $state): bool => filled($state)),
                        Toggle::make('is_active')->label('Akun aktif')->default(true),
                    ]),
                ])->columnSpanFull(),
            Section::make('Peran LTS')
                ->description('Akses efektif pengguna merupakan gabungan izin dari semua peran yang dipilih.')
                ->schema([
                    Select::make('role_ids')
                        ->label('Peran')
                        ->multiple()
                        ->searchable()
                        ->preload()
                        ->rules(['array'])
                        ->required()
                        ->options(fn (): array => LtsRole::query()->orderBy('name')->pluck('name', 'id')->all()),
                    TextEntry::make('effective_permissions')
                        ->label('Izin efektif')
                        ->state(fn (?LtsUser $record): string => match (true) {
                            ! $record => 'Izin akan mengikuti peran yang dipilih setelah pengguna disimpan.',
                            $record->hasRole('superadmin') => 'Semua izin LTS, termasuk izin katalog masa depan.',
                            $record->permissionNames() === [] => 'Tidak ada izin efektif.',
                            default => implode(', ', $record->permissionNames()),
                        }),
                ])->columnSpanFull(),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('name')->label('Nama')->searchable()->sortable(),
                TextColumn::make('email')->label('Alamat email')->searchable()->sortable(),
                TextColumn::make('roles.name')->label('Peran')->badge()->separator(', '),
                TextColumn::make('is_active')
                    ->label('Status akun')
                    ->formatStateUsing(fn (bool $state): string => $state ? 'Aktif' : 'Nonaktif')
                    ->badge()
                    ->color(fn (bool $state): string => $state ? 'success' : 'gray')
                    ->sortable(),
                TextColumn::make('created_at')->label('Dibuat')->dateTime()->sortable()->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('updated_at')->label('Diperbarui')->dateTime()->sortable()->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                SelectFilter::make('is_active')->label('Status akun')->options(['1' => 'Aktif', '0' => 'Nonaktif']),
            ])
            ->recordActions([
                EditAction::make()->visible(fn (LtsUser $record): bool => static::canEdit($record)),
            ])
            ->defaultSort('name');
    }

    /** @return array<string, PageRegistration> */
    public static function getPages(): array
    {
        return [
            'index' => ListLtsUsers::route('/'),
            'create' => CreateLtsUser::route('/create'),
            'edit' => EditLtsUser::route('/{record}/edit'),
        ];
    }

    public static function canDelete(Model $record): bool
    {
        return false;
    }
}
