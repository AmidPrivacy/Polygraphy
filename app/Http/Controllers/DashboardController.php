<?php

namespace App\Http\Controllers;

use App\Models\Design;
use App\Models\Order;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Admins: what the print shop has to do now, and the latest orders.
 * Other users: a start page pointing to the editor.
 */
class DashboardController extends Controller
{
    public function __invoke(Request $request): Response
    {
        if (! $request->user()?->isAdmin()) {
            return Inertia::render('dashboard', ['printshop' => null]);
        }

        $open = fn (): Builder => Order::query()->where('status', '!=', 'cancelled');

        return Inertia::render('dashboard', [
            'printshop' => [
                'queues' => [
                    // Customer sent a card transfer: check the bank app.
                    'verify_payment' => $open()->where('payment_status', 'pending_verification')->count(),
                    // Can be confirmed now: cash, or already paid.
                    'to_confirm' => Order::query()->where('status', 'pending_confirmation')
                        ->where(fn (Builder $q) => $q->where('payment_method', 'cash')->orWhere('payment_status', 'paid'))
                        ->count(),
                    'in_production' => Order::query()->whereIn('status', ['confirmed', 'printing'])->count(),
                    'ready_to_ship' => Order::query()->where('status', 'ready')->count(),
                    'templates_to_review' => Design::query()
                        ->where('share_as_template', true)
                        ->where('template_approved', false)
                        ->whereNull('template_source_id')
                        ->count(),
                ],
                'recent_orders' => Order::query()
                    ->with('productVariant.product:id,name_az')
                    ->latest('id')
                    ->limit(8)
                    ->get()
                    ->map(fn (Order $o) => [
                        'id' => $o->id,
                        'order_number' => $o->order_number,
                        'customer_name' => $o->customer_name,
                        'product' => $o->productVariant->product->name_az,
                        'total_price_azn' => $o->total_price_azn,
                        'status' => $o->status->value,
                        'payment_status' => $o->payment_status->value,
                        'created_at' => $o->created_at?->toIso8601String(),
                    ]),
            ],
        ]);
    }
}
