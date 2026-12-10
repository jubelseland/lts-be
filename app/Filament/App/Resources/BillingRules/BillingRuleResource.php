<?php

namespace App\Filament\App\Resources\BillingRules;

use App\Filament\App\Resources\TenantResource;
use App\Models\BillingRule;
use BackedEnum;
use Filament\Support\Icons\Heroicon;
use Illuminate\Database\Eloquent\Builder;
use UnitEnum;

class BillingRuleResource extends TenantResource
{
    protected static ?string $model = BillingRule::class;

    protected static string | BackedEnum | null $navigationIcon = Heroicon::OutlinedRectangleStack;

    protected static string | UnitEnum | null $navigationGroup = 'Keuangan';

    protected static ?int $navigationSort = 2;

    protected static ?string $navigationLabel = 'Aturan Tagihan';

    protected static ?string $modelLabel = 'Aturan Tagihan';

    protected static ?string $pluralModelLabel = 'Aturan Tagihan';

    protected static string $viewPermission = 'billing_rule.view';

    protected static ?string $createPermission = 'billing_rule.manage';

    protected static ?string $updatePermission = 'billing_rule.manage';

    protected static array $formFields = ['bill_type_id' => ['type' => 'relation', 'model' => 'App\Models\BillType', 'display' => 'name'], 'age_class_id' => ['type' => 'relation', 'model' => 'App\Models\AgeClass', 'display' => 'name'], 'squad_id' => ['type' => 'relation', 'model' => 'App\Models\Squad', 'display' => 'name'], 'amount' => 'number', 'starts_on' => 'date', 'ends_on' => 'date', 'is_active' => 'boolean'];

    protected static array $tableFields = ['billType.name' => 'text', 'ageClass.name' => 'text', 'squad.name' => 'text', 'amount' => 'text', 'starts_on' => 'date', 'ends_on' => 'date', 'is_active' => 'badge'];

    protected static array $filters = [];

    public static function shouldRegisterNavigation(): bool
    {
        return false;
    }

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()
            ->orderByDesc('is_active')
            ->orderByDesc('starts_on')
            ->orderByDesc('id');
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ManageBillingRules::route('/'),
        ];
    }
}
