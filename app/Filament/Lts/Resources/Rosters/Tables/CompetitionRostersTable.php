<?php

namespace App\Filament\Lts\Resources\Rosters\Tables;

use App\Enums\CompetitionRosterStatus;
use App\Models\CompetitionEntry;
use App\Models\CompetitionRoster;
use App\Models\LtsUser;
use App\Services\CompetitionRosterEligibilityService;
use App\Services\CompetitionRosterService;
use Filament\Actions\Action;
use Filament\Forms\Components\Textarea;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Enums\FiltersLayout;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class CompetitionRostersTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('entry.category.competition.name')->label('Kompetisi')->searchable()->sortable()->wrap(),
                TextColumn::make('entry.category.name')->label('Kelompok usia')->searchable()->sortable(),
                TextColumn::make('entry.participant_label')
                    ->label('Tim - SSB')
                    ->state(fn (CompetitionRoster $record): string => $record->entry->participantLabel())
                    ->wrap(),
                TextColumn::make('student.name')->label('Siswa')->state(fn (CompetitionRoster $record): string => $record->studentName() ?: '—')->searchable()->sortable()->wrap(),
                TextColumn::make('jersey_number')->label('No.')->placeholder('—'),
                TextColumn::make('status')->label('Status')->badge()
                    ->formatStateUsing(fn (CompetitionRosterStatus $state): string => $state->getLabel())
                    ->color(fn (CompetitionRosterStatus $state): string => $state->getColor()),
                TextColumn::make('reviewed_at')->label('Ditinjau')->dateTime('d M Y H:i')->placeholder('—')->toggleable(),
            ])
            ->filters([
                SelectFilter::make('status')->label('Status')->options(CompetitionRosterStatus::class),
                SelectFilter::make('competition')->label('Kompetisi')->relationship('entry.category.competition', 'name')->searchable()->preload(),
                SelectFilter::make('age_group')->label('Kelompok usia')->relationship(
                    'entry.category.ageGroup',
                    'name',
                    modifyQueryUsing: fn (Builder $query): Builder => $query->distinct(),
                )->searchable()->preload(),
                SelectFilter::make('entry')->label('Peserta')->relationship('entry', 'display_name')->getOptionLabelFromRecordUsing(fn (CompetitionEntry $record): string => $record->participantLabel())->searchable()->preload(),
                SelectFilter::make('tenant')->label('Tenant')->relationship('entry.tenant', 'name')->searchable()->preload(),
            ])
            ->filtersLayout(FiltersLayout::AboveContent)
            ->filtersFormColumns(['default' => 1, 'sm' => 2, 'lg' => 3, 'xl' => 5])
            ->recordActions([
                Action::make('verify')->label('Verifikasi')->color('success')->requiresConfirmation()
                    ->schema([Textarea::make('verification_notes')->label('Catatan verifikasi')->rows(3)->maxLength(3000)])
                    ->visible(fn (CompetitionRoster $record): bool => $record->status === CompetitionRosterStatus::Pending
                        && (auth('lts')->user()?->hasPermission('rosters.verify') ?? false))
                    ->action(function (CompetitionRoster $record, array $data, CompetitionRosterService $service): void {
                        $actor = auth('lts')->user();
                        abort_unless($actor instanceof LtsUser, 403);
                        $service->verify($record, $actor, $data['verification_notes'] ?? null);
                    }),
                Action::make('reject')->label('Tolak')->color('danger')->schema([
                    Textarea::make('rejection_reason')->label('Alasan penolakan')->required()->minLength(3)->maxLength(5000)->rows(3),
                ])->visible(fn (CompetitionRoster $record): bool => $record->status === CompetitionRosterStatus::Pending
                    && (auth('lts')->user()?->hasPermission('rosters.verify') ?? false))
                    ->action(function (CompetitionRoster $record, array $data, CompetitionRosterService $service): void {
                        $actor = auth('lts')->user();
                        abort_unless($actor instanceof LtsUser, 403);
                        $service->reject($record, $actor, $data['rejection_reason']);
                    }),
                Action::make('withdraw')->label('Tarik roster')->color('warning')->schema([
                    Textarea::make('withdrawal_reason')->label('Alasan penarikan')->required()->minLength(3)->maxLength(5000)->rows(3),
                ])->visible(fn (CompetitionRoster $record): bool => in_array($record->status, [CompetitionRosterStatus::Pending, CompetitionRosterStatus::Verified], true)
                    && (auth('lts')->user()?->hasPermission('rosters.manage') ?? false))
                    ->action(function (CompetitionRoster $record, array $data, CompetitionRosterService $service): void {
                        $actor = auth('lts')->user();
                        abort_unless($actor instanceof LtsUser, 403);
                        $service->withdraw($record, $actor, $data['withdrawal_reason']);
                    }),
                Action::make('eligibility')->label('Kelayakan')->color('gray')->modalSubmitAction(false)
                    ->visible(fn (): bool => auth('lts')->user()?->hasAnyPermission('rosters.manage', 'rosters.verify') ?? false)
                    ->schema([Textarea::make('eligibility')->label('Hasil pemeriksaan')->disabled()->dehydrated(false)->rows(6)])
                    ->fillForm(function (CompetitionRoster $record, CompetitionRosterEligibilityService $service): array {
                        $result = $service->check($record->entry, $record->student, $record);
                        $category = $record->entry->category;
                        $activeCount = CompetitionRoster::query()
                            ->where('competition_entry_id', $record->competition_entry_id)
                            ->whereIn('status', [CompetitionRosterStatus::Pending, CompetitionRosterStatus::Verified])
                            ->count();
                        $capacity = $category->max_roster_size === null
                            ? $activeCount . ' pemain; tanpa batas yang diatur'
                            : $activeCount . ' dari ' . $category->max_roster_size . ' pemain';
                        $lines = [
                            'Peserta: ' . $record->entry->status->getLabel(),
                            'Siswa: ' . ($record->student->registration_status === 'accepted' && $record->student->player_status === 'active' ? 'aktif' : 'nonaktif'),
                            'Kelompok usia tim: ' . ($category->ageGroup?->name ?? 'belum diatur'),
                            'Asal siswa: ' . ($result->eligible ? 'terdaftar pada roster tim turnamen' : 'tidak terdaftar pada roster tim turnamen'),
                            'Kapasitas roster: ' . $capacity,
                        ];

                        $lines[] = $result->eligible
                            ? 'Pemeriksaan kelayakan: lulus.'
                            : 'Perlu ditinjau: ' . implode(' ', $result->failureMessages());

                        return ['eligibility' => implode("\n", $lines)];
                    }),
            ])
            ->emptyStateHeading('Belum ada roster pemain')
            ->emptyStateDescription('Roster tim turnamen SSB akan tercatat di sini setelah pendaftaran kompetisi diajukan.');
    }
}
