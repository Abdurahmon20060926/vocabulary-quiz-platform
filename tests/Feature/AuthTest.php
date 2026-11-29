<?php

use App\Models\User;
use Laravel\Socialite\Facades\Socialite;
use Laravel\Socialite\Two\InvalidStateException;
use Laravel\Socialite\Two\User as SocialiteUser;

test('visitor is redirected to Google for sign-in', function () {
    Socialite::fake('google');

    $response = $this->get('/auth/google/redirect');

    $response->assertRedirect();
    expect(config('services.google.redirect'))
        ->toBe('http://localhost:8080/auth/google/callback');
});

test('Google callback creates and authenticates a new user', function () {
    Socialite::fake('google', SocialiteUser::fake([
        'id' => 'google-new-user',
        'name' => 'New Google User',
        'email' => 'new-google-user@example.test',
        'avatar' => 'https://example.test/avatar.png',
    ]));

    $this->get('/auth/google/callback')
        ->assertRedirect('/');

    $user = User::where('google_id', 'google-new-user')->firstOrFail();
    $this->assertAuthenticatedAs($user);
    $this->assertDatabaseHas('users', [
        'id' => $user->id,
        'name' => 'New Google User',
        'email' => 'new-google-user@example.test',
        'avatar_url' => 'https://example.test/avatar.png',
    ]);
});

test('Google callback preserves an avatar URL at the column length limit', function () {
    $prefix = 'https://example.test/';
    $avatarUrl = $prefix.str_repeat('a', 255 - strlen($prefix));

    Socialite::fake('google', SocialiteUser::fake([
        'id' => 'google-boundary-avatar',
        'name' => 'Boundary Avatar User',
        'email' => 'boundary-avatar@example.test',
        'avatar' => $avatarUrl,
    ]));

    $this->get('/auth/google/callback')
        ->assertRedirect('/');

    $this->assertDatabaseHas('users', [
        'google_id' => 'google-boundary-avatar',
        'avatar_url' => $avatarUrl,
    ]);
});

test('Google callback omits an avatar URL that exceeds the column length limit', function () {
    $prefix = 'https://example.test/';
    $avatarUrl = $prefix.str_repeat('a', 256 - strlen($prefix));

    Socialite::fake('google', SocialiteUser::fake([
        'id' => 'google-long-avatar',
        'name' => 'Long Avatar User',
        'email' => 'long-avatar@example.test',
        'avatar' => $avatarUrl,
    ]));

    $this->get('/auth/google/callback')
        ->assertRedirect('/');

    $user = User::where('google_id', 'google-long-avatar')->firstOrFail();
    $this->assertAuthenticatedAs($user);
    $this->assertDatabaseHas('users', [
        'id' => $user->id,
        'avatar_url' => null,
    ]);
});

test('Google callback updates an existing user by provider id', function () {
    $user = User::create([
        'google_id' => 'google-returning-user',
        'name' => 'Old Google Name',
        'email' => 'old-google-user@example.test',
    ]);
    Socialite::fake('google', SocialiteUser::fake([
        'id' => 'google-returning-user',
        'name' => 'Updated Google Name',
        'email' => 'updated-google-user@example.test',
    ]));

    $this->get('/auth/google/callback')
        ->assertRedirect('/');

    $this->assertAuthenticatedAs($user);
    $this->assertDatabaseCount('users', 1);
    $this->assertDatabaseHas('users', [
        'id' => $user->id,
        'name' => 'Updated Google Name',
        'email' => 'updated-google-user@example.test',
    ]);
});

test('Google callback redirects with an error when OAuth state is invalid', function () {
    Socialite::shouldReceive('driver')
        ->once()
        ->with('google')
        ->andThrow(new InvalidStateException('Invalid OAuth state.'));

    $this->get('/auth/google/callback')
        ->assertRedirect('/')
        ->assertSessionHasErrors(['auth']);
});

test('Google callback redirects with an error when Socialite throws', function () {
    Socialite::shouldReceive('driver')
        ->once()
        ->with('google')
        ->andThrow(new RuntimeException('Google is unavailable.'));

    $this->get('/auth/google/callback')
        ->assertRedirect('/')
        ->assertSessionHasErrors(['auth']);
});
