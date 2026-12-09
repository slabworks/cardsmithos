<?php

use App\Models\BusinessSettings;
use App\Models\Card;
use App\Models\Customer;
use App\Models\Estimate;
use App\Models\EstimateItem;
use App\Models\Inquiry;
use App\Models\ServiceWaiver;
use App\Models\Submission;
use App\Models\User;
use App\Notifications\Inquiries\InquirySubmitted;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Notifications\Events\NotificationSent;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    config(['cardsmithos.inquiries.enabled' => false]);
});

test('public shops show direct contact details while inquiry links and submissions are unavailable', function () {
    Notification::fake();
    $shop = BusinessSettings::factory()->listed()->create([
        'contact_email' => 'repairs@example.com',
        'instagram_handle' => 'repairbench',
    ]);

    $this->get(route('directory.show', $shop->store_slug))->assertInertia(fn (Assert $page) => $page
        ->where('inquiriesEnabled', false)
        ->where('shop.contactEmail', 'repairs@example.com')
        ->where('shop.instagramHandle', 'repairbench'));

    $this->get(route('inquiry.create', $shop->store_slug))->assertNotFound();
    $this->withSession(['inquiry_receipt' => [$shop->id => 42]])->get(route('inquiry.received', $shop->store_slug))->assertNotFound();
    $this->postJson(route('inquiry.search', $shop->store_slug), ['q' => 'Charizard', 'tcg' => 'pokemon'])->assertNotFound();
    $this->post(route('inquiry.store', $shop->store_slug), [
        'name' => 'Collector', 'email' => 'collector@example.com',
        'cards' => [['card_name' => 'Charizard', 'tcg' => 'pokemon', 'issues' => ['whitening']]],
    ])->assertNotFound();

    $this->assertDatabaseEmpty('inquiries');
    Notification::assertNothingSent();
});

test('a shop owner cannot open or act on a saved inquiry while inquiries are paused', function () {
    $owner = User::factory()->create();
    $team = $owner->currentTeam;
    $inquiry = Inquiry::factory()->for($team)->create();
    $waiver = ServiceWaiver::factory()->for($team)->signed()->create(['signer_email' => $inquiry->email]);

    $this->actingAs($owner)->get(route('inquiries.index', $team))->assertNotFound();
    $this->get(route('inquiries.show', [$team, $inquiry]))->assertNotFound();
    $this->post(route('inquiries.estimates.store', [$team, $inquiry]))->assertNotFound();
    $this->post(route('inquiries.waiver.store', [$team, $inquiry]))->assertNotFound();
    $this->post(route('inquiries.confirm', [$team, $inquiry]), ['service_waiver_id' => $waiver->id])->assertNotFound();

    $this->assertDatabaseEmpty('estimates');
    $this->assertDatabaseCount('service_waivers', 1);
    expect($inquiry->fresh())->confirmed_at->toBeNull()->service_waiver_id->toBeNull();
});

test('a quote opened from an old link can be approved and taken in with a signed waiver collected directly', function () {
    Notification::fake();
    $owner = User::factory()->create();
    $team = $owner->currentTeam;
    $inquiry = Inquiry::factory()->for($team)->create(['email' => 'collector@example.com']);
    $quote = Estimate::factory()->sent()->for($team)->for($inquiry)->create([
        'service_waiver_id' => null, 'customer_email' => $inquiry->email,
    ]);
    $item = EstimateItem::factory()->for($quote)->create(['fee_cents' => 2400, 'inquiry_details' => [
        'notes' => 'Original condition report', 'issues' => ['whitening'], 'photos' => [],
    ]]);

    $this->get(route('estimate.show', $quote))->assertInertia(fn (Assert $page) => $page
        ->where('estimate.items.0.id', $item->id)
        ->where('estimate.items.0.inquiryDetails', null)
        ->where('estimate.inquiryId', null)
        ->where('canRespond', true));
    $this->post(route('estimate.respond', $quote), [
        'accepted' => true, 'signer_name' => 'Collector',
        'decisions' => [['id' => $item->id, 'decision' => 'approved']],
    ])->assertRedirect(route('estimate.show', $quote))->assertSessionHasNoErrors();
    $this->post(route('estimate.waiver', $quote))->assertNotFound();
    $this->get(route('estimate.show', $quote))->assertInertia(fn (Assert $page) => $page
        ->where('waiverSigningUrl', null)->where('requestWaiverUrl', null));

    $customer = Customer::factory()->for($team)->create();
    $waiver = ServiceWaiver::factory()->forCustomer($customer)->signed()->create(['signer_email' => ' Collector@Example.Com ']);
    $this->actingAs($owner)->get(route('estimates.show', [$team, $quote]))
        ->assertInertia(fn (Assert $page) => $page->has('matchingWaivers', 1)->where('matchingWaivers.0.id', $waiver->id));
    $this->post(route('estimates.submission.store', [$team, $quote]), ['service_waiver_id' => $waiver->id])
        ->assertSessionHasNoErrors();
    $submission = Submission::query()->sole();
    expect($submission)->estimate_id->toBe($quote->id)->customer_id->toBe($customer->id);
    expect($submission->cards()->sole())->estimate_item_id->toBe($item->id)->estimated_fee->toBe('24.00');
    expect($quote->fresh())->service_waiver_id->toBe($waiver->id);
    expect($inquiry->fresh())->confirmed_at->toBeNull();
});

test('a previously quoted job cannot start from an ineligible waiver while inquiries are paused', function (string $reason) {
    $owner = User::factory()->create();
    $team = $owner->currentTeam;
    $inquiry = Inquiry::factory()->for($team)->create();
    $quote = Estimate::factory()->for($team)->for($inquiry)->responded()->create([
        'service_waiver_id' => null, 'customer_email' => 'collector@example.com',
    ]);
    EstimateItem::factory()->for($quote)->create(['decision' => 'approved']);
    $customer = Customer::factory()->for($reason === 'another shop' ? User::factory()->create()->currentTeam : $team)->create();
    $waiver = ServiceWaiver::factory()->forCustomer($customer)->signed()->create([
        'signer_email' => $reason === 'another signer' ? 'elsewhere@example.com' : 'collector@example.com',
        'signed_at' => $reason === 'unsigned' ? null : now(),
        'customer_id' => $reason === 'unassigned' ? null : $customer->id,
    ]);

    $this->actingAs($owner)->get(route('estimates.show', [$team, $quote]))
        ->assertInertia(fn (Assert $page) => $page->where('matchingWaivers', []));
    $this->post(route('estimates.submission.store', [$team, $quote]), ['service_waiver_id' => $waiver->id])
        ->assertSessionHasErrors('service_waiver_id');
    $this->assertDatabaseEmpty('submissions');
    expect($quote->fresh())->service_waiver_id->toBeNull();
})->with(['another shop', 'another signer', 'unsigned', 'unassigned']);

test('a signed waiver already attached to a quote takes staff straight to its submission', function (bool $fromInquiry) {
    $owner = User::factory()->create();
    $team = $owner->currentTeam;
    $customer = Customer::factory()->for($team)->create();
    $waiver = ServiceWaiver::factory()->forCustomer($customer)->signed()->create();
    $quote = Estimate::factory()->for($waiver, 'waiver')->responded()->create([
        'inquiry_id' => $fromInquiry ? Inquiry::factory()->for($team)->create()->id : null,
        'customer_email' => $waiver->signer_email,
    ]);
    EstimateItem::factory()->for($quote)->create(['decision' => 'approved']);

    $response = $this->actingAs($owner)->post(route('estimates.submission.store', [$team, $quote]));
    $response->assertSessionHasNoErrors();
    $submission = Submission::query()->sole();
    $response->assertRedirect(route('submissions.show', [$team, $submission]));
    expect($submission)->customer_id->toBe($customer->id)->estimate_id->toBe($quote->id);
    expect($quote->fresh())->service_waiver_id->toBe($waiver->id);
})->with(['waiver quote' => false, 'legacy inquiry quote' => true]);

test('an old quote linked to a different signer cannot create a submission', function () {
    $owner = User::factory()->create();
    $team = $owner->currentTeam;
    $customer = Customer::factory()->for($team)->create();
    $inquiry = Inquiry::factory()->for($team)->create(['email' => 'collector@example.com']);
    $waiver = ServiceWaiver::factory()->forCustomer($customer)->signed()->create(['signer_email' => 'another@example.com']);
    $quote = Estimate::factory()->for($waiver, 'waiver')->for($inquiry)->responded()->create(['customer_email' => $inquiry->email]);
    EstimateItem::factory()->for($quote)->create(['decision' => 'approved']);

    $this->actingAs($owner)->post(route('estimates.submission.store', [$team, $quote]))->assertSessionHasErrors();
    $this->assertDatabaseEmpty('submissions');
    expect($quote->fresh())->service_waiver_id->toBe($waiver->id);
});

test('staff can link a signed legacy waiver to its matching customer from the waiver page', function () {
    $owner = User::factory()->create();
    $team = $owner->currentTeam;
    $waiver = ServiceWaiver::factory()->for($team)->signed()->create(['signer_email' => 'collector@example.com']);
    Inquiry::factory()->for($team)->for($waiver, 'waiver')->create(['email' => 'collector@example.com']);
    $other = Customer::factory()->for($team)->create(['email' => 'another@example.com']);
    $match = Customer::factory()->for($team)->create(['email' => 'Collector@Example.com']);

    $this->actingAs($owner)->get(route('waivers.show', [$team, $waiver]))
        ->assertInertia(fn (Assert $page) => $page->has('customers', 1)->where('customers.0.id', $match->id));
    $this->from(route('waivers.show', [$team, $waiver]))->post(route('waivers.create-customer', [$team, $waiver]))
        ->assertRedirect(route('waivers.show', [$team, $waiver]));
    $this->assertDatabaseCount('customers', 2);
    expect($waiver->fresh())->customer_id->toBeNull();
    $this->patch(route('waivers.update', [$team, $waiver]), ['customer_id' => $other->id])
        ->assertSessionHasErrors('customer_id');
    expect($waiver->fresh())->customer_id->toBeNull();
    $this->patch(route('waivers.update', [$team, $waiver]), ['customer_id' => $match->id])->assertSessionHasNoErrors();
    expect($waiver->fresh())->customer_id->toBe($match->id);
});

test('a signed legacy waiver can create its customer when the shop has no matching contact', function () {
    $owner = User::factory()->create();
    $team = $owner->currentTeam;
    $waiver = ServiceWaiver::factory()->for($team)->signed()->create(['signer_email' => 'collector@example.com']);
    Inquiry::factory()->for($team)->for($waiver, 'waiver')->create(['email' => 'collector@example.com']);
    Customer::factory()->create(['email' => 'collector@example.com']);

    $this->actingAs($owner)->from(route('waivers.show', [$team, $waiver]))
        ->post(route('waivers.create-customer', [$team, $waiver]))->assertRedirect(route('waivers.show', [$team, $waiver]));
    $customer = $team->customers()->sole();
    expect($customer)->email->toBe('collector@example.com');
    expect($waiver->fresh())->customer_id->toBe($customer->id);
});

test('mixed repair pages keep existing inquiry details out of card and waiver views', function () {
    $owner = User::factory()->create();
    $team = $owner->currentTeam;
    $waiver = ServiceWaiver::factory()->for($team)->create();
    $inquiry = Inquiry::factory()->for($team)->for($waiver, 'waiver')->create();
    $quote = Estimate::factory()->for($team)->for($inquiry)->responded()->create(['customer_email' => $inquiry->email]);
    $item = EstimateItem::factory()->for($quote)->create(['decision' => 'approved', 'inquiry_details' => [
        'issues' => ['whitening'], 'notes' => 'Original condition report', 'photos' => [],
    ]]);
    $submission = Submission::factory()->for($team)->for($quote)->create();
    $card = Card::factory()->for($submission)->for($item, 'estimateItem')->create();

    $this->get($waiver->signingUrl())->assertInertia(fn (Assert $page) => $page
        ->where('inquiryContact', null)->where('suggestedCards', []));
    $this->actingAs($owner)->get(route('waivers.show', [$team, $waiver]))->assertInertia(fn (Assert $page) => $page
        ->where('inquiries', []));
    $this->get(route('submissions.cards.edit', [$team, $submission, $card]))->assertInertia(fn (Assert $page) => $page
        ->where('inquiryDetails', null));
});

test('a previously queued inquiry email is suppressed at delivery time', function () {
    Event::fake([NotificationSent::class]);
    $owner = User::factory()->create();
    $inquiry = Inquiry::factory()->for($owner->currentTeam)->create();

    Notification::sendNow($owner, new InquirySubmitted($inquiry), ['mail']);

    Event::assertNotDispatched(NotificationSent::class);
});

test('the scheduler skips the inquiry form shipping price refresh while inquiries are paused', function () {
    $refresh = collect(app(Schedule::class)->events())
        ->first(fn ($event) => str_contains($event->command ?? '', 'shipping:refresh-prices'));

    expect($refresh?->filtersPass(app()) ?? false)->toBeFalse();
});
