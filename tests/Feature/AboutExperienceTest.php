<?php

use App\Data\AuthorProfile;

/*
|--------------------------------------------------------------------------
| About experience timeline
|--------------------------------------------------------------------------
|
| Every employer, role, highlight, and stack chip in config('portfolio.author.experience')
| must render cleanly in document order without ghost stroke watermarks.
|
*/

test('the experience section renders the timeline heading and marker', function () {
    $this->get(route('about'))
        ->assertOk()
        ->assertSee('id="experience-heading"', false)
        ->assertSee('Career timeline')
        ->assertSeeInOrder(['05', 'Experience']);
});

test('every configured employer, role, highlight, and stack chip reaches the page', function () {
    $experience = AuthorProfile::fromConfig()->experience;

    expect($experience)->not->toBeEmpty('The about experience section renders from config; an empty config renders an empty section.');

    $response = $this->get(route('about'))->assertOk();
    $html = $response->getContent();

    foreach ($experience as $employer) {
        $response->assertSee($employer['company']);
        $response->assertSee($employer['period']);

        foreach ($employer['roles'] as $role) {
            $response->assertSee($role['title']);
            $response->assertSee($role['period']);

            foreach ($role['highlights'] as $highlight) {
                $response->assertSee($highlight['text']);

                foreach ($highlight['stack'] as $tech) {
                    $response->assertSee($tech);
                }
            }
        }
    }

    expect(substr_count($html, 'aria-labelledby="experience-heading"'))->toBe(1)
        ->and($html)->toContain('<article')
        ->and($html)->not->toContain('exp-ghost-stroke')
        ->and($html)->not->toContain('exp-ordinal-stroke');
});

test('contact is the last numbered section after experience and selected work', function () {
    $html = $this->get(route('about'))->assertOk()->getContent();

    $experience = strpos((string) $html, 'aria-labelledby="experience-heading"');
    $work = strpos((string) $html, 'aria-labelledby="work-heading"');
    $contact = strpos((string) $html, 'aria-labelledby="contact-heading"');

    expect($experience)->toBeGreaterThan(0)
        ->and($work)->toBeGreaterThan($experience)
        ->and($contact)->toBeGreaterThan($work);
});
