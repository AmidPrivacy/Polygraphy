<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Middleware\ResolveSessionToken;
use App\Http\Requests\Api\StoreOrderRequest;
use App\Http\Resources\OrderResource;
use App\Services\Checkout\OrderCheckout;
use Illuminate\Http\JsonResponse;

class OrderController extends Controller
{
    /**
     * Checkout: place an order for one of the visitor's designs.
     */
    public function store(StoreOrderRequest $request, OrderCheckout $checkout): JsonResponse
    {
        $order = $checkout->place($request->validated(), ResolveSessionToken::of($request));

        return OrderResource::make($order)->response()->setStatusCode(201);
    }
}
