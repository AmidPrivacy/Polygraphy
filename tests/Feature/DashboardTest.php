<?php

namespace Tests\Feature;

use App\Models\Design;
use App\Models\Order;
use App\Models\Product;
use App\Models\User;
use Database\Seeders\ProductSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class DashboardTest extends TestCase
{
    use RefreshDatabase;

    public function test_guests_are_redirected_to_the_login_page()
    {
        $response = $this->get(route('dashboard'));
        $response->assertRedirect(route('login'));
    }

    public function test_authenticated_users_can_visit_the_dashboard()
    {
        $user = User::factory()->create();
        $this->actingAs($user);

        $response = $this->get(route('dashboard'));
        $response->assertOk();
    }

    public function test_customers_get_the_start_page()
    {
        $this->actingAs(User::factory()->create())
            ->get(route('dashboard'))
            ->assertInertia(fn (Assert $page) => $page->component('dashboard')->where('printshop', null));
    }

    public function test_admins_see_the_printshop_queues_and_recent_orders()
    {
        $this->seed(ProductSeeder::class);
        $product = Product::where('slug', 'business-card')->firstOrFail();
        $variant = $product->variants()->firstOrFail();
        $design = Design::create(['session_token' => 't', 'product_id' => $product->id, 'layout_json' => ['pages' => []], 'share_as_template' => true]);
        $n = 0;
        $order = function (array $a) use ($design, $variant, &$n): void {
            $n++;
            Order::create($a + [
                'order_number' => "PG-TEST-000{$n}", 'session_token' => 't', 'design_id' => $design->id,
                'product_variant_id' => $variant->id, 'customer_name' => "Müştəri {$n}", 'customer_phone' => '+994500000000',
                'delivery_address' => 'Bakı', 'base_price_azn' => '30.00', 'total_price_azn' => '30.00', 'payment_method' => 'cash',
            ]);
        };
        $order(['payment_method' => 'card_to_card', 'payment_status' => 'pending_verification']); // verify, not confirmable yet
        $order([]);                                                                                  // cash: confirmable
        $order(['payment_method' => 'terminal', 'payment_status' => 'paid', 'paid_at' => now()]);    // paid: confirmable
        $order(['status' => 'printing']);
        $order(['status' => 'ready']);
        $order(['status' => 'cancelled', 'payment_status' => 'pending_verification']);              // ignored

        $this->actingAs(User::factory()->admin()->create())
            ->get(route('dashboard'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('dashboard')
                ->where('printshop.queues', [
                    'verify_payment' => 1,
                    'to_confirm' => 2,
                    'in_production' => 1,
                    'ready_to_ship' => 1,
                    'templates_to_review' => 1,
                ])
                ->has('printshop.recent_orders', 6)
                ->where('printshop.recent_orders.0.order_number', 'PG-TEST-0006'));
    }

    public function test_admins_get_empty_queues_without_orders()
    {
        $this->actingAs(User::factory()->admin()->create())
            ->get(route('dashboard'))
            ->assertInertia(fn (Assert $page) => $page
                ->where('printshop.queues.verify_payment', 0)
                ->has('printshop.recent_orders', 0));
    }
}
