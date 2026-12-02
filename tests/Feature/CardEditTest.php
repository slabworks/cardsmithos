<?php

use App\Enums\CardStatus;
use App\Models\Card;
use App\Models\CardTreatment;
use App\Models\Estimate;
use App\Models\EstimateItem;
use App\Models\Inquiry;
use App\Models\Submission;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;

test('the card edit page includes details photos treatments and form options', function () {
    Storage::fake('local');
    $user = User::factory()->create();
    $submission = Submission::factory()->for($user->currentTeam)->withSignedWaiver()->create();
    $card = Card::factory()->for($submission)->create(['status' => CardStatus::InProgress]);
    $card->addMedia(UploadedFile::fake()->image('front.jpg'))->toMediaCollection(Card::PHOTOS_COLLECTION);
    $card->addMedia(UploadedFile::fake()->image('after.jpg'))->toMediaCollection(Card::CUSTOMER_PHOTOS_COLLECTION);
    CardTreatment::factory()->for($card)->create(['user_id' => $user->id, 'notes' => 'Check the corner.']);

    $this->actingAs($user)->get(route('submissions.cards.edit', [$user->currentTeam, $submission, $card]))
        ->assertOk()->assertInertia(fn (Assert $page) => $page
        ->component('submissions/cards/edit')
        ->where('card.id', $card->id)
        ->where('card.name', $card->name)
        ->where('inquiryDetails', null)
        ->where('submission.id', $submission->id)
        ->where('submission.waiverSigned', true)
        ->has('card.photos', 1)
        ->where('card.photos.0.thumbUrl', fn (string $url) => $url !== '')
        ->has('card.customerUpdate.photos', 1)
        ->where('card.treatments.0.notes', 'Check the corner.')
        ->where('card.treatments.0.startedBy', $user->name)
        ->has('shop.currency')
        ->has('cardStatuses')->has('cardConditions')->has('rateTypes')
        ->has('customerCardStatuses')->has('customerPhotoKinds')
        ->has('tcgs')->has('catalogGames')->has('treatmentStages', 5));
});

test('saving card details returns to the card page', function () {
    $user = User::factory()->create();
    $submission = Submission::factory()->for($user->currentTeam)->withSignedWaiver()->create();
    $card = Card::factory()->for($submission)->create();
    $page = route('submissions.cards.edit', [$user->currentTeam, $submission, $card]);

    $this->actingAs($user)->from($page)->patch(route('submissions.cards.update', [$user->currentTeam, $submission, $card]), [
        'name' => 'Updated card', 'tcg' => $card->tcg->value, 'rate_type' => 'flat',
        'customer_status' => 'pending', 'customer_steps_taken' => 'Received and photographed.',
    ])->assertSessionHasNoErrors()->assertRedirect($page);
    expect($card->fresh()->name)->toBe('Updated card');
    expect($card->customerUpdate->steps_taken)->toBe('Received and photographed.');
});

test('starting a treatment returns to the card page with its updated status', function () {
    $user = User::factory()->create();
    $submission = Submission::factory()->for($user->currentTeam)->withSignedWaiver()->create();
    $card = Card::factory()->for($submission)->create();
    $page = route('submissions.cards.edit', [$user->currentTeam, $submission, $card]);
    $this->actingAs($user)->from($page)->post(route('submissions.cards.treatments.store', [$user->currentTeam, $submission, $card]), ['stage' => 'cold_press'])
        ->assertSessionHasNoErrors()->assertRedirect($page);
    $this->get($page)->assertInertia(fn (Assert $page) => $page
        ->where('card.status', 'in_progress')
        ->where('card.treatments.0.stage', 'cold_press'));
});

test('card edit pages require authentication and the correct shop and submission', function () {
    $user = User::factory()->create();
    $submission = Submission::factory()->for($user->currentTeam)->create();
    $card = Card::factory()->for($submission)->create();
    $page = route('submissions.cards.edit', [$user->currentTeam, $submission, $card]);
    $this->get($page)->assertRedirect(route('login'));
    $this->actingAs(User::factory()->create())->get($page)->assertForbidden();

    $otherSubmission = Submission::factory()->for($user->currentTeam)->create();
    $this->actingAs($user)->get(route('submissions.cards.edit', [$user->currentTeam, $otherSubmission, $card]))->assertNotFound();
    $foreignSubmission = Submission::factory()->create();
    $foreignCard = Card::factory()->for($foreignSubmission)->create();
    $this->get(route('submissions.cards.edit', [$user->currentTeam, $foreignSubmission, $foreignCard]))
        ->assertInertia(fn (Assert $page) => $page->where('card.name', $card->name));
    $this->get(route('submissions.cards.edit', [$foreignSubmission->team, $foreignSubmission, $foreignCard]))->assertForbidden();
});

test('staff see the original damage report for the exact quoted card without publishing it to the submission portal', function () {
    config(['cardsmithos.inquiries.enabled' => true]);
    Storage::fake('local');
    $user = User::factory()->create();
    $team = $user->currentTeam;
    $inquiry = Inquiry::factory()->for($team)->create();
    $estimate = Estimate::factory()->for($team)->for($inquiry)->create();
    $photo = $inquiry->addMedia(UploadedFile::fake()->image('damage.jpg'))->toMediaCollection(Inquiry::PHOTOS_COLLECTION);
    $otherPhoto = Inquiry::factory()->for($team)->create()
        ->addMedia(UploadedFile::fake()->image('unrelated.jpg'))->toMediaCollection(Inquiry::PHOTOS_COLLECTION);
    $annotations = [['x' => 0.25, 'y' => 0.5, 'label' => 'Bent top corner']];
    $item = EstimateItem::factory()->for($estimate)->create(['position' => 2, 'inquiry_details' => [
        'notes' => 'Check the ripple on the reverse.', 'issues' => ['corner_damage'],
        'photos' => [['id' => $photo->id, 'annotations' => $annotations], ['id' => $otherPhoto->id, 'annotations' => []]],
    ]]);
    EstimateItem::factory()->for($estimate)->create(['name' => $item->name, 'position' => 1]);
    $submission = Submission::factory()->for($team)->for($estimate)->create();
    $card = Card::factory()->for($submission)->for($item, 'estimateItem')->create(['name' => $item->name]);

    $this->get(route('portal.show', $submission))->assertInertia(fn (Assert $page) => $page
        ->missing('inquiryDetails')->missing('cards.0.inquiryDetails')
        ->has('cards.0.customerUpdate.photos', 0));

    $this->actingAs($user)->get(route('submissions.cards.edit', [$team, $submission, $card]))
        ->assertInertia(fn (Assert $page) => $page
            ->where('inquiryDetails.notes', 'Check the ripple on the reverse.')
            ->where('inquiryDetails.issueLabels', ['Corner damage'])
            ->has('inquiryDetails.photos', 1)
            ->where('inquiryDetails.photos.0.id', $photo->id)
            ->where('inquiryDetails.photos.0.url', fn (string $url) => $url !== '')
            ->where('inquiryDetails.photos.0.annotations', $annotations)
            ->has('card.photos', 0));
});

test('a mismatched source cannot expose an inquiry on the repair card', function (string $mismatch) {
    config(['cardsmithos.inquiries.enabled' => true]);
    $user = User::factory()->create();
    $team = $user->currentTeam;
    $foreign = User::factory()->create()->currentTeam;
    $inquiry = Inquiry::factory()->for($mismatch === 'inquiry shop' ? $foreign : $team)->create();
    $estimate = Estimate::factory()->for($mismatch === 'estimate shop' ? $foreign : $team)->for($inquiry)->create();
    $item = EstimateItem::factory()->for($estimate)->create([
        'inquiry_details' => ['issues' => [], 'photos' => [], 'notes' => 'Private damage notes'],
    ]);
    $submission = Submission::factory()->for($team)->for(
        $mismatch === 'different estimate' ? Estimate::factory()->for($team)->create() : $estimate
    )->create();
    $card = Card::factory()->for($submission)->for($item, 'estimateItem')->create();

    $this->actingAs($user)->get(route('submissions.cards.edit', [$team, $submission, $card]))
        ->assertOk()->assertInertia(fn (Assert $page) => $page->where('inquiryDetails', null));
})->with(['inquiry shop', 'estimate shop', 'different estimate']);
