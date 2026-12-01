<?php

use App\Actions\Inquiries\CanadaPostBoxPrices;
use App\Http\Middleware\HandleInertiaRequests;
use App\Models\BusinessSettings;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

function publishedBoxTable(): string
{
    return '<html><body><p>Unrelated price: $999.00</p><table><caption>Box sizes and costs</caption>
    <thead><tr><th></th><td></td><th>Extra small</th><th>Small (2026)</th><th>Medium</th><th>Large</th></tr></thead>
    <tbody>
    <tr><th>Dimensions: Length x Width x Height</th><td>22.5 cm x 15.5 cm x 7.62 cm (inches)</td><td>32cm x 24 cm x 8 cm</td><td>37.9 cm x 26 cm x 12 cm</td><td>40.3 cm x 29.8 cm x 18.7 cm</td></tr>
    <tr><th>Max. weight</th><td>up to 5 kg</td><td>up to 5 kg</td><td>up to 5 kg</td><td>up to 5 kg</td></tr>
    <tr><th><span>Price</span></th><td><span>$19.99</span></td><td>$22.99</td><td>$25.99</td><td>$33.99</td></tr>
    </tbody></table></body></html>';
}

test('published shipping prices refresh atomically and appear on the inquiry page without another fetch', function () {
    config(['cardsmithos.inquiries.enabled' => true]);
    $this->travelTo(now()->setDate(2026, 11, 10));
    Http::preventStrayRequests();
    Http::fake([CanadaPostBoxPrices::SOURCE_URL => Http::response(publishedBoxTable())]);
    $shop = BusinessSettings::factory()->listed()->create();

    $this->artisan('shipping:refresh-prices')->assertSuccessful();

    expect(Cache::get(CanadaPostBoxPrices::CACHE_KEY))->toMatchArray([
        'checkedAt' => '2026-11-10',
        'boxes' => [
            ['label' => 'Extra small', 'price' => 19.99, 'dimensions' => '22.5 × 15.5 × 7.62 cm'],
            ['label' => 'Small', 'price' => 22.99, 'dimensions' => '32 × 24 × 8 cm'],
            ['label' => 'Medium', 'price' => 25.99, 'dimensions' => '37.9 × 26 × 12 cm'],
            ['label' => 'Large', 'price' => 33.99, 'dimensions' => '40.3 × 29.8 × 18.7 cm'],
        ],
    ]);
    $this->get(route('inquiry.create', $shop->store_slug), [
        'X-Inertia' => 'true',
        'X-Inertia-Version' => app(HandleInertiaRequests::class)->version(Request::create('/')),
    ])->assertJsonPath('props.shippingPrices.checkedAt', '2026-11-10')
        ->assertJsonPath('props.shippingPrices.boxes.0.price', 19.99);
    Http::assertSentCount(1);
});

test('failed shipping checks retain all previous prices and the last successful check date', function (string $failure) {
    Http::preventStrayRequests();
    $previous = app(CanadaPostBoxPrices::class)->current();
    Cache::forever(CanadaPostBoxPrices::CACHE_KEY, $previous);
    $response = match ($failure) {
        'timeout' => Http::failedConnection(),
        'http error' => Http::response('Unavailable', 503),
        'missing table' => Http::response('<html>Page moved. $19.99</html>'),
        'changed columns' => Http::response(str_replace('<th>Medium</th>', '<th>New box</th>', publishedBoxTable())),
        'ambiguous table' => Http::response(publishedBoxTable().publishedBoxTable()),
        'invalid price' => Http::response(str_replace('$25.99', 'Unavailable', publishedBoxTable())),
        'changed weight limit' => Http::response(str_replace('up to 5 kg', 'up to 3 kg', publishedBoxTable())),
        'missing dimensions' => Http::response(str_replace('32cm x 24 cm x 8 cm', 'See details', publishedBoxTable())),
    };
    Http::fake([CanadaPostBoxPrices::SOURCE_URL => $response]);

    $this->artisan('shipping:refresh-prices')->assertFailed();

    expect(Cache::get(CanadaPostBoxPrices::CACHE_KEY))->toBe($previous);
})->with(['timeout', 'http error', 'missing table', 'changed columns', 'ambiguous table', 'invalid price', 'changed weight limit', 'missing dimensions']);

test('inquiries use dated baseline prices when no successful refresh is cached', function () {
    config(['cardsmithos.inquiries.enabled' => true]);
    Http::preventStrayRequests();
    Http::fake();
    Cache::forget(CanadaPostBoxPrices::CACHE_KEY);
    $shop = BusinessSettings::factory()->listed()->create();

    $this->get(route('inquiry.create', $shop->store_slug), [
        'X-Inertia' => 'true',
        'X-Inertia-Version' => app(HandleInertiaRequests::class)->version(Request::create('/')),
    ])->assertJsonPath('props.shippingPrices.checkedAt', '2026-11-08')
        ->assertJsonPath('props.shippingPrices.boxes.0.price', 18.99)
        ->assertJsonCount(4, 'props.shippingPrices.boxes');

    Http::assertNothingSent();
});

test('shipping prices use the baseline when a cached box price is malformed', function () {
    Cache::forever(CanadaPostBoxPrices::CACHE_KEY, [
        'checkedAt' => '2026-11-10',
        'boxes' => [['label' => 'Extra small', 'price' => 'Unavailable', 'dimensions' => '22.5 × 15.5 × 7.62 cm']],
    ]);

    $prices = app(CanadaPostBoxPrices::class)->current();

    expect($prices['checkedAt'])->toBe('2026-11-08')
        ->and($prices['boxes'])->toHaveCount(4);
});

test('shipping price checks run daily with a single server lock and no overlap', function () {
    config(['cardsmithos.inquiries.enabled' => true]);
    $event = collect(app(Schedule::class)->events())->first(fn ($event) => str_contains($event->command ?? '', 'shipping:refresh-prices'));

    expect($event)->not->toBeNull()
        ->expression->toBe('0 6 * * *')
        ->timezone->toBe('UTC')
        ->onOneServer->toBeTrue()
        ->withoutOverlapping->toBeTrue();
});
