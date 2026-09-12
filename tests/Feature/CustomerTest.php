<?php

use App\Models\Customer;
use App\Models\Team;
use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;

test('guests are redirected to login', function () {
    $team = Team::factory()->create();

    $this->get(route('customers.index', $team))->assertRedirect(route('login'));
});

test('a teammate sees only their shop customers', function () {
    $user = User::factory()->create();
    $team = $user->currentTeam;
    Customer::factory()->for($team)->create(['name' => 'Ash Ketchum']);
    Customer::factory()->create(['name' => 'Other Shop Customer']);

    $this->actingAs($user)
        ->get(route('customers.index', $team))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('customers/index')
            ->has('customers.data', 1)
            ->where('customers.data.0.name', 'Ash Ketchum'));
});

test('customers can be searched by name, email, or handle', function () {
    $user = User::factory()->create();
    $team = $user->currentTeam;
    Customer::factory()->for($team)->create(['name' => 'Misty', 'email' => 'misty@cerulean.gym', 'handle' => '@waterqueen']);
    Customer::factory()->for($team)->create(['name' => 'Brock', 'email' => 'brock@pewter.gym', 'handle' => '@rocksolid']);

    $this->actingAs($user)
        ->get(route('customers.index', [$team, 'search' => 'waterqueen']))
        ->assertInertia(fn (Assert $page) => $page
            ->has('customers.data', 1)
            ->where('customers.data.0.name', 'Misty')
            ->where('filters.search', 'waterqueen'));
});

test('a teammate can create a customer', function () {
    $user = User::factory()->create();
    $team = $user->currentTeam;

    $this->actingAs($user)
        ->post(route('customers.store', $team), [
            'name' => 'Gary Oak',
            'email' => 'gary@oak.lab',
            'phone' => '555-0100',
            'platform' => 'instagram',
            'handle' => '@garyoak',
            'referral_source' => 'tiktok',
            'address_line' => '1 Route 1',
            'address_city' => 'Pallet Town',
            'address_region' => 'Kanto',
            'address_postal_code' => '00001',
            'address_country' => 'jp',
        ])
        ->assertSessionHasNoErrors()
        ->assertRedirect();

    $customer = Customer::query()->where('name', 'Gary Oak')->first();

    expect($customer)->not->toBeNull()
        ->and($customer->team_id)->toBe($team->id)
        ->and($customer->user_id)->toBe($user->id)
        ->and($customer->platform->value)->toBe('instagram')
        ->and($customer->referral_source->value)->toBe('tiktok')
        ->and($customer->address_country)->toBe('JP');
});

test('a customer requires a name and valid enums', function () {
    $user = User::factory()->create();

    $this->actingAs($user)
        ->post(route('customers.store', $user->currentTeam), [
            'name' => '',
            'email' => 'not-an-email',
            'platform' => 'myspace',
            'referral_source' => 'billboard',
        ])
        ->assertSessionHasErrors(['name', 'email', 'platform', 'referral_source']);
});

test('a teammate can view a customer with their submissions', function () {
    $user = User::factory()->create();
    $customer = Customer::factory()->for($user->currentTeam)->create();
    $customer->submissions()->create(['team_id' => $customer->team_id]);

    $this->actingAs($user)
        ->get(route('customers.show', [$user->currentTeam, $customer]))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('customers/show')
            ->where('customer.id', $customer->id)
            ->has('waivers', 0)
            ->has('submissions', 1));
});

test('a teammate can update a customer', function () {
    $user = User::factory()->create();
    $customer = Customer::factory()->for($user->currentTeam)->create();

    $this->actingAs($user)
        ->patch(route('customers.update', [$user->currentTeam, $customer]), [
            'name' => 'Renamed Customer',
            'email' => $customer->email,
        ])
        ->assertRedirect(route('customers.show', [$user->currentTeam, $customer]));

    expect($customer->fresh()->name)->toBe('Renamed Customer');
});

test('a teammate can delete a customer', function () {
    $user = User::factory()->create();
    $customer = Customer::factory()->for($user->currentTeam)->create();

    $this->actingAs($user)
        ->delete(route('customers.destroy', [$user->currentTeam, $customer]))
        ->assertRedirect(route('customers.index', $user->currentTeam));

    $this->assertModelMissing($customer);
});

test('a customer from another shop is not found through this shop', function () {
    $user = User::factory()->create();
    $foreign = Customer::factory()->create();

    $this->actingAs($user)
        ->get(route('customers.show', [$user->currentTeam, $foreign]))
        ->assertNotFound();

    $this->actingAs($user)
        ->patch(route('customers.update', [$user->currentTeam, $foreign]), ['name' => 'Hijack'])
        ->assertNotFound();

    $this->actingAs($user)
        ->delete(route('customers.destroy', [$user->currentTeam, $foreign]))
        ->assertNotFound();

    expect($foreign->fresh()->name)->not->toBe('Hijack');
});

test('a user outside the shop cannot list its customers', function () {
    $owner = User::factory()->create();
    $stranger = User::factory()->create();

    $this->actingAs($stranger)
        ->get(route('customers.index', $owner->currentTeam))
        ->assertForbidden();
});

test('a shop with a lapsed trial cannot create customers', function () {
    $owner = User::factory()->create();
    $team = Team::factory()->trialExpired()->create();
    $team->members()->attach($owner, ['role' => 'owner']);
    $owner->switchTeam($team);

    $this->actingAs($owner)
        ->post(route('customers.store', $team), ['name' => 'Blocked'])
        ->assertRedirect(route('billing.show', $team));

    $this->assertDatabaseMissing('customers', ['name' => 'Blocked']);
});
