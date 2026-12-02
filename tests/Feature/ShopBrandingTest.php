<?php

use App\Models\Card;
use App\Models\Estimate;
use App\Models\Submission;
use App\Models\User;
use App\Notifications\Estimates\EstimatePublished;
use App\Support\ShopMail;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

test('a shop logo follows the owning shop across its workspace, public pages and mail', function () {
    Storage::fake('local');
    $owner = User::factory()->create();
    $shop = $owner->currentTeam;
    $other = User::factory()->create();
    $profile = ['currency' => 'CAD', 'company_name' => 'Oak Cards', 'store_slug' => 'oak-cards', 'is_listed_in_directory' => true];

    $this->actingAs($owner)->post(route('shop.update', $shop), [
        ...$profile, '_method' => 'PATCH', 'logo' => UploadedFile::fake()->image('oak.png'),
    ])->assertSessionHasNoErrors()->assertRedirect();

    $settings = $shop->settings();
    $url = $settings->logoUrl();
    expect($url)->toBeString();
    $this->get(route('dashboard', $shop))->assertOk()->assertInertia(fn ($page) => $page->where('workspaceBrand.logoUrl', $url));

    $this->actingAs($other)->patch(route('shop.update', $shop), [...$profile, 'remove_logo' => true])->assertForbidden();
    $this->get(route('directory.index'))->assertOk()->assertInertia(fn ($page) => $page->where('shops.data.0.logoUrl', $url));
    $this->get(route('directory.show', 'oak-cards'))->assertOk()->assertInertia(fn ($page) => $page->where('shop.logoUrl', $url));
    $submission = Submission::factory()->for($shop)->create();
    $this->get($submission->portalUrl())->assertOk()->assertInertia(fn ($page) => $page->where('shop.logoUrl', $url));
    $this->get($url)->assertOk()->assertHeader('Content-Type', 'image/png');
    $estimate = Estimate::factory()->for($shop)->sent()->create();
    $mail = (new EstimatePublished($estimate))->toMail($owner);
    expect($mail->render()->toHtml())->toContain($url, 'Oak Cards', 'Your estimate is ready.')
        ->and($mail->from)->toBe([config('mail.from.address'), 'Oak Cards'])
        ->and($settings->invoiceLogoDataUri())->toStartWith('data:image/png;base64,')
        ->and(ShopMail::message($other->currentTeam)->render()->toHtml())->not->toContain($url);

    $this->actingAs($owner)->patch(route('shop.update', $shop), [...$profile, 'logo' => UploadedFile::fake()->image('replacement.jpg')])->assertSessionHasNoErrors();
    $replacement = $settings->fresh()->logoUrl();
    expect($replacement)->toBeString()->not->toBe($url);
    $this->get($url)->assertNotFound();
    $this->patch(route('shop.update', $shop), [...$profile, 'remove_logo' => true])->assertSessionHasNoErrors();
    $this->get($replacement)->assertNotFound();
});

test('only logo images can be uploaded or served through the branding endpoint', function () {
    Storage::fake('local');
    $owner = User::factory()->create();
    $this->actingAs($owner)->patch(route('shop.update', $owner->currentTeam), [
        'currency' => 'USD', 'logo' => UploadedFile::fake()->create('text.pdf', 10, 'application/pdf'),
    ])->assertSessionHasErrors('logo');

    $media = Card::factory()->create()->addMedia(UploadedFile::fake()->image('private.png'))->toMediaCollection(Card::PHOTOS_COLLECTION);
    $this->get(route('shop-logo', $media->uuid))->assertNotFound();
});
