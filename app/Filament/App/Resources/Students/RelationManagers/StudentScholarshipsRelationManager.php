<?php

namespace App\Filament\App\Resources\Students\RelationManagers;

use App\Filament\Concerns\RequiresSubscriptionFeature;
use App\Models\Scholarship;
use App\Models\Student;
use App\Models\StudentScholarship;
use App\Models\User;
use App\Support\TenantTimezone;
use Closure;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Components\Component;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Exists;

class StudentScholarshipsRelationManager extends RelationManager
{
    use RequiresSubscriptionFeature;

    protected static string $relationship = 'scholarships';

    protected static ?string $title = 'Beasiswa';

    protected static ?string $modelLabel = 'Beasiswa';

    protected static ?string $pluralModelLabel = 'Beasiswa';

    public static function canViewForRecord(Model $ownerRecord, string $pageClass): bool
    {
        $user = auth()->user();

        return static::includedInPlan()
            && $ownerRecord instanceof Student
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
                TextColumn::make('ends_on')->label('Selesai')->date()->sortable()->placeholder('-'),
                TextColumn::make('is_active')
                    ->label('Status')
                    ->formatStateUsing(fn (bool $state): string => $state ? 'Aktif' : 'Nonaktif')
                    ->badge()
                    ->color(fn (bool $state): string => $state ? 'success' : 'gray'),
            ])
            ->modifyQueryUsing(fn (Builder $query): Builder => $query
                ->where('tenant_id', auth()->user()?->tenant_id)
                ->with('scholarship:id,name')
                ->orderByDesc('is_active')
                ->orderByDesc('starts_on')
                ->orderByDesc('id'))
            ->headerActions([
                Action::make('assignScholarship')
                    ->label('Tambah Beasiswa')
                    ->modalHeading('Tambah Beasiswa')
                    ->modalSubmitActionLabel('Simpan')
                    ->modalCancelActionLabel('Batal')
                    ->schema(fn (): array => $this->formComponents())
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

                        Notification::make()
                            ->success()
                            ->title('Beasiswa berhasil ditambahkan')
                            ->send();

                        $this->refreshRelationTable(resetPage: true);
                    }),
            ])
            ->recordActions([
                Action::make('editScholarship')
                    ->label('Ubah')
                    ->icon(Heroicon::OutlinedPencilSquare)
                    ->iconButton()
                    ->tooltip('Ubah beasiswa')
                    ->modalHeading('Ubah Beasiswa')
                    ->modalSubmitActionLabel('Simpan')
                    ->modalCancelActionLabel('Batal')
                    ->schema(fn (StudentScholarship $record): array => $this->formComponents($record))
                    ->fillForm(fn (StudentScholarship $record): array => $record->only(['scholarship_id', 'starts_on', 'ends_on', 'is_active', 'notes']))
                    ->visible(fn (StudentScholarship $record): bool => static::canManage()
                        && (string) $record->tenant_id === (string) auth()->user()?->tenant_id
                        && (string) $record->student_id === $studentId)
                    ->action(function (StudentScholarship $record, array $data): void {
                        $user = auth()->user();
                        abort_unless($user instanceof User && static::canManage(), 403);
                        abort_unless((string) $record->tenant_id === (string) $user->tenant_id, 404);
                        abort_unless(Scholarship::query()->where('tenant_id', $user->tenant_id)->whereKey($data['scholarship_id'])->exists(), 404);

                        $record->update($data);

                        Notification::make()
                            ->success()
                            ->title('Beasiswa berhasil diperbarui')
                            ->send();

                        $this->refreshRelationTable();
                    }),
                Action::make('removeScholarship')
                    ->label('Hapus')
                    ->color('danger')
                    ->icon(Heroicon::OutlinedTrash)
                    ->iconButton()
                    ->tooltip('Hapus beasiswa')
                    ->modalHeading('Hapus Beasiswa')
                    ->requiresConfirmation()
                    ->visible(fn (StudentScholarship $record): bool => static::canManage()
                        && (string) $record->tenant_id === (string) auth()->user()?->tenant_id
                        && (string) $record->student_id === $studentId)
                    ->action(function (StudentScholarship $record): void {
                        $user = auth()->user();
                        abort_unless($user instanceof User && static::canManage(), 403);
                        abort_unless((string) $record->tenant_id === (string) $user->tenant_id, 404);

                        $record->delete();

                        Notification::make()
                            ->success()
                            ->title('Beasiswa berhasil dihapus')
                            ->send();

                        $this->refreshRelationTable();
                    }),
            ]);
    }

    private function refreshRelationTable(bool $resetPage = false): void
    {
        if ($resetPage) {
            $this->resetPage();
        }

        $this->flushCachedTableRecords();
        $this->forceRender();
    }

    /** @return array<int, Component> */
    private function formComponents(?StudentScholarship $editingRecord = null): array
    {
        $student = isset($this->ownerRecord) ? $this->getOwnerRecord() : null;
        $studentId = $student instanceof Student ? (string) $student->getKey() : null;
        $currentScholarshipId = $editingRecord?->scholarship_id;

        return [
            Select::make('scholarship_id')
                ->label('Beasiswa')
                ->options(function () use ($currentScholarshipId): array {
                    $user = auth()->user();

                    if (! $user instanceof User || $user->tenant_id === null) {
                        return [];
                    }

                    return Scholarship::query()
                        ->where('tenant_id', $user->tenant_id)
                        ->where(function (Builder $query) use ($currentScholarshipId): void {
                            $query->where('is_active', true);

                            if (filled($currentScholarshipId)) {
                                $query->orWhereKey($currentScholarshipId);
                            }
                        })
                        ->orderBy('name')
                        ->get(['id', 'name', 'is_active'])
                        ->mapWithKeys(fn (Scholarship $scholarship): array => [
                            $scholarship->id => $scholarship->name . ($scholarship->is_active ? '' : ' [Nonaktif]'),
                        ])
                        ->all();
                })
                ->searchable()
                ->preload()
                ->required()
                ->rules([
                    fn (): Exists => Rule::exists('scholarships', 'id')
                        ->where('tenant_id', auth()->user()?->tenant_id),
                    fn (Get $get): Closure => function (string $attribute, mixed $value, Closure $fail) use ($studentId, $editingRecord, $get): void {
                        $user = auth()->user();
                        $isActive = (bool) ($get('is_active') ?? true);

                        if (! $user instanceof User || $studentId === null || blank($value) || ! $isActive) {
                            return;
                        }

                        $startsOn = $get('starts_on');
                        $endsOn = $get('ends_on');

                        $overlapExists = StudentScholarship::query()
                            ->where('tenant_id', $user->tenant_id)
                            ->where('student_id', $studentId)
                            ->where('scholarship_id', $value)
                            ->where('is_active', true)
                            ->when($editingRecord !== null, fn (Builder $query): Builder => $query->whereKeyNot($editingRecord->getKey()))
                            ->when(filled($endsOn), fn (Builder $query): Builder => $query->whereDate('starts_on', '<=', (string) $endsOn))
                            ->when(filled($startsOn), fn (Builder $query): Builder => $query->where(function (Builder $dateQuery) use ($startsOn): void {
                                $dateQuery->whereNull('ends_on')->orWhereDate('ends_on', '>=', (string) $startsOn);
                            }))
                            ->exists();

                        if ($overlapExists) {
                            $fail('Siswa sudah memiliki beasiswa aktif yang sama pada rentang tanggal tersebut.');
                        }
                    },
                ])
                ->validationMessages([
                    'required' => 'Beasiswa wajib dipilih.',
                    'exists' => 'Beasiswa tidak ditemukan.',
                ]),
            DatePicker::make('starts_on')
                ->label('Mulai')
                ->native(false)
                ->default(fn (): string => TenantTimezone::todayForUser(auth()->user())->toDateString())
                ->helperText('Tagihan belum dibayar yang jatuh temponya dalam masa beasiswa otomatis dipotong.')
                ->required()
                ->validationMessages([
                    'required' => 'Tanggal mulai wajib diisi.',
                    'date' => 'Tanggal mulai harus berupa tanggal yang valid.',
                ]),
            DatePicker::make('ends_on')
                ->label('Selesai')
                ->native(false)
                ->nullable()
                ->afterOrEqual('starts_on')
                ->validationMessages([
                    'date' => 'Tanggal selesai harus berupa tanggal yang valid.',
                    'after_or_equal' => 'Tanggal selesai harus sama dengan atau setelah tanggal mulai.',
                ]),
            Toggle::make('is_active')
                ->label('Aktif')
                ->default(true),
            Textarea::make('notes')
                ->label('Catatan')
                ->trim()
                ->nullable()
                ->maxLength(1000)
                ->rows(3)
                ->validationMessages([
                    'max' => 'Catatan maksimal 1000 karakter.',
                ]),
        ];
    }

    private static function canManage(): bool
    {
        $user = auth()->user();

        return $user instanceof User && ($user->hasRole('admin') || $user->hasPermission('scholarship.manage'));
    }
}
