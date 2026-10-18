<?php

namespace App\Http\Controllers;

use App\Catalog\CatalogGames;
use App\Models\CatalogCard;
use App\Models\Team;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class CatalogCardController extends Controller
{
    public function index(Request $request, Team $current_team): JsonResponse
    {
        $game = $request->string('tcg')->toString();
        $term = trim($request->string('q')->toString());

        if ($term === '' || ! in_array($game, CatalogGames::enabled(), true)) {
            return response()->json(['cards' => []]);
        }

        $tokens = preg_split('/\s+/', $term, -1, PREG_SPLIT_NO_EMPTY);

        if ($tokens === false || $tokens === []) {
            return response()->json(['cards' => []]);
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

        return response()->json([
            'cards' => $cards->map(fn (CatalogCard $card): array => [
                'id' => $card->id,
                'name' => $card->name,
                'number' => $card->number,
                'printedNumber' => $card->printed_number,
                'language' => $card->language_code,
                'set' => $card->catalogSet->name,
                'releasedOn' => $card->catalogSet->released_on?->toDateString(),
                'imageUrl' => $card->imageUrl(),
                'tcg' => $card->game->value,
            ])->all(),
        ]);
    }
}
