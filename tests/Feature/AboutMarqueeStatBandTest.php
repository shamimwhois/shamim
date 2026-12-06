<?php

/*
|--------------------------------------------------------------------------
| About :: stat band (and absence of decorative marquees)
|--------------------------------------------------------------------------
*/

test('the stat band renders every configured figure cleanly without marquee or count-up gimmicks', function () {
    $view = $this->get(route('about'))->assertOk()->getContent();

    expect($view)
        ->toContain('09')
        ->toContain('30+')
        ->toContain('40M')
        ->toContain('12')
        ->not->toContain('data-countup')
        ->not->toContain('cta-marquee')
        ->not->toContain('expertise-marquee');

    foreach (config('portfolio.author.stats') as $stat) {
        expect($view)->toContain($stat['label']);
    }
});

test('non-numeric stat values render verbatim', function () {
    config()->set('portfolio.author.stats', [
        ['label' => 'Uptime', 'value' => 'ALL the nines'],
    ]);

    $view = $this->get(route('about'))->assertOk()->getContent();

    expect($view)->toContain('ALL the nines')
        ->and($view)->not->toContain('data-countup');
});
