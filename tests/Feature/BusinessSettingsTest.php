<?php

use App\Enums\TeamRole;
use App\Models\BusinessSettings;
use App\Models\Team;
use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;

test('guests are redirected to login', function () {
    $team = Team::factory()->create();

    $this->get(route('shop.edit', $team))->assertRedirect(route('login'));
});

test('a teammate can view shop settings and a row is created on first visit', function () {
    $user = User::factory()->create();
    $team = $user->currentTeam;

    $this->actingAs($user)
        ->get(route('shop.edit', $team))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('shop/edit')
            ->where('settings.currency', 'USD')
            ->where('settings.mailing_address', null)
            ->where('settings.sends_shipping_instructions_on_sign', true)
            ->has('currencies', 3));

    $this->assertDatabaseHas('business_settings', ['team_id' => $team->id]);
});

test('a teammate can update shop settings', function () {
    $user = User::factory()->create();
    $team = $user->currentTeam;

    $this->actingAs($user)
        ->patch(route('shop.update', $team), [
            'company_name' => 'Slabworks',
            'store_slug' => 'Slabworks',
            'bio' => 'Boutique card repair.',
            'hourly_rate' => '65.50',
            'default_fixed_rate' => '20',
            'currency' => 'CAD',
            'tax_rate' => '13',
            'contact_email' => 'hello@slabworks.ca',
            'instagram_handle' => '@slabworks',
            'country' => 'ca',
            'location_name' => 'Toronto',
            'is_listed_in_directory' => true,
            'sends_shipping_instructions_on_sign' => true,
        ])
        ->assertRedirect(route('shop.edit', $team))
        ->assertSessionHasNoErrors();

    $settings = $team->businessSettings()->first();

    expect($settings->company_name)->toBe('Slabworks')
        ->and($settings->store_slug)->toBe('slabworks')
        ->and($settings->currency->value)->toBe('CAD')
        ->and($settings->hourly_rate)->toBe('65.50')
        ->and($settings->instagram_handle)->toBe('slabworks')
        ->and($settings->country)->toBe('CA')
        ->and($settings->is_listed_in_directory)->toBeTrue()
        ->and($settings->sends_shipping_instructions_on_sign)->toBeTrue();
});

test('a teammate can turn off automatic shipping instructions', function () {
    $user = User::factory()->create();
    $team = $user->currentTeam;
    $team->settings()->update(['sends_shipping_instructions_on_sign' => true]);

    $this->actingAs($user)
        ->patch(route('shop.update', $team), [
            'currency' => 'USD',
        ])
        ->assertRedirect(route('shop.edit', $team))
        ->assertSessionHasNoErrors();

    expect($team->businessSettings()->first()->sends_shipping_instructions_on_sign)->toBeFalse();
});

test('shop settings reject an array submitted as a social handle', function () {
    $user = User::factory()->create();
    $team = $user->currentTeam;
    $settings = $team->settings();
    $settings->update(['instagram_handle' => 'slabworks']);

    $this->actingAs($user)
        ->patch(route('shop.update', $team), [
            'currency' => 'USD',
            'instagram_handle' => ['replacement'],
        ])
        ->assertSessionHasErrors('instagram_handle');

    expect($settings->refresh()->instagram_handle)->toBe('slabworks');
});

test('a teammate can turn automatic shipping instructions back on', function () {
    $user = User::factory()->create();
    $team = $user->currentTeam;
    $team->settings()->update(['sends_shipping_instructions_on_sign' => false]);

    $this->actingAs($user)
        ->patch(route('shop.update', $team), [
            'currency' => 'USD',
            'sends_shipping_instructions_on_sign' => '1',
        ])
        ->assertRedirect(route('shop.edit', $team))
        ->assertSessionHasNoErrors();

    expect($team->businessSettings()->first()->sends_shipping_instructions_on_sign)->toBeTrue();
});

test('the shop settings form cannot change the mailing address', function () {
    $user = User::factory()->create();
    $team = $user->currentTeam;
    $team->settings()->update(['mailing_address' => '123 Stay Put']);

    $this->actingAs($user)
        ->patch(route('shop.update', $team), [
            'currency' => 'USD',
            'mailing_address' => '456 Sneaky Lane',
        ])
        ->assertRedirect(route('shop.edit', $team));

    expect($team->businessSettings()->first()->mailing_address)->toBe('123 Stay Put');
});

test('editing the mailing address requires password confirmation', function () {
    $user = User::factory()->create();
    $team = $user->currentTeam;

    $this->actingAs($user)
        ->get(route('shop.mailing-address.edit', $team))
        ->assertRedirect(route('password.confirm'));

    $this->actingAs($user)
        ->patch(route('shop.mailing-address.update', $team), [
            'mailing_address' => '123 Repair Lane',
        ])
        ->assertRedirect(route('password.confirm'));

    expect($team->businessSettings()->first()?->mailing_address)->toBeNull();
});

test('a confirmed password lets a teammate save the mailing address', function () {
    $user = User::factory()->create();
    $team = $user->currentTeam;

    $this->actingAs($user)
        ->withSession(['auth.password_confirmed_at' => time()])
        ->get(route('shop.mailing-address.edit', $team))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('shop/mailing-address')
            ->where('mailingAddress', null));

    $this->actingAs($user)
        ->withSession(['auth.password_confirmed_at' => time()])
        ->patch(route('shop.mailing-address.update', $team), [
            'mailing_address' => "123 Repair Lane\nToronto, ON M5V 1A1\nCanada",
        ])
        ->assertRedirect(route('shop.edit', $team));

    expect($team->businessSettings()->first()->mailing_address)
        ->toBe("123 Repair Lane\nToronto, ON M5V 1A1\nCanada");
});

test('a member role can update shop settings', function () {
    $owner = User::factory()->create();
    $member = User::factory()->create();
    $team = $owner->currentTeam;
    $team->members()->attach($member, ['role' => TeamRole::Member->value]);
    $member->switchTeam($team);

    $this->actingAs($member)
        ->patch(route('shop.update', $team), ['company_name' => 'Renamed', 'currency' => 'USD'])
        ->assertRedirect(route('shop.edit', $team));

    expect($team->businessSettings()->first()->company_name)->toBe('Renamed');
});

test('users outside the team cannot update its settings', function () {
    $owner = User::factory()->create();
    $stranger = User::factory()->create();

    $this->actingAs($stranger)
        ->patch(route('shop.update', $owner->currentTeam), ['company_name' => 'Hijack', 'currency' => 'USD'])
        ->assertForbidden();
});

test('store slug must be unique across shops', function () {
    BusinessSettings::factory()->create(['store_slug' => 'taken']);
    $user = User::factory()->create();

    $this->actingAs($user)
        ->patch(route('shop.update', $user->currentTeam), ['store_slug' => 'taken', 'currency' => 'USD'])
        ->assertSessionHasErrors('store_slug');
});

test('listing in the directory requires a slug and a company name', function () {
    $user = User::factory()->create();

    $this->actingAs($user)
        ->patch(route('shop.update', $user->currentTeam), [
            'currency' => 'USD',
            'is_listed_in_directory' => true,
        ])
        ->assertSessionHasErrors(['store_slug', 'company_name']);
});

test('invalid values are rejected', function (array $payload, string $field) {
    $user = User::factory()->create();

    $this->actingAs($user)
        ->patch(route('shop.update', $user->currentTeam), ['currency' => 'USD', ...$payload])
        ->assertSessionHasErrors($field);
})->with([
    'unsupported currency' => [['currency' => 'GBP'], 'currency'],
    'slug with spaces' => [['store_slug' => 'my shop'], 'store_slug'],
    'negative hourly rate' => [['hourly_rate' => '-5'], 'hourly_rate'],
    'tax over 100' => [['tax_rate' => '101'], 'tax_rate'],
    'bad country code' => [['country' => 'CAN'], 'country'],
    'bad email' => [['contact_email' => 'nope'], 'contact_email'],
]);
