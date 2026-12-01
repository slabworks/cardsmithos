<?php

use App\Enums\ShipmentCarrier;
use App\Models\Customer;
use App\Models\Shipment;
use App\Models\Submission;
use App\Models\User;

test('a shipment defaults its address from the customer', function () {
    $user = User::factory()->create();
    $team = $user->currentTeam;
    $customer = Customer::factory()->for($team)->withAddress()->create();
    $submission = Submission::factory()->for($team)->for($customer)->withWaiver()->create();

    $this->actingAs($user)
        ->post(route('submissions.shipments.store', [$team, $submission]), [
            'direction' => 'outbound',
            'amount' => '12.50',
            'shipped_at' => '2026-09-03',
            'carrier' => 'canada_post',
            'tracking_number' => 'CP123',
        ])
        ->assertSessionHasNoErrors()
        ->assertRedirect();

    $shipment = $submission->shipments()->firstOrFail();

    expect($shipment->direction->value)->toBe('outbound')
        ->and($shipment->carrier)->toBe(ShipmentCarrier::CanadaPost)
        ->and($shipment->amount)->toBe('12.50')
        ->and($shipment->address_line)->toBe($customer->address_line)
        ->and($shipment->address_city)->toBe($customer->address_city)
        ->and($shipment->address_country)->toBe('CA');
});

test('an explicit address is kept instead of the customer address', function () {
    $user = User::factory()->create();
    $team = $user->currentTeam;
    $customer = Customer::factory()->for($team)->withAddress()->create();
    $submission = Submission::factory()->for($team)->for($customer)->withWaiver()->create();

    $this->actingAs($user)
        ->post(route('submissions.shipments.store', [$team, $submission]), [
            'direction' => 'inbound',
            'carrier' => '',
            'address_line' => '99 Other St',
            'address_city' => 'Vancouver',
            'address_country' => 'ca',
        ])
        ->assertSessionHasNoErrors();

    $shipment = $submission->shipments()->firstOrFail();

    expect($shipment->direction->value)->toBe('inbound')
        ->and($shipment->carrier)->toBeNull()
        ->and($shipment->amount)->toBe('0.00')
        ->and($shipment->address_line)->toBe('99 Other St')
        ->and($shipment->address_city)->toBe('Vancouver')
        ->and($shipment->address_postal_code)->toBeNull();
});

test('shipments are validated', function () {
    $user = User::factory()->create();
    $submission = Submission::factory()->for($user->currentTeam)->withWaiver()->create();

    $this->actingAs($user)
        ->post(route('submissions.shipments.store', [$user->currentTeam, $submission]), [
            'direction' => 'sideways',
            'amount' => '-1',
            'carrier' => 'Canada Post',
            'address_country' => 'CAN',
        ])
        ->assertSessionHasErrors(['direction', 'amount', 'carrier', 'address_country']);
});

test('a teammate can update and delete a shipment', function () {
    $user = User::factory()->create();
    $submission = Submission::factory()->for($user->currentTeam)->withWaiver()->create();
    $shipment = Shipment::factory()->for($submission)->create();

    $this->actingAs($user)
        ->patch(route('submissions.shipments.update', [$user->currentTeam, $submission, $shipment]), [
            'direction' => 'inbound',
            'tracking_number' => 'NEW-TRACK',
        ])
        ->assertSessionHasNoErrors();

    expect($shipment->fresh()->tracking_number)->toBe('NEW-TRACK')
        ->and($shipment->fresh()->direction->value)->toBe('inbound');

    $this->actingAs($user)
        ->delete(route('submissions.shipments.destroy', [$user->currentTeam, $submission, $shipment]))
        ->assertRedirect();

    $this->assertModelMissing($shipment);
});

test('a shipment from another shop is not found', function () {
    $user = User::factory()->create();
    $foreignSubmission = Submission::factory()->withWaiver()->create();
    $shipment = Shipment::factory()->for($foreignSubmission)->create();

    $this->actingAs($user)
        ->delete(route('submissions.shipments.destroy', [$user->currentTeam, $foreignSubmission, $shipment]))
        ->assertNotFound();

    $this->assertModelExists($shipment);
});

test('correcting a tracking number keeps the recorded shipping charge and destination country', function () {
    $user = User::factory()->create();
    $team = $user->currentTeam;
    $submission = Submission::factory()->for($team)->create();
    $shipment = Shipment::factory()->for($submission)->outbound()->withAddress()->create(['amount' => '16.75']);

    $this->actingAs($user)
        ->patch(route('submissions.shipments.update', [$team, $submission, $shipment]), [
            'direction' => 'outbound',
            'tracking_number' => 'CORRECTED-42',
        ])
        ->assertRedirect()
        ->assertSessionHasNoErrors();

    $this->assertDatabaseHas('shipments', [
        'id' => $shipment->id,
        'tracking_number' => 'CORRECTED-42',
        'amount' => '16.75',
        'address_country' => 'CA',
    ]);
});

test('staff can explicitly clear a shipping charge and destination country', function () {
    $user = User::factory()->create();
    $team = $user->currentTeam;
    $submission = Submission::factory()->for($team)->create();
    $shipment = Shipment::factory()->for($submission)->outbound()->withAddress()->create(['amount' => '16.75']);

    $this->actingAs($user)
        ->patch(route('submissions.shipments.update', [$team, $submission, $shipment]), [
            'direction' => 'outbound',
            'amount' => '',
            'address_country' => '',
        ])
        ->assertRedirect()
        ->assertSessionHasNoErrors();

    $this->assertDatabaseHas('shipments', ['id' => $shipment->id, 'amount' => 0, 'address_country' => null]);
});
