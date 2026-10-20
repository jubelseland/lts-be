<?php

use App\Filament\App\Resources\Injuries\InjuryResource;
use App\Filament\App\Resources\Injuries\Pages\ManageInjuries;
use App\Models\Injury;
use App\Models\Role;
use App\Models\Tenant;
use App\Models\User;
use App\Support\ImageStorage;
use Filament\Facades\Filament;
use Filament\Support\Icons\Heroicon;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

beforeEach(function (): void {
    $this->seed();
    $this->tenant = Tenant::query()->where('slug', 'development')->firstOrFail();
});

test('student can submit injuries with or without an optional image', function (): void {
    Storage::fake('s3');
    $student = User::factory()->asStudent()->create(['tenant_id' => $this->tenant->id]);
    $token = $student->createToken('injury-image')->plainTextToken;

    $this->withToken($token)
        ->postJson('/api/v1/pwa/student/injuries', [
            'category' => 'Cedera kaki',
            'detail' => 'Tidak ada foto cedera.',
        ])
        ->assertCreated()
        ->assertJsonPath('data.image_url', null)
        ->assertJsonMissingPath('data.image_path');

    $response = $this->withToken($token)->post('/api/v1/pwa/student/injuries', [
        'category' => 'Cedera tangan',
        'detail' => 'Foto cedera disertakan.',
        'image' => UploadedFile::fake()->image('injury.png'),
    ]);

    $response
        ->assertCreated()
        ->assertJsonPath('data.image_url', fn (mixed $url): bool => is_string($url) && str_starts_with($url, 'http'))
        ->assertJsonMissingPath('data.image_path');

    $injury = Injury::query()->findOrFail($response->json('data.id'));

    expect($injury->image_path)->toStartWith('injuries/images/')->toEndWith('.webp');
    Storage::disk('s3')->assertExists($injury->image_path);
    expect(Storage::disk('s3')->mimeType($injury->image_path))->toBe('image/webp');

    $this->withToken($token)
        ->getJson('/api/v1/pwa/student/injuries/' . $injury->id)
        ->assertOk()
        ->assertJsonPath('data.image_url', fn (mixed $url): bool => is_string($url) && str_starts_with($url, 'http'))
        ->assertJsonMissingPath('data.image_path');

    $listResponse = $this->withToken($token)
        ->getJson('/api/v1/pwa/student/injuries')
        ->assertOk();

    $listItem = collect($listResponse->json('data'))->firstWhere('id', $injury->id);

    expect($listItem['image_url'] ?? null)
        ->toBeString()
        ->toStartWith('http')
        ->and($listItem)->not->toHaveKey('image_path');
});

test('injury dashboard exposes an image action only when an image exists', function (): void {
    Storage::fake('s3');
    $admin = User::factory()->create(['tenant_id' => $this->tenant->id]);
    $admin->roles()->attach(Role::query()
        ->where('tenant_id', $this->tenant->id)
        ->where('code', 'admin')
        ->value('id'));
    $student = User::factory()->asStudent()->create(['tenant_id' => $this->tenant->id]);
    $imagePath = 'injuries/images/injury.webp';
    Storage::disk('s3')->put($imagePath, 'fake image');
    $withImage = Injury::factory()->create([
        'tenant_id' => $this->tenant->id,
        'student_id' => $student->student->id,
        'image_path' => $imagePath,
    ]);
    $withoutImage = Injury::factory()->create([
        'tenant_id' => $this->tenant->id,
        'student_id' => $student->student->id,
    ]);

    Filament::setCurrentPanel(Filament::getPanel('ssb'));
    $component = Livewire::actingAs($admin)->test(ManageInjuries::class);

    $component
        ->assertTableActionVisible('viewImage', $withImage)
        ->assertTableActionShouldOpenUrlInNewTab('viewImage', $withImage)
        ->assertTableActionHasUrl('viewImage', ImageStorage::temporaryUrl($imagePath), $withImage)
        ->assertTableActionVisible('approve', $withImage)
        ->assertTableActionHasIcon('approve', Heroicon::OutlinedCheckCircle, $withImage)
        ->assertTableActionVisible('reject', $withImage)
        ->assertTableActionHasIcon('reject', Heroicon::OutlinedXCircle, $withImage)
        ->assertTableActionHidden('viewImage', $withoutImage);

    $approveAction = clone $component->instance()->getTable()->getAction('approve');
    $rejectAction = clone $component->instance()->getTable()->getAction('reject');

    expect($approveAction->isIconButton())->toBeTrue()
        ->and($approveAction->getTooltip())->toBe('Setujui laporan cedera')
        ->and($rejectAction->isIconButton())->toBeTrue()
        ->and($rejectAction->getTooltip())->toBe('Tolak laporan cedera');

    expect($component->instance()->getTable()->getDefaultGroup()?->getId())->toBe('student.name')
        ->and($component->instance()->getTable()->getDefaultGroup()?->isCollapsible())->toBeTrue()
        ->and($component->instance()->getTable()->areGroupingSettingsHidden())->toBeTrue()
        ->and(InjuryResource::canView($withImage))->toBeTrue();
});
