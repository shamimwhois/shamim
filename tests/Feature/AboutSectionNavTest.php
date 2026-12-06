<?php

use App\Models\Post;

/*
|--------------------------------------------------------------------------
| About section anchors and navigation integrity
|--------------------------------------------------------------------------
*/

test('hero jump links resolve to real sections and avoid broken writing anchors when empty', function () {
    $html = $this->get(route('about'))->assertOk()->getContent();

    expect($html)
        ->toContain('href="#about-experience"')
        ->toContain('id="about-experience"')
        ->toContain('href="#about-work"')
        ->toContain('id="about-work"')
        ->toContain('href="#about-contact"')
        ->toContain('id="about-contact"')
        ->not->toContain('href="#about-writing"')
        ->toContain('href="'.route('blog.index').'"')
        ->not->toContain('class="about-toc"');
});

test('hero jump links target the writing section once published posts exist', function () {
    Post::factory()->published()->count(2)->create();

    $html = $this->get(route('about'))->assertOk()->getContent();

    expect($html)
        ->toContain('href="#about-writing"')
        ->toContain('id="about-writing"');

    foreach (['about-intro', 'about-why', 'about-principles', 'about-capabilities', 'about-experience', 'about-work', 'about-writing', 'about-contact'] as $id) {
        expect($html)->toContain('id="'.$id.'"');
    }
});
