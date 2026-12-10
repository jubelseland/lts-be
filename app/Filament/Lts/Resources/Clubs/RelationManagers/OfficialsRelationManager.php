<?php

namespace App\Filament\Lts\Resources\Clubs\RelationManagers;

use Filament\Actions\CreateAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

class OfficialsRelationManager extends RelationManager
{
    protected static string $relationship = 'officials';

    public function isReadOnly(): bool
    {
        return ! auth('lts')->user()?->hasPermission('clubs.manage');
    }

    public function form(Schema $schema): Schema
    {
        return $schema->components([
            TextInput::make('name')->label('Nama pengurus')->required()->maxLength(180),
            TextInput::make('position')->label('Jabatan')->required()->maxLength(120),
            TextInput::make('email')->label('Email')->email()->maxLength(255),
            TextInput::make('phone')->label('Telepon')->tel()->maxLength(40),
            DatePicker::make('started_at')->label('Mulai menjabat')->native(false),
            DatePicker::make('ended_at')->label('Akhir menjabat')->native(false)
                ->rules(fn (Get $get): array => filled($get('started_at')) ? ['after_or_equal:started_at'] : []),
            Textarea::make('notes')->label('Catatan')->rows(3)->maxLength(2000)->columnSpanFull(),
        ]);
    }

    public function table(Table $table): Table
    {
        return $table->columns([
            TextColumn::make('name')->label('Nama')->searchable()->sortable(),
            TextColumn::make('position')->label('Jabatan')->placeholder('—'),
            TextColumn::make('started_at')->label('Mulai')->date('d M Y'),
            TextColumn::make('ended_at')->label('Selesai')->date('d M Y')->placeholder('Aktif'),
        ])->headerActions([CreateAction::make()])->recordActions([EditAction::make()])
            ->emptyStateHeading('Belum ada pengurus')
            ->emptyStateDescription('Catat pengurus klub beserta masa jabatannya.');
    }
}
