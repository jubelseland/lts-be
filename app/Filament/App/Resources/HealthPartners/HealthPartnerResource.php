<?php

namespace App\Filament\App\Resources\HealthPartners;

use App\Filament\App\Resources\TenantResource;
use App\Models\HealthPartner;
use BackedEnum;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Illuminate\Database\Eloquent\Builder;
use UnitEnum;

class HealthPartnerResource extends TenantResource
{
    protected static ?string $model = HealthPartner::class;

    protected static string | BackedEnum | null $navigationIcon = Heroicon::OutlinedRectangleStack;

    protected static string | UnitEnum | null $navigationGroup = 'Kesehatan';

    protected static ?string $navigationLabel = 'Mitra Kesehatan';

    protected static ?string $modelLabel = 'Mitra Kesehatan';

    protected static ?string $pluralModelLabel = 'Mitra Kesehatan';

    protected static string $viewPermission = 'health_partner.view';

    protected static ?string $createPermission = 'health_partner.manage';

    protected static ?string $updatePermission = 'health_partner.manage';

    protected static array $formFields = ['name' => 'text', 'facility_type' => 'text', 'phone' => 'text', 'address' => 'textarea', 'operating_hours' => 'textarea', 'is_active' => 'boolean', 'notes' => 'textarea'];

    protected static array $tableFields = ['name' => 'text', 'facility_type' => 'badge', 'phone' => 'text', 'is_active' => 'badge'];

    protected static array $mobileHiddenTableFields = ['phone'];

    protected static array $filters = [];

    public static function shouldRegisterNavigation(): bool
    {
        return false;
    }

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->orderBy('name')->orderBy('id');
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            TextInput::make('name')->label('Nama')->required(),
            Select::make('facility_type')->label('Jenis fasilitas')->options(['hospital' => 'Rumah sakit', 'clinic' => 'Klinik'])->required(),
            TextInput::make('phone')->label('Telepon'),
            Textarea::make('address')->label('Alamat')->rows(3),
            Textarea::make('operating_hours')->label('Jam operasional')->rows(2),
            Toggle::make('is_active')->label('Aktif')->default(true),
            Textarea::make('notes')->label('Catatan')->rows(3),
        ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ManageHealthPartners::route('/'),
        ];
    }
}
