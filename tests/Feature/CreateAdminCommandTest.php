<?php

use App\Models\User;
use Illuminate\Support\Facades\Hash;

test('it creates an admin from options', function () {
    $this->artisan('portfolio:create-admin', [
        '--name' => 'Gerald Pajulas',
        '--email' => 'admin@example.com',
        '--password' => 'password',
    ])->assertSuccessful();

    $user = User::query()->where('email', 'admin@example.com')->first();

    expect($user)->not->toBeNull()
        ->and($user->name)->toBe('Gerald Pajulas')
        ->and($user->email_verified_at)->not->toBeNull()
        ->and(Hash::check('password', $user->password))->toBeTrue();
});

test('it updates an existing admin matched by email', function () {
    $user = User::factory()->create([
        'email' => 'admin@example.com',
        'name' => 'Old Name',
        'password' => 'password',
    ]);

    $this->artisan('portfolio:create-admin', [
        '--name' => 'New Name',
        '--email' => 'admin@example.com',
        '--password' => 'new-password',
    ])->assertSuccessful();

    $user->refresh();

    expect(User::query()->count())->toBe(1)
        ->and($user->name)->toBe('New Name')
        ->and(Hash::check('new-password', $user->password))->toBeTrue();
});

test('it rejects an invalid email', function () {
    $this->artisan('portfolio:create-admin', [
        '--name' => 'Gerald',
        '--email' => 'not-an-email',
        '--password' => 'password',
    ])->assertFailed();

    expect(User::query()->count())->toBe(0);
});
