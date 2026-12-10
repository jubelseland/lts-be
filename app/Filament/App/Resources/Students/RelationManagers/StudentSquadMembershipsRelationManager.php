<?php

namespace App\Filament\App\Resources\Students\RelationManagers;

use App\Models\Squad;
use App\Models\Student;
use App\Models\StudentSquadMembership;
use App\Models\User;
use App\Services\SquadMembershipService;
use App\Support\StudentAge;
use App\Support\StudentValueLabel;
use App\Support\TenantTimezone;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Components\Component;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

class StudentSquadMembershipsRelationManager extends RelationManager
{
    protected static string $relationship = 'squadMemberships';

    public static function canViewForRecord(Model $ownerRecord, string $pageClass): bool
    {
        $user = auth()->user();

        return $ownerRecord instanceof Student
            && $user instanceof User
            && (string) $ownerRecord->tenant_id === (string) $user->tenant_id
            && ($user->hasRole('admin') || $user->hasPermission('squad.view'));
    }

    public function form(Schema $schema): Schema
    {
        return $schema->components($this->formSchema());
    }

    public function table(Table $table): Table
    {
        $student = $this->getOwnerRecord();

        return $table
            ->columns([
                TextColumn::make('squad.name')->label('Tim')->searchable(),
                TextColumn::make('squad.ageClass.name')->label('Usia')->badge(),
                TextColumn::make('starts_at')->label('Mulai')->date()->sortable(),
                TextColumn::make('ends_at')->label('Selesai')->date()->sortable(),
                TextColumn::make('status')
                    ->label('Status')
                    ->formatStateUsing(fn (?string $state): ?string => StudentValueLabel::status($state))
                    ->badge()
                    ->color(fn (?string $state): string => StudentValueLabel::statusColor($state)),
                TextColumn::make('source')->label('Sumber')->formatStateUsing(fn (?string $state): ?string => StudentValueLabel::source($state))->badge(),
            ])
            ->modifyQueryUsing(fn (Builder $query): Builder => $query
                ->with(['squad:id,age_class_id,name', 'squad.ageClass:id,name'])
                ->orderByRaw("CASE WHEN status = 'active' THEN 0 ELSE 1 END")
                ->orderByDesc('starts_at')
                ->orderByDesc('id'))
            ->headerActions([
                Action::make('assignSquad')
                    ->label('Tambah Tim')
                    ->schema($this->formSchema())
                    ->visible(fn (): bool => static::canAssign())
                    ->action(function (array $data) use ($student): void {
                        $user = auth()->user();
                        abort_unless($user instanceof User && $student instanceof Student, 403);

                        $squad = Squad::query()
                            ->where('tenant_id', $user->tenant_id)
                            ->whereKey($data['squad_id'])
                            ->firstOrFail();

                        app(SquadMembershipService::class)->assign($user, $student, $squad, $data);
                    }),
            ])
            ->recordActions([
                Action::make('endMembership')
                    ->label('Akhiri')
                    ->color('danger')
                    ->icon(Heroicon::OutlinedXCircle)
                    ->iconButton()
                    ->tooltip('Akhiri keanggotaan')
                    ->schema([
                        DatePicker::make('ends_at')
                            ->label('Tanggal selesai')
                            ->default(fn (): string => TenantTimezone::todayForUser(auth()->user())->toDateString())
                            ->required(),
                    ])
                    ->visible(fn (StudentSquadMembership $record): bool => static::canEnd()
                        && $record->status === StudentSquadMembership::STATUS_ACTIVE)
                    ->action(function (StudentSquadMembership $record, array $data): void {
                        $user = auth()->user();
                        abort_unless($user instanceof User, 403);

                        app(SquadMembershipService::class)->update($user, (string) $record->id, [
                            'ends_at' => $data['ends_at'],
                            'status' => StudentSquadMembership::STATUS_ENDED,
                        ]);
                    }),
            ]);
    }

    /** @return array<int, Component> */
    private function formSchema(): array
    {
        $student = $this->getOwnerRecord();

        return [
            Select::make('squad_id')
                ->label('Tim')
                ->options(fn (): array => $student instanceof Student ? static::availableSquadOptions($student) : [])
                ->searchable()
                ->preload()
                ->required(),
            DatePicker::make('starts_at')
                ->label('Tanggal mulai')
                ->default(fn (): string => TenantTimezone::todayForUser(auth()->user())->toDateString())
                ->required(),
            Textarea::make('notes')
                ->label('Catatan')
                ->rows(3),
        ];
    }

    /** @return array<string, string> */
    public static function availableSquadOptions(Student $student): array
    {
        $user = auth()->user();
        $studentAge = StudentAge::fromBirthDate($student->birth_date);

        if (! $user instanceof User
            || $studentAge === null
            || $student->tenant_id === null
            || (string) $student->tenant_id !== (string) $user->tenant_id) {
            return [];
        }

        return Squad::query()
            ->where('tenant_id', $user->tenant_id)
            ->where('is_active', true)
            ->whereHas('ageClass', fn (Builder $query): Builder => $query
                ->where('is_active', true)
                ->where('age', $studentAge))
            ->whereDoesntHave('memberships', fn (Builder $query): Builder => $query
                ->where('student_id', $student->getKey())
                ->where('status', StudentSquadMembership::STATUS_ACTIVE))
            ->with('ageClass')
            ->orderBy('name')
            ->get()
            ->mapWithKeys(fn (Squad $squad): array => [
                $squad->getKey() => $squad->name . ' - ' . $squad->ageClass?->name,
            ])
            ->all();
    }

    private static function canAssign(): bool
    {
        $user = auth()->user();

        return $user instanceof User && ($user->hasRole('admin') || $user->hasPermission('squad.student.assign'));
    }

    private static function canEnd(): bool
    {
        $user = auth()->user();

        return $user instanceof User && ($user->hasRole('admin') || $user->hasPermission('squad.student.end_membership'));
    }
}
