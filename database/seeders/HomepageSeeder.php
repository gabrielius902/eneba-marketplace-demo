<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class HomepageSeeder extends Seeder
{
    public function run(): void
    {
        $headings = [
            'banners' => 'Featured deals',
            'categories' => 'Categories',
            'platforms' => 'Popular platforms',
            'recommended' => 'Recommended for you',
            'best_sellers' => 'Best sellers',
            'deals' => 'Deals',
        ];
        $blocks = [];
        foreach ($headings as $type => $heading) {
            $blocks[] = ['type' => $type, 'heading' => $heading, 'position' => count($blocks) + 1];
        }

        // Only populate newly created blocks so edited and retired campaigns stay untouched.
        $added = DB::table('homepage_blocks')->insertOrIgnoreReturning($blocks, ['type'])->pluck('type');
        if ($added->contains('categories')) {
            $this->categories();
        }
        if ($added->contains('banners')) {
            $this->banners();
        }
    }

    private function categories(): void
    {
        $links = [
            ['Games', 'all', null, 'gamepad', null],
            ['Cheap Games', 'cheap', null, 'tag', null],
            ['Steam', 'platform', 'Steam', 'joystick', '/images/5.webp'],
            ['PlayStation', 'platform', 'PlayStation', 'monitor', '/images/3.webp'],
            ['Xbox Live', 'platform', 'Xbox Live', 'gamepad', '/images/1.webp'],
            ['Microsoft Store', 'platform', 'Microsoft Store', 'window', null],
            ['Up to 15% off', 'discount', null, 'percent', null],
            ['Global', 'region', 'Global', 'globe', null],
            ['Europe', 'region', 'Europe', 'pin', null],
            ['Under €10', 'under', '1000', 'wallet', null],
            ['Under €20', 'under', '2000', 'euro', null],
            ['Winter Sale', 'discount', null, 'snowflake', null],
        ];
        $categories = [];
        foreach ($links as $index => [$name, $kind, $value, $icon, $image]) {
            $categories[] = [
                'name' => $name,
                'kind' => $kind,
                'value' => $value,
                'icon' => $icon,
                'image' => $image,
                'position' => $index + 1,
            ];
        }
        DB::table('categories')->insertOrIgnore($categories);
    }

    private function banners(): void
    {
        $winter = DB::table('categories')->where('name', 'Winter Sale')->firstOrFail(['id']);
        $banners = [[
            'label' => 'Winter Sale',
            'caption' => 'UP TO 15% OFF!',
            'image' => '/images/winter.webp',
            'category_id' => $winter->id,
            'product_id' => null,
            'position' => 1,
        ]];
        $games = DB::table('products')->whereIn('slug', [
            'warbound-standard-playstation-global',
            'gift-quest-standard-steam-global',
            'champions-standard-xbox-live-europe',
        ])->orderBy('position')->get(['id', 'title', 'cover']);
        foreach ($games as $game) {
            $banners[] = [
                'label' => $game->title,
                'caption' => null,
                'image' => $game->cover,
                'category_id' => null,
                'product_id' => $game->id,
                'position' => count($banners) + 1,
            ];
        }
        DB::table('banners')->insertOrIgnore($banners);
    }
}
