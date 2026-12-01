<?php

use App\Enums\TeamRole;
use App\Models\ServiceWaiver;
use App\Models\User;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia as Assert;

test('a shop member can edit its waiver and restore the standard wording', function () {
    $team = User::factory()->create()->currentTeam;
    $member = User::factory()->create();
    $personalShop = $member->currentTeam;
    $personalShop->settings()->update(['waiver_agreement_text' => 'Personal shop terms']);
    $team->members()->attach($member, ['role' => TeamRole::Member->value]);
    $standard = config('cardsmithos.waiver.agreement_text');
    $custom = "Our repair agreement\n\nWe will confirm the work before starting.";
    $edit = route('shop.waiver.edit', $team);
    $update = route('shop.waiver.update', $team);

    $this->actingAs($member)->get($edit)->assertOk()->assertInertia(fn (Assert $page) => $page
        ->component('shop/waiver')->where('agreementText', $standard)->where('defaultAgreementText', $standard));
    $this->patch($update, ['waiver_agreement_text' => $custom])
        ->assertRedirect(route('shop.edit', $team))->assertSessionHasNoErrors();
    $this->get($edit)->assertInertia(fn (Assert $page) => $page->where('agreementText', $custom));

    $this->patch($update, ['waiver_agreement_text' => str_replace("\n", "\r\n", $standard)])
        ->assertRedirect(route('shop.edit', $team))->assertSessionHasNoErrors();
    $this->assertDatabaseHas('business_settings', ['team_id' => $team->id, 'waiver_agreement_text' => null]);
    $this->post(route('waivers.store', $team))->assertSessionHasNoErrors()->assertRedirect();
    expect($team->serviceWaivers()->sole()->agreement_text)->toBe($standard);

    $this->post(route('waivers.store', $personalShop))->assertSessionHasNoErrors()->assertRedirect();
    expect($personalShop->serviceWaivers()->sole()->agreement_text)->toBe('Personal shop terms');
});

test('a shop can save a 50000-character waiver submitted with browser line endings', function () {
    $owner = User::factory()->create();
    $team = $owner->currentTeam;
    $wording = str_repeat('x', 49998)."\ny";

    $this->actingAs($owner)->patch(route('shop.waiver.update', $team), [
        'waiver_agreement_text' => str_replace("\n", "\r\n", $wording),
    ])->assertSessionHasNoErrors()->assertRedirect(route('shop.edit', $team));

    expect($team->settings()->sole()->waiver_agreement_text)->toBe($wording);
});

test('a rejected waiver edit keeps the saved wording', function (mixed $invalid) {
    $owner = User::factory()->create();
    $team = $owner->currentTeam;
    $team->settings()->update(['waiver_agreement_text' => 'Current terms']);

    $this->actingAs($owner)
        ->from(route('shop.waiver.edit', $team))
        ->patch(route('shop.waiver.update', $team), ['waiver_agreement_text' => $invalid])
        ->assertRedirect(route('shop.waiver.edit', $team))
        ->assertSessionHasErrors('waiver_agreement_text');

    $this->assertDatabaseHas('business_settings', ['team_id' => $team->id, 'waiver_agreement_text' => 'Current terms']);
})->with([
    'blank' => [" \n "],
    'not text' => [['terms']],
    'over 50000 characters' => [str_repeat('x', 50001)],
]);

test('only members of the requested shop can open and save its waiver editor', function () {
    $team = User::factory()->create()->currentTeam;
    $team->settings()->update(['waiver_agreement_text' => 'Private shop wording']);
    $edit = route('shop.waiver.edit', $team);
    $update = route('shop.waiver.update', $team);
    $input = ['waiver_agreement_text' => 'Replacement wording'];

    $this->get($edit)->assertRedirect(route('login'));
    $this->patch($update, $input)->assertRedirect(route('login'));
    $this->actingAs(User::factory()->create())->get($edit)->assertForbidden();
    $this->patch($update, $input)->assertForbidden();

    $this->assertDatabaseHas('business_settings', ['team_id' => $team->id, 'waiver_agreement_text' => 'Private shop wording']);
});

test('a customer signs the issued wording even after the shop changes its terms and renews the link', function () {
    Notification::fake();
    $owner = User::factory()->create();
    $team = $owner->currentTeam;
    $team->settings()->update(['waiver_agreement_text' => 'Original shop terms']);
    $this->actingAs($owner)->post(route('waivers.store', $team))->assertSessionHasNoErrors()->assertRedirect();
    $issued = $team->serviceWaivers()->sole();
    $this->get($issued->signingUrl())->assertInertia(fn (Assert $page) => $page->where('waiver.agreementText', 'Original shop terms'));

    $this->patch(route('shop.waiver.update', $team), ['waiver_agreement_text' => 'Revised shop terms'])->assertSessionHasNoErrors();
    $this->travelTo($issued->expires_at->copy()->addDay());
    $this->post(route('waivers.renew', [$team, $issued]))->assertRedirect();
    $issued->refresh();
    $this->post(route('waivers.store', $team))->assertSessionHasNoErrors()->assertRedirect();
    $next = $team->serviceWaivers()->whereKeyNot($issued->id)->sole();
    $this->get($next->signingUrl())->assertInertia(fn (Assert $page) => $page->where('waiver.agreementText', 'Revised shop terms'));

    auth()->logout();
    $this->get($issued->signingUrl())->assertOk()->assertInertia(fn (Assert $page) => $page->where('waiver.agreementText', 'Original shop terms'));
    $this->post($issued->signedUrlFor('waiver.sign'), [
        'signer_name' => 'Ash Ketchum',
        'signer_email' => 'ash@example.com',
        'agreed' => true,
        'agreement_text' => 'Browser supplied terms',
    ])->assertSessionHasNoErrors()->assertRedirect($issued->signedUrlFor('waiver.show'));
    $this->actingAs($owner)->patch(route('shop.waiver.update', $team), ['waiver_agreement_text' => 'Later shop terms'])
        ->assertSessionHasNoErrors();
    auth()->logout();
    $this->get($issued->signedUrlFor('waiver.show'))->assertInertia(fn (Assert $page) => $page
        ->where('waiver.isSigned', true)->where('waiver.agreementText', 'Original shop terms'));
});

test('an older unsigned waiver keeps the standard wording when its shop starts using custom terms', function () {
    Notification::fake();
    $waiver = ServiceWaiver::factory()->create(['agreement_text' => null]);
    $waiver->team->settings()->update(['waiver_agreement_text' => 'New shop terms']);
    $standard = config('cardsmithos.waiver.agreement_text');

    $this->get($waiver->signingUrl())->assertOk()->assertInertia(fn (Assert $page) => $page->where('waiver.agreementText', $standard));
    $this->post($waiver->signedUrlFor('waiver.sign'), [
        'signer_name' => 'Ash Ketchum', 'signer_email' => 'ash@example.com', 'agreed' => true,
    ])->assertSessionHasNoErrors()->assertRedirect();

    expect($waiver->refresh()->agreement_text)->toBe($standard);
});
