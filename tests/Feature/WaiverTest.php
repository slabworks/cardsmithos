<?php

use App\Models\Customer;
use App\Models\ServiceWaiver;
use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;

function signedWaiverUrl(ServiceWaiver $waiver, string $route = 'waiver.show'): string
{
    return $waiver->signedUrlFor($route);
}

test('a customer can open an unassigned waiver from its signed link without logging in', function () {
    $waiver = ServiceWaiver::factory()->create();
    $waiver->team->businessSettings()->create(['company_name' => 'Slabworks']);

    $this->get(signedWaiverUrl($waiver))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('waiver/show')
            ->where('waiver.isSigned', false)
            ->where('shop.name', 'Slabworks')
            ->where('customer', null)
            ->where('signUrl', fn (string $url) => str_contains($url, '/sign?') && str_contains($url, 'signature=')));
});

test('an assigned waiver shows the customer name on the public page', function () {
    $customer = Customer::factory()->create(['name' => 'Ash Ketchum']);
    $waiver = ServiceWaiver::factory()->forCustomer($customer)->create();
    $waiver->team->businessSettings()->create(['company_name' => 'Slabworks']);

    $this->get(signedWaiverUrl($waiver))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('customer.name', 'Ash Ketchum'));
});

test('an unsigned waiver link is rejected', function () {
    $waiver = ServiceWaiver::factory()->create();

    $this->get(route('waiver.show', $waiver))->assertForbidden();
});

test('a customer can sign the waiver and the signature details are stored', function () {
    $customer = Customer::factory()->create();
    $waiver = ServiceWaiver::factory()->forCustomer($customer)->create();

    $this->withHeaders(['User-Agent' => 'PestBrowser/1.0'])
        ->post(signedWaiverUrl($waiver, 'waiver.sign'), [
            'signer_name' => 'Ash Ketchum',
            'signer_email' => 'ash@pallet.town',
            'agreed' => true,
        ])
        ->assertRedirect();

    $waiver->refresh();

    expect($waiver->isSigned())->toBeTrue()
        ->and($waiver->signer_name)->toBe('Ash Ketchum')
        ->and($waiver->signer_email)->toBe('ash@pallet.town')
        ->and($waiver->signer_ip)->not->toBeNull()
        ->and($waiver->signer_user_agent)->toBe('PestBrowser/1.0')
        ->and($waiver->agreement_text)->toBe(config('cardsmithos.waiver.agreement_text'))
        ->and($customer->fresh()->hasSignedWaiver())->toBeTrue();
});

test('signing requires name, email, and agreement', function () {
    $waiver = ServiceWaiver::factory()->create();

    $this->post(signedWaiverUrl($waiver, 'waiver.sign'), [
        'signer_name' => '',
        'signer_email' => 'nope',
        'agreed' => false,
    ])->assertSessionHasErrors(['signer_name', 'signer_email', 'agreed']);

    expect($waiver->fresh()->isSigned())->toBeFalse();
});

test('a waiver cannot be signed twice', function () {
    $waiver = ServiceWaiver::factory()->signed()->create();
    $originalSigner = $waiver->signer_name;

    $this->post(signedWaiverUrl($waiver, 'waiver.sign'), [
        'signer_name' => 'Someone Else',
        'signer_email' => 'else@example.com',
        'agreed' => true,
    ])->assertStatus(410);

    expect($waiver->fresh()->signer_name)->toBe($originalSigner);
});

test('an expired waiver link no longer works', function () {
    $waiver = ServiceWaiver::factory()->expired()->create();

    $this->get(signedWaiverUrl($waiver))->assertForbidden();
});

test('the signing url is hidden once signed', function () {
    $waiver = ServiceWaiver::factory()->signed()->create();

    expect($waiver->signingUrl())->toBeNull();
});

test('a teammate can issue an unassigned waiver', function () {
    $user = User::factory()->create();
    $team = $user->currentTeam;

    $this->actingAs($user)
        ->post(route('waivers.store', $team))
        ->assertRedirect();

    $waiver = ServiceWaiver::query()->firstOrFail();

    expect($waiver->team_id)->toBe($team->id)
        ->and($waiver->customer_id)->toBeNull()
        ->and($waiver->isSigned())->toBeFalse()
        ->and($waiver->signingUrl())->not->toBeNull();
});

test('a teammate can issue a waiver for a shop customer', function () {
    $user = User::factory()->create();
    $team = $user->currentTeam;
    $customer = Customer::factory()->for($team)->create();

    $this->actingAs($user)
        ->post(route('waivers.store', $team), ['customer_id' => $customer->id])
        ->assertRedirect();

    $waiver = ServiceWaiver::query()->firstOrFail();

    expect($waiver->customer_id)->toBe($customer->id)
        ->and($customer->fresh()->hasSignedWaiver())->toBeFalse();
});

test('a waiver cannot be issued for another shop customer', function () {
    $user = User::factory()->create();
    $foreign = Customer::factory()->create();

    $this->actingAs($user)
        ->post(route('waivers.store', $user->currentTeam), ['customer_id' => $foreign->id])
        ->assertSessionHasErrors('customer_id');

    expect(ServiceWaiver::query()->count())->toBe(0);
});

test('a teammate sees only their shop waivers and can filter unsigned ones', function () {
    $user = User::factory()->create();
    $team = $user->currentTeam;
    ServiceWaiver::factory()->create(['team_id' => $team->id]);
    ServiceWaiver::factory()->signed()->create(['team_id' => $team->id]);
    ServiceWaiver::factory()->create();

    $this->actingAs($user)
        ->get(route('waivers.index', $team))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('waivers/index')
            ->has('waivers.data', 2));

    $this->actingAs($user)
        ->get(route('waivers.index', [$team, 'status' => 'unsigned']))
        ->assertInertia(fn (Assert $page) => $page
            ->has('waivers.data', 1)
            ->where('waivers.data.0.status', 'unsigned')
            ->where('filters.status', 'unsigned'));
});

test('a teammate can assign an unassigned waiver to a customer', function () {
    $user = User::factory()->create();
    $team = $user->currentTeam;
    $customer = Customer::factory()->for($team)->create();
    $waiver = ServiceWaiver::factory()->signed()->create(['team_id' => $team->id]);

    $this->actingAs($user)
        ->from(route('waivers.show', [$team, $waiver]))
        ->patch(route('waivers.update', [$team, $waiver]), ['customer_id' => $customer->id])
        ->assertRedirect(route('waivers.show', [$team, $waiver]));

    expect($waiver->fresh()->customer_id)->toBe($customer->id)
        ->and($customer->fresh()->hasSignedWaiver())->toBeTrue();
});

test('an assigned waiver cannot be reassigned', function () {
    $user = User::factory()->create();
    $team = $user->currentTeam;
    $customer = Customer::factory()->for($team)->create();
    $other = Customer::factory()->for($team)->create();
    $waiver = ServiceWaiver::factory()->forCustomer($customer)->create();

    $this->actingAs($user)
        ->patch(route('waivers.update', [$team, $waiver]), ['customer_id' => $other->id])
        ->assertSessionHasErrors('customer_id');

    expect($waiver->fresh()->customer_id)->toBe($customer->id);
});

test('a teammate can renew an unsigned waiver link', function () {
    $user = User::factory()->create();
    $team = $user->currentTeam;
    $waiver = ServiceWaiver::factory()->expired()->create(['team_id' => $team->id]);

    $this->actingAs($user)
        ->from(route('waivers.show', [$team, $waiver]))
        ->post(route('waivers.renew', [$team, $waiver]))
        ->assertRedirect(route('waivers.show', [$team, $waiver]));

    $waiver->refresh();

    expect($waiver->isExpired())->toBeFalse()
        ->and($waiver->signingUrl())->not->toBeNull();
});

test('a signed waiver cannot be renewed', function () {
    $user = User::factory()->create();
    $team = $user->currentTeam;
    $waiver = ServiceWaiver::factory()->signed()->create(['team_id' => $team->id]);
    $originalExpiry = $waiver->expires_at;

    $this->actingAs($user)
        ->post(route('waivers.renew', [$team, $waiver]))
        ->assertRedirect();

    expect($waiver->fresh()->expires_at->equalTo($originalExpiry))->toBeTrue();
});

test('a teammate can delete an unsigned waiver', function () {
    $user = User::factory()->create();
    $team = $user->currentTeam;
    $waiver = ServiceWaiver::factory()->create(['team_id' => $team->id]);

    $this->actingAs($user)
        ->delete(route('waivers.destroy', [$team, $waiver]))
        ->assertRedirect(route('waivers.index', $team));

    $this->assertModelMissing($waiver);
});

test('a signed waiver cannot be deleted', function () {
    $user = User::factory()->create();
    $team = $user->currentTeam;
    $waiver = ServiceWaiver::factory()->signed()->create(['team_id' => $team->id]);

    $this->actingAs($user)
        ->delete(route('waivers.destroy', [$team, $waiver]))
        ->assertForbidden();

    $this->assertModelExists($waiver);
});

test('a waiver from another shop is not found through this shop', function () {
    $user = User::factory()->create();
    $foreign = ServiceWaiver::factory()->create();

    $this->actingAs($user)
        ->get(route('waivers.show', [$user->currentTeam, $foreign]))
        ->assertNotFound();

    $this->actingAs($user)
        ->patch(route('waivers.update', [$user->currentTeam, $foreign]), ['customer_id' => 1])
        ->assertNotFound();

    $this->assertModelExists($foreign);
});

test('guests are redirected to login', function () {
    $user = User::factory()->create();

    $this->get(route('waivers.index', $user->currentTeam))->assertRedirect(route('login'));
});
