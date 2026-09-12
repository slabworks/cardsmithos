<?php

use App\Models\User;
use Laravel\Fortify\Features;
use Symfony\Component\Mailer\Bridge\Postmark\Transport\PostmarkApiTransport;
use Symfony\Component\Mime\Email;

test('builds the Postmark API transport', function () {
    config(['services.postmark.key' => 'test-postmark-key']);

    $transport = app('mail.manager')->mailer('postmark')->getSymfonyTransport();

    expect($transport)->toBeInstanceOf(PostmarkApiTransport::class);
});

test('sends password reset mail from the Cardsmith OS address', function () {
    $this->skipUnlessFortifyHas(Features::resetPasswords());

    $user = User::factory()->create();

    $this->post(route('password.email'), ['email' => $user->email])
        ->assertSessionHas('status');

    $sent = app('mail.manager')->mailer()->getSymfonyTransport()->messages()->first();
    $message = $sent->getOriginalMessage();
    $from = $message->getFrom()[0];

    expect($message)->toBeInstanceOf(Email::class);
    expect($from->getAddress())->toBe('hello@cardsmithos.com');
    expect($from->getName())->toBe('CardsmithOS');
});
