<?php

use App\Enums\Tcg;
use App\Models\BusinessSettings;
use App\Models\CatalogCard;
use App\Models\CatalogSet;
use App\Models\Estimate;
use App\Models\EstimateItem;
use App\Models\ServiceWaiver;
use App\Models\User;
use App\Notifications\Estimates\EstimatePublished;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;

test('a shop can create an estimate for a signed waiver without copying its cards', function () {
    $user = User::factory()->create();
    $waiver = ServiceWaiver::factory()->signed()->create([
        'team_id' => $user->currentTeam->id,
        'signer_name' => 'Alex Morgan',
        'signer_email' => 'alex@example.com',
        'card_roster' => [[
            'catalog_card_id' => null,
            'name' => 'Charizard',
            'tcg' => 'pokemon',
            'collector_number' => '4',
            'set_name' => 'Base Set',
            'notes' => 'Crease',
        ]],
    ]);

    $this->actingAs($user)
        ->post(route('estimates.store', $user->currentTeam), [
            'service_waiver_id' => $waiver->id,
            'import_cards' => false,
        ])
        ->assertRedirect();

    $estimate = Estimate::query()->sole();

    expect($estimate->customer_email)->toBe('alex@example.com')
        ->and($estimate->service_waiver_id)->toBe($waiver->id)
        ->and($estimate->items)->toHaveCount(0);
});

test('creating an estimate can copy the cards the customer listed on the waiver', function () {
    $user = User::factory()->create();
    $waiver = signedWaiver($user, [[
        'catalog_card_id' => null,
        'name' => 'Charizard',
        'tcg' => 'pokemon',
        'collector_number' => '4',
        'set_name' => 'Base Set',
        'notes' => 'Crease on the corner.',
    ]]);

    $this->actingAs($user)
        ->post(route('estimates.store', $user->currentTeam), [
            'service_waiver_id' => $waiver->id,
            'import_cards' => true,
        ])
        ->assertSessionHasNoErrors();

    $item = Estimate::query()->sole()->items()->sole();

    expect($item->name)->toBe('Charizard')
        ->and($item->fee_cents)->toBe(0);
});

test('cards added from a waiver keep the catalog printing and its photo', function () {
    Storage::fake('s3');
    Storage::disk('s3')->put('catalog/pokemon/base1-4', 'jpeg-bytes');
    Storage::disk('s3')->put('catalog/pokemon/base1-6', 'jpeg-bytes');

    $user = User::factory()->create();
    $set = CatalogSet::factory()->create(['game' => Tcg::Pokemon, 'name' => 'Base']);
    $selected = CatalogCard::factory()->for($set, 'catalogSet')->create([
        'game' => Tcg::Pokemon,
        'name' => 'Charizard',
        'number' => '4',
        'printed_number' => '4/102',
        'image_path' => 'catalog/pokemon/base1-4',
    ]);
    CatalogCard::factory()->for($set, 'catalogSet')->create([
        'game' => Tcg::Pokemon,
        'name' => 'Charizard',
        'number' => '6',
        'printed_number' => '6/102',
        'image_path' => 'catalog/pokemon/base1-6',
    ]);
    $waiver = signedWaiver($user, [
        [
            'catalog_card_id' => null,
            'name' => 'Charizard',
            'tcg' => 'pokemon',
            'collector_number' => '4',
            'set_name' => 'Base',
            'notes' => 'Crease on the corner.',
        ],
        [
            'catalog_card_id' => null,
            'name' => 'Blastoise',
            'tcg' => 'pokemon',
            'collector_number' => '2',
            'set_name' => 'Base',
            'notes' => null,
        ],
    ]);
    $estimate = Estimate::factory()->for($user->currentTeam)->for($waiver, 'waiver')->create();

    $this->actingAs($user)
        ->post(route('estimates.roster', [$user->currentTeam, $estimate]))
        ->assertSessionHasNoErrors();

    $items = $estimate->items()->get();

    expect($items)->toHaveCount(2)
        ->and($items[0]->catalog_card_id)->toBe($selected->id)
        ->and($items[0]->collector_number)->toBe('4/102')
        ->and($items[0]->set_name)->toBe('Base')
        ->and($items[1]->catalog_card_id)->toBeNull()
        ->and($items[1]->name)->toBe('Blastoise');

    $this->get(route('estimates.show', [$user->currentTeam, $estimate]))
        ->assertInertia(fn (Assert $page) => $page
            ->where('estimate.items.0.catalogCardId', $selected->id)
            ->where('estimate.items.0.imageUrl', fn (string $url) => str_contains($url, 'catalog/pokemon/base1-4'))
            ->where('estimate.items.1.imageUrl', null));
});

test('cards added from a waiver use the catalog card the customer selected', function () {
    Storage::fake('s3');
    Storage::disk('s3')->put('catalog/pokemon/selected', 'jpeg-bytes');

    $user = User::factory()->create();
    $set = CatalogSet::factory()->create(['game' => Tcg::Pokemon, 'name' => 'Classic']);
    $selected = CatalogCard::factory()->for($set, 'catalogSet')->create([
        'game' => Tcg::Pokemon,
        'name' => 'Pikachu',
        'number' => '58',
        'printed_number' => '58/102',
        'image_path' => 'catalog/pokemon/selected',
    ]);
    CatalogCard::factory()->for($set, 'catalogSet')->create([
        'game' => Tcg::Pokemon,
        'name' => 'Pikachu',
        'number' => '58',
        'printed_number' => '58/102',
        'image_path' => null,
    ]);
    $waiver = signedWaiver($user, [[
        'catalog_card_id' => $selected->id,
        'name' => 'Pikachu',
        'tcg' => 'pokemon',
        'collector_number' => '58/102',
        'set_name' => 'Classic',
        'notes' => null,
    ]]);
    $estimate = Estimate::factory()->for($user->currentTeam)->for($waiver, 'waiver')->create();

    $this->actingAs($user)
        ->post(route('estimates.roster', [$user->currentTeam, $estimate]))
        ->assertSessionHasNoErrors();

    expect($estimate->items()->sole()->catalog_card_id)->toBe($selected->id);

    $this->get(route('estimates.show', [$user->currentTeam, $estimate]))
        ->assertInertia(fn (Assert $page) => $page
            ->where('estimate.items.0.imageUrl', fn (string $url) => str_contains($url, 'catalog/pokemon/selected')));
});

test('a draft can add the waiver roster later and save its own cards', function () {
    $user = User::factory()->create();
    $waiver = signedWaiver($user, [[
        'catalog_card_id' => null,
        'name' => 'Blastoise',
        'tcg' => 'pokemon',
        'collector_number' => null,
        'set_name' => null,
        'notes' => null,
    ]]);
    $estimate = Estimate::factory()->for($user->currentTeam)->for($waiver, 'waiver')->create([
        'customer_name' => 'Alex Morgan',
        'customer_email' => 'alex@example.com',
    ]);

    $this->actingAs($user)
        ->post(route('estimates.roster', [$user->currentTeam, $estimate]))
        ->assertSessionHasNoErrors();

    $imported = $estimate->items()->sole();

    $this->patch(route('estimates.update', [$user->currentTeam, $estimate]), [
        'items' => [
            [
                'id' => $imported->id,
                'name' => 'Blastoise',
                'tcg' => 'pokemon',
                'fee' => '40.00',
            ],
            [
                'name' => 'Venusaur',
                'tcg' => 'pokemon',
                'collector_number' => '15',
                'set_name' => 'Base Set',
                'fee' => '25.50',
            ],
        ],
    ])->assertSessionHasNoErrors();

    expect($estimate->items()->orderBy('position')->pluck('name')->all())->toBe(['Blastoise', 'Venusaur']);
    expect($estimate->items()->where('name', 'Venusaur')->sole()->fee_cents)->toBe(2550);
});

test('saving an estimate can remove a card', function () {
    $user = User::factory()->create();
    $estimate = Estimate::factory()->for($user->currentTeam)->create();
    $kept = EstimateItem::factory()->for($estimate)->create(['name' => 'Charizard', 'position' => 1]);
    EstimateItem::factory()->for($estimate)->create(['name' => 'Blastoise', 'position' => 2]);

    $this->actingAs($user)
        ->patch(route('estimates.update', [$user->currentTeam, $estimate]), [
            'items' => [[
                'id' => $kept->id,
                'name' => 'Charizard',
                'tcg' => 'pokemon',
                'fee' => '10.00',
            ]],
        ])
        ->assertSessionHasNoErrors();

    expect($estimate->items()->pluck('name')->all())->toBe(['Charizard']);
});

test('unsigned waivers and other shops cannot start an estimate', function () {
    $user = User::factory()->create();
    $unsigned = ServiceWaiver::factory()->create(['team_id' => $user->currentTeam->id]);
    $foreign = ServiceWaiver::factory()->signed()->create();

    $this->actingAs($user)
        ->post(route('estimates.store', $user->currentTeam), ['service_waiver_id' => $unsigned->id])
        ->assertSessionHasErrors('service_waiver_id');

    $this->post(route('estimates.store', $user->currentTeam), ['service_waiver_id' => $foreign->id])
        ->assertSessionHasErrors('service_waiver_id');

    expect(Estimate::query()->count())->toBe(0);
});

test('sending emails the waiver signer and locks the quote', function () {
    Notification::fake();
    $user = User::factory()->create();
    BusinessSettings::factory()->for($user->currentTeam)->create([
        'currency' => 'CAD',
        'tax_rate' => '13.00',
        'company_name' => 'Press & Restore',
    ]);
    $waiver = signedWaiver($user);
    $waiver->update(['signer_email' => 'alex@example.com', 'signer_name' => 'Alex Morgan']);
    $estimate = Estimate::factory()->for($user->currentTeam)->for($waiver, 'waiver')->create([
        'customer_email' => 'old@example.com',
        'currency' => 'USD',
        'tax_basis_points' => 0,
    ]);
    EstimateItem::factory()->for($estimate)->create([
        'fee_cents' => 6500,
    ]);

    $this->actingAs($user)
        ->post(route('estimates.send', [$user->currentTeam, $estimate]))
        ->assertSessionHasNoErrors();

    $estimate->refresh();

    expect($estimate->status->value)->toBe('sent')
        ->and($estimate->customer_email)->toBe('alex@example.com')
        ->and($estimate->currency->value)->toBe('CAD')
        ->and($estimate->tax_basis_points)->toBe(1300)
        ->and($estimate->published_at)->not->toBeNull();

    Notification::assertSentOnDemand(
        EstimatePublished::class,
        fn (EstimatePublished $notification, array $channels, object $notifiable): bool => $notifiable->routes['mail'] === 'alex@example.com',
    );

    $this->patch(route('estimates.update', [$user->currentTeam, $estimate]), [
        'items' => [[
            'id' => $estimate->items()->sole()->id,
            'name' => 'Replacement',
            'tcg' => 'pokemon',
            'fee' => '1.00',
        ]],
    ])->assertSessionHasErrors('estimate');
});

test('an estimate with no cards is not emailed', function () {
    Notification::fake();
    $user = User::factory()->create();
    $estimate = Estimate::factory()->for($user->currentTeam)->create();

    $this->actingAs($user)
        ->post(route('estimates.send', [$user->currentTeam, $estimate]))
        ->assertSessionHasErrors('estimate');

    expect($estimate->fresh()->published_at)->toBeNull();
    Notification::assertNothingSent();
});

test('an estimate card includes its catalog photo', function () {
    Storage::fake('s3');
    Storage::disk('s3')->put('catalog/pokemon/base1-4', 'jpeg-bytes');

    $user = User::factory()->create();
    $waiver = signedWaiver($user);
    $set = CatalogSet::factory()->create(['game' => Tcg::Pokemon, 'name' => 'Base']);
    $catalog = CatalogCard::factory()->for($set, 'catalogSet')->create([
        'game' => Tcg::Pokemon,
        'name' => 'Charizard',
        'image_path' => 'catalog/pokemon/base1-4',
    ]);
    $estimate = Estimate::factory()->for($user->currentTeam)->for($waiver, 'waiver')->create();
    EstimateItem::factory()->for($estimate)->create([
        'catalog_card_id' => $catalog->id,
        'name' => 'Charizard',
        'position' => 1,
    ]);
    EstimateItem::factory()->for($estimate)->create([
        'name' => 'Uncatalogued',
        'position' => 2,
    ]);

    $this->actingAs($user)
        ->get(route('estimates.show', [$user->currentTeam, $estimate]))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('estimate.items.0.imageUrl', fn (string $url) => str_contains($url, 'catalog/pokemon/base1-4'))
            ->where('estimate.items.1.imageUrl', null));
});

test('signed waiver search matches a name or email in this shop', function () {
    $user = User::factory()->create();
    $alex = signedWaiver($user);
    $alex->update(['signer_name' => 'Alex Morgan', 'signer_email' => 'alex@example.com']);
    signedWaiver($user)->update(['signer_name' => 'Jamie Chen', 'signer_email' => 'jamie@example.com']);
    ServiceWaiver::factory()->create([
        'team_id' => $user->currentTeam->id,
        'signer_name' => 'Alex Unsigned',
        'signer_email' => 'unsigned@example.com',
    ]);
    ServiceWaiver::factory()->signed()->create([
        'signer_name' => 'Alex Elsewhere',
        'signer_email' => 'elsewhere@example.com',
    ]);

    $this->actingAs($user)
        ->get(route('estimates.waivers', [$user->currentTeam, 'q' => 'alex@']))
        ->assertOk()
        ->assertJsonCount(1, 'waivers')
        ->assertJsonPath('waivers.0.id', $alex->id)
        ->assertJsonPath('waivers.0.signerEmail', 'alex@example.com');

    $this->get(route('estimates.waivers', [$user->currentTeam, 'q' => 'Jamie']))
        ->assertJsonCount(1, 'waivers')
        ->assertJsonPath('waivers.0.signerEmail', 'jamie@example.com');
});

test('estimate pages stay inside the shop', function () {
    $user = User::factory()->create();
    $estimate = Estimate::factory()->create();

    $this->get(route('estimates.index', $user->currentTeam))->assertRedirect(route('login'));
    $this->get(route('estimates.waivers', [$user->currentTeam, 'q' => 'alex']))->assertRedirect(route('login'));

    $this->actingAs($user)
        ->get(route('estimates.show', [$user->currentTeam, $estimate]))
        ->assertNotFound();

    $this->post(route('estimates.send', [$estimate->team, $estimate]))->assertForbidden();
});

function signedWaiver(User $user, array $cards = []): ServiceWaiver
{
    return ServiceWaiver::factory()->signed()->create([
        'team_id' => $user->currentTeam->id,
        'signer_name' => 'Alex Morgan',
        'signer_email' => 'alex@example.com',
        'card_roster' => $cards,
    ]);
}
