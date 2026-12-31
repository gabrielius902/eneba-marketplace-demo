<?php

namespace App\Http\Controllers;

use App\Queries\Catalog;
use App\Queries\Homepage;
use Illuminate\Http\JsonResponse;

class HomeController
{
    public function __invoke(Catalog $catalog, Homepage $homepage): JsonResponse
    {
        $products = $catalog->products();
        $blocks = $homepage->blocks($products);
        $categories = $homepage->categories();

        return response()->json([
            'blocks' => $blocks,
            'heading' => $blocks->firstWhere('type', 'recommended')?->heading,
            'categories' => $categories->pluck('name'),
            'filters' => $categories,
            'platforms' => $blocks->contains('type', 'platforms')
                ? $categories->whereNotNull('image')->values() : [],
            'banners' => $blocks->contains('type', 'banners') ? $homepage->banners() : [],
            'products' => $products,
        ]);
    }
}
