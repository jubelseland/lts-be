<?php

use App\Enums\PlayerDocumentType;
use App\Filament\Lts\Resources\Clubs\Schemas\ClubForm;
use App\Filament\Lts\Resources\Competitions\Pages\CreateCompetition;
use App\Filament\Lts\Resources\Players\Schemas\PlayerForm;
use App\Models\Club;
use App\Models\Competition;
use App\Models\LtsPermission;
use App\Models\LtsRole;
use App\Models\LtsUser;
use App\Models\Player;
use App\Services\LtsAuthorizationSynchronizer;
use App\Services\PlayerDocumentStorage;
use Filament\Facades\Filament;
use Filament\Schemas\Concerns\InteractsWithSchemas;
use Filament\Schemas\Contracts\HasSchemas;
use Filament\Schemas\Schema;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Component;
use Livewire\Livewire;

beforeEach(function (): void {
    Storage::fake('s3');
    Storage::fake('lts-private');
});

function webpUploadActor(): LtsUser
{
    app(LtsAuthorizationSynchronizer::class)->sync();

    $actor = LtsUser::factory()->create();
    $role = LtsRole::factory()->create();
    $role->permissions()->attach(LtsPermission::query()->pluck('id'));
    $actor->roles()->attach($role->getKey());

    test()->actingAs($actor, 'lts');
    Filament::setCurrentPanel(Filament::getPanel('lts'));

    return $actor;
}

/** Renders a resource form on its own: the club and player resources have no routes in the LTS panel. */
class WebpUploadFormHost extends Component implements HasSchemas
{
    use InteractsWithSchemas;

    /** @var class-string */
    public string $formClass;

    public Model $record;

    /** @var array<string, mixed> */
    public array $data = [];

    public function mount(): void
    {
        $this->form->fill($this->record->attributesToArray());
    }

    public function form(Schema $schema): Schema
    {
        return $this->formClass::configure($schema)->model($this->record)->statePath('data');
    }

    public function save(): void
    {
        $this->form->getState();
    }

    public function render(): string
    {
        return '<div>{{ $this->form }}</div>';
    }
}

it('compresses a player document photo to WebP', function (): void {
    $document = app(PlayerDocumentStorage::class)->store(
        Player::factory()->create(),
        webpUploadActor(),
        PlayerDocumentType::BirthCertificate,
        UploadedFile::fake()->image('akta-lahir.jpg', 2400, 1600),
    );

    $contents = Storage::disk('lts-private')->get($document->file_path);
    [$width] = getimagesizefromstring($contents);

    expect($document->file_path)->toEndWith('.webp')
        ->and($document->original_name)->toBe('akta-lahir.webp')
        ->and($document->mime_type)->toBe('image/webp')
        ->and($document->file_size)->toBe(strlen($contents))
        ->and($width)->toBe(1200);
});

it('saves club logos and player photos as WebP', function (string $formClass, string $model, string $field): void {
    webpUploadActor();
    $record = $model::factory()->create();

    Livewire::test(WebpUploadFormHost::class, ['formClass' => $formClass, 'record' => $record])
        ->set('data.' . $field, UploadedFile::fake()->image($field . '.png', 800, 800))
        ->call('save')
        ->assertHasNoErrors();

    $media = $record->refresh()->getFirstMedia($field);

    expect($media)->not->toBeNull()
        ->and($media->mime_type)->toBe('image/webp')
        ->and($media->file_name)->toEndWith('.webp');
    Storage::disk('s3')->assertExists($media->getPathRelativeToRoot());
})->with([
    'club logo' => [ClubForm::class, Club::class, 'logo'],
    'player photo' => [PlayerForm::class, Player::class, 'photo'],
]);

it('routes competition description images through the WebP rich editor storage', function (): void {
    webpUploadActor();

    $editor = Livewire::test(CreateCompetition::class)
        ->instance()
        ->getSchema('form')
        ->getFlatFields()['description'];

    expect($editor->getFileAttachmentsDiskName())->toBe('s3')
        ->and($editor->getFileAttachmentsDirectory())->toBe('rich-editor/competitions')
        ->and($editor->getFileAttachmentsAcceptedFileTypes())->toContain('image/jpeg');
});

it('removes a competition description image that is no longer used', function (): void {
    $path = 'rich-editor/competitions/old.webp';
    Storage::disk('s3')->put($path, 'old image');
    $competition = Competition::factory()->create([
        'description' => '<p><img src="' . url(Storage::disk('s3')->url($path)) . '" data-id="' . $path . '"></p>',
    ]);

    $competition->update(['description' => '<p>Tanpa gambar.</p>']);

    Storage::disk('s3')->assertMissing($path);
});
