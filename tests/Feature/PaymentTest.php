<?php

use App\Models\Payment;
use App\Models\Submission;
use App\Models\User;

test('a teammate can record a payment', function () {
    $user = User::factory()->create();
    $submission = Submission::factory()->for($user->currentTeam)->withWaiver()->create();

    $this->actingAs($user)
        ->post(route('submissions.payments.store', [$user->currentTeam, $submission]), [
            'amount' => '45.50',
            'paid_at' => '2026-09-01',
            'method' => 'e_transfer',
            'reference' => 'ET-123',
        ])
        ->assertSessionHasNoErrors()
        ->assertRedirect();

    $payment = $submission->payments()->firstOrFail();

    expect($payment->amount)->toBe('45.50')
        ->and($payment->method->value)->toBe('e_transfer')
        ->and($payment->paid_at->toDateString())->toBe('2026-09-01');
});

test('payments are validated', function () {
    $user = User::factory()->create();
    $submission = Submission::factory()->for($user->currentTeam)->withWaiver()->create();

    $this->actingAs($user)
        ->post(route('submissions.payments.store', [$user->currentTeam, $submission]), [
            'amount' => '0',
            'paid_at' => 'yesterday-ish',
            'method' => 'crypto',
        ])
        ->assertSessionHasErrors(['amount', 'paid_at', 'method']);
});

test('a teammate can update and delete a payment', function () {
    $user = User::factory()->create();
    $submission = Submission::factory()->for($user->currentTeam)->withWaiver()->create();
    $payment = Payment::factory()->for($submission)->create();

    $this->actingAs($user)
        ->patch(route('submissions.payments.update', [$user->currentTeam, $submission, $payment]), [
            'amount' => '10.00',
            'paid_at' => '2026-09-02',
            'method' => 'cash',
        ])
        ->assertSessionHasNoErrors();

    expect($payment->fresh()->amount)->toBe('10.00');

    $this->actingAs($user)
        ->delete(route('submissions.payments.destroy', [$user->currentTeam, $submission, $payment]))
        ->assertRedirect();

    $this->assertModelMissing($payment);
});

test('a payment from another shop is not found', function () {
    $user = User::factory()->create();
    $foreignSubmission = Submission::factory()->withWaiver()->create();
    $payment = Payment::factory()->for($foreignSubmission)->create();

    $this->actingAs($user)
        ->delete(route('submissions.payments.destroy', [$user->currentTeam, $foreignSubmission, $payment]))
        ->assertNotFound();

    $this->assertModelExists($payment);
});
