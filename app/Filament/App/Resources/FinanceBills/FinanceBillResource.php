<?php

namespace App\Filament\App\Resources\FinanceBills;

use App\Actions\Finance\CancelFinanceBill;
use App\Actions\Finance\CreateFinanceBill;
use App\Filament\App\Resources\TenantResource;
use App\Models\AgeClass;
use App\Models\BillType;
use App\Models\FinanceBill;
use App\Models\Squad;
use App\Models\Student;
use App\Models\User;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Component;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use UnitEnum;

/**
 * @extends \App\Filament\App\Resources\TenantResource<FinanceBill>
 */
class FinanceBillResource extends TenantResource
{
    protected static ?string $model = FinanceBill::class;

    protected static string | BackedEnum | null $navigationIcon = Heroicon::OutlinedRectangleStack;

    protected static string | UnitEnum | null $navigationGroup = 'Keuangan';

    protected static ?int $navigationSort = 3;

    protected static ?string $navigationLabel = 'Tagihan Siswa';

    protected static ?string $modelLabel = 'Tagihan Siswa';

    protected static ?string $pluralModelLabel = 'Tagihan Siswa';

    protected static string $viewPermission = 'finance_bill.view';

    protected static ?string $createPermission = 'finance_bill.create';

    protected static ?string $updatePermission = 'finance_bill.update';

    protected static array $formFields = ['student_id' => ['type' => 'relation', 'model' => 'Student', 'display' => 'name'], 'bill_type_id' => ['type' => 'relation', 'model' => 'BillType', 'display' => 'name'], 'title' => 'text', 'original_amount' => 'number', 'discount_amount' => 'number', 'amount_due' => 'number', 'issued_at' => 'datetime', 'due_date' => 'date', 'status' => 'text', 'notes' => 'textarea'];

    protected static array $tableFields = ['student.name' => 'text', 'billType.name' => 'text', 'amount_due' => 'text', 'due_date' => 'date', 'status' => 'badge'];

    protected static array $filters = ['status' => ['draft' => 'Draf', 'issued' => 'Terbit', 'partially_paid' => 'Sebagian dibayar', 'paid' => 'Lunas', 'overdue' => 'Jatuh tempo', 'cancelled' => 'Dibatalkan']];

    public static function table(Table $table): Table
    {
        return parent::table($table)
            ->columns([
                TextColumn::make('student.name')->label('Siswa')->searchable()->sortable(),
                TextColumn::make('billType.name')->label('Jenis tagihan')->searchable()->sortable(),
                TextColumn::make('title')
                    ->label('Judul tagihan')
                    ->formatStateUsing(function (mixed $state, ?FinanceBill $record): string {
                        $title = $record?->title_id;
                        if ($title) {
                            return $title;
                        }

                        if (is_array($state)) {
                            return (string) ($state['id'] ?? $state['en'] ?? '');
                        }

                        if (is_string($state) && str_starts_with(trim($state), '{')) {
                            $decoded = json_decode($state, true);
                            if (is_array($decoded)) {
                                return (string) ($decoded['id'] ?? $decoded['en'] ?? $state);
                            }
                        }

                        return (string) $state;
                    })
                    ->searchable()
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('amount_due')->label('Jumlah tagihan')->formatStateUsing(fn (mixed $state): string => 'Rp' . number_format((float) $state, 0, ',', '.')),
                TextColumn::make('payments_sum_amount_paid')
                    ->label('Sudah dibayar')
                    ->formatStateUsing(fn (mixed $state): string => 'Rp' . number_format((float) $state, 0, ',', '.')),
                TextColumn::make('outstanding_amount')
                    ->label('Sisa tagihan')
                    ->state(fn (FinanceBill $record): float => max((float) $record->amount_due - (float) ($record->payments_sum_amount_paid ?? 0), 0))
                    ->formatStateUsing(fn (mixed $state): string => 'Rp' . number_format((float) $state, 0, ',', '.')),
                TextColumn::make('due_date')->label('Jatuh tempo')->date(),
                TextColumn::make('status')->label('Status')->badge(),
            ])
            ->recordActions([
                Action::make('editDetails')
                    ->label('Edit')
                    ->icon(Heroicon::OutlinedPencilSquare)
                    ->iconButton()
                    ->tooltip('Edit tagihan')
                    ->schema([
                        TextInput::make('title')->label('Judul')->required()->maxLength(200),
                        DatePicker::make('due_date')->label('Jatuh tempo')->nullable(),
                        Textarea::make('notes')->label('Catatan')->rows(3),
                    ])
                    ->fillForm(fn (FinanceBill $record): array => $record->only(['title', 'due_date', 'notes']))
                    ->visible(fn (FinanceBill $record): bool => ! in_array($record->status, ['paid', 'cancelled'], true) && static::canEdit($record))
                    ->action(function (FinanceBill $record, array $data): void {
                        abort_unless(static::canEdit($record), 403);
                        $record->update($data);
                    }),
                Action::make('cancel')
                    ->label('Batalkan')
                    ->color('danger')
                    ->icon(Heroicon::OutlinedXCircle)
                    ->iconButton()
                    ->tooltip('Batalkan tagihan')
                    ->requiresConfirmation()
                    ->visible(fn (FinanceBill $record): bool => ! in_array($record->status, ['paid', 'partially_paid', 'cancelled'], true) && self::canCancel())
                    ->action(function (FinanceBill $record): void {
                        $user = auth()->user();
                        abort_unless($user instanceof User, 403);

                        app(CancelFinanceBill::class)($user, $record);
                        Notification::make()->success()->title('Tagihan dibatalkan')->send();
                    }),
                Action::make('receipt')
                    ->label('Kwitansi')
                    ->icon(Heroicon::OutlinedDocumentText)
                    ->iconButton()
                    ->tooltip('Lihat kwitansi')
                    ->url(fn (FinanceBill $record): string => route('finance-bills.receipt', ['bill' => $record]))
                    ->openUrlInNewTab()
                    ->visible(fn (FinanceBill $record): bool => $record->status === 'paid' && static::canView($record)),
            ]);
    }

    /** @return array<int, Component> */
    public static function createFormComponents(): array
    {
        return [
            Select::make('recipient_type')
                ->label('Penerima tagihan')
                ->options([
                    CreateFinanceBill::TARGET_INDIVIDUAL => 'Satu siswa',
                    CreateFinanceBill::TARGET_ALL => 'Semua siswa',
                    CreateFinanceBill::TARGET_AGE_CLASS => 'Kelompok usia tertentu',
                    CreateFinanceBill::TARGET_SQUAD => 'Kelas tertentu',
                ])
                ->default(CreateFinanceBill::TARGET_INDIVIDUAL)
                ->live()
                ->required(),
            Select::make('student_id')
                ->label('Siswa')
                ->options(fn (): array => Student::query()
                    ->where('tenant_id', self::currentTenantId())
                    ->orderBy('name')
                    ->pluck('name', 'id')
                    ->all())
                ->searchable()
                ->preload()
                ->required(fn (Get $get): bool => $get('recipient_type') === CreateFinanceBill::TARGET_INDIVIDUAL)
                ->visible(fn (Get $get): bool => $get('recipient_type') === CreateFinanceBill::TARGET_INDIVIDUAL),
            Select::make('age_class_id')
                ->label('Kelompok usia')
                ->options(fn (): array => AgeClass::query()
                    ->where('tenant_id', self::currentTenantId())
                    ->where('is_active', true)
                    ->orderBy('age')
                    ->pluck('name', 'id')
                    ->all())
                ->searchable()
                ->preload()
                ->required(fn (Get $get): bool => $get('recipient_type') === CreateFinanceBill::TARGET_AGE_CLASS)
                ->visible(fn (Get $get): bool => $get('recipient_type') === CreateFinanceBill::TARGET_AGE_CLASS),
            Select::make('squad_id')
                ->label('Kelas')
                ->options(fn (): array => Squad::query()
                    ->where('tenant_id', self::currentTenantId())
                    ->where('is_active', true)
                    ->orderBy('name')
                    ->pluck('name', 'id')
                    ->all())
                ->searchable()
                ->preload()
                ->required(fn (Get $get): bool => $get('recipient_type') === CreateFinanceBill::TARGET_SQUAD)
                ->visible(fn (Get $get): bool => $get('recipient_type') === CreateFinanceBill::TARGET_SQUAD),
            Select::make('bill_type_id')
                ->label('Jenis tagihan')
                ->options(fn (): array => BillType::query()
                    ->where('tenant_id', self::currentTenantId())
                    ->orderBy('name')
                    ->pluck('name', 'id')
                    ->all())
                ->searchable()
                ->preload()
                ->required(),
            TextInput::make('title')->label('Judul')->required()->maxLength(200),
            DatePicker::make('due_date')->label('Jatuh tempo')->nullable(),
            Textarea::make('notes')->label('Catatan')->rows(3),
        ];
    }

    public static function getRelations(): array
    {
        return [RelationManagers\PaymentAttemptsRelationManager::class];
    }

    /** @return Builder<FinanceBill> */
    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->withSum('payments', 'amount_paid');
    }

    private static function canCancel(): bool
    {
        $user = auth()->user();

        return $user instanceof User && ($user->hasRole('admin') || $user->hasPermission('finance_bill.cancel'));
    }

    private static function currentTenantId(): ?string
    {
        $user = auth()->user();

        return $user instanceof User ? $user->tenant_id : null;
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ManageFinanceBills::route('/'),
            'view' => Pages\ViewFinanceBill::route('/{record}'),
        ];
    }
}
