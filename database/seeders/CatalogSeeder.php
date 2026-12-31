<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class CatalogSeeder extends Seeder
{
    // Title, platform, base price, list price, region, release date and description.
    private const GAMES = [
        ['Block Rush', 'Xbox Live', 491, 520, 'Global', '2022-05-04', 'Race friends through shifting obstacle courses in a world of blocks.'],
        ['Wildlands: Adventure & Builder Edition', 'Microsoft Store', 2149, 2499, 'Europe', '2023-08-15', 'Explore wilderness valleys and build a settlement together.'],
        ['Neon Drive', 'PlayStation', 1899, 1999, 'Global', '2024-06-11', 'Tune your car for midnight street races beneath a neon skyline.'],
        ['Vice Bay VI', 'Xbox Live', 5099, 5999, 'Europe', '2026-09-10', 'Plan a coastal getaway in an open-world crime adventure.'],
        ['Ashen Crown', 'Steam', 2124, 2499, 'Global', '2025-01-17', 'Challenge fallen knights and reclaim a kingdom lost to the mist.'],
        ['Frostfall', 'Steam', 1060, 1199, 'Europe', '2022-12-01', 'Climb a frozen ridge before the approaching blizzard.'],
        ['Warbound', 'PlayStation', 2125, 2500, 'Global', '2024-03-20', 'Lead a clan of warriors through a saga of rival kingdoms.'],
        ['Gift Quest', 'Steam', 599, 699, 'Global', '2025-11-18', 'Solve workshop puzzles and deliver presents before sunrise.'],
        ['Champions', 'Xbox Live', 1350, 1500, 'Europe', '2024-07-14', 'Build a team and compete for the golden trophy.'],
        ['Orbital', 'Microsoft Store', 879, 999, 'Global', '2023-10-12', 'Repair a drifting space station on the edge of a planetary eclipse.'],
    ];

    public function run(): void
    {
        $products = [];
        $prices = [];
        foreach (['Standard', 'Standard', 'Deluxe', 'Ultimate', 'Collector'] as $batch => $edition) {
            foreach (self::GAMES as $index => [$title, $platform, $price, $original, $region, $date, $description]) {
                if ($edition === 'Collector' && $index >= 8) {
                    continue;
                }

                if ($batch === 1) {
                    $region = $region === 'Global' ? 'Europe' : 'Global';
                }
                $position = count($products) + 1;
                $slug = Str::slug("$title $edition $platform $region");
                $products[] = [
                    'slug' => $slug,
                    'title' => $title,
                    'edition' => $edition,
                    'platform' => $platform,
                    'region' => $region,
                    'description' => $description,
                    'release_date' => $date,
                    'cover' => '/images/'.($index + 1).'.webp',
                    'cashback' => 6,
                    'likes' => 117 * ($index + 1),
                    'position' => $position,
                ];
                $prices[$slug] = [$price + $batch * 250, $original + $batch * 250];
            }
        }

        DB::table('products')->insertOrIgnore($products);
        $catalog = DB::table('products')->whereIn('slug', array_keys($prices))
            ->get(['id', 'slug', 'position', 'title'])->keyBy('id');

        $sellers = ['Pixel Market', 'Arcade Shop'];
        DB::table('sellers')->insertOrIgnore([['name' => $sellers[0]], ['name' => $sellers[1]]]);
        $sellerIds = DB::table('sellers')->whereIn('name', $sellers)->pluck('id', 'name');
        $offers = [];
        foreach ($catalog as $game) {
            [$price, $original] = $prices[$game->slug];
            foreach ($sellers as $index => $seller) {
                $offers[] = [
                    'product_id' => $game->id,
                    'seller_id' => $sellerIds[$seller],
                    'active' => true,
                    'price' => $price + $index * 125,
                    'original' => $index === 0 ? $original : null,
                ];
            }
        }

        // PostgreSQL RETURNING gives only newly inserted offers. Reruns cannot restock sold keys.
        $newOffers = DB::table('offers')->insertOrIgnoreReturning($offers, ['id', 'product_id', 'seller_id', 'price']);
        $keys = [];
        foreach ($newOffers as $offer) {
            $game = $catalog[$offer->product_id];
            if ($game->position === 48) {
                continue;
            }
            for ($unit = 0; $unit < 5; $unit++) {
                $keys[] = $this->key($offer->id);
            }
            if ($offer->seller_id === $sellerIds['Pixel Market'] && $game->position <= 5) {
                $quantity = 6 - $game->position;
                $itemId = $this->sampleSale($offer, $game->title, $quantity);
                for ($unit = 0; $unit < $quantity; $unit++) {
                    $keys[] = $this->key($offer->id, $itemId);
                }
            }
        }
        DB::table('digital_keys')->insert($keys);
    }

    private function key(int $offerId, ?int $itemId = null): array
    {
        return ['offer_id' => $offerId, 'code' => 'DEMO-'.Str::uuid(), 'order_item_id' => $itemId];
    }

    private function sampleSale(object $offer, string $title, int $quantity): int
    {
        $token = 'demo-sale-'.$offer->id;
        $orderId = DB::table('orders')->insertGetId([
            'user_id' => null,
            'token' => $token,
            'fingerprint' => hash('sha256', $token),
            'status' => 'completed',
            'total' => $offer->price * $quantity,
            'created_at' => now(),
        ]);

        return DB::table('order_items')->insertGetId([
            'order_id' => $orderId,
            'offer_id' => $offer->id,
            'seller_name' => 'Pixel Market',
            'title' => $title,
            'price' => $offer->price,
            'quantity' => $quantity,
        ]);
    }
}
