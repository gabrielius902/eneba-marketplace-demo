<?php

namespace App\Queries;

use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class Homepage
{
    public function banners(): Collection
    {
        return DB::table('banners as b')
            ->leftJoin('categories as c', 'c.id', '=', 'b.category_id')
            ->where('b.enabled', true)
            ->where(fn ($query) => $query->whereNull('b.category_id')->orWhere('c.enabled', true))
            ->orderBy('b.position')->orderBy('b.id')
            ->get(['b.label', 'b.caption', 'b.image', 'b.product_id as product', 'c.name as category'])
            ->map(fn ($row) => array_filter((array) $row, fn ($value) => $value !== null));
    }

    public function categories(): Collection
    {
        return DB::table('categories')->where('enabled', true)
            ->orderBy('position')->orderBy('id')
            ->get(['name', 'kind', 'value', 'icon', 'image']);
    }

    public function blocks(Collection $products): Collection
    {
        $available = $products->whereNotNull('price');

        return DB::table('homepage_blocks')->where('enabled', true)
            ->orderBy('position')->orderBy('id')->get(['type', 'heading'])
            ->map(function ($block) use ($available) {
                $block->productIds = match ($block->type) {
                    'recommended' => $available->take(10)->pluck('id'),
                    'best_sellers' => $this->bestSellers($available),
                    'deals' => $available->whereNotNull('original')
                        ->sortBy(fn ($game) => $game->price / $game->original)
                        ->take(5)->pluck('id'),
                    default => [],
                };

                return $block;
            });
    }

    private function bestSellers(Collection $available): Collection
    {
        return DB::table('order_items as i')
            ->join('orders as purchases', 'purchases.id', '=', 'i.order_id')
            ->join('offers as o', 'o.id', '=', 'i.offer_id')
            ->where('purchases.status', 'completed')
            ->whereIn('o.product_id', $available->pluck('id'))
            ->groupBy('o.product_id')->orderByRaw('SUM(i.quantity) DESC')
            ->orderBy('o.product_id')->limit(5)->pluck('o.product_id');
    }
}
