<?php

use Illuminate\Support\Facades\File;

/*
|--------------------------------------------------------------------------
| About hero portrait and editorial heading
|--------------------------------------------------------------------------
|
| The about hero renders a visible semantic <h1> and a single transparent
| WebP portrait asset that works cleanly on both light and dark surfaces,
| with explicit intrinsic dimensions to prevent layout shift and zero
| AI-slop decorative gimmicks (orbital rings, dual eager loads, scramble text).
|
*/

test('the about page renders a visible semantic hero heading and single framed portrait', function () {
    $response = $this->get(route('about'))->assertOk();
    $html = $response->getContent();

    $response
        ->assertSee('id="about-hero-heading"', false)
        ->assertSee(config('portfolio.author.name'))
        ->assertSee(config('portfolio.author.role'))
        ->assertSee('images/darkmode.webp', false);

    expect($html)
        ->not->toContain('hero-portrait__orbit')
        ->not->toContain('hero-name-draw')
        ->not->toContain('data-cycle-el')
        ->not->toContain('hero-cta-ring')
        ->not->toContain('data-magnetic');
});

test('the hero portrait asset exists on disk', function () {
    expect(File::exists(public_path('images/darkmode.webp')))
        ->toBeTrue('Missing hero portrait [darkmode.webp]; the about hero renders an empty panel without it.');
});

test('the hero portrait carries explicit dimensions and avoids duplicate eager loads', function () {
    $html = $this->get(route('about'))->assertOk()->getContent();

    expect(substr_count($html, 'images/darkmode.webp'))->toBe(1)
        ->and($html)->toContain('width="1502"')
        ->and($html)->toContain('height="1047"');
});
