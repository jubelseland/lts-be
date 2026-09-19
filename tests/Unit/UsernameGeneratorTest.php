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

test('username generator uses first and last name with a five digit suffix', function (): void {
    $username = app(UsernameGenerator::class)->generate(
        $this->tenant->id,
        '  Muhammad  Farhan Pangestu! ',
        fn (): int => 48217,
    );

    expect($username)->toBe('muhammad.pangestu48217');
});

test('username generator handles one word names and leading zero suffixes', function (): void {
    $generator = app(UsernameGenerator::class);

    expect($generator->generate($this->tenant->id, 'Rizky', fn (): int => 38152))
        ->toBe('rizky38152')
        ->and($generator->generate($this->tenant->id, 'Siti', fn (): int => 2751))
        ->toBe('siti02751');
});

test('username generator retries a used candidate', function (): void {
    User::factory()->create([
        'tenant_id' => $this->tenant->id,
        'username' => 'ahmad.fauzan19384',
    ]);

    $suffixes = collect([19384, 48217]);
    $username = app(UsernameGenerator::class)->generate(
        $this->tenant->id,
        'Ahmad Fauzan',
        fn (): int => $suffixes->shift(),
    );

    expect($username)->toBe('ahmad.fauzan48217');
});
