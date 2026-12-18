<?php

namespace Tests\Feature\Admin;

use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Jobs\GeneratePrintFile;
use App\Models\Design;
use App\Models\Order;
use App\Models\Product;
use App\Models\User;
use Database\Seeders\ProductSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\TestCase;

class ReopenOrderTest extends TestCase
{
    use RefreshDatabase;

    private Order $order;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(ProductSeeder::class);
        Queue::fake();

        $product = Product::where('slug', 'business-card')->firstOrFail();
        $design = Design::create(['session_token' => 'token', 'product_id' => $product->id, 'layout_json' => ['pages' => []]]);
        $this->order = Order::create([
            'order_number' => 'PG-TEST-0001', 'session_token' => 'token', 'design_id' => $design->id,
            'product_variant_id' => $product->variants()->firstOrFail()->id,
            'customer_name' => 'Test', 'customer_phone' => '+994500000000', 'delivery_address' => 'Bakı',
            'base_price_azn' => '30.00', 'total_price_azn' => '30.00', 'payment_method' => 'card_to_card',
            'payment_status' => 'paid', 'paid_at' => now(),
            'status' => 'cancelled', 'confirmed_at' => now(), 'cancelled_at' => now(), 'cancellation_reason' => 'Clicked by mistake',
        ]);
        $this->admin = User::factory()->admin()->create();
    }

    public function test_admin_reopens_a_cancelled_order_as_awaiting_confirmation(): void
    {
        $this->actingAs($this->admin)
            ->postJson(route('admin.orders.reopen', $this->order))
            ->assertOk()
            ->assertJsonPath('data.status', 'pending_confirmation')
            ->assertJsonPath('data.confirmed_at', null)
            ->assertJsonPath('data.cancelled_at', null)
            ->assertJsonPath('data.cancellation_reason', null)
            ->assertJsonPath('data.payment_status', 'paid');

        $this->assertSame(OrderStatus::PendingConfirmation, $this->order->refresh()->status);
        Queue::assertNothingPushed();
    }

    #[TestWith(['pending_confirmation'])]
    #[TestWith(['confirmed'])]
    #[TestWith(['shipped'])]
    public function test_only_cancelled_orders_can_be_reopened(string $status): void
    {
        $this->order->update(['status' => $status]);

        $this->actingAs($this->admin)
            ->postJson(route('admin.orders.reopen', $this->order))
            ->assertUnprocessable()
            ->assertJsonValidationErrors('status');

        $this->assertSame($status, $this->order->refresh()->status->value);
    }

    public function test_confirming_a_reopened_order_queues_a_fresh_print_file(): void
    {
        $this->actingAs($this->admin)->postJson(route('admin.orders.reopen', $this->order))->assertOk();
        $this->actingAs($this->admin)->postJson(route('admin.orders.confirm', $this->order))->assertOk();

        Queue::assertPushed(GeneratePrintFile::class, 1);
    }

    public function test_a_reopened_card_order_whose_payment_was_undone_must_be_paid_again(): void
    {
        $this->actingAs($this->admin)->postJson(route('admin.orders.undo-payment', $this->order), ['reason' => 'Refunded'])->assertOk();
        $this->actingAs($this->admin)->postJson(route('admin.orders.reopen', $this->order))->assertOk();

        $this->actingAs($this->admin)
            ->postJson(route('admin.orders.confirm', $this->order))
            ->assertUnprocessable()
            ->assertJsonValidationErrors('payment_status');
        $this->assertSame(PaymentStatus::Unpaid, $this->order->refresh()->payment_status);
    }

    public function test_a_reopened_order_can_be_cancelled_again(): void
    {
        $this->actingAs($this->admin)->postJson(route('admin.orders.reopen', $this->order))->assertOk();

        $this->actingAs($this->admin)
            ->postJson(route('admin.orders.cancel', $this->order), ['reason' => 'Really cancelled this time'])
            ->assertOk()
            ->assertJsonPath('data.cancellation_reason', 'Really cancelled this time');
    }

    public function test_inertia_and_form_posts_are_redirected_back(): void
    {
        $this->actingAs($this->admin)
            ->from('/admin/orders')
            ->post(route('admin.orders.reopen', $this->order))
            ->assertRedirect('/admin/orders');
    }

    public function test_only_admins_can_reopen_orders(): void
    {
        $this->actingAs(User::factory()->create())
            ->postJson(route('admin.orders.reopen', $this->order))
            ->assertForbidden();
        $this->app['auth']->forgetGuards();
        $this->postJson(route('admin.orders.reopen', $this->order))->assertUnauthorized();

        $this->assertSame(OrderStatus::Cancelled, $this->order->refresh()->status);
    }
}
