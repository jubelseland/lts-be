<?php

use App\Actions\Announcement\CreateAnnouncement;
use App\Filament\App\Resources\Announcements\AnnouncementResource;
use App\Filament\App\Resources\Announcements\Pages\ManageAnnouncements;
use App\Filament\App\Resources\Announcements\Pages\ViewAnnouncement;
use App\Models\Announcement;
use App\Models\Role;
use App\Models\Tenant;
use App\Models\User;
use App\Support\ImageStorage;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\RichEditor;
use Illuminate\Support\Carbon;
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
});

test('announcement creation always saves as draft', function (): void {
    expect(AnnouncementResource::getRelations())->toBe([]);

    $announcement = app(CreateAnnouncement::class)($this->admin, [
        'status' => 'published',
        'title_id' => 'Judul Pengumuman',
        'content_id' => 'Isi Pengumuman',
        'targets' => [['target_type' => 'all']],
    ]);

    expect($announcement->status)->toBe('draft')
        ->and($announcement->published_at)->toBeNull();
});

test('view page provides an edit action with all announcement form data', function (): void {
    $announcement = Announcement::factory()->create([
        'tenant_id' => $this->tenant->id,
        'created_by' => $this->admin->id,
        'title' => ['id' => 'Judul Indonesia', 'en' => 'English Title'],
        'content' => ['id' => 'Konten Indonesia', 'en' => 'English Content'],
        'expires_at' => now()->addDay(),
    ]);
    $announcement->targets()->create([
        'tenant_id' => $this->tenant->id,
        'target_type' => 'all',
        'target_id' => null,
        'created_at' => now(),
    ]);

    Livewire::actingAs($this->admin)
        ->test(ViewAnnouncement::class, ['record' => $announcement->id])
        ->assertSet('data.title_id', 'Judul Indonesia')
        ->assertSet('data.content_id', fn (mixed $content): bool => filled($content))
        ->assertSet('data.targets', fn (array $targets): bool => array_values($targets) === [['target_type' => 'all', 'target_id' => null]]);
});

test('announcement can be edited from view and deleted from table', function (): void {
    $announcement = Announcement::factory()->create([
        'tenant_id' => $this->tenant->id,
        'created_by' => $this->admin->id,
    ]);

    Livewire::actingAs($this->admin)
        ->test(ViewAnnouncement::class, ['record' => $announcement->id])
        ->fillForm([
            'title_id' => 'Judul Diperbarui',
            'content_id' => 'Konten Diperbarui',
            'expires_at' => now($this->tenant->settings?->timezone ?: 'Asia/Jakarta')->addDay()->startOfDay()->addHour()->format('Y-m-d H:i'),
            'targets' => [['target_type' => 'all', 'target_id' => null]],
        ])
        ->call('save')
        ->assertHasNoFormErrors()
        ->assertNotified();

    expect($announcement->fresh()->title_id)->toBe('Judul Diperbarui')
        ->and($announcement->fresh()->content_id)->toContain('Konten Diperbarui');

    Livewire::actingAs($this->admin)
        ->test(ManageAnnouncements::class)
        ->tap(function ($test) use ($announcement): void {
            expect($test->instance()->getTable()->getRecordUrl($announcement))->toBeNull();
        })
        ->assertTableActionDoesNotExist('viewAttachment')
        ->assertTableActionVisible('deleteAnnouncement', $announcement)
        ->callAction(TestAction::make('deleteAnnouncement')->table($announcement))
        ->assertNotified();

    expect(Announcement::query()->find($announcement->id))->toBeNull();
});

test('clearing an announcement image from the view form removes it from s3', function (): void {
    Storage::fake('s3');
    $attachmentPath = 'announcements/attachments/existing.webp';
    Storage::disk('s3')->put($attachmentPath, 'existing attachment');
    $announcement = Announcement::factory()->create([
        'tenant_id' => $this->tenant->id,
        'created_by' => $this->admin->id,
        'attachment_path' => $attachmentPath,
    ]);

    Livewire::actingAs($this->admin)
        ->test(ViewAnnouncement::class, ['record' => $announcement->id])
        ->fillForm([
            'title_id' => $announcement->title_id,
            'content_id' => $announcement->content_id,
            'attachment_path' => [],
            'targets' => [],
        ])
        ->call('save')
        ->assertHasNoFormErrors();

    Storage::disk('s3')->assertMissing($attachmentPath);
    expect($announcement->fresh()->attachment_path)->toBeNull();
});

test('announcement expiry starts tomorrow in the tenant timezone', function (): void {
    Carbon::setTestNow(Carbon::parse('2026-09-10 12:00:00', 'UTC'));

    $expiresAt = collect(AnnouncementResource::announcementFormComponents())
        ->first(fn (object $component): bool => $component->getName() === 'expires_at');

    expect($expiresAt->getMinDate())->toBe('2026-09-11 00:00');

    Carbon::setTestNow();
});

test('create announcement form hides status input and table shows indonesian status badges', function (): void {
    $createComponents = collect(AnnouncementResource::announcementFormComponents(isCreate: true));
    expect($createComponents->first(fn (object $c): bool => $c->getName() === 'status'))->toBeNull();

    $viewComponents = collect(AnnouncementResource::announcementFormComponents(isCreate: false));
    expect($viewComponents->first(fn (object $c): bool => $c->getName() === 'status'))->not->toBeNull()
        ->and($viewComponents->first(fn (object $c): bool => $c->getName() === 'content_id'))->toBeInstanceOf(RichEditor::class)
        ->and($viewComponents->first(fn (object $c): bool => $c->getName() === 'attachment_path'))
        ->toBeInstanceOf(FileUpload::class)
        ->and($viewComponents->first(fn (object $c): bool => $c->getName() === 'attachment_path')->getAcceptedFileTypes())
        ->toBe(ImageStorage::acceptedMimeTypes())
        ->and($viewComponents->first(fn (object $c): bool => $c->getName() === 'attachment_path')->getMaxSize())
        ->toBe(ImageStorage::MAX_SIZE_KB);

    $draftAnnouncement = Announcement::factory()->create([
        'tenant_id' => $this->tenant->id,
        'created_by' => $this->admin->id,
        'status' => 'draft',
    ]);
    $publishedAnnouncement = Announcement::factory()->create([
        'tenant_id' => $this->tenant->id,
        'created_by' => $this->admin->id,
        'status' => 'published',
    ]);

    Livewire::actingAs($this->admin)
        ->test(ManageAnnouncements::class)
        ->callAction('createAnnouncement', [
            'title_id' => 'Pengumuman Tanpa Status Input',
            'content_id' => 'Konten Draf Otomatis',
            'targets' => [['target_type' => 'all', 'target_id' => null]],
        ])
        ->assertHasNoFormErrors()
        ->assertNotified();

    $created = Announcement::query()->where('title->id', 'Pengumuman Tanpa Status Input')->firstOrFail();
    expect($created->status)->toBe('draft');

    Livewire::actingAs($this->admin)
        ->test(ManageAnnouncements::class)
        ->tap(function ($test) use ($draftAnnouncement, $publishedAnnouncement): void {
            $statusColumn = $test->instance()->getTable()->getColumn('status');
            expect($statusColumn->formatState($draftAnnouncement->status))->toBe('Draf')
                ->and($statusColumn->formatState($publishedAnnouncement->status))->toBe('Terbit');
        });
});
