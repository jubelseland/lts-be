<?php

namespace App\Filament\App\Resources\Students\RelationManagers;

use App\Models\Scholarship;
use App\Models\Student;
use App\Models\StudentScholarship;
use App\Models\User;
use App\Support\TenantTimezone;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Components\Component;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

class StudentScholarshipsRelationManager extends RelationManager
{
    protected static string $relationship = 'scholarships';

    public static function canViewForRecord(Model $ownerRecord, string $pageClass): bool
    {
        $user = auth()->user();

        return $ownerRecord instanceof Student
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
        $studentId = (string) $this->getOwnerRecord()->getKey();

        return $table
            ->columns([
                TextColumn::make('scholarship.name')->label('Beasiswa')->searchable(),
                TextColumn::make('starts_on')->label('Mulai')->date()->sortable(),
                TextColumn::make('ends_on')->label('Selesai')->date()->sortable(),
                TextColumn::make('is_active')
                    ->label('Status')
                    ->formatStateUsing(fn (bool $state): string => $state ? 'Aktif' : 'Nonaktif')
                    ->badge()
                    ->color(fn (bool $state): string => $state ? 'success' : 'gray'),
            ])
            ->modifyQueryUsing(fn (Builder $query): Builder => $query
                ->with('scholarship:id,name')
                ->orderByDesc('is_active')
                ->orderByDesc('starts_on')
                ->orderByDesc('id'))
            ->headerActions([
                Action::make('assignScholarship')
                    ->label('Tambah Beasiswa')
                    ->schema($this->formComponents())
                    ->visible(fn (): bool => static::canManage())
                    ->action(function (array $data) use ($studentId): void {
                        $user = auth()->user();
                        abort_unless($user instanceof User, 403);
                        abort_unless(Student::query()->where('tenant_id', $user->tenant_id)->whereKey($studentId)->exists(), 404);
                        abort_unless(Scholarship::query()->where('tenant_id', $user->tenant_id)->whereKey($data['scholarship_id'])->exists(), 404);
                        StudentScholarship::query()->create([
                            'tenant_id' => $user->tenant_id,
                            'student_id' => $studentId,
                            ...$data,
                        ]);
                        Notification::make()->success()->title('Beasiswa ditambahkan')->send();
                    }),
            ])
            ->recordActions([
                Action::make('editScholarship')
                    ->label('Edit')
                    ->icon(Heroicon::OutlinedPencilSquare)
                    ->iconButton()
                    ->tooltip('Edit beasiswa')
                    ->schema($this->formComponents())
                    ->fillForm(fn (StudentScholarship $record): array => $record->only(['scholarship_id', 'starts_on', 'ends_on', 'is_active', 'notes']))
                    ->visible(fn (StudentScholarship $record): bool => static::canManage() && (string) $record->tenant_id === (string) auth()->user()?->tenant_id)
                    ->action(function (StudentScholarship $record, array $data): void {
                        $user = auth()->user();
                        abort_unless($user instanceof User && static::canManage(), 403);
                        abort_unless((string) $record->tenant_id === (string) $user->tenant_id, 404);
                        abort_unless(Scholarship::query()->where('tenant_id', $user->tenant_id)->whereKey($data['scholarship_id'])->exists(), 404);
                        $record->update($data);
                    }),
                Action::make('removeScholarship')
                    ->label('Hapus')
                    ->color('danger')
                    ->icon(Heroicon::OutlinedTrash)
                    ->iconButton()
                    ->tooltip('Hapus beasiswa')
                    ->requiresConfirmation()
                    ->visible(fn (StudentScholarship $record): bool => static::canManage() && (string) $record->tenant_id === (string) auth()->user()?->tenant_id)
                    ->action(function (StudentScholarship $record): void {
                        $user = auth()->user();
                        abort_unless($user instanceof User && static::canManage(), 403);
                        abort_unless((string) $record->tenant_id === (string) $user->tenant_id, 404);
                        $record->delete();
                    }),
            ]);
    }

    /** @return array<int, Component> */
    private function formComponents(): array
    {
        return [
            Select::make('scholarship_id')->label('Beasiswa')->options(fn (): array => Scholarship::query()->where('tenant_id', auth()->user()?->tenant_id)->where('is_active', true)->orderBy('name')->pluck('name', 'id')->all())->searchable()->preload()->required(),
            DatePicker::make('starts_on')->label('Mulai')->default(fn (): string => TenantTimezone::todayForUser(auth()->user())->toDateString())->required(),
            DatePicker::make('ends_on')->label('Selesai')->afterOrEqual('starts_on'),
            Toggle::make('is_active')->label('Aktif')->default(true),
            Textarea::make('notes')->label('Catatan')->rows(3),
        ];
    }

    private static function canManage(): bool
    {
        $user = auth()->user();

        return $user instanceof User && ($user->hasRole('admin') || $user->hasPermission('scholarship.manage'));
    }
}
