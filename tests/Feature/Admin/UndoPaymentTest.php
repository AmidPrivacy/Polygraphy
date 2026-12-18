<?php

namespace Tests\Feature\Admin;

use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Models\Design;
use App\Models\Order;
use App\Models\Product;
use App\Models\User;
use Database\Seeders\ProductSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\TestCase;

class UndoPaymentTest extends TestCase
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
            'payment_status' => 'paid', 'paid_at' => now(), 'payment_note' => 'Transfer ref 4417',
        ]);
        $this->admin = User::factory()->admin()->create();
    }

    public function test_admin_undoes_a_payment_with_a_reason(): void
    {
        $this->actingAs($this->admin)
            ->postJson(route('admin.orders.undo-payment', $this->order), ['reason' => 'Wrong order clicked'])
            ->assertOk()
            ->assertJsonPath('data.payment_status', 'unpaid')
            ->assertJsonPath('data.paid_at', null)
            // The customer's note is left untouched; the reason goes to the history.
            ->assertJsonPath('data.payment_note', 'Transfer ref 4417');

        $this->assertSame(PaymentStatus::Unpaid, $this->order->refresh()->payment_status);
        $this->assertNull($this->order->paid_at);
        $this->assertSame('Wrong order clicked', $this->order->events()->sole()->note);
    }

    public function test_it_can_revert_to_pending_verification(): void
    {
        $this->actingAs($this->admin)
            ->postJson(route('admin.orders.undo-payment', $this->order), ['reason' => 'Transfer not in bank yet', 'payment_status' => 'pending_verification'])
            ->assertOk()
            ->assertJsonPath('data.payment_status', 'pending_verification');
    }

    public function test_a_reason_is_required_and_the_target_status_is_restricted(): void
    {
        $this->actingAs($this->admin)
            ->postJson(route('admin.orders.undo-payment', $this->order), ['payment_status' => 'paid'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['reason', 'payment_status']);

        $this->assertSame(PaymentStatus::Paid, $this->order->refresh()->payment_status);
    }

    public function test_an_unpaid_order_is_refused(): void
    {
        $this->order->update(['payment_status' => 'unpaid', 'paid_at' => null]);

        $this->actingAs($this->admin)
            ->postJson(route('admin.orders.undo-payment', $this->order), ['reason' => 'x'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('payment_status');
    }

    #[TestWith(['confirmed'])]
    #[TestWith(['printing'])]
    #[TestWith(['shipped'])]
    public function test_a_confirmed_card_order_keeps_its_payment(string $status): void
    {
        $this->order->update(['status' => $status]);

        $this->actingAs($this->admin)
            ->postJson(route('admin.orders.undo-payment', $this->order), ['reason' => 'x'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('status');

        $this->assertSame(PaymentStatus::Paid, $this->order->refresh()->payment_status);
    }

    public function test_a_cancelled_card_order_can_be_undone(): void
    {
        $this->order->update(['status' => OrderStatus::Cancelled]);

        $this->actingAs($this->admin)
            ->postJson(route('admin.orders.undo-payment', $this->order), ['reason' => 'Marked by mistake'])
            ->assertOk();
    }

    public function test_a_confirmed_cash_order_can_be_undone(): void
    {
        $this->order->update(['payment_method' => 'cash', 'status' => OrderStatus::Shipped]);

        $this->actingAs($this->admin)
            ->postJson(route('admin.orders.undo-payment', $this->order), ['reason' => 'Courier has not handed over the cash'])
            ->assertOk()
            ->assertJsonPath('data.payment_status', 'unpaid')
            ->assertJsonPath('data.status', 'shipped');
    }

    public function test_undo_then_mark_paid_again(): void
    {
        $this->actingAs($this->admin)->postJson(route('admin.orders.undo-payment', $this->order), ['reason' => 'oops'])->assertOk();
        $this->actingAs($this->admin)->postJson(route('admin.orders.mark-paid', $this->order))->assertOk()
            ->assertJsonPath('data.payment_status', 'paid');
    }

    public function test_inertia_and_form_posts_are_redirected_back(): void
    {
        $this->actingAs($this->admin)
            ->from('/admin/orders')
            ->post(route('admin.orders.undo-payment', $this->order), ['reason' => 'oops'])
            ->assertRedirect('/admin/orders');
    }

    public function test_only_admins_can_undo_payments(): void
    {
        $this->actingAs(User::factory()->create())
            ->postJson(route('admin.orders.undo-payment', $this->order), ['reason' => 'x'])
            ->assertForbidden();
        $this->app['auth']->forgetGuards();
        $this->postJson(route('admin.orders.undo-payment', $this->order), ['reason' => 'x'])->assertUnauthorized();

        $this->assertSame(PaymentStatus::Paid, $this->order->refresh()->payment_status);
    }
}
