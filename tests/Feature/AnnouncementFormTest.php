<?php

use App\Actions\Announcement\CreateAnnouncement;
use App\Actions\Announcement\PublishAnnouncement;
use App\Filament\App\Resources\Announcements\AnnouncementResource;
use App\Filament\App\Resources\Announcements\Pages\ManageAnnouncements;
use App\Filament\App\Resources\Announcements\Pages\ViewAnnouncement;
use App\Models\Announcement;
use App\Models\Notification;
use App\Models\Permission;
use App\Models\Role;
use App\Models\Student;
use App\Models\Tenant;
use App\Models\User;
use Filament\Facades\Filament;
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
});

function announcementStudent(Tenant $tenant): Student
{
    return User::factory()->asStudent()->create(['tenant_id' => $tenant->id])->student;
}

/** @param array<int, array<string, mixed>> $targets */
function publishedAnnouncement(User $admin, array $targets, string $title = 'Jadwal Latihan'): Announcement
{
    $announcement = app(CreateAnnouncement::class)($admin, [
        'title_id' => $title,
        'content_id' => '<p>Isi awal</p>',
        'targets' => $targets,
    ]);

    return app(PublishAnnouncement::class)($announcement, $admin);
}

/** @return array<int, string> */
function announcementRecipientIds(Announcement $announcement): array
{
    return Notification::query()
        ->where('source_type', Announcement::class)
        ->where('source_id', $announcement->getKey())
        ->pluck('user_id')
        ->sort()
        ->values()
        ->all();
}

test('changing targets of a published announcement changes who receives it', function (): void {
    $first = announcementStudent($this->tenant);
    $second = announcementStudent($this->tenant);
    $announcement = publishedAnnouncement($this->admin, [['target_type' => 'student', 'target_id' => [$first->id]]]);

    expect(announcementRecipientIds($announcement))->toBe([$first->user_id]);

    AnnouncementResource::updateAnnouncement($announcement, [
        'title_id' => 'Jadwal Baru',
        'content_id' => '<p>Isi baru</p>',
        'targets' => [['target_type' => 'student', 'target_id' => [$second->id]]],
    ]);

    $notification = Notification::query()->where('source_id', $announcement->getKey())->sole();

    expect($notification->user_id)->toBe($second->user_id)
        ->and($notification->translated('title'))->toBe('Jadwal Baru')
        ->and($notification->translated('message'))->toContain('Isi baru');
});

test('editing only the text keeps the recipients and their read state', function (): void {
    $student = announcementStudent($this->tenant);
    $announcement = publishedAnnouncement($this->admin, [['target_type' => 'student', 'target_id' => ['__all__']]]);
    $notification = Notification::query()
        ->where('source_id', $announcement->getKey())
        ->where('user_id', $student->user_id)
        ->sole();
    $notification->update(['read_at' => now()]);
    $recipientIds = announcementRecipientIds($announcement);
    announcementStudent($this->tenant);

    AnnouncementResource::updateAnnouncement($announcement, [
        'title_id' => 'Judul Koreksi',
        'content_id' => '<p>Isi awal</p>',
        'targets' => [['target_type' => 'student', 'target_id' => ['__all__']]],
    ]);

    expect(announcementRecipientIds($announcement))->toBe($recipientIds)
        ->and($notification->fresh()->read_at)->not->toBeNull()
        ->and($notification->fresh()->translated('title'))->toBe('Judul Koreksi');
});

test('deleting an announcement removes its notifications', function (): void {
    announcementStudent($this->tenant);
    $announcement = publishedAnnouncement($this->admin, [['target_type' => 'all', 'target_id' => null]]);
    $other = publishedAnnouncement($this->admin, [['target_type' => 'all', 'target_id' => null]], 'Lain');

    $announcement->delete();

    expect(announcementRecipientIds($announcement))->toBe([])
        ->and(announcementRecipientIds($other))->not->toBe([]);
});

test('a role that may only create announcements can create one with targets', function (): void {
    $role = Role::factory()->create(['tenant_id' => $this->tenant->id]);
    $role->permissions()->attach(Permission::query()->whereIn('code', ['announcement.view', 'announcement.create'])->pluck('id'));
    $writer = User::factory()->create(['tenant_id' => $this->tenant->id]);
    $writer->roles()->attach($role);
    $this->actingAs($writer);

    $announcement = app(CreateAnnouncement::class)($writer, [
        'title_id' => 'Dari penulis',
        'content_id' => '<p>Isi</p>',
        'targets' => [['target_type' => 'all', 'target_id' => null]],
    ]);

    expect($announcement->targets)->toHaveCount(1);
});

test('an expired draft cannot be published', function (): void {
    announcementStudent($this->tenant);
    $announcement = app(CreateAnnouncement::class)($this->admin, [
        'title_id' => 'Sudah lewat',
        'content_id' => '<p>Isi</p>',
        'expires_at' => now()->subDay(),
        'targets' => [['target_type' => 'all', 'target_id' => null]],
    ]);

    Livewire::actingAs($this->admin)
        ->test(ManageAnnouncements::class)
        ->callTableAction('publish', $announcement)
        ->assertNotified('Pengumuman belum dipublikasikan');

    expect($announcement->fresh()->status)->toBe('draft')
        ->and(announcementRecipientIds($announcement))->toBe([]);
});

test('blank title and empty content are rejected', function (string $title, string $content, string $field): void {
    Livewire::actingAs($this->admin)
        ->test(ManageAnnouncements::class)
        ->callAction('createAnnouncement', [
            'title_id' => $title,
            'content_id' => $content,
            'targets' => [['target_type' => 'all', 'target_id' => null]],
        ])
        ->assertHasActionErrors([$field]);

    expect(Announcement::query()->where('tenant_id', $this->tenant->id)->count())->toBe(0);
})->with([
    'spaces only title' => ['   ', '<p>Isi</p>', 'title_id'],
    'empty paragraph' => ['Judul', '<p></p>', 'content_id'],
    'spaces only paragraph' => ['Judul', '<p>   </p>', 'content_id'],
]);

test('the view page shows the status and publishes a draft', function (): void {
    $student = announcementStudent($this->tenant);
    $announcement = app(CreateAnnouncement::class)($this->admin, [
        'title_id' => 'Draf',
        'content_id' => '<p>Isi</p>',
        'targets' => [['target_type' => 'student', 'target_id' => [$student->id]]],
    ]);

    Livewire::actingAs($this->admin)
        ->test(ViewAnnouncement::class, ['record' => $announcement->getKey()])
        ->assertSee('belum dikirim ke siapa pun')
        ->assertActionVisible('deleteAnnouncement')
        ->mountAction('publish')
        ->assertMountedActionModalSee('Pengumuman akan dikirim ke 1 pengguna')
        ->callMountedAction()
        ->assertNotified('Pengumuman dipublikasikan')
        ->assertActionHidden('publish')
        ->assertSee('dikirim ke 1 pengguna');

    expect($announcement->fresh()->status)->toBe('published');
});

test('editing without publish permission cannot widen the audience of a published announcement', function (): void {
    announcementStudent($this->tenant);
    $announcement = publishedAnnouncement($this->admin, [['target_type' => 'student', 'target_id' => ['__all__']]]);
    $recipientIds = announcementRecipientIds($announcement);
    $role = Role::factory()->create(['tenant_id' => $this->tenant->id]);
    $role->permissions()->attach(Permission::query()->whereIn('code', ['announcement.view', 'announcement.update'])->pluck('id'));
    $editor = User::factory()->create(['tenant_id' => $this->tenant->id]);
    $editor->roles()->attach($role);

    Livewire::actingAs($editor)
        ->test(ViewAnnouncement::class, ['record' => $announcement->getKey()])
        ->assertActionHidden('publish')
        ->fillForm(['title_id' => 'Koreksi', 'targets' => [['target_type' => 'all', 'target_id' => null]]])
        ->call('save')
        ->assertHasNoFormErrors();

    expect($announcement->fresh()->title_id)->toBe('Koreksi')
        ->and($announcement->targets()->pluck('target_type')->all())->toBe(['student'])
        ->and(announcementRecipientIds($announcement))->toBe($recipientIds);
});
