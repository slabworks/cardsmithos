<?php

use App\Models\TeamInvitation;
use Illuminate\Support\Facades\Notification;

test('the registration page is unavailable', function () {
    $this->get('/register')->assertNotFound();
});

test('a team invitation does not unlock registration', function () {
    $invitation = TeamInvitation::factory()->create();

    $this->get('/register?invitation='.$invitation->code)->assertNotFound();
});

test('new users cannot register', function () {
    Notification::fake();

    $this->post('/register', [
        'name' => 'Test User',
        'email' => 'test@example.com',
        'password' => 'password',
        'password_confirmation' => 'password',
    ])->assertNotFound();

    $this->assertGuest();
    $this->assertDatabaseMissing('users', ['email' => 'test@example.com']);
    Notification::assertNothingSent();
});
