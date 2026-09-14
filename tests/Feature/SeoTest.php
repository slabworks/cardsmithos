<?php

test('the home page includes default seo tags and branding assets', function () {
    $this->get(route('home'))
        ->assertOk()
        ->assertSee(config('cardsmithos.description'), false)
        ->assertSee('/og.webp', false)
        ->assertSee('/favicon.ico', false)
        ->assertSee('type="image/png"', false)
        ->assertSee('/apple-touch-icon.png', false)
        ->assertSee('property="og:title"', false)
        ->assertSee('name="twitter:card"', false);
});

test('the sitemap lists public pages as xml', function () {
    $this->get(route('sitemap'))
        ->assertOk()
        ->assertSee(route('home'), false)
        ->assertSee(route('directory.index'), false)
        ->assertSee('<?xml version="1.0" encoding="UTF-8"?>', false);
});

test('robots.txt points crawlers at the sitemap', function () {
    expect(file_get_contents(public_path('robots.txt')))
        ->toContain('Sitemap: https://cardsmithos.com/sitemap.xml');
});
