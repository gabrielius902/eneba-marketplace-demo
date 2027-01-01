<?php

namespace App\Actions;

use Illuminate\Support\Facades\DB;

class CompleteCheckout
{
    public function run(int $buyer, array $data, array $cart): ?array
    {
        $items = [];
        foreach ($data['items'] as $line) {
            $items[(int) $line['offer_id']] = [
                'quantity' => (int) $line['quantity'],
                'price' => (int) $line['price'],
            ];
        }
        ksort($items);
        ksort($cart);
        $fingerprint = hash('sha256', json_encode([$data['outcome'], $items], JSON_THROW_ON_ERROR));

        return DB::transaction(function () use ($buyer, $data, $items, $cart, $fingerprint) {
            // Different sessions belonging to one buyer may retry the same payment.
            DB::table('users')->where('id', $buyer)->lockForUpdate()->firstOrFail(['id']);
            $previous = DB::table('orders')->where('user_id', $buyer)->where('token', $data['token'])
                ->first(['id', 'fingerprint']);
            if ($previous) {
                abort_if($previous->fingerprint !== $fingerprint, 409, 'Checkout token already used.');

                return ['id' => $previous->id, 'created' => false];
            }

            abort_if(array_map(fn ($line) => $line['quantity'], $items) !== $cart, 409, 'Cart changed.');
            if ($data['outcome'] === 'decline') {
                return null;
            }

            PurchaseLimits::check($buyer, $items);

            // Lock in the same order across buyers. Re-read stock after waiting on another sale.
            $offers = DB::table('offers as o')
                ->join('products as p', 'p.id', '=', 'o.product_id')
                ->join('sellers as s', 's.id', '=', 'o.seller_id')
                ->whereIn('o.id', array_keys($items))->where('o.active', true)
                ->orderBy('o.id')->lock('for update of o')
                ->get(['o.id', 'o.price', 'p.title', 'p.edition', 'p.platform', 'p.region', 's.name']);
            abort_if($offers->count() !== count($items), 409, 'Offer unavailable.');

            $total = 0;
            $lines = [];
            $assignments = [];
            foreach ($offers as $offer) {
                $item = $items[$offer->id];
                abort_if($offer->price !== $item['price'], 409, 'Price changed.');
                $quantity = $item['quantity'];
                $ids = DB::table('digital_keys')->where('offer_id', $offer->id)
                    ->whereNull('order_item_id')->orderBy('id')->limit($quantity)->lockForUpdate()->pluck('id');
                abort_if($ids->count() !== $quantity, 409, 'Insufficient stock.');
                $assignments[$offer->id] = $ids;
                $total += $offer->price * $quantity;
                abort_if($total > 2147483647, 422, 'Order total exceeds the supported limit.');
                $lines[] = [
                    'offer_id' => $offer->id,
                    'title' => implode(' · ', [$offer->title, $offer->edition, $offer->platform, $offer->region]),
                    'seller_name' => $offer->name,
                    'price' => $offer->price,
                    'quantity' => $quantity,
                ];
            }

            $id = DB::table('orders')->insertGetId([
                'user_id' => $buyer,
                'token' => $data['token'],
                'fingerprint' => $fingerprint,
                'status' => 'completed',
                'total' => $total,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
            foreach ($lines as $line) {
                $lineId = DB::table('order_items')->insertGetId($line + ['order_id' => $id]);
                $assigned = DB::table('digital_keys')->whereIn('id', $assignments[$line['offer_id']])
                    ->whereNull('order_item_id')->update(['order_item_id' => $lineId]);
                abort_if($assigned !== $line['quantity'], 409, 'Stock changed.');
            }

            return ['id' => $id, 'created' => true];
        }, 3);
    }
}
