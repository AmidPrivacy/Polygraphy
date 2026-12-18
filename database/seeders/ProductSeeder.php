<?php

namespace Database\Seeders;

use App\Enums\PrintSides;
use App\Models\Product;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * İlkin çap məhsulları və variantları. Təkrar işlədilə bilər (idempotent):
 * məhsullar slug-a, variantlar (product_id, paper_type, sides, quantity) üzrə yenilənir.
 *
 * Qiymətlər nümunədir — real mətbəə maya dəyəri və satış qiymətləri ilə əvəz edin.
 */
class ProductSeeder extends Seeder
{
    public function run(): void
    {
        $catalog = [
            [
                'product' => [
                    'slug' => 'business-card',
                    'name_az' => 'Vizitka',
                    'width_mm' => 90.00,
                    'height_mm' => 50.00,
                    'bleed_mm' => 2.00,
                    'safe_margin_mm' => 4.00,
                    'sort_order' => 1,
                ],
                'paper_type' => '350 qr Mat Təbaşir',
                'sides' => PrintSides::Double,
                // quantity => [printshop_cost_azn, sell_price_azn]
                'tiers' => [
                    250 => [12.00, 20.00],
                    500 => [18.00, 30.00],
                    1000 => [28.00, 45.00],
                ],
            ],
            [
                'product' => [
                    'slug' => 'flyer-a5',
                    'name_az' => 'Flayer A5',
                    'width_mm' => 148.00,
                    'height_mm' => 210.00,
                    'bleed_mm' => 2.00,
                    'safe_margin_mm' => 5.00,
                    'sort_order' => 2,
                ],
                'paper_type' => '170 qr Təbaşir',
                'sides' => PrintSides::Double,
                'tiers' => [
                    250 => [25.00, 40.00],
                    500 => [38.00, 60.00],
                    1000 => [60.00, 95.00],
                ],
            ],
        ];

        DB::transaction(function () use ($catalog) {
            foreach ($catalog as $entry) {
                $product = Product::query()->updateOrCreate(
                    ['slug' => $entry['product']['slug']],
                    $entry['product'] + ['is_active' => true],
                );

                foreach ($entry['tiers'] as $quantity => [$cost, $price]) {
                    $product->variants()->updateOrCreate(
                        [
                            'paper_type' => $entry['paper_type'],
                            'sides' => $entry['sides'],
                            'quantity' => $quantity,
                        ],
                        [
                            'title_az' => sprintf(
                                '%s — %s — %d ədəd',
                                $entry['paper_type'],
                                $entry['sides']->labelAz(),
                                $quantity,
                            ),
                            'printshop_cost_azn' => $cost,
                            'sell_price_azn' => $price,
                            'template_discount_pct' => 10.00,
                            'is_active' => true,
                        ],
                    );
                }
            }
        });
    }
}
