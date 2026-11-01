<?php

use App\Models\Card;
use App\Models\CatalogCard;
use App\Models\Submission;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;

test('the cards index includes customer and submission details only for the current store', function () {
    $user = User::factory()->create();
    $submission = Submission::factory()->for($user->currentTeam)->create();
    $card = Card::factory()->for($submission)->create(['name' => 'Charizard']);
    Card::factory()->create();

    $this->actingAs($user)->get(route('cards.index', $user->currentTeam))
        ->assertInertia(fn (Assert $page) => $page
            ->component('cards/index')
            ->has('cards.data', 1)
            ->where('cards.data.0.id', $card->id)
            ->where('cards.data.0.name', 'Charizard')
            ->where('cards.data.0.customer.id', $submission->customer_id)
            ->where('cards.data.0.customer.name', $submission->customer->name)
            ->where('cards.data.0.submissionId', $submission->id)
            ->where('cards.data.0.imageUrl', null));
});

test('the cards index paginates newest cards first', function () {
    $user = User::factory()->create();
    $submission = Submission::factory()->for($user->currentTeam)->create();
    $cards = Card::factory()->for($submission)->count(21)->create();

    $this->actingAs($user)->get(route('cards.index', $user->currentTeam))
        ->assertInertia(fn (Assert $page) => $page
            ->has('cards.data', 20)
            ->where('cards.total', 21)
            ->where('cards.data.0.id', $cards->last()->id));

    $this->get(route('cards.index', [$user->currentTeam, 'page' => 2]))
        ->assertInertia(fn (Assert $page) => $page
            ->has('cards.data', 1)
            ->where('cards.data.0.id', $cards->first()->id));
});

test('guests cannot access the cards index', function () {
    $user = User::factory()->create();

    $this->get(route('cards.index', $user->currentTeam))->assertRedirect(route('login'));
});

test('users cannot access another stores cards index', function () {
    $user = User::factory()->create();
    $other = User::factory()->create();

    $this->actingAs($user)->get(route('cards.index', $other->currentTeam))->assertForbidden();
});

test('the cards index uses only the official catalog image even when a photo is uploaded', function (bool $hasCatalogImage) {
    config()->set('media-library.disk_name', 'public');
    config()->set('services.scrydex.images', true);
    Storage::fake('public');
    Storage::fake('s3');
    $catalogCard = CatalogCard::factory()->create([
        'image_path' => $hasCatalogImage ? 'catalog/charizard.jpg' : null,
    ]);
    $user = User::factory()->create();
    $submission = Submission::factory()->for($user->currentTeam)->create();
    $card = Card::factory()->for($submission)->for($catalogCard)->create();
    $card->addMedia(UploadedFile::fake()->image('front.jpg'))
        ->toMediaCollection(Card::PHOTOS_COLLECTION);

    $this->actingAs($user)->get(route('cards.index', $user->currentTeam))
        ->assertInertia(fn (Assert $page) => $page
            ->where('cards.data.0.imageUrl', $hasCatalogImage ? fn (string $url) => str_contains($url, '/catalog/charizard.jpg') : null));
})->with([true, false]);

test('the cards index can be empty', function () {
    $user = User::factory()->create();

    $this->actingAs($user)->get(route('cards.index', $user->currentTeam))
        ->assertInertia(fn (Assert $page) => $page
            ->component('cards/index')
            ->has('cards.data', 0));
});

test('cards can be filtered by card name customer and status', function (string $filter) {
    $user = User::factory()->create();
    $submission = Submission::factory()->for($user->currentTeam)->create();
    $submission->customer->update(['name' => 'Ash Ketchum']);
    $matching = Card::factory()->for($submission)->create(['name' => 'Charizard ex', 'status' => 'in_progress']);
    $otherSubmission = Submission::factory()->for($user->currentTeam)->create();
    $otherSubmission->customer->update(['name' => 'Misty']);
    Card::factory()->for($otherSubmission)->create(['name' => 'Pikachu', 'status' => 'pending']);
    $foreign = Submission::factory()->create();
    $foreign->customer->update(['name' => 'Ash Ketchum']);
    Card::factory()->for($foreign)->create(['name' => 'Charizard ex', 'status' => 'in_progress']);
    $filters = [
        'name' => 'Charizard',
        'customer' => 'Ketchum',
        'status' => 'in_progress',
    ];
    $query = $filter === 'combined' ? $filters : [$filter => $filters[$filter]];

    $this->actingAs($user)->get(route('cards.index', [$user->currentTeam, ...$query]))
        ->assertInertia(fn (Assert $page) => $page
            ->has('cards.data', 1)
            ->where('cards.data.0.id', $matching->id)
            ->where('filters', [...array_fill_keys(array_keys($filters), ''), ...$query]));
})->with(['name', 'customer', 'status', 'combined']);

test('card filters remain in pagination links', function () {
    $user = User::factory()->create();
    $submission = Submission::factory()->for($user->currentTeam)->create();
    Card::factory()->for($submission)->count(21)->create(['name' => 'Charizard', 'status' => 'pending']);

    $this->actingAs($user)->get(route('cards.index', [$user->currentTeam, 'name' => 'Charizard', 'status' => 'pending']))
        ->assertInertia(fn (Assert $page) => $page
            ->has('cards.data', 20)
            ->where('cards.total', 21)
            ->where('cards.next_page_url', function (string $url): bool {
                parse_str(parse_url($url, PHP_URL_QUERY), $query);

                return $query === ['name' => 'Charizard', 'status' => 'pending', 'page' => '2'];
            }));
});

test('card filters can return no matching cards', function () {
    $user = User::factory()->create();
    $submission = Submission::factory()->for($user->currentTeam)->create();
    Card::factory()->for($submission)->create(['name' => 'Pikachu']);

    $this->actingAs($user)->get(route('cards.index', [$user->currentTeam, 'name' => 'Charizard']))
        ->assertInertia(fn (Assert $page) => $page
            ->has('cards.data', 0)
            ->where('filters.name', 'Charizard'));
});

test('invalid card filters are rejected', function (array $filters, string $error) {
    $user = User::factory()->create();

    $this->actingAs($user)->get(route('cards.index', [$user->currentTeam, ...$filters]))
        ->assertSessionHasErrors($error);
})->with([
    'invalid status' => [['status' => 'unknown'], 'status'],
    'array card name' => [['name' => ['Charizard']], 'name'],
    'array customer' => [['customer' => ['Ash']], 'customer'],
]);
