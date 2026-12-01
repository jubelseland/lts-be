<?php

namespace App\Filament\Platform\Resources;

use App\Models\PlatformUser;
use App\Support\EmailNormalizer;
use BackedEnum;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Component;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;
use UnitEnum;

/** @template TModel of Model */
abstract class PlatformResource extends Resource
{
    protected static string | BackedEnum | null $navigationIcon = Heroicon::OutlinedRectangleStack;

    protected static string | UnitEnum | null $navigationGroup = 'Operasional Platform';

    /** @var array<string, string> */
    protected static array $formFields = [];

    /** @var array<string, string> */
    protected static array $tableFields = [];

    /** @var array<int, string> */
    protected static array $mobileHiddenTableFields = [];

    public static function form(Schema $schema): Schema
    {
        return $schema->components(array_map(
            fn (string $type, string $name): Component => static::makeFormComponent($name, $type),
            static::$formFields,
            array_keys(static::$formFields),
        ));
    }

    public static function table(Table $table): Table
    {
        $columns = [];

        foreach (static::$tableFields as $name => $type) {
            $column = TextColumn::make($name)
                ->label(str($name)->replace('_', ' ')->headline()->toString())
                ->searchable()
                ->sortable();

            if ($type === 'datetime') {
                $column->dateTime();
            }

            if ($type === 'badge') {
                $column->badge();
            }

            if (in_array($name, static::$mobileHiddenTableFields, true)) {
                $column->toggleable(isToggledHiddenByDefault: true);
            }

            $columns[] = $column;
        }

        return $table
            ->columns($columns)
            ->recordActions([
                EditAction::make(),
                DeleteAction::make(),
            ]);
    }

    public static function canViewAny(): bool
    {
        return auth('platform')->user() instanceof PlatformUser
            && auth('platform')->user()->is_active;
    }

    public static function canCreate(): bool
    {
        return static::canViewAny();
    }

    public static function canEdit(Model $record): bool
    {
        return static::canViewAny();
    }

    public static function canDelete(Model $record): bool
    {
        return static::canViewAny();
    }

    protected static function makeFormComponent(string $name, string $type): Component
    {
        $label = str($name)->replace('_', ' ')->headline()->toString();

        $component = match ($type) {
            'boolean' => Toggle::make($name)->label($label),
            'datetime' => DateTimePicker::make($name)->label($label),
            'textarea' => Textarea::make($name)->label($label)->rows(3),
            'password' => TextInput::make($name)->label($label)->password()->required(fn (string $operation): bool => $operation === 'create')->dehydrated(fn (?string $state): bool => filled($state)),
            default => TextInput::make($name)->label($label),
        };

        if (static::$model === PlatformUser::class && $name === 'email' && $component instanceof TextInput) {
            $component
                ->email()
                ->required()
                ->maxLength(150)
                ->mutateStateForValidationUsing(fn (?string $state): ?string => EmailNormalizer::normalize($state))
                ->dehydrateStateUsing(fn (?string $state): ?string => EmailNormalizer::normalize($state));
        }

        return $component;
    }
}
