<?php

use App\Models\Tenant;
use App\Models\User;
use App\Support\UsernameGenerator;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->seed();
    $this->tenant = Tenant::query()->where('slug', 'development')->firstOrFail();
});

test('username generator uses first and last name with an underscore and tenant prefix', function (): void {
    $this->tenant->update(['name' => 'Bina Banua']);

    $username = app(UsernameGenerator::class)->generate(
        $this->tenant->id,
        '  Muhammad  Farhan Pangestu! ',
        fn (): int => 217,
    );

    expect($username)->toBe('muhammad_pangestu66217');
});

test('username generator handles one word names and leading zero suffixes', function (): void {
    $this->tenant->update(['name' => 'Bina Banua']);
    $generator = app(UsernameGenerator::class);

    expect($generator->generate($this->tenant->id, 'Rizky', fn (): int => 152))
        ->toBe('rizky66152')
        ->and($generator->generate($this->tenant->id, 'Siti', fn (): int => 51))
        ->toBe('siti66051');
});

test('username generator retries a used candidate', function (): void {
    $this->tenant->update(['name' => 'Bina Banua']);
    User::factory()->create([
        'tenant_id' => $this->tenant->id,
        'username' => 'ahmad_fauzan66217',
    ]);

    $suffixes = collect([217, 384]);
    $username = app(UsernameGenerator::class)->generate(
        $this->tenant->id,
        'Ahmad Fauzan',
        fn (): int => $suffixes->shift(),
    );

    expect($username)->toBe('ahmad_fauzan66384');
});
