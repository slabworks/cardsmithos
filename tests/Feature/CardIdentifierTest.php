<?php

use App\Models\Card;
use App\Models\Submission;
use App\Models\User;
use Illuminate\Support\Facades\View;

test('a guest cannot print card identifiers', function () {
    $submission = Submission::factory()->create();

    $this->get(route('submissions.identifiers', [$submission->team, $submission]))
        ->assertRedirect(route('login'));
});

test('card identifiers cannot be printed for another shop', function () {
    $user = User::factory()->create();
    $foreign = Submission::factory()->create();

    $this->actingAs($user)
        ->get(route('submissions.identifiers', [$user->currentTeam, $foreign]))
        ->assertNotFound();
});

test('a teammate can print a sticker sheet for every card on a submission', function () {
    $user = User::factory()->create();
    $team = $user->currentTeam;
    $submission = Submission::factory()->for($team)->create();
    $submission->customer->update(['name' => 'Ash Ketchum']);
    $charizard = Card::factory()->for($submission)->create(['name' => 'Charizard ex 223']);
    $pikachu = Card::factory()->for($submission)->create(['name' => 'Pikachu VMAX']);

    /** @var array<string, mixed>|null $data */
    $data = null;
    View::composer('submissions.identifiers', function ($view) use (&$data): void {
        $data ??= $view->getData();
    });

    $response = $this->actingAs($user)
        ->get(route('submissions.identifiers', [$team, $submission]));

    $response->assertOk()
        ->assertHeader('content-type', 'application/pdf');

    expect($response->headers->get('content-disposition'))
        ->toContain('inline')
        ->toContain('submission-'.$submission->id.'-card-identifiers.pdf')
        ->and(substr($response->getContent(), 0, 4))->toBe('%PDF')
        ->and($data)->not->toBeNull();

    $html = view('submissions.identifiers', [
        'submission' => $data['submission'],
        'customerName' => $data['customerName'],
        'cards' => $data['cards'],
        'submissionUrl' => $data['submissionUrl'],
        'qrDataUri' => $data['qrDataUri'],
    ])->render();

    $submissionUrl = route('submissions.show', [$team, $submission]);

    expect($html)
        ->toContain('Charizard ex 223')
        ->toContain('Pikachu VMAX')
        ->toContain('Ash Ketchum')
        ->toContain($submissionUrl)
        ->toContain('data:image/png;base64,')
        ->not->toContain('>#'.$charizard->id.'<')
        ->not->toContain('>#'.$pikachu->id.'<');
});

test('a submission with no cards still prints a sheet that says so', function () {
    $user = User::factory()->create();
    $submission = Submission::factory()->for($user->currentTeam)->create();

    /** @var array<string, mixed>|null $data */
    $data = null;
    View::composer('submissions.identifiers', function ($view) use (&$data): void {
        $data ??= $view->getData();
    });

    $this->actingAs($user)
        ->get(route('submissions.identifiers', [$user->currentTeam, $submission]))
        ->assertOk();

    $html = view('submissions.identifiers', [
        'submission' => $data['submission'],
        'customerName' => $data['customerName'],
        'cards' => $data['cards'],
        'submissionUrl' => $data['submissionUrl'],
        'qrDataUri' => $data['qrDataUri'],
    ])->render();

    expect($html)->toContain('No cards on this submission.');
});
