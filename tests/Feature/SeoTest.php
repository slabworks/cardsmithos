<?php

use App\Models\BusinessSettings;
use App\Models\RepairAttempt;
use App\Models\Submission;

test('the home page includes default seo tags and branding assets', function () {
    $title = e(config('cardsmithos.title').' - '.config('app.name'));

    $this->get(route('home'))
        ->assertSee('<title>'.$title.'</title>', false)
        ->assertSee('<meta data-inertia="description" name="description" content="'.e(config('cardsmithos.description')).'"', false)
        ->assertSee('name="robots" content="index, follow"', false)
        ->assertSee('<link data-inertia="canonical" rel="canonical" href="'.route('home').'"', false)
        ->assertSee('property="og:title" content="'.$title.'"', false)
        ->assertSee('property="og:image" content="'.url('/og.webp').'"', false)
        ->assertSee('property="og:image:type" content="image/webp"', false)
        ->assertSee('property="og:image:width" content="1200"', false)
        ->assertSee('property="og:image:height" content="630"', false)
        ->assertSee('name="twitter:card" content="summary_large_image"', false)
        ->assertSee('"@type":"SoftwareApplication"', false)
        ->assertSee('"price":"0.00"', false)
        ->assertSee('/favicon.ico', false)
        ->assertSee('type="image/png"', false)
        ->assertSee('/apple-touch-icon.png', false);
});

test('the open graph image is a 1200 by 630 webp', function () {
    $image = getimagesize(public_path('og.webp'));

    expect($image)->not->toBeFalse()
        ->and($image[0])->toBe(1200)
        ->and($image[1])->toBe(630)
        ->and($image['mime'])->toBe('image/webp');
});

test('the directory publishes indexable metadata', function () {
    $this->get(route('directory.index'))
        ->assertSee('<title>'.e('Find a card repair shop - '.config('app.name')).'</title>', false)
        ->assertSee('name="robots" content="index, follow"', false)
        ->assertSee('<link data-inertia="canonical" rel="canonical" href="'.route('directory.index').'"', false)
        ->assertSee('"@type":"CollectionPage"', false);
});

test('a listed shop publishes its own indexable metadata', function () {
    BusinessSettings::factory()->listed()->create([
        'company_name' => 'Slabworks',
        'store_slug' => 'slabworks',
        'bio' => 'We restore vintage holos and press creases. '.str_repeat('Careful work on every card. ', 12).'</script><script>alert(1)</script>',
        'location_name' => 'Toronto',
        'country' => 'CA',
        'contact_email' => 'hello@slabworks.ca',
        'instagram_handle' => '@slabworks',
        'mailing_address' => '123 Secret Lane, Toronto ON M5V 1A1',
    ]);

    $this->get(route('directory.show', 'slabworks'))
        ->assertSee('<title>'.e('Slabworks - '.config('app.name')).'</title>', false)
        ->assertSee('name="description" content="We restore vintage holos and press creases. Careful work on every card. Careful work on every card. Careful work on every card. Careful work on every card. C..."', false)
        ->assertSee('name="robots" content="index, follow"', false)
        ->assertSee('<link data-inertia="canonical" rel="canonical" href="'.route('directory.show', 'slabworks').'"', false)
        ->assertSee('property="og:type" content="profile"', false)
        ->assertSee('"@type":"ProfessionalService"', false)
        ->assertSee('https://instagram.com/slabworks', false)
        ->assertDontSee('name="description" content="We restore vintage holos and press creases. Careful work on every card. Careful work on every card. Careful work on every card. Careful work on every card. Ca', false)
        ->assertDontSee('123 Secret Lane')
        ->assertDontSee('</script><script>', false);
});

test('a shop without a bio describes its location', function () {
    BusinessSettings::factory()->listed()->create([
        'company_name' => 'Slabworks',
        'store_slug' => 'slabworks',
        'bio' => '   ',
        'location_name' => 'Toronto',
        'country' => 'CA',
    ]);

    $this->get(route('directory.show', 'slabworks'))
        ->assertSee('name="description" content="Slabworks is a trading card repair and restoration shop in Toronto, CA."', false);
});

test('filtered directory pages stay out of the index and point at the directory', function () {
    BusinessSettings::factory()->listed()->create([
        'company_name' => 'Toronto Cards',
        'store_slug' => 'toronto',
        'location_name' => 'Toronto',
        'country' => 'CA',
    ]);

    $this->get(route('directory.index', ['search' => 'toronto']))
        ->assertSee('name="robots" content="noindex, follow"', false)
        ->assertSee('<link data-inertia="canonical" rel="canonical" href="'.route('directory.index').'"', false)
        ->assertDontSee('"@type":"CollectionPage"', false);
});

test('the login page tells crawlers not to index it', function () {
    $this->get(route('login'))
        ->assertSee('name="robots" content="noindex, nofollow"', false);
});

test('the customer portal tells crawlers not to index it', function () {
    $submission = Submission::factory()->withSignedWaiver()->create();

    $this->get(route('portal.show', $submission))
        ->assertSee('name="robots" content="noindex, nofollow"', false)
        ->assertDontSee('"@type":"SoftwareApplication"', false);
});

test('later directory pages stay out of the index', function () {
    BusinessSettings::factory()->listed()->count(13)->create();

    $this->get(route('directory.index', ['page' => 2]))
        ->assertSee('name="robots" content="noindex, follow"', false)
        ->assertSee('<link data-inertia="canonical" rel="canonical" href="'.route('directory.index').'"', false);
});

test('the sitemap lists public pages and listed shops as xml', function () {
    $listed = BusinessSettings::factory()->listed()->create([
        'company_name' => 'Slabworks',
        'store_slug' => 'slabworks',
    ]);
    BusinessSettings::factory()->create([
        'company_name' => 'Hidden Shop',
        'store_slug' => 'hidden',
        'is_listed_in_directory' => false,
    ]);

    $this->get(route('sitemap'))
        ->assertHeader('content-type', 'application/xml; charset=UTF-8')
        ->assertSee('<?xml version="1.0" encoding="UTF-8"?>', false)
        ->assertSee(route('home'), false)
        ->assertSee(route('directory.index'), false)
        ->assertSee(route('directory.show', 'slabworks'), false)
        ->assertSee('<lastmod>'.$listed->updated_at?->toDateString().'</lastmod>', false)
        ->assertDontSee(route('directory.show', 'hidden'), false);
});

test('robots.txt points crawlers at the sitemap', function () {
    expect(file_get_contents(public_path('robots.txt')))
        ->toContain('Sitemap: https://cardsmithos.com/sitemap.xml');
});

test('public repairs and directory pages serve distinct crawler-readable social images', function () {
    $attempt = RepairAttempt::factory()->create();
    $shop = BusinessSettings::factory()->listed()->create(['store_slug' => 'preview-shop']);
    $images = [];
    foreach ([route('repair-bible.index'), route('repair-bible.set', $attempt->set), route('repair-bible.show', $attempt), route('directory.index'), route('directory.show', $shop->store_slug)] as $url) {
        $page = $this->get($url)->assertOk();
        preg_match('/property="og:image" content="([^"]+)"/', $page->getContent(), $match);
        $image = html_entity_decode($match[1]);
        $page->assertSee('name="twitter:image" content="'.e($image).'"', false);
        $response = $this->get($image)->assertOk()->assertHeader('content-type', 'image/png');
        $dimensions = getimagesizefromstring($response->getContent());
        expect([$dimensions[0], $dimensions[1]])->toBe([1200, 630]);
        $images[] = hash('sha256', $response->getContent());
    }
    expect(array_unique($images))->toHaveCount(5);
    $this->get('/social-preview.png?title=test')->assertForbidden();
});
