<?php

namespace App\Console\Commands;

use App\Actions\Inquiries\CanadaPostBoxPrices;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\RequestException;
use RuntimeException;

#[Signature('shipping:refresh-prices')]
#[Description('Check Canada Post published flat rate box prices for inquiry estimates')]
class RefreshShippingPrices extends Command
{
    public function handle(CanadaPostBoxPrices $prices): int
    {
        try {
            $snapshot = $prices->refresh();
        } catch (ConnectionException|RequestException|RuntimeException $exception) {
            report($exception);
            $this->components->error('Shipping prices were not refreshed. Previous estimates are unchanged.');

            return self::FAILURE;
        }

        $this->components->info('Checked Canada Post prices on '.$snapshot['checkedAt'].'.');
        foreach ($snapshot['boxes'] as $box) {
            $this->line($box['label'].': $'.number_format($box['price'], 2).' CAD');
        }

        return self::SUCCESS;
    }
}
