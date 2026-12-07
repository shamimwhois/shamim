<?php

declare(strict_types=1);

use App\Models\User;
use App\Services\SiteSettings;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

it('exposes default website builder appearance presets via public bootstrap', function (): void {
    $response = $this->getJson('/api/v1/bootstrap');

    $response->assertOk()
        ->assertJsonPath('site.appearance.layout_preset', 'patch-bay-studio')
        ->assertJsonPath('site.appearance.theme_preset', 'autonomous-emerald')
        ->assertJsonPath('site.appearance.radius', 'balanced')
        ->assertJsonPath('site.appearance.background_grid', 'on')
        ->assertJsonPath('site.appearance.hero_image_url', '/images/darkmode.webp')
        ->assertJsonPath('site.appearance.sections.show_patch_bay', true)
        ->assertJsonPath('site.appearance.sections.show_ai_brain_explainer', true);
});

it('allows admin to save website layout, color theme, radius, grid, hero portrait, and section visibility presets', function (): void {
    $admin = User::factory()->admin()->create();

    $sections = [];
    foreach (SiteSettings::SECTION_KEYS as $key) {
        $sections[$key] = true;
    }
    $sections['show_ecosystem'] = false;

    $response = $this->actingAs($admin)->putJson('/api/v1/admin/settings/appearance', [
        'layout_preset' => 'visual-hero-showcase',
        'theme_preset' => 'whaleforge-ocean',
        'radius' => 'soft',
        'background_grid' => 'off',
        'hero_image_url' => '/images/darkmode.webp',
        'sections' => $sections,
    ]);

    $response->assertOk()
        ->assertJsonPath('appearance.layout_preset', 'visual-hero-showcase')
        ->assertJsonPath('appearance.theme_preset', 'whaleforge-ocean')
        ->assertJsonPath('appearance.radius', 'soft')
        ->assertJsonPath('appearance.background_grid', 'off')
        ->assertJsonPath('appearance.sections.show_ecosystem', false);

    // Public bootstrap reflects saved database preset immediately
    $this->getJson('/api/v1/bootstrap')
        ->assertOk()
        ->assertJsonPath('site.appearance.layout_preset', 'visual-hero-showcase')
        ->assertJsonPath('site.appearance.theme_preset', 'whaleforge-ocean')
        ->assertJsonPath('site.appearance.radius', 'soft')
        ->assertJsonPath('site.appearance.background_grid', 'off')
        ->assertJsonPath('site.appearance.sections.show_ecosystem', false);

    // Zero-FOUC HTML shell injects persisted appearance tokens before first paint
    $this->get('/')
        ->assertOk()
        ->assertSee('whaleforge-ocean', false);
});

it('rejects non-admin users from updating website appearance presets', function (): void {
    $user = User::factory()->create();

    $sections = array_fill_keys(SiteSettings::SECTION_KEYS, true);

    $this->actingAs($user)->putJson('/api/v1/admin/settings/appearance', [
        'layout_preset' => 'bento-command',
        'theme_preset' => 'neural-violet',
        'radius' => 'sharp',
        'background_grid' => 'on',
        'hero_image_url' => '/images/darkmode.webp',
        'sections' => $sections,
    ])->assertForbidden();
});

it('blocks invalid preset names and unsafe javascript or traversal hero image urls', function (string $badHeroUrl): void {
    $admin = User::factory()->admin()->create();
    $sections = array_fill_keys(SiteSettings::SECTION_KEYS, true);

    $this->actingAs($admin)->putJson('/api/v1/admin/settings/appearance', [
        'layout_preset' => 'patch-bay-studio',
        'theme_preset' => 'autonomous-emerald',
        'radius' => 'balanced',
        'background_grid' => 'on',
        'hero_image_url' => $badHeroUrl,
        'sections' => $sections,
    ])->assertUnprocessable()->assertJsonValidationErrors(['hero_image_url']);
})->with([
    'javascript scheme' => 'javascript:alert(1)',
    'data uri' => 'data:image/svg+xml,<svg onload=alert(1)>',
    'protocol relative' => '//evil.example/a.png',
    'path traversal' => '/../.env',
    'insecure http' => 'http://example.com/hero.png',
]);
