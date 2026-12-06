<?php

use App\Enums\AccountRole;
use App\Enums\PostStatus;
use App\Http\Middleware\EnsureAccountPermission;
use App\Models\Comment;
use App\Models\Post;
use App\Models\User;
use App\Support\MarkdownRenderer;
use Illuminate\Database\Eloquent\MassAssignmentException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Livewire\Livewire;
use Symfony\Component\HttpKernel\Exception\HttpException;

/*
|--------------------------------------------------------------------------
| Security, XSS, RBAC, Session & Cryptography Hardening
|--------------------------------------------------------------------------
*/

test('MarkdownRenderer blocks dangerous URLs, protocol-relative links, raw HTML, and control-character bypasses', function () {
    $renderer = app(MarkdownRenderer::class);

    $payloads = [
        '[xss](javascript:alert(1))',
        "[ctrl](\x01javascript:alert(1))",
        '[data](data:text/html,<script>alert(1)</script>)',
        '[proto](//evil.example/phish)',
        '[malformed](http:///evil:99999/boom)',
        '<img src=x onerror=alert(1)>',
        '<svg onload=alert(1)></svg>',
        '![bad](javascript:alert(1))',
    ];

    foreach ($payloads as $markdown) {
        $html = $renderer->render($markdown);

        expect($html)
            ->not->toContain('href="javascript:')
            ->not->toContain('src="javascript:')
            ->not->toContain('href="data:')
            ->not->toContain('<img ')
            ->not->toContain('<script')
            ->not->toContain('<svg')
            ->not->toContain('href="//evil.example');
    }

    // Legitimate links, GFM tables, and duplicate headings work and match outline().
    $markdown = "## Overview\n\n| A | B |\n|---|---|\n| 1 | 2 |\n\n## Overview\n\n[Docs](https://laravel.com) and [Local](/blog).";
    $html = $renderer->render($markdown);
    $outline = $renderer->outline($html);

    expect($html)
        ->toContain('<table>')
        ->toContain('id="overview"')
        ->toContain('id="overview-2"')
        ->toContain('href="https://laravel.com"')
        ->toContain('rel="noopener noreferrer"')
        ->toContain('href="/blog"');

    expect($outline)->toHaveCount(2)
        ->and($outline[0]['id'])->toBe('overview')
        ->and($outline[1]['id'])->toBe('overview-2');
});

test('responses include hardened security headers', function () {
    $response = $this->get(route('home'))->assertOk();

    $response
        ->assertHeader('X-Frame-Options', 'DENY')
        ->assertHeader('X-Content-Type-Options', 'nosniff')
        ->assertHeader('Referrer-Policy', 'strict-origin-when-cross-origin')
        ->assertHeader('Permissions-Policy');

    expect($response->headers->get('Content-Security-Policy'))
        ->toContain("default-src 'self'")
        ->toContain("frame-ancestors 'none'")
        ->toContain("object-src 'none'");
});

test('robots.txt disallows private workspaces, auth, and AI editor endpoints', function () {
    $body = $this->get('/robots.txt')
        ->assertOk()
        ->getContent();

    foreach (['/dashboard', '/admin', '/seller', '/settings', '/editor', '/login', '/register', '/forgot-password', '/reset-password'] as $path) {
        expect($body)->toContain('Disallow: '.$path);
    }
});

test('EnsureAccountPermission fails closed when configured with an unknown permission string', function () {
    $admin = User::factory()->admin()->create();
    $request = Request::create('/test', 'GET');
    $request->setUserResolver(fn () => $admin);

    $middleware = new EnsureAccountPermission;

    expect(fn () => $middleware->handle($request, fn () => response('ok'), 'nonexistent:permission'))
        ->toThrow(HttpException::class);
});

test('security-sensitive attributes cannot be mass-assigned on User, Post, or Comment', function () {
    $user = User::factory()->create();
    expect(fn () => $user->update(['role' => AccountRole::Admin]))
        ->toThrow(MassAssignmentException::class);

    $post = Post::factory()->for($user)->create();
    expect(fn () => $post->update(['status' => PostStatus::Published, 'is_featured' => true]))
        ->toThrow(MassAssignmentException::class);

    $comment = Comment::factory()->for($post)->create();
    expect(fn () => $comment->update(['status' => 'approved']))
        ->toThrow(MassAssignmentException::class);
});

test('argon2id is the default password hashing driver', function () {
    expect(config('hashing.driver'))->toBe('argon2id')
        ->and(Hash::make('test-secret-passphrase'))->toStartWith('$argon2id$');
});

test('the last administrator cannot delete their own account', function () {
    $admin = User::factory()->admin()->create();
    $this->actingAs($admin);

    Livewire::test('pages::settings.delete-user-modal')
        ->set('password', 'password')
        ->call('deleteUser')
        ->assertHasErrors(['password']);

    expect($admin->fresh())->not->toBeNull();
});

test('changing password rotates remember_token and revokes other database sessions', function () {
    config(['session.driver' => 'database']);

    $user = User::factory()->create([
        'remember_token' => 'old-remember-token-value',
    ]);

    DB::table('sessions')->insert([
        'id' => 'other-device-session',
        'user_id' => $user->id,
        'ip_address' => '198.51.100.10',
        'user_agent' => 'OtherBrowser',
        'payload' => base64_encode('a:0:{}'),
        'last_activity' => time(),
    ]);

    $this->actingAs($user);

    Livewire::test('pages::settings.security')
        ->set('current_password', 'password')
        ->set('password', 'NewStr0ng!Passphrase#2026')
        ->set('password_confirmation', 'NewStr0ng!Passphrase#2026')
        ->call('updatePassword')
        ->assertHasNoErrors();

    expect($user->fresh()->remember_token)->not->toBe('old-remember-token-value')
        ->and(DB::table('sessions')->where('id', 'other-device-session')->exists())->toBeFalse();
});

test('two-factor recovery codes are not decrypted into initial HTML before explicit reveal', function () {
    $codes = ['AAAA-1111', 'BBBB-2222'];
    $user = User::factory()->create();
    $user->forceFill([
        'two_factor_secret' => encrypt('JBSWY3DPEHPK3PXP'),
        'two_factor_recovery_codes' => encrypt(json_encode($codes)),
        'two_factor_confirmed_at' => now(),
    ])->save();

    $this->actingAs($user);

    Livewire::test('pages::settings.two-factor.recovery-codes')
        ->assertDontSee('AAAA-1111')
        ->assertDontSee('BBBB-2222')
        ->call('reveal')
        ->assertSee('AAAA-1111')
        ->assertSee('BBBB-2222')
        ->call('hide')
        ->assertDontSee('AAAA-1111');
});

test('custom 403 and 404 error views render cleanly', function () {
    $this->get('/definitely-missing-page-404')
        ->assertNotFound()
        ->assertSee('404');

    $this->actingAs(User::factory()->create())
        ->get(route('admin.dashboard'))
        ->assertForbidden()
        ->assertSee('403');
});
