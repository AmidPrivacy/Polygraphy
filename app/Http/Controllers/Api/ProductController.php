<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\ProductResource;
use App\Models\Product;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class ProductController extends Controller
{
    public function index(): AnonymousResourceCollection
    {
        $products = Product::query()
            ->active()
            ->with(['variants' => fn ($q) => $q->active()->orderBy('quantity')])
            ->get();

        return ProductResource::collection($products);
    }
}
