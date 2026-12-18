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
use Tests\TestCase;

class MarkOrderPaidTest extends TestCase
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
            'payment_status' => 'pending_verification', 'payment_note' => 'Transfer ref 4417',
        ]);
        $this->admin = User::factory()->admin()->create();
    }

    public function test_admin_marks_an_order_paid_and_the_note_goes_to_the_history(): void
    {
        $this->actingAs($this->admin)
            ->postJson(route('admin.orders.mark-paid', $this->order), ['note' => '  Seen in bank app  '])
            ->assertOk()
            ->assertJsonPath('data.payment_status', 'paid')
            // The customer's note is left untouched.
            ->assertJsonPath('data.payment_note', 'Transfer ref 4417')
            ->assertJsonPath('data.status', 'pending_confirmation');

        $this->order->refresh();
        $this->assertSame(PaymentStatus::Paid, $this->order->payment_status);
        $this->assertNotNull($this->order->paid_at);
        $this->assertSame('Seen in bank app', $this->order->events()->sole()->note);
        // Paying does not confirm, so no print file yet.
        Queue::assertNothingPushed();
    }

    public function test_the_note_is_optional(): void
    {
        $this->actingAs($this->admin)
            ->postJson(route('admin.orders.mark-paid', $this->order))
            ->assertOk()
            ->assertJsonPath('data.payment_note', 'Transfer ref 4417');

        $this->assertNull($this->order->events()->sole()->note);
    }

    public function test_a_paid_card_order_can_then_be_confirmed(): void
    {
        $this->actingAs($this->admin)->postJson(route('admin.orders.confirm', $this->order))->assertUnprocessable();
        $this->actingAs($this->admin)->postJson(route('admin.orders.mark-paid', $this->order))->assertOk();
        $this->actingAs($this->admin)->postJson(route('admin.orders.confirm', $this->order))->assertOk();

        Queue::assertPushed(GeneratePrintFile::class, 1);
    }

    public function test_an_order_cannot_be_marked_paid_twice(): void
    {
        $this->actingAs($this->admin)->postJson(route('admin.orders.mark-paid', $this->order))->assertOk();
        $paidAt = $this->order->refresh()->paid_at;

        $this->travel(1)->hour();
        $this->actingAs($this->admin)
            ->postJson(route('admin.orders.mark-paid', $this->order), ['note' => 'again'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('payment_status');

        $this->order->refresh();
        $this->assertEquals($paidAt, $this->order->paid_at);
        $this->assertSame('Transfer ref 4417', $this->order->payment_note);
    }

    public function test_cancelled_orders_cannot_be_marked_paid(): void
    {
        $this->order->update(['status' => OrderStatus::Cancelled]);

        $this->actingAs($this->admin)
            ->postJson(route('admin.orders.mark-paid', $this->order))
            ->assertUnprocessable()
            ->assertJsonValidationErrors('status');

        $this->assertSame(PaymentStatus::PendingVerification, $this->order->refresh()->payment_status);
    }

    public function test_the_note_is_limited_to_1000_characters(): void
    {
        $this->actingAs($this->admin)
            ->postJson(route('admin.orders.mark-paid', $this->order), ['note' => str_repeat('a', 1001)])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('note');
    }

    public function test_inertia_and_form_posts_are_redirected_back(): void
    {
        $this->actingAs($this->admin)
            ->from('/admin/orders')
            ->post(route('admin.orders.mark-paid', $this->order))
            ->assertRedirect('/admin/orders');
    }

    public function test_only_admins_can_mark_orders_paid(): void
    {
        $this->actingAs(User::factory()->create())
            ->postJson(route('admin.orders.mark-paid', $this->order))
            ->assertForbidden();
        $this->app['auth']->forgetGuards();
        $this->postJson(route('admin.orders.mark-paid', $this->order))->assertUnauthorized();

        $this->assertSame(PaymentStatus::PendingVerification, $this->order->refresh()->payment_status);
    }
}
