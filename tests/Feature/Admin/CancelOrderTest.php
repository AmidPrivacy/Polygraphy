<?php

namespace Tests\Feature\Admin;

use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Jobs\GeneratePrintFile;
use App\Models\Design;
use App\Models\Order;
use App\Models\Product;
use App\Models\User;
use App\Services\Print\PrintFileRenderer;
use Database\Seeders\ProductSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\TestCase;

class CancelOrderTest extends TestCase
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
        ]);
        $this->admin = User::factory()->admin()->create();
    }

    #[TestWith(['pending_confirmation'])]
    #[TestWith(['confirmed'])]
    #[TestWith(['printing'])]
    #[TestWith(['ready'])]
    public function test_admin_cancels_an_unshipped_order(string $status): void
    {
        $this->order->update(['status' => $status]);

        $this->actingAs($this->admin)
            ->postJson(route('admin.orders.cancel', $this->order), ['reason' => '  Customer changed their mind  '])
            ->assertOk()
            ->assertJsonPath('data.status', 'cancelled')
            ->assertJsonPath('data.cancellation_reason', 'Customer changed their mind');

        $this->order->refresh();
        $this->assertSame(OrderStatus::Cancelled, $this->order->status);
        $this->assertNotNull($this->order->cancelled_at);
    }

    #[TestWith(['shipped'])]
    #[TestWith(['cancelled'])]
    public function test_shipped_or_cancelled_orders_cannot_be_cancelled(string $status): void
    {
        $this->order->update(['status' => $status]);

        $this->actingAs($this->admin)
            ->postJson(route('admin.orders.cancel', $this->order), ['reason' => 'x'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('status');

        $this->assertNull($this->order->refresh()->cancelled_at);
    }

    public function test_a_reason_is_required(): void
    {
        $this->actingAs($this->admin)
            ->postJson(route('admin.orders.cancel', $this->order))
            ->assertUnprocessable()
            ->assertJsonValidationErrors('reason');

        $this->assertSame(OrderStatus::PendingConfirmation, $this->order->refresh()->status);
    }

    public function test_a_paid_order_stays_paid_and_its_payment_can_then_be_undone(): void
    {
        $this->order->update(['payment_status' => 'paid', 'paid_at' => now(), 'status' => 'confirmed']);

        $this->actingAs($this->admin)
            ->postJson(route('admin.orders.cancel', $this->order), ['reason' => 'Transfer never arrived'])
            ->assertOk()
            ->assertJsonPath('data.payment_status', 'paid');

        // Before cancelling, undoing a confirmed card order's payment was refused; now it is allowed.
        $this->actingAs($this->admin)
            ->postJson(route('admin.orders.undo-payment', $this->order), ['reason' => 'Transfer never arrived'])
            ->assertOk();
        $this->assertSame(PaymentStatus::Unpaid, $this->order->refresh()->payment_status);
    }

    public function test_a_cancelled_order_cannot_be_confirmed(): void
    {
        $this->actingAs($this->admin)->postJson(route('admin.orders.cancel', $this->order), ['reason' => 'x'])->assertOk();

        $this->actingAs($this->admin)
            ->postJson(route('admin.orders.confirm', $this->order))
            ->assertUnprocessable()
            ->assertJsonValidationErrors('status');
        Queue::assertNothingPushed();
    }

    public function test_a_print_job_queued_before_cancelling_does_nothing(): void
    {
        Storage::fake('local');
        $this->order->update(['status' => OrderStatus::Cancelled]);

        // Would throw on the empty layout if it tried to render.
        (new GeneratePrintFile($this->order))->handle(app(PrintFileRenderer::class));

        $this->assertNull($this->order->refresh()->print_file_path);
        $this->assertSame([], Storage::disk('local')->allFiles());
    }

    public function test_inertia_and_form_posts_are_redirected_back(): void
    {
        $this->actingAs($this->admin)
            ->from('/admin/orders')
            ->post(route('admin.orders.cancel', $this->order), ['reason' => 'x'])
            ->assertRedirect('/admin/orders');
    }

    public function test_only_admins_can_cancel_orders(): void
    {
        $this->actingAs(User::factory()->create())
            ->postJson(route('admin.orders.cancel', $this->order), ['reason' => 'x'])
            ->assertForbidden();
        $this->app['auth']->forgetGuards();
        $this->postJson(route('admin.orders.cancel', $this->order), ['reason' => 'x'])->assertUnauthorized();

        $this->assertSame(OrderStatus::PendingConfirmation, $this->order->refresh()->status);
    }
}
