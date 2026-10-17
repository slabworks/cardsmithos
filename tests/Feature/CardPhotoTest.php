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

test('card photos still render when the disk cannot create temporary urls', function () {
    Storage::set('public', Storage::createLocalDriver([
        'root' => storage_path('framework/testing/disks/public-plain'),
        'url' => 'http://localhost/storage',
        'visibility' => 'public',
    ]));

    $user = User::factory()->create();
    $submission = Submission::factory()->for($user->currentTeam)->withWaiver()->create();
    $card = Card::factory()->for($submission)->create();
    $card->addMedia(UploadedFile::fake()->image('front.jpg'))->toMediaCollection(Card::PHOTOS_COLLECTION);

    $this->actingAs($user)
        ->get(route('submissions.show', [$user->currentTeam, $submission]))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('cards.0.photos.0.url', fn (string $url) => str_contains($url, '/storage/') && ! str_contains($url, 'expiration=')));
});

test('private s3 photos are served with signed urls', function () {
    config()->set('media-library.disk_name', 's3');
    config()->set('media-library.temporary_url_default_lifetime', '60');
    Storage::fake('s3');

    $this->freezeTime();

    $user = User::factory()->create();
    $submission = Submission::factory()->for($user->currentTeam)->withWaiver()->create();
    $card = Card::factory()->for($submission)->create();
    $card->addMedia(UploadedFile::fake()->image('front.jpg'))->toMediaCollection(Card::PHOTOS_COLLECTION);

    $media = $card->getFirstMedia(Card::PHOTOS_COLLECTION);

    expect($media?->getRawOriginal('disk'))->toBe('s3');

    $media?->forceFill(['disk' => 'public', 'conversions_disk' => 'public'])->saveQuietly();

    expect($media?->fresh()?->disk)->toBe('s3');

    $expiresAt = now()->addMinutes(60)->getTimestamp();

    $this->actingAs($user)
        ->get(route('submissions.show', [$user->currentTeam, $submission]))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('cards.0.photos.0.url', fn (string $url) => str_contains($url, 'expiration='.$expiresAt)));
});

test('card photos are served with expiring temporary urls', function () {
    config()->set('media-library.temporary_url_default_lifetime', '60');

    $this->freezeTime();

    $user = User::factory()->create();
    $submission = Submission::factory()->for($user->currentTeam)->withWaiver()->create();
    $card = Card::factory()->for($submission)->create();
    $card->addMedia(UploadedFile::fake()->image('front.jpg'))->toMediaCollection(Card::PHOTOS_COLLECTION);

    $expiresAt = now()->addMinutes((int) config('media-library.temporary_url_default_lifetime'))->getTimestamp();

    $this->actingAs($user)
        ->get(route('submissions.show', [$user->currentTeam, $submission]))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('cards.0.photos.0.url', fn (string $url) => str_contains($url, 'expiration='.$expiresAt)));
});

test('a teammate can open the photo studio', function () {
    $user = User::factory()->create();
    $submission = Submission::factory()->for($user->currentTeam)->withWaiver()->create();
    $card = Card::factory()->for($submission)->create();
    $card->addMedia(UploadedFile::fake()->image('front.jpg'))->toMediaCollection(Card::PHOTOS_COLLECTION);

    $this->actingAs($user)
        ->get(route('submissions.cards.photos.index', [$user->currentTeam, $submission, $card]))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('submissions/cards/photos')
            ->where('card.id', $card->id)
            ->has('card.photos', 1)
            ->where('card.photos.0.thumbUrl', fn (string $url) => $url !== ''));
});

test('a guest cannot open the photo studio', function () {
    $submission = Submission::factory()->create();
    $card = Card::factory()->for($submission)->create();

    $this->get(route('submissions.cards.photos.index', [$submission->team, $submission, $card]))
        ->assertRedirect(route('login'));
});

test('a photo studio from another shop is not found', function () {
    $user = User::factory()->create();
    $foreign = Submission::factory()->withWaiver()->create();
    $card = Card::factory()->for($foreign)->create();

    $this->actingAs($user)
        ->get(route('submissions.cards.photos.index', [$user->currentTeam, $foreign, $card]))
        ->assertNotFound();
});

test('a teammate can upload photos to a card', function () {
    $user = User::factory()->create();
    $submission = Submission::factory()->for($user->currentTeam)->withWaiver()->create();
    $card = Card::factory()->for($submission)->create();

    $this->actingAs($user)
        ->post(route('submissions.cards.photos.store', [$user->currentTeam, $submission, $card]), [
            'photos' => [
                UploadedFile::fake()->image('front.jpg'),
                UploadedFile::fake()->image('back.png'),
            ],
        ])
        ->assertSessionHasNoErrors()
        ->assertRedirect();

    expect($card->getMedia(Card::PHOTOS_COLLECTION))->toHaveCount(2);

    $this->actingAs($user)
        ->get(route('submissions.show', [$user->currentTeam, $submission]))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->has('cards.0.photos', 2));
});

test('only images are accepted', function () {
    $user = User::factory()->create();
    $submission = Submission::factory()->for($user->currentTeam)->withWaiver()->create();
    $card = Card::factory()->for($submission)->create();

    $this->actingAs($user)
        ->post(route('submissions.cards.photos.store', [$user->currentTeam, $submission, $card]), [
            'photos' => [UploadedFile::fake()->create('notes.pdf', 100, 'application/pdf')],
        ])
        ->assertSessionHasErrors('photos.0');

    expect($card->getMedia(Card::PHOTOS_COLLECTION))->toHaveCount(0);
});

test('a teammate can remove a photo', function () {
    $user = User::factory()->create();
    $submission = Submission::factory()->for($user->currentTeam)->withWaiver()->create();
    $card = Card::factory()->for($submission)->create();
    $media = $card->addMedia(UploadedFile::fake()->image('front.jpg'))->toMediaCollection(Card::PHOTOS_COLLECTION);

    $this->actingAs($user)
        ->delete(route('submissions.cards.photos.destroy', [$user->currentTeam, $submission, $card, $media]))
        ->assertRedirect();

    expect($card->fresh()->getMedia(Card::PHOTOS_COLLECTION))->toHaveCount(0);
});

test('a photo belonging to another card cannot be removed through this card', function () {
    $user = User::factory()->create();
    $submission = Submission::factory()->for($user->currentTeam)->withWaiver()->create();
    $card = Card::factory()->for($submission)->create();
    $otherCard = Card::factory()->for($submission)->create();
    $media = $otherCard->addMedia(UploadedFile::fake()->image('front.jpg'))->toMediaCollection(Card::PHOTOS_COLLECTION);

    $this->actingAs($user)
        ->delete(route('submissions.cards.photos.destroy', [$user->currentTeam, $submission, $card, $media]))
        ->assertNotFound();

    expect($otherCard->fresh()->getMedia(Card::PHOTOS_COLLECTION))->toHaveCount(1);
});
