<?php

namespace App\Catalog;

use App\Enums\Tcg;
use App\Models\CatalogCard;
use App\Models\CatalogSet;
use Carbon\Exceptions\InvalidFormatException;
use Closure;
use Illuminate\Http\Client\RequestException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Storage;
use League\Flysystem\UnableToWriteFile;

class SyncCatalog
{
    private int $cardsWritten = 0;

    private int $setsSynced = 0;

    private int $setsSkipped = 0;

    public function __construct(private ScrydexClient $client) {}

    /**
     * Pokémon is synced first. A limit stops the run before later games start.
     *
     * @param  list<string>  $exclude
     * @param  (Closure(string): void)|null  $report
     * @return array{cardsWritten: int, setsSynced: int, setsSkipped: int}
     */
    public function sync(?int $limit, array $exclude, ?Closure $report = null): array
    {
        foreach (CatalogGames::enabled() as $game) {
            if (in_array($game, $exclude, true)) {
                continue;
            }

            if ($this->limitReached($limit)) {
                break;
            }

            $this->syncGame($game, $limit, $report);
        }

        return [
            'cardsWritten' => $this->cardsWritten,
            'setsSynced' => $this->setsSynced,
            'setsSkipped' => $this->setsSkipped,
        ];
    }

    /**
     * @param  (Closure(string): void)|null  $report
     */
    private function syncGame(string $game, ?int $limit, ?Closure $report): void
    {
        $prefix = CatalogGames::prefix($game);

        if ($prefix === null || $this->limitReached($limit)) {
            return;
        }

        $report?->__invoke('Syncing '.Tcg::from($game)->label().'.');

        $english = [];
        $japanese = [];

        foreach ($this->client->expansions($prefix) as $expansion) {
            $language = $this->languageCode($expansion['language_code'] ?? null);
            $id = $expansion['id'] ?? null;

            if ((! is_string($id) && ! is_numeric($id)) || ! in_array($language, ['EN', 'JA'], true)
                || filter_var($expansion['is_online_only'] ?? false, FILTER_VALIDATE_BOOLEAN)) {
                continue;
            }

            $expansion['id'] = (string) $id;
            $expansion['language_code'] = $language;
            $expansion['total'] = is_numeric($expansion['total'] ?? null) ? (int) $expansion['total'] : 0;

            if ($language === 'EN') {
                $english[] = $expansion;
            } else {
                $japanese[] = $expansion;
            }
        }

        if ($english === [] && $japanese === []) {
            return;
        }

        $completedTotals = CatalogSet::query()
            ->where('game', $game)
            ->whereNotNull('synced_at')
            ->toBase()
            ->pluck('remote_total', 'external_id');

        foreach ([...$english, ...$japanese] as $expansion) {
            if ($this->limitReached($limit)) {
                return;
            }

            $externalId = $expansion['id'];
            $completedTotal = $completedTotals->get($externalId);

            if (is_numeric($completedTotal) && (int) $completedTotal === $expansion['total']) {
                $this->setsSkipped++;

                continue;
            }

            $set = CatalogSet::query()->firstOrNew([
                'game' => $game,
                'external_id' => $externalId,
            ]);
            $completedTotals->forget($set->external_id);
            $this->syncExpansion($set, $prefix, $expansion, $limit);
        }
    }

    /**
     * @param  array{id: string, language_code: 'EN'|'JA', total: int, ...<string, mixed>}  $expansion
     */
    private function syncExpansion(CatalogSet $set, string $prefix, array $expansion, ?int $limit): void
    {
        $remoteTotal = $expansion['total'];

        if ($set->exists && $set->synced_at !== null && (int) $set->remote_total === $remoteTotal) {
            $this->setsSkipped++;

            return;
        }

        $set->fill([
            'name' => $this->nullableString($expansion['name'] ?? null) ?? $expansion['id'],
            'code' => $this->nullableString($expansion['code'] ?? null),
            'series' => $this->nullableString($expansion['series'] ?? null),
            'language_code' => $expansion['language_code'],
            'released_on' => $this->releaseDate($expansion['release_date'] ?? null),
            'remote_total' => $remoteTotal,
            'synced_at' => null,
        ])->save();

        if ($this->syncCards($set, $prefix, $limit)) {
            $set->forceFill(['synced_at' => now()])->save();
            $this->setsSynced++;
        }
    }

    private function languageCode(mixed $value): string
    {
        return is_string($value) ? strtoupper($value) : '';
    }

    /**
     * Returns true when every card in the set was visited.
     */
    private function syncCards(CatalogSet $set, string $prefix, ?int $limit): bool
    {
        foreach ($this->client->cardPages($prefix, $set->external_id) as $rows) {
            $externalIds = array_map(fn (array $row) => $this->nullableString($row['id'] ?? null), $rows);
            $cards = CatalogCard::query()
                ->where('game', $set->game)
                ->whereIn('external_id', $externalIds)
                ->get()
                ->keyBy('external_id');

            foreach ($rows as $row) {
                if ($this->limitReached($limit)) {
                    return false;
                }

                $this->upsertCard($set, $row, $cards);
            }
        }

        return true;
    }

    /**
     * @param  array<string, mixed>  $row
     * @param  Collection<string, CatalogCard>  $cards
     */
    private function upsertCard(CatalogSet $set, array $row, Collection $cards): void
    {
        $externalId = $this->nullableString($row['id'] ?? null);

        if ($externalId === null) {
            return;
        }

        $attributes = [
            'catalog_set_id' => $set->id,
            'name' => $this->nullableString($row['name'] ?? null) ?? $externalId,
            'number' => $this->nullableString($row['number'] ?? null),
            'printed_number' => $this->nullableString($row['printed_number'] ?? null),
            'rarity' => $this->nullableString($row['rarity'] ?? null),
            'language_code' => $this->languageCode($row['language_code'] ?? $set->language_code),
        ];

        $card = $cards->get($externalId);
        $created = false;

        if ($card === null) {
            $card = CatalogCard::query()->createOrFirst([
                'game' => $set->game,
                'external_id' => $externalId,
            ], $attributes);
            $created = $card->wasRecentlyCreated;
            $cards->put($card->external_id, $card);
        }

        $changed = $card->fill($attributes)->isDirty();

        if ($changed) {
            $card->save();
        }

        $storedImage = $this->storeImage($card, $row);

        if ($created || $changed || $storedImage) {
            $this->cardsWritten++;
        }
    }

    /**
     * @param  array<string, mixed>  $row
     */
    private function storeImage(CatalogCard $card, array $row): bool
    {
        if (! config('services.scrydex.images') || $card->image_path !== null) {
            return false;
        }

        $url = $this->frontImageUrl($row);

        if ($url === null || $this->unsafePathSegment($card->external_id)) {
            return false;
        }

        try {
            $response = $this->client->download($url);
        } catch (RequestException $exception) {
            if ($exception->response->notFound()) {
                return false;
            }

            throw $exception;
        }

        $path = 'catalog/'.$card->game->value.'/'.$card->external_id;

        $stored = Storage::disk('s3')->put($path, $response->body(), [
            'ContentType' => $this->imageMime($response),
            'visibility' => 'private',
        ]);

        if (! $stored) {
            throw UnableToWriteFile::atLocation($path);
        }

        $card->forceFill(['image_path' => $path])->save();

        return true;
    }

    /**
     * @param  array<string, mixed>  $row
     */
    private function frontImageUrl(array $row): ?string
    {
        $images = $row['images'] ?? null;

        if (! is_array($images)) {
            return null;
        }

        foreach ($images as $image) {
            if (! is_array($image)) {
                continue;
            }

            $large = $image['large'] ?? null;

            if (($image['type'] ?? null) === 'front' && is_string($large) && $large !== '') {
                return $large;
            }
        }

        return null;
    }

    private function imageMime(Response $response): string
    {
        $header = $response->header('Content-Type');
        $mime = strtolower(trim(explode(';', $header)[0]));

        return in_array($mime, ['image/jpeg', 'image/png', 'image/webp', 'image/gif'], true)
            ? $mime
            : 'image/jpeg';
    }

    private function releaseDate(mixed $value): ?string
    {
        if (! is_string($value) || $value === '') {
            return null;
        }

        try {
            return Carbon::createFromFormat('Y/m/d', $value)?->toDateString();
        } catch (InvalidFormatException) {
            return null;
        }
    }

    private function nullableString(mixed $value): ?string
    {
        if (! is_string($value) && ! is_numeric($value)) {
            return null;
        }

        $string = trim((string) $value);

        return $string === '' ? null : $string;
    }

    private function unsafePathSegment(string $value): bool
    {
        return str_contains($value, '/')
            || str_contains($value, '\\')
            || str_contains($value, '..');
    }

    private function limitReached(?int $limit): bool
    {
        return $limit !== null && $this->cardsWritten >= $limit;
    }
}
