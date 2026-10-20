<?php

namespace App\Filament\App\Resources\CalendarEvents;

use App\Filament\App\Resources\TenantResource;
use App\Models\CalendarEvent;
use App\Models\User;
use App\Services\CalendarEventService;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Component;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use UnitEnum;

class CalendarEventResource extends TenantResource
{
    protected static ?string $model = CalendarEvent::class;

    protected static string | BackedEnum | null $navigationIcon = Heroicon::OutlinedCalendarDays;

    protected static string | UnitEnum | null $navigationGroup = 'Latihan';

    protected static ?int $navigationSort = 2;

    protected static ?string $navigationLabel = 'Kalender';

    protected static ?string $modelLabel = 'Kalender';

    protected static ?string $pluralModelLabel = 'Kalender';

    protected static string $viewPermission = 'calendar.view';

    protected static ?string $createPermission = 'calendar.create';

    protected static ?string $updatePermission = 'calendar.update';

    protected static ?string $deletePermission = 'calendar.delete';

    public static function form(Schema $schema): Schema
    {
        return $schema->components(static::calendarFormComponents());
    }

    /** @return array<int, Component> */
    public static function calendarFormComponents(): array
    {
        return [
            TextInput::make('title')
                ->label('Judul')
                ->required()
                ->maxLength(150),
            Select::make('type')
                ->label('Jenis')
                ->options([
                    CalendarEvent::TYPE_HOLIDAY => 'Libur',
                    CalendarEvent::TYPE_EVENT => 'Kegiatan',
                ])
                ->required()
                ->live()
                ->afterStateUpdated(function (Set $set, ?string $state): void {
                    if ($state === CalendarEvent::TYPE_HOLIDAY) {
                        $set('affects_training', true);
                    }
                }),
            DatePicker::make('start_date')
                ->label('Mulai')
                ->required()
                ->native(false)
                ->helperText('Terisi otomatis dari klik/drag di kalender.'),
            DatePicker::make('end_date')
                ->label('Selesai')
                ->required()
                ->native(false)
                ->afterOrEqual('start_date'),
            Toggle::make('affects_training')
                ->label('Mempengaruhi latihan')
                ->helperText(fn (Get $get): string => $get('type') === CalendarEvent::TYPE_HOLIDAY
                    ? 'Libur biasanya membatalkan sesi latihan di rentang tanggal ini.'
                    : 'Aktifkan jika kegiatan ini membatalkan sesi latihan.')
                ->default(true),
            Textarea::make('notes')
                ->label('Catatan')
                ->rows(3),
        ];
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('title')->label('Judul')->searchable()->sortable(),
                TextColumn::make('type')
                    ->label('Jenis')
                    ->formatStateUsing(fn (?string $state): string => static::typeLabels()[$state] ?? '-')
                    ->badge()
                    ->color(fn (?string $state): string => $state === CalendarEvent::TYPE_HOLIDAY ? 'danger' : 'info'),
                TextColumn::make('start_date')->label('Mulai')->date()->sortable(),
                TextColumn::make('end_date')->label('Selesai')->date()->sortable(),
                TextColumn::make('affects_training')
                    ->label('Blok latihan')
                    ->formatStateUsing(fn (bool $state): string => $state ? 'Ya' : 'Tidak')
                    ->badge()
                    ->color(fn (bool $state): string => $state ? 'danger' : 'gray'),
            ])
            ->filters([
                SelectFilter::make('type')->options([
                    CalendarEvent::TYPE_HOLIDAY => 'Libur',
                    CalendarEvent::TYPE_EVENT => 'Kegiatan',
                ]),
            ])
            ->recordActions([
                Action::make('editEvent')
                    ->label('Edit')
                    ->schema(static::calendarFormComponents())
                    ->fillForm(fn (Model $record): array => $record->only(['title', 'type', 'start_date', 'end_date', 'affects_training', 'notes']))
                    ->visible(fn (Model $record): bool => static::canEdit($record))
                    ->action(function (Model $record, array $data): void {
                        $user = auth()->user();
                        abort_unless($user instanceof User, 403);
                        app(CalendarEventService::class)->update($user, (string) $record->getKey(), $data);
                        Notification::make()->success()->title('Event kalender diperbarui')->send();
                    }),
                DeleteAction::make()->visible(fn (Model $record): bool => static::canDelete($record)),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ManageCalendarEvents::route('/'),
        ];
    }

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()
            ->select([
                'calendar_events.id',
                'calendar_events.tenant_id',
                'calendar_events.title',
                'calendar_events.type',
                'calendar_events.start_date',
                'calendar_events.end_date',
                'calendar_events.affects_training',
                'calendar_events.notes',
            ])
            ->orderBy('calendar_events.start_date')
            ->orderBy('calendar_events.end_date')
            ->orderBy('calendar_events.id');
    }

    /** @return array<string, string> */
    public static function typeLabels(): array
    {
        return [
            CalendarEvent::TYPE_HOLIDAY => 'Libur',
            CalendarEvent::TYPE_EVENT => 'Kegiatan',
        ];
    }

    public static function getWidgets(): array
    {
        return [
            Widgets\CalendarEventCalendarWidget::class,
        ];
    }
}
