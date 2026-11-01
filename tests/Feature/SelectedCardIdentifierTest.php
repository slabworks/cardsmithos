<?php

use App\Models\Card;
use App\Models\Submission;
use App\Models\User;
use Illuminate\Support\Facades\View;

test('selected cards from multiple submissions print with their own customer and submission QR code', function () {
    $user = User::factory()->create();
    $first = Submission::factory()->for($user->currentTeam)->create();
    $second = Submission::factory()->for($user->currentTeam)->create();
    $first->customer->update(['name' => 'Ash Ketchum']);
    $second->customer->update(['name' => 'Misty']);
    $charizard = Card::factory()->for($first)->create(['name' => 'Charizard']);
    $pikachu = Card::factory()->for($second)->create(['name' => 'Pikachu']);
    Card::factory()->for($first)->create(['name' => 'Not selected']);
    $data = null;
    View::composer('submissions.identifiers', function ($view) use (&$data): void {
        $data = $view->getData();
    });

    $response = $this->actingAs($user)->post(route('cards.identifiers', $user->currentTeam), [
        'card_ids' => [$pikachu->id, $charizard->id],
    ]);

    $response->assertOk()->assertHeader('content-type', 'application/pdf');
    expect($data['cards']->modelKeys())->toBe([$charizard->id, $pikachu->id]);
    expect($data['identifiers'][$first->id]['customerName'])->toBe('Ash Ketchum');
    expect($data['identifiers'][$second->id]['customerName'])->toBe('Misty');
    expect($data['identifiers'][$first->id]['submissionUrl'])->toBe(route('submissions.show', [$user->currentTeam, $first]));
    expect($data['identifiers'][$second->id]['submissionUrl'])->toBe(route('submissions.show', [$user->currentTeam, $second]));
    expect($data['identifiers'][$first->id]['qrDataUri'])->not->toBe($data['identifiers'][$second->id]['qrDataUri']);
    $html = view('submissions.identifiers', $data)->render();
    expect($html)->toContain('Charizard', 'Pikachu', 'Ash Ketchum', 'Misty')->not->toContain('Not selected');
});

test('a selection containing a foreign or deleted card is rejected without printing a partial sheet', function (bool $foreign) {
    $user = User::factory()->create();
    $submission = Submission::factory()->for($user->currentTeam)->create();
    $own = Card::factory()->for($submission)->create();
    $other = Card::factory()->create();
    if (! $foreign) {
        $other->delete();
    }

    $this->actingAs($user)->post(route('cards.identifiers', $user->currentTeam), [
        'card_ids' => [$own->id, $other->id],
    ])->assertNotFound();
})->with([true, false]);

test('invalid card selections cannot be printed', function (array $input, string $error) {
    $user = User::factory()->create();

    $this->actingAs($user)->post(route('cards.identifiers', $user->currentTeam), $input)
        ->assertSessionHasErrors($error);
})->with([
    'missing' => [[], 'card_ids'],
    'empty' => [['card_ids' => []], 'card_ids'],
    'scalar' => [['card_ids' => '1'], 'card_ids'],
    'invalid id' => [['card_ids' => ['no']], 'card_ids.0'],
    'duplicate' => [['card_ids' => [1, 1]], 'card_ids.0'],
]);

test('guests cannot print selected cards', function () {
    $user = User::factory()->create();

    $this->post(route('cards.identifiers', $user->currentTeam), ['card_ids' => [1]])
        ->assertRedirect(route('login'));
});

test('users cannot print selected cards through another store', function () {
    $user = User::factory()->create();
    $other = User::factory()->create();

    $this->actingAs($user)->post(route('cards.identifiers', $other->currentTeam), ['card_ids' => [1]])
        ->assertForbidden();
});
