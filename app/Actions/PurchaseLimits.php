<?php

namespace App\Actions;

use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class PurchaseLimits
{
    public const PER_OFFER = 2;

    public const TOTAL = 5;

    public static function remaining(?int $buyer): array
    {
        if ($buyer === null) {
            return ['total' => self::TOTAL, 'offers' => []];
        }

        $used = DB::table('orders as o')
            ->join('order_items as i', 'i.order_id', '=', 'o.id')
            ->where('o.user_id', $buyer)->where('o.status', 'completed')
            ->where('o.created_at', '>', now()->subHours(24))
            ->groupBy('i.offer_id')->selectRaw('i.offer_id, SUM(i.quantity) AS units')
            ->pluck('units', 'offer_id');

        return [
            'total' => max(0, self::TOTAL - $used->sum()),
            'offers' => $used->map(fn ($units) => max(0, self::PER_OFFER - $units))->all(),
        ];
    }

    // Recalculate under the buyer lock. The earlier preview is advisory only.
    public static function check(int $buyer, array $items): void
    {
        $remaining = self::remaining($buyer);
        if (array_sum(array_column($items, 'quantity')) > $remaining['total']) {
            throw ValidationException::withMessages([
                'items' => 'You can buy up to five demo keys in 24 hours. Reduce your cart or try again later.',
            ]);
        }
        foreach ($items as $offer => $line) {
            if ($line['quantity'] > ($remaining['offers'][$offer] ?? self::PER_OFFER)) {
                throw ValidationException::withMessages([
                    'items' => 'You can buy up to two keys per seller offer in 24 hours. Reduce the quantity or choose another offer.',
                ]);
            }
        }
    }
}
