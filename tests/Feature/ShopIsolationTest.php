<?php

use App\Enums\TeamRole;
use App\Models\BusinessSettings;
use App\Models\Customer;
use App\Models\Estimate;
use App\Models\ServiceWaiver;
use App\Models\Submission;
use App\Models\Team;
use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;

test('a member of two shops works only with records in the requested workspace', function () {
    $member = User::factory()->create();
    $first = $member->currentTeam;
    $second = Team::factory()->create();
    $second->members()->attach($member, ['role' => TeamRole::Member]);
    $firstCustomer = Customer::factory()->for($first)->create();
    $secondCustomer = Customer::factory()->for($second)->create();

    $this->actingAs($member)->get(route('customers.index', $second))
        ->assertOk()->assertInertia(fn (Assert $page) => $page
        ->where('currentTeam.id', $second->id)
        ->has('customers.data', 1)
        ->where('customers.data.0.id', $secondCustomer->team_number)
        ->where('customers.data.0.name', $secondCustomer->name));

    $firstOnly = Customer::factory()->for($first)->create();
    $this->delete(route('customers.destroy', [$second, $firstOnly]))->assertNotFound();
    $this->assertModelExists($firstOnly);
    $this->get(route('customers.show', [$second, $firstCustomer]))->assertInertia(fn (Assert $page) => $page->where('customer.name', $secondCustomer->name));
    $this->assertModelExists($firstCustomer);

    $this->post(route('customers.store', $second), [
        'name' => 'New intake',
        'team_id' => $first->id,
    ])->assertSessionHasNoErrors()->assertRedirect();

    $this->assertDatabaseHas('customers', ['name' => 'New intake', 'team_id' => $second->id]);
    $this->get(route('customers.index', $first))->assertOk()->assertInertia(fn (Assert $page) => $page
        ->where('currentTeam.id', $first->id)
        ->has('customers.data', 2));
});

test('loss of shop membership denies access before looking up a requested record', function () {
    $member = User::factory()->create();
    $shop = Team::factory()->create();
    $shop->members()->attach($member, ['role' => TeamRole::Member]);
    $customer = Customer::factory()->for($shop)->create();
    $existing = route('customers.show', [$shop, $customer]);

    $this->actingAs($member)->get($existing)->assertOk();
    $shop->members()->detach($member);

    $this->get($existing)->assertForbidden();
    $this->get(route('customers.show', [$shop, 0]))->assertForbidden();
    $this->get(route('customers.show', ['unknown-shop', $customer]))->assertForbidden();
});

test('deleting a shop withdraws its public listing and customer links', function () {
    $owner = User::factory()->create();
    $shop = Team::factory()->create();
    $shop->members()->attach($owner, ['role' => TeamRole::Owner]);
    $settings = BusinessSettings::factory()->for($shop)->listed()->create();
    $submission = Submission::factory()->for($shop)->create();
    $waiver = ServiceWaiver::factory()->forCustomer($submission->customer)->create();
    $estimate = Estimate::factory()->for($shop)->for($waiver, 'waiver')->sent()->create();
    $code = $waiver->ensurePackageCode();

    $this->actingAs($owner)->delete(route('teams.destroy', $shop), ['name' => $shop->name])
        ->assertRedirect(route('teams.index'));

    $this->get(route('directory.index'))->assertOk()->assertInertia(fn (Assert $page) => $page->has('shops.data', 0));
    $this->get(route('sitemap'))->assertOk()->assertDontSee(route('directory.show', $settings->store_slug));
    $this->get(route('directory.show', $settings->store_slug))->assertNotFound();
    $this->get($submission->portalUrl())->assertNotFound();
    $this->get($estimate->customerUrl())->assertNotFound();
    $this->post(route('estimate.respond', $estimate))->assertNotFound();
    $this->get($waiver->signedUrlFor('waiver.show'))->assertNotFound();
    $this->post($waiver->signedUrlFor('waiver.sign'))->assertNotFound();
    $this->get(route('packages.qr', $code))->assertNotFound();
    $this->get(route('packages.show', $code))->assertNotFound();
});

test('a portal cannot disclose a customer linked from a different shop', function () {
    $customer = Customer::factory()->create();
    $submission = Submission::factory()->for($customer)->create();

    $this->get($submission->portalUrl())->assertNotFound();
});

test('a stale shop selection cannot disclose a former shop in shared page data', function () {
    $user = User::factory()->create();
    $personal = $user->currentTeam;
    $former = Team::factory()->create();
    $former->members()->attach($user, ['role' => TeamRole::Member]);
    $user->switchTeam($former);
    $former->members()->detach($user);

    $this->actingAs($user->fresh())->get(route('profile.edit'))
        ->assertOk()->assertInertia(fn (Assert $page) => $page
        ->where('currentTeam.id', $personal->id)
        ->has('teams', 1)
        ->where('teams.0.id', $personal->id)
        ->missing('auth.user.current_team'));
});
