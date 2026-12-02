<?php

use App\Models\Card;
use App\Models\Media;
use App\Models\Submission;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    config()->set('media-library.disk_name', 'public');
    Storage::fake('public');
});

test('local card originals and thumbnails require a valid unexpired link', function (string $disk) {
    $root = Storage::fake($disk)->path('');
    config(["filesystems.disks.{$disk}.root" => $root, 'media-library.disk_name' => $disk]);
    Storage::forgetDisk($disk);
    $user = User::factory()->create();
    $submission = Submission::factory()->for($user->currentTeam)->withWaiver()->create();
    $card = Card::factory()->for($submission)->create();
    $media = $card->addMedia(UploadedFile::fake()->image('front.jpg'))->toMediaCollection(Card::PHOTOS_COLLECTION);

    $page = $this->actingAs($user)->get(route('submissions.show', [$user->currentTeam, $submission]))->assertOk();
    $urls = [$page->inertiaProps('cards.0.photos.0.url'), $page->inertiaProps('cards.0.photos.0.thumbUrl')];
    expect($media->hasGeneratedConversion('thumb'))->toBeTrue()
        ->and($urls[0])->not->toBe($urls[1]);

    auth()->logout();
    foreach ($urls as $url) {
        $this->get($url)->assertOk()->assertHeader('Content-Type', 'image/jpeg');
        $this->get(strtok($url, '?'))->assertForbidden();
    }

    $this->travel(61)->minutes();
    foreach ($urls as $url) {
        $this->get($url)->assertForbidden();
    }
})->with(['private local files' => 'local', 'legacy local files' => 'public']);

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

test('the photo studio link opens the card page photos section', function () {
    $user = User::factory()->create();
    $submission = Submission::factory()->for($user->currentTeam)->withWaiver()->create();
    $card = Card::factory()->for($submission)->create();
    $card->addMedia(UploadedFile::fake()->image('front.jpg'))->toMediaCollection(Card::PHOTOS_COLLECTION);

    $this->actingAs($user)
        ->get(route('submissions.cards.photos.index', [$user->currentTeam, $submission, $card]))
        ->assertRedirect(route('submissions.cards.edit', [$user->currentTeam, $submission, $card]).'#photos');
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

test('an upload outside the photo limits rejects the entire batch', function (int $count, int $lastSize, string $field) {
    $user = User::factory()->create();
    $submission = Submission::factory()->for($user->currentTeam)->create();
    $card = Card::factory()->for($submission)->create();
    $photos = array_map(fn (int $i) => UploadedFile::fake()->image("card-{$i}.jpg"), range(1, $count));
    $photos[$count - 1]->size($lastSize);

    $this->actingAs($user)
        ->post(route('submissions.cards.photos.store', [$user->currentTeam, $submission, $card]), ['photos' => $photos])
        ->assertSessionHasErrors($field);

    expect($card->media()->exists())->toBeFalse();
    Storage::disk('public')->assertEmpty();
})->with([
    'an eleventh photo' => [11, 1, 'photos'],
    'a photo larger than 10 MiB' => [2, 10241, 'photos.1'],
]);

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

test('retrying a partial or unconfirmed batch stores each selected photo once', function (string $route, string $collection) {
    $user = User::factory()->create();
    $submission = Submission::factory()->for($user->currentTeam)->create();
    $card = Card::factory()->for($submission)->create();
    $url = route($route, [$user->currentTeam, $submission, $card]);
    $batch = fn () => [
        'kind' => 'in_progress',
        'photos' => [UploadedFile::fake()->image('front.jpg'), UploadedFile::fake()->image('back.jpg')],
        'upload_ids' => [str_repeat('a', 32), str_repeat('b', 32)],
    ];
    $failOnce = true;
    Media::created(function (Media $media) use (&$failOnce) {
        if ($failOnce && $media->file_name === 'back.jpg') {
            $failOnce = false;
            throw new RuntimeException('Simulated interrupted upload.');
        }
    });

    $this->actingAs($user)->post($url, $batch())->assertServerError();
    $firstPhoto = $card->media()->sole();
    expect($firstPhoto->file_name)->toBe('front.jpg');

    $this->post($url, $batch())->assertSessionHasNoErrors()->assertRedirect();
    $this->post($url, $batch())->assertSessionHasNoErrors()->assertRedirect();
    $saved = $card->getMedia($collection)->values();
    expect($saved->pluck('file_name')->all())->toBe(['front.jpg', 'back.jpg'])
        ->and($saved->first()->id)->toBe($firstPhoto->id);
    if ($collection === Card::CUSTOMER_PHOTOS_COLLECTION) {
        expect($saved->last()->getCustomProperty('kind'))->toBe('in_progress');
    }
})->with([
    'private' => ['submissions.cards.photos.store', Card::PHOTOS_COLLECTION],
    'customer portal' => ['submissions.cards.customer-photos.store', Card::CUSTOMER_PHOTOS_COLLECTION],
]);

test('a newly selected photo and uploads to another card or visibility are independent', function () {
    $user = User::factory()->create();
    $submission = Submission::factory()->for($user->currentTeam)->create();
    $card = Card::factory()->for($submission)->create();
    $other = Card::factory()->for($submission)->create();
    $this->actingAs($user);
    $upload = function (Card $target, string $route, string $id) use ($user, $submission): void {
        $this->post(route($route, [$user->currentTeam, $submission, $target]), [
            'kind' => 'in_progress', 'photos' => [UploadedFile::fake()->image('front.jpg')], 'upload_ids' => [$id],
        ])->assertSessionHasNoErrors()->assertRedirect();
    };

    $id = str_repeat('a', 32);
    $upload($card, 'submissions.cards.photos.store', $id);
    $upload($card, 'submissions.cards.photos.store', str_repeat('b', 32));
    $upload($other, 'submissions.cards.photos.store', $id);
    $upload($card, 'submissions.cards.customer-photos.store', $id);

    expect($card->getMedia(Card::PHOTOS_COLLECTION))->toHaveCount(2)
        ->and($other->getMedia(Card::PHOTOS_COLLECTION))->toHaveCount(1)
        ->and($card->getMedia(Card::CUSTOMER_PHOTOS_COLLECTION))->toHaveCount(1);
});

test('invalid or unpaired upload identifiers are rejected before saving files', function (array $ids, string $field) {
    $user = User::factory()->create();
    $submission = Submission::factory()->for($user->currentTeam)->create();
    $card = Card::factory()->for($submission)->create();

    $this->actingAs($user)->post(route('submissions.cards.photos.store', [$user->currentTeam, $submission, $card]), [
        'photos' => [UploadedFile::fake()->image('front.jpg'), UploadedFile::fake()->image('back.jpg')],
        'upload_ids' => $ids,
    ])->assertSessionHasErrors($field);

    expect($card->media()->exists())->toBeFalse();
})->with([
    'wrong number' => [[str_repeat('a', 32)], 'upload_ids'],
    'duplicate' => [[str_repeat('a', 32), str_repeat('a', 32)], 'upload_ids.0'],
    'malformed' => [[str_repeat('a', 32), 'unusable'], 'upload_ids.1'],
]);
