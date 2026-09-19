<?php

namespace App\Filament\App\Resources\Students\Tables;

use App\Actions\Student\ReviewStudentRegistration;
use App\Filament\App\Resources\Students\StudentResource;
use App\Models\Student;
use App\Models\User;
use App\Support\StudentPhotoStorage;
use App\Support\StudentValueLabel;
use Filament\Actions\Action;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Notifications\Notification;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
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
                    ->state(fn (Student $record): ?int => $record->birth_date?->age)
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
                    ->sortable(),
                TextColumn::make('player_status')
                    ->label('Status pemain')
                    ->formatStateUsing(fn (?string $state): ?string => StudentValueLabel::playerStatus($state))
                    ->badge()
                    ->sortable(),
            ])
            ->filters([
                StudentResource::dateRangeFilter(),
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
                    ->tooltip(fn (Student $record): string => $record->hasRelatedRecords()
                        ? $record->deletionRestrictionMessage()
                        : 'Hapus siswa')
                    ->disabled(fn (Student $record): bool => ! StudentResource::canDelete($record))
                    ->after(function (Component $livewire): void {
                        $livewire->dispatch('student-summary-updated');
                    })
                    ->visible(fn (Student $record): bool => StudentResource::canManageDelete($record))
                    ->before(function (Student $record, DeleteAction $action): void {
                        if (! $record->hasRelatedRecords()) {
                            return;
                        }

                        Notification::make()
                            ->warning()
                            ->title('Siswa tidak dapat dihapus')
                            ->body($record->deletionRestrictionMessage())
                            ->send();

                        $action->halt();
                    }),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    DeleteBulkAction::make()
                        ->after(function (Component $livewire): void {
                            $livewire->dispatch('student-summary-updated');
                        }),
                ]),
            ]);
    }

    private static function can(string $permission, Student $record): bool
    {
        $user = auth()->user();

        return $user instanceof User
            && (string) $user->tenant_id === (string) $record->tenant_id
            && ($user->hasRole('admin') || $user->hasPermission($permission));
    }
}
