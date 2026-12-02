<?php

use App\Models\Estimate;
use App\Models\Inquiry;
use App\Models\ServiceWaiver;
use App\Models\User;
use App\Notifications\Estimates\EstimatePublished;
use App\Notifications\Inquiries\InquirySubmitted;
use App\Notifications\Waivers\ShippingInstructions;
use App\Notifications\Waivers\ShippingInstructionsSent;
use App\Notifications\Waivers\WaiverSigned;
use Illuminate\Notifications\ChannelManager;
use Illuminate\Notifications\SendQueuedNotifications;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;

test('queued inquiry and waiver notices reach only the current shop owner', function (bool $keepsMembership) {
    config(['cardsmithos.inquiries.enabled' => true]);
    Queue::fake([SendQueuedNotifications::class]);
    $owner = User::factory()->create();
    $team = $owner->currentTeam;
    $waiver = ServiceWaiver::factory()->for($team)->signed()->create();
    $inquiry = Inquiry::factory()->for($team)->create();

    $owner->notify(new InquirySubmitted($inquiry));
    $owner->notify(new WaiverSigned($waiver));
    $owner->notify(new ShippingInstructionsSent($waiver));

    if (! $keepsMembership) {
        $team->members()->detach($owner);
    }
    $jobs = Queue::pushed(SendQueuedNotifications::class);
    expect($jobs)->toHaveCount(3);
    $jobs->each(fn (SendQueuedNotifications $job) => $job->handle(app(ChannelManager::class)));

    $messages = Mail::mailer('array')->getSymfonyTransport()->messages();
    expect($messages->map(fn ($message) => $message->getOriginalMessage()->getTo()[0]->getAddress())->all())
        ->toBe($keepsMembership ? array_fill(0, 3, $owner->email) : []);
})->with(['still owns the shop' => true, 'removed before delivery' => false]);

test('queued estimate and shipping emails recheck the shop and customer address at delivery', function (string $change) {
    Queue::fake([SendQueuedNotifications::class]);
    $waiver = ServiceWaiver::factory()->signed()->create(['signer_email' => 'signer@example.org']);
    $waiver->ensurePackageCode();
    $estimate = Estimate::factory()->for($waiver, 'waiver')->sent()->create(['customer_email' => 'quote@example.org']);
    Notification::route('mail', $waiver->signer_email)->notify(new ShippingInstructions($waiver, 'Shop address'));
    Notification::route('mail', $estimate->customer_email)->notify(new EstimatePublished($estimate));

    if ($change === 'new contact addresses') {
        $waiver->update(['signer_email' => 'new-signer@example.org']);
        $estimate->update(['customer_email' => 'new-quote@example.org']);
    } elseif ($change === 'shop deleted') {
        $waiver->team->delete();
    }

    $jobs = Queue::pushed(SendQueuedNotifications::class);
    expect($jobs)->toHaveCount(2);
    $jobs->each(fn (SendQueuedNotifications $job) => $job->handle(app(ChannelManager::class)));

    $messages = Mail::mailer('array')->getSymfonyTransport()->messages();
    expect($messages->map(fn ($message) => $message->getOriginalMessage()->getTo()[0]->getAddress())->all())
        ->toBe($change === 'unchanged' ? ['signer@example.org', 'quote@example.org'] : []);
})->with(['unchanged', 'new contact addresses', 'shop deleted']);
