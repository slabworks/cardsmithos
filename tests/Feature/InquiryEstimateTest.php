<?php

use App\Enums\EstimateStatus;
use App\Models\CatalogCard;
use App\Models\Estimate;
use App\Models\Inquiry;
use App\Models\ServiceWaiver;
use App\Models\User;
use App\Notifications\Estimates\EstimatePublished;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    config(['cardsmithos.inquiries.enabled' => true]);
});

test('an inquiry creates a draft with its cards and damage and reopens that draft on repeated requests', function () {
    Notification::fake();
    Storage::fake('s3');
    config(['media-library.disk_name' => 's3']);
    $user = User::factory()->create();
    $catalog = CatalogCard::factory()->create();
    $inquiry = Inquiry::factory()->for($user->currentTeam)->create(['cards' => [
        ['catalog_card_id' => $catalog->id, 'name' => $catalog->name, 'tcg' => 'pokemon', 'issues' => ['edge_lifts', 'whitening'], 'notes' => 'Top edge lifting.'],
        ['name' => 'Second copy', 'tcg' => 'pokemon', 'issues' => ['dents'], 'notes' => 'Back dent.'],
    ]]);
    $pins = [['x' => 0.25, 'y' => 0.75, 'label' => 'Dent']];
    $photo = $inquiry->addMedia(UploadedFile::fake()->image('back.jpg'))
        ->withCustomProperties(['card_index' => 1, 'annotations' => $pins])->toMediaCollection(Inquiry::PHOTOS_COLLECTION);

    $this->actingAs($user)->post(route('inquiries.estimates.store', [$user->currentTeam, $inquiry]), ['customer_email' => 'attacker@example.com'])
        ->assertRedirect()->assertSessionHasNoErrors();

    $estimate = Estimate::query()->sole();
    expect($estimate)->inquiry_id->toBe($inquiry->id)->service_waiver_id->toBeNull()
        ->customer_email->toBe($inquiry->email)->status->toBe(EstimateStatus::Draft);
    expect($estimate->items)->toHaveCount(2);
    expect($estimate->items[0])->catalog_card_id->toBe($catalog->id)->fee_cents->toBe(0);
    expect(collect($estimate->items[0]->inquiry_details)->sortKeys()->all())
        ->toBe(['issues' => ['edge_lifts', 'whitening'], 'notes' => 'Top edge lifting.', 'photos' => []]);
    $photos = $estimate->items[1]->inquiry_details['photos'];
    expect($photos)->toHaveCount(1)
        ->and($photos[0]['id'])->toBe($photo->id)
        ->and($photos[0]['annotations'])->toHaveCount(1)
        ->and(collect($photos[0]['annotations'][0])->sortKeys()->all())->toBe(['label' => 'Dent', 'x' => 0.25, 'y' => 0.75]);
    $this->post(route('inquiries.estimates.store', [$user->currentTeam, $inquiry]))
        ->assertRedirect(route('estimates.show', [$user->currentTeam, $estimate]));
    $this->assertDatabaseCount('estimates', 1);
    $this->assertDatabaseCount('estimate_items', 2);
    $this->get(route('estimates.show', [$user->currentTeam, $estimate]))->assertInertia(fn (Assert $page) => $page
        ->where('waiver', null)
        ->where('estimate.inquiryId', $inquiry->id)
        ->where('estimate.items.0.inquiryDetails.issueLabels', ['Edge lifts', 'Whitening'])
        ->has('estimate.items.0.inquiryDetails.photos', 0)
        ->where('estimate.items.1.inquiryDetails.photos.0.id', $photo->team_number)
        ->where('estimate.items.1.inquiryDetails.photos.0.annotations.0.label', 'Dent'));
    $this->get(route('estimate.show', $estimate))->assertNotFound();
    $this->assertDatabaseCount('customers', 0);
    Notification::assertNothingSent();
});

test('inquiry estimates can be priced sent and approved before a waiver without starting repair work', function () {
    Notification::fake();
    $user = User::factory()->create();
    $inquiry = Inquiry::factory()->for($user->currentTeam)->create();
    $this->actingAs($user)->post(route('inquiries.estimates.store', [$user->currentTeam, $inquiry]));
    $estimate = Estimate::query()->sole();
    $item = $estimate->items()->sole();
    $snapshot = $item->inquiry_details;

    $this->patch(route('estimates.update', [$user->currentTeam, $estimate]), ['items' => [[
        'id' => $item->id, 'name' => $item->name, 'tcg' => 'pokemon', 'fee' => '35.00',
    ]]])->assertSessionHasNoErrors();
    $this->post(route('estimates.send', [$user->currentTeam, $estimate]))->assertSessionHasNoErrors();

    expect($item->fresh())->fee_cents->toBe(3500)->inquiry_details->toBe($snapshot);
    expect($estimate->fresh())->status->toBe(EstimateStatus::Sent)->service_waiver_id->toBeNull();
    Notification::assertSentOnDemand(EstimatePublished::class, fn ($notification, $channels, $notifiable) => $notifiable->routes['mail'] === $inquiry->email);
    $this->get(route('estimate.show', $estimate))->assertInertia(fn (Assert $page) => $page
        ->where('canRespond', true)->where('estimate.items.0.inquiryDetails.notes', 'Crease near the corner.'));
    $this->post(route('estimate.respond', $estimate), [
        'signer_name' => $inquiry->name, 'accepted' => true,
        'decisions' => [['id' => $item->id, 'decision' => 'approved']],
    ])->assertRedirect(route('estimate.show', $estimate))->assertSessionHasNoErrors();
    expect($estimate->fresh())->status->toBe(EstimateStatus::Responded)->approved_subtotal_cents->toBe(3500);
    $this->assertDatabaseCount('service_waivers', 0);
    $this->assertDatabaseCount('submissions', 0);
});

test('linking a signed waiver connects inquiry estimates without changing their published quote', function (bool $sent) {
    Notification::fake();
    $user = User::factory()->create();
    $inquiry = Inquiry::factory()->for($user->currentTeam)->create();
    $waiver = ServiceWaiver::factory()->signed()->for($user->currentTeam)->create(['signer_email' => $inquiry->email]);
    $this->actingAs($user)->post(route('inquiries.estimates.store', [$user->currentTeam, $inquiry]));
    $estimate = Estimate::query()->sole();
    if ($sent) {
        $this->post(route('estimates.send', [$user->currentTeam, $estimate]))->assertSessionHasNoErrors();
    }
    $before = $estimate->fresh()->only(['customer_email', 'customer_name', 'status', 'published_at', 'terms']);

    $this->post(route('inquiries.confirm', [$user->currentTeam, $inquiry]), ['service_waiver_id' => $waiver->id])
        ->assertSessionHasNoErrors();

    expect($estimate->fresh())->service_waiver_id->toBe($waiver->id);
    expect($estimate->fresh()->only(array_keys($before)))->toEqual($before);
    $this->get(route('inquiries.show', [$user->currentTeam, $inquiry]))->assertInertia(fn (Assert $page) => $page
        ->has('estimates', 1)->where('estimates.0.id', $estimate->id));
})->with(['draft' => false, 'sent' => true]);

test('guests and other shops cannot create estimates from an inquiry', function () {
    $user = User::factory()->create();
    $foreign = Inquiry::factory()->create();

    $this->post(route('inquiries.estimates.store', [$foreign->team, $foreign]))->assertRedirect(route('login'));
    $this->actingAs($user)->post(route('inquiries.estimates.store', [$user->currentTeam, $foreign]))->assertNotFound();

    $this->assertDatabaseCount('estimates', 0);
});

test('a new draft can follow a sent inquiry estimate without altering the first quote', function () {
    Notification::fake();
    $user = User::factory()->create();
    $inquiry = Inquiry::factory()->for($user->currentTeam)->create();
    $this->actingAs($user)->post(route('inquiries.estimates.store', [$user->currentTeam, $inquiry]));
    $first = Estimate::query()->sole();
    $this->post(route('estimates.send', [$user->currentTeam, $first]))->assertSessionHasNoErrors();

    $this->post(route('inquiries.estimates.store', [$user->currentTeam, $inquiry]))->assertSessionHasNoErrors();

    expect($inquiry->estimates()->count())->toBe(2);
    expect($first->fresh())->status->toBe(EstimateStatus::Sent);
    expect($inquiry->estimates()->latest('id')->first())->status->toBe(EstimateStatus::Draft);
    $this->patch(route('estimates.update', [$user->currentTeam, $first]), ['items' => []])->assertSessionHasErrors('estimate');
});

test('inquiry snapshots retain damage and pins and never include another inquiry photo', function () {
    Storage::fake('s3');
    config(['media-library.disk_name' => 's3']);
    $user = User::factory()->create();
    $inquiry = Inquiry::factory()->for($user->currentTeam)->create();
    $other = Inquiry::factory()->create();
    $foreignPhoto = $other->addMedia(UploadedFile::fake()->image('private.jpg'))->toMediaCollection(Inquiry::PHOTOS_COLLECTION);
    $photo = $inquiry->addMedia(UploadedFile::fake()->image('front.jpg'))->withCustomProperties([
        'card_index' => 0, 'annotations' => [['x' => 0.5, 'y' => 0.5, 'label' => 'Original crease']],
    ])->toMediaCollection(Inquiry::PHOTOS_COLLECTION);
    $this->actingAs($user)->post(route('inquiries.estimates.store', [$user->currentTeam, $inquiry]));
    $estimate = Estimate::query()->sole();
    $item = $estimate->items()->sole();
    $details = $item->inquiry_details;
    $details['photos'][] = ['id' => $foreignPhoto->id, 'annotations' => []];
    $item->update(['inquiry_details' => $details]);
    $photo->setCustomProperty('annotations', [])->save();
    $inquiry->update(['cards' => []]);

    $this->get(route('estimates.show', [$user->currentTeam, $estimate]))->assertInertia(fn (Assert $page) => $page
        ->has('estimate.items.0.inquiryDetails.photos', 1)
        ->where('estimate.items.0.inquiryDetails.photos.0.id', $photo->team_number)
        ->where('estimate.items.0.inquiryDetails.photos.0.annotations.0.label', 'Original crease')
        ->where('estimate.items.0.inquiryDetails.notes', 'Crease near the corner.'));
});

test('empty inquiries and absent waiver rosters return useful errors', function () {
    $user = User::factory()->create();
    $empty = Inquiry::factory()->for($user->currentTeam)->create(['cards' => []]);
    $this->actingAs($user)->post(route('inquiries.estimates.store', [$user->currentTeam, $empty]))->assertSessionHasErrors('estimate');
    $this->assertDatabaseCount('estimates', 0);
    $inquiry = Inquiry::factory()->for($user->currentTeam)->create();
    $this->post(route('inquiries.estimates.store', [$user->currentTeam, $inquiry]));
    $estimate = Estimate::query()->sole();

    $this->post(route('estimates.roster', [$user->currentTeam, $estimate]))->assertSessionHasErrors('estimate');

    expect($estimate->items()->count())->toBe(1);
});

test('staff and customer estimates hide a source inquiry owned by another shop', function () {
    $owner = User::factory()->create();
    $team = $owner->currentTeam;
    $otherInquiry = Inquiry::factory()->create();
    $otherWaiver = ServiceWaiver::factory()->for($otherInquiry->team)->create();
    $estimate = Estimate::factory()->for($team)->for($otherInquiry)->for($otherWaiver, 'waiver')->sent()->create();
    $estimate->items()->create([
        'position' => 1, 'name' => 'Pikachu', 'tcg' => 'pokemon', 'fee_cents' => 1000,
        'inquiry_details' => ['issues' => ['dents'], 'notes' => 'Private intake notes.', 'photos' => []],
    ]);

    $this->get($estimate->customerUrl())->assertInertia(fn (Assert $page) => $page
        ->where('estimate.inquiryId', null)->where('estimate.items.0.inquiryDetails', null)
        ->where('waiverSigningUrl', null));
    $this->actingAs($owner)->get(route('estimates.show', [$team, $estimate]))->assertInertia(fn (Assert $page) => $page
        ->where('estimate.inquiryId', null)->where('estimate.items.0.inquiryDetails', null)->where('waiver', null));
    $this->get(route('estimates.index', $team))->assertInertia(fn (Assert $page) => $page
        ->where('estimates.data.0.inquiryId', null)->where('estimates.data.0.waiverId', null));
});

test('creating a quote and confirming an inquiry leave a foreign shop draft alone', function () {
    $owner = User::factory()->create();
    $team = $owner->currentTeam;
    $inquiry = Inquiry::factory()->for($team)->create();
    $other = User::factory()->create();
    $foreignDraft = Estimate::factory()->for($other->currentTeam)->for($inquiry)->create(['service_waiver_id' => null]);
    $waiver = ServiceWaiver::factory()->for($team)->signed()->create(['signer_email' => $inquiry->email]);

    $response = $this->actingAs($owner)->post(route('inquiries.estimates.store', [$team, $inquiry]));
    $draft = $team->estimates()->sole();
    $response->assertRedirect(route('estimates.show', [$team, $draft]));
    $this->post(route('inquiries.confirm', [$team, $inquiry]), ['service_waiver_id' => $waiver->id])->assertSessionHasNoErrors();

    expect($draft->fresh()->service_waiver_id)->toBe($waiver->id)
        ->and($foreignDraft->fresh()->service_waiver_id)->toBeNull();
});

test('a quote from a previously confirmed inquiry never copies a foreign shop waiver', function () {
    $owner = User::factory()->create();
    $waiver = ServiceWaiver::factory()->signed()->create();
    $inquiry = Inquiry::factory()->for($owner->currentTeam)->for($waiver, 'waiver')->create(['confirmed_at' => now()]);

    $this->actingAs($owner)->post(route('inquiries.estimates.store', [$owner->currentTeam, $inquiry]))->assertSessionHasNoErrors();
    expect($owner->currentTeam->estimates()->sole()->service_waiver_id)->toBeNull();
});
