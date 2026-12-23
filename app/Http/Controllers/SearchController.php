<?php

namespace App\Http\Controllers;

use App\Services\Search\GlobalSearch;
use App\Services\Search\SearchQuery;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * The search box at the top of every page: `q` is read for what it asks
 * (SearchQuery), then everything the user may see is searched for exactly
 * that (GlobalSearch). Each list checks the user's access itself.
 */
class SearchController extends Controller
{
    public function __invoke(Request $request, GlobalSearch $search): JsonResponse
    {
        $validated = $request->validate(['q' => ['nullable', 'string', 'max:200']]);

        return response()->json($search->search(SearchQuery::parse((string) ($validated['q'] ?? '')), $request->user()));
    }
}
