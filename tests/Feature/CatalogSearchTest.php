<?php

use App\Enums\Tcg;
use App\Models\Card;
use App\Models\CatalogCard;
use App\Models\CatalogSet;
use App\Models\Submission;
use App\Models\User;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;

test('search returns cards for the selected game only', function () {
    Storage::fake('s3');
    Storage::disk('s3')->put('catalog/pokemon/base1-4', 'jpeg-bytes');

    $user = User::factory()->create();
    $base = CatalogSet::factory()->create([
        'game' => Tcg::Pokemon,
        'name' => 'Base',
        'language_code' => 'EN',
        'released_on' => '1999-01-09',
    ]);
    CatalogCard::factory()->for($base, 'catalogSet')->create([
        'game' => Tcg::Pokemon,
        'name' => 'Charizard',
        'number' => '4',
        'language_code' => 'EN',
        'image_path' => 'catalog/pokemon/base1-4',
    ]);
    $japaneseSet = CatalogSet::factory()->create([
        'game' => Tcg::Pokemon,
        'name' => 'メガシンフォニア',
        'language_code' => 'JA',
        'released_on' => '2025-08-01',
    ]);
    CatalogCard::factory()->for($japaneseSet, 'catalogSet')->create([
        'game' => Tcg::Pokemon,
        'name' => 'リザードン',
        'language_code' => 'JA',
    ]);
    $lorcanaSet = CatalogSet::factory()->create([
        'game' => Tcg::Lorcana,
        'name' => 'The First Chapter',
    ]);
    CatalogCard::factory()->for($lorcanaSet, 'catalogSet')->create([
        'game' => Tcg::Lorcana,
        'name' => 'Elsa',
    ]);

    $response = $this->actingAs($user)->getJson(route('catalog.cards.index', [
        'current_team' => $user->currentTeam,
        'q' => 'charizard',
        'tcg' => 'pokemon',
    ]));

    $response->assertOk();

    expect($response->json('cards'))->toHaveCount(1)
        ->and($response->json('cards.0.name'))->toBe('Charizard')
        ->and($response->json('cards.0.set'))->toBe('Base')
        ->and($response->json('cards.0.language'))->toBe('EN')
        ->and($response->json('cards.0.releasedOn'))->toBe('1999-01-09')
        ->and($response->json('cards.0.imageUrl'))->toContain('catalog/pokemon/base1-4');

    $this->actingAs($user)->getJson(route('catalog.cards.index', [
        'current_team' => $user->currentTeam,
        'q' => 'Base',
        'tcg' => 'pokemon',
    ]))->assertJsonPath('cards.0.name', 'Charizard');

    $this->actingAs($user)->getJson(route('catalog.cards.index', [
        'current_team' => $user->currentTeam,
        'q' => 'リザードン',
        'tcg' => 'pokemon',
    ]))->assertJsonPath('cards.0.language', 'JA');

    $this->actingAs($user)->getJson(route('catalog.cards.index', [
        'current_team' => $user->currentTeam,
        'q' => 'elsa',
        'tcg' => 'lorcana',
    ]))->assertJsonPath('cards.0.name', 'Elsa');

    $this->actingAs($user)->getJson(route('catalog.cards.index', [
        'current_team' => $user->currentTeam,
        'q' => 'elsa',
        'tcg' => 'pokemon',
    ]))->assertJson(['cards' => []]);
});

test('disabling scrydex images hides catalog images that are already stored', function () {
    config(['services.scrydex.images' => false]);
    Storage::fake('s3');

    $user = User::factory()->create();
    $set = CatalogSet::factory()->create();
    CatalogCard::factory()->for($set, 'catalogSet')->create([
        'name' => 'Charizard',
        'image_path' => 'catalog/pokemon/base1-4',
    ]);

    $this->actingAs($user)->getJson(route('catalog.cards.index', [
        'current_team' => $user->currentTeam,
        'q' => 'charizard',
        'tcg' => 'pokemon',
    ]))->assertOk()->assertJsonPath('cards.0.imageUrl', null);
});

test('a name and collector number together return the matching card', function () {
    $user = User::factory()->create();
    $set = CatalogSet::factory()->create(['game' => Tcg::Pokemon, 'name' => 'Base']);
    CatalogCard::factory()->for($set, 'catalogSet')->create([
        'game' => Tcg::Pokemon,
        'name' => 'Charizard',
        'number' => '4',
        'printed_number' => '4/102',
    ]);
    CatalogCard::factory()->for($set, 'catalogSet')->create([
        'game' => Tcg::Pokemon,
        'name' => 'Charizard',
        'number' => '6',
        'printed_number' => '6/102',
    ]);

    $this->actingAs($user)->getJson(route('catalog.cards.index', [
        'current_team' => $user->currentTeam,
        'q' => 'Charizard 4/102',
        'tcg' => 'pokemon',
    ]))->assertOk()->assertJsonCount(1, 'cards')->assertJsonPath('cards.0.printedNumber', '4/102');

    $this->actingAs($user)->getJson(route('catalog.cards.index', [
        'current_team' => $user->currentTeam,
        'q' => 'Charizard 6',
        'tcg' => 'pokemon',
    ]))->assertJsonCount(1, 'cards')->assertJsonPath('cards.0.number', '6');
});

test('search returns at most 20 cards', function () {
    $user = User::factory()->create();
    $set = CatalogSet::factory()->create(['game' => Tcg::Pokemon, 'name' => 'Base']);
    CatalogCard::factory()->count(25)->for($set, 'catalogSet')->create([
        'game' => Tcg::Pokemon,
        'name' => 'Pikachu',
    ]);

    $this->actingAs($user)->getJson(route('catalog.cards.index', [
        'current_team' => $user->currentTeam,
        'q' => 'Pikachu',
        'tcg' => 'pokemon',
    ]))->assertJsonCount(20, 'cards');
});

test('an empty search returns no cards', function () {
    $user = User::factory()->create();
    CatalogCard::factory()->create(['name' => 'Charizard', 'game' => Tcg::Pokemon]);

    $this->actingAs($user)->getJson(route('catalog.cards.index', [
        'current_team' => $user->currentTeam,
        'q' => '',
        'tcg' => 'pokemon',
    ]))->assertOk()->assertJson(['cards' => []]);
});

test('a game without a catalog returns no cards', function () {
    $user = User::factory()->create();
    CatalogCard::factory()->create(['name' => 'Charizard', 'game' => Tcg::Pokemon]);

    $this->actingAs($user)->getJson(route('catalog.cards.index', [
        'current_team' => $user->currentTeam,
        'q' => 'Charizard',
        'tcg' => 'magic',
    ]))->assertOk()->assertJson(['cards' => []]);
});

test('returns 401 when a guest searches the catalog', function () {
    $user = User::factory()->create();

    $this->getJson(route('catalog.cards.index', [
        'current_team' => $user->currentTeam,
        'q' => 'Charizard',
        'tcg' => 'pokemon',
    ]))->assertUnauthorized();
});

test('returns 403 when a member of another shop searches the catalog', function () {
    $user = User::factory()->create();
    $other = User::factory()->create();

    $this->actingAs($other)->getJson(route('catalog.cards.index', [
        'current_team' => $user->currentTeam,
        'q' => 'Charizard',
        'tcg' => 'pokemon',
    ]))->assertForbidden();
});

test('the submission card list includes the stored catalog image', function () {
    Storage::fake('s3');
    Storage::disk('s3')->put('catalog/pokemon/base1-4', 'jpeg-bytes');

    $user = User::factory()->create();
    $submission = Submission::factory()->for($user->currentTeam)->withWaiver()->create();
    $set = CatalogSet::factory()->create();
    $catalogCard = CatalogCard::factory()->for($set, 'catalogSet')->create([
        'image_path' => 'catalog/pokemon/base1-4',
    ]);
    Card::factory()->for($submission)->create([
        'catalog_card_id' => $catalogCard->id,
        'name' => 'Charizard',
    ]);
    Card::factory()->for($submission)->create(['name' => 'Typed card']);

    $this->actingAs($user)
        ->get(route('submissions.show', [$user->currentTeam, $submission]))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('cards.0.imageUrl', fn (string $url) => str_contains($url, 'catalog/pokemon/base1-4'))
            ->where('cards.1.imageUrl', null));
});

test('a catalog pick stores the catalog name on the submission card', function () {
    $user = User::factory()->create();
    $team = $user->currentTeam;
    $submission = Submission::factory()->for($team)->withWaiver()->create();
    $set = CatalogSet::factory()->create(['game' => Tcg::Pokemon, 'name' => 'Base']);
    $charizard = CatalogCard::factory()->for($set, 'catalogSet')->create([
        'game' => Tcg::Pokemon,
        'name' => 'Charizard',
    ]);

    $this->actingAs($user)
        ->post(route('submissions.cards.store', [$team, $submission]), [
            'name' => 'Wrong name',
            'tcg' => 'lorcana',
            'collector_number' => '999',
            'catalog_card_id' => $charizard->id,
            'rate_type' => 'flat',
        ])
        ->assertSessionHasNoErrors();

    $card = $submission->cards()->firstOrFail();

    expect($card->name)->toBe('Charizard')
        ->and($card->tcg)->toBe(Tcg::Pokemon)
        ->and($card->collector_number)->toBe('4/102')
        ->and($card->catalog_card_id)->toBe($charizard->id);
});

test('a catalog pick uses the set index when the card has no printed number', function () {
    $user = User::factory()->create();
    $team = $user->currentTeam;
    $submission = Submission::factory()->for($team)->withWaiver()->create();
    $set = CatalogSet::factory()->create();
    $card = CatalogCard::factory()->for($set, 'catalogSet')->create([
        'number' => '33',
        'printed_number' => null,
    ]);

    $this->actingAs($user)
        ->post(route('submissions.cards.store', [$team, $submission]), [
            'name' => 'Pikachu',
            'tcg' => 'pokemon',
            'catalog_card_id' => $card->id,
            'rate_type' => 'flat',
        ])
        ->assertSessionHasNoErrors();

    expect($submission->cards()->firstOrFail()->collector_number)->toBe('33');
});

test('a typed collector number is stored when the card is not from the catalog', function () {
    $user = User::factory()->create();
    $submission = Submission::factory()->for($user->currentTeam)->withWaiver()->create();

    $this->actingAs($user)
        ->post(route('submissions.cards.store', [$user->currentTeam, $submission]), [
            'name' => 'Charizard',
            'tcg' => 'pokemon',
            'collector_number' => '4/102',
            'rate_type' => 'flat',
        ])
        ->assertSessionHasNoErrors();

    expect($submission->cards()->firstOrFail()->collector_number)->toBe('4/102');
});

test('a missing catalog card is rejected', function () {
    $user = User::factory()->create();
    $submission = Submission::factory()->for($user->currentTeam)->withWaiver()->create();

    $this->actingAs($user)
        ->post(route('submissions.cards.store', [$user->currentTeam, $submission]), [
            'name' => 'Charizard',
            'tcg' => 'pokemon',
            'catalog_card_id' => 999999,
            'rate_type' => 'flat',
        ])
        ->assertSessionHasErrors('catalog_card_id');

    expect($submission->cards()->count())->toBe(0);
});
