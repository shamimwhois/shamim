<?php

use App\Enums\AccountRole;
use App\Models\User;
use Illuminate\Support\Facades\Hash;

test('health endpoint reports PHP 8.5 runtime and API version', function () {
    $this->getJson('/api/v1/health')
        ->assertOk()
        ->assertJsonPath('status', 'ok')
        ->assertJsonPath('api_version', 'v1')
        ->assertJsonPath('php_version', PHP_VERSION);

    expect(version_compare(PHP_VERSION, '8.5.0', '>='))->toBeTrue();
});

test('SPA shell serves React mount node for canonical routes and redirects legacy /feed to /social', function () {
    foreach (['/', '/about', '/resume', '/blog', '/social', '/marketplace', '/login', '/register'] as $path) {
        $this->get($path)
            ->assertOk()
            ->assertSee('<div id="root"></div>', false);
    }

    $this->get('/feed')
        ->assertStatus(301)
        ->assertRedirect('/social');
});

test('user can register, receive Argon2id hash, login, issue Sanctum Bearer tokens, authenticate with token, and revoke it', function () {
    $reg = $this->postJson('/api/v1/auth/register', [
        'name' => 'Amina Karim',
        'email' => 'amina@example.com',
        'password' => 'StrongPassphrase!2026',
        'password_confirmation' => 'StrongPassphrase!2026',
        'device_name' => 'cli-client',
    ])
        ->assertCreated()
        ->assertJsonPath('user.role', AccountRole::User->value);

    $bearer = (string) $reg->json('token');
    expect($bearer)->not->toBeEmpty();

    $user = User::query()->where('email', 'amina@example.com')->firstOrFail();
    expect($user->password)->toStartWith('$argon2id$')
        ->and(Hash::check('StrongPassphrase!2026', $user->password))->toBeTrue();

    // Authenticate purely via Bearer token
    $this->withHeader('Authorization', 'Bearer '.$bearer)
        ->getJson('/api/v1/auth/me')
        ->assertOk()
        ->assertJsonPath('user.email', 'amina@example.com');

    // Create a second token via Account Settings API
    $tokenRes = $this->actingAs($user)
        ->postJson('/api/v1/account/tokens', ['name' => 'CI Pipeline'])
        ->assertCreated();

    $createdTokenId = (int) $tokenRes->json('token.id');
    expect((string) $tokenRes->json('plain_text_token'))->toContain('|');

    $this->actingAs($user)
        ->getJson('/api/v1/account/tokens')
        ->assertOk()
        ->assertJsonCount(2, 'tokens');

    // Revoke token
    $this->actingAs($user)
        ->deleteJson("/api/v1/account/tokens/{$createdTokenId}")
        ->assertOk();

    $this->actingAs($user)
        ->getJson('/api/v1/account/tokens')
        ->assertOk()
        ->assertJsonCount(1, 'tokens');
});

test('login rejects invalid credentials and accepts valid credentials', function () {
    $user = User::factory()->create(['email' => 'dev@example.com']);

    $this->postJson('/api/v1/auth/login', [
        'email' => 'dev@example.com',
        'password' => 'wrong-password',
    ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('email');

    $this->postJson('/api/v1/auth/login', [
        'email' => 'dev@example.com',
        'password' => 'password',
    ])
        ->assertOk()
        ->assertJsonPath('user.id', $user->id);
});

test('user can update profile and delete their own non-admin account', function () {
    $user = User::factory()->create(['name' => 'Old Name', 'email' => 'old@example.com']);

    $this->actingAs($user)
        ->putJson('/api/v1/account/profile', [
            'name' => 'Updated Name',
            'email' => 'updated@example.com',
        ])
        ->assertOk()
        ->assertJsonPath('user.name', 'Updated Name')
        ->assertJsonPath('user.email', 'updated@example.com');

    $this->actingAs($user)
        ->deleteJson('/api/v1/account', ['password' => 'wrong'])
        ->assertUnprocessable();

    $this->actingAs($user)
        ->deleteJson('/api/v1/account', ['password' => 'password'])
        ->assertOk();

    expect(User::query()->find($user->id))->toBeNull();
});
