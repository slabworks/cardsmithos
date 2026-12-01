<?php

use App\Models\BusinessSettings;
use App\Models\Card;
use App\Models\Submission;
use App\Models\User;
use Illuminate\View\View;
use Inertia\Testing\AssertableInertia as Assert;

test('the invoice builder is prefilled from cards, shipments, and shop settings', function () {
    $user = User::factory()->create();
    $team = $user->currentTeam;
    BusinessSettings::factory()->for($team)->hourly(60)->withTax(13)->create(['company_name' => 'Slabworks', 'currency' => 'CAD']);
    $submission = Submission::factory()->for($team)->withSignedWaiver()->create();
    Card::factory()->for($submission)->manualFee(40)->create(['name' => 'Charizard', 'tcg' => 'pokemon']);
    Card::factory()->for($submission)->hourly(5400)->create(['name' => 'Luffy', 'tcg' => 'one_piece', 'estimated_fee' => '90.00']);
    Card::factory()->for($submission)->create(['estimated_fee' => null]);
    $submission->shipments()->create(['direction' => 'outbound', 'amount' => '15.00']);

    $this->actingAs($user)
        ->get(route('submissions.invoice.create', [$team, $submission]))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('invoices/create')
            ->has('defaults.items', 2)
            ->where('defaults.items.0.unit_price', 40)
            ->where('defaults.items.0.quantity', 1)
            ->where('defaults.items.1.quantity', 1.5)
            ->where('defaults.items.1.unit_price', 60)
            ->where('defaults.shipping', 15)
            ->where('defaults.tax_rate', 13)
            ->where('shop.name', 'Slabworks')
            ->where('shop.currency', 'CAD'));
});

test('a teammate can download a one-off invoice pdf and nothing is persisted', function () {
    $user = User::factory()->create();
    $team = $user->currentTeam;
    BusinessSettings::factory()->for($team)->create(['company_name' => 'Slabworks']);
    $submission = Submission::factory()->for($team)->withSignedWaiver()->create();
    $tablesBefore = collect(['customers', 'submissions', 'cards', 'payments', 'shipments'])
        ->mapWithKeys(fn (string $table) => [$table => DB::table($table)->count()]);

    Illuminate\Support\Facades\View::composer('invoices.pdf', function (View $view): void {
        expect($view->getData())->toMatchArray([
            'subtotal' => 160.0,
            'tax' => 18.85,
            'total' => 178.85,
        ]);
    });

    $response = $this->actingAs($user)
        ->post(route('submissions.invoice.store', [$team, $submission]), [
            'invoice_number' => 'INV-TEST-1',
            'issued_at' => '2026-09-11',
            'items' => [
                ['description' => 'Charizard repair', 'quantity' => 1, 'unit_price' => 40],
                ['description' => 'Luffy (hourly)', 'quantity' => 1.5, 'unit_price' => 60],
            ],
            'shipping' => 15,
            'packaging' => 5,
            'handling' => 10,
            'tax_rate' => 13,
            'notes' => 'Thanks!',
        ]);

    $response->assertOk()
        ->assertHeader('content-type', 'application/pdf')
        ->assertDownload('inv-test-1.pdf');

    expect(substr($response->getContent(), 0, 4))->toBe('%PDF');

    collect(['customers', 'submissions', 'cards', 'payments', 'shipments'])
        ->each(fn (string $table) => expect(DB::table($table)->count())->toBe($tablesBefore[$table]));
});

test('an invoice needs at least one valid line item', function () {
    $user = User::factory()->create();
    $submission = Submission::factory()->for($user->currentTeam)->withSignedWaiver()->create();

    $this->actingAs($user)
        ->post(route('submissions.invoice.store', [$user->currentTeam, $submission]), [
            'items' => [],
            'tax_rate' => 200,
        ])
        ->assertSessionHasErrors(['items', 'tax_rate']);

    $this->actingAs($user)
        ->post(route('submissions.invoice.store', [$user->currentTeam, $submission]), [
            'items' => [['description' => '', 'quantity' => -1, 'unit_price' => 'free']],
        ])
        ->assertSessionHasErrors(['items.0.description', 'items.0.quantity', 'items.0.unit_price']);
});

test('the downloaded invoice preserves the recorded hourly fee', function (int $seconds, float $currentRate, float $fee) {
    $user = User::factory()->create();
    $team = $user->currentTeam;
    BusinessSettings::factory()->for($team)->hourly($currentRate)->create();
    $submission = Submission::factory()->for($team)->create();
    Card::factory()->for($submission)->hourly($seconds)->create(['estimated_fee' => $fee]);
    $items = $this->actingAs($user)->get(route('submissions.invoice.create', [$team, $submission]))
        ->assertOk()->inertiaProps('defaults.items');

    Illuminate\Support\Facades\View::composer('invoices.pdf', function (View $view) use ($fee): void {
        expect($view->getData()['total'])->toBe($fee);
    });

    $this->post(route('submissions.invoice.store', [$team, $submission]), ['items' => $items])
        ->assertOk()
        ->assertDownload();
})->with([
    'twenty minutes at sixty dollars per hour' => [1200, 60.0, 20.0],
    'an hour recorded at sixty dollars before a rate increase' => [3600, 90.0, 60.0],
]);

test('an invoice cannot be built for another shop submission', function () {
    $user = User::factory()->create();
    $foreign = Submission::factory()->withSignedWaiver()->create();

    $this->actingAs($user)
        ->get(route('submissions.invoice.create', [$user->currentTeam, $foreign]))
        ->assertNotFound();
});
