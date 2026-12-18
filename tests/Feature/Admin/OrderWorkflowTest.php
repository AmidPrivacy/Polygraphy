<?php

namespace Tests\Feature\Admin;

use App\Enums\OrderEventType;
use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Models\Design;
use App\Models\Order;
use App\Models\Product;
use App\Models\User;
use Database\Seeders\ProductSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class OrderWorkflowTest extends TestCase
{
    use RefreshDatabase;

    private Order $order;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(ProductSeeder::class);
        Queue::fake();
        Storage::fake(config('print.disk'));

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

    public function test_payment_moves_from_unpaid_to_pending_verification_to_paid(): void
    {
        $this->actingAs($this->admin)
            ->postJson(route('admin.orders.payment-status', $this->order), ['payment_status' => 'pending_verification', 'note' => 'Müştəri qəbz göndərdi'])
            ->assertOk()
            ->assertJsonPath('data.payment_status', 'pending_verification')
            ->assertJsonPath('data.paid_at', null);

        $this->actingAs($this->admin)
            ->postJson(route('admin.orders.payment-status', $this->order), ['payment_status' => 'paid'])
            ->assertOk()
            ->assertJsonPath('data.payment_status', 'paid');

        $this->order->refresh();
        $this->assertNotNull($this->order->paid_at);
        $this->assertSame(
            [OrderEventType::PaymentPendingVerification, OrderEventType::MarkedPaid],
            $this->order->events->pluck('type')->all(),
        );
        $this->assertSame('Müştəri qəbz göndərdi', $this->order->events->first()?->note);
    }

    public function test_payment_cannot_move_backwards_here(): void
    {
        $this->order->update(['payment_status' => PaymentStatus::Paid, 'paid_at' => now()]);

        $this->actingAs($this->admin)
            ->postJson(route('admin.orders.payment-status', $this->order), ['payment_status' => 'pending_verification'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('payment_status');
        $this->actingAs($this->admin)
            ->postJson(route('admin.orders.payment-status', $this->order), ['payment_status' => 'unpaid'])
            ->assertUnprocessable();
    }

    public function test_the_order_moves_through_production_one_step_at_a_time(): void
    {
        $this->order->update(['payment_status' => PaymentStatus::Paid, 'paid_at' => now()]);
        $step = fn (string $status) => $this->actingAs($this->admin)
            ->postJson(route('admin.orders.status', $this->order), ['status' => $status]);

        $step('confirmed')->assertOk()->assertJsonPath('data.status', 'confirmed');
        $step('ready')->assertUnprocessable()->assertJsonValidationErrors('status');

        // Printing waits for the print file (the queued job is faked here).
        $step('printing')->assertUnprocessable()->assertJsonValidationErrors('print_file');
        $this->order->update(['print_file_path' => 'print-files/PG-TEST-0001.pdf']);

        $step('printing')->assertOk()->assertJsonPath('data.status', 'printing');
        $step('ready')->assertOk()->assertJsonPath('data.status', 'ready');
        $step('ready')->assertUnprocessable();
        $step('shipped')->assertOk()->assertJsonPath('data.status', 'shipped');

        $this->order->refresh();
        $this->assertNotNull($this->order->printed_at);
        $this->assertNotNull($this->order->shipped_at);
        $this->assertSame(3, $this->order->events()->where('type', OrderEventType::StatusChanged)->count());
    }

    public function test_confirming_through_the_status_endpoint_keeps_the_payment_rule(): void
    {
        $this->actingAs($this->admin)
            ->postJson(route('admin.orders.status', $this->order), ['status' => 'confirmed'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('payment_status');

        $this->assertSame(OrderStatus::PendingConfirmation, $this->order->refresh()->status);
    }

    public function test_cancelled_orders_do_not_move(): void
    {
        $this->order->update(['status' => OrderStatus::Cancelled]);

        $this->actingAs($this->admin)
            ->postJson(route('admin.orders.status', $this->order), ['status' => 'printing'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('status');
    }

    public function test_admin_downloads_the_print_pdf(): void
    {
        Storage::disk(config('print.disk'))->put('print-files/PG-TEST-0001.pdf', '%PDF-1.4 test');
        $this->order->update(['print_file_path' => 'print-files/PG-TEST-0001.pdf']);

        $response = $this->actingAs($this->admin)->get(route('admin.orders.print-file', $this->order));

        $response->assertOk()->assertDownload('PG-TEST-0001.pdf');
        $this->assertSame('%PDF-1.4 test', $response->streamedContent());
    }

    public function test_a_missing_print_file_is_not_found(): void
    {
        $this->actingAs($this->admin)->get(route('admin.orders.print-file', $this->order))->assertNotFound();

        $this->order->update(['print_file_path' => 'print-files/gone.pdf']);
        $this->actingAs($this->admin)->get(route('admin.orders.print-file', $this->order))->assertNotFound();
    }

    public function test_the_new_endpoints_are_admin_only(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->postJson(route('admin.orders.status', $this->order), ['status' => 'confirmed'])->assertForbidden();
        $this->actingAs($user)->postJson(route('admin.orders.payment-status', $this->order), ['payment_status' => 'paid'])->assertForbidden();
        $this->actingAs($user)->get(route('admin.orders.print-file', $this->order))->assertForbidden();
    }
}
