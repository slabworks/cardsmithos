<?php

use App\Enums\EstimateStatus;
use App\Models\BusinessSettings;
use App\Models\Customer;
use App\Models\Estimate;
use App\Models\EstimateItem;
use App\Models\ServiceWaiver;
use App\Models\Submission;
use App\Models\User;
use App\Notifications\Waivers\WaiverSigningLink;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia as Assert;

test('staff can email the prepared signing link to the recorded customer on behalf of the shop', function (?string $contactEmail) {
    $owner = User::factory()->create();
    $team = $owner->currentTeam;
    BusinessSettings::factory()->for($team)->create([
        'company_name' => 'Press & Restore', 'contact_email' => $contactEmail,
    ]);
    $estimate = preparedEstimateForWaiverEmail($owner);
    $signingUrl = $estimate->waiver->signingUrl();

    $this->actingAs($owner)->post(route('estimates.waiver.send', [$team, $estimate]), [
        'customer_email' => 'other@example.org', 'signing_url' => 'https://example.org/other',
    ])->assertRedirect()->assertSessionHasNoErrors();

    $message = Mail::mailer('array')->getSymfonyTransport()->messages()->sole()->getOriginalMessage();
    expect($message->getTo())->toHaveCount(1);
    expect($message->getTo()[0]->getAddress())->toBe('alex@example.com');
    expect($message->getFrom()[0]->getAddress())->toBe(config('mail.from.address'));
    expect($message->getFrom()[0]->getName())->toContain('Press & Restore');
    expect($message->getReplyTo()[0]->getAddress())->toBe($contactEmail ?? $owner->email);
    expect($message->getTextBody())->toContain('Alex Morgan', $signingUrl);

    auth()->logout();
    $this->get($signingUrl)->assertInertia(fn (Assert $page) => $page
        ->where('estimateContact.email', 'alex@example.com')
        ->where('suggestedCards.0.name', 'Heracross'));
})->with(['shop contact' => 'shop@example.com', 'shop owner fallback' => [null]]);

test('a shop cannot email an ineligible waiver from submission intake', function (string $reason) {
    Notification::fake();
    $owner = User::factory()->create();
    $estimate = preparedEstimateForWaiverEmail($owner);

    match ($reason) {
        'unprepared' => $estimate->update(['service_waiver_id' => null]),
        'awaiting response' => $estimate->update(['status' => EstimateStatus::Sent]),
        'all declined' => $estimate->items()->update(['decision' => 'declined']),
        'signed' => $estimate->waiver->update(['signed_at' => now()]),
        'expired' => $estimate->waiver->update(['expires_at' => now()->subMinute()]),
        'different customer email' => $estimate->waiver->customer->update(['email' => 'other@example.com']),
        'foreign waiver' => $estimate->update(['service_waiver_id' => ServiceWaiver::factory()->create()->id]),
        'submission started' => Submission::factory()->for($estimate->team)->for($estimate)->for($estimate->waiver->customer)->create(),
    };

    $this->actingAs($owner)->post(route('estimates.waiver.send', [$owner->currentTeam, $estimate]))
        ->assertSessionHasErrors();

    Notification::assertNothingSent();
})->with(['unprepared', 'awaiting response', 'all declined', 'signed', 'expired', 'different customer email', 'foreign waiver', 'submission started']);

test('another shop cannot email a waiver through a foreign estimate', function () {
    Notification::fake();
    $estimate = preparedEstimateForWaiverEmail(User::factory()->create());
    $outsider = User::factory()->create();

    $this->actingAs($outsider)->post(route('estimates.waiver.send', [$outsider->currentTeam, $estimate]))->assertNotFound();

    Notification::assertNothingSent();
});

test('queued waiver mail is skipped if the link or intended recipient changes before delivery', function (string $change) {
    $estimate = preparedEstimateForWaiverEmail(User::factory()->create());
    $waiver = $estimate->waiver;
    $notification = new WaiverSigningLink($estimate, $waiver);
    $recipient = Notification::route('mail', $estimate->customer_email);

    if ($change === 'waiver replaced') {
        $replacement = ServiceWaiver::factory()->forCustomer($waiver->customer)->create();
        $estimate->update(['service_waiver_id' => $replacement->id]);
    } else {
        $waiver->customer->update(['email' => 'new@example.com']);
        $estimate->update(['customer_email' => 'new@example.com']);
    }

    $recipient->notifyNow($notification);

    expect(Mail::mailer('array')->getSymfonyTransport()->messages())->toBeEmpty();
})->with(['waiver replaced', 'recipient changed']);

function preparedEstimateForWaiverEmail(User $owner): Estimate
{
    $team = $owner->currentTeam;
    $customer = Customer::factory()->for($team)->create(['email' => 'alex@example.com']);
    $waiver = ServiceWaiver::factory()->forCustomer($customer)->create();
    $estimate = Estimate::factory()->for($team)->for($waiver, 'waiver')->responded()->create([
        'customer_email' => $customer->email, 'customer_name' => '@alex', 'signer_name' => 'Alex Morgan',
    ]);
    EstimateItem::factory()->for($estimate)->create(['name' => 'Heracross', 'decision' => 'approved']);

    return $estimate;
}
