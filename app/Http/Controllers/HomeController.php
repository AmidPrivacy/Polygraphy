<?php

namespace App\Http\Controllers;

use App\Models\Product;
use App\Models\ProductVariant;
use Inertia\Inertia;
use Inertia\Response;
use Laravel\Fortify\Features;

class HomeController extends Controller
{
    /**
     * Public home page: what the service does, with live products and prices.
     */
    public function __invoke(): Response
    {
        $products = Product::query()
            ->active()
            ->with(['variants' => fn ($q) => $q->active()])
            ->get()
            ->filter(fn (Product $product) => $product->variants->isNotEmpty())
            ->map(function (Product $product): array {
                $variants = $product->variants;
                // Prices are decimal strings; compare them as numbers.
                $cheapest = $variants->sortBy(fn (ProductVariant $v) => (float) $v->sell_price_azn)->first();

                return [
                    'slug' => $product->slug,
                    'name' => $product->name_az,
                    'width_mm' => (float) $product->width_mm,
                    'height_mm' => (float) $product->height_mm,
                    'from_price_azn' => $cheapest?->sell_price_azn,
                    'quantities' => $variants->pluck('quantity')->unique()->sort()->values(),
                    'max_template_discount_pct' => (float) $variants->max(fn (ProductVariant $v) => (float) $v->template_discount_pct),
                ];
            })
            ->values();

        return Inertia::render('home', [
            'products' => $products,
            'canRegister' => Features::enabled(Features::registration()),
        ]);
    }
}
