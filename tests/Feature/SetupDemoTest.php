<?php

use App\Models\Card;
use App\Models\Media;
use App\Models\User;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;

test('local setup seeds offline and restores missing demo photos without duplicating shop data', function () {
    Http::preventStrayRequests();
    Storage::fake(Media::diskName());

    $this->artisan('app:setup')->assertSuccessful();
    $card = Card::query()->where('name', 'Moon Atlas practice card')->sole();
    $total = Card::query()->count();
    $photos = $card->getMedia(Card::PHOTOS_COLLECTION);
    expect($photos->pluck('file_name')->all())->toBe(['moon-atlas-before.jpg', 'moon-atlas-after.jpg']);
    foreach ($photos as $photo) {
        Storage::disk(Media::diskName())->assertExists($photo->getPathRelativeToRoot());
    }
    $photos->last()->delete();
    $this->artisan('app:setup')->assertSuccessful();

    expect(Card::query()->count())->toBe($total)
        ->and($card->fresh()->getMedia(Card::PHOTOS_COLLECTION))->toHaveCount(2);
    Http::assertNothingSent();
});

test('demo setup refuses production before creating a login', function () {
    $this->app->detectEnvironment(fn () => 'production');
    $this->artisan('app:setup')->assertFailed();
    expect(User::count())->toBe(0);
});

test('a requested catalog refresh reports missing credentials and leaves the demo usable', function () {
    Storage::fake(Media::diskName());
    Http::preventStrayRequests();
    config(['services.scrydex.key' => null, 'services.scrydex.team_id' => null]);

    $this->artisan('app:setup', ['--catalog' => true])->assertFailed();
    $this->artisan('app:setup')->assertSuccessful();
    expect(Card::query()->where('name', 'Moon Atlas practice card')->count())->toBe(1);
    Http::assertNothingSent();
});
