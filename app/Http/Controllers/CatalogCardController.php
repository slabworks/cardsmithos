<?php

namespace App\Http\Controllers;

use App\Catalog\SearchCatalogCards;
use App\Models\Team;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class CatalogCardController extends Controller
{
    public function index(Request $request, Team $current_team, SearchCatalogCards $search): JsonResponse
    {
        return response()->json(['cards' => $search->handle(
            $request->string('tcg')->toString(),
            $request->string('q')->toString(),
        )]);
    }
}
