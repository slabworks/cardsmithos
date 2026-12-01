<?php

use App\Enums\CardStatus;
use App\Enums\SubmissionStatus;
use App\Jobs\SendCardTreatmentReminder;
use App\Models\Card;
use App\Models\CardTreatment;
use App\Models\Submission;
use App\Models\User;
use App\Notifications\Cards\TreatmentReminder;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;

test('the scheduler queues only due unsent active reminders', function () {
    $this->freezeTime();
    Queue::fake();
    $due = CardTreatment::factory()->due()->create();
    CardTreatment::factory()->create(['remind_at' => now()->addMinute()]);
    CardTreatment::factory()->create();
    CardTreatment::factory()->due()->ended()->create();
    CardTreatment::factory()->due()->create(['reminder_sent_at' => now()]);

    $this->artisan('cards:send-treatment-reminders')->assertSuccessful();

    Queue::assertPushed(SendCardTreatmentReminder::class, fn ($job) => $job->treatmentId === $due->id);
    Queue::assertPushed(SendCardTreatmentReminder::class, 1);
});

test('due reminders email their starter once without advancing treatment', function () {
    $this->freezeTime();
    Notification::fake();
    $user = User::factory()->create();
    $submission = Submission::factory()->for($user->currentTeam)->create();
    $card = Card::factory()->for($submission)->create(['status' => CardStatus::InProgress]);
    $treatment = CardTreatment::factory()->for($card)->due()->create(['user_id' => $user->id]);

    $this->artisan('cards:send-treatment-reminders')->assertSuccessful();
    $this->artisan('cards:send-treatment-reminders')->assertSuccessful();

    Notification::assertSentToTimes($user, TreatmentReminder::class, 1);
    Notification::assertSentTo($user, TreatmentReminder::class, function ($notification) use ($card, $user, $submission) {
        $mail = $notification->toMail($user);

        return str_contains($mail->subject, 'Humidifying timer finished')
            && str_contains($mail->subject, $card->name)
            && $mail->actionUrl === route('submissions.cards.edit', [$user->currentTeam, $submission, $card]).'#treatments';
    });
    expect($treatment->fresh()->reminder_sent_at)->not->toBeNull()
        ->and($treatment->fresh()->ended_at)->toBeNull();
    expect($card->fresh()->status)->toBe(CardStatus::InProgress);
});

test('queued reminders recheck changes before sending', function (string $change) {
    $this->freezeTime();
    Notification::fake();
    $user = User::factory()->create();
    $submission = Submission::factory()->for($user->currentTeam)->create();
    $card = Card::factory()->for($submission)->create(['status' => CardStatus::InProgress]);
    $treatment = CardTreatment::factory()->for($card)->due()->create(['user_id' => $user->id]);
    $job = new SendCardTreatmentReminder($treatment->id, $treatment->remind_at->toISOString());

    match ($change) {
        'ended' => $treatment->update(['ended_at' => now()]),
        'cancelled' => $treatment->update(['remind_at' => null]),
        'rescheduled' => $treatment->update(['remind_at' => now()->addHour()]),
        'sent' => $treatment->update(['reminder_sent_at' => now()]),
        'deleted' => $card->delete(),
        'closed' => $card->update(['status' => CardStatus::Complete]),
        'recipient_deleted' => $treatment->update(['user_id' => null]),
        'different_shop' => $treatment->update(['user_id' => User::factory()->create()->id]),
        'shop_deleted' => $submission->team->delete(),
        'submission_complete' => $submission->update(['status' => SubmissionStatus::Complete]),
        'submission_cancelled' => $submission->update(['status' => SubmissionStatus::Cancelled]),
    };
    $job->handle();
    Notification::assertNothingSent();
})->with(['ended', 'cancelled', 'rescheduled', 'sent', 'deleted', 'closed', 'recipient_deleted', 'different_shop', 'shop_deleted', 'submission_complete', 'submission_cancelled']);

test('future reminders do not send even if a job runs early', function () {
    $this->freezeTime();
    Notification::fake();
    $treatment = CardTreatment::factory()->create(['remind_at' => now()->addHour()]);
    (new SendCardTreatmentReminder($treatment->id, $treatment->remind_at->toISOString()))->handle();
    Notification::assertNothingSent();
    expect($treatment->fresh()->reminder_sent_at)->toBeNull();
});

test('rescheduling a sent timer permits a new email only at the new time', function () {
    $this->freezeTime();
    Notification::fake();
    $user = User::factory()->create();
    $submission = Submission::factory()->for($user->currentTeam)->create();
    $card = Card::factory()->for($submission)->create(['status' => CardStatus::InProgress]);
    $treatment = CardTreatment::factory()->for($card)->due()->create(['user_id' => $user->id]);
    $this->artisan('cards:send-treatment-reminders')->assertSuccessful();
    $this->actingAs($user)->patch(route('submissions.cards.treatments.update', [$user->currentTeam, $submission, $card, $treatment]), ['action' => 'reschedule', 'reminder_minutes' => 90])->assertSessionHasNoErrors();
    $this->artisan('cards:send-treatment-reminders')->assertSuccessful();
    Notification::assertSentToTimes($user, TreatmentReminder::class, 1);
    $this->travel(90)->minutes();
    $this->artisan('cards:send-treatment-reminders')->assertSuccessful();
    Notification::assertSentToTimes($user, TreatmentReminder::class, 2);
});

test('a failed email remains eligible for retry', function () {
    $this->freezeTime();
    $user = User::factory()->create();
    $submission = Submission::factory()->for($user->currentTeam)->create();
    $card = Card::factory()->for($submission)->create(['status' => CardStatus::InProgress]);
    $treatment = CardTreatment::factory()->for($card)->due()->create(['user_id' => $user->id]);
    $job = new SendCardTreatmentReminder($treatment->id, $treatment->remind_at->toISOString());
    Notification::shouldReceive('send')->once()->andThrow(new RuntimeException('Mail provider unavailable'));

    expect(fn () => $job->handle())->toThrow(RuntimeException::class, 'Mail provider unavailable');
    expect($treatment->fresh()->reminder_sent_at)->toBeNull();

    Notification::fake();
    $job->handle();
    Notification::assertSentToTimes($user, TreatmentReminder::class, 1);
    expect($treatment->fresh()->reminder_sent_at)->not->toBeNull();
});
