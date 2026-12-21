<?php

use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;

test('the home page redirects to login', function () {
    $this->get(route('home'))->assertRedirectToRoute('login');
});

test('the login page receives the configured Discord invite', function () {
    $invite = 'https://discord.gg/test-invite';
    config(['cardsmithos.discord_invite_url' => $invite]);

    $this->get(route('login'))->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('discordInviteUrl', $invite));
});

test('signed in users reach their dashboard through the home page', function () {
    $user = User::factory()->create();

    $this->actingAs($user)->followingRedirects()->get(route('home'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('dashboard'));
});
