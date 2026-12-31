<?php

namespace App\Http\Controllers;

use App\Queries\Catalog;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ProductController
{
    public function index(Request $request, Catalog $catalog): JsonResponse
    {
        $filters = $request->validate([
            'q' => 'nullable|string|max:100',
            'platform' => 'nullable|string|max:100',
            'region' => 'nullable|string|max:100',
            'min' => 'nullable|integer|between:0,2147483647',
            'max' => 'nullable|integer|between:0,2147483647'.($request->filled('min') ? '|gte:min' : ''),
            'discount' => 'boolean',
            'sort' => 'in:relevance,price_asc,price_desc,title,newest',
            'page' => 'integer|between:1,1000000',
            'per_page' => 'integer|between:1,48',
        ]);

        return response()->json($catalog->browse($filters));
    }

    public function show(Catalog $catalog, string $slug): JsonResponse
    {
        return response()->json($catalog->find($slug));
    }
}
