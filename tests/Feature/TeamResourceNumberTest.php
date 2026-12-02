<?php

use App\Models\Card;
use App\Models\Customer;
use App\Models\ServiceWaiver;
use App\Models\Submission;
use App\Models\User;

test('identical waiver numbers resolve through the shop and signed customer links remain distinct', function () {
    $alice = User::factory()->create();
    $bob = User::factory()->create();
    $first = ServiceWaiver::factory()->for($alice->currentTeam)->create();
    $second = ServiceWaiver::factory()->for($bob->currentTeam)->create();

    expect($first->team_number)->toBe(1)->and($second->team_number)->toBe(1);
    $this->actingAs($bob)->get("/{$bob->currentTeam->slug}/waivers/1")->assertOk()
        ->assertInertia(fn ($page) => $page->where('waiver.id', 1)->where('waiver.signingUrl', $second->signingUrl()));
    $this->get("/{$alice->currentTeam->slug}/waivers/1")->assertForbidden();
    expect($second->signingUrl())->not->toBe($first->signingUrl());
    $this->get($second->signingUrl())->assertOk()->assertInertia(fn ($page) => $page->where('shop.name', $bob->currentTeam->name));

    $second->delete();
    expect(ServiceWaiver::factory()->for($bob->currentTeam)->create()->team_number)->toBe(2)
        ->and(Customer::factory()->for($bob->currentTeam)->create()->team_number)->toBe(1);
    $this->get("/{$bob->currentTeam->slug}/waivers/1")->assertNotFound();
});

test('a form using a shared customer number creates a submission for the requested shop', function () {
    $alice = User::factory()->create();
    $bob = User::factory()->create();
    $first = Customer::factory()->for($alice->currentTeam)->create();
    $second = Customer::factory()->for($bob->currentTeam)->create();

    expect($first->team_number)->toBe($second->team_number);
    $this->actingAs($bob)->post(route('submissions.store', $bob->currentTeam), ['customer_id' => 1])
        ->assertSessionHasNoErrors()->assertRedirect("/{$bob->currentTeam->slug}/submissions/1");
    expect($bob->currentTeam->submissions()->sole()->customer_id)->toBe($second->id);
});

test('existing records are numbered by creation date within their own shop and subsequent inserts continue the sequence', function () {
    $owner = User::factory()->create();
    $shop = $owner->currentTeam;
    $later = ServiceWaiver::factory()->for($shop)->create(['created_at' => now()]);
    $other = ServiceWaiver::factory()->create();
    $earlier = ServiceWaiver::factory()->for($shop)->create(['created_at' => now()->subDay()]);
    $submission = Submission::factory()->for($shop)->create();
    $card = Card::factory()->for($submission)->create();
    $migration = require database_path('migrations/2026_12_02_044236_add_team_numbers_to_shop_resources.php');
    $migration->down();
    $migration->up();

    expect($earlier->refresh()->team_number)->toBe(1)
        ->and($other->refresh()->team_number)->toBe(1)
        ->and($later->refresh()->team_number)->toBe(2)
        ->and($card->refresh()->team_id)->toBe($shop->id)
        ->and($card->team_number)->toBe(1)
        ->and(ServiceWaiver::factory()->for($shop)->create()->team_number)->toBe(3);
});
