<?php

use App\Enums\TeamRole;
use App\Models\BusinessSettings;
use App\Models\CatalogCard;
use App\Models\Customer;
use App\Models\Estimate;
use App\Models\Inquiry;
use App\Models\ServiceWaiver;
use App\Models\User;
use App\Notifications\Inquiries\InquirySubmitted;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    config(['cardsmithos.inquiries.enabled' => true]);
});

test('a guest can submit catalog cards and separate damage photos without creating a customer', function () {
    Storage::fake('s3');
    config(['media-library.disk_name' => 's3']);
    $shop = BusinessSettings::factory()->listed()->create();
    $card = CatalogCard::factory()->create();

    $this->post(route('inquiry.store', $shop->store_slug), [
        'name' => 'Alex Morgan',
        'email' => 'Alex@Example.com',
        'instagram_handle' => '@alex',
        'cards' => [
            ['catalog_card_id' => $card->id, 'card_name' => 'Untrusted name', 'tcg' => 'pokemon', 'issues' => ['edge_lifts', 'whitening'], 'photos' => [UploadedFile::fake()->image('front.jpg')]],
            ['card_name' => 'Manual card', 'tcg' => 'other', 'issues' => ['whitening'], 'notes' => 'Back corner damage', 'photos' => [UploadedFile::fake()->image('back.png')]],
        ],
    ])->assertRedirect(route('inquiry.received', $shop->store_slug))->assertSessionHasNoErrors();

    $inquiry = Inquiry::query()->sole();
    expect($inquiry->getAttributes())->not->toHaveKey('instagram_handle')
        ->and($inquiry->team_id)->toBe($shop->team_id)
        ->and($inquiry->email)->toBe('alex@example.com')
        ->and($inquiry->cards[0]['name'])->toBe($card->name)
        ->and($inquiry->cards[0]['catalog_card_id'])->toBe($card->id)
        ->and($inquiry->cards[1]['name'])->toBe('Manual card')
        ->and($inquiry->cards[1])->not->toHaveKey('card_name')
        ->and($inquiry->cards[1]['notes'])->toBe('Back corner damage')
        ->and($inquiry->cards[0]['issues'])->toBe(['edge_lifts', 'whitening'])
        ->and($inquiry->cards[1]['issues'])->toBe(['whitening'])
        ->and($inquiry->customer_id)->toBeNull();
    $this->assertDatabaseCount('customers', 0);
    $photos = $inquiry->getMedia(Inquiry::PHOTOS_COLLECTION);
    expect($photos)->toHaveCount(2)
        ->and($photos[0]->getCustomProperty('card_index'))->toBe(0)
        ->and($photos[1]->getCustomProperty('card_index'))->toBe(1);
    foreach ($photos as $photo) {
        Storage::disk('s3')->assertExists($photo->getPathRelativeToRoot());
    }
    $this->get(route('inquiry.received', $shop->store_slug))->assertInertia(fn (Assert $page) => $page->component('inquiry/received'));
    $this->get(route('inquiry.create', $shop->store_slug))->assertInertia(fn (Assert $page) => $page
        ->where('contact.email', 'alex@example.com')
        ->missing('contact.instagram_handle'));
});

test('the shop sees the drop-off preference submitted with an inquiry', function (array $choice, bool $expected) {
    $owner = User::factory()->create();
    $shop = BusinessSettings::factory()->listed()->for($owner->currentTeam)->create();

    $this->post(route('inquiry.store', $shop->store_slug), [...inquiryInput(), ...$choice])->assertSessionHasNoErrors();
    $inquiry = $shop->team->inquiries()->sole();
    expect($inquiry->in_person_drop_off)->toBe($expected);
    $this->actingAs($owner)->get(route('inquiries.index', $shop->team))
        ->assertInertia(fn (Assert $page) => $page->where('inquiries.data.0.inPersonDropOff', $expected));
    $this->get(route('inquiries.show', [$shop->team, $inquiry]))
        ->assertInertia(fn (Assert $page) => $page->where('inquiry.inPersonDropOff', $expected));
})->with([
    'checked' => [['in_person_drop_off' => '1'], true],
    'unchecked' => [[], false],
]);

test('inquiry contact details and receipt are isolated by shop and session', function () {
    $first = BusinessSettings::factory()->listed()->create();
    $second = BusinessSettings::factory()->listed()->create();
    $this->withSession(['inquiry_contact' => [$first->id => ['email' => 'private@example.com']]])
        ->get(route('inquiry.create', $second->store_slug))
        ->assertInertia(fn (Assert $page) => $page->where('contact', null));
    $this->get(route('inquiry.received', $second->store_slug))->assertNotFound();
});

test('hidden shops cannot receive public inquiries', function () {
    $shop = BusinessSettings::factory()->create();
    $this->get(route('inquiry.create', $shop->store_slug))->assertNotFound();
    $this->post(route('inquiry.store', $shop->store_slug), inquiryInput())->assertNotFound();
    $this->assertDatabaseCount('inquiries', 0);
});

test('invalid inquiry data is rejected without saving records', function (array $changes, array $errors) {
    $shop = BusinessSettings::factory()->listed()->create();
    $this->post(route('inquiry.store', $shop->store_slug), array_replace(inquiryInput(), $changes))
        ->assertSessionHasErrors($errors);
    $this->assertDatabaseCount('inquiries', 0);
})->with([
    'required contact and cards' => [['name' => '', 'email' => '', 'cards' => []], ['name', 'email', 'cards']],
    'missing card name' => [['cards' => [['tcg' => 'pokemon', 'issues' => ['dents']]]], ['cards.0.card_name' => 'Enter a card name.']],
    'long card name' => [['cards' => [['card_name' => str_repeat('x', 256), 'tcg' => 'pokemon', 'issues' => ['dents']]]], ['cards.0.card_name']],
    'invalid drop-off choice' => [['in_person_drop_off' => 'invalid'], ['in_person_drop_off']],
    'invalid email' => [['email' => 'not-an-email'], ['email']],
    'missing catalog card' => [['cards' => [['card_name' => 'Card', 'tcg' => 'pokemon', 'catalog_card_id' => 99999]]], ['cards.0.catalog_card_id']],
    'invalid game' => [['cards' => [['card_name' => 'Card', 'tcg' => 'invalid']]], ['cards.0.tcg']],
    'too many cards' => [['cards' => array_fill(0, 21, ['card_name' => 'Card', 'tcg' => 'pokemon'])], ['cards']],
]);

test('damage uploads reject non-images and oversized files', function (string $kind) {
    $shop = BusinessSettings::factory()->listed()->create();
    $file = $kind === 'document' ? UploadedFile::fake()->create('damage.pdf', 100, 'application/pdf') : UploadedFile::fake()->image('large.jpg')->size(5121);
    $data = inquiryInput();
    $data['cards'][0]['photos'] = [$file];

    $this->post(route('inquiry.store', $shop->store_slug), $data)->assertSessionHasErrors('cards.0.photos.0');
    $this->assertDatabaseCount('inquiries', 0);
    $this->assertDatabaseCount('media', 0);
})->with(['document', 'oversized']);

test('confirming a signed waiver creates and links a customer once', function () {
    $user = User::factory()->create();
    $inquiry = Inquiry::factory()->for($user->currentTeam)->create(['email' => 'alex@example.com']);
    $waiver = ServiceWaiver::factory()->signed()->for($user->currentTeam)->create(['signer_email' => 'Alex@Example.com', 'signer_name' => 'Alex Morgan']);

    $this->actingAs($user)->post(route('inquiries.confirm', [$user->currentTeam, $inquiry]), ['service_waiver_id' => $waiver->id])
        ->assertSessionHasNoErrors()->assertRedirect();

    $customer = Customer::query()->sole();
    expect($customer->name)->toBe('Alex Morgan')
        ->and($customer->platform)->toBeNull()
        ->and($customer->handle)->toBeNull();
    expect($inquiry->fresh())->customer_id->toBe($customer->id)
        ->service_waiver_id->toBe($waiver->id)
        ->confirmed_by->toBe($user->id)
        ->confirmed_at->not->toBeNull();
    expect($waiver->fresh()->customer_id)->toBe($customer->id);
    $this->post(route('inquiries.confirm', [$user->currentTeam, $inquiry]), ['service_waiver_id' => $waiver->id])
        ->assertSessionHasErrors('service_waiver_id');
    $this->assertDatabaseCount('customers', 1);
});

test('an existing customer must be selected to avoid creating duplicates', function () {
    $user = User::factory()->create();
    $inquiry = Inquiry::factory()->for($user->currentTeam)->create();
    $customer = Customer::factory()->for($user->currentTeam)->create(['email' => $inquiry->email]);
    $waiver = ServiceWaiver::factory()->signed()->for($user->currentTeam)->create(['signer_email' => $inquiry->email]);
    $url = route('inquiries.confirm', [$user->currentTeam, $inquiry]);

    $this->actingAs($user)->post($url, ['service_waiver_id' => $waiver->id])->assertSessionHasErrors('customer_id');
    expect($inquiry->fresh()->confirmed_at)->toBeNull();
    $this->post($url, ['service_waiver_id' => $waiver->id, 'customer_id' => $customer->id])->assertSessionHasNoErrors();
    expect($inquiry->fresh()->customer_id)->toBe($customer->id);
    expect($waiver->fresh()->customer_id)->toBe($customer->id);
    $this->assertDatabaseCount('customers', 1);
});

test('a waiver already assigned to a customer reuses that customer', function () {
    $user = User::factory()->create();
    $customer = Customer::factory()->for($user->currentTeam)->create();
    $waiver = ServiceWaiver::factory()->signed()->forCustomer($customer)->create();
    $inquiry = Inquiry::factory()->for($user->currentTeam)->create(['email' => $waiver->signer_email]);

    $this->actingAs($user)->post(route('inquiries.confirm', [$user->currentTeam, $inquiry]), ['service_waiver_id' => $waiver->id])->assertSessionHasNoErrors();

    expect($inquiry->fresh()->customer_id)->toBe($customer->id);
    $this->assertDatabaseCount('customers', 1);
});

test('unsigned or different-email waivers cannot be confirmed', function (bool $signed) {
    $user = User::factory()->create();
    $inquiry = Inquiry::factory()->for($user->currentTeam)->create();
    $waiver = ServiceWaiver::factory()->for($user->currentTeam)->create([
        'signed_at' => $signed ? now() : null,
        'signer_email' => $signed ? 'different@example.com' : $inquiry->email,
    ]);

    $this->actingAs($user)->post(route('inquiries.confirm', [$user->currentTeam, $inquiry]), ['service_waiver_id' => $waiver->id])->assertSessionHasErrors('service_waiver_id');

    expect($inquiry->fresh()->confirmed_at)->toBeNull();
    $this->assertDatabaseCount('customers', 0);
})->with([true, false]);

test('inquiry review only exposes matching records in the current shop', function () {
    $user = User::factory()->create();
    $inquiry = Inquiry::factory()->for($user->currentTeam)->create();
    $waiver = ServiceWaiver::factory()->signed()->for($user->currentTeam)->create(['signer_email' => $inquiry->email]);
    ServiceWaiver::factory()->signed()->create(['signer_email' => $inquiry->email]);
    ServiceWaiver::factory()->signed()->for($user->currentTeam)->create(['signer_email' => 'different@example.com']);
    Inquiry::factory()->create();

    $this->actingAs($user)->get(route('inquiries.show', [$user->currentTeam, $inquiry]))
        ->assertInertia(fn (Assert $page) => $page->component('inquiries/show')->has('waivers', 1)->where('waivers.0.id', $waiver->id)->has('inquiry.cards', 1)->missing('inquiry.instagramHandle'));
    $this->get(route('inquiries.index', $user->currentTeam))->assertInertia(fn (Assert $page) => $page->has('inquiries.data', 1));
});

test('cross-shop inquiries and waivers cannot be accessed or linked', function () {
    $user = User::factory()->create();
    $otherInquiry = Inquiry::factory()->create();
    $inquiry = Inquiry::factory()->for($user->currentTeam)->create();
    $waiver = ServiceWaiver::factory()->signed()->create(['signer_email' => $inquiry->email]);

    $this->actingAs($user)->get(route('inquiries.show', [$user->currentTeam, $otherInquiry]))->assertNotFound();
    $this->post(route('inquiries.confirm', [$user->currentTeam, $otherInquiry]), ['service_waiver_id' => $waiver->id])->assertNotFound();
    $this->post(route('inquiries.confirm', [$user->currentTeam, $inquiry]), ['service_waiver_id' => $waiver->id])->assertNotFound();
    expect($inquiry->fresh()->confirmed_at)->toBeNull();
    $this->assertDatabaseCount('customers', 0);
});

test('guest review and confirmation require login', function () {
    $inquiry = Inquiry::factory()->create();
    $this->get(route('inquiries.show', [$inquiry->team, $inquiry]))->assertRedirect(route('login'));
    $this->post(route('inquiries.confirm', [$inquiry->team, $inquiry]))->assertRedirect(route('login'));
});

/** @return array<string, mixed> */
function inquiryInput(): array
{
    return ['name' => 'Alex', 'email' => 'alex@example.com', 'cards' => [['card_name' => 'Charizard', 'tcg' => 'pokemon', 'issues' => ['dents']]]];
}

test('the public catalog search returns card images without revealing shop records', function () {
    Storage::fake('s3');
    config(['services.scrydex.images' => true]);
    $shop = BusinessSettings::factory()->listed()->create();
    $card = CatalogCard::factory()->create(['name' => 'Charizard', 'game' => 'pokemon', 'image_path' => 'catalog/charizard.jpg']);

    $this->postJson(route('inquiry.search', $shop->store_slug), ['q' => 'Charizard', 'tcg' => 'pokemon'])
        ->assertJsonPath('cards.0.id', $card->id)
        ->assertJsonPath('cards.0.imageUrl', fn ($url) => is_string($url) && str_contains($url, 'catalog/charizard.jpg'));
});

test('review shows catalog images and damage photos on the correct cards', function () {
    Storage::fake('s3');
    config(['media-library.disk_name' => 's3', 'services.scrydex.images' => true]);
    $user = User::factory()->create();
    $card = CatalogCard::factory()->create(['image_path' => 'catalog/front.jpg']);
    $inquiry = Inquiry::factory()->for($user->currentTeam)->create(['cards' => [
        ['catalog_card_id' => $card->id, 'name' => $card->name, 'tcg' => 'pokemon'],
        ['catalog_card_id' => null, 'name' => 'Second card', 'tcg' => 'pokemon'],
    ]]);
    $photo = $inquiry->addMedia(UploadedFile::fake()->image('damage.jpg'))->withCustomProperties(['card_index' => 1])->toMediaCollection(Inquiry::PHOTOS_COLLECTION);

    $this->actingAs($user)->get(route('inquiries.show', [$user->currentTeam, $inquiry]))
        ->assertInertia(fn (Assert $page) => $page
            ->where('inquiry.cards.0.imageUrl', fn ($url) => is_string($url) && str_contains($url, 'catalog/front.jpg'))
            ->where('inquiry.cards.0.issueLabels', [])
            ->has('inquiry.cards.0.photos', 0)
            ->has('inquiry.cards.1.photos', 1)
            ->where('inquiry.cards.1.photos.0.id', $photo->id));
    Storage::disk('s3')->assertExists($photo->getPathRelativeToRoot());
});

test('shops can review inquiries a year after signing up', function () {
    $user = User::factory()->create();
    $this->travel(1)->years();
    $inquiry = Inquiry::factory()->for($user->currentTeam)->create();

    $this->actingAs($user)->get(route('inquiries.show', [$user->currentTeam, $inquiry]))->assertOk();
});

test('a customer from another shop cannot be selected when confirming', function () {
    $user = User::factory()->create();
    $inquiry = Inquiry::factory()->for($user->currentTeam)->create();
    $waiver = ServiceWaiver::factory()->signed()->for($user->currentTeam)->create(['signer_email' => $inquiry->email]);
    $customer = Customer::factory()->create(['email' => $inquiry->email]);

    $this->actingAs($user)->post(route('inquiries.confirm', [$user->currentTeam, $inquiry]), [
        'service_waiver_id' => $waiver->id, 'customer_id' => $customer->id,
    ])->assertNotFound();
    expect($inquiry->fresh()->confirmed_at)->toBeNull();
    expect($waiver->fresh()->customer_id)->toBeNull();
});

test('catalog searches do not consume the inquiry submission allowance', function () {
    $shop = BusinessSettings::factory()->listed()->create();

    for ($attempt = 0; $attempt < 6; $attempt++) {
        $this->postJson(route('inquiry.search', $shop->store_slug), ['q' => 'Charizard', 'tcg' => 'pokemon'])->assertOk();
    }

    $this->post(route('inquiry.store', $shop->store_slug), inquiryInput())
        ->assertRedirect(route('inquiry.received', $shop->store_slug));
    $this->assertDatabaseCount('inquiries', 1);
});

test('inquiry submissions remain limited independently of card searches', function () {
    $shop = BusinessSettings::factory()->listed()->create();

    for ($attempt = 0; $attempt < 5; $attempt++) {
        $this->post(route('inquiry.store', $shop->store_slug), inquiryInput())
            ->assertRedirect(route('inquiry.received', $shop->store_slug));
    }

    $this->post(route('inquiry.store', $shop->store_slug), inquiryInput())->assertTooManyRequests();
    $this->assertDatabaseCount('inquiries', 5);
    $this->postJson(route('inquiry.search', $shop->store_slug), ['q' => 'Charizard', 'tcg' => 'pokemon'])->assertOk();
});

test('a new inquiry emails only the shop owner with contact details and a review link', function () {
    Notification::fake();
    $owner = User::factory()->create();
    $member = User::factory()->create();
    $shop = BusinessSettings::factory()->listed()->for($owner->currentTeam)->create(['company_name' => 'Slabworks']);
    $shop->team->members()->attach($member, ['role' => TeamRole::Member->value]);

    $this->post(route('inquiry.store', $shop->store_slug), inquiryInput())->assertSessionHasNoErrors()->assertRedirect();

    $inquiry = Inquiry::query()->sole();
    Notification::assertSentTo($owner, InquirySubmitted::class, function (InquirySubmitted $notification, array $channels) use ($owner, $inquiry): bool {
        $mail = $notification->toMail($owner);
        $lines = implode(' ', $mail->introLines);

        return $channels === ['mail']
            && $notification->inquiry->is($inquiry)
            && $notification->afterCommit === true
            && $mail->subject === 'New inquiry from Alex'
            && str_contains($lines, 'Alex (alex@example.com) submitted an inquiry to Slabworks.')
            && str_contains($lines, 'Cards to review: 1.')
            && $mail->actionUrl === route('inquiries.show', [$inquiry->team, $inquiry]);
    });
    Notification::assertCount(1);
    Notification::assertNotSentTo($member, InquirySubmitted::class);
});

test('an invalid inquiry does not notify the shop owner', function () {
    Notification::fake();
    $owner = User::factory()->create();
    $shop = BusinessSettings::factory()->listed()->for($owner->currentTeam)->create();

    $this->post(route('inquiry.store', $shop->store_slug), [])->assertSessionHasErrors(['name', 'email', 'cards']);

    Notification::assertNothingSent();
    $this->assertDatabaseCount('inquiries', 0);
});

test('damage pins are saved with their photo and shown to the owning shop', function () {
    Storage::fake('s3');
    Notification::fake();
    config(['media-library.disk_name' => 's3']);
    $owner = User::factory()->create();
    $shop = BusinessSettings::factory()->listed()->for($owner->currentTeam)->create();
    $pins = [['x' => 0.25, 'y' => 0.75, 'label' => 'Crease near corner']];
    $input = inquiryInput();
    $input['cards'][0]['photos'] = [UploadedFile::fake()->image('front.jpg'), UploadedFile::fake()->image('back.jpg')];
    $input['cards'][0]['photo_annotations'] = [1 => [['x' => '0.25', 'y' => '0.75', 'label' => 'Crease near corner']]];

    $this->post(route('inquiry.store', $shop->store_slug), $input)
        ->assertRedirect(route('inquiry.received', $shop->store_slug))->assertSessionHasNoErrors();

    $inquiry = Inquiry::query()->sole();
    $photos = $inquiry->getMedia(Inquiry::PHOTOS_COLLECTION);
    expect($photos[0]->getCustomProperty('annotations'))->toBe([]);
    expect($photos[1]->getCustomProperty('annotations'))->toBe($pins);
    expect($inquiry->cards[0])->not->toHaveKey('photo_annotations');
    $this->actingAs($owner)->get(route('inquiries.show', [$owner->currentTeam, $inquiry]))
        ->assertInertia(fn (Assert $page) => $page
            ->where('inquiry.cards.0.photos.0.annotations', [])
            ->where('inquiry.cards.0.photos.1.annotations.0.label', 'Crease near corner')
            ->where('inquiry.cards.0.photos.1.annotations.0.x', 0.25));
    Notification::assertSentTo($owner, InquirySubmitted::class);
});

test('invalid damage pins cannot be saved', function (array $pins, string $error, bool $upload) {
    Notification::fake();
    Storage::fake('s3');
    config(['media-library.disk_name' => 's3']);
    $shop = BusinessSettings::factory()->listed()->create();
    $input = inquiryInput();
    $input['cards'][0]['photo_annotations'] = [0 => $pins];
    if ($upload) {
        $input['cards'][0]['photos'] = [UploadedFile::fake()->image('front.jpg')];
    }

    $this->post(route('inquiry.store', $shop->store_slug), $input)->assertSessionHasErrors($error);

    $this->assertDatabaseCount('inquiries', 0);
    $this->assertDatabaseCount('media', 0);
    Notification::assertNothingSent();
})->with([
    'outside photo' => [[['x' => 1.1, 'y' => 0.5, 'label' => 'Crease']], 'cards.0.photo_annotations.0.0.x', true],
    'missing description' => [[['x' => 0.1, 'y' => 0.5, 'label' => '']], 'cards.0.photo_annotations.0.0.label', true],
    'unknown properties' => [[['x' => 0.1, 'y' => 0.5, 'label' => 'Crease', 'completed' => true]], 'cards.0.photo_annotations.0.0', true],
    'too many pins' => [array_fill(0, 31, ['x' => 0.1, 'y' => 0.5, 'label' => 'Crease']), 'cards.0.photo_annotations.0', true],
    'no uploaded photo' => [[['x' => 0.1, 'y' => 0.5, 'label' => 'Crease']], 'cards.0.photo_annotations.0', false],
]);

test('customers must select valid issues for every card and explain other issues', function (array $changes, string $error, ?string $message) {
    Notification::fake();
    $shop = BusinessSettings::factory()->listed()->create();
    $input = inquiryInput();
    $input['cards'][0] = array_replace($input['cards'][0], $changes);
    if ($changes === []) {
        unset($input['cards'][0]['issues']);
    }

    $response = $this->post(route('inquiry.store', $shop->store_slug), $input);

    $response->assertSessionHasErrors($message === null ? [$error] : [$error => $message]);
    $this->assertDatabaseCount('inquiries', 0);
    Notification::assertNothingSent();
})->with([
    'no selection' => [[], 'cards.0.issues', 'Select at least one issue for each card.'],
    'empty selection' => [['issues' => []], 'cards.0.issues', 'Select at least one issue for each card.'],
    'unknown issue' => [['issues' => ['unlisted']], 'cards.0.issues.0', 'Select a listed card issue.'],
    'duplicate selection' => [['issues' => ['dents', 'dents']], 'cards.0.issues', 'Select each issue only once.'],
    'non list selection' => [['issues' => ['damage' => 'dents']], 'cards.0.issues', null],
    'text instead of list' => [['issues' => 'dents'], 'cards.0.issues', null],
    'other without description' => [['issues' => ['other']], 'cards.0.notes', 'Describe the other issue with this card.'],
    'other with blank description' => [['issues' => ['other'], 'notes' => '   '], 'cards.0.notes', 'Describe the other issue with this card.'],
]);

test('every card needs its own issue selection', function () {
    $shop = BusinessSettings::factory()->listed()->create();
    $input = inquiryInput();
    $input['cards'][] = ['card_name' => 'Second card', 'tcg' => 'pokemon'];

    $this->post(route('inquiry.store', $shop->store_slug), $input)
        ->assertSessionHasErrors(['cards.1.issues' => 'Select at least one issue for each card.']);

    $this->assertDatabaseCount('inquiries', 0);
});

test('issue selections and other descriptions are available to the shop reviewing an inquiry', function () {
    Notification::fake();
    $owner = User::factory()->create();
    $shop = BusinessSettings::factory()->listed()->for($owner->currentTeam)->create();
    $input = inquiryInput();
    $input['cards'][0]['issues'] = ['edge_lifts', 'warping', 'other'];
    $input['cards'][0]['notes'] = 'Ink transfer on the back.';

    $this->post(route('inquiry.store', $shop->store_slug), $input)
        ->assertRedirect(route('inquiry.received', $shop->store_slug))->assertSessionHasNoErrors();

    $inquiry = Inquiry::query()->sole();
    expect($inquiry->cards[0]['issues'])->toBe(['edge_lifts', 'warping', 'other']);
    expect($inquiry->cards[0]['notes'])->toBe('Ink transfer on the back.');
    $this->actingAs($owner)->get(route('inquiries.show', [$owner->currentTeam, $inquiry]))
        ->assertInertia(fn (Assert $page) => $page
            ->where('inquiry.cards.0.issueLabels', ['Edge lifts', 'Warping / curling', 'Other issue']));
});

test('review omits stored links to another shop customer or unsigned waiver', function () {
    $owner = User::factory()->create();
    $otherCustomer = Customer::factory()->create();
    $otherWaiver = ServiceWaiver::factory()->forCustomer($otherCustomer)->create();
    $inquiry = Inquiry::factory()->for($owner->currentTeam)->for($otherCustomer)->for($otherWaiver, 'waiver')->create();
    ServiceWaiver::factory()->for($owner->currentTeam)->for($otherCustomer)->signed()->create(['signer_email' => $inquiry->email]);

    $this->actingAs($owner)->get(route('inquiries.show', [$owner->currentTeam, $inquiry]))
        ->assertInertia(fn (Assert $page) => $page
            ->where('inquiry.waiverId', null)->where('inquiry.waiverSigningUrl', null)
            ->where('inquiry.customer', null)->where('waivers', []));
});

test('estimates listed through a shared waiver never point to a foreign source inquiry', function () {
    $owner = User::factory()->create();
    $team = $owner->currentTeam;
    $waiver = ServiceWaiver::factory()->for($team)->signed()->create();
    $inquiry = Inquiry::factory()->for($team)->for($waiver, 'waiver')->create();
    $otherInquiry = Inquiry::factory()->create();
    $estimate = Estimate::factory()->for($team)->for($waiver, 'waiver')->for($otherInquiry)->create();

    $this->actingAs($owner)->get(route('inquiries.show', [$team, $inquiry]))
        ->assertInertia(fn (Assert $page) => $page
            ->where('estimates.0.id', $estimate->id)->where('estimates.0.inquiry_id', null));
});
