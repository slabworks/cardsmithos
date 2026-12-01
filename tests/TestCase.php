<?php

namespace Tests;

use Illuminate\Cache\RedisStore;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use Laravel\Fortify\Features;

abstract class TestCase extends BaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        if (config('cache.default') === 'redis' || config('session.driver') === 'redis') {
            // Redis outlives each test application, so namespace its state per test.
            $store = Cache::store('redis')->getStore();

            if ($store instanceof RedisStore) {
                $store->setPrefix('cardsmithos-test:'.Str::uuid().':');
            }
        }

        $this->withoutVite();
    }

    protected function skipUnlessFortifyHas(string $feature, ?string $message = null): void
    {
        if (! Features::enabled($feature)) {
            $this->markTestSkipped($message ?? "Fortify feature [{$feature}] is not enabled.");
        }
    }
}
