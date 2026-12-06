<?php

use App\Data\AuthorProfile;
use App\Models\Post;

/*
|--------------------------------------------------------------------------
| About capabilities, selected work, and recent writing sections
|--------------------------------------------------------------------------
*/

test('the selected work section renders every configured project cleanly', function () {
    $projects = AuthorProfile::fromConfig()->projects;

    expect($projects)->not->toBeEmpty('The selected work grid renders from config.');

    $response = $this->get(route('about'))->assertOk();

    $response
        ->assertSee('id="work-heading"', false)
        ->assertSeeInOrder(['06', 'Selected work']);

    foreach ($projects as $project) {
        $response->assertSee($project['name']);
        $response->assertSee($project['role']);
        $response->assertSee($project['summary']);
        $response->assertSee($project['outcome']);

        foreach ($project['stack'] as $tech) {
            $response->assertSee($tech);
        }
    }
});

test('work cards only link out when a project url is configured', function () {
    config()->set('portfolio.author.projects', [
        ['name' => 'Atlas Ledger', 'role' => 'Lead engineer', 'summary' => 'S', 'outcome' => 'O', 'stack' => ['Laravel'], 'url' => 'https://github.com/example/atlas'],
        ['name' => 'Meridian API', 'role' => 'Architect', 'summary' => 'S', 'outcome' => 'O', 'stack' => ['MySQL'], 'url' => null],
    ]);

    $response = $this->get(route('about'))->assertOk();
    $html = (string) $response->getContent();

    $response
        ->assertSee('https://github.com/example/atlas', false)
        ->assertSee('rel="noopener noreferrer nofollow"', false);

    expect(substr_count($html, 'rel="noopener noreferrer nofollow"'))->toBe(1)
        ->and($html)->not->toContain('draw-frame')
        ->and($html)->not->toContain('exp-ghost-stroke');
});

test('the capabilities section renders every configured domain cleanly without mind-map gimmicks', function () {
    $domains = AuthorProfile::fromConfig()->expertise;

    $response = $this->get(route('about'))->assertOk();
    $html = (string) $response->getContent();

    $response
        ->assertSee('id="expertise-heading"', false)
        ->assertSeeInOrder(['04', 'Capabilities']);

    foreach ($domains as $domain) {
        $response->assertSee($domain['title']);
        $response->assertSee($domain['description']);
    }

    expect($html)
        ->not->toContain('data-skills-stage')
        ->not->toContain('skills-wire')
        ->not->toContain('cap-card__spot');
});

test('recent writing renders published post cards when posts exist and hides when empty', function () {
    $this->get(route('about'))
        ->assertOk()
        ->assertDontSee('id="about-writing"', false);

    $post = Post::factory()->published()->create(['title' => 'Designing reversible migrations']);

    $this->get(route('about'))
        ->assertOk()
        ->assertSee('id="about-writing"', false)
        ->assertSee($post->title);
});
