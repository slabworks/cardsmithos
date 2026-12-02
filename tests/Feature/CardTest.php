<?php

use App\Enums\CardStatus;
use App\Enums\SubmissionStatus;
use App\Models\BusinessSettings;
use App\Models\Card;
use App\Models\Estimate;
use App\Models\EstimateItem;
use App\Models\Submission;
use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;

test('a teammate can add a card and the flat rate fee is applied from shop settings', function () {
    $user = User::factory()->create();
    $team = $user->currentTeam;
    BusinessSettings::factory()->for($team)->flat(25)->create();
    $submission = Submission::factory()->for($team)->withWaiver()->create();

    $this->actingAs($user)
        ->from(route('submissions.show', [$team, $submission]))
        ->post(route('submissions.cards.store', [$team, $submission]), [
            'name' => 'Charizard',
            'tcg' => 'pokemon',
            'condition_before' => 'damaged',
            'rate_type' => 'flat',
        ])
        ->assertSessionHasNoErrors()
        ->assertRedirect(route('submissions.show', [$team, $submission]));

    $card = $submission->cards()->firstOrFail();

    expect($card->estimated_fee)->toBe('25.00')
        ->and($card->fee_is_manual)->toBeFalse()
        ->and($card->status)->toBe(CardStatus::Pending);
});

test('an hourly card fee is computed from restoration time and the hourly rate', function () {
    $user = User::factory()->create();
    $team = $user->currentTeam;
    BusinessSettings::factory()->for($team)->hourly(60)->create();
    $submission = Submission::factory()->for($team)->withWaiver()->create();

    $this->actingAs($user)
        ->post(route('submissions.cards.store', [$team, $submission]), [
            'name' => 'Luffy',
            'tcg' => 'one_piece',
            'rate_type' => 'hourly',
            'restoration_time' => 5400,
        ])
        ->assertSessionHasNoErrors();

    expect($submission->cards()->firstOrFail()->estimated_fee)->toBe('90.00');
});

test('a typed fee overrides the computed one', function () {
    $user = User::factory()->create();
    $team = $user->currentTeam;
    BusinessSettings::factory()->for($team)->flat(25)->create();
    $submission = Submission::factory()->for($team)->withWaiver()->create();

    $this->actingAs($user)
        ->post(route('submissions.cards.store', [$team, $submission]), [
            'name' => 'Black Lotus',
            'tcg' => 'magic',
            'rate_type' => 'flat',
            'estimated_fee' => '150',
        ])
        ->assertSessionHasNoErrors();

    $card = $submission->cards()->firstOrFail();

    expect($card->estimated_fee)->toBe('150.00')
        ->and($card->fee_is_manual)->toBeTrue();
});

test('card pricing and invoices ignore a quote from another shop', function () {
    $user = User::factory()->create();
    $team = $user->currentTeam;
    BusinessSettings::factory()->for($team)->flat(25)->create(['currency' => 'USD', 'tax_rate' => 5]);
    $foreignQuote = Estimate::factory()->create(['currency' => 'CAD', 'tax_basis_points' => 1300]);
    $item = EstimateItem::factory()->for($foreignQuote)->create(['fee_cents' => 3250]);
    $submission = Submission::factory()->for($team)->for($foreignQuote)->create();
    $card = Card::factory()->for($submission)->for($item, 'estimateItem')->create();

    $this->actingAs($user)->get(route('submissions.show', [$team, $submission]))
        ->assertInertia(fn (Assert $page) => $page->where('sourceEstimateId', null));
    $this->get(route('submissions.cards.edit', [$team, $submission, $card]))
        ->assertInertia(fn (Assert $page) => $page->where('card.quotedFee', null));
    $this->get(route('submissions.invoice.create', [$team, $submission]))
        ->assertInertia(fn (Assert $page) => $page->where('shop.currency', 'USD')->where('defaults.tax_rate', 5));
    $this->patch(route('submissions.cards.update', [$team, $submission, $card]), [
        'name' => $card->name, 'tcg' => $card->tcg->value, 'rate_type' => 'flat', 'estimated_fee' => null,
    ])->assertSessionHasNoErrors();

    expect($card->fresh()->estimated_fee)->toBe('25.00');
});

test('card pricing and invoices on a quote use fees in its currency after the shop changes currency', function () {
    $user = User::factory()->create();
    $team = $user->currentTeam;
    BusinessSettings::factory()->for($team)->hourly(50)->flat(30)->create(['currency' => 'USD']);
    $estimate = Estimate::factory()->for($team)->create(['currency' => 'CAD']);
    $item = EstimateItem::factory()->for($estimate)->create(['fee_cents' => 3250]);
    $submission = Submission::factory()->for($team)->for($estimate)->create();
    $card = Card::factory()->for($submission)->for($item, 'estimateItem')->manualFee(32.5)->create();
    $fields = ['name' => $card->name, 'tcg' => $card->tcg->value, 'rate_type' => 'hourly', 'restoration_time' => 7200];

    $this->actingAs($user)->get(route('submissions.show', [$team, $submission]))
        ->assertInertia(fn (Assert $page) => $page
            ->where('shop.hourlyRate', null)
            ->where('shop.defaultFixedRate', null));
    $this->get(route('submissions.cards.edit', [$team, $submission, $card]))
        ->assertInertia(fn (Assert $page) => $page
            ->where('shop.currency', 'CAD')
            ->where('shop.hourlyRate', null)
            ->where('shop.defaultFixedRate', null)
            ->where('card.quotedFee', '32.50'));

    $this->patch(route('submissions.cards.update', [$team, $submission, $card]), [...$fields, 'estimated_fee' => null])
        ->assertSessionHasNoErrors();
    expect($card->fresh()->estimated_fee)->toBe('32.50');
    $this->post(route('submissions.cards.store', [$team, $submission]), [...$fields, 'name' => 'Additional repair'])
        ->assertSessionHasNoErrors();
    $extra = $submission->cards()->where('name', 'Additional repair')->sole();
    expect($extra->estimated_fee)->toBeNull();

    $this->get(route('submissions.invoice.create', [$team, $submission]))
        ->assertInertia(fn (Assert $page) => $page
            ->has('defaults.items', 1)
            ->where('defaults.items.0.quantity', 1)
            ->where('defaults.items.0.unit_price', 32.5));

    $this->patch(route('submissions.cards.update', [$team, $submission, $extra]), [...$fields, 'estimated_fee' => '17.25'])
        ->assertSessionHasNoErrors();
    $this->patch(route('submissions.cards.update', [$team, $submission, $extra]), [...$fields, 'work_done' => 'Cleaned the surface'])
        ->assertSessionHasNoErrors();
    expect($extra->fresh()->estimated_fee)->toBe('17.25');
});

test('a declared value is stored separately from the fee', function () {
    $user = User::factory()->create();
    $team = $user->currentTeam;
    BusinessSettings::factory()->for($team)->flat(25)->create();
    $submission = Submission::factory()->for($team)->withWaiver()->create();

    $this->actingAs($user)
        ->post(route('submissions.cards.store', [$team, $submission]), [
            'name' => 'Charizard',
            'tcg' => 'pokemon',
            'rate_type' => 'flat',
            'declared_value' => '1200',
        ])
        ->assertSessionHasNoErrors();

    $card = $submission->cards()->firstOrFail();

    expect($card->declared_value)->toBe('1200.00')
        ->and($card->estimated_fee)->toBe('25.00')
        ->and($card->fee_is_manual)->toBeFalse();

    $this->actingAs($user)
        ->get(route('submissions.show', [$team, $submission]))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('cards.0.declared_value', '1200.00')
            ->where('totals.fees', '25.00'));

    $this->actingAs($user)
        ->patch(route('submissions.cards.update', [$team, $submission, $card]), [
            'name' => $card->name,
            'tcg' => $card->tcg->value,
            'rate_type' => 'flat',
            'declared_value' => '',
        ])
        ->assertSessionHasNoErrors();

    expect($card->fresh()->declared_value)->toBeNull()
        ->and($card->fresh()->estimated_fee)->toBe('25.00');
});

test('clearing a manual fee recomputes it from the shop rate', function () {
    $user = User::factory()->create();
    $team = $user->currentTeam;
    BusinessSettings::factory()->for($team)->flat(25)->create();
    $submission = Submission::factory()->for($team)->withSignedWaiver()->create();
    $card = Card::factory()->for($submission)->manualFee(99)->create();

    $this->actingAs($user)
        ->patch(route('submissions.cards.update', [$team, $submission, $card]), [
            'name' => $card->name,
            'tcg' => $card->tcg->value,
            'rate_type' => 'flat',
            'estimated_fee' => null,
        ])
        ->assertSessionHasNoErrors();

    $card->refresh();

    expect($card->estimated_fee)->toBe('25.00')
        ->and($card->fee_is_manual)->toBeFalse();
});

test('a card cannot start work before the waiver is signed', function () {
    $user = User::factory()->create();
    $submission = Submission::factory()->for($user->currentTeam)->withWaiver()->create();

    $this->actingAs($user)
        ->post(route('submissions.cards.store', [$user->currentTeam, $submission]), [
            'name' => 'Pikachu',
            'tcg' => 'pokemon',
            'rate_type' => 'flat',
            'status' => 'in_progress',
        ])
        ->assertSessionHasErrors('status');

    expect($submission->cards()->count())->toBe(0);
});

test('starting work on a card moves a pending submission into progress', function () {
    $user = User::factory()->create();
    $submission = Submission::factory()->for($user->currentTeam)->withSignedWaiver()->create();
    $card = Card::factory()->for($submission)->create();

    $this->actingAs($user)
        ->patch(route('submissions.cards.update', [$user->currentTeam, $submission, $card]), [
            'name' => $card->name,
            'tcg' => $card->tcg->value,
            'rate_type' => 'flat',
            'status' => 'in_progress',
            'work_done' => 'Pressed the crease.',
            'condition_after' => 'lightly_played',
        ])
        ->assertSessionHasNoErrors();

    expect($card->fresh()->status)->toBe(CardStatus::InProgress)
        ->and($submission->fresh()->status)->toBe(SubmissionStatus::InProgress);
});

test('card fields are validated', function () {
    $user = User::factory()->create();
    $submission = Submission::factory()->for($user->currentTeam)->withWaiver()->create();

    $this->actingAs($user)
        ->post(route('submissions.cards.store', [$user->currentTeam, $submission]), [
            'name' => '',
            'tcg' => 'hearthstone',
            'rate_type' => 'per_card',
            'restoration_time' => -1,
            'condition_before' => 'mint',
            'declared_value' => '-5',
        ])
        ->assertSessionHasErrors(['name', 'tcg', 'rate_type', 'restoration_time', 'condition_before', 'declared_value']);
});

test('creating a card rejects an array submitted as its status', function () {
    $user = User::factory()->create();
    $team = $user->currentTeam;
    $submission = Submission::factory()->for($team)->withWaiver()->create();

    $this->actingAs($user)
        ->post(route('submissions.cards.store', [$team, $submission]), [
            'name' => 'Pikachu',
            'tcg' => 'pokemon',
            'rate_type' => 'flat',
            'status' => ['in_progress'],
        ])->assertSessionHasErrors('status');

    expect($submission->cards()->count())->toBe(0);
});

test('a teammate can delete a card', function () {
    $user = User::factory()->create();
    $submission = Submission::factory()->for($user->currentTeam)->withWaiver()->create();
    $card = Card::factory()->for($submission)->create();

    $this->actingAs($user)
        ->delete(route('submissions.cards.destroy', [$user->currentTeam, $submission, $card]))
        ->assertRedirect();

    $this->assertModelMissing($card);
});

test('a card cannot be reached through a different submission', function () {
    $user = User::factory()->create();
    $team = $user->currentTeam;
    $submission = Submission::factory()->for($team)->withWaiver()->create();
    $otherSubmission = Submission::factory()->for($team)->withWaiver()->create();
    $card = Card::factory()->for($otherSubmission)->create();

    $this->actingAs($user)
        ->delete(route('submissions.cards.destroy', [$team, $submission, $card]))
        ->assertNotFound();

    $this->assertModelExists($card);
});

test('a card from another shop is not found', function () {
    $user = User::factory()->create();
    $foreignSubmission = Submission::factory()->withWaiver()->create();
    $card = Card::factory()->for($foreignSubmission)->create();

    $this->actingAs($user)
        ->patch(route('submissions.cards.update', [$user->currentTeam, $foreignSubmission, $card]), [
            'name' => 'Hijack',
            'tcg' => 'other',
            'rate_type' => 'flat',
        ])
        ->assertNotFound();

    expect($card->fresh()->name)->not->toBe('Hijack');
});
