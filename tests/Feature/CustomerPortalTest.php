<?php

use App\Enums\CustomerCardStatus;
use App\Models\BusinessSettings;
use App\Models\Card;
use App\Models\Customer;
use App\Models\Shipment;
use App\Models\Submission;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;

test('a guest can open the customer portal with a valid token', function () {
    $user = User::factory()->create();
    $team = $user->currentTeam;
    BusinessSettings::factory()->for($team)->create(['company_name' => 'Press & Restore']);
    $submission = Submission::factory()->for($team)->withSignedWaiver()->create([
        'notes' => 'Do not show this to the customer.',
    ]);
    $card = Card::factory()->for($submission)->create([
        'name' => 'Charizard',
        'work_done' => 'Internal shop note',
        'estimated_fee' => '40.00',
        'declared_value' => '2500.00',
        'fee_is_manual' => true,
    ]);
    $card->customerUpdate->update([
        'status' => CustomerCardStatus::InProgress,
        'steps_taken' => "Surface clean started.\nPressing the crease.",
        'discussion' => 'Want us to continue the corner work?',
    ]);

    $this->get(route('portal.show', $submission))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('portal/show')
            ->where('shop.name', 'Press & Restore')
            ->where('customer.name', $submission->customer->name)
            ->where('submission.status', $submission->status->value)
            ->missing('submission.notes')
            ->has('cards', 1)
            ->where('cards.0.name', 'Charizard')
            ->where('cards.0.customerUpdate.status', 'in_progress')
            ->where('cards.0.customerUpdate.steps', ['Surface clean started.', 'Pressing the crease.'])
            ->where('cards.0.customerUpdate.discussion', 'Want us to continue the corner work?')
            ->missing('cards.0.work_done')
            ->missing('cards.0.estimated_fee')
            ->missing('cards.0.declared_value')
            ->missing('cards.0.photos'));
});

test('the portal shows only dispatched returns for this submission and keeps shipping costs and addresses private', function () {
    $submission = Submission::factory()->create();
    $other = Submission::factory()->for($submission->team)->for($submission->customer)->create();
    $return = Shipment::factory()->for($submission)->outbound()->withAddress()->create([
        'shipped_at' => today(),
        'carrier' => 'canada_post',
        'tracking_number' => 'TRACK-42',
        'reference' => 'Private shop reference',
    ]);
    Shipment::factory()->for($submission)->inbound()->create();
    Shipment::factory()->for($submission)->outbound()->create(['shipped_at' => null]);
    Shipment::factory()->for($submission)->outbound()->create(['shipped_at' => today()->addDay()]);
    Shipment::factory()->for($other)->outbound()->create();

    $this->get(route('portal.show', $submission))
        ->assertInertia(fn (Assert $page) => $page
            ->where('submission.id', $submission->id)
            ->where('returns', [[
                'id' => $return->id,
                'shippedOn' => today()->toDateString(),
                'carrier' => 'Canada Post',
                'trackingNumber' => 'TRACK-42',
            ]]));
});

test('an invalid portal token is not found', function () {
    $this->get('/portal/not-a-real-token')->assertNotFound();
});

test('the portal does not include shop-only photos', function () {
    config()->set('media-library.disk_name', 'public');
    Storage::fake('public');

    $submission = Submission::factory()->withSignedWaiver()->create();
    $card = Card::factory()->for($submission)->create();
    $card->addMedia(UploadedFile::fake()->image('shop-only.jpg'))->toMediaCollection(Card::PHOTOS_COLLECTION);
    $card->addMedia(UploadedFile::fake()->image('for-customer.jpg'))
        ->withCustomProperties(['kind' => 'in_progress'])
        ->toMediaCollection(Card::CUSTOMER_PHOTOS_COLLECTION);

    $this->get(route('portal.show', $submission))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->has('cards.0.customerUpdate.photos', 1)
            ->where('cards.0.customerUpdate.photos.0.kind', 'in_progress')
            ->where('cards.0.customerUpdate.photos.0.name', 'for-customer'));
});

test('creating a submission issues a portal token', function () {
    $user = User::factory()->create();
    $customer = Customer::factory()->for($user->currentTeam)->create();

    $this->actingAs($user)
        ->post(route('submissions.store', $user->currentTeam), [
            'customer_id' => $customer->id,
        ])
        ->assertRedirect();

    $submission = Submission::query()->firstOrFail();

    expect($submission->portal_token)->toBeString()->toHaveLength(40)
        ->and($submission->portalUrl())->toContain('/portal/'.$submission->portal_token);
});

test('the submission page includes the portal url', function () {
    $user = User::factory()->create();
    $submission = Submission::factory()->for($user->currentTeam)->withWaiver()->create();

    $this->actingAs($user)
        ->get(route('submissions.show', [$user->currentTeam, $submission]))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('submission.portalUrl', $submission->portalUrl()));
});
