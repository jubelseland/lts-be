<?php

use App\Enums\PlayerDocumentType;
use App\Filament\Lts\Resources\Players\PlayerResource;
use App\Filament\Lts\Resources\Players\RelationManagers\DocumentsRelationManager;
use App\Models\LtsPermission;
use App\Models\LtsRole;
use App\Models\LtsUser;
use App\Models\Player;
use App\Services\LtsAuthorizationSynchronizer;
use App\Services\PlayerDocumentStorage;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

test('player documents are private and available only to verification permissions', function (): void {
    Storage::fake('lts-private');
    $player = Player::factory()->create();
    $verifier = playerDocumentUser('players.verify');
    $document = app(PlayerDocumentStorage::class)->store(
        $player,
        $verifier,
        PlayerDocumentType::BirthCertificate,
        UploadedFile::fake()->createWithContent('birth-certificate.pdf', '%PDF-1.4 test document'),
        'Bukti tanggal lahir',
    );

    Storage::disk('lts-private')->assertExists($document->file_path);
    Storage::disk('public')->assertMissing($document->file_path);

    $this->get(route('lts.player-documents.download', $document))->assertRedirect();
    $this->actingAs(playerDocumentUser('players.view'), 'lts')
        ->get(route('lts.player-documents.download', $document))->assertForbidden();
    $this->actingAs(playerDocumentUser('rosters.verify'), 'lts')
        ->get(route('lts.player-documents.download', $document))->assertOk()
        ->assertHeader('X-Content-Type-Options', 'nosniff')
        ->assertDownload('birth-certificate.pdf');

    expect($document->player->is($player))->toBeTrue()
        ->and($document->label)->toBe('Bukti tanggal lahir')
        ->and($document->getAttributes())->not->toHaveKey('national_identity_number')
        ->and(config('filesystems.disks.lts-private.root'))->not->toContain('public');
});

test('player documents reject unsafe MIME types and files over ten megabytes', function (): void {
    Storage::fake('lts-private');
    $player = Player::factory()->create();
    $verifier = playerDocumentUser('players.verify');

    expect(fn () => app(PlayerDocumentStorage::class)->store(
        $player,
        $verifier,
        PlayerDocumentType::Other,
        UploadedFile::fake()->create('document.svg', 5, 'image/svg+xml'),
    ))->toThrow(ValidationException::class)
        ->and(fn () => app(PlayerDocumentStorage::class)->store(
            $player,
            $verifier,
            PlayerDocumentType::Other,
            UploadedFile::fake()->create('large.pdf', 10_241, 'application/pdf'),
        ))->toThrow(ValidationException::class);
});

test('ordinary player viewers do not receive the sensitive document relation', function (): void {
    app(LtsAuthorizationSynchronizer::class)->sync();
    $viewer = playerDocumentUser('players.view');
    $this->actingAs($viewer, 'lts')->get('/lts/players')->assertNotFound();

    $relationManagers = PlayerResource::getRelations();

    expect($relationManagers)->not->toContain(DocumentsRelationManager::class);
});

function playerDocumentUser(string $permissionKey): LtsUser
{
    app(LtsAuthorizationSynchronizer::class)->sync();
    $user = LtsUser::factory()->create();
    $role = LtsRole::factory()->create();
    $role->permissions()->attach(LtsPermission::query()->where('key', $permissionKey)->value('id'));
    $user->roles()->attach($role->getKey());

    return $user;
}
