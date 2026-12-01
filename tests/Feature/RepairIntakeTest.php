<?php

use App\Enums\CardStatus;
use App\Enums\Currency;
use App\Enums\EstimateDecision;
use App\Enums\EstimateStatus;
use App\Enums\SubmissionStatus;
use App\Models\Customer;
use App\Models\Estimate;
use App\Models\EstimateItem;
use App\Models\Inquiry;
use App\Models\ServiceWaiver;
use App\Models\Submission;
use App\Models\User;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia as Assert;

test('a customer can continue an approved inquiry to signing and staff can receive exactly the approved cards once', function () {
    config(['cardsmithos.inquiries.enabled' => true]);
    Notification::fake();
    $user = User::factory()->create();
    $team = $user->currentTeam;
    $settings = $team->settings();
    $settings->update(['currency' => Currency::Cad, 'tax_rate' => '13.00']);
    $inquiry = Inquiry::factory()->for($team)->create();
    $this->actingAs($user)->post(route('inquiries.estimates.store', [$team, $inquiry]))->assertSessionHasNoErrors();
    $estimate = $inquiry->estimates()->sole();
    $approved = $estimate->items()->sole();
    $approved->update(['fee_cents' => 2512]);
    $declined = EstimateItem::factory()->for($estimate)->create(['name' => 'Declined copy']);
    $this->post(route('estimates.send', [$team, $estimate]))->assertSessionHasNoErrors();
    auth()->logout();

    $this->post(route('estimate.respond', $estimate), [
        'signer_name' => $inquiry->name, 'accepted' => true,
        'decisions' => [['id' => $approved->id, 'decision' => 'approved'], ['id' => $declined->id, 'decision' => 'declined']],
    ])->assertSessionHasNoErrors();
    $this->get(route('estimate.show', $estimate))->assertInertia(fn (Assert $page) => $page
        ->where('waiverSigningUrl', null)->where('requestWaiverUrl', route('estimate.waiver', $estimate)));
    $this->post(route('estimate.waiver', $estimate))->assertRedirect();
    $waiver = $inquiry->fresh()->waiver;
    expect($waiver)->not->toBeNull();
    $this->post(route('estimate.waiver', $estimate))->assertRedirect($waiver->signingUrl());
    $this->assertDatabaseCount('service_waivers', 1);
    $this->get(route('estimate.show', $estimate))->assertInertia(fn (Assert $page) => $page
        ->where('waiverSigningUrl', $waiver->signingUrl())->where('requestWaiverUrl', null)->missing('submissionId'));
    $this->get($waiver->signingUrl())->assertInertia(fn (Assert $page) => $page
        ->where('inquiryContact.email', $inquiry->email)->has('suggestedCards', 1)->where('suggestedCards.0.name', $approved->name));
    $signature = ['signer_email' => $inquiry->email, 'signer_name' => $inquiry->name, 'agreed' => true];
    $this->post($waiver->signedUrlFor('waiver.sign'), [...$signature, 'signer_email' => 'someoneelse@example.org'])
        ->assertSessionHasErrors('signer_email');
    $this->post($waiver->signedUrlFor('waiver.sign'), $signature)->assertSessionHasNoErrors();
    $this->get(route('estimate.show', $estimate))->assertInertia(fn (Assert $page) => $page->where('waiverSigningUrl', null));

    $this->actingAs($user)->post(route('estimates.submission.store', [$team, $estimate]))->assertSessionHasErrors('estimate');
    $this->assertDatabaseCount('submissions', 0);
    $settings->update(['currency' => Currency::Eur, 'tax_rate' => '7.00']);
    $this->post(route('inquiries.confirm', [$team, $inquiry]), ['service_waiver_id' => $waiver->id])->assertSessionHasNoErrors();
    $this->post(route('estimates.submission.store', [$team, $estimate]))->assertSessionHasNoErrors();
    $submission = $estimate->submission()->sole();
    expect($submission->status)->toBe(SubmissionStatus::Pending)
        ->and($submission->customer_id)->toBe($inquiry->fresh()->customer_id);
    $card = $submission->cards()->sole();
    expect($card->name)->toBe($approved->name)
        ->and($card->estimate_item_id)->toBe($approved->id)
        ->and($card->collector_number)->toBe($approved->collector_number)
        ->and($card->status)->toBe(CardStatus::Pending)
        ->and($card->estimated_fee)->toBe('25.12')
        ->and($card->fee_is_manual)->toBeTrue();
    $this->post(route('estimates.submission.store', [$team, $estimate]))->assertRedirect(route('submissions.show', [$team, $submission]));
    $this->get(route('estimates.show', [$team, $estimate]))->assertInertia(fn (Assert $page) => $page->where('submissionId', $submission->id));
    $this->get(route('submissions.show', [$team, $submission]))->assertInertia(fn (Assert $page) => $page
        ->where('shop.currency', 'CAD')->where('totals.fees', '25.12')->where('totals.tax', '3.27'));
    $this->assertDatabaseCount('submissions', 1);
    $this->assertDatabaseCount('cards', 1);
});

test('staff can prepare a private signing link without confirming or duplicating a waiver', function () {
    config(['cardsmithos.inquiries.enabled' => true]);
    $user = User::factory()->create();
    $team = $user->currentTeam;
    $inquiry = Inquiry::factory()->for($team)->create();
    $this->actingAs($user)->post(route('inquiries.waiver.store', [$team, $inquiry]))->assertRedirect();
    $waiver = $inquiry->fresh()->waiver;
    $this->post(route('inquiries.waiver.store', [$team, $inquiry]))->assertRedirect();
    $this->post(route('inquiries.estimates.store', [$team, $inquiry]))->assertSessionHasNoErrors();
    $this->get(route('inquiries.show', [$team, $inquiry]))->assertInertia(fn (Assert $page) => $page
        ->where('inquiry.waiverSigningUrl', $waiver->signingUrl())->where('inquiry.confirmed', false));
    $this->get(route('waivers.show', [$team, $waiver]))->assertInertia(fn (Assert $page) => $page->where('inquiries.0.id', $inquiry->id));
    $customer = Customer::factory()->for($team)->create();
    $this->patch(route('waivers.update', [$team, $waiver]), ['customer_id' => $customer->id])->assertSessionHasErrors('customer_id');
    expect($inquiry->estimates()->sole()->service_waiver_id)->toBeNull();
    $this->assertDatabaseCount('service_waivers', 1);
});

test('public quotes cannot issue a waiver for unrelated inquiries or reveal another customer signing link', function (string $case) {
    config(['cardsmithos.inquiries.enabled' => true]);
    $user = User::factory()->create();
    $team = $user->currentTeam;
    $inquiry = Inquiry::factory()->for($team)->create();
    $waiver = ServiceWaiver::factory()->for($team)->create();
    $estimate = Estimate::factory()->responded()->create([
        'team_id' => $team->id, 'service_waiver_id' => null, 'inquiry_id' => $inquiry->id, 'customer_email' => $inquiry->email,
    ]);
    EstimateItem::factory()->for($estimate)->create(['decision' => $case === 'declined' ? EstimateDecision::Declined : EstimateDecision::Approved]);
    if ($case === 'email') {
        $estimate->update(['customer_email' => 'elsewhere@example.org']);
    } elseif ($case === 'foreign waiver') {
        $waiver = ServiceWaiver::factory()->create();
    } elseif ($case === 'assigned waiver') {
        $waiver->update(['customer_id' => Customer::factory()->for($team)->create()->id]);
    } elseif ($case === 'existing signature') {
        $waiver->update(['signed_at' => now(), 'signer_email' => $inquiry->email]);
    }
    if ($case !== 'existing signature') {
        $inquiry->waiver()->associate($waiver);
        $inquiry->save();
    }

    $count = ServiceWaiver::query()->count();
    $this->get(route('estimate.show', $estimate))->assertInertia(fn (Assert $page) => $page
        ->where('waiverSigningUrl', null)->where('requestWaiverUrl', null));
    $this->post(route('estimate.waiver', $estimate))->assertRedirect(route('estimate.show', $estimate));
    $this->assertDatabaseCount('service_waivers', $count);
})->with(['declined', 'email', 'foreign waiver', 'assigned waiver', 'existing signature']);

test('estimates require a signed customer and approval for conversion', function (string $case) {
    $user = User::factory()->create();
    $team = $user->currentTeam;
    $customer = Customer::factory()->for($team)->create();
    $waiver = ServiceWaiver::factory()->forCustomer($customer)->signed()->create();
    $estimate = Estimate::factory()->for($waiver, 'waiver')->responded()->create(['currency' => $team->settings()->currency]);
    EstimateItem::factory()->for($estimate)->create(['decision' => $case === 'declined' ? EstimateDecision::Declined : EstimateDecision::Approved]);
    if ($case === 'awaiting') {
        $estimate->update(['status' => EstimateStatus::Sent]);
    } elseif ($case === 'unsigned') {
        $waiver->update(['signed_at' => null]);
    }

    $this->actingAs($user)->post(route('estimates.submission.store', [$team, $estimate]))->assertSessionHasErrors('estimate');
    $this->assertDatabaseEmpty('submissions');
})->with(['declined', 'awaiting', 'unsigned']);

test('other shops cannot prepare a waiver or convert an estimate', function () {
    config(['cardsmithos.inquiries.enabled' => true]);
    $user = User::factory()->create();
    $foreign = Inquiry::factory()->create();
    $estimate = Estimate::factory()->responded()->create();
    $this->actingAs($user)->post(route('inquiries.waiver.store', [$user->currentTeam, $foreign]))->assertNotFound();
    $this->post(route('estimates.submission.store', [$user->currentTeam, $estimate]))->assertNotFound();
    expect(Submission::query()->exists())->toBeFalse();
});

test('a waiver returns to the requested submission only when the shop and customer match', function () {
    $user = User::factory()->create();
    $team = $user->currentTeam;
    $customer = Customer::factory()->for($team)->create();
    $waiver = ServiceWaiver::factory()->forCustomer($customer)->create();
    $submission = Submission::factory()->for($team)->for($customer)->create();
    $this->actingAs($user)->get(route('waivers.show', [$team, $waiver, 'submission' => $submission->id]))
        ->assertInertia(fn (Assert $page) => $page->where('returnSubmissionId', $submission->id));
    $other = Submission::factory()->for($team)->for(Customer::factory()->for($team))->create();
    $this->get(route('waivers.show', [$team, $waiver, 'submission' => $other->id]))
        ->assertInertia(fn (Assert $page) => $page->where('returnSubmissionId', null));
});

test('staff can renew the inquiry waiver so the customer resumes signing from the same approved quote', function () {
    config(['cardsmithos.inquiries.enabled' => true]);
    $user = User::factory()->create();
    $team = $user->currentTeam;
    $inquiry = Inquiry::factory()->for($team)->create();
    $waiver = ServiceWaiver::factory()->for($team)->expired()->create();
    $inquiry->waiver()->associate($waiver);
    $inquiry->save();
    $estimate = Estimate::factory()->responded()->create([
        'team_id' => $team->id, 'service_waiver_id' => null, 'inquiry_id' => $inquiry->id, 'customer_email' => $inquiry->email,
    ]);
    EstimateItem::factory()->for($estimate)->create(['decision' => EstimateDecision::Approved]);

    $this->get(route('estimate.show', $estimate))->assertInertia(fn (Assert $page) => $page
        ->where('waiverSigningUrl', null)->where('waiverLinkExpired', true)->where('requestWaiverUrl', null));
    $this->actingAs($user)->get(route('inquiries.show', [$team, $inquiry]))->assertInertia(fn (Assert $page) => $page
        ->where('inquiry.waiverLinkExpired', true));
    $this->from(route('inquiries.show', [$team, $inquiry]))->post(route('waivers.renew', [$team, $waiver]))
        ->assertRedirect(route('inquiries.show', [$team, $inquiry]));
    $this->get(route('estimate.show', $estimate))->assertInertia(fn (Assert $page) => $page
        ->where('waiverSigningUrl', $waiver->fresh()->signingUrl())->where('waiverLinkExpired', false));
    $this->assertDatabaseCount('service_waivers', 1);
});
