<?php

use App\Enums\CardStatus;
use App\Enums\SubmissionStatus;
use App\Enums\TreatmentStage;
use App\Models\Card;
use App\Models\CardTreatment;
use App\Models\Submission;
use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;

test('a teammate can start each treatment with an optional precise reminder', function (string $stage, ?int $minutes) {
    $this->freezeTime();
    $user = User::factory()->create();
    $submission = Submission::factory()->for($user->currentTeam)->withSignedWaiver()->create();
    $card = Card::factory()->for($submission)->create(['restoration_time' => 600]);

    $this->actingAs($user)->post(route('submissions.cards.treatments.store', [$user->currentTeam, $submission, $card]), [
        'stage' => $stage, 'reminder_minutes' => $minutes, 'notes' => 'Check the top edge.',
    ])->assertSessionHasNoErrors()->assertRedirect();

    $treatment = $card->treatments()->sole();
    expect($treatment->stage->value)->toBe($stage)
        ->and($treatment->user_id)->toBe($user->id)
        ->and($treatment->notes)->toBe('Check the top edge.')
        ->and($treatment->ended_at)->toBeNull();
    expect($treatment->remind_at?->timestamp)->toBe($minutes === null ? null : now()->timestamp + $minutes * 60);
    expect($card->fresh()->status)->toBe(CardStatus::InProgress)
        ->and($card->fresh()->restoration_time)->toBe(600);
    expect($submission->fresh()->status)->toBe(SubmissionStatus::InProgress);
})->with([
    ['humidifying', 90], ['hydro_pump', 120], ['cold_press', 1], ['heat_press', 43200], ['resting', null],
]);

test('changing or repeating treatment closes the old entry and keeps history', function (string $stage) {
    $this->freezeTime();
    $user = User::factory()->create();
    $submission = Submission::factory()->for($user->currentTeam)->withSignedWaiver()->create();
    $card = Card::factory()->for($submission)->create(['status' => CardStatus::InProgress]);
    $previous = CardTreatment::factory()->for($card)->due()->create(['user_id' => $user->id]);

    $this->actingAs($user)->post(route('submissions.cards.treatments.store', [$user->currentTeam, $submission, $card]), ['stage' => $stage])
        ->assertSessionHasNoErrors();

    expect($previous->fresh()->ended_at->timestamp)->toBe(now()->timestamp);
    expect($card->treatments()->count())->toBe(2);
    expect($card->treatments()->whereNull('ended_at')->sole()->stage->value)->toBe($stage);
})->with(['humidifying', 'heat_press']);

test('finishing a treatment keeps the card in progress', function () {
    $user = User::factory()->create();
    $submission = Submission::factory()->for($user->currentTeam)->withSignedWaiver()->create();
    $card = Card::factory()->for($submission)->create(['status' => CardStatus::InProgress]);
    $treatment = CardTreatment::factory()->for($card)->due()->create();

    $this->actingAs($user)->patch(route('submissions.cards.treatments.update', [$user->currentTeam, $submission, $card, $treatment]), ['action' => 'finish'])
        ->assertSessionHasNoErrors();

    expect($treatment->fresh()->ended_at)->not->toBeNull();
    expect($card->fresh()->status)->toBe(CardStatus::InProgress);
});

test('a reminder can be rescheduled from now or cancelled without ending treatment', function () {
    $this->freezeTime();
    $user = User::factory()->create();
    $submission = Submission::factory()->for($user->currentTeam)->withSignedWaiver()->create();
    $card = Card::factory()->for($submission)->create(['status' => CardStatus::InProgress]);
    $treatment = CardTreatment::factory()->for($card)->due()->create(['user_id' => $user->id, 'reminder_sent_at' => now()]);
    $url = route('submissions.cards.treatments.update', [$user->currentTeam, $submission, $card, $treatment]);

    $this->actingAs($user)->patch($url, ['action' => 'reschedule', 'reminder_minutes' => 75])->assertSessionHasNoErrors();

    expect($treatment->fresh()->remind_at->timestamp)->toBe(now()->timestamp + 4500);
    expect($treatment->fresh()->reminder_sent_at)->toBeNull()
        ->and($treatment->fresh()->user_id)->toBe($user->id);

    $this->patch($url, ['action' => 'cancel_reminder'])->assertSessionHasNoErrors();
    expect($treatment->fresh()->remind_at)->toBeNull()
        ->and($treatment->fresh()->ended_at)->toBeNull();
});

test('treatment requires a signed waiver', function () {
    $user = User::factory()->create();
    $submission = Submission::factory()->for($user->currentTeam)->withWaiver()->create();
    $card = Card::factory()->for($submission)->create();

    $this->actingAs($user)->post(route('submissions.cards.treatments.store', [$user->currentTeam, $submission, $card]), ['stage' => 'humidifying'])
        ->assertSessionHasErrors(['stage' => 'The customer must sign the service waiver before treatment can start.']);
    expect($card->treatments()->count())->toBe(0);
});

test('treatment cannot start on a closed card or submission', function (CardStatus $cardStatus, SubmissionStatus $submissionStatus) {
    $user = User::factory()->create();
    $submission = Submission::factory()->for($user->currentTeam)->withSignedWaiver()->status($submissionStatus)->create();
    $card = Card::factory()->for($submission)->create(['status' => $cardStatus]);
    $this->actingAs($user)->post(route('submissions.cards.treatments.store', [$user->currentTeam, $submission, $card]), ['stage' => 'resting'])
        ->assertSessionHasErrors('stage');
    expect($card->treatments()->count())->toBe(0);
})->with([
    [CardStatus::Repaired, SubmissionStatus::InProgress],
    [CardStatus::Failed, SubmissionStatus::InProgress],
    [CardStatus::Complete, SubmissionStatus::InProgress],
    [CardStatus::Pending, SubmissionStatus::Complete],
    [CardStatus::Pending, SubmissionStatus::Cancelled],
]);

test('treatment input is validated', function (array $payload, string $field) {
    $user = User::factory()->create();
    $submission = Submission::factory()->for($user->currentTeam)->withSignedWaiver()->create();
    $card = Card::factory()->for($submission)->create();
    $this->actingAs($user)->post(route('submissions.cards.treatments.store', [$user->currentTeam, $submission, $card]), $payload)
        ->assertSessionHasErrors($field);
    expect($card->treatments()->count())->toBe(0);
})->with([
    [[], 'stage'],
    [['stage' => 'unknown'], 'stage'],
    [['stage' => 'resting', 'reminder_minutes' => 0], 'reminder_minutes'],
    [['stage' => 'resting', 'reminder_minutes' => -5], 'reminder_minutes'],
    [['stage' => 'resting', 'reminder_minutes' => 1.5], 'reminder_minutes'],
    [['stage' => 'resting', 'reminder_minutes' => 43201], 'reminder_minutes'],
    [['stage' => 'resting', 'notes' => str_repeat('x', 10001)], 'notes'],
]);

test('ended treatments cannot be changed by stale requests', function () {
    $user = User::factory()->create();
    $submission = Submission::factory()->for($user->currentTeam)->create();
    $card = Card::factory()->for($submission)->create();
    $treatment = CardTreatment::factory()->for($card)->ended()->create();
    $this->actingAs($user)->patch(route('submissions.cards.treatments.update', [$user->currentTeam, $submission, $card, $treatment]), ['action' => 'reschedule', 'reminder_minutes' => 60])
        ->assertSessionHasErrors('action');
    expect($treatment->fresh()->remind_at)->toBeNull();
});

test('card status changes end active treatments', function (CardStatus $status) {
    $user = User::factory()->create();
    $submission = Submission::factory()->for($user->currentTeam)->withSignedWaiver()->create();
    $card = Card::factory()->for($submission)->create(['status' => CardStatus::InProgress]);
    $treatment = CardTreatment::factory()->for($card)->due()->create();
    $this->actingAs($user)->patch(route('submissions.cards.update', [$user->currentTeam, $submission, $card]), [
        'name' => $card->name, 'tcg' => $card->tcg->value, 'rate_type' => 'flat', 'status' => $status->value,
    ])->assertSessionHasNoErrors();
    expect($treatment->fresh()->ended_at)->not->toBeNull();
})->with([CardStatus::Pending, CardStatus::Repaired, CardStatus::Failed, CardStatus::Complete]);

test('closing a submission ends its active treatments', function (SubmissionStatus $status) {
    $user = User::factory()->create();
    $submission = Submission::factory()->for($user->currentTeam)->withSignedWaiver()->create();
    $card = Card::factory()->for($submission)->create(['status' => CardStatus::InProgress]);
    $treatment = CardTreatment::factory()->for($card)->due()->create();
    $this->actingAs($user)->patch(route('submissions.update', [$user->currentTeam, $submission]), [
        'customer_id' => $submission->customer_id, 'status' => $status->value,
    ])->assertSessionHasNoErrors();
    expect($treatment->fresh()->ended_at)->not->toBeNull();
})->with([SubmissionStatus::Complete, SubmissionStatus::Cancelled]);

test('treatments are scoped to their card and submission', function () {
    $user = User::factory()->create();
    $submission = Submission::factory()->for($user->currentTeam)->withSignedWaiver()->create();
    $card = Card::factory()->for($submission)->create();
    $otherCard = Card::factory()->for($submission)->create();
    $treatment = CardTreatment::factory()->for($otherCard)->create();
    $otherSubmission = Submission::factory()->for($user->currentTeam)->create();
    $this->actingAs($user)->patch(route('submissions.cards.treatments.update', [$user->currentTeam, $submission, $card, $treatment]), ['action' => 'finish'])->assertNotFound();
    $this->post(route('submissions.cards.treatments.store', [$user->currentTeam, $otherSubmission, $card]), ['stage' => 'resting'])->assertNotFound();
    expect($treatment->fresh()->ended_at)->toBeNull();
});

test('other shops and guests cannot manage treatments', function () {
    $user = User::factory()->create();
    $submission = Submission::factory()->for($user->currentTeam)->create();
    $card = Card::factory()->for($submission)->create();
    $treatment = CardTreatment::factory()->for($card)->create();
    $storeUrl = route('submissions.cards.treatments.store', [$user->currentTeam, $submission, $card]);
    $updateUrl = route('submissions.cards.treatments.update', [$user->currentTeam, $submission, $card, $treatment]);
    $this->post($storeUrl, ['stage' => 'resting'])->assertRedirect(route('login'));
    $this->patch($updateUrl, ['action' => 'finish'])->assertRedirect(route('login'));
    $this->actingAs(User::factory()->create())->post($storeUrl, ['stage' => 'resting'])->assertForbidden();
    $this->patch($updateUrl, ['action' => 'finish'])->assertForbidden();
});

test('treatment history is visible to the shop but not the customer portal', function () {
    $user = User::factory()->create();
    $submission = Submission::factory()->for($user->currentTeam)->create();
    $card = Card::factory()->for($submission)->create();
    CardTreatment::factory()->for($card)->create(['stage' => TreatmentStage::ColdPress, 'notes' => 'Internal notes']);
    $this->actingAs($user)->get(route('submissions.show', [$user->currentTeam, $submission]))
        ->assertInertia(fn (Assert $page) => $page->has('treatmentStages', 5)->where('cards.0.treatments.0.stage', 'cold_press')->where('cards.0.treatments.0.notes', 'Internal notes'));
    $this->get(route('portal.show', $submission))->assertInertia(fn (Assert $page) => $page->missing('cards.0.treatments'));
});

test('invalid treatment updates leave the timer unchanged', function (array $payload, string $field) {
    $user = User::factory()->create();
    $submission = Submission::factory()->for($user->currentTeam)->create();
    $card = Card::factory()->for($submission)->create(['status' => CardStatus::InProgress]);
    $treatment = CardTreatment::factory()->for($card)->create();
    $this->actingAs($user)->patch(route('submissions.cards.treatments.update', [$user->currentTeam, $submission, $card, $treatment]), $payload)
        ->assertSessionHasErrors($field);
    expect($treatment->fresh()->remind_at)->toBeNull()
        ->and($treatment->fresh()->ended_at)->toBeNull();
})->with([
    [[], 'action'],
    [['action' => 'delete'], 'action'],
    [['action' => 'reschedule'], 'reminder_minutes'],
    [['action' => 'reschedule', 'reminder_minutes' => 0], 'reminder_minutes'],
    [['action' => 'reschedule', 'reminder_minutes' => 43201], 'reminder_minutes'],
]);

test('another shops card cannot be accessed through the users own shop', function () {
    $user = User::factory()->create();
    $submission = Submission::factory()->create();
    $card = Card::factory()->for($submission)->create();
    $treatment = CardTreatment::factory()->for($card)->create();
    $this->actingAs($user)->post(route('submissions.cards.treatments.store', [$user->currentTeam, $submission, $card]), ['stage' => 'resting'])->assertNotFound();
    $this->patch(route('submissions.cards.treatments.update', [$user->currentTeam, $submission, $card, $treatment]), ['action' => 'finish'])->assertNotFound();
    expect($treatment->fresh()->ended_at)->toBeNull();
});

test('a worksheet keeps technique order and independent reminders across edits', function () {
    $this->freezeTime();
    $user = User::factory()->create();
    $submission = Submission::factory()->for($user->currentTeam)->withSignedWaiver()->create();
    $card = Card::factory()->for($submission)->create();
    $url = route('submissions.cards.treatment-worksheet', [$user->currentTeam, $submission, $card]);
    $sheet = ['version' => 0, 'finish' => 'standard', 'weight' => '2.1', 'products' => ['Distilled water'], 'steps' => [
        ['name' => 'Humidor', 'details' => ['rh' => '55'], 'reminder' => 60],
        ['name' => 'Custom step', 'note' => 'Inspect edge', 'reminder' => 15],
    ]];
    $this->actingAs($user)->put($url, $sheet)->assertSessionHasNoErrors();
    expect(array_column($card->fresh()->treatment_worksheet['steps'], 'name'))->toBe(['Humidor', 'Custom step'])
        ->and($card->treatments()->whereNull('ended_at')->count())->toBe(2);
    $this->put($url, $sheet)->assertSessionHasErrors('version');
    $sheet['version'] = 1;
    $sheet['steps'] = [['name' => 'Humidor']];
    $this->put($url, $sheet)->assertSessionHasNoErrors();
    $remaining = $card->treatments()->whereNull('ended_at')->sole();
    expect($remaining->technique)->toBe('Humidor')->and($remaining->remind_at->timestamp)->toBe(now()->addHour()->timestamp);
    $sheet['version'] = 2;
    $sheet['steps'][0]['reminder'] = '0';
    $this->put($url, $sheet)->assertSessionHasNoErrors();
    expect($remaining->fresh()->ended_at)->not->toBeNull();
});
