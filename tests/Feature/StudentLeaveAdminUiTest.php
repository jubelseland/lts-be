<?php

use App\Filament\App\Resources\StudentLeaves\Pages\ManageStudentLeaves;
use App\Filament\App\Resources\StudentLeaves\StudentLeaveResource;
use App\Models\Role;
use App\Models\StudentLeaveRequest;
use App\Models\Tenant;
use App\Models\User;
use App\Support\DocumentStorage;
use Filament\Facades\Filament;
use Filament\Forms\Components\FileUpload;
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
});

test('admin can only view approved student leaves from the table', function (): void {
    Storage::fake('s3');
    $student = User::factory()->asStudent()->create(['tenant_id' => $this->tenant->id]);
    $attachmentPath = 'students/leaves/student-note.pdf';
    Storage::disk('s3')->put($attachmentPath, 'fake document');
    $submittedLeave = StudentLeaveRequest::factory()->create([
        'tenant_id' => $this->tenant->id,
        'student_id' => $student->student->id,
    ]);
    $coachApprovedLeave = StudentLeaveRequest::factory()->coachApproved()->create([
        'tenant_id' => $this->tenant->id,
        'student_id' => $student->student->id,
    ]);
    $approvedLeave = StudentLeaveRequest::factory()->approved()->create([
        'tenant_id' => $this->tenant->id,
        'student_id' => $student->student->id,
        'attachment_path' => $attachmentPath,
    ]);
    $rejectedLeave = StudentLeaveRequest::factory()->rejected()->create([
        'tenant_id' => $this->tenant->id,
        'student_id' => $student->student->id,
    ]);

    Filament::setCurrentPanel(Filament::getPanel('ssb'));

    $component = Livewire::actingAs($this->admin)->test(ManageStudentLeaves::class);

    $component
        ->assertCanSeeTableRecords([$submittedLeave, $coachApprovedLeave, $approvedLeave, $rejectedLeave])
        ->assertSee('Persetujuan')
        ->assertTableActionHidden('view', $submittedLeave)
        ->assertTableActionHidden('view', $coachApprovedLeave)
        ->assertTableActionVisible('view', $approvedLeave)
        ->assertTableActionHidden('view', $rejectedLeave)
        ->assertTableActionHidden('edit', $approvedLeave)
        ->assertTableActionHidden('delete', $approvedLeave)
        ->assertTableActionVisible('viewAttachment', $approvedLeave)
        ->assertTableActionHidden('viewAttachment', $submittedLeave)
        ->assertTableActionDoesNotExist('coachApprove')
        ->assertTableActionDoesNotExist('coachReject')
        ->assertTableActionDoesNotExist('adminApprove')
        ->assertTableActionDoesNotExist('adminReject');

    expect(StudentLeaveResource::canEdit($approvedLeave))->toBeFalse();
});

test('student leave details are read-only and show attachments in the view modal', function (): void {
    Storage::fake('s3');
    $student = User::factory()->asStudent()->create(['tenant_id' => $this->tenant->id]);
    $attachmentPath = 'students/leaves/student-note.pdf';
    Storage::disk('s3')->put($attachmentPath, 'fake document');
    $leave = StudentLeaveRequest::factory()->approved()->create([
        'tenant_id' => $this->tenant->id,
        'student_id' => $student->student->id,
        'attachment_path' => $attachmentPath,
    ]);

    Filament::setCurrentPanel(Filament::getPanel('ssb'));
    $component = Livewire::actingAs($this->admin)->test(ManageStudentLeaves::class);

    $component
        ->assertTableActionVisible('view', $leave)
        ->assertTableActionVisible('viewAttachment', $leave)
        ->assertTableActionShouldOpenUrlInNewTab('viewAttachment', $leave)
        ->assertTableActionHasUrl('viewAttachment', DocumentStorage::temporaryUrl($attachmentPath), $leave)
        ->assertTableActionHidden('edit', $leave)
        ->mountTableAction('view', $leave)
        ->assertMountedActionModalSee(['Alasan', 'Lampiran'])
        ->assertFormFieldDisabled('start_date')
        ->assertFormFieldDisabled('end_date')
        ->assertFormFieldDisabled('reason')
        ->assertFormFieldDisabled('attachment_path')
        ->unmountTableAction();

    expect(StudentLeaveResource::canEdit($leave))->toBeFalse();

    $components = collect(StudentLeaveResource::formComponents())->keyBy(
        static fn (object $component): string => $component->getName(),
    );

    expect($components['attachment_path'])
        ->toBeInstanceOf(FileUpload::class)
        ->and($components['attachment_path']->isOpenable())->toBeTrue()
        ->and($components['attachment_path']->getMaxSize())->toBe(DocumentStorage::MAX_SIZE_KB);

    expect($leave->refresh()->status)->toBe('approved')
        ->and($leave->admin_review_notes)->toBeNull();
});
