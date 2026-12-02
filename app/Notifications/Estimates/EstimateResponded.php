<?php

namespace App\Notifications\Estimates;

use App\Enums\EstimateDecision;
use App\Models\Estimate;
use App\Models\User;
use App\Support\ShopMail;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class EstimateResponded extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public Estimate $estimate) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function shouldSend(object $notifiable, string $channel): bool
    {
        $estimate = $this->estimate->fresh('team');

        return $estimate !== null
            && $notifiable instanceof User
            && $notifiable->belongsToTeam($estimate->team);
    }

    public function toMail(object $notifiable): MailMessage
    {
        $estimate = $this->estimate->loadMissing(['items', 'team']);
        $approved = $estimate->items->where('decision', EstimateDecision::Approved)->count();
        $declined = $estimate->items->count() - $approved;

        return ShopMail::message($estimate->team)
            ->subject($estimate->signer_name.' responded to their repair estimate')
            ->line($approved.' card(s) approved and '.$declined.' declined.')
            ->action('Review decisions', route('estimates.show', [$estimate->team, $estimate]));
    }
}
