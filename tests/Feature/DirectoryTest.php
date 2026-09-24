<?php

use App\Models\BusinessSettings;
use Inertia\Testing\AssertableInertia as Assert;

test('the directory lists shops that opted in', function () {
    BusinessSettings::factory()->listed()->create(['company_name' => 'Slabworks', 'store_slug' => 'slabworks']);
    BusinessSettings::factory()->create(['company_name' => 'Hidden Shop', 'store_slug' => 'hidden']);
    BusinessSettings::factory()->create(['company_name' => 'No Slug', 'store_slug' => null, 'is_listed_in_directory' => true]);

    $this->get(route('directory.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('directory/index')
            ->has('shops.data', 1)
            ->where('shops.data.0.name', 'Slabworks')
            ->where('shops.data.0.slug', 'slabworks'));
});

test('the directory never exposes rates', function () {
    BusinessSettings::factory()->listed()->hourly(80)->flat(30)->withTax()->create([
        'store_slug' => 'rates',
        'mailing_address' => '123 Secret Lane, Toronto ON M5V 1A1',
    ]);

    $response = $this->get(route('directory.index'))->assertOk();

    $props = $response->viewData('page')['props']['shops']['data'][0];

    expect($props)->not->toHaveKeys(['hourly_rate', 'default_fixed_rate', 'tax_rate', 'currency', 'team_id', 'mailing_address', 'mailingAddress'])
        ->and($response->getContent())->not->toContain('123 Secret Lane');
});

test('the directory can be filtered by country and searched by name or location', function () {
    BusinessSettings::factory()->listed()->create(['company_name' => 'Toronto Cards', 'location_name' => 'Toronto', 'country' => 'CA', 'store_slug' => 'toronto']);
    BusinessSettings::factory()->listed()->create(['company_name' => 'Austin Restoration', 'location_name' => 'Austin', 'country' => 'US', 'store_slug' => 'austin']);

    $this->get(route('directory.index', ['country' => 'us']))
        ->assertInertia(fn (Assert $page) => $page
            ->has('shops.data', 1)
            ->where('shops.data.0.slug', 'austin')
            ->where('filters.country', 'US'));

    $this->get(route('directory.index', ['search' => 'toronto']))
        ->assertInertia(fn (Assert $page) => $page
            ->has('shops.data', 1)
            ->where('shops.data.0.slug', 'toronto'));

    $this->get(route('directory.index'))
        ->assertInertia(fn (Assert $page) => $page->where('countries', ['CA', 'US']));
});

test('a listed shop has a public profile with contact info', function () {
    BusinessSettings::factory()->listed()->create([
        'company_name' => 'Slabworks',
        'store_slug' => 'slabworks',
        'contact_email' => 'hello@slabworks.ca',
        'instagram_handle' => 'slabworks',
        'mailing_address' => '123 Secret Lane, Toronto ON M5V 1A1',
    ]);

    $this->get(route('directory.show', 'slabworks'))
        ->assertOk()
        ->assertDontSee('123 Secret Lane')
        ->assertInertia(fn (Assert $page) => $page
            ->component('directory/show')
            ->where('shop.name', 'Slabworks')
            ->where('shop.contactEmail', 'hello@slabworks.ca')
            ->where('shop.instagramHandle', 'slabworks')
            ->missing('shop.hourly_rate')
            ->missing('shop.mailing_address')
            ->missing('shop.mailingAddress'));
});

test('an unlisted shop profile is not found', function () {
    BusinessSettings::factory()->create(['store_slug' => 'private-shop', 'is_listed_in_directory' => false]);

    $this->get(route('directory.show', 'private-shop'))->assertNotFound();
});
