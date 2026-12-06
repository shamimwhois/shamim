<?php

use App\Enums\AccountRole;
use App\Models\User;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;

test('health endpoint reports PHP 8.5 runtime and API version', function () {
    $this->getJson('/api/v1/health')
        ->assertOk()
        ->assertJsonPath('status', 'ok')
        ->assertJsonPath('api_version', 'v1')
        ->assertJsonPath('php_version', PHP_VERSION);

    expect(version_compare(PHP_VERSION, '8.5.0', '>='))->toBeTrue();
});

test('SPA shell serves React mount node for canonical routes and redirects legacy /feed to /social', function () {
    foreach (['/', '/about', '/resume', '/blog', '/social', '/marketplace', '/login', '/register', '/forgot-password', '/reset-password/sample-token'] as $path) {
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

test('forgot password returns non-enumerating response and dispatches SPA reset link', function () {
    Notification::fake();

    $user = User::factory()->create(['email' => 'recover@example.com']);

    // Known email returns generic 200 and sends notification with SPA URL
    $known = $this->postJson('/api/v1/auth/forgot-password', ['email' => 'recover@example.com'])
        ->assertOk()
        ->json('message');

    Notification::assertSentTo($user, ResetPassword::class, function (ResetPassword $notification) use ($user): bool {
        $mail = $notification->toMail($user);

        return str_contains((string) $mail->actionUrl, '/reset-password/')
            && str_contains((string) $mail->actionUrl, urlencode($user->email));
    });

    // Unknown email returns the exact same generic 200 message without disclosing account existence
    $unknown = $this->postJson('/api/v1/auth/forgot-password', ['email' => 'nobody@example.com'])
        ->assertOk()
        ->json('message');

    expect($unknown)->toBe($known);
});

test('reset password updates Argon2id hash, rotates remember token, revokes Sanctum tokens and sessions, and rejects invalid tokens', function () {
    $user = User::factory()->create([
        'email' => 'resetme@example.com',
        'remember_token' => 'original-remember-token',
    ]);

    // Seed active Sanctum token & DB session to verify full revocation
    config()->set('session.driver', 'database');
    $user->createToken('stolen-device');
    DB::table('sessions')->insert([
        'id' => 'active-session-id-123',
        'user_id' => $user->id,
        'ip_address' => '127.0.0.1',
        'user_agent' => 'PHPUnit',
        'payload' => base64_encode('test'),
        'last_activity' => now()->timestamp,
    ]);

    // Invalid token must return 422
    $this->postJson('/api/v1/auth/reset-password', [
        'token' => 'invalid-token',
        'email' => $user->email,
        'password' => 'BrandNewPass!2026',
        'password_confirmation' => 'BrandNewPass!2026',
    ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('email');

    // Valid token resets password and revokes sessions + tokens
    $token = Password::broker()->createToken($user);

    $this->postJson('/api/v1/auth/reset-password', [
        'token' => $token,
        'email' => $user->email,
        'password' => 'BrandNewPass!2026',
        'password_confirmation' => 'BrandNewPass!2026',
    ])
        ->assertOk();

    $user->refresh();
    expect($user->password)->toStartWith('$argon2id$')
        ->and(Hash::check('BrandNewPass!2026', $user->password))->toBeTrue()
        ->and($user->remember_token)->not->toBe('original-remember-token')
        ->and($user->tokens()->count())->toBe(0)
        ->and(DB::table('sessions')->where('user_id', $user->id)->count())->toBe(0);

    // Login succeeds with the new password
    $this->postJson('/api/v1/auth/login', [
        'email' => $user->email,
        'password' => 'BrandNewPass!2026',
    ])->assertOk();
});

test('user can update profile (requiring current_password for email changes) and delete their own non-admin account', function () {
    $user = User::factory()->create(['name' => 'Old Name', 'email' => 'old@example.com']);

    // Email change without current_password must be rejected (M3)
    $this->actingAs($user)
        ->putJson('/api/v1/account/profile', [
            'name' => 'Updated Name',
            'email' => 'updated@example.com',
        ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('current_password');

    // Providing current_password confirms the email change cleanly
    $this->actingAs($user)
        ->putJson('/api/v1/account/profile', [
            'name' => 'Updated Name',
            'email' => 'updated@example.com',
            'current_password' => 'password',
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
