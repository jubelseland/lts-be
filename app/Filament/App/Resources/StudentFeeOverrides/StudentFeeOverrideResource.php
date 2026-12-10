<?php

namespace App\Filament\App\Resources\StudentFeeOverrides;

use App\Filament\App\Resources\TenantResource;
use App\Models\StudentFeeOverride;
use BackedEnum;
use Filament\Support\Icons\Heroicon;
use Illuminate\Database\Eloquent\Builder;
use UnitEnum;

class StudentFeeOverrideResource extends TenantResource
{
    protected static ?string $model = StudentFeeOverride::class;

    protected static string | BackedEnum | null $navigationIcon = Heroicon::OutlinedRectangleStack;

    protected static string | UnitEnum | null $navigationGroup = 'Keuangan';

    protected static ?int $navigationSort = 3;

    protected static ?string $navigationLabel = 'Override Tagihan Siswa';

    protected static ?string $modelLabel = 'Override Tagihan Siswa';

    protected static ?string $pluralModelLabel = 'Override Tagihan Siswa';

    protected static string $viewPermission = 'fee_override.view';

    protected static ?string $createPermission = 'fee_override.manage';

    protected static ?string $updatePermission = 'fee_override.manage';

    protected static array $formFields = ['student_id' => ['type' => 'relation', 'model' => 'App\Models\Student', 'display' => 'name'], 'bill_type_id' => ['type' => 'relation', 'model' => 'App\Models\BillType', 'display' => 'name'], 'amount' => ['type' => 'number', 'label' => 'Nominal khusus (opsional)'], 'due_day' => ['type' => 'number', 'label' => 'Tanggal jatuh tempo khusus (opsional)'], 'starts_on' => 'date', 'ends_on' => 'date', 'is_active' => 'boolean'];

    protected static array $tableFields = ['student.name' => 'text', 'billType.name' => 'text', 'amount' => 'text', 'due_day' => 'text', 'starts_on' => 'date', 'ends_on' => 'date', 'is_active' => 'badge'];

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
            'index' => Pages\ManageStudentFeeOverrides::route('/'),
        ];
    }
}
