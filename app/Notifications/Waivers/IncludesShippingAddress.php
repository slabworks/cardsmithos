<?php

namespace App\Notifications\Waivers;

use Illuminate\Support\HtmlString;

trait IncludesShippingAddress
{
    private function shippingAddressPanel(string $address): HtmlString
    {
        $lines = collect(preg_split('/\R/', $address) ?: [])
            ->map(fn (string $line): string => e(trim($line)))
            ->filter(fn (string $line): bool => $line !== '')
            ->implode("<br>\n");

        return new HtmlString(
            '<table class="panel" width="100%" cellpadding="0" cellspacing="0" role="presentation">'
            .'<tr><td class="panel-content"><table width="100%" cellpadding="0" cellspacing="0" role="presentation">'
            .'<tr><td class="panel-item">'.$lines.'</td></tr>'
            .'</table></td></tr></table>'
        );
    }
}
