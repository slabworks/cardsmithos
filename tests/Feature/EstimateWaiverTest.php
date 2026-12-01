<?php

use App\Enums\EstimateStatus;
use App\Models\CatalogCard;
use App\Models\Customer;
use App\Models\Estimate;
use App\Models\EstimateItem;
use App\Models\ServiceWaiver;
use App\Models\Team;
use App\Models\User;
use App\Notifications\Estimates\EstimatePublished;
use App\Notifications\Waivers\ShippingInstructions;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;

test('a shop can quote an email request, get approval, and collect a signature before taking in the cards', function () {
    Notification::fake();
    $owner = User::factory()->create();
    $team = $owner->currentTeam;

    $created = $this->actingAs($owner)->post(route('estimates.store', $team), [
        'customer_name' => '@alex', 'customer_email' => 'alex@example.com',
    ])->assertSessionHasNoErrors();
    $estimate = $team->estimates()->sole();
    $created->assertRedirect(route('estimates.show', [$team, $estimate]));
    expect($estimate)->customer_name->toBe('@alex')->customer_email->toBe('alex@example.com')
        ->status->toBe(EstimateStatus::Draft)->service_waiver_id->toBeNull()->inquiry_id->toBeNull();
    $this->assertDatabaseEmpty('customers');
    $this->assertDatabaseEmpty('service_waivers');
    Notification::assertNothingSent();

    $this->patch(route('estimates.update', [$team, $estimate]), ['items' => [
        ['name' => 'Eevee', 'tcg' => 'pokemon', 'fee' => '28.50'],
        ['name' => 'Snorlax', 'tcg' => 'pokemon', 'fee' => '40.00'],
    ]])->assertSessionHasNoErrors();
    [$approved, $declined] = $estimate->items()->get();
    $this->post(route('estimates.send', [$team, $estimate]))->assertSessionHasNoErrors();
    Notification::assertSentOnDemand(EstimatePublished::class, fn (EstimatePublished $notice, array $channels, object $recipient): bool => $recipient->routes['mail'] === 'alex@example.com' && $notice->estimate->is($estimate));
    auth()->logout();
    $this->get($estimate->customerUrl())->assertInertia(fn (Assert $page) => $page
        ->where('canRespond', true)->where('waiverSigningUrl', null));
    $this->post(route('estimate.respond', $estimate), [
        'signer_name' => 'Alex Morgan', 'accepted' => true,
        'decisions' => [['id' => $approved->id, 'decision' => 'approved'], ['id' => $declined->id, 'decision' => 'declined']],
    ])->assertSessionHasNoErrors()->assertRedirect($estimate->customerUrl());
    $this->assertDatabaseEmpty('service_waivers');

    Notification::fake();
    $this->actingAs($owner)->post(route('estimates.waiver.store', [$team, $estimate]))->assertSessionHasNoErrors();
    $waiver = $estimate->fresh()->waiver;
    $customer = $team->customers()->sole();
    expect($customer)->name->toBe('Alex Morgan')->email->toBe('alex@example.com');
    expect($waiver)->not->toBeNull()->customer_id->toBe($customer->id)->signed_at->toBeNull();
    $this->post(route('estimates.waiver.store', [$team, $estimate]))->assertSessionHasNoErrors();
    $this->assertDatabaseCount('customers', 1);
    $this->assertDatabaseCount('service_waivers', 1);
    Notification::assertNothingSent();
    $this->get(route('estimates.show', [$team, $estimate]))->assertInertia(fn (Assert $page) => $page
        ->where('waiver.signingUrl', $waiver->signingUrl())
        ->where('shippingInstructions.automatic', true)
        ->where('shippingInstructions.hasMailingAddress', false)
        ->where('waiver.shippingInstructionsSentAt', null));
    $this->post(route('estimates.submission.store', [$team, $estimate]))->assertSessionHasErrors();
    $this->assertDatabaseEmpty('submissions');
    $team->settings()->update(['mailing_address' => '123 Repair Lane']);
    auth()->logout();

    $this->get($estimate->customerUrl())->assertInertia(fn (Assert $page) => $page->where('waiverSigningUrl', null));
    $this->get($waiver->signingUrl())->assertInertia(fn (Assert $page) => $page
        ->where('estimateContact.name', 'Alex Morgan')->where('estimateContact.email', 'alex@example.com')
        ->has('suggestedCards', 1)->where('suggestedCards.0.name', 'Eevee'));
    $signature = ['signer_name' => 'Alex Morgan', 'signer_email' => 'alex@example.com', 'agreed' => true];
    $this->post($waiver->signedUrlFor('waiver.sign'), [...$signature, 'signer_email' => 'elsewhere@example.com'])
        ->assertSessionHasErrors('signer_email');
    expect($waiver->fresh()->signed_at)->toBeNull();
    $this->post($waiver->signedUrlFor('waiver.sign'), $signature)->assertSessionHasNoErrors();
    $this->post($waiver->signedUrlFor('waiver.sign'), $signature)->assertGone();
    Notification::assertSentOnDemandTimes(ShippingInstructions::class, 1);
    Notification::assertSentOnDemand(ShippingInstructions::class, function (ShippingInstructions $notice, array $channels, object $signer) use ($waiver): bool {
        return $signer->routes['mail'] === 'alex@example.com' && $notice->waiver->is($waiver);
    });
    $waiver->refresh();
    expect($waiver->package_code)->toHaveLength(8);
    expect($waiver->shipping_instructions_sent_at)->not->toBeNull();

    $this->actingAs($owner)->post(route('estimates.submission.store', [$team, $estimate]))->assertSessionHasNoErrors();
    $submission = $estimate->submission()->sole();
    expect($submission->customer_id)->toBe($customer->id);
    expect($submission->cards()->sole())->estimate_item_id->toBe($approved->id)->estimated_fee->toBe('28.50');
    $this->get(route('estimates.show', [$team, $estimate]))->assertInertia(fn (Assert $page) => $page
        ->where('shippingInstructions.hasMailingAddress', true)
        ->where('waiver.shippingInstructionsSentAt', $waiver->shipping_instructions_sent_at->toISOString()));
    $this->post(route('estimates.submission.store', [$team, $estimate]))->assertRedirect(route('submissions.show', [$team, $submission]));
    $this->assertDatabaseCount('submissions', 1);
});

test('the public waiver previews the catalog artwork selected for each approved estimate card', function () {
    config(['services.scrydex.images' => true]);
    Storage::fake('s3');
    $path = 'catalog/pokemon/base1-4';
    Storage::disk('s3')->put($path, 'jpeg-bytes');
    $printing = CatalogCard::factory()->create(['image_path' => $path]);
    $withoutArtwork = CatalogCard::factory()->create(['image_path' => null]);
    $waiver = ServiceWaiver::factory()->forCustomer(Customer::factory()->create())->create();
    $estimate = Estimate::factory()->for($waiver, 'waiver')->responded()->create();
    $approvedItem = EstimateItem::factory()->for($estimate)->state(['decision' => 'approved', 'name' => 'Charizard']);
    $approvedItem->create(['position' => 1, 'catalog_card_id' => $printing->id]);
    $approvedItem->create(['position' => 2, 'catalog_card_id' => null]);
    $approvedItem->create(['position' => 3, 'catalog_card_id' => $withoutArtwork->id]);

    $this->get($waiver->signingUrl())->assertOk()->assertInertia(fn (Assert $page) => $page
        ->component('waiver/show')
        ->has('suggestedCards', 3)
        ->where('suggestedCards.0.imageUrl', fn (string $url): bool => str_contains($url, $path))
        ->where('suggestedCards.1.imageUrl', null)
        ->where('suggestedCards.2.imageUrl', null));
});

test('the shop cannot issue a waiver for a standalone quote until a repair is approved', function (string $case) {
    $owner = User::factory()->create();
    $team = $owner->currentTeam;
    $factory = Estimate::factory()->for($team);
    $estimate = ($case === 'awaiting response' ? $factory->sent() : $factory->responded())->create(['service_waiver_id' => null]);
    EstimateItem::factory()->for($estimate)->create(['decision' => $case === 'awaiting response' ? null : 'declined']);

    $this->actingAs($owner)->post(route('estimates.waiver.store', [$team, $estimate]))->assertSessionHasErrors();

    $this->assertDatabaseEmpty('customers');
    $this->assertDatabaseEmpty('service_waivers');
    expect($estimate->fresh()->service_waiver_id)->toBeNull();
})->with(['awaiting response', 'all declined']);

test('an approved quote reuses a single matching customer only within its own shop', function () {
    config(['cardsmithos.inquiries.enabled' => true]);
    $owner = User::factory()->create();
    $team = $owner->currentTeam;
    $customer = Customer::factory()->for($team)->create(['name' => 'Alex at Acme', 'email' => 'ALEX@example.com']);
    Customer::factory()->create(['email' => 'alex@example.com']);
    $estimate = Estimate::factory()->for($team)->responded()->create(['service_waiver_id' => null, 'customer_email' => 'alex@example.com']);
    EstimateItem::factory()->for($estimate)->create(['decision' => 'approved']);

    $this->actingAs($owner)->post(route('estimates.waiver.store', [$team, $estimate]))->assertSessionHasNoErrors();

    expect($estimate->fresh()->waiver)->customer_id->toBe($customer->id)->team_id->toBe($team->id);
    expect($customer->fresh()->name)->toBe('Alex at Acme');
    $this->assertDatabaseCount('customers', 2);
});

test('an approved direct quote can reuse an existing signature without issuing a second waiver', function (bool $inquiriesEnabled) {
    config(['cardsmithos.inquiries.enabled' => $inquiriesEnabled]);
    $owner = User::factory()->create();
    $team = $owner->currentTeam;
    $customer = Customer::factory()->for($team)->create(['email' => 'alex@example.com']);
    $signed = ServiceWaiver::factory()->forCustomer($customer)->signed()->create(['signer_email' => 'Alex@example.com']);
    $estimate = Estimate::factory()->for($team)->responded()->create(['service_waiver_id' => null, 'customer_email' => 'alex@example.com']);
    EstimateItem::factory()->for($estimate)->create(['decision' => 'approved']);

    $this->actingAs($owner)->get(route('estimates.show', [$team, $estimate]))
        ->assertInertia(fn (Assert $page) => $page->has('matchingWaivers', 1)->where('matchingWaivers.0.id', $signed->id));
    $this->post(route('estimates.waiver.store', [$team, $estimate]))->assertSessionHasErrors('estimate');
    $this->post(route('estimates.submission.store', [$team, $estimate]), ['service_waiver_id' => $signed->id])
        ->assertSessionHasNoErrors();

    expect($estimate->fresh()->service_waiver_id)->toBe($signed->id);
    expect($estimate->submission()->sole()->customer_id)->toBe($customer->id);
    $this->assertDatabaseCount('service_waivers', 1);
})->with(['inquiries on' => true, 'inquiries off' => false]);

test('intake rejects an ineligible waiver without linking it or receiving cards', function (string $reason) {
    $owner = User::factory()->create();
    $team = $owner->currentTeam;
    $email = 'alex@example.com';
    $estimate = Estimate::factory()->for($team)->responded()->create(['service_waiver_id' => null, 'customer_email' => $email]);
    EstimateItem::factory()->for($estimate)->create(['decision' => 'approved']);

    $waiverTeam = $reason === 'different shop' ? Team::factory()->create() : $team;
    $waiver = ServiceWaiver::factory()->for($waiverTeam)->create([
        'customer_id' => $reason === 'unassigned' ? null : Customer::factory()->for($waiverTeam)->create(['email' => $email])->id,
        'signed_at' => $reason === 'unsigned' ? null : now()->subDay(),
        'signer_email' => $reason === 'different signer' ? 'another@example.com' : $email,
    ]);

    $this->actingAs($owner)->get(route('estimates.show', [$team, $estimate]))
        ->assertInertia(fn (Assert $page) => $page->has('matchingWaivers', 0));
    $this->post(route('estimates.submission.store', [$team, $estimate]), ['service_waiver_id' => $waiver->id])
        ->assertSessionHasErrors(['service_waiver_id' => 'Choose a signed waiver for the email address on this estimate.']);

    expect($estimate->fresh()->service_waiver_id)->toBeNull();
    $this->assertDatabaseEmpty('submissions');
    $this->assertDatabaseEmpty('cards');
})->with(['different shop', 'different signer', 'unsigned', 'unassigned']);

test('staff explicitly select the matching recipient when multiple shop customers share the quote email', function () {
    $owner = User::factory()->create();
    $team = $owner->currentTeam;
    $factory = Customer::factory()->for($team);
    $factory->create(['email' => 'alex@example.com']);
    $recipient = $factory->create(['email' => 'ALEX@example.com']);
    $other = $factory->create(['email' => 'elsewhere@example.com']);
    $foreign = Customer::factory()->create(['email' => 'alex@example.com']);
    $estimate = Estimate::factory()->for($team)->responded()->create(['service_waiver_id' => null, 'customer_email' => 'alex@example.com']);
    EstimateItem::factory()->for($estimate)->create(['decision' => 'approved']);
    $url = route('estimates.waiver.store', [$team, $estimate]);

    $this->actingAs($owner)->post($url)->assertSessionHasErrors('customer_id');
    $this->post($url, ['customer_id' => $foreign->id])->assertSessionHasErrors('customer_id');
    $this->post($url, ['customer_id' => $other->id])->assertSessionHasErrors('customer_id');
    $this->assertDatabaseEmpty('service_waivers');
    $this->post($url, ['customer_id' => $recipient->id])->assertSessionHasNoErrors();

    expect($estimate->fresh()->waiver)->customer_id->toBe($recipient->id);
    $this->assertDatabaseCount('customers', 4);
});

test('another shop cannot issue a waiver using the quote ID', function () {
    $owner = User::factory()->create();
    $team = User::factory()->create()->currentTeam;
    $estimate = Estimate::factory()->for($team)->responded()->create(['service_waiver_id' => null]);
    EstimateItem::factory()->for($estimate)->create(['decision' => 'approved']);

    $this->actingAs($owner)->post(route('estimates.waiver.store', [$owner->currentTeam, $estimate]))->assertNotFound();

    $this->assertDatabaseEmpty('service_waivers');
    expect($estimate->fresh()->service_waiver_id)->toBeNull();
});

test('deleting an unsigned follow-up waiver keeps the approved estimate and its card decisions', function () {
    $owner = User::factory()->create();
    $team = $owner->currentTeam;
    $estimate = Estimate::factory()->for($team)->responded()->create(['service_waiver_id' => null]);
    $item = EstimateItem::factory()->for($estimate)->create(['decision' => 'approved']);
    $this->actingAs($owner)->post(route('estimates.waiver.store', [$team, $estimate]))->assertSessionHasNoErrors();
    $waiver = $estimate->fresh()->waiver;

    $this->delete(route('waivers.destroy', [$team, $waiver]))->assertSessionHasNoErrors();

    $this->assertModelMissing($waiver);
    expect($estimate->fresh())->status->toBe(EstimateStatus::Responded)->service_waiver_id->toBeNull();
    expect($item->fresh()->decision->value)->toBe('approved');
});
