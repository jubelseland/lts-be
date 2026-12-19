<?php

namespace App\Filament\App\Resources\Students\Tables;

use App\Actions\Student\ReviewStudentRegistration;
use App\Exceptions\ApiException;
use App\Filament\App\Resources\Students\StudentResource;
use App\Models\Student;
use App\Models\User;
use App\Support\StudentAge;
use App\Support\StudentLoginCredentials;
use App\Support\StudentPhotoStorage;
use App\Support\StudentValueLabel;
use Closure;
use Filament\Actions\Action;
use Filament\Actions\BulkAction;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Notifications\Notification;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Grouping\Group;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Pagination\AbstractCursorPaginator;
use Illuminate\Pagination\AbstractPaginator;
use Illuminate\Support\Collection;
use Illuminate\Support\HtmlString;
use Illuminate\Support\Js;
use Illuminate\Validation\ValidationException;
use Livewire\Component;

class StudentsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->recordUrl(fn (Student $record): ?string => StudentResource::canEdit($record)
                ? StudentResource::getUrl('edit', ['record' => $record])
                : null)
            ->columns([
                TextColumn::make('name')
                    ->label('Nama')
                    ->searchable()
                    ->sortable(),
                TextColumn::make('student_code')
                    ->label('Kode siswa')
                    ->searchable()
                    ->sortable()
                    ->copyable()
                    ->copyMessage('Kode siswa disalin')
                    ->tooltip('Klik untuk menyalin kode siswa'),
                TextColumn::make('squad_name')
                    ->label('Tim')
                    ->state(fn (Student $record): string => $record->squadMemberships
                        ->map(fn ($membership): ?string => $membership->squad?->name)
                        ->filter()
                        ->unique()
                        ->implode(', '))
                    ->placeholder('Belum masuk tim')
                    ->searchable(query: fn (Builder $query, string $search): Builder => $query->whereHas(
                        'squadMemberships',
                        fn (Builder $membershipQuery): Builder => $membershipQuery
                            ->active()
                            ->whereHas('squad', fn (Builder $squadQuery): Builder => $squadQuery->where('name', 'like', "%{$search}%")),
                    )),
                TextColumn::make('requestedSquad.name')
                    ->label('Kelompok usia diminati')
                    ->placeholder('Belum dipilih')
                    ->searchable()
                    ->toggleable(),
                TextColumn::make('user.username')
                    ->label('Username')
                    ->searchable()
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('nisn')
                    ->label('NISN')
                    ->searchable()
                    ->sortable(),
                TextColumn::make('nik')
                    ->label('NIK')
                    ->searchable()
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('birth_date')
                    ->label('Tanggal lahir')
                    ->date()
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('birth_place')
                    ->label('Tempat lahir')
                    ->searchable()
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('age')
                    ->label('Usia')
                    ->state(fn (Student $record): ?int => StudentAge::fromBirthDate($record->birth_date))
                    ->suffix(' tahun'),
                TextColumn::make('religion')
                    ->label('Agama')
                    ->formatStateUsing(fn (?string $state): ?string => StudentValueLabel::religion($state))
                    ->badge()
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('gender')
                    ->label('Jenis kelamin')
                    ->formatStateUsing(fn (?string $state): ?string => StudentValueLabel::gender($state))
                    ->badge()
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('phone')
                    ->label('No. telepon')
                    ->searchable()
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('join_date')
                    ->label('Bergabung')
                    ->date()
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('registration_status')
                    ->label('Status pendaftaran')
                    ->formatStateUsing(fn (?string $state): ?string => StudentValueLabel::registrationStatus($state))
                    ->badge()
                    ->color(fn (?string $state): string => static::registrationStatusColor($state))
                    ->sortable(),
                TextColumn::make('player_status')
                    ->label('Status pemain')
                    ->formatStateUsing(fn (?string $state): ?string => StudentValueLabel::playerStatus($state))
                    ->badge()
                    ->color(fn (?string $state): string => static::playerStatusColor($state))
                    ->sortable(),
            ])
            ->groups([static::ageGroup()])
            ->defaultGroup('age')
            ->groupingSettingsHidden()
            ->filters([
                StudentResource::dateRangeFilter(),
                SelectFilter::make('squad_id')
                    ->label('Tim')
                    ->options(fn (): array => StudentResource::squadOptions())
                    ->searchable()
                    ->query(fn (Builder $query, array $data): Builder => StudentResource::applySquadFilter($query, $data['value'] ?? null)),
                SelectFilter::make('age_group')
                    ->label('Kelompok usia')
                    ->options(fn (): array => StudentResource::ageGroupOptions())
                    ->query(fn (Builder $query, array $data): Builder => StudentResource::applyAgeGroupFilter($query, $data['value'] ?? null)),
                SelectFilter::make('registration_status')
                    ->label('Status pendaftaran')
                    ->options([
                        'submitted' => 'Diajukan',
                        'under_review' => 'Sedang ditinjau',
                        'accepted' => 'Diterima',
                        'rejected' => 'Ditolak',
                        'waitlisted' => 'Daftar tunggu',
                    ]),
                SelectFilter::make('player_status')
                    ->label('Status pemain')
                    ->options([
                        'pending' => 'Menunggu',
                        'active' => 'Aktif',
                        'inactive' => 'Tidak aktif',
                        'alumni' => 'Alumni',
                    ]),
            ])
            ->filtersFormColumns(1)
            ->recordActions([
                EditAction::make()
                    ->label('Edit')
                    ->icon(Heroicon::OutlinedPencilSquare)
                    ->iconButton()
                    ->tooltip('Edit siswa')
                    ->visible(fn (Student $record): bool => StudentResource::canEdit($record))
                    ->after(function (Student $record, Component $livewire): void {
                        $previousPhotoPath = $record->getPrevious()['photo_path'] ?? null;

                        if (filled($previousPhotoPath) && $previousPhotoPath !== $record->photo_path) {
                            StudentPhotoStorage::delete($previousPhotoPath);
                        }

                        $livewire->dispatch('student-summary-updated');
                    }),
                Action::make('review')
                    ->label('Review')
                    ->icon(Heroicon::OutlinedMagnifyingGlass)
                    ->iconButton()
                    ->tooltip('Review pendaftaran')
                    ->color('info')
                    ->visible(fn (Student $record): bool => ($user = auth()->user()) instanceof User
                        && ($user->hasRole('admin') || $user->hasPermission('student.registration.review'))
                        && $record->registration_status === 'submitted')
                    ->action(function (Student $record, Component $livewire): void {
                        $user = auth()->user();
                        abort_unless($user instanceof User && static::can('student.registration.review', $record), 403);
                        app(ReviewStudentRegistration::class)($record, $user, 'review');
                        $livewire->dispatch('student-summary-updated');
                    }),
                Action::make('accept')
                    ->label('Terima')
                    ->icon(Heroicon::OutlinedCheckCircle)
                    ->iconButton()
                    ->tooltip('Terima pendaftaran')
                    ->color('success')
                    ->visible(fn (Student $record): bool => ($user = auth()->user()) instanceof User
                        && ($user->hasRole('admin') || $user->hasPermission('student.registration.accept'))
                        && in_array($record->registration_status, ['submitted', 'under_review'], true))
                    ->action(function (Student $record, Component $livewire): void {
                        $user = auth()->user();
                        abort_unless($user instanceof User && static::can('student.registration.accept', $record), 403);
                        app(ReviewStudentRegistration::class)($record, $user, 'accept');
                        $livewire->dispatch('student-summary-updated');
                    }),
                Action::make('reject')
                    ->label('Tolak')
                    ->icon(Heroicon::OutlinedXCircle)
                    ->iconButton()
                    ->tooltip('Tolak pendaftaran')
                    ->color('danger')
                    ->visible(fn (Student $record): bool => ($user = auth()->user()) instanceof User
                        && ($user->hasRole('admin') || $user->hasPermission('student.registration.reject'))
                        && in_array($record->registration_status, ['submitted', 'under_review'], true))
                    ->action(function (Student $record, Component $livewire): void {
                        $user = auth()->user();
                        abort_unless($user instanceof User && static::can('student.registration.reject', $record), 403);
                        app(ReviewStudentRegistration::class)($record, $user, 'reject');
                        $livewire->dispatch('student-summary-updated');
                    }),
                Action::make('activate')
                    ->label('Aktifkan pemain')
                    ->icon(Heroicon::OutlinedPlayCircle)
                    ->iconButton()
                    ->tooltip('Aktifkan pemain')
                    ->color('success')
                    ->visible(fn (Student $record): bool => $record->registration_status === 'accepted' && $record->player_status !== 'active' && static::can('student.activate', $record))
                    ->action(function (Student $record, Component $livewire): void {
                        abort_unless(static::can('student.activate', $record), 403);
                        $record->update(['player_status' => 'active']);

                        Notification::make()
                            ->success()
                            ->title('Pemain diaktifkan')
                            ->body(StudentLoginCredentials::summary($record))
                            ->persistent()
                            ->send();

                        $livewire->dispatch('student-summary-updated');
                    }),
                Action::make('setInactive')
                    ->label('Set tidak aktif')
                    ->icon(Heroicon::OutlinedPauseCircle)
                    ->iconButton()
                    ->tooltip('Set tidak aktif')
                    ->color('warning')
                    ->visible(fn (Student $record): bool => $record->player_status === 'active' && static::can('student.set_inactive', $record))
                    ->action(function (Student $record, Component $livewire): void {
                        abort_unless(static::can('student.set_inactive', $record), 403);
                        $record->update(['player_status' => 'inactive']);
                        $livewire->dispatch('student-summary-updated');
                    }),
                Action::make('setAlumni')
                    ->label('Set alumni')
                    ->icon(Heroicon::OutlinedAcademicCap)
                    ->iconButton()
                    ->tooltip('Set alumni')
                    ->color('gray')
                    ->requiresConfirmation()
                    ->visible(fn (Student $record): bool => in_array($record->player_status, ['active', 'inactive'], true) && static::can('student.set_alumni', $record))
                    ->action(function (Student $record, Component $livewire): void {
                        abort_unless(static::can('student.set_alumni', $record), 403);
                        $record->update(['player_status' => 'alumni']);
                        $livewire->dispatch('student-summary-updated');
                    }),
                DeleteAction::make()
                    ->icon(Heroicon::OutlinedTrash)
                    ->iconButton()
                    ->tooltip(fn (Student $record): string => static::hasDeletionRestriction($record)
                        ? static::deletionRestrictionMessage($record)
                        : 'Hapus siswa')
                    ->disabled(fn (Student $record): bool => ! StudentResource::canDelete($record))
                    ->after(function (Component $livewire): void {
                        $livewire->dispatch('student-summary-updated');
                    })
                    ->visible(fn (Student $record): bool => StudentResource::canManageDelete($record))
                    ->before(function (Student $record, DeleteAction $action): void {
                        if (StudentResource::canDelete($record)) {
                            return;
                        }

                        Notification::make()
                            ->warning()
                            ->title('Siswa tidak dapat dihapus')
                            ->body(static::deletionRestrictionMessage($record))
                            ->send();

                        $action->halt();
                    }),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    BulkAction::make('reviewRegistrations')
                        ->label('Review pendaftaran terpilih')
                        ->icon(Heroicon::OutlinedMagnifyingGlass)
                        ->color('info')
                        ->action(function (Collection $records, Component $livewire): void {
                            static::applyBulkRegistrationDecision($records, 'review', $livewire);
                        })
                        ->extraAttributes(static::selectionVisibilityAttributes(
                            fn (Student $record): bool => static::isEligibleForBulkDecision($record, 'review'),
                        ))
                        ->deselectRecordsAfterCompletion()
                        ->visible(fn (): bool => static::canBulk('student.registration.review')),
                    BulkAction::make('acceptRegistrations')
                        ->label('Terima pendaftaran terpilih')
                        ->icon(Heroicon::OutlinedCheckCircle)
                        ->color('success')
                        ->requiresConfirmation()
                        ->action(function (Collection $records, Component $livewire): void {
                            static::applyBulkRegistrationDecision($records, 'accept', $livewire);
                        })
                        ->extraAttributes(static::selectionVisibilityAttributes(
                            fn (Student $record): bool => static::isEligibleForBulkDecision($record, 'accept'),
                        ))
                        ->deselectRecordsAfterCompletion()
                        ->visible(fn (): bool => static::canBulk('student.registration.accept')),
                    BulkAction::make('rejectRegistrations')
                        ->label('Tolak pendaftaran terpilih')
                        ->icon(Heroicon::OutlinedXCircle)
                        ->color('danger')
                        ->requiresConfirmation()
                        ->action(function (Collection $records, Component $livewire): void {
                            static::applyBulkRegistrationDecision($records, 'reject', $livewire);
                        })
                        ->extraAttributes(static::selectionVisibilityAttributes(
                            fn (Student $record): bool => static::isEligibleForBulkDecision($record, 'reject'),
                        ))
                        ->deselectRecordsAfterCompletion()
                        ->visible(fn (): bool => static::canBulk('student.registration.reject')),
                    BulkAction::make('activateStudents')
                        ->label('Aktifkan pemain terpilih')
                        ->icon(Heroicon::OutlinedPlayCircle)
                        ->color('success')
                        ->action(function (Collection $records, Component $livewire): void {
                            static::applyBulkPlayerStatus($records, 'active', $livewire);
                        })
                        ->extraAttributes(static::selectionVisibilityAttributes(
                            fn (Student $record): bool => static::isEligibleForBulkPlayerStatus($record, 'active'),
                        ))
                        ->deselectRecordsAfterCompletion()
                        ->visible(fn (): bool => static::canBulk('student.activate')),
                    BulkAction::make('deactivateStudents')
                        ->label('Set tidak aktif terpilih')
                        ->icon(Heroicon::OutlinedPauseCircle)
                        ->color('warning')
                        ->requiresConfirmation()
                        ->action(function (Collection $records, Component $livewire): void {
                            static::applyBulkPlayerStatus($records, 'inactive', $livewire);
                        })
                        ->extraAttributes(static::selectionVisibilityAttributes(
                            fn (Student $record): bool => static::isEligibleForBulkPlayerStatus($record, 'inactive'),
                        ))
                        ->deselectRecordsAfterCompletion()
                        ->visible(fn (): bool => static::canBulk('student.set_inactive')),
                    BulkAction::make('alumniStudents')
                        ->label('Set alumni terpilih')
                        ->icon(Heroicon::OutlinedAcademicCap)
                        ->requiresConfirmation()
                        ->action(function (Collection $records, Component $livewire): void {
                            static::applyBulkPlayerStatus($records, 'alumni', $livewire);
                        })
                        ->extraAttributes(static::selectionVisibilityAttributes(
                            fn (Student $record): bool => static::isEligibleForBulkPlayerStatus($record, 'alumni'),
                        ))
                        ->deselectRecordsAfterCompletion()
                        ->visible(fn (): bool => static::canBulk('student.set_alumni')),
                    BulkAction::make('deleteStudents')
                        ->label('Hapus siswa terpilih')
                        ->color('danger')
                        ->icon(Heroicon::OutlinedTrash)
                        ->requiresConfirmation()
                        ->action(function (Collection $records, Component $livewire): void {
                            static::deleteBulkStudents($records, $livewire);
                        })
                        ->deselectRecordsAfterCompletion()
                        ->visible(fn (): bool => static::canBulkDelete()),
                ]),
            ]);
    }

    private static function canBulk(string $permission): bool
    {
        $user = auth()->user();

        return $user instanceof User && ($user->hasRole('admin') || $user->hasPermission($permission));
    }

    private static function canBulkDelete(): bool
    {
        return static::canBulk('student.update');
    }

    private static function applyBulkPlayerStatus(Collection $records, string $status, Component $livewire): void
    {
        $permission = match ($status) {
            'active' => 'student.activate',
            'inactive' => 'student.set_inactive',
            'alumni' => 'student.set_alumni',
            default => null,
        };

        abort_unless($permission !== null && static::canBulk($permission), 403);

        $students = static::selectedStudents($records);
        $eligibleStudents = $students->filter(
            fn (Student $record): bool => static::isEligibleForBulkPlayerStatus($record, $status)
                && static::can($permission, $record),
        );
        $processed = 0;
        $credentialLines = [];

        foreach ($eligibleStudents as $student) {
            $student->update(['player_status' => $status]);
            $processed++;

            if ($status === 'active') {
                $credentialLines[] = $student->name . ' — ' . StudentLoginCredentials::summary($student);
            }
        }
        $verb = [
            'active' => 'Mengaktifkan',
            'inactive' => 'Menonaktifkan',
            'alumni' => 'Menetapkan alumni untuk',
        ][$status];

        static::sendBulkResult($verb, $processed, $students->count(), $livewire, $credentialLines);
    }

    private static function isEligibleForBulkPlayerStatus(Student $record, string $status): bool
    {
        return match ($status) {
            'active' => $record->registration_status === 'accepted' && $record->player_status !== 'active',
            'inactive' => $record->player_status === 'active',
            'alumni' => in_array($record->player_status, ['active', 'inactive'], true),
            default => false,
        };
    }

    private static function isEligibleForBulkDecision(Student $record, string $decision): bool
    {
        return match ($decision) {
            'review' => $record->registration_status === 'submitted',
            'accept', 'reject' => in_array($record->registration_status, ['submitted', 'under_review'], true),
            default => false,
        };
    }

    private static function applyBulkRegistrationDecision(Collection $records, string $decision, Component $livewire): void
    {
        $permission = match ($decision) {
            'review' => 'student.registration.review',
            'accept' => 'student.registration.accept',
            'reject' => 'student.registration.reject',
            default => null,
        };
        $user = auth()->user();

        abort_unless($permission !== null && $user instanceof User && static::canBulk($permission), 403);

        $students = static::selectedStudents($records);
        $processed = 0;

        foreach ($students as $student) {
            if (! static::isEligibleForBulkDecision($student, $decision) || ! static::can($permission, $student)) {
                continue;
            }

            try {
                app(ReviewStudentRegistration::class)($student, $user, $decision);
                $processed++;
            } catch (ApiException | ValidationException) {
                continue;
            }
        }

        $verb = [
            'review' => 'Mereview',
            'accept' => 'Menerima',
            'reject' => 'Menolak',
        ][$decision];

        static::sendBulkResult($verb, $processed, $students->count(), $livewire);
    }

    /**
     * @param  Closure(Student): bool  $isEligible
     * @return Closure(Component): array<string, string>
     */
    private static function selectionVisibilityAttributes(Closure $isEligible): Closure
    {
        return function (Component $livewire) use ($isEligible): array {
            $tableRecords = $livewire->getTableRecords();
            $currentRecords = $tableRecords instanceof AbstractPaginator || $tableRecords instanceof AbstractCursorPaginator
                ? $tableRecords->getCollection()
                : collect($tableRecords);
            $eligibleKeys = $currentRecords
                ->filter(fn (mixed $record): bool => $record instanceof Student && $isEligible($record))
                ->map(fn (Student $record): string => (string) $record->getKey())
                ->values();

            return [
                'x-show' => 'isTrackingDeselectedRecords || ' . Js::from($eligibleKeys) . '.some((key) => isRecordSelected(key))',
            ];
        };
    }

    private static function deleteBulkStudents(Collection $records, Component $livewire): void
    {
        abort_unless(static::canBulkDelete(), 403);

        $students = static::selectedStudents($records);
        $deletableStudents = $students->filter(
            fn (Student $record): bool => StudentResource::canManageDelete($record),
        );
        $blockedStudents = $deletableStudents->filter(
            fn (Student $record): bool => static::hasDeletionRestriction($record),
        );
        $deletedStudents = $deletableStudents->reject(
            fn (Student $record): bool => static::hasDeletionRestriction($record),
        );

        $deletedStudents->each(fn (Student $record): mixed => $record->delete());

        $deletedCount = $deletedStudents->count();
        $blockedCount = $blockedStudents->count();
        $notification = Notification::make()
            ->title("Menghapus {$deletedCount} dari {$students->count()} siswa")
            ->body($blockedCount > 0 ? "{$blockedCount} siswa tidak dapat dihapus." : null);

        if ($deletedCount > 0) {
            $notification->success()->send();
            $livewire->dispatch('student-summary-updated');

            return;
        }

        $notification->warning()->send();
    }

    /** @param  list<string>  $detailLines */
    private static function sendBulkResult(string $verb, int $processed, int $total, Component $livewire, array $detailLines = []): void
    {
        $skipped = max($total - $processed, 0);
        $bodyLines = array_map(e(...), $detailLines);

        if ($skipped > 0) {
            $bodyLines[] = e("{$skipped} siswa dilewati karena status atau izin tidak sesuai.");
        }

        $notification = Notification::make()
            ->title("{$verb} {$processed} dari {$total} siswa")
            ->body($bodyLines === [] ? null : new HtmlString(implode('<br>', $bodyLines)));

        if ($processed > 0) {
            if ($detailLines !== []) {
                $notification->persistent();
            }

            $notification->success()->send();
            $livewire->dispatch('student-summary-updated');

            return;
        }

        $notification->warning()->send();
    }

    /** @return Collection<int, Student> */
    private static function selectedStudents(Collection $records): Collection
    {
        return $records->filter(fn (mixed $record): bool => $record instanceof Student);
    }

    private static function hasDeletionRestriction(Student $record): bool
    {
        return $record->hasRelatedRecords() || static::isCurrentUserStudent($record);
    }

    private static function isCurrentUserStudent(Student $record): bool
    {
        $user = auth()->user();

        return $user instanceof User
            && $record->user_id !== null
            && (string) $record->user_id === (string) $user->getKey();
    }

    private static function deletionRestrictionMessage(Student $record): string
    {
        if (static::isCurrentUserStudent($record)) {
            return 'Akun yang sedang login tidak dapat dihapus.';
        }

        return $record->deletionRestrictionMessage();
    }

    private static function can(string $permission, Student $record): bool
    {
        $user = auth()->user();

        return $user instanceof User
            && (string) $user->tenant_id === (string) $record->tenant_id
            && ($user->hasRole('admin') || $user->hasPermission($permission));
    }

    private static function ageGroup(): Group
    {
        return Group::make('age')
            ->label('Kelompok usia')
            ->collapsible()
            ->titlePrefixedWithLabel(false)
            ->getTitleFromRecordUsing(fn (Student $record): string => $record->birth_date === null
                ? 'Usia belum diisi'
                : 'Usia ' . StudentAge::fromBirthDate($record->birth_date) . ' tahun')
            ->getKeyFromRecordUsing(fn (Student $record): string => $record->birth_date === null
                ? 'unknown'
                : (string) StudentAge::fromBirthDate($record->birth_date))
            ->scopeQueryByKeyUsing(function (Builder $query, ?string $key): Builder {
                if ($key === 'unknown') {
                    return $query->whereNull('students.birth_date');
                }

                if (! is_numeric($key) || (int) $key < 0) {
                    return $query->whereRaw('1 = 0');
                }

                $age = (int) $key;
                $birthDateRange = StudentAge::birthDateRangeForAge($age);

                return $query->whereBetween('students.birth_date', [$birthDateRange['from'], $birthDateRange['to']]);
            })
            ->orderQueryUsing(fn (Builder $query, string $direction): Builder => $query
                ->reorder()
                ->orderBy('students.birth_date', $direction === 'asc' ? 'desc' : 'asc')
                ->orderByDesc('students.created_at')
                ->orderByDesc('students.id'));
    }

    private static function registrationStatusColor(?string $status): string
    {
        return match ($status) {
            'accepted' => 'success',
            'rejected' => 'danger',
            'under_review' => 'info',
            'submitted', 'waitlisted' => 'warning',
            default => 'gray',
        };
    }

    private static function playerStatusColor(?string $status): string
    {
        return match ($status) {
            'active' => 'success',
            'pending' => 'warning',
            'alumni' => 'info',
            default => 'gray',
        };
    }
}
