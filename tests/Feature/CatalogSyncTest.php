<?php

use App\Enums\Tcg;
use App\Models\CatalogCard;
use App\Models\CatalogSet;
use GuzzleHttp\Promise\PromiseInterface;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Sleep;
use League\Flysystem\UnableToWriteFile;

beforeEach(function () {
    config(['services.scrydex.images' => true]);
});

test('the catalog import keeps english and japanese cards and stores each front image once', function () {
    $catalog = [
        'pokemon' => [
            'sets' => [
                catalogExpansion('base1', 'Base', 'EN', 1),
                catalogExpansion('m1s_ja', 'メガシンフォニア', 'JA', 1),
                catalogExpansion('fr1', 'Set de Base', 'FR', 1),
                catalogExpansion('pgo', 'Pokemon GO', 'EN', 1, true),
            ],
            'cards' => [
                'base1' => [catalogCard('base1-4', 'Charizard')],
                'm1s_ja' => [catalogCard('m1s_ja-1', 'リザードン', 'JA')],
                'fr1' => [catalogCard('fr1-1', 'Dracaufeu', 'FR')],
                'pgo' => [catalogCard('pgo-1', 'Pocket Pikachu')],
            ],
        ],
    ];

    $log = fakeCatalogSync($catalog);

    $this->artisan('catalog:sync')->assertSuccessful();

    $base = CatalogSet::query()->where('external_id', 'base1')->first();
    $charizard = CatalogCard::query()->where('external_id', 'base1-4')->first();
    $japanese = CatalogCard::query()->where('external_id', 'm1s_ja-1')->first();

    expect($base)->not->toBeNull()
        ->and($base->language_code)->toBe('EN')
        ->and($base->released_on?->toDateString())->toBe('1999-01-09')
        ->and($base->synced_at)->not->toBeNull()
        ->and($charizard?->name)->toBe('Charizard')
        ->and($charizard?->image_path)->toBe('catalog/pokemon/base1-4')
        ->and($japanese?->language_code)->toBe('JA')
        ->and(CatalogCard::query()->whereIn('external_id', ['fr1-1', 'pgo-1'])->exists())->toBeFalse()
        ->and(CatalogSet::query()->whereIn('external_id', ['fr1', 'pgo'])->exists())->toBeFalse()
        ->and($log->urls[0])->toContain('/pokemon/v1/expansions')
        ->and(catalogUrlCount($log, '/yugioh/'))->toBe(0)
        ->and(catalogUrlCount($log, '/gundam/v1/expansions'))->toBeGreaterThan(0)
        ->and(catalogUrlCount($log, '/base1-4/large'))->toBe(1)
        ->and(catalogUrlCount($log, '/base1-4/small'))->toBe(0)
        ->and(collect($log->urls)->contains(fn (string $url): bool => str_contains($url, 'prices')))->toBeFalse();

    expect(Storage::disk('s3')->get('catalog/pokemon/base1-4'))->toBe('jpeg-bytes');

    Http::assertSent(function (Request $request): bool {
        return str_contains($request->url(), '/pokemon/v1/expansions')
            && ! str_contains($request->url(), '/cards')
            && $request->hasHeader('X-Api-Key', 'test-key')
            && $request->hasHeader('X-Team-ID', 'test-team')
            && str_contains($request->url(), 'select=')
            && str_contains($request->url(), 'page_size=100');
    });
});

test('a missing card image lets the import finish the set', function () {
    $luffy = catalogCard('OP01-001', 'Monkey D. Luffy');
    $missingImage = 'https://images.scrydex.com/onepiece/OP01-001/large';
    $luffy['images'][0]['large'] = $missingImage;
    $catalog = [
        'one_piece' => [
            'sets' => [catalogExpansion('OP01', 'Romance Dawn', 'EN', 2)],
            'cards' => ['OP01' => [$luffy, catalogCard('OP01-002', 'Trafalgar Law')]],
        ],
    ];

    Http::fake([$missingImage => Http::response('Could not fetch the image', 404)]);
    fakeCatalogSync($catalog);

    $this->artisan('catalog:sync')->assertSuccessful();

    $this->assertDatabaseHas(CatalogCard::class, ['external_id' => 'OP01-001', 'image_path' => null]);
    Storage::disk('s3')->assertMissing('catalog/one_piece/OP01-001');
    Storage::disk('s3')->assertExists('catalog/one_piece/OP01-002');
    expect(CatalogSet::query()->where('external_id', 'OP01')->value('synced_at'))->not->toBeNull();
});

test('cards without front artwork are imported without downloading their back image', function () {
    $backOnly = catalogCard('OP01-001', 'Luffy');
    $backOnly['images'][0]['type'] = 'back';
    $noArtwork = catalogCard('OP01-002', 'Law');
    unset($noArtwork['images']);
    $catalog = ['one_piece' => [
        'sets' => [catalogExpansion('OP01', 'Romance Dawn', 'EN', 2)],
        'cards' => ['OP01' => [$backOnly, $noArtwork]],
    ]];
    $log = fakeCatalogSync($catalog);

    $this->artisan('catalog:sync')->assertSuccessful();

    expect(CatalogCard::query()->whereNull('image_path')->count())->toBe(2)
        ->and(CatalogSet::query()->sole()->synced_at)->not->toBeNull()
        ->and(catalogUrlCount($log, 'images.scrydex.com'))->toBe(0);
    Storage::disk('s3')->assertEmpty();
});

test('the manual sync retries rate-limited artwork and stores the successful response', function () {
    $card = catalogCard('OP01-001', 'Luffy');
    $catalog = ['one_piece' => [
        'sets' => [catalogExpansion('OP01', 'Romance Dawn', 'EN', 1)],
        'cards' => ['OP01' => [$card]],
    ]];
    Http::fake([$card['images'][0]['large'] => Http::sequence()
        ->push('Too many requests', 429)
        ->push('recovered-image', 200, ['Content-Type' => 'image/jpeg'])]);
    fakeCatalogSync($catalog);

    $this->artisan('catalog:sync')->assertSuccessful();

    $path = 'catalog/one_piece/OP01-001';
    $this->assertDatabaseHas(CatalogCard::class, ['external_id' => 'OP01-001', 'image_path' => $path]);
    expect(Storage::disk('s3')->get($path))->toBe('recovered-image')
        ->and(CatalogSet::query()->sole()->synced_at)->not->toBeNull();
});

test('disabling scrydex images skips image downloads', function () {
    config(['services.scrydex.images' => false]);

    $catalog = [
        'pokemon' => [
            'sets' => [catalogExpansion('base1', 'Base', 'EN', 1)],
            'cards' => ['base1' => [catalogCard('base1-4', 'Charizard')]],
        ],
    ];

    $log = fakeCatalogSync($catalog);

    $this->artisan('catalog:sync', [
        '--exclude' => ['lorcana', 'gundam', 'one_piece', 'riftbound'],
    ])->assertSuccessful();

    expect(CatalogCard::query()->where('external_id', 'base1-4')->value('image_path'))->toBeNull()
        ->and(catalogUrlCount($log, 'images.scrydex.com'))->toBe(0)
        ->and(Storage::disk('s3')->exists('catalog/pokemon/base1-4'))->toBeFalse();
});

test('a failed image write leaves the set open for the next manual sync', function () {
    $catalog = ['one_piece' => [
        'sets' => [catalogExpansion('OP01', 'Romance Dawn', 'EN', 2)],
        'cards' => ['OP01' => [catalogCard('OP01-001', 'Luffy'), catalogCard('OP01-002', 'Law')]],
    ]];
    $log = fakeCatalogSync($catalog);
    $disk = Storage::disk('s3');
    $path = 'catalog/one_piece/OP01-002';
    // A directory at the file path makes the fake disk reject this write.
    $disk->makeDirectory($path);

    expect(fn () => $this->artisan('catalog:sync')->run())->toThrow(UnableToWriteFile::class);

    $this->assertDatabaseHas(CatalogSet::class, ['external_id' => 'OP01', 'synced_at' => null]);
    $this->assertDatabaseHas(CatalogCard::class, ['external_id' => 'OP01-002', 'image_path' => null]);
    $disk->assertExists('catalog/one_piece/OP01-001');

    $disk->deleteDirectory($path);
    $this->artisan('catalog:sync')->assertSuccessful();

    $disk->assertExists($path);
    $this->assertDatabaseHas(CatalogCard::class, ['external_id' => 'OP01-002', 'image_path' => $path]);
    expect(CatalogCard::query()->count())->toBe(2)
        ->and(CatalogSet::query()->sole()->synced_at)->not->toBeNull()
        ->and(catalogUrlCount($log, '/OP01-001/large'))->toBe(1);
});

test('a later run skips an unchanged set and imports a new one', function () {
    $catalog = [
        'pokemon' => [
            'sets' => [
                catalogExpansion('base1', 'Base', 'EN', 1),
            ],
            'cards' => [
                'base1' => [catalogCard('base1-4', 'Charizard')],
            ],
        ],
    ];

    $log = fakeCatalogSync($catalog);

    $this->artisan('catalog:sync', [
        '--exclude' => ['lorcana', 'gundam', 'one_piece', 'riftbound'],
    ])->assertSuccessful();

    $cardRequests = catalogUrlCount($log, '/expansions/base1/cards');
    $imageRequests = catalogUrlCount($log, '/base1-4/large');

    $catalog['pokemon']['sets'][] = catalogExpansion('sv1', 'Scarlet & Violet', 'EN', 1);
    $catalog['pokemon']['cards']['sv1'] = [catalogCard('sv1-1', 'Sprigatito')];

    $this->artisan('catalog:sync', [
        '--exclude' => ['lorcana', 'gundam', 'one_piece', 'riftbound'],
    ])->assertSuccessful();

    expect(catalogUrlCount($log, '/expansions/base1/cards'))->toBe($cardRequests)
        ->and(catalogUrlCount($log, '/base1-4/large'))->toBe($imageRequests)
        ->and(CatalogCard::query()->where('external_id', 'sv1-1')->exists())->toBeTrue()
        ->and(CatalogSet::query()->where('external_id', 'base1')->first()?->synced_at)->not->toBeNull();
});

test('two games can import the same external set and card identifiers independently', function () {
    $catalog = [
        'pokemon' => [
            'sets' => [catalogExpansion('first', 'Base', 'EN', 1)],
            'cards' => ['first' => [catalogCard('001', 'Bulbasaur')]],
        ],
        'lorcana' => [
            'sets' => [catalogExpansion('first', 'First Chapter', 'EN', 1)],
            'cards' => ['first' => [catalogCard('001', 'Ariel')]],
        ],
    ];
    fakeCatalogSync($catalog);

    $this->artisan('catalog:sync')->assertSuccessful();

    $pokemon = CatalogSet::query()->where('game', Tcg::Pokemon)->sole();
    $lorcana = CatalogSet::query()->where('game', Tcg::Lorcana)->sole();
    $this->assertDatabaseHas(CatalogCard::class, [
        'catalog_set_id' => $pokemon->id, 'name' => 'Bulbasaur', 'image_path' => 'catalog/pokemon/001',
    ]);
    $this->assertDatabaseHas(CatalogCard::class, [
        'catalog_set_id' => $lorcana->id, 'name' => 'Ariel', 'image_path' => 'catalog/lorcana/001',
    ]);
    Storage::disk('s3')->assertExists(['catalog/pokemon/001', 'catalog/lorcana/001']);
});

test('checking a game for releases uses a bounded number of set lookups', function () {
    $sets = CatalogSet::factory()->count(99)->create(['remote_total' => 1]);
    $expansions = $sets->map(fn (CatalogSet $set) => catalogExpansion($set->external_id, $set->name, 'EN', 1))->all();
    $expansions[] = catalogExpansion('sv1', 'Scarlet & Violet', 'EN', 1);
    $catalog = ['pokemon' => [
        'sets' => $expansions,
        'cards' => ['sv1' => [catalogCard('sv1-1', 'Sprigatito')]],
    ]];

    fakeCatalogSync($catalog, pageSize: 100);
    DB::enableQueryLog();

    $this->artisan('catalog:sync')
        ->expectsOutputToContain('Synced 1 sets. Skipped 99 sets')
        ->assertSuccessful();

    $setReads = catalogReadCount('catalog_sets');
    DB::disableQueryLog();

    expect($setReads)->toBeLessThanOrEqual(2);
    $this->assertDatabaseHas(CatalogCard::class, ['external_id' => 'sv1-1']);
});

test('a page of new or previously imported cards needs at most one card lookup', function () {
    $cards = array_map(fn (int $number) => catalogCard("sv1-{$number}", "Card {$number}"), range(1, 99));
    $catalog = ['pokemon' => [
        'sets' => [catalogExpansion('sv1', 'Scarlet & Violet', 'EN', 99)],
        'cards' => ['sv1' => $cards],
    ]];

    config(['services.scrydex.images' => false]);
    fakeCatalogSync($catalog, pageSize: 100);
    DB::enableQueryLog();

    $this->artisan('catalog:sync')->expectsOutputToContain('Wrote 99 cards')->assertSuccessful();
    $newCardReads = catalogReadCount('catalog_cards');

    $catalog['pokemon']['sets'][0]['total'] = 100;
    $catalog['pokemon']['cards']['sv1'][0]['name'] = 'Updated name';
    $catalog['pokemon']['cards']['sv1'][] = catalogCard('sv1-100', 'New release');
    DB::flushQueryLog();

    $this->artisan('catalog:sync')->expectsOutputToContain('Wrote 2 cards')->assertSuccessful();
    $updatedCardReads = catalogReadCount('catalog_cards');
    DB::disableQueryLog();

    expect($newCardReads)->toBeLessThanOrEqual(1)
        ->and($updatedCardReads)->toBeLessThanOrEqual(1);
    $this->assertDatabaseHas(CatalogCard::class, ['external_id' => 'sv1-1', 'name' => 'Updated name']);
    $this->assertDatabaseHas(CatalogCard::class, ['external_id' => 'sv1-100', 'name' => 'New release']);
});

test('exclude skips that game', function () {
    $catalog = [
        'pokemon' => [
            'sets' => [catalogExpansion('base1', 'Base', 'EN', 1)],
            'cards' => ['base1' => [catalogCard('base1-4', 'Charizard')]],
        ],
        'lorcana' => [
            'sets' => [catalogExpansion('TFC', 'The First Chapter', 'EN', 1)],
            'cards' => ['TFC' => [catalogCard('TFC-1', 'Elsa')]],
        ],
    ];

    $log = fakeCatalogSync($catalog);

    $this->artisan('catalog:sync', ['--exclude' => ['pokemon']])->assertSuccessful();

    expect(CatalogCard::query()->where('external_id', 'TFC-1')->value('game'))->toBe(Tcg::Lorcana)
        ->and(CatalogCard::query()->where('game', Tcg::Pokemon)->exists())->toBeFalse()
        ->and(catalogUrlCount($log, '/pokemon/v1/'))->toBe(0);
});

test('limit stops early and leaves the set unsynced', function () {
    $catalog = [
        'pokemon' => [
            'sets' => [catalogExpansion('base1', 'Base', 'EN', 3)],
            'cards' => [
                'base1' => [
                    catalogCard('base1-4', 'Charizard'),
                    catalogCard('base1-5', 'Blastoise'),
                    catalogCard('base1-6', 'Venusaur'),
                ],
            ],
        ],
    ];

    fakeCatalogSync($catalog);

    $this->artisan('catalog:sync', [
        '--limit' => 1,
        '--exclude' => ['lorcana', 'gundam', 'one_piece', 'riftbound'],
    ])->assertSuccessful();

    expect(CatalogCard::query()->count())->toBe(1)
        ->and(CatalogCard::query()->value('name'))->toBe('Charizard')
        ->and(CatalogSet::query()->where('external_id', 'base1')->first()?->synced_at)->toBeNull();

    $this->artisan('catalog:sync', [
        '--exclude' => ['lorcana', 'gundam', 'one_piece', 'riftbound'],
    ])->assertSuccessful();

    expect(CatalogCard::query()->count())->toBe(3)
        ->and(CatalogSet::query()->where('external_id', 'base1')->first()?->synced_at)->not->toBeNull();
});

test('english sets are imported before japanese sets', function () {
    $catalog = [
        'pokemon' => [
            'sets' => [
                catalogExpansion('m1s_ja', 'メガシンフォニア', 'JA', 1),
                catalogExpansion('base1', 'Base', 'EN', 1),
            ],
            'cards' => [
                'm1s_ja' => [catalogCard('m1s_ja-1', 'リザードン', 'JA')],
                'base1' => [catalogCard('base1-4', 'Charizard')],
            ],
        ],
    ];

    fakeCatalogSync($catalog);

    $this->artisan('catalog:sync', [
        '--limit' => 1,
        '--exclude' => ['lorcana', 'gundam', 'one_piece', 'riftbound'],
    ])->assertSuccessful();

    expect(CatalogCard::query()->value('name'))->toBe('Charizard')
        ->and(CatalogCard::query()->where('language_code', 'JA')->exists())->toBeFalse();
});

test('pokemon is synced before the other games when the run is limited', function () {
    $catalog = [
        'pokemon' => [
            'sets' => [catalogExpansion('base1', 'Base', 'EN', 1)],
            'cards' => ['base1' => [catalogCard('base1-4', 'Charizard')]],
        ],
        'lorcana' => [
            'sets' => [catalogExpansion('TFC', 'The First Chapter', 'EN', 1)],
            'cards' => ['TFC' => [catalogCard('TFC-1', 'Elsa')]],
        ],
    ];

    $log = fakeCatalogSync($catalog);

    $this->artisan('catalog:sync', ['--limit' => 1])->assertSuccessful();

    expect(CatalogCard::query()->where('game', Tcg::Pokemon)->value('name'))->toBe('Charizard')
        ->and(CatalogCard::query()->where('game', Tcg::Lorcana)->exists())->toBeFalse()
        ->and(catalogUrlCount($log, '/lorcana/'))->toBe(0);
});

test('the catalog import only runs on demand', function () {
    $event = collect(app(Schedule::class)->events())
        ->first(fn ($event) => str_contains((string) $event->command, 'catalog:sync'));

    expect($event)->toBeNull();
});

test('excluding magic still imports the other games', function () {
    $catalog = [
        'pokemon' => [
            'sets' => [catalogExpansion('base1', 'Base', 'EN', 1)],
            'cards' => ['base1' => [catalogCard('base1-4', 'Charizard')]],
        ],
    ];

    fakeCatalogSync($catalog);

    $this->artisan('catalog:sync', [
        '--exclude' => ['magic'],
    ])->assertSuccessful();

    expect(CatalogCard::query()->where('name', 'Charizard')->exists())->toBeTrue();
});

test('an unknown game fails the sync before any request', function () {
    config([
        'services.scrydex.key' => 'test-key',
        'services.scrydex.team_id' => 'test-team',
    ]);

    Http::preventStrayRequests();
    Http::fake();

    $this->artisan('catalog:sync', ['--exclude' => ['sports']])
        ->expectsOutputToContain('Unknown game [sports]')
        ->assertFailed();

    Http::assertNothingSent();
});

test('missing scrydex credentials fail the sync before any request', function () {
    config([
        'services.scrydex.key' => null,
        'services.scrydex.team_id' => null,
    ]);

    Http::preventStrayRequests();
    Http::fake();

    $this->artisan('catalog:sync')
        ->expectsOutputToContain('SCRYDEX_API_KEY')
        ->assertFailed();

    Http::assertNothingSent();
});

/**
 * @param  array<string, array{sets: list<array<string, mixed>>, cards: array<string, list<array<string, mixed>>>}>  $catalog
 */
function fakeCatalogSync(array &$catalog, int $pageSize = 1): stdClass
{
    $log = new stdClass;
    $log->urls = [];

    Sleep::fake();
    Storage::fake('s3');

    config([
        'services.scrydex.key' => 'test-key',
        'services.scrydex.team_id' => 'test-team',
        'services.scrydex.url' => 'https://api.scrydex.com',
    ]);

    Http::preventStrayRequests();
    Http::fake(function (Request $request) use (&$catalog, $log, $pageSize): PromiseInterface {
        $log->urls[] = $request->url();

        return catalogSyncResponse($request, $catalog, $pageSize);
    });

    return $log;
}

/**
 * @param  array<string, array{sets?: list<array<string, mixed>>, cards?: array<string, list<array<string, mixed>>>}>  $catalog
 */
function catalogSyncResponse(Request $request, array $catalog, int $pageSize): PromiseInterface
{
    $url = $request->url();

    if (str_contains($url, 'images.scrydex.com')) {
        return Http::response('jpeg-bytes', 200, ['Content-Type' => 'image/jpeg']);
    }

    $path = parse_url($url, PHP_URL_PATH) ?: '';
    $game = match (true) {
        str_contains($path, '/pokemon/') => 'pokemon',
        str_contains($path, '/lorcana/') => 'lorcana',
        str_contains($path, '/gundam/') => 'gundam',
        str_contains($path, '/onepiece/') => 'one_piece',
        str_contains($path, '/riftbound/') => 'riftbound',
        default => null,
    };

    if ($game === null) {
        return Http::response(['message' => 'unexpected'], 500);
    }

    $bucket = $catalog[$game] ?? ['sets' => [], 'cards' => []];
    $page = max(1, (int) ($request['page'] ?? 1));

    if (preg_match('#/expansions/([^/]+)/cards$#', $path, $matches) === 1) {
        $expansionId = rawurldecode($matches[1]);
        $cards = $bucket['cards'][$expansionId] ?? [];

        return catalogPage(is_array($cards) ? $cards : [], $page, $pageSize);
    }

    if (str_ends_with($path, '/expansions')) {
        $sets = $bucket['sets'] ?? [];

        return catalogPage(is_array($sets) ? $sets : [], $page, $pageSize);
    }

    return Http::response(['message' => 'unexpected'], 500);
}

/**
 * @param  list<array<string, mixed>>  $rows
 */
function catalogPage(array $rows, int $page, int $pageSize): PromiseInterface
{
    $rows = array_values($rows);

    return Http::response([
        'data' => array_slice($rows, ($page - 1) * $pageSize, $pageSize),
        'page' => $page,
        'pageSize' => $pageSize,
        'totalCount' => count($rows),
    ]);
}

function catalogReadCount(string $table): int
{
    return collect(DB::getQueryLog())->pluck('query')
        ->filter(fn (string $sql) => str_starts_with($sql, 'select') && str_contains($sql, $table))
        ->count();
}

function catalogUrlCount(stdClass $log, string $needle): int
{
    return count(array_filter(
        $log->urls,
        fn (string $url): bool => str_contains($url, $needle),
    ));
}

/**
 * @return array<string, mixed>
 */
function catalogExpansion(string $id, string $name, string $language, int $total, bool $online = false): array
{
    return [
        'id' => $id,
        'name' => $name,
        'code' => strtoupper($id),
        'series' => 'Base',
        'total' => $total,
        'language_code' => $language,
        'release_date' => '1999/01/09',
        'is_online_only' => $online,
    ];
}

/**
 * @return array<string, mixed>
 */
function catalogCard(string $id, string $name, string $language = 'EN'): array
{
    return [
        'id' => $id,
        'name' => $name,
        'number' => '4',
        'printed_number' => '4/102',
        'rarity' => 'Rare Holo',
        'language_code' => $language,
        'images' => [[
            'type' => 'front',
            'small' => "https://images.scrydex.com/pokemon/{$id}/small",
            'medium' => "https://images.scrydex.com/pokemon/{$id}/medium",
            'large' => "https://images.scrydex.com/pokemon/{$id}/large",
        ]],
    ];
}

test('catalog imports and the artwork backfill refresh existing set art independently of card totals', function () {
    $expansion = catalogExpansion('base1', 'Base', 'EN', 1);
    $expansion['logo'] = 'https://images.scrydex.com/pokemon/base1-logo/logo';
    $expansion['symbol'] = 'https://images.scrydex.com/pokemon/base1-symbol/symbol';
    $catalog = ['pokemon' => ['sets' => [$expansion], 'cards' => ['base1' => [catalogCard('base1-4', 'Charizard')]]]];
    $log = fakeCatalogSync($catalog);
    $this->artisan('catalog:sync')->assertSuccessful();
    $set = CatalogSet::sole();
    expect($set->logo_url)->toBe($expansion['logo'])->and($set->symbol_url)->toBe($expansion['symbol']);
    $set->update(['logo_url' => null]);
    $this->artisan('catalog:sync')->assertSuccessful();
    expect($set->refresh()->logo_url)->toBe($expansion['logo']);
    $set->update(['symbol_url' => null]);
    $this->artisan('sets:sync-logos')->assertSuccessful();
    expect($set->refresh()->symbol_url)->toBe($expansion['symbol'])->and(catalogUrlCount($log, '/expansions/base1/cards'))->toBe(1);
});
