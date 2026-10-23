<?php

namespace App\Notifications\Waivers;

use App\Enums\Tcg;
use App\Models\ServiceWaiver;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Support\HtmlString;

trait IncludesCardRoster
{
    private function appendCardRoster(MailMessage $message, ServiceWaiver $waiver, string $heading): void
    {
        if ($waiver->card_roster !== null && $waiver->card_roster !== []) {
            $message->line(new HtmlString('<h2>'.e($heading).'</h2>'));

            foreach ($waiver->card_roster as $index => $card) {
                $details = array_filter([
                    Tcg::tryFrom($card['tcg'])?->label() ?? $card['tcg'],
                    $card['set_name'] ?? null,
                    $card['collector_number'] ?? null,
                ]);

                $cardHtml = '<p style="page-break-inside:avoid"><strong>'
                    .e(($index + 1).'. '.$card['name']).'</strong><br>'
                    .e(implode(' · ', $details));

                if (filled($card['notes'] ?? null)) {
                    $cardHtml .= '<br><strong>'.e(__('Condition notes:')).'</strong> '
                        .nl2br(e($card['notes']));
                }

                $message->line(new HtmlString($cardHtml.'</p>'));
            }
        }

    }
}
