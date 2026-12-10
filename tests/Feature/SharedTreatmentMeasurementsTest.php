<?php

use App\Enums\CardStatus;
use App\Models\Card;
use App\Models\CatalogCard;
use App\Models\CatalogSet;
use App\Models\RepairAttempt;
use App\Models\Submission;
use App\Models\User;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;

test('repeat runs retain separate measurements and reminders', function () {
    $user = User::factory()->create();
    $submission = Submission::factory()->for($user->currentTeam)->withSignedWaiver()->create();
    $card = Card::factory()->for($submission)->create();
    $url = route('submissions.cards.treatment-worksheet', [$user->currentTeam, $submission, $card]);
    $reading = ['phase' => 'start', 'time' => '2026-12-09T12:01', 'weight' => '1.679', 'temp' => '20', 'rh' => '45'];
    $first = ['id' => (string) Str::uuid(), 'name' => 'Humidor', 'readings' => [$reading], 'reminder' => 5];
    $second = [...$first, 'id' => (string) Str::uuid(), 'reminder' => 10];
    $payload = ['version' => 0, 'finish' => 'standard', 'products' => [], 'steps' => [$first, $second]];
    $this->actingAs($user)->put($url, $payload)->assertSessionHasNoErrors();
    expect($card->treatments()->whereNull('ended_at')->count())->toBe(2);
    $payload['version'] = 1;
    unset($second['reminder']);
    $payload['steps'] = [$second];
    $this->put($url, $payload)->assertSessionHasNoErrors();
    expect($card->treatments()->whereNull('ended_at')->sole()->run_id)->toBe($second['id']);
    $payload['version'] = 2;
    $payload['steps'][0]['readings'][0]['rh'] = 101;
    $this->put($url, $payload)->assertSessionHasErrors('steps.0.readings.0.rh');
});

test('worksheets reopen with the selected equipment and room temperature units', function () {
    $user = User::factory()->create();
    $submission = Submission::factory()->for($user->currentTeam)->withSignedWaiver()->create();
    $card = Card::factory()->for($submission)->create();
    $parameters = [$user->currentTeam, $submission, $card];
    $url = route('submissions.cards.treatment-worksheet', $parameters);
    $reading = ['phase' => 'start', 'time' => '2026-12-09T12:01', 'weight' => '2', 'temp' => '20', 'tempUnit' => 'F'];
    $step = ['name' => 'Heat Press', 'details' => ['temp' => '104'], 'tempUnit' => 'C', 'readings' => [$reading]];
    $payload = ['version' => 0, 'finish' => 'standard', 'products' => [], 'steps' => [$step]];
    $this->actingAs($user)->put($url, $payload)->assertSessionHasNoErrors();
    $this->get(route('submissions.cards.edit', $parameters))->assertInertia(fn (Assert $page) => $page
        ->where('card.treatmentWorksheet.steps.0.tempUnit', 'C')
        ->where('card.treatmentWorksheet.steps.0.details.temp', '104')
        ->where('card.treatmentWorksheet.steps.0.readings.0.tempUnit', 'F')
        ->where('card.treatmentWorksheet.steps.0.readings.0.temp', '20'));

    $payload['version'] = 1;
    $payload['steps'][0]['tempUnit'] = 'K';
    $payload['steps'][0]['readings'][0]['tempUnit'] = 'K';
    $this->put($url, $payload)->assertSessionHasErrors(['steps.0.tempUnit', 'steps.0.readings.0.tempUnit']);
});

test('completed cards contribute only reviewed opt-in readings once', function (bool $share) {
    $user = User::factory()->create();
    $submission = Submission::factory()->for($user->currentTeam)->create();
    $printing = CatalogCard::factory()->create();
    $card = Card::factory()->for($submission)->create(['status' => CardStatus::Complete, 'catalog_card_id' => $printing->id, 'treatment_worksheet' => [
        'version' => 2, 'products' => ['Water'], 'steps' => [['name' => 'Fire Blast', 'note' => 'Private note', 'unexpected' => 'Edge curled', 'readings' => [['time' => '2026-12-09T12:01', 'phase' => 'start', 'weight' => '1.679']]]],
    ]]);
    $url = route('repair-bible.publish', $printing->catalog_set_id);
    $data = ['source_card_id' => $card->id, 'worksheet_version' => 2, 'catalog_card_id' => $printing->id, 'title' => 'Repair', 'body' => 'Fire Blast', 'share_measurements' => $share];
    $this->actingAs(User::factory()->create())->post($url, $data)->assertForbidden();
    $this->actingAs($user)->get(route('repair-bible.index', ['source_card_id' => $card->id]))->assertInertia(fn (Assert $page) => $page->where('draft.body', '1. Fire Blast')->where('draft.readingCount', 1)->where('draft.card.id', $printing->id));
    $this->post($url, $data)->assertSessionHasNoErrors();
    $attempt = RepairAttempt::query()->sole();
    $this->post($url, $data)->assertRedirect(route('repair-bible.show', $attempt));
    expect(RepairAttempt::query()->count())->toBe(1);
    $csv = $this->get(route('repair-bible.measurements'))->assertOk()->streamedContent();
    expect($csv)->not->toContain('Private note');
    if ($share) {
        expect($csv)->toContain('1.679', 'Edge curled')->and($attempt->shared_runs[0])->not->toHaveKey('note');
    } else {
        expect($csv)->not->toContain('1.679')->and($attempt->shared_runs)->toBeNull();
    }
})->with([false, true]);

test('calculator interpolates shared runs in the selected era without extrapolation or overweighting repeated runs', function () {
    $set = CatalogSet::factory()->create(['series' => 'Modern series']);
    foreach ([2.2, 2.4, 2.6] as $index => $weight) {
        $run = ['name' => 'Humidor', 'readings' => [['phase' => 'start', 'time' => '2026-12-09T00:00', 'weight' => '2'], ['phase' => 'finish', 'time' => '2026-12-09T02:00', 'weight' => (string) $weight]]];
        RepairAttempt::factory()->create(['catalog_set_id' => $set->id, 'shared_runs' => $index === 0 ? array_fill(0, 5, $run) : [$run]]);
    }
    $params = ['method' => 'Humidor', 'era' => $set->game->label().' · Modern series', 'weight' => 3, 'hours' => 1];
    $this->get(route('repair-bible.calculator', $params))->assertInertia(fn (Assert $p) => $p->where('result.weight', 3.3)->where('result.runs', 7)->where('result.repairs', 3));
    $this->get(route('repair-bible.calculator', [...$params, 'hours' => 3]))->assertInertia(fn (Assert $p) => $p->where('result.weight', null)->where('result.runs', 0));
    $this->get(route('repair-bible.calculator', [...$params, 'era' => 'Other series']))->assertInertia(fn (Assert $p) => $p->where('result.repairs', 0));
});
