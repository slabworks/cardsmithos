<?php

use App\Actions\Waivers\AssignServiceWaiver;
use App\Actions\Waivers\IssueServiceWaiver;
use App\Enums\TeamRole;
use App\Models\CatalogCard;
use App\Models\Customer;
use App\Models\ServiceWaiver;
use App\Models\User;
use App\Notifications\Waivers\ShippingInstructions;
use App\Notifications\Waivers\ShippingInstructionsSent;
use App\Notifications\Waivers\WaiverSigned;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia as Assert;
use Symfony\Component\Mime\Email;

function signedWaiverUrl(ServiceWaiver $waiver, string $route = 'waiver.show'): string
{
    return $waiver->signedUrlFor($route);
}

function sortWaiverCardFields(array $cards): array
{
    return array_map(fn (array $card): array => collect($card)->sortKeys()->all(), $cards);
}

test('a customer can open an unassigned waiver from its signed link without logging in', function () {
    $waiver = ServiceWaiver::factory()->create();
    $waiver->team->businessSettings()->create(['company_name' => 'Slabworks']);

    $this->get(signedWaiverUrl($waiver))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('waiver/show')
            ->where('waiver.isSigned', false)
            ->where('waiver.shippingInstructionsSent', false)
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
        ->and($waiver->card_roster)->toBe([])
        ->and($waiver->signer_name)->toBe('Ash Ketchum')
        ->and($waiver->signer_email)->toBe('ash@pallet.town')
        ->and($waiver->signer_ip)->not->toBeNull()
        ->and($waiver->signer_user_agent)->toBe('PestBrowser/1.0')
        ->and($waiver->agreement_text)->toBe(config('cardsmithos.waiver.agreement_text'))
        ->and($customer->fresh()->hasSignedWaiver())->toBeTrue();
});

test('signing a waiver emails the team owner with the signer details and a link', function () {
    Notification::fake();

    $owner = User::factory()->create(['email' => 'owner@slabworks.test']);
    $member = User::factory()->create();
    $customer = Customer::factory()->create([
        'name' => 'Ash Ketchum',
        'email' => 'ash@pallet.town',
    ]);
    $waiver = ServiceWaiver::factory()->forCustomer($customer)->create();
    $waiver->team->members()->attach($owner, ['role' => TeamRole::Owner->value]);
    $waiver->team->members()->attach($member, ['role' => TeamRole::Member->value]);
    $waiver->team->businessSettings()->create(['company_name' => 'Slabworks']);

    $this->post(signedWaiverUrl($waiver, 'waiver.sign'), [
        'signer_name' => 'Ash Ketchum',
        'signer_email' => 'ash@pallet.town',
        'agreed' => true,
    ])->assertRedirect();

    Notification::assertSentTo($owner, WaiverSigned::class, function (WaiverSigned $notification, array $channels) use ($waiver): bool {
        $mail = $notification->toMail($waiver->team->owner());
        $lines = implode(' ', $mail->introLines);

        return $channels === ['mail']
            && $mail->subject === 'Ash Ketchum signed their waiver'
            && str_contains($lines, 'Ash Ketchum (ash@pallet.town) signed a service waiver for Slabworks.')
            && str_contains($lines, 'Assigned customer: Ash Ketchum (ash@pallet.town).')
            && $mail->actionText === 'View waiver'
            && $mail->actionUrl === route('waivers.show', [
                'current_team' => $waiver->team,
                'serviceWaiver' => $waiver,
            ]);
    });
    Notification::assertNotSentTo($member, WaiverSigned::class);
    Notification::assertNotSentTo($owner, ShippingInstructionsSent::class);
});

test('signing an unassigned waiver still emails the team owner', function () {
    Notification::fake();

    $owner = User::factory()->create();
    $waiver = ServiceWaiver::factory()->create();
    $waiver->team->members()->attach($owner, ['role' => TeamRole::Owner->value]);

    $this->post(signedWaiverUrl($waiver, 'waiver.sign'), [
        'signer_name' => 'Misty Waterflower',
        'signer_email' => 'misty@cerulean.city',
        'agreed' => true,
    ])->assertRedirect();

    Notification::assertSentTo($owner, WaiverSigned::class, function (WaiverSigned $notification) use ($owner): bool {
        $lines = implode(' ', $notification->toMail($owner)->introLines);

        return str_contains($lines, 'Misty Waterflower (misty@cerulean.city)')
            && str_contains($lines, 'This waiver is not assigned to a customer yet.');
    });
});

test('signing a waiver does not email anyone when the team has no owner', function () {
    Notification::fake();

    $waiver = ServiceWaiver::factory()->create();

    $this->post(signedWaiverUrl($waiver, 'waiver.sign'), [
        'signer_name' => 'Brock Harrison',
        'signer_email' => 'brock@pewter.city',
        'agreed' => true,
    ])->assertRedirect();

    Notification::assertNothingSent();
});

test('signing a waiver emails shipping instructions when the shop has a mailing address', function () {
    Notification::fake();
    $this->travelTo('2026-09-28 15:04:00');

    $owner = User::factory()->create();
    $member = User::factory()->create();
    $waiver = ServiceWaiver::factory()->create();
    $waiver->team->members()->attach($owner, ['role' => TeamRole::Owner->value]);
    $waiver->team->members()->attach($member, ['role' => TeamRole::Member->value]);
    $waiver->team->businessSettings()->create([
        'company_name' => 'Slabworks',
        'mailing_address' => "123 Repair Lane\nToronto, ON M5V 1A1",
    ]);

    $this->post(signedWaiverUrl($waiver, 'waiver.sign'), [
        'signer_name' => 'Ash Ketchum',
        'signer_email' => 'ash@pallet.town',
        'agreed' => true,
    ])->assertRedirect();

    Notification::assertSentTo($owner, WaiverSigned::class);
    Notification::assertSentOnDemand(ShippingInstructions::class, function (ShippingInstructions $notification, array $channels, object $notifiable) use ($waiver): bool {
        return $notifiable->routes['mail'] === 'ash@pallet.town'
            && $channels === ['mail']
            && $notification->waiver->is($waiver);
    });
    Notification::assertCount(3);
    Notification::assertSentTo($owner, ShippingInstructionsSent::class, function (ShippingInstructionsSent $notification, array $channels) use ($waiver): bool {
        $mail = $notification->toMail($waiver->team->owner());
        $lines = implode(' ', $mail->introLines);

        return $channels === ['mail']
            && $mail->subject === 'Ash Ketchum has received their shipping instructions'
            && str_contains($lines, 'Ash Ketchum (ash@pallet.town) was emailed shipping instructions and a printable package slip.')
            && $mail->actionText === 'View waiver'
            && $mail->actionUrl === route('waivers.show', [
                'current_team' => $waiver->team,
                'serviceWaiver' => $waiver,
            ]);
    });
    Notification::assertNotSentTo($member, ShippingInstructionsSent::class);

    $waiver->refresh();

    expect($waiver->package_code)->toHaveLength(8)
        ->and($waiver->shipping_instructions_sent_at?->toISOString())->toBe('2026-09-28T15:04:00.000000Z');

    $this->get(signedWaiverUrl($waiver))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('waiver.shippingInstructionsSent', true));
});

test('signing a waiver does not email shipping instructions when the shop turned it off', function () {
    Notification::fake();

    $owner = User::factory()->create();
    $waiver = ServiceWaiver::factory()->create();
    $waiver->team->members()->attach($owner, ['role' => TeamRole::Owner->value]);
    $waiver->team->businessSettings()->create([
        'mailing_address' => '123 Repair Lane',
        'sends_shipping_instructions_on_sign' => false,
    ]);

    $this->post(signedWaiverUrl($waiver, 'waiver.sign'), [
        'signer_name' => 'Ash Ketchum',
        'signer_email' => 'ash@pallet.town',
        'agreed' => true,
    ])->assertRedirect();

    Notification::assertSentTo($owner, WaiverSigned::class);
    Notification::assertNotSentTo($owner, ShippingInstructionsSent::class);
    Notification::assertSentOnDemandTimes(ShippingInstructions::class, 0);

    expect($waiver->fresh()->shipping_instructions_sent_at)->toBeNull();

    $this->get(signedWaiverUrl($waiver))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('waiver.shippingInstructionsSent', false));
});

test('a shop with a missing mailing address is notified and can send shipping instructions after adding it', function () {
    Notification::fake();

    $owner = User::factory()->create();
    $waiver = ServiceWaiver::factory()->create();
    $waiver->team->members()->attach($owner, ['role' => TeamRole::Owner->value]);
    $waiver->team->businessSettings()->create([
        'sends_shipping_instructions_on_sign' => true,
    ]);

    $this->post(signedWaiverUrl($waiver, 'waiver.sign'), [
        'signer_name' => 'Ash Ketchum',
        'signer_email' => 'ash@pallet.town',
        'agreed' => true,
    ])->assertRedirect();

    Notification::assertSentTo($owner, WaiverSigned::class, function (WaiverSigned $notification) use ($owner): bool {
        $message = $notification->toMail($owner);
        $body = strtolower(implode(' ', [...$message->introLines, ...$message->outroLines]));

        return str_contains($body, 'mailing address') && str_contains($body, 'shipping instructions');
    });
    Notification::assertNotSentTo($owner, ShippingInstructionsSent::class);
    Notification::assertSentOnDemandTimes(ShippingInstructions::class, 0);

    expect($waiver->fresh()->shipping_instructions_sent_at)->toBeNull();

    $this->actingAs($owner)->withSession(['auth.password_confirmed_at' => time()])
        ->patch(route('shop.mailing-address.update', $waiver->team), ['mailing_address' => '123 Repair Lane'])
        ->assertSessionHasNoErrors();
    $this->post(route('waivers.shipping-instructions', [$waiver->team, $waiver]))->assertRedirect();

    Notification::assertSentOnDemand(ShippingInstructions::class, fn (ShippingInstructions $notice, array $channels, object $signer): bool => $signer->routes['mail'] === 'ash@pallet.town' && $notice->waiver->is($waiver));
    expect($waiver->fresh()->shipping_instructions_sent_at)->not->toBeNull();
});

test('signing a waiver still emails shipping instructions when the shop has no owner', function () {
    Notification::fake();
    $this->travelTo('2026-09-28 15:04:00');

    $waiver = ServiceWaiver::factory()->create();
    $waiver->team->businessSettings()->create([
        'mailing_address' => '123 Repair Lane',
    ]);

    $this->post(signedWaiverUrl($waiver, 'waiver.sign'), [
        'signer_name' => 'Brock Harrison',
        'signer_email' => 'brock@pewter.city',
        'agreed' => true,
    ])->assertRedirect();

    Notification::assertSentTimes(WaiverSigned::class, 0);
    Notification::assertSentTimes(ShippingInstructionsSent::class, 0);
    Notification::assertSentOnDemand(ShippingInstructions::class, function (ShippingInstructions $notification, array $channels, object $notifiable): bool {
        return $notifiable->routes['mail'] === 'brock@pewter.city' && $channels === ['mail'];
    });
    Notification::assertCount(1);

    expect($waiver->fresh()->shipping_instructions_sent_at?->toISOString())->toBe('2026-09-28T15:04:00.000000Z');
});

test('a waiver that is not newly signed does not send an email', function () {
    Notification::fake();

    $waiver = ServiceWaiver::factory()->signed()->create();

    $this->post(signedWaiverUrl($waiver, 'waiver.sign'), [
        'signer_name' => 'Someone Else',
        'signer_email' => 'else@example.com',
        'agreed' => true,
    ])->assertStatus(410);

    Notification::assertNothingSent();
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
            ->where('filters.status', 'unsigned')
            ->where('filters.search', null));
});

test('a teammate can find a waiver by its package code', function () {
    $user = User::factory()->create();
    $team = $user->currentTeam;
    $match = ServiceWaiver::factory()->signed()->create([
        'team_id' => $team->id,
        'package_code' => 'YET7KVFD',
    ]);
    ServiceWaiver::factory()->signed()->create([
        'team_id' => $team->id,
        'package_code' => 'ABCD2345',
    ]);

    $this->actingAs($user)
        ->get(route('waivers.index', [$team, 'search' => 'yet7-kvfd']))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('waivers/index')
            ->has('waivers.data', 1)
            ->where('waivers.data.0.id', $match->id)
            ->where('waivers.data.0.packageCode', 'YET7-KVFD')
            ->where('filters.search', 'yet7-kvfd'));
});

test('a teammate can find a waiver by the customer name or the name on the signed waiver', function () {
    $user = User::factory()->create();
    $team = $user->currentTeam;
    $customer = Customer::factory()->for($team)->create(['name' => 'Casey Ng']);
    $byCustomer = ServiceWaiver::factory()->signed()->forCustomer($customer)->create([
        'signer_name' => 'Alex Rivera',
    ]);
    $bySigner = ServiceWaiver::factory()->signed()->create([
        'team_id' => $team->id,
        'signer_name' => 'Sam Patel',
    ]);
    ServiceWaiver::factory()->signed()->forCustomer(
        Customer::factory()->for($team)->create(['name' => 'Jordan Blake']),
    )->create([
        'signer_name' => 'Riley Chen',
    ]);
    ServiceWaiver::factory()->signed()->create([
        'signer_name' => 'Casey Ng',
    ]);

    $this->actingAs($user)
        ->get(route('waivers.index', [$team, 'search' => 'casey']))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->has('waivers.data', 1)
            ->where('waivers.data.0.id', $byCustomer->id)
            ->where('filters.search', 'casey'));

    $this->actingAs($user)
        ->get(route('waivers.index', [$team, 'search' => 'sam pat']))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->has('waivers.data', 1)
            ->where('waivers.data.0.id', $bySigner->id));
});

test('a name search stays inside the selected status and the current shop', function () {
    $user = User::factory()->create();
    $team = $user->currentTeam;
    $customer = Customer::factory()->for($team)->create(['name' => 'Pat Lee']);
    ServiceWaiver::factory()->forCustomer($customer)->create();
    ServiceWaiver::factory()->signed()->forCustomer($customer)->create([
        'signer_name' => 'Pat Lee',
    ]);
    ServiceWaiver::factory()->signed()->create([
        'signer_name' => 'Pat Lee',
    ]);

    $this->actingAs($user)
        ->get(route('waivers.index', [$team, 'status' => 'unsigned', 'search' => 'Pat']))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->has('waivers.data', 1)
            ->where('waivers.data.0.status', 'unsigned')
            ->where('waivers.data.0.customer.name', 'Pat Lee'));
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

test('a teammate can create a customer from a signed unassigned waiver', function () {
    $user = User::factory()->create();
    $team = $user->currentTeam;
    $waiver = ServiceWaiver::factory()->signed()->create([
        'team_id' => $team->id,
        'signer_name' => 'Ash Ketchum',
        'signer_email' => 'ash@pallet.town',
    ]);

    $response = $this->actingAs($user)
        ->from(route('waivers.show', [$team, $waiver]))
        ->post(route('waivers.create-customer', [$team, $waiver]));

    $response->assertRedirect(route('waivers.show', [$team, $waiver]));
    $response->assertInertiaFlash('toast', [
        'type' => 'success',
        'message' => 'Customer Ash Ketchum created from this waiver.',
    ]);

    $this->assertDatabaseHas('customers', [
        'team_id' => $team->id,
        'user_id' => $user->id,
        'name' => 'Ash Ketchum',
        'email' => 'ash@pallet.town',
    ]);

    $customer = Customer::query()->sole();

    expect($waiver->fresh()->customer_id)->toBe($customer->id);
    expect($customer->hasSignedWaiver())->toBeTrue();
});

test('a signed waiver that already has a customer is not copied into a new customer', function () {
    $user = User::factory()->create();
    $team = $user->currentTeam;
    $customer = Customer::factory()->for($team)->create();
    $waiver = ServiceWaiver::factory()->signed()->forCustomer($customer)->create([
        'signer_name' => 'Ash Ketchum',
        'signer_email' => 'ash@pallet.town',
    ]);

    $this->actingAs($user)
        ->from(route('waivers.show', [$team, $waiver]))
        ->post(route('waivers.create-customer', [$team, $waiver]))
        ->assertRedirect(route('waivers.show', [$team, $waiver]))
        ->assertInertiaFlash('toast', [
            'type' => 'error',
            'message' => 'This waiver is already assigned to a customer.',
        ]);

    $this->assertDatabaseCount('customers', 1);
    $this->assertDatabaseMissing('customers', ['email' => 'ash@pallet.town']);
    expect($waiver->fresh()->customer_id)->toBe($customer->id);
});

test('an unsigned waiver cannot be turned into a customer', function () {
    $user = User::factory()->create();
    $team = $user->currentTeam;
    $waiver = ServiceWaiver::factory()->create(['team_id' => $team->id]);

    $this->actingAs($user)
        ->from(route('waivers.show', [$team, $waiver]))
        ->post(route('waivers.create-customer', [$team, $waiver]))
        ->assertRedirect(route('waivers.show', [$team, $waiver]))
        ->assertInertiaFlash('toast', [
            'type' => 'error',
            'message' => 'This waiver has no signer name to create a customer from.',
        ]);

    $this->assertDatabaseCount('customers', 0);
    expect($waiver->fresh()->customer_id)->toBeNull();
});

test('a waiver from another shop cannot be turned into a customer', function () {
    $user = User::factory()->create();
    $foreign = ServiceWaiver::factory()->signed()->create();

    $this->actingAs($user)
        ->post(route('waivers.create-customer', [$user->currentTeam, $foreign]))
        ->assertNotFound();

    $this->assertDatabaseCount('customers', 0);
    expect($foreign->fresh()->customer_id)->toBeNull();
});

test('guests cannot create a customer from a waiver', function () {
    $waiver = ServiceWaiver::factory()->signed()->create();

    $this->post(route('waivers.create-customer', [$waiver->team, $waiver]))
        ->assertRedirect(route('login'));

    $this->assertDatabaseCount('customers', 0);
    expect($waiver->fresh()->customer_id)->toBeNull();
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

test('a teammate can email shipping instructions to the signer of a signed waiver', function () {
    Notification::fake();
    $this->travelTo('2026-09-28 15:04:00');

    $user = User::factory()->create();
    $team = $user->currentTeam;
    $team->settings()->update([
        'company_name' => 'Slabworks',
        'contact_email' => 'hello@slabworks.ca',
        'mailing_address' => "123 Repair Lane\nToronto, ON M5V 1A1",
    ]);
    $waiver = ServiceWaiver::factory()->signed()->create([
        'team_id' => $team->id,
        'signer_name' => 'Ash Ketchum',
        'signer_email' => 'ash@pallet.town',
    ]);

    $this->actingAs($user)
        ->from(route('waivers.show', [$team, $waiver]))
        ->post(route('waivers.shipping-instructions', [$team, $waiver]))
        ->assertRedirect(route('waivers.show', [$team, $waiver]));

    Notification::assertSentOnDemand(ShippingInstructions::class, function (ShippingInstructions $notification, array $channels, object $notifiable) use ($waiver): bool {
        $mail = $notification->toMail($notifiable);
        $lines = implode(' ', [...$mail->introLines, ...$mail->outroLines]);
        $html = $mail->render();

        return $notifiable->routes['mail'] === 'ash@pallet.town'
            && $channels === ['mail']
            && $mail->subject === 'Ship your cards to Slabworks'
            && str_contains($lines, 'class="panel"')
            && str_contains($lines, "123 Repair Lane<br>\nToronto, ON M5V 1A1")
            && str_contains($html, 'class="panel"')
            && str_contains($html, '123 Repair Lane<br')
            && str_contains($lines, 'Shipping and insurance are supplied by you')
            && str_contains($lines, 'If you need help, contact us at hello@slabworks.ca.')
            && str_contains($lines, 'Please do not reply to this email. Replies are not monitored.')
            && str_contains($lines, 'Print this email and put it inside the package')
            && str_contains($lines, (string) $waiver->fresh()->packageCodeLabel())
            && str_contains($html, 'cid:package-qr@cardsmithos')
            && ! str_contains($html, route('packages.qr', $waiver->fresh()->packageCodeLabel()))
            && str_starts_with((string) tap(new Email, function ($email) use ($mail): void {
                foreach ($mail->callbacks as $callback) {
                    $callback($email);
                }
            })->getAttachments()[0]->getBody(), "\x89PNG\r\n\x1a\n")
            && $mail->actionUrl === ShippingInstructions::GUIDE_URL
            && $notification->waiver->is($waiver);
    });
    Notification::assertCount(2);

    $waiver->refresh();

    expect($waiver->package_code)->toHaveLength(8)
        ->and($waiver->shipping_instructions_sent_at?->toISOString())->toBe('2026-09-28T15:04:00.000000Z');

    $this->actingAs($user)
        ->get(route('waivers.show', [$team, $waiver]))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('waivers/show')
            ->where('waiver.shippingInstructionsSentAt', '2026-09-28T15:04:00.000000Z'));
});

test('a signed waiver shows that shipping instructions have not been emailed', function () {
    $user = User::factory()->create();
    $team = $user->currentTeam;
    $waiver = ServiceWaiver::factory()->signed()->create(['team_id' => $team->id]);

    $this->actingAs($user)
        ->get(route('waivers.show', [$team, $waiver]))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('waivers/show')
            ->where('waiver.shippingInstructionsSentAt', null));
});

test('each shipping confirmation shows the same destination as the customer instructions even after an address change', function () {
    config(['queue.default' => 'database']);
    $owner = User::factory()->create();
    $team = $owner->currentTeam;
    $firstAddress = "123 Repair Lane\nSuite 4\nKingston, ON K7L 1A1";
    $secondAddress = "24 Restorer Road\nUnit 9\nToronto, ON M5V 1A1";
    $settings = $team->settings();
    $settings->update(['mailing_address' => $firstAddress]);
    $waiver = ServiceWaiver::factory()->for($team)->signed()->create(['signer_email' => 'ash@example.com']);
    $sendInstructions = route('waivers.shipping-instructions', [$team, $waiver]);

    $this->actingAs($owner)->post($sendInstructions)->assertRedirect();
    $settings->update(['mailing_address' => $secondAddress]);
    $this->post($sendInstructions)->assertRedirect();
    $this->artisan('queue:work', ['database', '--stop-when-empty' => true, '--sleep' => 0, '--memory' => 0])->assertSuccessful();

    $messages = Mail::mailer('array')->getSymfonyTransport()->messages()
        ->map(fn ($sent): Email => $sent->getOriginalMessage());
    foreach ([$owner->email, $waiver->signer_email] as $recipient) {
        $received = $messages->filter(fn (Email $message): bool => $message->getTo()[0]->getAddress() === $recipient)->values();
        expect($received)->toHaveCount(2);
        foreach ([$firstAddress, $secondAddress] as $index => $address) {
            expect($received[$index]->getTextBody())->toContain($address);
            expect($received[$index]->getHtmlBody())->toContain(...explode("\n", $address));
        }
    }
});

test('emailing shipping instructions again records the latest time', function () {
    Notification::fake();
    $this->travelTo('2026-09-28 15:04:00');

    $user = User::factory()->create();
    $team = $user->currentTeam;
    $team->settings()->update(['mailing_address' => '123 Repair Lane']);
    $waiver = ServiceWaiver::factory()->signed()->create([
        'team_id' => $team->id,
        'shipping_instructions_sent_at' => '2026-09-01 12:00:00',
    ]);

    $this->actingAs($user)
        ->post(route('waivers.shipping-instructions', [$team, $waiver]))
        ->assertRedirect();

    expect($waiver->fresh()->shipping_instructions_sent_at?->toISOString())->toBe('2026-09-28T15:04:00.000000Z');
});

test('scanning a package code opens the waiver it was sent from', function () {
    $user = User::factory()->create();
    $team = $user->currentTeam;
    $waiver = ServiceWaiver::factory()->signed()->create([
        'team_id' => $team->id,
        'package_code' => 'K7M49PQ2',
    ]);

    $this->get(route('packages.show', 'K7M4-9PQ2'))
        ->assertRedirect(route('login'));

    $this->actingAs($user)
        ->get(route('packages.show', 'K7M4-9PQ2'))
        ->assertRedirect(route('waivers.show', [$team, $waiver]));

    $png = $this->get(route('packages.qr', 'K7M4-9PQ2'))
        ->assertOk()
        ->assertHeader('content-type', 'image/png')
        ->getContent();

    expect($png)->toStartWith("\x89PNG\r\n\x1a\n");
});

test('a package code from another shop is not found', function () {
    $user = User::factory()->create();
    ServiceWaiver::factory()->signed()->create(['package_code' => 'K7M49PQ2']);

    $this->actingAs($user)
        ->get(route('packages.show', 'K7M49PQ2'))
        ->assertNotFound();
});

test('shipping instructions are not sent for an unsigned waiver', function () {
    Notification::fake();

    $user = User::factory()->create();
    $team = $user->currentTeam;
    $team->settings()->update(['mailing_address' => '123 Repair Lane']);
    $waiver = ServiceWaiver::factory()->create(['team_id' => $team->id]);

    $this->actingAs($user)
        ->post(route('waivers.shipping-instructions', [$team, $waiver]))
        ->assertRedirect();

    Notification::assertNothingSent();

    expect($waiver->fresh()->shipping_instructions_sent_at)->toBeNull();
});

test('a teammate can still email shipping instructions when automatic sending is off', function () {
    Notification::fake();
    $this->travelTo('2026-09-28 15:04:00');

    $user = User::factory()->create();
    $team = $user->currentTeam;
    $team->settings()->update([
        'mailing_address' => '123 Repair Lane',
        'sends_shipping_instructions_on_sign' => false,
    ]);
    $waiver = ServiceWaiver::factory()->signed()->create([
        'team_id' => $team->id,
        'signer_name' => 'Ash Ketchum',
        'signer_email' => 'ash@pallet.town',
    ]);

    $this->actingAs($user)
        ->post(route('waivers.shipping-instructions', [$team, $waiver]))
        ->assertRedirect();

    Notification::assertSentOnDemand(ShippingInstructions::class, function (ShippingInstructions $notification, array $channels, object $notifiable): bool {
        return $notifiable->routes['mail'] === 'ash@pallet.town' && $channels === ['mail'];
    });
    Notification::assertCount(2);
    Notification::assertSentTo($user, ShippingInstructionsSent::class, function (ShippingInstructionsSent $notification) use ($waiver): bool {
        return $notification->toMail($waiver->team->owner())->subject === 'Ash Ketchum has received their shipping instructions';
    });

    expect($waiver->fresh()->shipping_instructions_sent_at?->toISOString())->toBe('2026-09-28T15:04:00.000000Z');
});

test('shipping instructions are not sent when the shop has no mailing address', function () {
    Notification::fake();

    $user = User::factory()->create();
    $team = $user->currentTeam;
    $waiver = ServiceWaiver::factory()->signed()->create(['team_id' => $team->id]);

    $this->actingAs($user)
        ->post(route('waivers.shipping-instructions', [$team, $waiver]))
        ->assertRedirect();

    Notification::assertNothingSent();

    expect($waiver->fresh()->shipping_instructions_sent_at)->toBeNull();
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

test('customers can sign with multiple copies and manual cards and the shop can see their notes', function () {
    Notification::fake();
    $user = User::factory()->create();
    $waiver = ServiceWaiver::factory()->create(['team_id' => $user->currentTeam->id]);
    $catalogCard = CatalogCard::factory()->create();
    $cards = [
        ['name' => 'Charizard', 'catalog_card_id' => $catalogCard->id, 'tcg' => 'pokemon', 'collector_number' => '4/102', 'set_name' => 'Base Set', 'notes' => 'Crease at top edge'],
        ['name' => 'Charizard', 'catalog_card_id' => $catalogCard->id, 'tcg' => 'pokemon', 'collector_number' => '4/102', 'set_name' => 'Base Set', 'notes' => 'Whitening on back'],
        ['name' => 'Unlisted promo', 'catalog_card_id' => null, 'tcg' => 'other', 'collector_number' => null, 'set_name' => null, 'notes' => null],
    ];

    $this->post(signedWaiverUrl($waiver, 'waiver.sign'), [
        'signer_name' => 'Ash Ketchum', 'signer_email' => 'ash@example.com', 'agreed' => '1', 'cards' => [
            ['catalog_card_id' => $catalogCard->id, 'card_name' => 'Charizard', 'tcg' => 'pokemon', 'collector_number' => '4/102', 'set_name' => 'Base Set', 'notes' => 'Crease at top edge'],
            ['catalog_card_id' => $catalogCard->id, 'card_name' => 'Charizard', 'tcg' => 'pokemon', 'collector_number' => '4/102', 'set_name' => 'Base Set', 'notes' => 'Whitening on back'],
            ['catalog_card_id' => null, 'card_name' => 'Unlisted promo', 'tcg' => 'other', 'collector_number' => null, 'set_name' => null, 'notes' => null],
        ],
    ])->assertRedirect(signedWaiverUrl($waiver));

    expect(sortWaiverCardFields($waiver->fresh()->card_roster))->toBe(sortWaiverCardFields($cards));
    Notification::assertSentTo($user, WaiverSigned::class);
    $this->get(signedWaiverUrl($waiver))->assertInertia(fn (Assert $page) => $page->where('waiver.cards', $cards)->where('searchUrl', null));
    $this->actingAs($user)->get(route('waivers.show', [$user->currentTeam, $waiver]))
        ->assertInertia(fn (Assert $page) => $page->where('cards', $cards));
});

test('invalid card rosters do not sign the waiver', function (array $cards, string $error) {
    Notification::fake();
    $waiver = ServiceWaiver::factory()->create();

    $this->post(signedWaiverUrl($waiver, 'waiver.sign'), [
        'signer_name' => 'Ash Ketchum', 'signer_email' => 'ash@example.com', 'agreed' => '1', 'cards' => $cards,
    ])->assertSessionHasErrors($error);

    expect($waiver->fresh()->signed_at)->toBeNull()
        ->and($waiver->fresh()->card_roster)->toBeNull();
    Notification::assertNothingSent();
})->with([
    'missing name' => [[['tcg' => 'pokemon']], 'cards.0.card_name'],
    'long card name' => [[['card_name' => str_repeat('x', 256), 'tcg' => 'pokemon']], 'cards.0.card_name'],
    'invalid game' => [[['card_name' => 'Card', 'tcg' => 'invalid']], 'cards.0.tcg'],
    'missing catalog card' => [[['card_name' => 'Card', 'tcg' => 'pokemon', 'catalog_card_id' => 999999]], 'cards.0.catalog_card_id'],
    'long notes' => [[['card_name' => 'Card', 'tcg' => 'pokemon', 'notes' => str_repeat('x', 2001)]], 'cards.0.notes'],
    'unexpected field' => [[['card_name' => 'Card', 'tcg' => 'pokemon', 'team_id' => 1]], 'cards.0'],
    'too many cards' => [array_fill(0, 101, ['card_name' => 'Card', 'tcg' => 'pokemon']), 'cards'],
]);

test('waiver customers can search the same catalog without signing in', function () {
    $waiver = ServiceWaiver::factory()->create();
    $card = CatalogCard::factory()->create();

    $this->postJson(signedWaiverUrl($waiver, 'waiver.cards.search'), ['q' => 'Charizard 4/102', 'tcg' => 'pokemon'])
        ->assertOk()->assertJsonCount(1, 'cards')->assertJsonPath('cards.0.id', $card->id);
});

test('waiver catalog search requires a valid signature and active unsigned waiver', function () {
    $waiver = ServiceWaiver::factory()->create();
    $payload = ['q' => 'Charizard', 'tcg' => 'pokemon'];
    $url = signedWaiverUrl($waiver, 'waiver.cards.search');

    $this->postJson(route('waiver.cards.search', $waiver), $payload)->assertForbidden();
    $other = ServiceWaiver::factory()->create();
    $this->postJson(str_replace('/waiver/'.$waiver->id.'/', '/waiver/'.$other->id.'/', $url), $payload)->assertForbidden();
    $waiver->update(['signed_at' => now()]);
    $this->postJson($url, $payload)->assertGone();
    $expired = ServiceWaiver::factory()->expired()->create();
    $this->postJson(signedWaiverUrl($expired, 'waiver.cards.search'), $payload)->assertForbidden();
});

test('signing again cannot replace the card roster', function () {
    $cards = [['name' => 'Original card', 'tcg' => 'pokemon', 'notes' => 'Original damage']];
    $waiver = ServiceWaiver::factory()->signed()->create(['card_roster' => $cards]);

    $this->post(signedWaiverUrl($waiver, 'waiver.sign'), [
        'signer_name' => 'Ash', 'signer_email' => 'ash@example.com', 'agreed' => '1', 'cards' => [],
    ])->assertGone();

    expect(sortWaiverCardFields($waiver->fresh()->card_roster))->toBe(sortWaiverCardFields($cards));
});

test('the printable shipping email lists each card and its escaped condition notes without card photos', function () {
    $waiver = ServiceWaiver::factory()->signed()->create([
        'package_code' => 'K7M49PQ2',
        'card_roster' => [
            ['name' => 'Charizard <Holo>', 'tcg' => 'pokemon', 'set_name' => 'Base Set', 'collector_number' => '4/102', 'notes' => "Crease near top\n<script>alert(1)</script>"],
            ['name' => 'Charizard <Holo>', 'tcg' => 'pokemon', 'set_name' => 'Base Set', 'collector_number' => '4/102', 'notes' => 'Back corner whitening'],
            ['name' => 'Unlisted promo', 'tcg' => 'other'],
        ],
    ]);
    $waiver->team->businessSettings()->create(['mailing_address' => '123 Repair Lane']);

    $html = (string) (new ShippingInstructions($waiver))->toMail(new stdClass)->render();

    expect($html)->toContain('Cards in this package', '1. Charizard &lt;Holo&gt;', '2. Charizard &lt;Holo&gt;', '3. Unlisted promo')
        ->toContain('Pokémon · Base Set · 4/102', 'Condition notes:', 'Crease near top', '&lt;script&gt;alert(1)&lt;/script&gt;', 'Back corner whitening')
        ->toContain('cid:package-qr@cardsmithos')
        ->not->toContain('<script>', 'Charizard <Holo>');
    preg_match_all('/<img\b[^>]*>/i', $html, $images);
    expect(array_filter($images[0], fn (string $image): bool => ! str_contains($image, 'cid:package-qr@cardsmithos')))->toBe([]);
});

test('shipping emails without a card roster omit the roster section', function (?array $cards) {
    $waiver = ServiceWaiver::factory()->signed()->create([
        'package_code' => 'K7M49PQ2',
        'card_roster' => $cards,
    ]);
    $waiver->team->businessSettings()->create(['mailing_address' => '123 Repair Lane']);

    $html = (string) (new ShippingInstructions($waiver))->toMail(new stdClass)->render();

    expect($html)->not->toContain('Cards in this package')
        ->toContain('cid:package-qr@cardsmithos');
})->with(['older waiver' => [null], 'empty roster' => [[]]]);

test('the waiver signed email lists the submitted cards and condition notes for the owner', function () {
    Notification::fake();
    $owner = User::factory()->create();
    $waiver = ServiceWaiver::factory()->create(['team_id' => $owner->currentTeam->id]);

    $this->post(signedWaiverUrl($waiver, 'waiver.sign'), [
        'signer_name' => 'Ash Ketchum',
        'signer_email' => 'ash@example.com',
        'agreed' => true,
        'cards' => [
            ['card_name' => 'Charizard <Holo>', 'tcg' => 'pokemon', 'set_name' => 'Base Set', 'collector_number' => '4/102', 'notes' => "Crease at top\n<script>alert(1)</script>"],
            ['card_name' => 'Charizard <Holo>', 'tcg' => 'pokemon', 'set_name' => 'Base Set', 'collector_number' => '4/102', 'notes' => 'Back corner whitening'],
            ['card_name' => 'Unlisted promo', 'tcg' => 'other'],
        ],
    ])->assertRedirect();

    Notification::assertSentTo($owner, WaiverSigned::class, function (WaiverSigned $notification) use ($owner, $waiver): bool {
        $mail = $notification->toMail($owner);
        $html = (string) $mail->render();

        expect($html)->toContain('Cards the customer added', '1. Charizard &lt;Holo&gt;', '2. Charizard &lt;Holo&gt;', '3. Unlisted promo')
            ->toContain('Pokémon · Base Set · 4/102', 'Condition notes:', 'Crease at top', '&lt;script&gt;alert(1)&lt;/script&gt;', 'Back corner whitening')
            ->not->toContain('<script>', '<img');
        expect($mail->actionUrl)->toBe(route('waivers.show', [$owner->currentTeam, $waiver]));

        return true;
    });
});

test('the waiver signed email omits the roster when no cards were added', function (?array $cards) {
    $waiver = ServiceWaiver::factory()->signed()->create(['card_roster' => $cards]);

    $mail = (new WaiverSigned($waiver))->toMail(new stdClass);

    expect((string) $mail->render())->not->toContain('Cards the customer added')
        ->toContain('View waiver');
})->with(['older waiver' => [null], 'empty roster' => [[]]]);

test('a waiver never presents an assigned customer from another shop', function () {
    $owner = User::factory()->create();
    $team = $owner->currentTeam;
    $other = Customer::factory()->create(['name' => 'Private Customer', 'email' => 'private@example.org']);
    $waiver = ServiceWaiver::factory()->for($team)->for($other)->create();

    $this->get($waiver->signingUrl())->assertInertia(fn (Assert $page) => $page->where('customer', null));
    $this->actingAs($owner)->get(route('waivers.show', [$team, $waiver]))->assertInertia(fn (Assert $page) => $page->where('waiver.customer', null));
    $this->get(route('waivers.index', $team))->assertInertia(fn (Assert $page) => $page->where('waivers.data.0.customer', null));
    $this->get(route('waivers.index', [$team, 'search' => $other->name]))->assertInertia(fn (Assert $page) => $page->where('waivers.data', []));

    $message = (new WaiverSigned($waiver))->toMail($owner);
    expect(implode(' ', $message->introLines))->not->toContain($other->name, $other->email);
});

test('waiver actions cannot persist a customer association across shops', function () {
    $waiver = ServiceWaiver::factory()->create();
    $customer = Customer::factory()->create();

    expect(fn () => app(IssueServiceWaiver::class)->handle($waiver->team, $customer))
        ->toThrow(LogicException::class, 'The waiver and customer must belong to the same shop.');
    expect(fn () => app(AssignServiceWaiver::class)->handle($waiver, $customer))
        ->toThrow(LogicException::class, 'The waiver and customer must belong to the same shop.');

    $this->assertDatabaseCount('service_waivers', 1);
    expect($waiver->fresh()->customer_id)->toBeNull();
});
