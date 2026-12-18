<?php

namespace Tests\Feature\Admin;

use App\Models\AiGenerationLog;
use App\Models\Design;
use App\Models\Order;
use App\Models\Product;
use App\Models\User;
use Database\Seeders\ProductSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class MetricsTest extends TestCase
{
    use RefreshDatabase;

    private int $sequence = 0;

    public function test_summary_aggregates_funnel_ai_payments_and_templates(): void
    {
        $this->seed(ProductSeeder::class);
        Carbon::setTestNow('2026-12-10 12:00:00');
        $product = Product::where('slug', 'business-card')->firstOrFail();
        $variantId = $product->variants()->firstOrFail()->id;

        $design = fn (array $a = []) => Design::create($a + ['session_token' => 'token', 'product_id' => $product->id, 'layout_json' => ['pages' => []]]);
        $shared = $design(['share_as_template' => true, 'template_approved' => true]);
        $sharedPending = $design(['share_as_template' => true]);
        $plain = $design();
        $design(['template_source_id' => $shared->id, 'share_as_template' => true, 'template_approved' => true]); // copy: excluded
        $old = $design();
        Design::whereKey($old->id)->update(['created_at' => '2026-01-01 00:00:00']); // out of range

        $order = function (Design $d, string $method, array $a = []) use ($variantId): void {
            $this->sequence++;
            $o = Order::create([
                'order_number' => 'PG-TEST-000'.$this->sequence, 'session_token' => 'token', 'design_id' => $d->id,
                'product_variant_id' => $variantId, 'customer_name' => 'Test', 'customer_phone' => '+994500000000',
                'delivery_address' => 'Bakı', 'base_price_azn' => '30.00', 'total_price_azn' => '30.00', 'payment_method' => $method,
            ]);
            Order::whereKey($o->id)->update($a + ['created_at' => '2026-12-09 10:00:00']);
        };
        $order($shared, 'card_to_card', ['payment_status' => 'paid', 'paid_at' => '2026-12-09 12:00:00', 'status' => 'shipped']);
        $order($sharedPending, 'terminal', ['payment_status' => 'paid', 'paid_at' => '2026-12-09 14:00:00']);
        $order($plain, 'cash');
        $order($plain, 'cash', ['status' => 'cancelled']);

        foreach ([[1000, 200, 0.012, 3000, false], [500, 0, 0.002, 1000, true]] as [$in, $out, $cost, $ms, $fb]) {
            AiGenerationLog::create(['design_id' => $plain->id, 'session_token' => 'token', 'attempt_number' => 1,
                'input_tokens' => $in, 'output_tokens' => $out, 'estimated_cost_usd' => $cost, 'latency_ms' => $ms, 'used_fallback' => $fb]);
        }

        $this->actingAs(User::factory()->admin()->create())
            ->getJson('/admin/metrics?from=2026-12-01&to=2026-12-10')
            ->assertOk()
            ->assertJsonPath('funnel.designs_created', 3)
            ->assertJsonPath('funnel.orders_placed', 4)
            ->assertJsonPath('funnel.orders_paid', 2)
            ->assertJsonPath('funnel.orders_shipped', 1)
            ->assertJsonPath('funnel.orders_cancelled', 1)
            ->assertJsonPath('funnel.order_to_paid_rate', 0.5)
            ->assertJsonPath('ai.generations', 2)
            ->assertJsonPath('ai.input_tokens', 1500)
            ->assertJsonPath('ai.output_tokens', 200)
            ->assertJsonPath('ai.estimated_cost_usd', 0.014)
            ->assertJsonPath('ai.avg_latency_ms', 2000)
            ->assertJsonPath('ai.fallback_rate', 0.5)
            ->assertJsonPath('payments.by_method.card_to_card.paid', 1)
            ->assertJsonPath('payments.by_method.card_to_card.avg_verification_hours', 2)
            ->assertJsonPath('payments.by_method.terminal.avg_verification_hours', 4)
            ->assertJsonPath('payments.by_method.cash.orders', 2)
            ->assertJsonPath('payments.by_method.cash.avg_verification_hours', null)
            ->assertJsonPath('payments.avg_verification_hours', 3)
            ->assertJsonPath('templates.ordered_designs', 3)
            ->assertJsonPath('templates.opted_in', 2)
            ->assertJsonPath('templates.opt_in_rate', 0.6667)
            ->assertJsonPath('templates.shared_designs', 2)
            ->assertJsonPath('templates.approval_rate', 0.5);
    }

    public function test_admin_page_renders_with_default_period(): void
    {
        Carbon::setTestNow('2026-12-10 12:00:00');

        $this->actingAs(User::factory()->admin()->create())
            ->get('/admin/metrics')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('admin/metrics')
                ->where('filters', ['from' => '2026-11-11', 'to' => '2026-12-10'])
                ->has('metrics.funnel')
                ->has('metrics.payments.by_method.cash'));
    }

    public function test_non_admins_are_forbidden(): void
    {
        $this->actingAs(User::factory()->create())->getJson('/admin/metrics')->assertForbidden();
    }
}
