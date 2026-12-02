<?php

use App\Models\Customer;
use App\Models\Payment;
use App\Models\ServiceWaiver;
use App\Models\Submission;
use App\Models\Team;
use App\Models\User;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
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
            ->where('customers.data.0.name', 'Ash Ketchum')
            ->missing('printCustomers'));
});

test('print selection includes all shop customer names beyond the current page and search', function () {
    $user = User::factory()->create();
    $team = $user->currentTeam;
    Customer::factory()->for($team)->count(21)->create(['name' => 'Brock']);
    $ash = Customer::factory()->for($team)->create(['name' => 'Ash']);
    Customer::factory()->create(['name' => 'Other Shop Customer']);

    $this->actingAs($user)
        ->get(route('customers.index', [$team, 'search' => 'Brock']))
        ->assertInertia(fn (Assert $page) => $page
            ->has('customers.data', 20)
            ->missing('printCustomers')
            ->reloadOnly('printCustomers', fn (Assert $reload) => $reload
                ->missing('customers')
                ->has('printCustomers', 22)
                ->where('printCustomers.0', ['id' => $ash->id, 'name' => 'Ash'])
                ->where('printCustomers.21.name', 'Brock')));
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

test('a customer created from intake returns to the submission with that customer selected', function () {
    $user = User::factory()->create();
    $team = $user->currentTeam;

    $response = $this->actingAs($user)->post(route('customers.store', $team), ['name' => 'Gary Oak', 'next' => 'submission']);

    $customer = $team->customers()->where('name', 'Gary Oak')->firstOrFail();
    $response->assertRedirect(route('submissions.create', [$team, 'customer' => $customer->id]));
});

test('customer phone and address are stored encrypted and still shown', function () {
    $user = User::factory()->create();
    $team = $user->currentTeam;

    $this->actingAs($user)
        ->post(route('customers.store', $team), [
            'name' => 'Gary Oak',
            'phone' => '555-0100',
            'address_line' => '1 Route 1',
            'address_city' => 'Pallet Town',
            'address_region' => 'Kanto',
            'address_postal_code' => '00001',
            'address_country' => 'JP',
        ])
        ->assertSessionHasNoErrors()
        ->assertRedirect();

    $customer = Customer::query()->where('name', 'Gary Oak')->firstOrFail();
    $stored = DB::table('customers')->where('id', $customer->id)->first();

    expect($stored->phone)->not->toBe('555-0100')
        ->and(Crypt::decryptString($stored->phone))->toBe('555-0100')
        ->and($stored->address_line)->not->toBe('1 Route 1')
        ->and(Crypt::decryptString($stored->address_line))->toBe('1 Route 1')
        ->and($stored->address_city)->not->toBe('Pallet Town')
        ->and(Crypt::decryptString($stored->address_city))->toBe('Pallet Town')
        ->and($stored->address_region)->not->toBe('Kanto')
        ->and(Crypt::decryptString($stored->address_region))->toBe('Kanto')
        ->and($stored->address_postal_code)->not->toBe('00001')
        ->and(Crypt::decryptString($stored->address_postal_code))->toBe('00001')
        ->and($stored->address_country)->not->toBe('JP')
        ->and(Crypt::decryptString($stored->address_country))->toBe('JP');

    expect($customer->phone)->toBe('555-0100')
        ->and($customer->address_line)->toBe('1 Route 1')
        ->and($customer->address_city)->toBe('Pallet Town')
        ->and($customer->address_region)->toBe('Kanto')
        ->and($customer->address_postal_code)->toBe('00001')
        ->and($customer->address_country)->toBe('JP');

    expect($customer->toArray())
        ->not->toHaveKey('phone')
        ->not->toHaveKey('address_line')
        ->not->toHaveKey('address_city')
        ->not->toHaveKey('address_region')
        ->not->toHaveKey('address_postal_code')
        ->not->toHaveKey('address_country');

    $this->actingAs($user)
        ->get(route('customers.show', [$team, $customer]))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('customer.phone', '555-0100')
            ->where('customer.address_line', '1 Route 1')
            ->where('customer.address_city', 'Pallet Town')
            ->where('customer.address_region', 'Kanto')
            ->where('customer.address_postal_code', '00001')
            ->where('customer.address_country', 'JP'));
});

test('null customer phone and address stay null', function () {
    $customer = Customer::factory()->create([
        'phone' => null,
        'address_line' => null,
        'address_city' => null,
        'address_region' => null,
        'address_postal_code' => null,
        'address_country' => null,
    ]);

    $stored = DB::table('customers')->where('id', $customer->id)->first();

    expect($stored->phone)->toBeNull()
        ->and($stored->address_line)->toBeNull()
        ->and($stored->address_city)->toBeNull()
        ->and($stored->address_region)->toBeNull()
        ->and($stored->address_postal_code)->toBeNull()
        ->and($stored->address_country)->toBeNull();

    expect($customer->phone)->toBeNull()
        ->and($customer->address_country)->toBeNull();
});

test('plaintext customer phone and address already stored are encrypted', function () {
    $customer = Customer::factory()->create([
        'phone' => null,
        'address_line' => null,
        'address_city' => null,
        'address_region' => null,
        'address_postal_code' => null,
        'address_country' => null,
    ]);

    DB::table('customers')->where('id', $customer->id)->update([
        'phone' => '555-0100',
        'address_line' => '1 Route 1',
        'address_city' => 'Pallet Town',
        'address_region' => 'Kanto',
        'address_postal_code' => '00001',
        'address_country' => 'JP',
    ]);

    Customer::encryptPlaintextContactDetails();

    $stored = DB::table('customers')->where('id', $customer->id)->first();

    expect($stored->phone)->not->toBe('555-0100')
        ->and(Crypt::decryptString($stored->phone))->toBe('555-0100')
        ->and(Crypt::decryptString($stored->address_line))->toBe('1 Route 1')
        ->and(Crypt::decryptString($stored->address_city))->toBe('Pallet Town')
        ->and(Crypt::decryptString($stored->address_region))->toBe('Kanto')
        ->and(Crypt::decryptString($stored->address_postal_code))->toBe('00001')
        ->and(Crypt::decryptString($stored->address_country))->toBe('JP');

    $customer->refresh();

    expect($customer->phone)->toBe('555-0100')
        ->and($customer->address_line)->toBe('1 Route 1')
        ->and($customer->address_country)->toBe('JP');
});

test('encrypting customer contact details leaves existing ciphertext unchanged', function () {
    $customer = Customer::factory()->create([
        'phone' => '555-0100',
        'address_line' => '1 Route 1',
        'address_city' => 'Pallet Town',
        'address_region' => 'Kanto',
        'address_postal_code' => '00001',
        'address_country' => 'JP',
    ]);

    $before = DB::table('customers')->where('id', $customer->id)->first();

    Customer::encryptPlaintextContactDetails();

    $after = DB::table('customers')->where('id', $customer->id)->first();

    expect($after->phone)->toBe($before->phone)
        ->and($after->address_line)->toBe($before->address_line)
        ->and($after->address_city)->toBe($before->address_city)
        ->and($after->address_region)->toBe($before->address_region)
        ->and($after->address_postal_code)->toBe($before->address_postal_code)
        ->and($after->address_country)->toBe($before->address_country);

    $customer->refresh();

    expect($customer->phone)->toBe('555-0100')
        ->and($customer->address_country)->toBe('JP');
});

test('encrypted customer phone and address can be restored to plaintext', function () {
    $customer = Customer::factory()->create([
        'phone' => '555-0100',
        'address_line' => '1 Route 1',
        'address_city' => 'Pallet Town',
        'address_region' => 'Kanto',
        'address_postal_code' => '00001',
        'address_country' => 'JP',
    ]);

    Customer::decryptStoredContactDetails();

    $stored = DB::table('customers')->where('id', $customer->id)->first();

    expect($stored->phone)->toBe('555-0100')
        ->and($stored->address_line)->toBe('1 Route 1')
        ->and($stored->address_city)->toBe('Pallet Town')
        ->and($stored->address_region)->toBe('Kanto')
        ->and($stored->address_postal_code)->toBe('00001')
        ->and($stored->address_country)->toBe('JP');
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
            ->has('submissions.data', 1));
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

test('customer history and invoice previews exclude mismatched shop records', function () {
    $user = User::factory()->create();
    $team = $user->currentTeam;
    $other = Team::factory()->create();
    $submission = Submission::factory()->for($team)->withWaiver()->create();
    $customer = $submission->customer;
    Submission::factory()->for($other)->for($customer)->create();
    ServiceWaiver::factory()->for($other)->for($customer)->signed()->create();

    $this->actingAs($user)->get(route('customers.index', $team))
        ->assertInertia(fn (Assert $page) => $page->where('customers.data.0.submissionsCount', 1));
    $this->get(route('customers.show', [$team, $customer]))
        ->assertInertia(fn (Assert $page) => $page
            ->has('submissions.data', 1)
            ->where('submissions.data.0.id', $submission->id)
            ->has('waivers', 1)
            ->where('waivers.0.isSigned', false)
            ->where('customer.hasSignedWaiver', false));
    $this->get(route('customers.communications.index', [$team, $customer]))
        ->assertInertia(fn (Assert $page) => $page
            ->has('submissions', 1)
            ->where('submissions.0.id', $submission->id));
});

test('a teammate can delete a customer', function () {
    $user = User::factory()->create();
    $customer = Customer::factory()->for($user->currentTeam)->create();
    $submission = Submission::factory()->for($user->currentTeam)->for($customer)->create();
    $payment = Payment::factory()->for($submission)->create();

    $this->actingAs($user)
        ->delete(route('customers.destroy', [$user->currentTeam, $customer]))
        ->assertRedirect(route('customers.index', $user->currentTeam));

    $this->assertModelMissing($customer);
    $this->assertModelMissing($submission);
    $this->assertModelMissing($payment);
});

test('deleting a customer preserves linked records owned by another shop', function (bool $foreignSubmission) {
    $user = User::factory()->create();
    $shop = $user->currentTeam;
    $otherShop = Team::factory()->create();
    $customer = Customer::factory()->for($shop)->create();
    $submission = Submission::factory()->for($foreignSubmission ? $otherShop : $shop)->for($customer)->create();
    $payment = $foreignSubmission ? null : Payment::factory()->for($otherShop)->for($submission)->create();

    $this->actingAs($user)->delete(route('customers.destroy', [$shop, $customer]))->assertConflict();

    $this->assertModelExists($customer);
    $this->assertModelExists($submission);
    if ($payment !== null) {
        $this->assertModelExists($payment);
    }
})->with(['foreign submission' => true, 'local submission with a foreign payment' => false]);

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

test('shops can keep adding customers a year after signing up', function () {
    $owner = User::factory()->create();
    $team = $owner->currentTeam;

    $this->travel(1)->years();

    $this->actingAs($owner)
        ->post(route('customers.store', $team), ['name' => 'New customer'])
        ->assertSessionHasNoErrors();

    $this->assertDatabaseHas('customers', ['team_id' => $team->id, 'name' => 'New customer']);
});
