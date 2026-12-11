<?php

namespace App\Filament\App\Resources\Squads\RelationManagers;

use App\Actions\Promotion\ExecuteManualSquadPromotion;
use App\Exceptions\ApiException;
use App\Filament\Concerns\RequiresSubscriptionFeature;
use App\Models\Squad;
use App\Models\SquadProgressionRule;
use App\Models\StudentSquadMembership;
use App\Models\User;
use App\Services\SquadProgressionService;
use App\Support\StudentAge;
use App\Support\TenantTimezone;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\Toggle;
use Filament\Forms\Components\ViewField;
use Filament\Notifications\Notification;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Components\Component;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

class ProgressionRulesRelationManager extends RelationManager
{
    use RequiresSubscriptionFeature;

    protected static string $relationship = 'progressionRulesFrom';

    protected static ?string $title = 'Jalur Kenaikan';

    public static function canViewForRecord(Model $ownerRecord, string $pageClass): bool
    {
        $user = auth()->user();

        return static::includedInPlan()
            && $ownerRecord instanceof Squad
            && $user instanceof User
            && (string) $ownerRecord->tenant_id === (string) $user->tenant_id
            && ($user->hasRole('admin') || $user->hasPermission('squad.progression.manage'));
    }

    public function form(Schema $schema): Schema
    {
        return $schema->components($this->formComponents());
    }

    public function table(Table $table): Table
    {
        $fromSquad = $this->getOwnerRecord();

        return $table
            ->columns([
                TextColumn::make('toSquad.name')->label('Tim tujuan'),
                TextColumn::make('toSquad.ageClass.name')
                    ->label('Kelompok usia')
                    ->formatStateUsing(fn (?string $state, SquadProgressionRule $record): string => $record->toSquad?->ageClass?->age !== null
                        ? ($state ?? 'Kelompok usia') . ' (U-' . $record->toSquad->ageClass->age . ')'
                        : ($state ?? '-')),
                TextColumn::make('is_active')
                    ->label('Status')
                    ->formatStateUsing(fn (bool $state): string => $state ? 'Aktif' : 'Nonaktif')
                    ->badge()
                    ->color(fn (bool $state): string => $state ? 'success' : 'gray'),
            ])
            ->modifyQueryUsing(fn (Builder $query): Builder => $query
                ->with(['toSquad:id,age_class_id,name', 'toSquad.ageClass:id,name,age'])
                ->orderByDesc('is_active')
                ->orderByDesc('id'))
            ->headerActions([
                Action::make('addRule')
                    ->label('Tambah jalur kenaikan')
                    ->modalWidth('4xl')
                    ->extraModalWindowAttributes([
                        'class' => 'ssb-add-progression-modal',
                    ])
                    ->schema($this->formComponents())
                    ->visible(fn (): bool => static::canManage() && ! $this->hasActiveProgressionRule($fromSquad))
                    ->action(function (array $data) use ($fromSquad): void {
                        $user = auth()->user();
                        abort_unless($user instanceof User && $fromSquad instanceof Squad, 403);

                        try {
                            app(SquadProgressionService::class)->save($user, $fromSquad, $data);
                        } catch (ApiException $exception) {
                            Notification::make()
                                ->danger()
                                ->title('Gagal menambah jalur kenaikan')
                                ->body($exception->getMessage())
                                ->send();

                            return;
                        }

                        Notification::make()
                            ->success()
                            ->title('Jalur kenaikan berhasil ditambahkan')
                            ->send();
                    }),
            ])
            ->recordActions([
                Action::make('editRule')
                    ->label('Edit')
                    ->icon(Heroicon::OutlinedPencilSquare)
                    ->iconButton()
                    ->tooltip('Edit jalur kenaikan')
                    ->schema($this->formComponents())
                    ->fillForm(fn (SquadProgressionRule $record): array => $record->toArray())
                    ->visible(fn (): bool => static::canManage())
                    ->action(function (SquadProgressionRule $record, array $data) use ($fromSquad): void {
                        $user = auth()->user();
                        abort_unless($user instanceof User && $fromSquad instanceof Squad, 403);

                        try {
                            app(SquadProgressionService::class)->save($user, $fromSquad, $data, $record);
                        } catch (ApiException $exception) {
                            Notification::make()
                                ->danger()
                                ->title('Gagal memperbarui jalur kenaikan')
                                ->body($exception->getMessage())
                                ->send();

                            return;
                        }

                        Notification::make()
                            ->success()
                            ->title('Jalur kenaikan berhasil diperbarui')
                            ->send();
                    }),
                Action::make('manualPromotion')
                    ->label('Kenaikan manual')
                    ->icon(Heroicon::OutlinedArrowUpCircle)
                    ->color('success')
                    ->modalWidth('6xl')
                    ->modalHeading('Kenaikan tim manual')
                    ->modalDescription('Gunakan sebagai backup jika kenaikan otomatis belum memindahkan siswa dari tim asal ke tim tujuan.')
                    ->modalSubmitActionLabel('Pindahkan siswa')
                    ->schema($this->manualPromotionFormComponents())
                    ->requiresConfirmation()
                    ->visible(fn (SquadProgressionRule $record): bool => $record->is_active && static::canPromote())
                    ->action(function (SquadProgressionRule $record, array $data) use ($fromSquad): void {
                        $user = auth()->user();
                        abort_unless($user instanceof User && $fromSquad instanceof Squad, 403);

                        try {
                            $count = app(ExecuteManualSquadPromotion::class)($user, $fromSquad, $record, $data);
                        } catch (ApiException $exception) {
                            Notification::make()
                                ->danger()
                                ->title('Kenaikan manual gagal')
                                ->body($exception->getMessage())
                                ->send();

                            return;
                        }

                        Notification::make()
                            ->success()
                            ->title("Kenaikan manual selesai: {$count} siswa")
                            ->send();
                    }),
                Action::make('deleteRule')
                    ->label('Hapus')
                    ->color('danger')
                    ->icon(Heroicon::OutlinedTrash)
                    ->iconButton()
                    ->tooltip('Hapus jalur kenaikan')
                    ->requiresConfirmation()
                    ->visible(fn (): bool => static::canManage())
                    ->action(function (SquadProgressionRule $record): void {
                        $user = auth()->user();
                        abort_unless($user instanceof User, 403);

                        try {
                            app(SquadProgressionService::class)->delete($user, $record);
                        } catch (ApiException $exception) {
                            Notification::make()
                                ->danger()
                                ->title('Gagal menghapus jalur kenaikan')
                                ->body($exception->getMessage())
                                ->send();

                            return;
                        }

                        Notification::make()
                            ->success()
                            ->title('Jalur kenaikan berhasil dihapus')
                            ->send();
                    }),
            ]);
    }

    /** @return array<int, Component> */
    private function formComponents(): array
    {
        return [
            Select::make('to_squad_id')
                ->label('Tim tujuan')
                ->options(function (): array {
                    $fromSquad = $this->getOwnerRecord();
                    $user = auth()->user();
                    $fromAge = $fromSquad instanceof Squad
                        ? $fromSquad->loadMissing('ageClass')->ageClass?->age
                        : null;

                    if (! $fromSquad instanceof Squad || ! $user instanceof User || $fromAge === null) {
                        return [];
                    }

                    $currentRule = $this->getMountedTableActionRecord();
                    $currentRuleId = $currentRule instanceof SquadProgressionRule
                        ? $currentRule->getKey()
                        : null;
                    $unavailableTargetIds = SquadProgressionRule::query()
                        ->where('tenant_id', $user->tenant_id)
                        ->where('from_squad_id', $fromSquad->getKey())
                        ->where('is_active', true)
                        ->when($currentRuleId !== null, fn (Builder $ruleQuery): Builder => $ruleQuery->where('id', '!=', $currentRuleId))
                        ->pluck('to_squad_id')
                        ->all();

                    if ($currentRuleId === null && $unavailableTargetIds !== []) {
                        return [];
                    }

                    return Squad::query()
                        ->where('tenant_id', $user->tenant_id)
                        ->where('is_active', true)
                        ->whereHas('ageClass', fn (Builder $ageQuery): Builder => $ageQuery->where('age', $fromAge + 1))
                        ->when($unavailableTargetIds !== [], fn (Builder $squadQuery): Builder => $squadQuery->whereNotIn('id', $unavailableTargetIds))
                        ->with('ageClass')
                        ->orderBy('name')
                        ->get()
                        ->mapWithKeys(function (Squad $squad): array {
                            $ageClass = $squad->ageClass;
                            $ageLabel = $ageClass?->name ?? 'Kelompok usia belum diatur';

                            if ($ageClass?->age !== null) {
                                $ageLabel .= ' (U-' . $ageClass->age . ')';
                            }

                            return [$squad->id => $squad->name . ' — ' . $ageLabel];
                        })
                        ->all();
                })
                ->searchable()
                ->preload()
                ->required()
                ->validationMessages([
                    'required' => 'Tim tujuan wajib dipilih.',
                ]),
            Toggle::make('is_active')->label('Aktif')->default(true),
        ];
    }

    private static function canManage(): bool
    {
        $user = auth()->user();

        return $user instanceof User && ($user->hasRole('admin') || $user->hasPermission('squad.progression.manage'));
    }

    private function hasActiveProgressionRule(mixed $fromSquad): bool
    {
        $user = auth()->user();

        if (! $fromSquad instanceof Squad || ! $user instanceof User || $user->tenant_id === null) {
            return false;
        }

        return SquadProgressionRule::query()
            ->where('tenant_id', $user->tenant_id)
            ->where('from_squad_id', $fromSquad->getKey())
            ->where('is_active', true)
            ->exists();
    }

    /** @return array<int, Component> */
    private function manualPromotionFormComponents(): array
    {
        $squad = $this->getOwnerRecord();

        return [
            ViewField::make('student_ids')
                ->label('Siswa yang dinaikkan')
                ->view('filament.forms.components.manual-promotion-students-table', fn (SquadProgressionRule $record): array => [
                    'students' => $squad instanceof Squad ? static::readyStudentRows($squad, $record) : [],
                ])
                ->helperText('Pilih siswa yang belum berhasil dipindahkan oleh proses otomatis.')
                ->required()
                ->validationMessages([
                    'required' => 'Pilih minimal satu siswa untuk dinaikkan.',
                ]),
            DatePicker::make('starts_at')
                ->label('Tanggal efektif')
                ->default(fn (): string => TenantTimezone::todayForUser(auth()->user())->toDateString())
                ->required()
                ->validationMessages([
                    'required' => 'Tanggal efektif wajib diisi.',
                ]),
            Textarea::make('notes')
                ->label('Catatan')
                ->maxLength(500)
                ->rows(3)
                ->validationMessages([
                    'max' => 'Catatan maksimal 500 karakter.',
                ]),
        ];
    }

    /** @return array<int, array{student_id: int|string, student_name: string, age: int, birth_date: string|null}> */
    private static function readyStudentRows(Squad $fromSquad, SquadProgressionRule $rule): array
    {
        $user = auth()->user();

        if (! $user instanceof User || (string) $fromSquad->tenant_id !== (string) $user->tenant_id) {
            return [];
        }

        $targetSquad = Squad::query()
            ->where('tenant_id', $user->tenant_id)
            ->whereKey($rule->to_squad_id)
            ->with('ageClass')
            ->first();
        $targetAge = $targetSquad?->ageClass?->age;

        if ($targetSquad === null || $targetAge === null) {
            return [];
        }

        return StudentSquadMembership::query()
            ->where('tenant_id', $user->tenant_id)
            ->where('squad_id', $fromSquad->getKey())
            ->where('status', StudentSquadMembership::STATUS_ACTIVE)
            ->with('student')
            ->get()
            ->filter(fn (StudentSquadMembership $membership): bool => StudentAge::fromBirthDate($membership->student?->birth_date) === $targetAge)
            ->sortBy(fn (StudentSquadMembership $membership): string => (string) $membership->student?->name)
            ->map(fn (StudentSquadMembership $membership): array => [
                'student_id' => $membership->student_id,
                'student_name' => (string) $membership->student?->name,
                'age' => (int) StudentAge::fromBirthDate($membership->student?->birth_date),
                'birth_date' => $membership->student?->birth_date?->toDateString(),
            ])
            ->values()
            ->all();
    }

    private static function canPromote(): bool
    {
        $user = auth()->user();

        return $user instanceof User && ($user->hasRole('admin') || $user->hasPermission('promotion.execute'));
    }
}
