<?php

namespace App\Http\Controllers;

use App\Catalog\CatalogGames;
use App\Models\CatalogCard;
use App\Models\Team;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

class CatalogCardController extends Controller
{
    public function index(Request $request, Team $current_team): JsonResponse
    {
        $game = $request->string('tcg')->toString();
        $term = trim($request->string('q')->toString());

        if ($term === '' || ! in_array($game, CatalogGames::enabled(), true)) {
            return response()->json(['cards' => []]);
        }

        $like = '%'.addcslashes($term, '%_\\').'%';

        $cards = CatalogCard::query()
            ->with('catalogSet')
            ->where('game', $game)
            ->where(function (Builder $query) use ($like): void {
                $query->where('name', 'like', $like)
                    ->orWhere('number', 'like', $like)
                    ->orWhere('printed_number', 'like', $like)
                    ->orWhereHas('catalogSet', function (Builder $set) use ($like): void {
                        $set->where('name', 'like', $like);
                    });
            })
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
                'imageUrl' => $this->imageUrl($card),
                'tcg' => $card->game->value,
            ])->all(),
        ]);
    }

    private function imageUrl(CatalogCard $card): ?string
    {
        if ($card->image_path === null) {
            return null;
        }

        $disk = Storage::disk('s3');

        if ($disk->providesTemporaryUrls()) {
            return $disk->temporaryUrl(
                $card->image_path,
                now()->addMinutes((int) config('media-library.temporary_url_default_lifetime')),
            );
        }

        return $disk->url($card->image_path);
    }
}
