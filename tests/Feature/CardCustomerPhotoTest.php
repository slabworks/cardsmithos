<?php

use App\Models\Card;
use App\Models\Submission;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    config()->set('media-library.disk_name', 'public');
    Storage::fake('public');
});

test('a teammate can upload categorized photos for the customer portal', function () {
    $user = User::factory()->create();
    $submission = Submission::factory()->for($user->currentTeam)->withWaiver()->create();
    $card = Card::factory()->for($submission)->create();

    $this->actingAs($user)
        ->post(route('submissions.cards.customer-photos.store', [$user->currentTeam, $submission, $card]), [
            'kind' => 'in_progress',
            'photos' => [UploadedFile::fake()->image('progress.jpg')],
        ])
        ->assertSessionHasNoErrors()
        ->assertRedirect();

    expect($card->getMedia(Card::CUSTOMER_PHOTOS_COLLECTION))->toHaveCount(1)
        ->and($card->getFirstMedia(Card::CUSTOMER_PHOTOS_COLLECTION)?->getCustomProperty('kind'))->toBe('in_progress');

    $this->actingAs($user)
        ->get(route('submissions.show', [$user->currentTeam, $submission]))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->has('cards.0.customerUpdate.photos', 1)
            ->where('cards.0.customerUpdate.photos.0.kind', 'in_progress'));
});

test('portal photos must be images and include a kind', function () {
    $user = User::factory()->create();
    $submission = Submission::factory()->for($user->currentTeam)->withWaiver()->create();
    $card = Card::factory()->for($submission)->create();

    $this->actingAs($user)
        ->post(route('submissions.cards.customer-photos.store', [$user->currentTeam, $submission, $card]), [
            'kind' => 'before_after',
            'photos' => [UploadedFile::fake()->create('notes.pdf', 100, 'application/pdf')],
        ])
        ->assertSessionHasErrors(['kind', 'photos.0']);

    expect($card->getMedia(Card::CUSTOMER_PHOTOS_COLLECTION))->toHaveCount(0);
});

test('a teammate can remove a portal photo', function () {
    $user = User::factory()->create();
    $submission = Submission::factory()->for($user->currentTeam)->withWaiver()->create();
    $card = Card::factory()->for($submission)->create();
    $media = $card->addMedia(UploadedFile::fake()->image('progress.jpg'))
        ->withCustomProperties(['kind' => 'completed'])
        ->toMediaCollection(Card::CUSTOMER_PHOTOS_COLLECTION);

    $this->actingAs($user)
        ->delete(route('submissions.cards.customer-photos.destroy', [$user->currentTeam, $submission, $card, $media]))
        ->assertRedirect();

    expect($card->fresh()->getMedia(Card::CUSTOMER_PHOTOS_COLLECTION))->toHaveCount(0);
});

test('withdrawing one photo removes its file and preserves the remaining sequence in the customer gallery', function () {
    $user = User::factory()->create();
    $submission = Submission::factory()->for($user->currentTeam)->withSignedWaiver()->create();
    $card = Card::factory()->for($submission)->create();
    $this->actingAs($user)
        ->post(route('submissions.cards.customer-photos.store', [$user->currentTeam, $submission, $card]), [
            'kind' => 'completed',
            'photos' => [
                UploadedFile::fake()->image('front.jpg'),
                UploadedFile::fake()->image('extra.jpg'),
                UploadedFile::fake()->image('back.jpg'),
            ],
        ])->assertSessionHasNoErrors()->assertRedirect();
    $withdrawn = $card->getMedia(Card::CUSTOMER_PHOTOS_COLLECTION)->sole('file_name', 'extra.jpg');
    $path = $withdrawn->getPathRelativeToRoot();
    Storage::disk('public')->assertExists($path);

    $this->delete(route('submissions.cards.customer-photos.destroy', [$user->currentTeam, $submission, $card, $withdrawn]))
        ->assertRedirect();
    Storage::disk('public')->assertMissing($path);

    auth()->logout();
    $this->get(route('portal.show', $submission))->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->has('cards.0.customerUpdate.photos', 2)
            ->where('cards.0.customerUpdate.photos.0.name', 'front')
            ->where('cards.0.customerUpdate.photos.1.name', 'back'));
});

test('a shop-only photo cannot be removed through the portal photo route', function () {
    $user = User::factory()->create();
    $submission = Submission::factory()->for($user->currentTeam)->withWaiver()->create();
    $card = Card::factory()->for($submission)->create();
    $media = $card->addMedia(UploadedFile::fake()->image('shop.jpg'))->toMediaCollection(Card::PHOTOS_COLLECTION);

    $this->actingAs($user)
        ->delete(route('submissions.cards.customer-photos.destroy', [$user->currentTeam, $submission, $card, $media]))
        ->assertNotFound();

    expect($card->fresh()->getMedia(Card::PHOTOS_COLLECTION))->toHaveCount(1);
});

test('a portal photo belonging to another card cannot be removed through this card', function () {
    $user = User::factory()->create();
    $submission = Submission::factory()->for($user->currentTeam)->withWaiver()->create();
    $card = Card::factory()->for($submission)->create();
    $otherCard = Card::factory()->for($submission)->create();
    $media = $otherCard->addMedia(UploadedFile::fake()->image('progress.jpg'))
        ->withCustomProperties(['kind' => 'pending'])
        ->toMediaCollection(Card::CUSTOMER_PHOTOS_COLLECTION);

    $this->actingAs($user)
        ->delete(route('submissions.cards.customer-photos.destroy', [$user->currentTeam, $submission, $card, $media]))
        ->assertNotFound();

    expect($otherCard->fresh()->getMedia(Card::CUSTOMER_PHOTOS_COLLECTION))->toHaveCount(1);
});

test('a guest cannot upload portal photos', function () {
    $submission = Submission::factory()->withWaiver()->create();
    $card = Card::factory()->for($submission)->create();

    $this->post(route('submissions.cards.customer-photos.store', [$submission->team, $submission, $card]), [
        'kind' => 'pending',
        'photos' => [UploadedFile::fake()->image('front.jpg')],
    ])->assertRedirect();

    expect($card->getMedia(Card::CUSTOMER_PHOTOS_COLLECTION))->toHaveCount(0);
});
