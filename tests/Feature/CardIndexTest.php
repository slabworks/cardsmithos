<?php

use App\Models\Card;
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

test('the cards index shows an uploaded photo thumbnail', function () {
    config()->set('media-library.disk_name', 'public');
    Storage::fake('public');
    $user = User::factory()->create();
    $submission = Submission::factory()->for($user->currentTeam)->create();
    $card = Card::factory()->for($submission)->create();
    $media = $card->addMedia(UploadedFile::fake()->image('front.jpg'))
        ->toMediaCollection(Card::PHOTOS_COLLECTION);

    $this->actingAs($user)->get(route('cards.index', $user->currentTeam))
        ->assertInertia(fn (Assert $page) => $page
            ->where('cards.data.0.imageUrl', fn (string $url) => str_contains($url, '/'.$media->id.'/conversions/front-thumb.jpg')));
});

test('the cards index can be empty', function () {
    $user = User::factory()->create();

    $this->actingAs($user)->get(route('cards.index', $user->currentTeam))
        ->assertInertia(fn (Assert $page) => $page
            ->component('cards/index')
            ->has('cards.data', 0));
});
