<?php

use App\Models\ServiceWaiver;
use App\Models\Submission;
use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;

function signedWaiverUrl(ServiceWaiver $waiver, string $route = 'waiver.show'): string
{
    return $waiver->signedUrlFor($route);
}

test('a customer can open the waiver from its signed link without logging in', function () {
    $submission = Submission::factory()->withWaiver()->create();
    $submission->team->businessSettings()->create(['company_name' => 'Slabworks']);

    $this->get(signedWaiverUrl($submission->waiver))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('waiver/show')
            ->where('waiver.isSigned', false)
            ->where('shop.name', 'Slabworks')
            ->where('customer.name', $submission->customer->name)
            ->where('signUrl', fn (string $url) => str_contains($url, '/sign?') && str_contains($url, 'signature=')));
});

test('an unsigned waiver link is rejected', function () {
    $submission = Submission::factory()->withWaiver()->create();

    $this->get(route('waiver.show', $submission->waiver))->assertForbidden();
});

test('a customer can sign the waiver and the signature details are stored', function () {
    $submission = Submission::factory()->withWaiver()->create();
    $waiver = $submission->waiver;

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
        ->and($submission->fresh()->hasSignedWaiver())->toBeTrue();
});

test('signing requires name, email, and agreement', function () {
    $submission = Submission::factory()->withWaiver()->create();

    $this->post(signedWaiverUrl($submission->waiver, 'waiver.sign'), [
        'signer_name' => '',
        'signer_email' => 'nope',
        'agreed' => false,
    ])->assertSessionHasErrors(['signer_name', 'signer_email', 'agreed']);

    expect($submission->waiver->fresh()->isSigned())->toBeFalse();
});

test('a waiver cannot be signed twice', function () {
    $submission = Submission::factory()->withSignedWaiver()->create();
    $waiver = $submission->waiver;
    $originalSigner = $waiver->signer_name;

    $this->post(signedWaiverUrl($waiver, 'waiver.sign'), [
        'signer_name' => 'Someone Else',
        'signer_email' => 'else@example.com',
        'agreed' => true,
    ])->assertStatus(410);

    expect($waiver->fresh()->signer_name)->toBe($originalSigner);
});

test('an expired waiver link no longer works', function () {
    $submission = Submission::factory()->create();
    $waiver = ServiceWaiver::factory()->expired()->for($submission)->create(['team_id' => $submission->team_id]);

    $this->get(signedWaiverUrl($waiver))->assertForbidden();
});

test('a teammate can renew an unsigned waiver link', function () {
    $user = User::factory()->create();
    $submission = Submission::factory()->for($user->currentTeam)->create();
    $waiver = ServiceWaiver::factory()->expired()->for($submission)->create(['team_id' => $submission->team_id]);

    $this->actingAs($user)
        ->from(route('submissions.show', [$user->currentTeam, $submission]))
        ->post(route('submissions.waiver.renew', [$user->currentTeam, $submission]))
        ->assertRedirect(route('submissions.show', [$user->currentTeam, $submission]));

    $waiver->refresh();

    expect($waiver->isExpired())->toBeFalse()
        ->and($waiver->signingUrl())->not->toBeNull();
});

test('a signed waiver cannot be renewed', function () {
    $user = User::factory()->create();
    $submission = Submission::factory()->for($user->currentTeam)->withSignedWaiver()->create();
    $originalExpiry = $submission->waiver->expires_at;

    $this->actingAs($user)
        ->post(route('submissions.waiver.renew', [$user->currentTeam, $submission]))
        ->assertRedirect();

    expect($submission->waiver->fresh()->expires_at->equalTo($originalExpiry))->toBeTrue();
});

test('the signing url is hidden once signed', function () {
    $submission = Submission::factory()->withSignedWaiver()->create();

    expect($submission->waiver->signingUrl())->toBeNull();
});
