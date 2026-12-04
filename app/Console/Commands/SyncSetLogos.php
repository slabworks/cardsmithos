<?php

namespace App\Console\Commands;

use App\Catalog\CatalogGames;
use App\Catalog\ScrydexClient;
use App\Catalog\SetArtwork;
use App\Models\CatalogSet;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('sets:sync-logos')]
#[Description('Refresh Scrydex logos and symbols for existing catalog sets without importing cards')]
class SyncSetLogos extends Command
{
    public function handle(ScrydexClient $client, SetArtwork $artwork): int
    {
        if (blank(config('services.scrydex.key')) || blank(config('services.scrydex.team_id'))) {
            $this->error('Configure SCRYDEX_API_KEY and SCRYDEX_TEAM_ID before syncing.');

            return self::FAILURE;
        }
        $updated = 0;
        $matched = 0;
        foreach (CatalogGames::enabled() as $game) {
            $sets = CatalogSet::query()->where('game', $game)->get()->keyBy('external_id');
            $prefix = CatalogGames::prefix($game);
            if ($sets->isEmpty() || $prefix === null) {
                continue;
            }
            foreach ($client->expansions($prefix) as $expansion) {
                $id = $expansion['id'] ?? null;
                if (! is_string($id) && ! is_int($id)) {
                    continue;
                }
                $set = $sets->get($id);
                if (! $set) {
                    continue;
                }
                $matched++;
                $artwork->fill($set, $expansion);
                if ($set->isDirty()) {
                    $set->save();
                    $updated++;
                }
            }
        }
        $this->info("Matched {$matched} existing Scrydex sets. Updated artwork on {$updated}.");

        return self::SUCCESS;
    }
}
