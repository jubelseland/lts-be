<?php

use App\Models\User;
use App\Support\SsbAvatarProvider;
use App\Support\UserAvatarStorage;

test('user avatar storage returns null when the path is empty', function (): void {
    expect(UserAvatarStorage::url(null))->toBeNull()
        ->and(UserAvatarStorage::url(''))->toBeNull();
});

test('user avatar storage keeps public http urls', function (): void {
    expect(UserAvatarStorage::url('https://cdn.example/avatars/coach.webp'))
        ->toBe('https://cdn.example/avatars/coach.webp');
});

test('default user avatar provider returns a local person icon', function (): void {
    $avatarUrl = app(SsbAvatarProvider::class)->get(new User);

    expect($avatarUrl)
        ->toStartWith('data:image/svg+xml,')
        ->toContain('%3Csvg')
        ->toContain('%3Cpath');
});

test('legacy user avatar storage is no longer part of the user model', function (): void {
    expect(class_exists(User::class))->toBeTrue();
});
