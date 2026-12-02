<?php

test('the footer links to social media with icons instead of text', function () {
    config(['portfolio.social' => [
        'Facebook' => 'https://www.facebook.com/paul',
        'Flickr' => 'https://www.flickr.com/paul',
        'Instagram' => 'https://www.instagram.com/paul',
        '500px' => 'https://500px.com/paul',
        'Hidden' => '',
    ]]);

    $html = $this->get(route('home'))->assertOk()->getContent();

    foreach (['facebook', 'flickr', 'instagram', '500px'] as $network) {
        expect($html)->toContain('https://', $network);
    }

    expect($html)
        ->toContain('aria-label="Facebook"')
        ->toContain('aria-label="Flickr"')
        ->toContain('aria-label="Instagram"')
        ->toContain('aria-label="500px"')
        ->not->toContain('aria-label="Hidden"')
        ->not->toContain('>Facebook</a>')
        ->toContain('<svg');
});
