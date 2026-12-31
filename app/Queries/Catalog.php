<?php

namespace App\Queries;

use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class Catalog
{
    private function inventory(): Builder
    {
        // Count each seller once even when several keys are still available.
        $offers = DB::table('offers as o')
            ->join('sellers as s', 's.id', '=', 'o.seller_id')
            ->where('o.active', true)
            ->whereExists(function (Builder $keys) {
                $keys->selectRaw('1')->from('digital_keys')
                    ->whereColumn('offer_id', 'o.id')->whereNull('order_item_id');
            })
            ->groupBy('o.product_id')
            ->selectRaw("o.product_id, min(o.price) as price,
                (array_agg(o.original order by o.price, o.id))[1] as original,
                json_agg(json_build_object('id', o.id, 'name', s.name, 'price', o.price)
                    order by o.price, o.id) as offers");

        return DB::table('products as p')
            ->leftJoinSub($offers, 'stock', 'p.id', '=', 'stock.product_id')
            ->select(['p.id', 'p.slug', 'p.title', 'p.edition', 'p.platform', 'p.region',
                'p.description', 'p.release_date', 'p.cover', 'p.cashback', 'p.likes',
                'stock.price', 'stock.original', 'stock.offers']);
    }

    private function present(object $product): object
    {
        $edition = $product->edition === 'Standard' ? '' : ' '.$product->edition;
        $product->title .= $edition." ($product->platform) Key ".strtoupper($product->region);
        $product->offers = json_decode($product->offers ?? '[]', true, flags: JSON_THROW_ON_ERROR);

        return $product;
    }

    public function products(): Collection
    {
        return $this->inventory()->orderBy('p.position')->orderBy('p.id')
            ->get()->map($this->present(...));
    }

    public function find(string $slug): object
    {
        return $this->present($this->inventory()->where('p.slug', $slug)->firstOrFail());
    }

    public function browse(array $filters): array
    {
        $query = $this->inventory();
        foreach (['platform', 'region'] as $field) {
            if (isset($filters[$field])) {
                $query->where("p.$field", $filters[$field]);
            }
        }

        if (isset($filters['min'])) {
            $query->where('stock.price', '>=', $filters['min']);
        }
        if (isset($filters['max'])) {
            $query->where('stock.price', '<=', $filters['max']);
        }
        if ($filters['discount'] ?? false) {
            $query->whereColumn('stock.original', '>', 'stock.price');
        }

        $sort = $filters['sort'] ?? 'relevance';
        if (isset($filters['q'])) {
            $this->search($query, $filters['q'], $sort === 'relevance');
        }

        match ($sort) {
            'price_asc' => $query->orderByRaw('stock.price ASC NULLS LAST'),
            'price_desc' => $query->orderByRaw('stock.price DESC NULLS LAST'),
            'title' => $query->orderBy('p.title')->orderBy('p.edition'),
            'newest' => $query->orderByDesc('p.release_date'),
            default => $query->orderBy('p.position'),
        };

        $page = $query->orderBy('p.id')->paginate($filters['per_page'] ?? 16);

        return [
            'products' => $page->getCollection()->map($this->present(...)),
            'total' => $page->total(),
            'page' => $page->currentPage(),
            'pages' => $page->lastPage(),
        ];
    }

    private function search(Builder $query, string $term, bool $rank): void
    {
        // strpos treats % and _ literally. Short inputs would produce noisy fuzzy matches.
        $term = mb_strtolower($term);
        $fuzzy = mb_strlen($term) >= 3 && preg_match('/[\p{L}\p{N}]/u', $term);
        $query->where(function (Builder $matches) use ($term, $fuzzy) {
            $matches->whereRaw('strpos(lower(p.title), ?) > 0', [$term]);
            if ($fuzzy) {
                $matches->orWhereRaw('word_similarity(?, lower(p.title)) >= 0.45', [$term]);
            }
        });

        if ($rank) {
            $query->orderByRaw('CASE WHEN lower(p.title) = ? THEN 0
                WHEN starts_with(lower(p.title), ?) THEN 1
                WHEN strpos(lower(p.title), ?) > 0 THEN 2 ELSE 3 END', [$term, $term, $term]);
            if ($fuzzy) {
                $query->orderByRaw('word_similarity(?, lower(p.title)) DESC', [$term]);
            }
        }
    }
}
