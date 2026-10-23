<?php

namespace App\Catalog;

use App\Models\CatalogCard;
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

        $tokens = preg_split('/\s+/', $term, -1, PREG_SPLIT_NO_EMPTY);

        if ($tokens === false) {
            return [];
        }

        $cards = CatalogCard::query()
            ->with('catalogSet')
            ->where('game', $game);

        foreach ($tokens as $token) {
            $like = '%'.addcslashes($token, '%_\\').'%';

            $cards->where(function (Builder $match) use ($like): void {
                $match->where('name', 'like', $like)
                    ->orWhere('number', 'like', $like)
                    ->orWhere('printed_number', 'like', $like)
                    ->orWhereHas('catalogSet', function (Builder $set) use ($like): void {
                        $set->where('name', 'like', $like);
                    });
            });
        }

        $cards = $cards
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
}
