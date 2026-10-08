<?php

use App\Enums\CardPhotoMarkType;
use App\Models\Card;
use App\Models\CardPhotoMark;
use App\Models\Submission;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    config()->set('media-library.disk_name', 'public');
    Storage::fake('public');
});

test('a teammate can mark an issue on a card photo', function (string $type, array $geometry) {
    $user = User::factory()->create();
    $submission = Submission::factory()->for($user->currentTeam)->withWaiver()->create();
    $card = Card::factory()->for($submission)->create();
    $media = $card->addMedia(UploadedFile::fake()->image('front.jpg'))->toMediaCollection(Card::PHOTOS_COLLECTION);

    $this->actingAs($user)
        ->post(route('submissions.cards.photos.marks.store', [$user->currentTeam, $submission, $card, $media]), [
            'type' => $type,
            'label' => '  Dent 1  ',
            'geometry' => $geometry,
        ])
        ->assertSessionHasNoErrors()
        ->assertRedirect();

    $mark = CardPhotoMark::query()->sole();

    expect($mark->type)->toBe(CardPhotoMarkType::from($type))
        ->and($mark->label)->toBe('Dent 1')
        ->and($mark->completed_at)->toBeNull()
        ->and($mark->geometry)->toEqual($geometry)
        ->and($mark->media_id)->toBe($media->id);

    $this->actingAs($user)
        ->get(route('submissions.show', [$user->currentTeam, $submission]))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('cards.0.photos.0.marks.0.label', 'Dent 1')
            ->where('cards.0.photos.0.marks.0.type', $type)
            ->where('cards.0.photos.0.marks.0.completed', false));
})->with([
    'circle' => ['circle', ['x' => 0.2, 'y' => 0.3, 'width' => 0.15, 'height' => 0.1]],
    'arrow' => ['arrow', ['x1' => 0.1, 'y1' => 0.2, 'x2' => 0.4, 'y2' => 0.5]],
    'text' => ['text', ['x' => 0.4, 'y' => 0.6]],
]);

test('a teammate can mark an issue complete', function () {
    $user = User::factory()->create();
    $submission = Submission::factory()->for($user->currentTeam)->withWaiver()->create();
    $card = Card::factory()->for($submission)->create();
    $media = $card->addMedia(UploadedFile::fake()->image('front.jpg'))->toMediaCollection(Card::PHOTOS_COLLECTION);
    $mark = CardPhotoMark::factory()->create(['media_id' => $media->id, 'label' => 'Dent 1']);

    $this->actingAs($user)
        ->patch(route('submissions.cards.photos.marks.update', [$user->currentTeam, $submission, $card, $media, $mark]), [
            'completed' => true,
        ])
        ->assertSessionHasNoErrors()
        ->assertRedirect();

    expect($mark->fresh()->completed_at)->not->toBeNull();

    $this->actingAs($user)
        ->get(route('submissions.show', [$user->currentTeam, $submission]))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('cards.0.photos.0.marks.0.completed', true));
});

test('a teammate can mark a completed issue incomplete', function () {
    $user = User::factory()->create();
    $submission = Submission::factory()->for($user->currentTeam)->withWaiver()->create();
    $card = Card::factory()->for($submission)->create();
    $media = $card->addMedia(UploadedFile::fake()->image('front.jpg'))->toMediaCollection(Card::PHOTOS_COLLECTION);
    $mark = CardPhotoMark::factory()->completed()->create(['media_id' => $media->id]);

    $this->actingAs($user)
        ->patch(route('submissions.cards.photos.marks.update', [$user->currentTeam, $submission, $card, $media, $mark]), [
            'completed' => false,
        ])
        ->assertSessionHasNoErrors()
        ->assertRedirect();

    expect($mark->fresh()->completed_at)->toBeNull();
});

test('a teammate can rename an issue', function () {
    $user = User::factory()->create();
    $submission = Submission::factory()->for($user->currentTeam)->withWaiver()->create();
    $card = Card::factory()->for($submission)->create();
    $media = $card->addMedia(UploadedFile::fake()->image('front.jpg'))->toMediaCollection(Card::PHOTOS_COLLECTION);
    $mark = CardPhotoMark::factory()->create(['media_id' => $media->id, 'label' => 'Dent 1']);

    $this->actingAs($user)
        ->patch(route('submissions.cards.photos.marks.update', [$user->currentTeam, $submission, $card, $media, $mark]), [
            'label' => 'Crease 2',
        ])
        ->assertSessionHasNoErrors()
        ->assertRedirect();

    expect($mark->fresh()->label)->toBe('Crease 2');
});

test('a teammate can move an issue on the photo', function () {
    $user = User::factory()->create();
    $submission = Submission::factory()->for($user->currentTeam)->withWaiver()->create();
    $card = Card::factory()->for($submission)->create();
    $media = $card->addMedia(UploadedFile::fake()->image('front.jpg'))->toMediaCollection(Card::PHOTOS_COLLECTION);
    $mark = CardPhotoMark::factory()->create(['media_id' => $media->id]);
    $geometry = ['x' => 0.4, 'y' => 0.5, 'width' => 0.15, 'height' => 0.12];

    $this->actingAs($user)
        ->patch(route('submissions.cards.photos.marks.update', [$user->currentTeam, $submission, $card, $media, $mark]), [
            'geometry' => $geometry,
        ])
        ->assertSessionHasNoErrors()
        ->assertRedirect();

    expect($mark->fresh()->geometry)->toEqual($geometry);
});

test('a teammate can remove an issue', function () {
    $user = User::factory()->create();
    $submission = Submission::factory()->for($user->currentTeam)->withWaiver()->create();
    $card = Card::factory()->for($submission)->create();
    $media = $card->addMedia(UploadedFile::fake()->image('front.jpg'))->toMediaCollection(Card::PHOTOS_COLLECTION);
    $mark = CardPhotoMark::factory()->create(['media_id' => $media->id, 'label' => 'Dent 1']);

    $this->actingAs($user)
        ->delete(route('submissions.cards.photos.marks.destroy', [$user->currentTeam, $submission, $card, $media, $mark]))
        ->assertRedirect();

    $this->assertModelMissing($mark);
});

test('removing a photo removes its issues', function () {
    $user = User::factory()->create();
    $submission = Submission::factory()->for($user->currentTeam)->withWaiver()->create();
    $card = Card::factory()->for($submission)->create();
    $media = $card->addMedia(UploadedFile::fake()->image('front.jpg'))->toMediaCollection(Card::PHOTOS_COLLECTION);
    $mark = CardPhotoMark::factory()->create(['media_id' => $media->id]);

    $this->actingAs($user)
        ->delete(route('submissions.cards.photos.destroy', [$user->currentTeam, $submission, $card, $media]))
        ->assertRedirect();

    $this->assertModelMissing($mark);
});

test('an issue needs a usable name', function (string $label, string $message) {
    $user = User::factory()->create();
    $submission = Submission::factory()->for($user->currentTeam)->withWaiver()->create();
    $card = Card::factory()->for($submission)->create();
    $media = $card->addMedia(UploadedFile::fake()->image('front.jpg'))->toMediaCollection(Card::PHOTOS_COLLECTION);

    $this->actingAs($user)
        ->post(route('submissions.cards.photos.marks.store', [$user->currentTeam, $submission, $card, $media]), [
            'type' => 'circle',
            'label' => $label,
            'geometry' => ['x' => 0.2, 'y' => 0.3, 'width' => 0.15, 'height' => 0.1],
        ])
        ->assertSessionHasErrors(['label' => $message]);

    expect(CardPhotoMark::query()->count())->toBe(0);
})->with([
    'blank' => ['   ', 'The label field is required.'],
    'too long' => [str_repeat('a', 121), 'The label field must not be greater than 120 characters.'],
]);

test('an issue mark has to sit on the photo', function () {
    $user = User::factory()->create();
    $submission = Submission::factory()->for($user->currentTeam)->withWaiver()->create();
    $card = Card::factory()->for($submission)->create();
    $media = $card->addMedia(UploadedFile::fake()->image('front.jpg'))->toMediaCollection(Card::PHOTOS_COLLECTION);

    $this->actingAs($user)
        ->post(route('submissions.cards.photos.marks.store', [$user->currentTeam, $submission, $card, $media]), [
            'type' => 'circle',
            'label' => 'Dent 1',
            'geometry' => ['x' => 1.5, 'y' => 0.3, 'width' => 0.15, 'height' => 0.1],
        ])
        ->assertSessionHasErrors(['geometry.x' => 'The geometry.x field must be between 0 and 1.']);

    expect(CardPhotoMark::query()->count())->toBe(0);
});

test('completing an issue only accepts true or false', function () {
    $user = User::factory()->create();
    $submission = Submission::factory()->for($user->currentTeam)->withWaiver()->create();
    $card = Card::factory()->for($submission)->create();
    $media = $card->addMedia(UploadedFile::fake()->image('front.jpg'))->toMediaCollection(Card::PHOTOS_COLLECTION);
    $mark = CardPhotoMark::factory()->create(['media_id' => $media->id]);

    $this->actingAs($user)
        ->patch(route('submissions.cards.photos.marks.update', [$user->currentTeam, $submission, $card, $media, $mark]), [
            'completed' => 'nope',
        ])
        ->assertSessionHasErrors(['completed' => 'The completed field must be true or false.']);

    expect($mark->fresh()->completed_at)->toBeNull();
});

test('an issue mark has to be a circle, arrow, or text label', function () {
    $user = User::factory()->create();
    $submission = Submission::factory()->for($user->currentTeam)->withWaiver()->create();
    $card = Card::factory()->for($submission)->create();
    $media = $card->addMedia(UploadedFile::fake()->image('front.jpg'))->toMediaCollection(Card::PHOTOS_COLLECTION);

    $this->actingAs($user)
        ->post(route('submissions.cards.photos.marks.store', [$user->currentTeam, $submission, $card, $media]), [
            'type' => 'scribble',
            'label' => 'Dent 1',
            'geometry' => ['x' => 0.2, 'y' => 0.3],
        ])
        ->assertSessionHasErrors(['type' => 'The selected type is invalid.']);

    expect(CardPhotoMark::query()->count())->toBe(0);
});

test('an issue mark has to be large enough to see', function (array $payload, string $message) {
    $user = User::factory()->create();
    $submission = Submission::factory()->for($user->currentTeam)->withWaiver()->create();
    $card = Card::factory()->for($submission)->create();
    $media = $card->addMedia(UploadedFile::fake()->image('front.jpg'))->toMediaCollection(Card::PHOTOS_COLLECTION);

    $this->actingAs($user)
        ->post(route('submissions.cards.photos.marks.store', [$user->currentTeam, $submission, $card, $media]), $payload)
        ->assertSessionHasErrors(['geometry' => $message]);

    expect(CardPhotoMark::query()->count())->toBe(0);
})->with([
    'circle' => [[
        'type' => 'circle',
        'label' => 'Dent 1',
        'geometry' => ['x' => 0.2, 'y' => 0.2, 'width' => 0.001, 'height' => 0.2],
    ], 'Draw a larger circle around the issue.'],
    'arrow' => [[
        'type' => 'arrow',
        'label' => 'Dent 1',
        'geometry' => ['x1' => 0.2, 'y1' => 0.2, 'x2' => 0.201, 'y2' => 0.2],
    ], 'Draw a longer arrow.'],
]);

test('a guest cannot mark an issue', function () {
    $submission = Submission::factory()->withWaiver()->create();
    $card = Card::factory()->for($submission)->create();
    $media = $card->addMedia(UploadedFile::fake()->image('front.jpg'))->toMediaCollection(Card::PHOTOS_COLLECTION);

    $this->post(route('submissions.cards.photos.marks.store', [$submission->team, $submission, $card, $media]), [
        'type' => 'text',
        'label' => 'Dent 1',
        'geometry' => ['x' => 0.4, 'y' => 0.6],
    ])->assertRedirect(route('login'));

    expect(CardPhotoMark::query()->count())->toBe(0);
});

test('an issue cannot be marked on another shop card', function () {
    $user = User::factory()->create();
    $foreignSubmission = Submission::factory()->withWaiver()->create();
    $card = Card::factory()->for($foreignSubmission)->create();
    $media = $card->addMedia(UploadedFile::fake()->image('front.jpg'))->toMediaCollection(Card::PHOTOS_COLLECTION);

    $this->actingAs($user)
        ->post(route('submissions.cards.photos.marks.store', [$user->currentTeam, $foreignSubmission, $card, $media]), [
            'type' => 'text',
            'label' => 'Dent 1',
            'geometry' => ['x' => 0.4, 'y' => 0.6],
        ])
        ->assertNotFound();

    expect(CardPhotoMark::query()->count())->toBe(0);
});

test('a photo on another card cannot be marked through this card', function () {
    $user = User::factory()->create();
    $submission = Submission::factory()->for($user->currentTeam)->withWaiver()->create();
    $card = Card::factory()->for($submission)->create();
    $otherCard = Card::factory()->for($submission)->create();
    $media = $otherCard->addMedia(UploadedFile::fake()->image('front.jpg'))->toMediaCollection(Card::PHOTOS_COLLECTION);

    $this->actingAs($user)
        ->post(route('submissions.cards.photos.marks.store', [$user->currentTeam, $submission, $card, $media]), [
            'type' => 'text',
            'label' => 'Dent 1',
            'geometry' => ['x' => 0.4, 'y' => 0.6],
        ])
        ->assertNotFound();

    expect(CardPhotoMark::query()->count())->toBe(0);
});

test('an issue on one photo cannot be changed through another photo', function () {
    $user = User::factory()->create();
    $submission = Submission::factory()->for($user->currentTeam)->withWaiver()->create();
    $card = Card::factory()->for($submission)->create();
    $media = $card->addMedia(UploadedFile::fake()->image('front.jpg'))->toMediaCollection(Card::PHOTOS_COLLECTION);
    $other = $card->addMedia(UploadedFile::fake()->image('back.jpg'))->toMediaCollection(Card::PHOTOS_COLLECTION);
    $mark = CardPhotoMark::factory()->create(['media_id' => $media->id, 'label' => 'Dent 1']);

    $this->actingAs($user)
        ->patch(route('submissions.cards.photos.marks.update', [$user->currentTeam, $submission, $card, $other, $mark]), [
            'label' => 'Stolen',
        ])
        ->assertNotFound();

    expect($mark->fresh()->label)->toBe('Dent 1');
});

test('issue marks on a portal photo appear on the customer portal', function () {
    $user = User::factory()->create();
    $submission = Submission::factory()->for($user->currentTeam)->withWaiver()->create();
    $card = Card::factory()->for($submission)->create();
    $media = $card->addMedia(UploadedFile::fake()->image('progress.jpg'))
        ->withCustomProperties(['kind' => 'in_progress'])
        ->toMediaCollection(Card::CUSTOMER_PHOTOS_COLLECTION);
    CardPhotoMark::factory()->create(['media_id' => $media->id, 'label' => 'Dent 1']);
    $internal = $card->addMedia(UploadedFile::fake()->image('shop.jpg'))
        ->toMediaCollection(Card::PHOTOS_COLLECTION);
    CardPhotoMark::factory()->create(['media_id' => $internal->id, 'label' => 'Shop only dent']);

    $this->get(route('portal.show', $submission))
        ->assertOk()
        ->assertDontSee('Shop only dent')
        ->assertInertia(fn (Assert $page) => $page
            ->where('cards.0.customerUpdate.photos.0.marks.0.label', 'Dent 1')
            ->where('cards.0.customerUpdate.photos.0.marks.0.type', 'circle')
            ->where('cards.0.customerUpdate.photos.0.marks.0.completed', false)
            ->missing('cards.0.photos'));

    $this->actingAs($user)
        ->get(route('submissions.show', [$user->currentTeam, $submission]))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('cards.0.customerUpdate.photos.0.marks.0.label', 'Dent 1')
            ->where('cards.0.photos.0.marks.0.label', 'Shop only dent'));
});
