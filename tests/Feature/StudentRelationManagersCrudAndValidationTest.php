<?php

use App\Filament\App\Resources\Students\Pages\EditStudent;
use App\Filament\App\Resources\Students\RelationManagers\StudentDocumentsRelationManager;
use App\Filament\App\Resources\Students\RelationManagers\StudentGuardiansRelationManager;
use App\Filament\App\Resources\Students\RelationManagers\StudentScholarshipsRelationManager;
use App\Models\Role;
use App\Models\Scholarship;
use App\Models\Student;
use App\Models\StudentDocument;
use App\Models\StudentGuardian;
use App\Models\StudentScholarship;
use App\Models\Tenant;
use App\Models\User;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

beforeEach(function (): void {
    $this->seed();
    $this->tenant = Tenant::query()->where('slug', 'development')->firstOrFail();
    $this->admin = User::factory()->create(['tenant_id' => $this->tenant->id]);
    $this->admin->roles()->attach(Role::query()
        ->where('tenant_id', $this->tenant->id)
        ->where('code', 'admin')
        ->value('id'));
    $this->actingAs($this->admin);
    Filament::setCurrentPanel(Filament::getPanel('ssb'));
    Filament::setTenant($this->tenant);
});

test('student edit relation manager tabs use Indonesian labels', function (): void {
    $student = Student::factory()->create(['tenant_id' => $this->tenant->id]);

    expect(StudentGuardiansRelationManager::getTitle($student, EditStudent::class))->toBe('Orang Tua / Wali')
        ->and(StudentDocumentsRelationManager::getTitle($student, EditStudent::class))->toBe('Dokumen')
        ->and(StudentScholarshipsRelationManager::getTitle($student, EditStudent::class))->toBe('Beasiswa');

    Livewire::test(EditStudent::class, ['record' => $student->getRouteKey()])
        ->assertSee('Orang Tua / Wali')
        ->assertSee('Dokumen')
        ->assertSee('Beasiswa')
        ->assertDontSee('>Documents<', false)
        ->assertDontSee('>Scholarships<', false);
});

test('student guardians relation manager validates inputs and handles full CRUD safely', function (): void {
    $student = Student::factory()->create(['tenant_id' => $this->tenant->id]);

    Livewire::test(StudentGuardiansRelationManager::class, [
        'ownerRecord' => $student,
        'pageClass' => EditStudent::class,
    ])
        ->callAction(TestAction::make('createGuardian')->table(), [
            'name' => '',
            'relation' => 'invalid_relation',
            'occupation' => str_repeat('P', 101),
            'phone' => '1234',
            'email' => 'bukan-email',
            'address' => str_repeat('A', 1001),
            'notes' => str_repeat('N', 1001),
        ])
        ->assertHasActionErrors([
            'name' => 'required',
            'relation' => 'in',
            'occupation' => 'max',
            'phone',
            'email' => 'email',
            'address' => 'max',
            'notes' => 'max',
        ]);

    expect($student->guardians()->count())->toBe(0);

    Livewire::test(StudentGuardiansRelationManager::class, [
        'ownerRecord' => $student,
        'pageClass' => EditStudent::class,
    ])
        ->callAction(TestAction::make('createGuardian')->table(), [
            'name' => '  Budi Santoso  ',
            'relation' => 'father',
            'occupation' => 'Karyawan',
            'phone' => '081900011223',
            'email' => '  BUDI@EXAMPLE.TEST  ',
            'address' => 'Jl. Merdeka 10',
            'is_primary_contact' => true,
            'is_emergency_contact' => false,
            'notes' => 'Ayah kandung',
        ])
        ->assertHasNoActionErrors()
        ->assertNotified('Orang tua / wali berhasil ditambahkan')
        ->assertSee('Budi Santoso');

    $guardian = StudentGuardian::query()->where('student_id', $student->id)->firstOrFail();

    expect($guardian->name)->toBe('Budi Santoso')
        ->and($guardian->email)->toBe('budi@example.test')
        ->and($guardian->is_primary_contact)->toBeTrue();

    Livewire::test(StudentGuardiansRelationManager::class, [
        'ownerRecord' => $student,
        'pageClass' => EditStudent::class,
    ])
        ->callAction(TestAction::make('createGuardian')->table(), [
            'name' => 'Kontak Duplikat',
            'relation' => 'mother',
            'phone' => '081234567890',
        ])
        ->assertHasActionErrors(['phone']);

    Livewire::test(StudentGuardiansRelationManager::class, [
        'ownerRecord' => $student,
        'pageClass' => EditStudent::class,
    ])
        ->callAction(TestAction::make('editGuardian')->table($guardian), [
            'name' => 'Budi Santoso Update',
            'relation' => 'guardian',
            'occupation' => 'Wiraswasta',
            'phone' => '081900011224',
            'email' => 'update@example.test',
            'address' => 'Jl. Baru 2',
            'is_primary_contact' => false,
            'is_emergency_contact' => true,
            'notes' => 'Diubah menjadi wali',
        ])
        ->assertHasNoActionErrors()
        ->assertNotified('Orang tua / wali berhasil diperbarui');

    expect($guardian->fresh()->name)->toBe('Budi Santoso Update')
        ->and($guardian->fresh()->relation)->toBe('guardian')
        ->and($guardian->fresh()->is_emergency_contact)->toBeTrue();

    Livewire::test(StudentGuardiansRelationManager::class, [
        'ownerRecord' => $student,
        'pageClass' => EditStudent::class,
    ])
        ->callAction(TestAction::make('deleteGuardian')->table($guardian))
        ->assertNotified('Orang tua / wali berhasil dihapus');

    expect(StudentGuardian::query()->whereKey($guardian->id)->exists())->toBeFalse();
});

test('student documents relation manager validates uploads and handles full CRUD safely', function (): void {
    Storage::fake('s3');

    $student = Student::factory()->create([
        'tenant_id' => $this->tenant->id,
        'nationality' => Student::NATIONALITY_WNI,
    ]);

    Livewire::test(StudentDocumentsRelationManager::class, [
        'ownerRecord' => $student,
        'pageClass' => EditStudent::class,
    ])
        ->callAction(TestAction::make('createDocument')->table(), [
            'document_type' => '',
            'file_path' => null,
        ])
        ->assertHasActionErrors([
            'document_type' => 'required',
            'file_path' => 'required',
        ]);

    Livewire::test(StudentDocumentsRelationManager::class, [
        'ownerRecord' => $student,
        'pageClass' => EditStudent::class,
    ])
        ->callAction(TestAction::make('createDocument')->table(), [
            'document_type' => StudentDocument::TYPE_PASSPORT,
            'file_path' => [UploadedFile::fake()->create('passport.pdf', 10, 'application/pdf')],
        ])
        ->assertHasActionErrors(['document_type']);

    $firstFile = UploadedFile::fake()->create('kk.pdf', 20, 'application/pdf');

    Livewire::test(StudentDocumentsRelationManager::class, [
        'ownerRecord' => $student,
        'pageClass' => EditStudent::class,
    ])
        ->callAction(TestAction::make('createDocument')->table(), [
            'document_type' => StudentDocument::TYPE_FAMILY_CARD,
            'file_path' => [$firstFile],
        ])
        ->assertHasNoActionErrors()
        ->assertNotified('Dokumen berhasil diunggah')
        ->assertSee('kk.pdf');

    $document = StudentDocument::query()
        ->where('student_id', $student->id)
        ->where('document_type', StudentDocument::TYPE_FAMILY_CARD)
        ->firstOrFail();

    $oldPath = $document->file_path;
    Storage::disk('s3')->assertExists($oldPath);

    Livewire::test(StudentDocumentsRelationManager::class, [
        'ownerRecord' => $student,
        'pageClass' => EditStudent::class,
    ])
        ->callAction(TestAction::make('createDocument')->table(), [
            'document_type' => StudentDocument::TYPE_FAMILY_CARD,
            'file_path' => [UploadedFile::fake()->create('kk-dup.pdf', 20, 'application/pdf')],
        ])
        ->assertHasActionErrors(['document_type']);

    $replacementFile = UploadedFile::fake()->create('kk-baru.pdf', 25, 'application/pdf');

    Livewire::test(StudentDocumentsRelationManager::class, [
        'ownerRecord' => $student,
        'pageClass' => EditStudent::class,
    ])
        ->callAction(TestAction::make('editDocument')->table($document))
        ->assertHasNoActionErrors()
        ->assertNotified('Dokumen berhasil diperbarui');

    $document->refresh();

    expect($document->file_path)->toBe($oldPath)
        ->and($document->original_name)->toBe('kk.pdf');

    Livewire::test(StudentDocumentsRelationManager::class, [
        'ownerRecord' => $student,
        'pageClass' => EditStudent::class,
    ])
        ->mountAction(TestAction::make('editDocument')->table($document))
        ->assertFormFieldDisabled('document_type')
        ->fillForm([
            'file_path' => [$replacementFile],
        ])
        ->callMountedAction()
        ->assertHasNoActionErrors()
        ->assertNotified('Dokumen berhasil diperbarui');

    $document->refresh();

    expect($document->file_path)->not->toBe($oldPath)
        ->and($document->original_name)->toBe('kk-baru.pdf');

    Storage::disk('s3')->assertMissing($oldPath);
    Storage::disk('s3')->assertExists($document->file_path);

    Livewire::test(StudentDocumentsRelationManager::class, [
        'ownerRecord' => $student,
        'pageClass' => EditStudent::class,
    ])
        ->callAction(TestAction::make('deleteDocument')->table($document))
        ->assertNotified('Dokumen berhasil dihapus');

    expect(StudentDocument::query()->whereKey($document->id)->exists())->toBeFalse();
    Storage::disk('s3')->assertMissing($document->file_path);
});

test('student scholarships relation manager validates dates, duplicates, and handles full CRUD safely', function (): void {
    $student = Student::factory()->create(['tenant_id' => $this->tenant->id]);
    $scholarship = Scholarship::factory()->create([
        'tenant_id' => $this->tenant->id,
        'name' => 'Beasiswa Prestasi 2026',
        'is_active' => true,
    ]);
    $otherTenant = Tenant::factory()->create();
    $otherScholarship = Scholarship::factory()->create([
        'tenant_id' => $otherTenant->id,
        'is_active' => true,
    ]);

    Livewire::test(StudentScholarshipsRelationManager::class, [
        'ownerRecord' => $student,
        'pageClass' => EditStudent::class,
    ])
        ->callAction(TestAction::make('assignScholarship')->table(), [
            'scholarship_id' => $otherScholarship->id,
            'starts_on' => '2026-06-10',
            'ends_on' => '2026-06-01',
            'notes' => str_repeat('C', 1001),
        ])
        ->assertHasActionErrors([
            'scholarship_id',
            'ends_on' => 'after_or_equal',
            'notes' => 'max',
        ]);

    Livewire::test(StudentScholarshipsRelationManager::class, [
        'ownerRecord' => $student,
        'pageClass' => EditStudent::class,
    ])
        ->callAction(TestAction::make('assignScholarship')->table(), [
            'scholarship_id' => $scholarship->id,
            'starts_on' => '2026-01-01',
            'ends_on' => '2026-12-31',
            'is_active' => true,
            'notes' => '  Penerima awal tahun  ',
        ])
        ->assertHasNoActionErrors()
        ->assertNotified('Beasiswa berhasil ditambahkan')
        ->assertSee('Beasiswa Prestasi 2026');

    $assignment = StudentScholarship::query()->where('student_id', $student->id)->firstOrFail();

    expect($assignment->notes)->toBe('Penerima awal tahun');

    Livewire::test(StudentScholarshipsRelationManager::class, [
        'ownerRecord' => $student,
        'pageClass' => EditStudent::class,
    ])
        ->callAction(TestAction::make('assignScholarship')->table(), [
            'scholarship_id' => $scholarship->id,
            'starts_on' => '2026-06-01',
            'ends_on' => '2026-10-01',
            'is_active' => true,
        ])
        ->assertHasActionErrors(['scholarship_id']);

    $scholarship->update(['is_active' => false]);

    Livewire::test(StudentScholarshipsRelationManager::class, [
        'ownerRecord' => $student,
        'pageClass' => EditStudent::class,
    ])
        ->callAction(TestAction::make('editScholarship')->table($assignment), [
            'scholarship_id' => $scholarship->id,
            'starts_on' => '2026-01-01',
            'ends_on' => '2026-09-30',
            'is_active' => false,
            'notes' => 'Berakhir lebih cepat',
        ])
        ->assertHasNoActionErrors()
        ->assertNotified('Beasiswa berhasil diperbarui');

    $assignment->refresh();

    expect($assignment->ends_on?->toDateString())->toBe('2026-09-30')
        ->and($assignment->is_active)->toBeFalse()
        ->and($assignment->notes)->toBe('Berakhir lebih cepat');

    Livewire::test(StudentScholarshipsRelationManager::class, [
        'ownerRecord' => $student,
        'pageClass' => EditStudent::class,
    ])
        ->callAction(TestAction::make('removeScholarship')->table($assignment))
        ->assertNotified('Beasiswa berhasil dihapus');

    expect(StudentScholarship::query()->whereKey($assignment->id)->exists())->toBeFalse();
});

test('all three student relation managers immediately refresh table HTML after adding records on the same component instance', function (): void {
    Storage::fake('s3');

    $student = Student::factory()->create([
        'tenant_id' => $this->tenant->id,
        'nationality' => Student::NATIONALITY_WNI,
    ]);
    $scholarship = Scholarship::factory()->create([
        'tenant_id' => $this->tenant->id,
        'name' => 'Beasiswa Auto Refresh',
        'is_active' => true,
    ]);

    $guardianComponent = Livewire::test(StudentGuardiansRelationManager::class, [
        'ownerRecord' => $student,
        'pageClass' => EditStudent::class,
    ])->assertDontSee('Wali Langsung Tampil');

    $guardianComponent->callAction(TestAction::make('createGuardian')->table(), [
        'name' => 'Wali Langsung Tampil',
        'relation' => 'father',
        'phone' => '081900099111',
    ])
        ->assertHasNoActionErrors()
        ->assertSee('Wali Langsung Tampil');

    expect($guardianComponent->effects['html'] ?? '')->toContain('Wali Langsung Tampil');

    $documentComponent = Livewire::test(StudentDocumentsRelationManager::class, [
        'ownerRecord' => $student,
        'pageClass' => EditStudent::class,
    ])->assertDontSee('akta-langsung.pdf');

    $documentComponent->callAction(TestAction::make('createDocument')->table(), [
        'document_type' => StudentDocument::TYPE_BIRTH_CERTIFICATE,
        'file_path' => [UploadedFile::fake()->create('akta-langsung.pdf', 15, 'application/pdf')],
    ])
        ->assertHasNoActionErrors()
        ->assertSee('akta-langsung.pdf');

    expect($documentComponent->effects['html'] ?? '')->toContain('akta-langsung.pdf');

    $scholarshipComponent = Livewire::test(StudentScholarshipsRelationManager::class, [
        'ownerRecord' => $student,
        'pageClass' => EditStudent::class,
    ])->assertDontSee('Beasiswa Auto Refresh');

    $scholarshipComponent->callAction(TestAction::make('assignScholarship')->table(), [
        'scholarship_id' => $scholarship->id,
        'starts_on' => '2026-02-01',
        'ends_on' => '2026-12-31',
        'is_active' => true,
    ])
        ->assertHasNoActionErrors()
        ->assertSee('Beasiswa Auto Refresh');

    expect($scholarshipComponent->effects['html'] ?? '')->toContain('Beasiswa Auto Refresh');
});
