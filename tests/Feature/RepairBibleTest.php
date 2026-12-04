<?php

use App\Catalog\SetRepairSummary;
use App\Models\CatalogCard;
use App\Models\CatalogSet;
use App\Models\RepairAttempt;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Laravel\Ai\AnonymousAgent;

test('catalog search identifies a printing by name and collector number and a set by name', function () {
    $set = CatalogSet::factory()->create(['name' => 'Promo release']);
    $card = CatalogCard::factory()->for($set)->create(['name' => 'Mew', 'number' => '123']);
    CatalogCard::factory()->create(['name' => 'Mew', 'number' => '7']);
    $this->get(route('repair-bible.index', ['q' => 'Mew 123']))->assertInertia(fn (Assert $page) => $page->has('sets.data', 1)->where('sets.data.0.id', $set->id));
    $this->get(route('repair-bible.index', ['q' => 'Promo release']))->assertInertia(fn (Assert $page) => $page->where('sets.data.0.id', $set->id));
});

test('public indexes group attempts by exact card or set release', function () {
    $set = CatalogSet::factory()->create();
    $cards = CatalogCard::factory()->count(2)->for($set)->create();
    foreach ($cards as $card) {
        RepairAttempt::factory()->for($card, 'card')->create();
    }
    RepairAttempt::factory()->create();
    $this->get(route('repair-bible.card', $cards[0]))->assertRedirect(route('repair-bible.set', $set));
    $this->get(route('repair-bible.set', $set))->assertInertia(fn (Assert $page) => $page->has('attempts.data', 2));
});

test('a member publishes markdown and media for one printing', function () {
    Storage::fake('local');
    config(['media-library.disk_name' => 'local']);
    $card = CatalogCard::factory()->create();
    $url = route('repair-bible.store', $card);
    $this->post($url)->assertRedirect(route('login'));
    $this->actingAs(User::factory()->create())->post($url, ['title' => 'Trial', 'body' => '**Recorded**', 'observed_damage' => 'Creased corner', 'attachments' => [UploadedFile::fake()->image('front.jpg')]])->assertRedirect(route('repair-bible.show', RepairAttempt::sole()));
    $this->get(route('repair-bible.show', RepairAttempt::sole()))->assertInertia(fn (Assert $page) => $page->where('card.id', $card->id)->where('attempt.observedDamageHtml', "<p>Creased corner</p>\n")->has('attempt.attachments', 1)->where('attempt.html', fn ($html) => str_contains($html, '<strong>Recorded</strong>')));
    $this->post($url, ['attachments' => [UploadedFile::fake()->create('notes.txt', 1, 'text/plain')]])->assertSessionHasErrors(['title', 'body', 'attachments.0']);
});

test('members can publish to a set with an optional card from that release', function () {
    $card = CatalogCard::factory()->create();
    $other = CatalogCard::factory()->create();
    $url = route('repair-bible.publish', $card->catalog_set_id);
    $data = ['title' => 'Set trial', 'body' => 'Recorded method'];
    $this->post($url, $data)->assertRedirect(route('login'));
    $this->actingAs(User::factory()->create())->post($url, $data + ['catalog_card_id' => $other->id])->assertSessionHasErrors('catalog_card_id');
    $this->post($url, $data)->assertRedirect();
    $this->get(route('repair-bible.show', RepairAttempt::sole()))->assertInertia(fn (Assert $page) => $page->where('card', null)->where('set.id', $card->catalog_set_id));
    $this->post($url, $data + ['catalog_card_id' => $card->id])->assertRedirect();
    $this->get(route('repair-bible.set', $card->catalog_set_id))->assertInertia(fn (Assert $page) => $page->has('attempts.data', 2));
});

test('set summaries reuse a generation and stay hidden on provider failure', function () {
    $set = CatalogSet::factory()->create();
    $summary = new SetRepairSummary;
    expect($summary->forSet($set))->toBeNull();
    $card = CatalogCard::factory()->for($set)->create();
    RepairAttempt::factory()->for($card, 'card')->create(['outcome' => 'Corner remained bent']);
    AnonymousAgent::fake(['One contributor reported a bent corner.']);
    expect($summary->forSet($set)['text'])->toBe('One contributor reported a bent corner.');
    AnonymousAgent::fake(fn () => throw new RuntimeException('Insufficient credits'));
    expect($summary->forSet($set)['label'])->toContain('AI');
    RepairAttempt::factory()->for($card, 'card')->create();
    expect($summary->forSet($set))->toBeNull();
    AnonymousAgent::fake(['Should remain hidden during cooldown']);
    expect($summary->forSet($set))->toBeNull();
});

test('published results can be filtered independently of outcome notes', function () {
    $set = CatalogSet::factory()->create();
    $url = route('repair-bible.publish', $set);
    $entry = ['title' => 'Trial', 'body' => 'Method', 'outcome' => 'Observed change'];
    $this->actingAs(User::factory()->create())->post($url, $entry + ['status' => 'invalid'])->assertSessionHasErrors('status');
    foreach (['success', 'failure', null] as $status) {
        $this->post($url, $entry + ['status' => $status])->assertRedirect();
    }
    foreach (['success', 'failure'] as $status) {
        $this->get(route('repair-bible.set', [$set, 'status' => $status]))->assertInertia(fn (Assert $page) => $page->has('attempts.data', 1)->where('attempts.data.0.status', $status));
    }
    $this->get(route('repair-bible.set', $set))->assertInertia(fn (Assert $page) => $page->has('attempts.data', 3));
});

test('public card lookup returns selectable catalog printings for mixed name set and number searches', function () {
    $set = CatalogSet::factory()->create(['name' => 'Jungle']);
    $card = CatalogCard::factory()->for($set)->create(['name' => 'Snorlax', 'printed_number' => '11/64']);
    CatalogCard::factory()->create(['name' => 'Snorlax', 'printed_number' => '11/64']);
    $this->getJson(route('repair-bible.searchCards', ['q' => 'Jungle Snorlax 11/64']))
        ->assertOk()->assertJsonCount(1, 'cards')->assertJsonPath('cards.0.id', $card->id)->assertJsonPath('cards.0.set.id', $set->id);
});

test('public repair notes render formatted markdown and strip unsafe markup', function () {
    $attempt = RepairAttempt::factory()->create([
        'body' => "## Method\n\n1. Inspect\n2. Compare",
        'materials' => "- Sleeve\n- Plate",
        'observed_damage' => '*Bent* corner',
        'outcome' => '**Flat** <script>bad()</script> [link](javascript:bad)',
    ]);
    $this->get(route('repair-bible.show', $attempt))->assertInertia(fn (Assert $page) => $page
        ->where('attempt.html', fn ($html) => str_contains($html, '<h2>Method</h2>') && str_contains($html, '<ol>'))
        ->where('attempt.materialsHtml', fn ($html) => str_contains($html, '<li>Sleeve</li>'))
        ->where('attempt.observedDamageHtml', fn ($html) => str_contains($html, '<em>Bent</em>'))
        ->where('attempt.outcomeHtml', fn ($html) => str_contains($html, '<strong>Flat</strong>') && ! str_contains($html, '<script') && ! str_contains($html, 'javascript:')));
});

test('members can replace or withdraw their own vote and guests can read totals', function () {
    $attempt = RepairAttempt::factory()->create();
    $url = route('repair-bible.vote', $attempt);
    $this->put($url, ['reaction' => 'like'])->assertRedirect(route('login'));
    $first = User::factory()->create();
    $this->actingAs($first)->put($url, ['reaction' => 'invalid'])->assertSessionHasErrors('reaction');
    $this->put($url, ['reaction' => 'like']);
    $this->put($url, ['reaction' => 'like']);
    $this->actingAs(User::factory()->create())->put($url, ['reaction' => 'like']);
    $this->actingAs($first)->put($url, ['reaction' => 'dislike']);
    $this->get(route('repair-bible.show', $attempt))->assertInertia(fn (Assert $page) => $page->where('votes', ['like' => 1, 'dislike' => 1, 'mine' => 'dislike']));
    $this->put($url, ['reaction' => 'none']);
    auth()->logout();
    $this->get(route('repair-bible.show', $attempt))->assertInertia(fn (Assert $page) => $page->where('votes', ['like' => 1, 'dislike' => 0, 'mine' => null]));
});

test('signed-in members add public comments to the selected attempt', function () {
    $attempt = RepairAttempt::factory()->create();
    $url = route('repair-bible.comment', $attempt);
    $this->post($url, ['body' => 'Great result'])->assertRedirect(route('login'));
    $author = User::factory()->create();
    $this->actingAs($author)->post($url, ['body' => '  '])->assertSessionHasErrors('body');
    $this->post($url, ['body' => 'Great result'])->assertRedirect(route('repair-bible.show', $attempt));
    auth()->logout();
    $this->get(route('repair-bible.show', $attempt))->assertInertia(fn (Assert $page) => $page->where('comments.data.0.author', $author->name)->where('comments.data.0.body', 'Great result'));
    $this->get(route('repair-bible.show', RepairAttempt::factory()->create()))->assertInertia(fn (Assert $page) => $page->where('comments.total', 0));
});

test('replies stay with their paginated thread and identify their immediate parent', function () {
    $attempt = RepairAttempt::factory()->create();
    $other = RepairAttempt::factory()->create();
    $url = route('repair-bible.comment', $attempt);
    $this->actingAs(User::factory()->create())->post($url, ['body' => 'Original']);
    $root = DB::table('repair_attempt_comments')->value('id');
    $this->post(route('repair-bible.comment', $other), ['parent_id' => $root, 'body' => 'Wrong attempt'])->assertSessionHasErrors('parent_id');
    $this->post($url, ['parent_id' => $root, 'body' => 'First reply']);
    $parent = DB::table('repair_attempt_comments')->max('id');
    $row = DB::table('repair_attempt_comments')->where('id', $root)->first();
    DB::table('repair_attempt_comments')->insert(array_fill(0, 20, ['repair_attempt_id' => $attempt->id, 'user_id' => $row->user_id, 'body' => 'New thread']));
    $this->post($url, ['parent_id' => $parent, 'body' => 'Nested reply'])->assertRedirect(route('repair-bible.show', [$attempt, 'page' => 2]).'#comment-'.DB::table('repair_attempt_comments')->max('id'));
    $this->get(route('repair-bible.show', $attempt))->assertInertia(fn (Assert $page) => $page->has('replies', 0));
    $this->get(route('repair-bible.show', [$attempt, 'page' => 2]))->assertInertia(fn (Assert $page) => $page->where('commentCount', 23)->where('comments.data.0.id', $root)->has('replies', 2)->where('replies.0.parent_id', $root)->where('replies.1.parent_id', $parent));
});

test('damage badges validate, display, sort and filter alongside results', function () {
    $set = CatalogSet::factory()->create();
    $url = route('repair-bible.publish', $set);
    $this->actingAs(User::factory()->create());
    $entry = ['title' => 'Trial', 'body' => 'Recorded', 'status' => 'success'];
    foreach ([null, ['water_damage', 'creases'], ['corner_damage']] as $tags) {
        $this->post($url, $entry + ($tags ? ['damage_tags' => $tags] : []))->assertRedirect();
    }
    $this->post($url, $entry + ['damage_tags' => ['unknown']])->assertSessionHasErrors('damage_tags.0');
    $this->get(route('repair-bible.set', [$set, 'sort' => 'damage']))->assertInertia(fn (Assert $page) => $page->where('attempts.data.0.damageLabels', ['Corner damage'])->where('attempts.data.1.damageLabels', ['Creases / folds', 'Water damage'])->where('attempts.data.2.damageLabels', []));
    $this->get(route('repair-bible.set', [$set, 'damage' => 'water_damage', 'status' => 'success']))->assertInertia(fn (Assert $page) => $page->has('attempts.data', 1)->where('allDamageCount', 3)->where('damageCounts.water_damage', 1)->where('damageCounts.corner_damage', 1)->where('damageCounts.creases', 1)->where('damageCounts.dents', 0));
    $this->get(route('repair-bible.set', [$set, 'damage' => 'water_damage', 'status' => 'failure']))->assertInertia(fn (Assert $page) => $page->has('attempts.data', 0)->where('allDamageCount', 0)->where('damageCounts.creases', 0));
});

test('the set picker limits submitted card searches and live suggestions to one release', function () {
    $card = CatalogCard::factory()->create(['name' => 'Mew', 'number' => '123']);
    CatalogCard::factory()->create(['name' => 'Mew', 'number' => '123']);
    $filters = ['set_id' => $card->catalog_set_id, 'q' => 'Mew 123'];
    $this->get(route('repair-bible.index', $filters))->assertInertia(fn (Assert $page) => $page->has('setOptions', 2)->has('sets.data', 1)->where('sets.data.0.id', $card->catalog_set_id));
    $this->getJson(route('repair-bible.searchCards', $filters))->assertJsonCount(1, 'cards')->assertJsonPath('cards.0.id', $card->id);
});

test('the set index counts both card and set-wide entries and includes empty sets', function () {
    $card = CatalogCard::factory()->create();
    $card->catalogSet->update(['name' => 'Alpha']);
    CatalogSet::factory()->create(['name' => 'Beta']);
    RepairAttempt::factory()->for($card, 'card')->create();
    RepairAttempt::factory()->create(['catalog_set_id' => $card->catalog_set_id, 'catalog_card_id' => null]);
    $this->get(route('repair-bible.index'))->assertInertia(fn (Assert $page) => $page->where('sets.data.0.entryCount', 2)->where('sets.data.1.entryCount', 0));
});

test('repairs uses the short public URL', function () {
    expect(route('repair-bible.index', absolute: false))->toBe('/repairs');
    $this->get('/repairs')->assertOk();
});

test('Has Entries filters sets and card suggestions using set-wide attempts', function () {
    $card = CatalogCard::factory()->create(['name' => 'Mew']);
    $empty = CatalogCard::factory()->create(['name' => 'Mew']);
    RepairAttempt::factory()->create(['catalog_set_id' => $card->catalog_set_id, 'catalog_card_id' => null]);
    $filters = ['has_entries' => 1, 'q' => 'Mew'];
    $this->get(route('repair-bible.index', $filters))->assertInertia(fn (Assert $page) => $page->where('hasEntries', true)->has('sets.data', 1)->where('sets.data.0.id', $card->catalog_set_id));
    $this->get(route('repair-bible.index', $filters + ['set_id' => $empty->catalog_set_id]))->assertInertia(fn (Assert $page) => $page->has('sets.data', 0));
    $this->getJson(route('repair-bible.searchCards', $filters))->assertJsonCount(1, 'cards')->assertJsonPath('cards.0.id', $card->id);
});

test('repair search returns the matching front image for imported and demo printings', function () {
    Storage::fake('s3');
    config(['services.scrydex.images' => true]);
    $set = CatalogSet::factory()->create();
    foreach ([
        ['external_id' => 'base1-4', 'image_path' => 'catalog/pokemon/base1-4'],
        ['external_id' => 'demo-base-set-4'],
        ['external_id' => 'no-art'],
    ] as $attributes) {
        CatalogCard::factory()->for($set)->create(['name' => 'Charizard', ...$attributes]);
    }
    $response = $this->getJson(route('repair-bible.searchCards', ['q' => 'char', 'set_id' => $set->id]))->assertOk();
    expect($response->json('cards.0.imageUrl'))->toContain('catalog/pokemon/base1-4');
    $response->assertJsonPath('cards.1.imageUrl', asset('set-artwork/cards/demo-base-set-4.webp'))->assertJsonPath('cards.2.imageUrl', null);
});
