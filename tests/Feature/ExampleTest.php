<?php

use Inertia\Testing\AssertableInertia as Assert;

test('the home page receives the configured Discord invite', function () {
    $invite = 'https://discord.gg/test-invite';
    config(['cardsmithos.discord_invite_url' => $invite]);

    $this->get(route('home'))->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('discordInviteUrl', $invite));
});
