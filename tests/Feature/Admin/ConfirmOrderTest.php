<?php

namespace Tests\Feature\Admin;

use App\Enums\OrderStatus;
use App\Jobs\GeneratePrintFile;
use App\Models\Design;
use App\Models\Order;
use App\Models\Product;
use App\Models\User;
use Database\Seeders\ProductSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\TestCase;

class ConfirmOrderTest extends TestCase
{
    use RefreshDatabase;

    private Order $order;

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
            'base_price_azn' => '30.00', 'total_price_azn' => '30.00', 'payment_method' => 'cash',
        ]);
    }

    public function test_admin_confirms_a_pending_order_and_the_print_file_is_queued(): void
    {
        $this->actingAs(User::factory()->admin()->create())
            ->postJson(route('admin.orders.confirm', $this->order))
            ->assertOk()
            ->assertJsonPath('data.status', 'confirmed')
            ->assertJsonPath('data.order_number', 'PG-TEST-0001');

        $this->order->refresh();
        $this->assertSame(OrderStatus::Confirmed, $this->order->status);
        $this->assertNotNull($this->order->confirmed_at);
        Queue::assertPushed(GeneratePrintFile::class, fn (GeneratePrintFile $job) => $job->order->is($this->order));
    }

    public function test_inertia_and_form_posts_are_redirected_back(): void
    {
        $this->actingAs(User::factory()->admin()->create())
            ->from('/admin/orders')
            ->post(route('admin.orders.confirm', $this->order))
            ->assertRedirect('/admin/orders');

        $this->assertSame(OrderStatus::Confirmed, $this->order->refresh()->status);
    }

    public function test_only_pending_orders_can_be_confirmed(): void
    {
        $this->order->update(['status' => OrderStatus::Cancelled]);

        $this->actingAs(User::factory()->admin()->create())
            ->postJson(route('admin.orders.confirm', $this->order))
            ->assertUnprocessable()
            ->assertJsonValidationErrors('status');

        $this->assertSame(OrderStatus::Cancelled, $this->order->refresh()->status);
        Queue::assertNothingPushed();
    }

    /**
     * @return array<string, array{string, string}>
     */
    public static function unpaidPrepaidOrders(): array
    {
        return [
            'card, unpaid' => ['card_to_card', 'unpaid'],
            'card, awaiting verification' => ['card_to_card', 'pending_verification'],
            'terminal, unpaid' => ['terminal', 'unpaid'],
            'terminal, awaiting verification' => ['terminal', 'pending_verification'],
        ];
    }

    #[DataProvider('unpaidPrepaidOrders')]
    public function test_card_and_terminal_orders_must_be_paid_first(string $method, string $status): void
    {
        $this->order->update(['payment_method' => $method, 'payment_status' => $status]);

        $this->actingAs(User::factory()->admin()->create())
            ->postJson(route('admin.orders.confirm', $this->order))
            ->assertUnprocessable()
            ->assertJsonValidationErrors('payment_status');

        $this->assertSame(OrderStatus::PendingConfirmation, $this->order->refresh()->status);
        Queue::assertNothingPushed();
    }

    #[TestWith(['card_to_card'])]
    #[TestWith(['terminal'])]
    public function test_paid_card_and_terminal_orders_can_be_confirmed(string $method): void
    {
        $this->order->update(['payment_method' => $method, 'payment_status' => 'paid', 'paid_at' => now()]);

        $this->actingAs(User::factory()->admin()->create())
            ->postJson(route('admin.orders.confirm', $this->order))
            ->assertOk()
            ->assertJsonPath('data.status', 'confirmed');

        Queue::assertPushed(GeneratePrintFile::class, 1);
    }

    public function test_cash_orders_can_be_confirmed_before_payment(): void
    {
        $this->assertSame('unpaid', $this->order->refresh()->payment_status->value);

        $this->actingAs(User::factory()->admin()->create())
            ->postJson(route('admin.orders.confirm', $this->order))
            ->assertOk();
    }

    public function test_confirming_twice_queues_the_print_file_once(): void
    {
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)->postJson(route('admin.orders.confirm', $this->order))->assertOk();
        $this->actingAs($admin)->postJson(route('admin.orders.confirm', $this->order))->assertUnprocessable();

        Queue::assertPushed(GeneratePrintFile::class, 1);
    }

    public function test_non_admins_are_forbidden(): void
    {
        $this->actingAs(User::factory()->create())
            ->postJson(route('admin.orders.confirm', $this->order))
            ->assertForbidden();

        $this->assertSame(OrderStatus::PendingConfirmation, $this->order->refresh()->status);
    }

    public function test_guests_must_log_in(): void
    {
        $this->postJson(route('admin.orders.confirm', $this->order))->assertUnauthorized();
        $this->post(route('admin.orders.confirm', $this->order))->assertRedirect(route('login'));
    }

    public function test_is_admin_cannot_be_mass_assigned(): void
    {
        $user = User::create(['name' => 'X', 'email' => 'x@example.test', 'password' => 'secret-password', 'is_admin' => true]);

        $this->assertFalse($user->refresh()->isAdmin());
    }
}
