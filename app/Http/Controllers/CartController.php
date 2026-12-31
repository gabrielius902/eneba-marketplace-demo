<?php

namespace App\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class CartController
{
    private const LIMIT = 10;

    public function show(Request $request): JsonResponse
    {
        return $this->respond($request, $this->summary($request->session()->get('cart', [])));
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'offer_id' => 'required|integer|min:1|max:9223372036854775807',
            'quantity' => 'sometimes|integer|between:1,'.self::LIMIT,
        ]);
        $offer = (int) $data['offer_id'];
        $quantity = $request->session()->get("cart.$offer", 0) + ($data['quantity'] ?? 1);

        return $this->save($request, $offer, $quantity);
    }

    public function update(Request $request, int $offer): JsonResponse
    {
        abort_unless($request->session()->has("cart.$offer"), 404);
        $data = $request->validate(['quantity' => 'required|integer|between:1,'.self::LIMIT]);

        return $this->save($request, $offer, (int) $data['quantity']);
    }

    private function save(Request $request, int $offer, int $quantity): JsonResponse
    {
        $cart = $request->session()->get('cart', []);
        $cart[$offer] = $quantity;
        $summary = $this->summary($cart);
        $item = collect($summary['items'])->firstWhere('id', $offer);
        if (! $item) {
            throw ValidationException::withMessages(['offer_id' => 'Unknown seller offer.']);
        }
        if (! $item->available) {
            throw ValidationException::withMessages(['quantity' => 'This quantity is unavailable. Check the stock and try again.']);
        }

        return $this->respond($request, $summary);
    }

    private function respond(Request $request, array $summary): JsonResponse
    {
        // Keep unavailable offers visible for removal, but drop deleted IDs before checkout.
        $cart = $summary['items']->pluck('quantity', 'id')->all();
        if ($cart !== $request->session()->get('cart', [])) {
            $request->session()->put('cart', $cart);
        }

        return response()->json($summary);
    }

    public function destroy(Request $request, int $offer): JsonResponse
    {
        abort_unless($request->session()->has("cart.$offer"), 404);
        $request->session()->forget("cart.$offer");

        return $this->show($request);
    }

    private function summary(array $cart): array
    {
        $items = DB::table('offers as o')
            ->join('products as p', 'p.id', '=', 'o.product_id')
            ->join('sellers as s', 's.id', '=', 'o.seller_id')
            ->leftJoin('digital_keys as k', function ($join) {
                $join->on('k.offer_id', '=', 'o.id')->whereNull('k.order_item_id');
            })
            ->whereIn('o.id', array_keys($cart))
            ->groupBy('o.id', 'p.id', 's.id')->orderBy('o.id')
            ->select(['o.id', 'o.price', 'p.title', 'p.edition', 'p.platform', 'p.region', 'p.cover', 's.name as seller'])
            ->selectRaw('case when o.active then count(k.id) else 0 end as stock')
            ->get()->map(function ($item) use ($cart) {
                $item->quantity = $cart[$item->id];
                $item->limit = min(self::LIMIT, $item->stock);
                $item->available = $item->quantity <= $item->limit;

                return $item;
            });

        return [
            'items' => $items,
            'total' => $items->sum(fn ($item) => $item->available ? $item->quantity * $item->price : 0),
            'ready' => $items->isNotEmpty() && $items->every('available'),
        ];
    }
}
