<?php

namespace App\Catalog;

use App\Models\CatalogCard;
use App\Models\CatalogSet;
use Illuminate\Database\Eloquent\Builder;

class SearchCatalogCards
{
    /**
     * @return list<array{id: int, name: string, number: ?string, printedNumber: ?string, language: string, set: string, releasedOn: ?string, imageUrl: ?string, tcg: string}>
     */
    public function handle(string $game, string $term): array
    {
        $term = trim($term);

        if ($term === '' || ! in_array($game, CatalogGames::enabled(), true)) {
            return [];
        }

        $cards = $this->matching($term)
            ->with('catalogSet:id,name,released_on')
            ->where('game', $game)
            ->orderBy('name')
            ->limit(20)
            ->get();

        return array_values($cards->map(fn (CatalogCard $card): array => [
            'id' => $card->id,
            'name' => $card->name,
            'number' => $card->number,
            'printedNumber' => $card->printed_number,
            'language' => $card->language_code,
            'set' => $card->catalogSet->name,
            'releasedOn' => $card->catalogSet->released_on?->toDateString(),
            'imageUrl' => $card->imageUrl(),
            'tcg' => $card->game->value,
        ])->all());
    }

    /** @return Builder<CatalogCard> */
    public function matching(string $term): Builder
    {
        $tokens = preg_split('/\s+/', $term, -1, PREG_SPLIT_NO_EMPTY);

        $cards = CatalogCard::query();

        foreach ($tokens ?: [] as $token) {
            $like = '%'.addcslashes($token, '%_\\').'%';

            $cards->where(function (Builder $match) use ($like): void {
                $match->where('name', 'like', $like)
                    ->orWhere('number', 'like', $like)
                    ->orWhere('printed_number', 'like', $like)
                    ->orWhereIn('catalog_set_id', CatalogSet::query()->select('id')->where('name', 'like', $like));
            });
        }

        return $cards;
    }
}
