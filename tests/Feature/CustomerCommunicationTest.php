<?php

use App\Models\BusinessSettings;
use App\Models\Card;
use App\Models\Customer;
use App\Models\Submission;
use App\Models\User;
use App\Notifications\Customers\CustomerCommunication;
use Illuminate\Notifications\ChannelManager;
use Illuminate\Notifications\SendQueuedNotifications;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Inertia\Testing\AssertableInertia as Assert;

test('the communication portal lists only the customer submissions', function () {
    $user = User::factory()->create();
    $submission = Submission::factory()->for($user->currentTeam)->create();
    Submission::factory()->for($user->currentTeam)->create();

    $this->actingAs($user)->get(route('customers.communications.index', [$user->currentTeam, $submission->customer]))
        ->assertInertia(fn (Assert $page) => $page->component('customers/communications')->has('submissions', 1)->where('submissions.0.id', $submission->id));
});

test('ready emails are queued to the customer with a portal link and sender contact', function (string $type, string $content) {
    $user = User::factory()->create();
    $submission = Submission::factory()->for($user->currentTeam)->create();
    Notification::fake();

    $this->actingAs($user)->post(route('customers.communications.store', [$user->currentTeam, $submission->customer]), ['submission_id' => $submission->id, 'type' => $type])
        ->assertSessionHasNoErrors()->assertRedirect();

    Notification::assertSentOnDemand(CustomerCommunication::class, function ($notification, $channels, $notifiable) use ($submission, $user, $content) {
        $mail = $notification->toMail($notifiable);
        expect($mail->actionUrl)->toBe($submission->portalUrl());
        expect($mail->replyTo[0][0])->toBe($user->email);
        expect(implode(' ', $mail->introLines))->toContain($content);
        expect($notifiable->routes['mail'])->toBe($submission->customer->email);

        return true;
    });
})->with([
    ['received', 'in the queue'],
    ['progress', 'latest updates and photos'],
    ['finished', 'Your cards are finished!'],
]);

test('a return tracking email includes the recorded shipment number and the submission portal', function () {
    Notification::fake();
    $user = User::factory()->create();
    $team = $user->currentTeam;
    $submission = Submission::factory()->for($team)->create();
    $shipment = $submission->shipments()->create(['direction' => 'outbound', 'shipped_at' => today(), 'tracking_number' => 'TRACK123']);
    $submission->shipments()->create(['direction' => 'outbound', 'shipped_at' => today()->addDay()]);

    $this->actingAs($user)->get(route('submissions.show', [$team, $submission]))
        ->assertInertia(fn (Assert $page) => $page
            ->where('shipments.0.hasShipped', false)
            ->where('shipments.1.hasShipped', true)
            ->where('shipments.1.tracking_number', $shipment->tracking_number));
    $this->post(route('customers.communications.store', [$team, $submission->customer]), [
        'submission_id' => $submission->id,
        'type' => 'shipped',
        'tracking_number' => $shipment->tracking_number,
    ])->assertSessionHasNoErrors();

    Notification::assertSentOnDemand(CustomerCommunication::class, function ($notification, $channels, $notifiable) use ($submission) {
        expect($notification->toMail($notifiable)->actionUrl)->toBe($submission->portalUrl())
            ->and(implode(' ', $notification->lines))->toContain('TRACK123')
            ->and($notifiable->routes['mail'])->toBe($submission->customer->email);

        return true;
    });
});

test('estimated invoices account for fees shipping tax and payments', function () {
    $user = User::factory()->create();
    BusinessSettings::factory()->for($user->currentTeam)->withTax(10)->create(['currency' => 'CAD']);
    $submission = Submission::factory()->for($user->currentTeam)->create();
    Card::factory()->for($submission)->manualFee(100)->create();
    Card::factory()->for($submission)->create(['estimated_fee' => null]);
    $submission->shipments()->create(['direction' => 'outbound', 'amount' => 20]);
    $submission->payments()->create(['amount' => 50, 'paid_at' => now(), 'method' => 'cash']);
    Notification::fake();

    $this->actingAs($user)->post(route('customers.communications.store', [$user->currentTeam, $submission->customer]), ['submission_id' => $submission->id, 'type' => 'invoice', 'additional_fees' => 5, 'shipping_needed' => 15])
        ->assertSessionHasNoErrors()->assertRedirect();

    Notification::assertSentOnDemand(CustomerCommunication::class, function ($notification) {
        expect($notification->lines)->toContain('Estimated total: CAD 150.50', 'Payments received: CAD 50.00', 'Estimated balance due: CAD 100.50', 'Some cards do not yet have an estimated fee. Their fees are not included.');

        return true;
    });
});

test('queued customer mail is withheld when its recipient or portal becomes stale', function (string $change) {
    Queue::fake();
    $user = User::factory()->create();
    $team = $user->currentTeam;
    $submission = Submission::factory()->for($team)->create();
    $customer = $submission->customer;

    $this->actingAs($user)->post(route('customers.communications.store', [$team, $customer]), [
        'type' => 'invoice',
        'submission_id' => $submission->id,
    ])->assertSessionHasNoErrors()->assertRedirect();

    match ($change) {
        'corrected email' => $customer->update(['email' => 'corrected@example.com']),
        'revoked portal' => $submission->regeneratePortalToken(),
        'deleted shop' => $team->delete(),
    };
    Queue::pushed(SendQueuedNotifications::class)->sole()->handle(app(ChannelManager::class));

    expect(Mail::mailer('array')->getSymfonyTransport()->messages())->toBeEmpty();
})->with(['corrected email', 'revoked portal', 'deleted shop']);

test('communications reject invalid input without sending', function () {
    $user = User::factory()->create();
    $customer = Customer::factory()->for($user->currentTeam)->create();
    Notification::fake();

    $this->actingAs($user)->post(route('customers.communications.store', [$user->currentTeam, $customer]), ['type' => 'unknown', 'additional_fees' => -1, 'shipping_needed' => -1])
        ->assertSessionHasErrors(['type', 'submission_id', 'additional_fees', 'shipping_needed']);

    Notification::assertNothingSent();
});

test('communications require a customer email', function () {
    $user = User::factory()->create();
    $customer = Customer::factory()->for($user->currentTeam)->create(['email' => null]);
    $submission = Submission::factory()->for($user->currentTeam)->for($customer)->create();
    Notification::fake();

    $this->actingAs($user)->post(route('customers.communications.store', [$user->currentTeam, $customer]), ['type' => 'received', 'submission_id' => $submission->id])->assertSessionHasErrors('email');

    Notification::assertNothingSent();
});

test('communications cannot target a different customer submission', function () {
    $user = User::factory()->create();
    $customer = Customer::factory()->for($user->currentTeam)->create();
    $other = Submission::factory()->for($user->currentTeam)->create();
    Notification::fake();

    $this->actingAs($user)->post(route('customers.communications.store', [$user->currentTeam, $customer]), ['type' => 'progress', 'submission_id' => $other->id])->assertNotFound();

    Notification::assertNothingSent();
});

test('communications cannot access another team customer', function () {
    $user = User::factory()->create();
    $customer = Customer::factory()->create();
    Notification::fake();

    $this->actingAs($user)->get(route('customers.communications.index', [$user->currentTeam, $customer]))->assertNotFound();
    $this->post(route('customers.communications.store', [$user->currentTeam, $customer]), ['type' => 'received', 'submission_id' => 1])->assertNotFound();

    Notification::assertNothingSent();
});

test('guests cannot use communications', function () {
    $customer = Customer::factory()->create();

    $this->get(route('customers.communications.index', [$customer->team, $customer]))->assertRedirect(route('login'));
    $this->post(route('customers.communications.store', [$customer->team, $customer]))->assertRedirect(route('login'));
});

test('invoice previews calculate each submission separately including credits', function () {
    $user = User::factory()->create();
    BusinessSettings::factory()->for($user->currentTeam)->withTax(10)->create(['currency' => 'CAD']);
    $customer = Customer::factory()->for($user->currentTeam)->create();
    $first = Submission::factory()->for($user->currentTeam)->for($customer)->create();
    $second = Submission::factory()->for($user->currentTeam)->for($customer)->create();
    Card::factory()->for($first)->manualFee(100)->create();
    Card::factory()->for($first)->create(['estimated_fee' => null]);
    $first->shipments()->create(['direction' => 'outbound', 'amount' => 20]);
    $first->payments()->create(['amount' => 50, 'paid_at' => now(), 'method' => 'cash']);
    Card::factory()->for($second)->manualFee(10)->create();
    $second->payments()->create(['amount' => 20, 'paid_at' => now(), 'method' => 'cash']);

    $this->actingAs($user)->get(route('customers.communications.index', [$user->currentTeam, $customer]))
        ->assertInertia(fn (Assert $page) => $page
            ->has('submissions', 2)
            ->where('submissions', function ($submissions) use ($first, $second) {
                $rows = collect($submissions)->keyBy('id');
                expect($rows[$first->id]['invoice'])->toMatchArray([
                    'currency' => 'CAD', 'fees' => 100, 'shipping' => 20, 'paid' => 50,
                    'taxRate' => 10, 'tax' => 10, 'total' => 130, 'balance' => 80, 'credit' => 0, 'unpricedCards' => 1,
                ]);
                expect($rows[$second->id]['invoice'])->toMatchArray([
                    'fees' => 10, 'shipping' => 0, 'paid' => 20, 'total' => 11, 'balance' => 0, 'credit' => 9,
                ]);

                return true;
            }));
});

test('package shipped emails include the provided tracking number and contact', function () {
    $user = User::factory()->create();
    $submission = Submission::factory()->for($user->currentTeam)->create();
    Notification::fake();

    $this->actingAs($user)->post(route('customers.communications.store', [$user->currentTeam, $submission->customer]), [
        'submission_id' => $submission->id, 'type' => 'shipped', 'tracking_number' => 'CA123456789',
    ])->assertSessionHasNoErrors()->assertRedirect();

    Notification::assertSentOnDemand(CustomerCommunication::class, function ($notification, $channels, $notifiable) use ($user) {
        $mail = $notification->toMail($notifiable);
        expect($mail->subject)->toBe('Your package has been shipped');
        expect(implode(' ', $mail->introLines))->toContain('CA123456789', $user->name, $user->email);

        return true;
    });
});

test('package shipped emails require a tracking number', function () {
    $user = User::factory()->create();
    $submission = Submission::factory()->for($user->currentTeam)->create();
    Notification::fake();

    $this->actingAs($user)->post(route('customers.communications.store', [$user->currentTeam, $submission->customer]), [
        'submission_id' => $submission->id, 'type' => 'shipped',
    ])->assertSessionHasErrors('tracking_number');

    Notification::assertNothingSent();
});
