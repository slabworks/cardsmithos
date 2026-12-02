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

        return ShopMail::message($submission->team)
            ->subject($this->treatment->stage->label().' timer finished — '.$card->name)
            ->line($this->treatment->stage->label().' timer finished for '.$card->name.' (card #'.$card->team_number.') at '.$submission->team->name.'.')
            ->line('Check the card, then finish treatment, start another stage, or set another reminder. The treatment is still active.')
            ->action('Open card treatment', route('submissions.cards.edit', [$submission->team, $submission, $card]).'#treatments');
    }
}
