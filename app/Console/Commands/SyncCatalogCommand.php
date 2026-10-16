<?php

namespace App\Console\Commands;

use App\Catalog\CatalogGames;
use App\Catalog\SyncCatalog;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('catalog:sync {--limit= : Maximum cards to write this run} {--exclude=* : Game to skip}')]
#[Description('Fetch new Scrydex sets and cards, starting with Pokémon')]
class SyncCatalogCommand extends Command
{
    /**
     * Execute the console command.
     */
    public function handle(SyncCatalog $sync): int
    {
        if (! $this->credentialsAreConfigured()) {
            $this->components->error('Set SCRYDEX_API_KEY and SCRYDEX_TEAM_ID before syncing the catalog.');

            return self::FAILURE;
        }

        $exclude = $this->excludedGames();

        if ($exclude === null) {
            return self::FAILURE;
        }

        $limit = $this->limit();

        if ($limit === false) {
            return self::FAILURE;
        }

        $result = $sync->sync($limit, $exclude, function (string $message): void {
            $this->components->info($message);
        });

        $this->components->info("Wrote {$result['cardsWritten']} cards. Synced {$result['setsSynced']} sets. Skipped {$result['setsSkipped']} sets already stored.");

        return self::SUCCESS;
    }

    private function credentialsAreConfigured(): bool
    {
        $key = config('services.scrydex.key');
        $teamId = config('services.scrydex.team_id');

        return is_string($key) && $key !== '' && is_string($teamId) && $teamId !== '';
    }

    /**
     * @return list<string>|null
     */
    private function excludedGames(): ?array
    {
        $exclude = [];

        foreach ((array) $this->option('exclude') as $game) {
            $game = trim((string) $game);

            if ($game === '') {
                continue;
            }

            if (! CatalogGames::knows($game)) {
                $this->components->error("Unknown game [{$game}].");

                return null;
            }

            $exclude[] = $game;
        }

        return array_values(array_unique($exclude));
    }

    private function limit(): int|null|false
    {
        $limit = $this->option('limit');

        if ($limit === null || $limit === false || $limit === '') {
            return null;
        }

        if (! ctype_digit((string) $limit) || (int) $limit < 1) {
            $this->components->error('The --limit option must be a positive number.');

            return false;
        }

        return (int) $limit;
    }
}
