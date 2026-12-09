<?php

namespace App\Notifications\Cards;

use App\Models\CardTreatment;
use App\Support\ShopMail;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** Delivered synchronously inside the reminder job so failed sends can be retried. */
class TreatmentReminder extends Notification
{
    public function __construct(public CardTreatment $treatment) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $card = $this->treatment->card;
        $submission = $card->submission;

        $label = $this->treatment->technique ?? $this->treatment->stage->label();

        return ShopMail::message($submission->team)
            ->subject($label.' timer finished — '.$card->name)
            ->line($label.' timer finished for '.$card->name.' (card #'.$card->id.') at '.$submission->team->name.'.')
            ->line($this->treatment->technique ? 'Check the card and update the technique worksheet or set another reminder.' : 'Check the card, then finish treatment, start another stage, or set another reminder. The treatment is still active.')
            ->action('Open card treatment', route('submissions.cards.edit', [$submission->team, $submission, $card]).'#treatments');
    }
}
