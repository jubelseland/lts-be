<?php

namespace App\Filament\App\Resources\Scholarships\RelationManagers;

use App\Models\BillType;
use App\Models\Scholarship;
use App\Models\ScholarshipBillType;
use App\Models\User;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Notifications\Notification;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Components\Component;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

class ScholarshipBillTypesRelationManager extends RelationManager
{
    protected static string $relationship = 'billTypes';

    public static function canViewForRecord(Model $ownerRecord, string $pageClass): bool
    {
        $user = auth()->user();

        return $ownerRecord instanceof Scholarship
            && $user instanceof User
            && (string) $ownerRecord->tenant_id === (string) $user->tenant_id
            && ($user->hasRole('admin') || $user->hasPermission('scholarship.view'));
    }

    public function form(Schema $schema): Schema
    {
        return $schema->components($this->formComponents());
    }

    public function table(Table $table): Table
    {
        return $table
            ->columns([TextColumn::make('name')->label('Jenis tagihan')->searchable()->sortable()])
            ->modifyQueryUsing(fn (Builder $query): Builder => $query->orderBy('name')->orderBy('id'))
            ->headerActions([
                Action::make('attachBillType')
                    ->label('Tambahkan Jenis Tagihan')
                    ->schema($this->formComponents())
                    ->visible(fn (): bool => static::canManage())
                    ->action(function (array $data): void {
                        $user = auth()->user();
                        $scholarship = $this->getOwnerRecord();
                        abort_unless($user instanceof User && $scholarship instanceof Scholarship, 403);
                        abort_unless((string) $scholarship->tenant_id === (string) $user->tenant_id, 404);
                        abort_unless(BillType::query()->where('tenant_id', $user->tenant_id)->whereKey($data['bill_type_id'])->exists(), 404);
                        ScholarshipBillType::query()->firstOrCreate([
                            'tenant_id' => $user->tenant_id,
                            'scholarship_id' => $scholarship->id,
                            'bill_type_id' => $data['bill_type_id'],
                        ], ['created_at' => now()]);
                        Notification::make()->success()->title('Jenis tagihan ditambahkan')->send();
                    }),
            ])
            ->recordActions([
                Action::make('detachBillType')
                    ->label('Lepas')
                    ->color('danger')
                    ->icon(Heroicon::OutlinedXCircle)
                    ->iconButton()
                    ->tooltip('Lepas jenis tagihan')
                    ->requiresConfirmation()
                    ->visible(fn (BillType $record): bool => static::canManage() && (string) $record->tenant_id === (string) auth()->user()?->tenant_id)
                    ->action(function (BillType $record): void {
                        $scholarship = $this->getOwnerRecord();
                        $user = auth()->user();
                        abort_unless($user instanceof User && $scholarship instanceof Scholarship && static::canManage(), 403);
                        abort_unless((string) $scholarship->tenant_id === (string) $user->tenant_id, 404);
                        abort_unless((string) $record->tenant_id === (string) $user->tenant_id, 404);
                        ScholarshipBillType::query()->where('tenant_id', $user->tenant_id)->where('scholarship_id', $scholarship->id)->where('bill_type_id', $record->id)->delete();
                    }),
            ]);
    }

    /** @return array<int, Component> */
    private function formComponents(): array
    {
        return [
            Select::make('bill_type_id')->label('Jenis tagihan')->options(fn (): array => BillType::query()->where('tenant_id', auth()->user()?->tenant_id)->where('is_active', true)->orderBy('name')->pluck('name', 'id')->all())->searchable()->preload()->required(),
        ];
    }

    private static function canManage(): bool
    {
        $user = auth()->user();

        return $user instanceof User && ($user->hasRole('admin') || $user->hasPermission('scholarship.manage'));
    }
}
